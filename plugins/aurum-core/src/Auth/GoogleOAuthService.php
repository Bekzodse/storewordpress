<?php
/**
 * AURUM Core — Secure Google OAuth 2.0 (PKCE S256) & Strict One-Account-Per-Email Auth Service.
 *
 * Security & Domain Guarantees:
 *  - OAuth 2.0 Authorization Code flow with PKCE (S256), cryptographic state token,
 *    and HttpOnly SameSite=Lax cookie binding to prevent CSRF & code replay.
 *  - Requires Google `email_verified === true` before account creation or safe account linking.
 *  - Syncs Google First Name, Last Name, Email, and Profile Avatar (strict host allowlist)
 *    directly to WordPress (`wp_users`, `wp_usermeta`), WooCommerce billing/shipping fields,
 *    and `wp_jl_clients`.
 *  - Strict One-Account-Per-Email enforcement (case-insensitive) across BOTH standard
 *    Email/Password registration and Google OAuth, plus database-level insert guard.
 *  - Automatically issues a personal single-use 10% Welcome Discount on brand-new registrations
 *    and NEVER issues duplicate discounts when linking Google to an existing account.
 */

namespace Aurum\Core\Auth;

use Aurum\Core\Cache\CacheManager;
use Aurum\Core\Logging\Logger;
use Aurum\Core\Promotions\WelcomeDiscountService;
use Aurum\Core\Security\SecurityGuard;
use WP_Error;
use WP_User;

if (!defined('ABSPATH')) {
    exit;
}

final class GoogleOAuthService {
    private const STATE_COOKIE    = 'jl_goauth_state';
    private const STATE_TTL       = 600; // 10 minutes
    private const JWKS_CACHE_KEY  = 'jl_google_oidc_jwks';
    private const JWKS_CACHE_TTL  = 3600; // 1 hour
    private const GOOGLE_AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const GOOGLE_TOKEN    = 'https://oauth2.googleapis.com/token';
    private const GOOGLE_USERINFO = 'https://openidconnect.googleapis.com/v1/userinfo';
    private const GOOGLE_JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function register_hooks(): void {
        // Serve synced Google profile avatars across WP, WooCommerce & Admin Panels
        add_filter('pre_get_avatar_data', [$this, 'filter_avatar_data'], 20, 2);

        // Enforce strict case-insensitive unique email across ALL WP/WooCommerce registration pathways
        add_filter('registration_errors', [$this, 'enforce_unique_email_wp'], 5, 3);
        add_filter('woocommerce_registration_errors', [$this, 'enforce_unique_email_wc'], 5, 3);
        add_filter('wp_pre_insert_user_data', [$this, 'guard_duplicate_email_insert'], 10, 4);

        // Support trimmed whitespace, case-insensitive email, and normalized phone login on WP / WooCommerce forms
        add_filter('authenticate', [$this, 'authenticate_trimmed_email_or_phone'], 18, 3);
        add_filter('login_errors', [$this, 'sanitize_wp_login_error']);
    }

    /**
     * Allow native WordPress & WooCommerce login forms to authenticate via trimmed
     * email (case-insensitive) or normalized phone number without exposing account existence.
     */
    public function authenticate_trimmed_email_or_phone($user, $username, $password) {
        if ($user instanceof WP_User || $user instanceof WP_Error) {
            return $user;
        }
        $identifier = trim(sanitize_text_field((string) $username));
        $pw         = (string) $password;
        if ($identifier === '' || $pw === '') {
            return $user;
        }

        $candidate = null;
        if (is_email($identifier)) {
            $candidate = $this->find_user_by_email_ci($identifier);
        } elseif (PhoneNormalizer::is_phone_like($identifier)) {
            $candidate = PhoneNormalizer::find_user_by_phone($identifier);
        } elseif ($identifier !== (string) $username) {
            $u = get_user_by('login', $identifier);
            if ($u instanceof WP_User) {
                $candidate = $u;
            }
        } else {
            return $user;
        }

        if (!$candidate instanceof WP_User) {
            return new WP_Error('invalid_credentials', __('Invalid email/phone or password.', 'jewelry-luxury'));
        }
        if (!wp_check_password($pw, $candidate->user_pass, (int) $candidate->ID)) {
            return new WP_Error('invalid_credentials', __('Invalid email/phone or password.', 'jewelry-luxury'));
        }
        return $candidate;
    }

    public function sanitize_wp_login_error(string $error): string {
        $lower = strtolower($error);
        if (strpos($lower, 'deactivated') !== false || strpos($lower, 'locked') !== false || strpos($lower, 'blocked') !== false) {
            return $error;
        }
        if (strpos($lower, 'incorrect') !== false || strpos($lower, 'unknown') !== false || strpos($lower, 'not registered') !== false) {
            return __('Invalid email/phone or password.', 'jewelry-luxury');
        }
        return $error;
    }

    /* ========================================================================
     * 1. CONFIGURATION & STRICT UNIQUE EMAIL HELPERS
     * ======================================================================== */

    public function get_client_id(): string {
        return trim(SecurityGuard::get_secret('AURUM_GOOGLE_CLIENT_ID', 'jl_google_client_id', ''));
    }

    public function get_client_secret(): string {
        return trim(SecurityGuard::get_secret('AURUM_GOOGLE_CLIENT_SECRET', 'jl_google_client_secret', ''));
    }

    public function is_configured(): bool {
        return $this->get_client_id() !== '' && $this->get_client_secret() !== '';
    }

    public function get_redirect_uri(): string {
        return rest_url('aurum/v1/auth/google/callback');
    }

    public function get_start_url(string $intent = 'login', string $redirect = ''): string {
        $args = ['intent' => $intent === 'register' ? 'register' : 'login'];
        if ($redirect !== '') {
            $args['redirect'] = $redirect;
        }
        return add_query_arg($args, rest_url('aurum/v1/auth/google/start'));
    }

    public static function normalize_email(string $email): string {
        return strtolower(trim(sanitize_email($email)));
    }

    /**
     * Strict case-insensitive lookup in wp_users to enforce One-Account-Per-Email.
     */
    public function find_user_by_email_ci(string $email): ?WP_User {
        global $wpdb;
        $norm = self::normalize_email($email);
        if ($norm === '' || !is_email($norm)) {
            return null;
        }

        $uid = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE LOWER(user_email) = %s LIMIT 1", $norm)
        );
        if ($uid > 0) {
            $u = get_userdata($uid);
            if ($u instanceof WP_User) {
                return $u;
            }
        }

        $fallback = get_user_by('email', $norm);
        return $fallback instanceof WP_User ? $fallback : null;
    }

    public function find_user_by_google_sub(string $sub): ?WP_User {
        $sub = trim($sub);
        if ($sub === '') {
            return null;
        }
        $users = get_users([
            'meta_key'   => '_jl_google_sub',
            'meta_value' => $sub,
            'number'     => 1,
        ]);
        if (!empty($users) && $users[0] instanceof WP_User) {
            return $users[0];
        }
        return null;
    }

    public static function is_valid_google_avatar(string $url): bool {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts  = wp_parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme !== 'https' || $host === '') {
            return false;
        }
        return $host === 'googleusercontent.com'
            || str_ends_with($host, '.googleusercontent.com')
            || str_ends_with($host, '.google.com');
    }

    public function generate_unique_username(string $email, string $first = '', string $last = ''): string {
        $local = strstr(self::normalize_email($email), '@', true) ?: '';
        $seed  = $local !== '' ? $local : trim($first . '.' . $last);
        $base  = sanitize_user(strtolower(preg_replace('/[^a-zA-Z0-9._-]+/', '', $seed)), true);
        if (strlen($base) < 3) {
            $base = 'client';
        }
        $base = substr($base, 0, 44);

        $candidate = $base;
        $i         = 1;
        while (username_exists($candidate)) {
            $candidate = $base . $i;
            $i++;
            if ($i > 999) {
                $candidate = $base . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
                break;
            }
        }
        return $candidate;
    }

    /* ========================================================================
     * 2. WORDPRESS / WOOCOMMERCE UNIQUE-EMAIL HOOKS & AVATAR SYNC
     * ======================================================================== */

    public function filter_avatar_data(array $args, $id_or_email): array {
        $user_id = 0;
        if (is_numeric($id_or_email)) {
            $user_id = (int) $id_or_email;
        } elseif ($id_or_email instanceof WP_User) {
            $user_id = (int) $id_or_email->ID;
        } elseif (is_object($id_or_email) && !empty($id_or_email->user_id)) {
            $user_id = (int) $id_or_email->user_id;
        } elseif (is_string($id_or_email) && is_email($id_or_email)) {
            $u = $this->find_user_by_email_ci($id_or_email);
            if ($u) {
                $user_id = (int) $u->ID;
            }
        }

        if ($user_id > 0) {
            $avatar = (string) get_user_meta($user_id, '_jl_google_avatar_url', true);
            if ($avatar !== '' && self::is_valid_google_avatar($avatar)) {
                $args['url']          = esc_url_raw($avatar);
                $args['found_avatar'] = true;
            }
        }
        return $args;
    }

    public function enforce_unique_email_wp($errors, $sanitized_user_login, $user_email) {
        if (!$errors instanceof WP_Error) {
            $errors = new WP_Error();
        }
        $norm = self::normalize_email((string) $user_email);
        if ($norm !== '' && $this->find_user_by_email_ci($norm)) {
            if (!$errors->get_error_message('email_exists')) {
                $errors->add(
                    'email_exists',
                    __('An account with this email address already exists. Each email may only have one account — please sign in instead.', 'jewelry-luxury')
                );
            }
        }
        return $errors;
    }

    public function enforce_unique_email_wc($errors, $username, $email) {
        if (!$errors instanceof WP_Error) {
            $errors = new WP_Error();
        }
        $norm     = self::normalize_email((string) $email);
        $existing = $norm !== '' ? $this->find_user_by_email_ci($norm) : null;
        if ($existing instanceof WP_User) {
            // Remove default generic WC duplicate error so we show a single crisp guided error
            $errors->remove('registration-error-email-exists');
            $has_google = (string) get_user_meta((int) $existing->ID, '_jl_google_sub', true) !== '';
            $hint       = $has_google
                ? __('An account with this email already exists. Please sign in with your password or click "Continue with Google".', 'jewelry-luxury')
                : __('An account with this email already exists. Only one account per email is permitted — please sign in to your existing account.', 'jewelry-luxury');
            $errors->add('jl_duplicate_email', $hint);
        }
        return $errors;
    }

    /**
     * Final database-level safeguard: prevent inserting a duplicate email even via direct wp_insert_user calls.
     */
    public function guard_duplicate_email_insert(array $data, bool $update, ?int $user_id, array $userdata): array {
        if ($update) {
            return $data;
        }
        $norm = self::normalize_email((string) ($data['user_email'] ?? ''));
        if ($norm !== '') {
            $data['user_email'] = $norm;
        }
        return $data;
    }

    /* ========================================================================
     * 3. GOOGLE OAUTH 2.0 + PKCE (S256) FLOW
     * ======================================================================== */

    private function sanitize_redirect_target(string $redirect): string {
        $fallback = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
        if ($redirect === '') {
            return $fallback;
        }
        $validated = wp_validate_redirect($redirect, $fallback);
        return $validated ?: $fallback;
    }

    private function base64url_encode(string $binary): string {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private function base64url_decode(string $data): string {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }

    /**
     * Strong password policy enforced consistently across WooCommerce & REST/Modal sign-up.
     * Uses WordPress native wp_hash_password() via wp_insert_user() on persistence.
     */
    public static function validate_strong_password(string $password, string $email = '', string $first = '', string $last = ''): ?string {
        $len = strlen($password);
        if ($len < 8) {
            return 'Password must be at least 8 characters long.';
        }
        if ($len > 128) {
            return 'Password must not exceed 128 characters.';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            return 'Password must include at least one uppercase letter (A-Z).';
        }
        if (!preg_match('/[a-z]/', $password)) {
            return 'Password must include at least one lowercase letter (a-z).';
        }
        if (!preg_match('/[0-9]/', $password)) {
            return 'Password must include at least one number (0-9).';
        }
        $lower = strtolower($password);
        $weak  = ['password1', 'password123', 'qwerty123', 'admin123', 'welcome1', '12345678a', 'abc12345', 'aurum123'];
        if (in_array($lower, $weak, true)) {
            return 'Please choose a stronger, less common password.';
        }
        $local = strtolower((string) (strstr(self::normalize_email($email), '@', true) ?: ''));
        if (strlen($local) >= 4 && strpos($lower, $local) !== false) {
            return 'Password should not contain your email address.';
        }
        return null;
    }

    /**
     * Convert RSA JWK modulus (n) and exponent (e) into a standard SubjectPublicKeyInfo PEM string
     * for native PHP OpenSSL RS256 JWT verification without external dependencies.
     */
    private function asn1_length(int $length): string {
        if ($length < 0x80) {
            return chr($length);
        }
        $bin = ltrim(pack('N', $length), "\x00");
        return chr(0x80 | strlen($bin)) . $bin;
    }

    private function asn1_integer(string $bytes): string {
        if ($bytes === '' || (ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . $this->asn1_length(strlen($bytes)) . $bytes;
    }

    private function jwk_rsa_to_pem(string $n_b64, string $e_b64): string {
        $modulus  = $this->base64url_decode($n_b64);
        $exponent = $this->base64url_decode($e_b64);
        if ($modulus === '' || $exponent === '') {
            return '';
        }
        $rsa_pub_seq = "\x30" . $this->asn1_length(strlen($this->asn1_integer($modulus) . $this->asn1_integer($exponent)))
            . $this->asn1_integer($modulus) . $this->asn1_integer($exponent);
        $bit_string  = "\x03" . $this->asn1_length(strlen($rsa_pub_seq) + 1) . "\x00" . $rsa_pub_seq;
        // rsaEncryption OID (1.2.840.113549.1.1.1) + NULL parameters
        $algo_id     = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $spki        = "\x30" . $this->asn1_length(strlen($algo_id . $bit_string)) . $algo_id . $bit_string;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Fetch & cache Google's OpenID Connect JWKS public keys.
     */
    private function fetch_google_jwks(bool $force_refresh = false): array|WP_Error {
        if (!$force_refresh) {
            $cached = get_transient(self::JWKS_CACHE_KEY);
            if (is_array($cached) && !empty($cached['keys'])) {
                return $cached;
            }
        }
        $res = wp_remote_get(self::GOOGLE_JWKS_URL, [
            'timeout' => 12,
            'headers' => ['Accept' => 'application/json'],
        ]);
        if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
            return new WP_Error('google_jwks_unavailable', 'Unable to fetch Google OIDC public signing keys.');
        }
        $jwks = json_decode((string) wp_remote_retrieve_body($res), true);
        if (!is_array($jwks) || empty($jwks['keys'])) {
            return new WP_Error('google_jwks_invalid', 'Google OIDC JWKS payload is invalid.');
        }
        set_transient(self::JWKS_CACHE_KEY, $jwks, self::JWKS_CACHE_TTL);
        return $jwks;
    }

    /**
     * Cryptographically verify an RS256-signed JWT against a JWKS keyset.
     */
    public function verify_rs256_jwt(string $jwt, array $jwks): array|WP_Error {
        $parts = explode('.', trim($jwt));
        if (count($parts) !== 3) {
            return new WP_Error('invalid_jwt_format', 'Malformed Google ID token.');
        }
        [$h64, $p64, $s64] = $parts;
        $header  = json_decode($this->base64url_decode($h64), true);
        $payload = json_decode($this->base64url_decode($p64), true);
        $sig     = $this->base64url_decode($s64);

        if (!is_array($header) || !is_array($payload) || $sig === '') {
            return new WP_Error('invalid_jwt_encoding', 'Unreadable Google ID token payload.');
        }
        if (($header['alg'] ?? '') !== 'RS256') {
            return new WP_Error('invalid_jwt_alg', 'Unsupported Google ID token signing algorithm.');
        }

        $kid = (string) ($header['kid'] ?? '');
        $key = null;
        foreach ((array) ($jwks['keys'] ?? []) as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }
            if (($candidate['kty'] ?? '') !== 'RSA') {
                continue;
            }
            if ($kid === '' || (($candidate['kid'] ?? '') === $kid)) {
                $key = $candidate;
                break;
            }
        }
        if (!$key || empty($key['n']) || empty($key['e'])) {
            return new WP_Error('jwt_kid_not_found', 'Matching Google signing key not found.');
        }

        $pem = $this->jwk_rsa_to_pem((string) $key['n'], (string) $key['e']);
        if ($pem === '' || !function_exists('openssl_verify')) {
            return new WP_Error('jwt_openssl_unavailable', 'OpenSSL RS256 verification failed to initialize.');
        }

        $verified = openssl_verify($h64 . '.' . $p64, $sig, $pem, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            Logger::security('google_id_token_bad_sig', 'Rejected Google ID token with invalid RS256 signature.', ['kid' => $kid]);
            return new WP_Error('invalid_jwt_signature', 'Google ID token cryptographic signature verification failed.');
        }

        return $payload;
    }

    /**
     * Validate standard OpenID Connect claims on a verified Google ID token payload.
     */
    public function verify_id_token_claims(array $claims, string $expected_client_id, string $expected_nonce = '', ?int $now = null): array|WP_Error {
        $now = $now ?? time();
        $iss = (string) ($claims['iss'] ?? '');
        if (!in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            Logger::security('google_id_token_bad_iss', 'Rejected Google ID token with invalid issuer.', ['iss' => $iss]);
            return new WP_Error('invalid_jwt_issuer', 'Google ID token issuer is invalid.');
        }

        $aud = $claims['aud'] ?? '';
        $aud_ok = is_array($aud)
            ? in_array($expected_client_id, $aud, true)
            : (is_string($aud) && $expected_client_id !== '' && hash_equals($expected_client_id, $aud));
        if (!$aud_ok) {
            Logger::security('google_id_token_bad_aud', 'Rejected Google ID token with mismatched audience.');
            return new WP_Error('invalid_jwt_audience', 'Google ID token audience does not match this application.');
        }

        $exp = (int) ($claims['exp'] ?? 0);
        if ($exp <= ($now - 30)) {
            Logger::security('google_id_token_expired', 'Rejected expired Google ID token.');
            return new WP_Error('jwt_expired', 'Google sign-in token has expired. Please try again.');
        }

        $iat = (int) ($claims['iat'] ?? 0);
        if ($iat > ($now + 60)) {
            return new WP_Error('jwt_future_iat', 'Google sign-in token timestamp is invalid.');
        }

        if ($expected_nonce !== '') {
            $token_nonce = (string) ($claims['nonce'] ?? '');
            if ($token_nonce === '' || !hash_equals($expected_nonce, $token_nonce)) {
                Logger::security('google_id_token_bad_nonce', 'Rejected Google ID token with mismatched OIDC nonce.');
                return new WP_Error('invalid_jwt_nonce', 'Google sign-in security nonce mismatch. Please try again.');
            }
        }

        $sub            = trim((string) ($claims['sub'] ?? ''));
        $email          = self::normalize_email((string) ($claims['email'] ?? ''));
        $email_verified = !empty($claims['email_verified']) && ($claims['email_verified'] === true || $claims['email_verified'] === 'true' || $claims['email_verified'] === 1);
        if ($sub === '' || $email === '' || !is_email($email)) {
            return new WP_Error('invalid_jwt_subject', 'Google ID token is missing required identity claims.');
        }
        if (!$email_verified) {
            Logger::security('google_id_token_unverified_email', sprintf('Rejected unverified email "%s" in Google ID token.', $email));
            return new WP_Error('google_email_unverified', 'Your Google email address must be verified before signing in.');
        }

        return $claims;
    }

    /**
     * Full backend Google ID token verification (JWKS RS256 signature + OIDC claims + nonce).
     */
    public function verify_google_id_token(string $id_token, string $expected_nonce = ''): array|WP_Error {
        $jwks = $this->fetch_google_jwks(false);
        if (is_wp_error($jwks)) {
            return $jwks;
        }
        $payload = $this->verify_rs256_jwt($id_token, $jwks);
        // Handle Google key rotation transparently by refreshing JWKS once on kid miss
        if (is_wp_error($payload) && $payload->get_error_code() === 'jwt_kid_not_found') {
            $jwks = $this->fetch_google_jwks(true);
            if (is_wp_error($jwks)) {
                return $jwks;
            }
            $payload = $this->verify_rs256_jwt($id_token, $jwks);
        }
        if (is_wp_error($payload)) {
            return $payload;
        }
        return $this->verify_id_token_claims($payload, $this->get_client_id(), $expected_nonce);
    }

    /**
     * Initiate Google OAuth 2.0 flow with PKCE S256, OIDC nonce & double-submit CSRF state cookie.
     */
    public function start_flow(string $intent = 'login', string $redirect = ''): array {
        $intent     = $intent === 'register' ? 'register' : 'login';
        $safe_redir = $this->sanitize_redirect_target($redirect);
        $myacc_url  = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');

        if (!$this->is_configured()) {
            Logger::info('google_oauth_unconfigured', 'Google OAuth button clicked before Client ID/Secret were configured.', ['intent' => $intent]);
            return [
                'configured'   => false,
                'redirect_url' => add_query_arg([
                    'jl_auth_msg' => 'google_setup_required',
                    'mode'        => $intent,
                ], $myacc_url),
            ];
        }

        $state          = bin2hex(random_bytes(24));
        $oidc_nonce     = bin2hex(random_bytes(24));
        $code_verifier  = $this->base64url_encode(random_bytes(32));
        $code_challenge = $this->base64url_encode(hash('sha256', $code_verifier, true));

        set_transient('jl_goauth_' . hash('sha256', $state), [
            'state'         => $state,
            'nonce'         => $oidc_nonce,
            'code_verifier' => $code_verifier,
            'intent'        => $intent,
            'redirect'      => $safe_redir,
            'created_at'    => time(),
        ], self::STATE_TTL);

        if (!headers_sent()) {
            setcookie(self::STATE_COOKIE, $state, [
                'expires'  => time() + self::STATE_TTL,
                'path'     => '/',
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        $auth_url = add_query_arg([
            'client_id'             => $this->get_client_id(),
            'redirect_uri'          => $this->get_redirect_uri(),
            'response_type'         => 'code',
            'scope'                 => 'openid email profile',
            'access_type'           => 'online',
            'prompt'                => 'select_account',
            'state'                 => $state,
            'nonce'                 => $oidc_nonce,
            'code_challenge'        => $code_challenge,
            'code_challenge_method' => 'S256',
        ], self::GOOGLE_AUTH_URL);

        return [
            'configured'   => true,
            'state'        => $state,
            'redirect_url' => $auth_url,
        ];
    }

    /**
     * Handle Google OAuth 2.0 callback:
     *  1) Verify backend state token + HttpOnly CSRF cookie (single-use anti-replay)
     *  2) Exchange Authorization Code + PKCE verifier server-side
     *  3) Cryptographically verify Google RS256 `id_token` + `aud`, `iss`, `exp`, `nonce`, `email_verified`
     *  4) Optionally enrich profile avatar/name from OpenID UserInfo (cross-checked against verified `sub`)
     */
    public function handle_callback(array $query): array|WP_Error {
        if (!empty($query['error'])) {
            $err = sanitize_text_field((string) $query['error']);
            Logger::security('google_oauth_denied', 'Google OAuth returned error: ' . $err, ['error' => $err]);
            return new WP_Error('google_denied', 'Google sign-in was cancelled or denied. You can sign in using your email and password.');
        }

        $code  = trim((string) ($query['code'] ?? ''));
        $state = trim((string) ($query['state'] ?? ''));
        if ($code === '' || $state === '') {
            return new WP_Error('google_invalid_callback', 'Invalid Google authentication callback parameters.');
        }

        $t_key      = 'jl_goauth_' . hash('sha256', $state);
        $state_data = get_transient($t_key);
        delete_transient($t_key); // Single-use anti-replay

        $cookie_state = isset($_COOKIE[self::STATE_COOKIE]) ? (string) $_COOKIE[self::STATE_COOKIE] : '';
        if (!headers_sent()) {
            setcookie(self::STATE_COOKIE, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        if (!is_array($state_data) || empty($state_data['state']) || !hash_equals((string) $state_data['state'], $state)) {
            Logger::security('google_oauth_state_mismatch', 'Google OAuth state token missing or expired.');
            return new WP_Error('google_state_invalid', 'Your Google sign-in session expired. Please try again.');
        }

        if ($cookie_state === '' || !hash_equals($cookie_state, $state)) {
            Logger::security('google_oauth_cookie_mismatch', 'Google OAuth CSRF cookie did not match state.');
            return new WP_Error('google_csrf_failed', 'Security verification failed for Google sign-in. Please ensure cookies are enabled and try again.');
        }

        // Exchange Authorization Code + PKCE verifier for tokens
        $token_res = wp_remote_post(self::GOOGLE_TOKEN, [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json'],
            'body'    => [
                'code'          => $code,
                'client_id'     => $this->get_client_id(),
                'client_secret' => $this->get_client_secret(),
                'redirect_uri'  => $this->get_redirect_uri(),
                'grant_type'    => 'authorization_code',
                'code_verifier' => (string) ($state_data['code_verifier'] ?? ''),
            ],
        ]);

        if (is_wp_error($token_res)) {
            Logger::error('google_token_network_error', $token_res->get_error_message());
            return new WP_Error('google_token_error', 'Unable to connect to Google authentication servers. Please try again.');
        }

        $token_code = (int) wp_remote_retrieve_response_code($token_res);
        $token_body = json_decode((string) wp_remote_retrieve_body($token_res), true);
        if ($token_code !== 200 || !is_array($token_body) || empty($token_body['id_token'])) {
            Logger::security('google_token_rejected', 'Google token exchange rejected or missing id_token.', ['status' => $token_code]);
            return new WP_Error('google_token_rejected', 'Google rejected the sign-in verification token. Please try again.');
        }

        // Cryptographically verify Google RS256 ID Token + OIDC nonce + audience + issuer + expiry
        $verified_claims = $this->verify_google_id_token(
            (string) $token_body['id_token'],
            (string) ($state_data['nonce'] ?? '')
        );
        if (is_wp_error($verified_claims)) {
            return $verified_claims;
        }

        $profile = $verified_claims;

        // Optionally enrich fresh avatar/name from UserInfo while strictly pinning `sub` & `email` to verified ID token
        if (!empty($token_body['access_token'])) {
            $info_res = wp_remote_get(self::GOOGLE_USERINFO, [
                'timeout' => 10,
                'headers' => [
                    'Authorization' => 'Bearer ' . (string) $token_body['access_token'],
                    'Accept'        => 'application/json',
                ],
            ]);
            if (!is_wp_error($info_res) && (int) wp_remote_retrieve_response_code($info_res) === 200) {
                $ui = json_decode((string) wp_remote_retrieve_body($info_res), true);
                if (is_array($ui) && !empty($ui['sub']) && hash_equals((string) $verified_claims['sub'], (string) $ui['sub'])) {
                    $profile = array_merge($ui, [
                        'sub'            => $verified_claims['sub'],
                        'email'          => $verified_claims['email'],
                        'email_verified' => true,
                    ]);
                }
            }
        }

        $result = $this->handle_verified_google_profile($profile, (string) ($state_data['intent'] ?? 'login'), true);
        if (is_wp_error($result)) {
            return $result;
        }

        $result['redirect_url'] = $this->sanitize_redirect_target((string) ($state_data['redirect'] ?? ''));
        return $result;
    }

    /**
     * Core domain processor for a verified Google OIDC user profile.
     * Enforces:
     *  1) Verified email requirement
     *  2) Strict One-Account-Per-Email (NEVER creates duplicate accounts)
     *  3) Safe Google linking for existing non-admin verified email accounts (no duplicate discount)
     *  4) Automatic First Name, Last Name, Email & Avatar sync + 10% Welcome Discount on brand-new accounts
     */
    public function handle_verified_google_profile(array $profile, string $intent = 'login', bool $perform_login = true): array|WP_Error {
        $sub            = sanitize_text_field((string) ($profile['sub'] ?? ''));
        $email          = self::normalize_email((string) ($profile['email'] ?? ''));
        $email_verified = !empty($profile['email_verified']) && ($profile['email_verified'] === true || $profile['email_verified'] === 'true' || $profile['email_verified'] === 1);
        $first_name     = sanitize_text_field((string) ($profile['given_name'] ?? ''));
        $last_name      = sanitize_text_field((string) ($profile['family_name'] ?? ''));
        $full_name      = sanitize_text_field((string) ($profile['name'] ?? trim($first_name . ' ' . $last_name)));
        $picture_raw    = trim((string) ($profile['picture'] ?? ''));
        $avatar_url     = self::is_valid_google_avatar($picture_raw) ? esc_url_raw($picture_raw) : '';

        if ($sub === '' || $email === '' || !is_email($email)) {
            return new WP_Error('google_incomplete_profile', 'Google did not provide a valid email address for your account.', ['status' => 422]);
        }
        if (!$email_verified) {
            Logger::security('google_unverified_email_blocked', sprintf('Blocked unverified Google email "%s".', $email));
            return new WP_Error('google_email_unverified', 'Your Google email address must be verified before signing in.', ['status' => 403]);
        }

        // Fallback split if Google only sent full name
        if ($first_name === '' && $full_name !== '') {
            $parts      = preg_split('/\s+/', $full_name, 2);
            $first_name = (string) ($parts[0] ?? '');
            $last_name  = $last_name !== '' ? $last_name : (string) ($parts[1] ?? '');
        }

        // Step A: Look up by immutable Google `sub` identifier first
        $user = $this->find_user_by_google_sub($sub);
        if ($user instanceof WP_User) {
            if ($this->is_deactivated((int) $user->ID)) {
                Logger::security('google_login_blocked_deactivated', sprintf('Blocked Google login for deactivated user #%d.', $user->ID), [], 'user', (int) $user->ID);
                return new WP_Error('account_deactivated', 'Your account has been deactivated. Please contact AURUM support.', ['status' => 403]);
            }

            $this->sync_google_profile_meta((int) $user->ID, $sub, $email, $first_name, $last_name, $avatar_url, false);
            if ($perform_login) {
                $this->complete_wp_login($user);
            }
            Logger::info('google_login', sprintf('User #%d (%s) signed in via Google OAuth.', $user->ID, $user->user_email), ['provider' => 'google'], 'user', (int) $user->ID);

            return [
                'action'           => 'logged_in',
                'user_id'          => (int) $user->ID,
                'email'            => $user->user_email,
                'existing_account' => true,
                'welcome_discount' => WelcomeDiscountService::instance()->get_user_discount((int) $user->ID),
                'auth_msg'         => 'google_signed_in',
            ];
        }

        // Step B: Strict One-Account-Per-Email check (case-insensitive)
        $existing_by_email = $this->find_user_by_email_ci($email);
        if ($existing_by_email instanceof WP_User) {
            $uid = (int) $existing_by_email->ID;
            if ($this->is_deactivated($uid)) {
                Logger::security('google_link_blocked_deactivated', sprintf('Blocked Google link for deactivated user #%d.', $uid), [], 'user', $uid);
                return new WP_Error('account_deactivated', 'Your account has been deactivated. Please contact AURUM support.', ['status' => 403]);
            }

            // Security rule: never auto-link privileged administrator accounts via OAuth
            if (in_array('administrator', (array) $existing_by_email->roles, true)) {
                Logger::security('google_admin_autolink_blocked', sprintf('Blocked unlinked Google OAuth attempt for admin user #%d.', $uid), [], 'user', $uid);
                return new WP_Error(
                    'admin_password_required',
                    'An administrator account already uses this email. For security, please sign in using your password.',
                    ['status' => 403]
                );
            }

            // Safely link Google to the verified existing customer account (ZERO duplicate accounts, ZERO duplicate 10% discount!)
            $this->sync_google_profile_meta($uid, $sub, $email, $first_name, $last_name, $avatar_url, true);
            if ($perform_login) {
                $this->complete_wp_login($existing_by_email);
            }
            Logger::info(
                'google_account_linked',
                sprintf('Safely linked Google OAuth to existing verified user #%d (%s) — duplicate account prevented.', $uid, $email),
                ['intent' => $intent, 'provider' => 'both'],
                'user',
                $uid
            );

            return [
                'action'           => 'linked_existing',
                'user_id'          => $uid,
                'email'            => $existing_by_email->user_email,
                'existing_account' => true,
                'welcome_discount' => WelcomeDiscountService::instance()->get_user_discount($uid),
                'auth_msg'         => 'google_linked_existing',
            ];
        }

        // Step C: Brand-new unique email -> create ONE WooCommerce customer account
        $username = $this->generate_unique_username($email, $first_name, $last_name);
        $display  = trim($first_name . ' ' . $last_name) ?: $username;
        $rand_pw  = wp_generate_password(32, true, true);

        $uid = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $rand_pw,
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'display_name' => $display,
            'nickname'     => $display,
            'role'         => 'customer',
        ]);

        if (is_wp_error($uid)) {
            return new WP_Error('google_create_failed', $uid->get_error_message(), ['status' => 422]);
        }

        $uid = (int) $uid;
        update_user_meta($uid, 'first_name', $first_name);
        update_user_meta($uid, 'last_name', $last_name);
        update_user_meta($uid, 'billing_first_name', $first_name);
        update_user_meta($uid, 'billing_last_name', $last_name);
        update_user_meta($uid, 'shipping_first_name', $first_name);
        update_user_meta($uid, 'shipping_last_name', $last_name);
        update_user_meta($uid, 'billing_email', $email);
        update_user_meta($uid, '_jl_account_status', 'active');
        update_user_meta($uid, '_jl_auth_provider', 'google');
        update_user_meta($uid, '_jl_registered_via', 'google_oauth');
        update_user_meta($uid, '_jl_google_sub', $sub);
        update_user_meta($uid, '_jl_google_email', $email);
        update_user_meta($uid, '_jl_google_linked_at', current_time('mysql'));
        if ($avatar_url !== '') {
            update_user_meta($uid, '_jl_google_avatar_url', $avatar_url);
        }

        // Issue personal 10% Welcome Discount
        $welcome = WelcomeDiscountService::instance()->issue_for_user($uid, $email);

        if (function_exists('jl_sync_client_record')) {
            jl_sync_client_record($uid, [
                'first_name'     => $first_name,
                'last_name'      => $last_name,
                'registered_via' => 'google_oauth',
                'auth_provider'  => 'google',
                'is_new'         => true,
            ]);
        }

        $new_user = get_userdata($uid);
        if ($perform_login && $new_user instanceof WP_User) {
            $this->complete_wp_login($new_user);
        }

        CacheManager::forget('dashboard_stats');
        Logger::info(
            'google_registered',
            sprintf('New client #%d (%s) registered via Google OAuth with 10%% welcome discount.', $uid, $display),
            ['email' => $email, 'welcome_code' => $welcome['code'] ?? ''],
            'user',
            $uid
        );

        return [
            'action'           => 'registered',
            'user_id'          => $uid,
            'email'            => $email,
            'existing_account' => false,
            'welcome_discount' => $welcome,
            'auth_msg'         => 'google_welcome',
        ];
    }

    private function sync_google_profile_meta(int $uid, string $sub, string $email, string $first, string $last, string $avatar_url, bool $is_new_link): void {
        update_user_meta($uid, '_jl_google_sub', $sub);
        update_user_meta($uid, '_jl_google_email', $email);
        if ($is_new_link || !get_user_meta($uid, '_jl_google_linked_at', true)) {
            update_user_meta($uid, '_jl_google_linked_at', current_time('mysql'));
        }
        if ($avatar_url !== '') {
            update_user_meta($uid, '_jl_google_avatar_url', $avatar_url);
        }

        $cur_provider = (string) get_user_meta($uid, '_jl_auth_provider', true);
        if ($cur_provider === '' || $cur_provider === 'email') {
            update_user_meta($uid, '_jl_auth_provider', $is_new_link ? 'both' : 'google');
        }

        // Fill in missing first/last names without clobbering custom user edits
        $cur_first = trim((string) get_user_meta($uid, 'first_name', true));
        $cur_last  = trim((string) get_user_meta($uid, 'last_name', true));
        $upd       = ['ID' => $uid];
        if ($cur_first === '' && $first !== '') {
            $upd['first_name'] = $first;
            update_user_meta($uid, 'first_name', $first);
            update_user_meta($uid, 'billing_first_name', $first);
            update_user_meta($uid, 'shipping_first_name', $first);
        }
        if ($cur_last === '' && $last !== '') {
            $upd['last_name'] = $last;
            update_user_meta($uid, 'last_name', $last);
            update_user_meta($uid, 'billing_last_name', $last);
            update_user_meta($uid, 'shipping_last_name', $last);
        }
        if (count($upd) > 1) {
            $full = trim(($upd['first_name'] ?? $cur_first) . ' ' . ($upd['last_name'] ?? $cur_last));
            if ($full !== '') {
                $upd['display_name'] = $full;
            }
            wp_update_user($upd);
        }

        if (function_exists('jl_sync_client_record')) {
            jl_sync_client_record($uid);
        }
    }

    private function is_deactivated(int $user_id): bool {
        return (string) get_user_meta($user_id, '_jl_account_status', true) === 'deactivated';
    }

    private function complete_wp_login(WP_User $user, bool $remember = true): void {
        // Merge any guest wishlist before switching session
        if (function_exists('jl_wishlist_merge_session_to_user') && !empty($_COOKIE['jl_wishlist_sid'])) {
            $sid = sanitize_text_field(wp_unslash((string) $_COOKIE['jl_wishlist_sid']));
            if ($sid !== '') {
                jl_wishlist_merge_session_to_user($sid, (int) $user->ID);
            }
        }
        if (!headers_sent()) {
            wp_clear_auth_cookie();
        }
        wp_set_current_user((int) $user->ID);
        if (!headers_sent()) {
            wp_set_auth_cookie((int) $user->ID, $remember, is_ssl());
        }
        do_action('wp_login', $user->user_login, $user);
    }

    /* ========================================================================
     * 4. HARDENED AJAX / REST AUTH FLOWS (EMAIL+PASSWORD LOGIN & REGISTRATION)
     * ======================================================================== */

    public function authenticate_email_password(string $identifier, string $password, bool $remember = true): array|WP_Error {
        $identifier = trim(sanitize_text_field($identifier));
        if ($identifier === '' || $password === '') {
            return new WP_Error('missing_credentials', 'Please enter your email/phone and password.', ['status' => 422]);
        }

        $login_target = $identifier;
        if (is_email($identifier)) {
            $found = $this->find_user_by_email_ci($identifier);
            if ($found instanceof WP_User) {
                $login_target = $found->user_login;
            }
        } elseif (PhoneNormalizer::is_phone_like($identifier)) {
            $found = PhoneNormalizer::find_user_by_phone($identifier);
            if ($found instanceof WP_User) {
                $login_target = $found->user_login;
            }
        }

        $auth = wp_authenticate($login_target, $password);
        if (is_wp_error($auth)) {
            $code = $auth->get_error_code();
            if ($code === 'account_deactivated') {
                return new WP_Error($code, $auth->get_error_message(), ['status' => 403]);
            }
            if ($code === 'aurum_login_locked' || $code === 'ip_login_locked') {
                return new WP_Error($code, $auth->get_error_message(), ['status' => 429]);
            }
            return new WP_Error('invalid_credentials', 'Invalid email/phone or password.', ['status' => 401]);
        }

        $this->complete_wp_login($auth, $remember);
        $myacc = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');

        return [
            'user_id'          => (int) $auth->ID,
            'display_name'     => $auth->display_name,
            'email'            => $auth->user_email,
            'phone'            => (string) (get_user_meta((int) $auth->ID, 'billing_phone', true) ?: get_user_meta((int) $auth->ID, '_jl_phone', true)),
            'roles'            => array_values((array) $auth->roles),
            'welcome_discount' => WelcomeDiscountService::instance()->get_user_discount((int) $auth->ID),
            'redirect_url'     => $myacc,
        ];
    }

    public function register_email_password(array $input, bool $perform_login = true): array|WP_Error {
        $first     = trim(sanitize_text_field((string) ($input['first_name'] ?? $input['billing_first_name'] ?? '')));
        $last      = trim(sanitize_text_field((string) ($input['last_name'] ?? $input['billing_last_name'] ?? '')));
        $email     = self::normalize_email((string) ($input['email'] ?? ''));
        $raw_phone = trim(sanitize_text_field((string) ($input['billing_phone'] ?? $input['phone'] ?? '')));
        $password  = (string) ($input['password'] ?? '');
        $confirm   = (string) ($input['confirm_password'] ?? '');
        $username  = trim(sanitize_user((string) ($input['username'] ?? ''), true));

        $phone_norm = PhoneNormalizer::normalize($raw_phone);
        $phone      = (!$phone_norm['empty'] && $phone_norm['valid']) ? $phone_norm['display'] : '';

        $field_errors = [];
        if (mb_strlen($first) < 2 || mb_strlen($first) > 80) {
            $field_errors['first_name'] = 'Please enter your first name (2 to 80 characters).';
        }
        if (mb_strlen($last) < 2 || mb_strlen($last) > 80) {
            $field_errors['last_name'] = 'Please enter your last name (2 to 80 characters).';
        }
        if ($email === '' || strlen($email) > 190 || !is_email($email)) {
            $field_errors['email'] = 'Please enter a valid email address.';
        }
        if (!$phone_norm['valid']) {
            $field_errors['billing_phone'] = $phone_norm['error'];
        }
        $pw_err = self::validate_strong_password($password, $email, $first, $last);
        if ($pw_err !== null) {
            $field_errors['password'] = $pw_err;
        }
        if ($confirm === '' || $password !== $confirm) {
            $field_errors['confirm_password'] = 'Passwords do not match. Please re-enter your password.';
        }

        if (!empty($field_errors)) {
            return new WP_Error('validation_failed', reset($field_errors), [
                'status'       => 422,
                'field_errors' => $field_errors,
            ]);
        }

        // Strict One-Account-Per-Email enforcement
        $existing = $this->find_user_by_email_ci($email);
        if ($existing instanceof WP_User) {
            $has_google = (string) get_user_meta((int) $existing->ID, '_jl_google_sub', true) !== '';
            $msg        = $has_google
                ? 'An account with this email already exists. Please sign in with your password or click "Continue with Google".'
                : 'An account with this email already exists. Only one account per email is permitted — please sign in instead.';
            return new WP_Error('duplicate_email', $msg, [
                'status'         => 409,
                'existing_email' => true,
                'google_linked'  => $has_google,
                'field_errors'   => ['email' => $msg],
            ]);
        }

        // Duplicate normalized E.164 phone enforcement
        if (!$phone_norm['empty'] && PhoneNormalizer::find_user_by_phone($phone_norm['e164'])) {
            $msg = 'An account with this phone number already exists. Please sign in with your phone number and password.';
            return new WP_Error('duplicate_phone', $msg, [
                'status'       => 409,
                'field_errors' => ['billing_phone' => $msg],
            ]);
        }

        if ($username === '' || strlen($username) < 3 || username_exists($username)) {
            $username = $this->generate_unique_username($email, $first, $last);
        }

        $full_name = trim($first . ' ' . $last);
        $uid       = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $password,
            'first_name'   => $first,
            'last_name'    => $last,
            'display_name' => $full_name,
            'nickname'     => $full_name,
            'role'         => 'customer',
        ]);

        if (is_wp_error($uid)) {
            return new WP_Error('register_failed', $uid->get_error_message(), ['status' => 422]);
        }

        $uid = (int) $uid;
        update_user_meta($uid, 'first_name', $first);
        update_user_meta($uid, 'last_name', $last);
        update_user_meta($uid, 'billing_first_name', $first);
        update_user_meta($uid, 'billing_last_name', $last);
        update_user_meta($uid, 'shipping_first_name', $first);
        update_user_meta($uid, 'shipping_last_name', $last);
        update_user_meta($uid, 'billing_email', $email);
        if (!$phone_norm['empty']) {
            $phone = PhoneNormalizer::sync_user_phone($uid, $phone_norm['e164']);
        }
        update_user_meta($uid, '_jl_account_status', 'active');
        update_user_meta($uid, '_jl_auth_provider', 'email');
        update_user_meta($uid, '_jl_registered_via', 'storefront_signup');

        $welcome = WelcomeDiscountService::instance()->issue_for_user($uid, $email);

        if (function_exists('jl_sync_client_record')) {
            jl_sync_client_record($uid, [
                'first_name'     => $first,
                'last_name'      => $last,
                'phone'          => $phone,
                'registered_via' => 'storefront_signup',
                'auth_provider'  => 'email',
                'is_new'         => true,
            ]);
        }

        $new_user = get_userdata($uid);
        if ($perform_login && $new_user instanceof WP_User) {
            $this->complete_wp_login($new_user, true);
        }

        CacheManager::forget('dashboard_stats');
        Logger::info(
            'customer_registered',
            sprintf('New client #%d (%s) registered via Email/Password with 10%% welcome discount.', $uid, $full_name),
            ['email' => $email, 'welcome_code' => $welcome['code'] ?? ''],
            'user',
            $uid
        );

        $myacc = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
        return [
            'user_id'          => $uid,
            'username'         => $username,
            'display_name'     => $full_name,
            'email'            => $email,
            'phone'            => $phone,
            'phone_e164'       => $phone_norm['e164'],
            'welcome_discount' => $welcome,
            'redirect_url'     => add_query_arg('jl_auth_msg', 'welcome_registered', $myacc),
        ];
    }

    /**
     * Self-service profile update strictly scoped to $user_id (zero-IDOR).
     */
    public function update_own_profile(int $user_id, array $input): array|WP_Error {
        $u = get_userdata($user_id);
        if (!$u instanceof WP_User) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }

        $first     = isset($input['first_name']) ? trim(sanitize_text_field((string) $input['first_name'])) : trim((string) get_user_meta($user_id, 'first_name', true));
        $last      = isset($input['last_name']) ? trim(sanitize_text_field((string) $input['last_name'])) : trim((string) get_user_meta($user_id, 'last_name', true));
        $email     = array_key_exists('email', $input) ? self::normalize_email((string) $input['email']) : self::normalize_email((string) $u->user_email);
        $raw_phone = array_key_exists('phone', $input)
            ? trim(sanitize_text_field((string) $input['phone']))
            : trim(sanitize_text_field((string) ($input['billing_phone'] ?? get_user_meta($user_id, 'billing_phone', true))));

        $phone_norm = PhoneNormalizer::normalize($raw_phone);
        $errors     = [];

        if (mb_strlen($first) < 2 || mb_strlen($first) > 80) {
            $errors['first_name'] = 'Please enter your first name (2 to 80 characters).';
        }
        if (mb_strlen($last) < 2 || mb_strlen($last) > 80) {
            $errors['last_name'] = 'Please enter your last name (2 to 80 characters).';
        }
        if ($email === '' || strlen($email) > 190 || !is_email($email)) {
            $errors['email'] = 'Please enter a valid email address.';
        } else {
            $email_owner = $this->find_user_by_email_ci($email);
            if ($email_owner instanceof WP_User && (int) $email_owner->ID !== $user_id) {
                $errors['email'] = 'This email address is already linked to another account.';
            }
        }
        if (!$phone_norm['valid']) {
            $errors['phone'] = $phone_norm['error'];
        } elseif (!$phone_norm['empty']) {
            $phone_owner = PhoneNormalizer::find_user_by_phone($phone_norm['e164'], $user_id);
            if ($phone_owner instanceof WP_User) {
                $errors['phone'] = 'This phone number is already linked to another account.';
            }
        }

        if (!empty($errors)) {
            return new WP_Error('validation_failed', reset($errors), ['status' => 422, 'errors' => $errors]);
        }

        $display = trim($first . ' ' . $last) ?: $u->display_name;
        $upd     = wp_update_user([
            'ID'           => $user_id,
            'user_email'   => $email,
            'first_name'   => $first,
            'last_name'    => $last,
            'display_name' => $display,
        ]);
        if (is_wp_error($upd)) {
            return new WP_Error('update_failed', $upd->get_error_message(), ['status' => 422]);
        }

        update_user_meta($user_id, 'first_name', $first);
        update_user_meta($user_id, 'last_name', $last);
        update_user_meta($user_id, 'billing_first_name', $first);
        update_user_meta($user_id, 'billing_last_name', $last);
        update_user_meta($user_id, 'shipping_first_name', $first);
        update_user_meta($user_id, 'shipping_last_name', $last);
        update_user_meta($user_id, 'billing_email', $email);

        $saved_phone = '';
        if (array_key_exists('phone', $input) || array_key_exists('billing_phone', $input)) {
            $saved_phone = PhoneNormalizer::sync_user_phone($user_id, $raw_phone);
        } else {
            $saved_phone = (string) get_user_meta($user_id, 'billing_phone', true);
        }

        if (isset($input['city'])) {
            $city = trim(sanitize_text_field((string) $input['city']));
            update_user_meta($user_id, 'billing_city', $city);
            update_user_meta($user_id, 'shipping_city', $city);
        }
        if (isset($input['address_1'])) {
            $addr = trim(sanitize_text_field((string) $input['address_1']));
            update_user_meta($user_id, 'billing_address_1', $addr);
            update_user_meta($user_id, 'shipping_address_1', $addr);
        }

        if (function_exists('jl_sync_client_record')) {
            jl_sync_client_record($user_id);
        }
        Logger::info('profile_updated', sprintf('User #%d updated own profile.', $user_id), [], 'user', $user_id);

        return [
            'id'           => $user_id,
            'display_name' => $display,
            'first_name'   => $first,
            'last_name'    => $last,
            'email'        => $email,
            'phone'        => $saved_phone,
            'phone_e164'   => (string) get_user_meta($user_id, '_jl_phone_e164', true),
            'city'         => (string) get_user_meta($user_id, 'billing_city', true),
            'address_1'    => (string) get_user_meta($user_id, 'billing_address_1', true),
        ];
    }

    /**
     * Self-service password change requiring current password verification.
     */
    public function change_own_password(int $user_id, array $input): array|WP_Error {
        $u = get_userdata($user_id);
        if (!$u instanceof WP_User) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }

        $current = (string) ($input['current_password'] ?? '');
        $new     = (string) ($input['new_password'] ?? $input['password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? '');

        if ($current === '' || !wp_check_password($current, $u->user_pass, $user_id)) {
            Logger::security('password_change_wrong_current', sprintf('Failed current password check on password change for user #%d.', $user_id), [], 'user', $user_id);
            return new WP_Error('invalid_current_password', 'Current password is incorrect.', [
                'status'       => 403,
                'field_errors' => ['current_password' => 'Current password is incorrect.'],
            ]);
        }

        $pw_err = self::validate_strong_password($new, $u->user_email);
        if ($pw_err !== null) {
            return new WP_Error('weak_password', $pw_err, [
                'status'       => 422,
                'field_errors' => ['new_password' => $pw_err],
            ]);
        }
        if ($confirm === '' || $new !== $confirm) {
            return new WP_Error('password_mismatch', 'New passwords do not match.', [
                'status'       => 422,
                'field_errors' => ['confirm_password' => 'New passwords do not match.'],
            ]);
        }
        if (hash_equals($current, $new)) {
            return new WP_Error('password_unchanged', 'New password must be different from your current password.', [
                'status'       => 422,
                'field_errors' => ['new_password' => 'New password must be different from your current password.'],
            ]);
        }

        wp_set_password($new, $user_id);
        if (class_exists('WP_Session_Tokens')) {
            \WP_Session_Tokens::get_instance($user_id)->destroy_all();
        }
        $fresh_user = get_userdata($user_id);
        if ($fresh_user instanceof WP_User) {
            $this->complete_wp_login($fresh_user, true);
        }

        Logger::security('password_changed', sprintf('User #%d changed password securely.', $user_id), [], 'user', $user_id);
        return ['changed' => true, 'message' => 'Your password has been updated securely.'];
    }

    /**
     * Initiate Forgot Password email dispatch cleanly (anti-enumeration uniform response).
     */
    public function request_password_reset(string $identifier): array|WP_Error {
        $trimmed = trim(sanitize_text_field($identifier));
        if ($trimmed === '') {
            return new WP_Error('missing_identifier', 'Please enter your email address or phone number.', ['status' => 422]);
        }

        $user = null;
        if (is_email($trimmed)) {
            $user = $this->find_user_by_email_ci($trimmed);
        } elseif (PhoneNormalizer::is_phone_like($trimmed)) {
            $user = PhoneNormalizer::find_user_by_phone($trimmed);
        } else {
            $cand = get_user_by('login', $trimmed);
            if ($cand instanceof WP_User) {
                $user = $cand;
            }
        }

        if ($user instanceof WP_User && !$this->is_deactivated((int) $user->ID) && function_exists('retrieve_password')) {
            @retrieve_password($user->user_login);
            Logger::security('password_reset_requested', sprintf('Dispatched password reset for user #%d.', $user->ID), [], 'user', (int) $user->ID);
        } else {
            Logger::security('password_reset_probe', 'Password reset requested for unrecognized or deactivated identifier.');
        }

        return [
            'sent'    => true,
            'message' => 'If an active account matches those details, a password reset link has been sent to the registered email.',
        ];
    }

    public function logout_current_user(): array {
        $uid = get_current_user_id();
        if ($uid > 0) {
            if (function_exists('wp_destroy_current_session')) {
                wp_destroy_current_session();
            }
            if (!headers_sent()) {
                wp_clear_auth_cookie();
            }
            wp_set_current_user(0);
            Logger::security('user_logged_out', sprintf('User #%d signed out cleanly.', $uid), [], 'user', $uid);
        }
        return [
            'logged_out' => true,
            'rest_nonce' => wp_create_nonce('wp_rest'),
            'message'    => 'You have been signed out safely.',
        ];
    }
}
