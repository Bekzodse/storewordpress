<?php
/**
 * WordPress Security Guard:
 * - Role-Based Access Control (custom capabilities + administrator/shop_manager grants)
 * - Secure credential resolution (Environment Variables / wp-config constants -> non-autoloaded option)
 * - Deactivated account login blocking & failed-login security logging
 * - Defensive HTTP security headers
 */

namespace Aurum\Core\Security;

use Aurum\Core\Logging\Logger;
use WP_Error;
use WP_User;

if (!defined('ABSPATH')) {
    exit;
}

final class SecurityGuard {
    public const CAPS = [
        'aurum_manage_store',
        'aurum_manage_products',
        'aurum_manage_orders',
        'aurum_manage_payments',
        'aurum_manage_users',
        'aurum_view_analytics',
    ];

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function register_hooks(): void {
        add_action('init', [$this, 'ensure_capabilities'], 3);
        add_action('init', [$this, 'configure_secure_php_cookies'], 1);
        add_filter('authenticate', [$this, 'block_deactivated_users'], 30, 3);
        add_action('wp_login_failed', [$this, 'log_failed_login'], 10, 2);
        add_action('send_headers', [$this, 'send_security_headers']);
        add_filter('rest_pre_dispatch', [$this, 'restrict_wp_core_user_enumeration'], 10, 3);
        add_action('rest_api_init', [$this, 'harden_rest_cors'], 20);
        add_filter('request_uri_items', [$this, 'allow_local_wp_login_redirect_uri'], 10);
        add_filter('query_string_items', [$this, 'allow_local_wp_login_redirect_qs'], 10);
    }

    /**
     * Block unauthenticated / non-admin user enumeration via /wp/v2/users endpoints.
     */
    public function restrict_wp_core_user_enumeration($result, $server, $request) {
        if ($result !== null) {
            return $result;
        }
        $route = is_object($request) && method_exists($request, 'get_route') ? (string) $request->get_route() : '';
        if (preg_match('#^/wp/v2/users(?:/|$)#', $route)) {
            if (!is_user_logged_in()) {
                return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
            }
            if (!current_user_can('list_users') && !current_user_can('manage_options')) {
                Logger::security('wp_user_enum_blocked', 'Blocked non-admin attempt to query /wp/v2/users.', ['user_id' => get_current_user_id()]);
                return new WP_Error('rest_forbidden', 'Administrator privileges required.', ['status' => 403]);
            }
        }
        return $result;
    }

    /**
     * Enforce strict allowlist CORS (never wildcard '*' with credentials) & security headers on REST responses.
     */
    public function harden_rest_cors(): void {
        remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
        add_filter('rest_pre_serve_request', [$this, 'serve_hardened_rest_headers'], 15, 4);
    }

    private function get_allowed_origins(): array {
        $origins = [];
        foreach ([home_url(), site_url()] as $u) {
            $p = wp_parse_url($u);
            if (!empty($p['scheme']) && !empty($p['host'])) {
                $origins[] = strtolower($p['scheme'] . '://' . $p['host'] . (!empty($p['port']) ? ':' . $p['port'] : ''));
            }
        }
        $extra = self::get_secret('AURUM_ALLOWED_ORIGINS', 'jl_allowed_origins', '');
        if ($extra !== '') {
            foreach (explode(',', $extra) as $item) {
                $item = strtolower(trim($item));
                if ($item !== '' && $item !== '*') {
                    $origins[] = rtrim($item, '/');
                }
            }
        }
        return array_values(array_unique($origins));
    }

    public function serve_hardened_rest_headers($served, $result, $request, $server) {
        if (!headers_sent()) {
            $origin = get_http_origin();
            if ($origin) {
                $norm_origin = strtolower(rtrim($origin, '/'));
                if (in_array($norm_origin, $this->get_allowed_origins(), true)) {
                    header('Access-Control-Allow-Origin: ' . esc_url_raw($origin));
                    header('Access-Control-Allow-Credentials: true');
                    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
                    header('Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce, X-Aurum-Auth-Nonce');
                    header('Access-Control-Expose-Headers: X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, Retry-After');
                    header('Vary: Origin', false);
                }
            }
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
            $route = is_object($request) && method_exists($request, 'get_route') ? (string) $request->get_route() : '';
            if (preg_match('#^/aurum/v1/(auth|me|checkout|users|payments|wc/payments|security)#', $route)) {
                header('Cache-Control: no-store, no-cache, must-revalidate, private');
                header('Pragma: no-cache');
            }
        }
        return $served;
    }

    /**
     * Allow WordPress's own /wp-admin/ -> /wp-login.php?redirect_to=http://localhost... redirect
     * without tripping BBQ Firewall's generic localhost query rule, while keeping all attack rules active.
     */
    private function is_same_host_local_wp_login_redirect(): bool {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (strpos($uri, '/wp-login.php') === false || empty($_GET['redirect_to'])) {
            return false;
        }
        $req_host = strtolower((string) wp_parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
        $red_host = strtolower((string) wp_parse_url(wp_unslash((string) $_GET['redirect_to']), PHP_URL_HOST));
        $red_path = (string) wp_parse_url(wp_unslash((string) $_GET['redirect_to']), PHP_URL_PATH);
        if ($req_host === '' || $red_host === '' || $req_host !== $red_host) {
            return false;
        }
        if (!in_array($req_host, ['localhost', '127.0.0.1'], true)) {
            return false;
        }
        return strpos($red_path, '/wp-admin') === 0 || $red_path === '/' || $red_path === '';
    }

    public function allow_local_wp_login_redirect_uri(array $items): array {
        if (!$this->is_same_host_local_wp_login_redirect()) {
            return $items;
        }
        return array_values(array_diff($items, ['(\/|%2f)localhost']));
    }

    public function allow_local_wp_login_redirect_qs(array $items): array {
        if (!$this->is_same_host_local_wp_login_redirect()) {
            return $items;
        }
        return array_values(array_diff($items, ['localhost', '127\.0\.0\.1', '(\/|%2f)(:|%3a)(\/|%2f)']));
    }

    /**
     * Harden PHP cookie & session runtime flags (HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode).
     */
    public function configure_secure_php_cookies(): void {
        if (headers_sent()) {
            return;
        }
        @ini_set('session.cookie_httponly', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.cookie_samesite', 'Lax');
        if (is_ssl()) {
            @ini_set('session.cookie_secure', '1');
        }
    }

    /**
     * Grant custom granular capabilities to Administrator (and store ops to Shop Manager).
     */
    public function ensure_capabilities(): void {
        if (get_option('jl_rbac_caps_version') === '1.0') {
            return;
        }
        $admin = get_role('administrator');
        if ($admin) {
            foreach (self::CAPS as $cap) {
                $admin->add_cap($cap);
            }
        }
        $shop_mgr = get_role('shop_manager');
        if ($shop_mgr) {
            foreach (['aurum_manage_products', 'aurum_manage_orders', 'aurum_manage_payments', 'aurum_view_analytics'] as $cap) {
                $shop_mgr->add_cap($cap);
            }
        }
        update_option('jl_rbac_caps_version', '1.0', false);
    }

    /**
     * Independent backend capability check (never rely on UI button hiding).
     */
    public static function can(string $capability = 'aurum_manage_store'): bool {
        if (!is_user_logged_in()) {
            return false;
        }
        return current_user_can('manage_options') || current_user_can($capability);
    }

    /**
     * Resolve sensitive credentials securely:
     * 1. PHP Constant (e.g. wp-config.php)
     * 2. Server Environment Variable (getenv / $_ENV)
     * 3. Non-autoloaded WordPress option fallback
     */
    public static function get_secret(string $env_name, string $option_name, string $default = ''): string {
        if ($env_name !== '' && defined($env_name)) {
            $val = (string) constant($env_name);
            if ($val !== '') {
                return $val;
            }
        }
        if ($env_name !== '') {
            $env = getenv($env_name);
            if ($env !== false && $env !== '') {
                return (string) $env;
            }
            if (!empty($_ENV[$env_name])) {
                return (string) $_ENV[$env_name];
            }
        }
        $opt = get_option($option_name, $default);
        return is_string($opt) ? $opt : $default;
    }

    /**
     * Prevent deactivated user accounts from authenticating into WordPress or WooCommerce.
     */
    public function block_deactivated_users($user, $username, $password) {
        if ($user instanceof WP_User) {
            $status = (string) get_user_meta($user->ID, '_jl_account_status', true);
            if ($status === 'deactivated') {
                Logger::security('login_blocked_deactivated', sprintf('Blocked login for deactivated user #%d (%s).', $user->ID, $user->user_login), ['user_id' => $user->ID], 'user', $user->ID);
                return new WP_Error('account_deactivated', 'Your account has been deactivated. Please contact AURUM support.', ['status' => 403]);
            }
        }
        return $user;
    }

    public function log_failed_login($username, $error = null): void {
        Logger::security('login_failed', sprintf('Failed login attempt for username "%s".', sanitize_user((string) $username)), [
            'reason' => $error instanceof WP_Error ? $error->get_error_code() : 'invalid_credentials',
        ]);
    }

    public function send_security_headers(): void {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 1; mode=block');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (strpos($uri, '/my-account') !== false || strpos($uri, '/wp-login.php') !== false || strpos($uri, '/checkout') !== false) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }
        if (is_ssl()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
