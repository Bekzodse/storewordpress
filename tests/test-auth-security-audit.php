<?php
/**
 * AURUM Comprehensive Security, Authentication, Phone Normalization & RBAC E2E Audit Suite
 */

$wp_path = '/Users/macbookprom2pro/Downloads/jewelry-wp-local';
$_SERVER['HTTP_HOST']   = 'localhost:8080';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require_once $wp_path . '/wp-load.php';

$passed = 0;
$failed = 0;
function sec_assert(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

function sec_http(string $method, string $url, array $opts = []): array {
    $resp_headers = [];
    $headers      = $opts['headers'] ?? [];
    if (!array_filter($headers, fn($h) => stripos($h, 'X-Aurum-Test-IP:') === 0)) {
        $headers[] = 'X-Aurum-Test-IP: 198.51.100.222';
    }
    $headers[] = 'Accept: application/json';

    $ch = curl_init($url);
    $curl_opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_FOLLOWLOCATION => !empty($opts['follow']),
        CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$resp_headers) {
            $len   = strlen($h);
            $parts = explode(':', $h, 2);
            if (count($parts) === 2) {
                $resp_headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
        CURLOPT_TIMEOUT        => 20,
    ];
    if (!empty($opts['cookie_jar'])) {
        $curl_opts[CURLOPT_COOKIEFILE] = $opts['cookie_jar'];
        $curl_opts[CURLOPT_COOKIEJAR]  = $opts['cookie_jar'];
    }
    if (array_key_exists('json', $opts)) {
        $headers[]                    = 'Content-Type: application/json';
        $curl_opts[CURLOPT_POSTFIELDS] = wp_json_encode($opts['json']);
    } elseif (array_key_exists('form', $opts)) {
        $curl_opts[CURLOPT_POSTFIELDS] = http_build_query($opts['form']);
    }
    $curl_opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $curl_opts);
    $raw  = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'code'    => $code,
        'headers' => $resp_headers,
        'json'    => json_decode($raw, true),
        'raw'     => $raw,
    ];
}

echo "=== AURUM Security, Authentication, Phone Normalization & RBAC Audit Suite ===\n\n";

\Aurum\Core\Database\Migrator::instance()->run();
$fw       = \Aurum\Core\Security\RateLimiterFirewall::instance();
$orig_cfg = $fw->get_settings();
global $wpdb;
$sec_t = \Aurum\Core\Database\Migrator::instance()->table('security_blocks');

// Ensure isolated test IPs start clean & temporarily whitelist main E2E IP
foreach (['198.51.100.222', '198.51.100.231'] as $tip) {
    $wpdb->delete($sec_t, ['ip_address' => $tip], ['%s']);
    delete_transient('jl_rl_strikes_' . md5($tip));
    delete_transient('jl_rl_login_' . md5($tip));
    delete_transient('jl_rl_' . md5('auth_forgot_password|' . $tip));
}
foreach (['limit_login_retries', 'limit_login_lockouts', 'limit_login_retries_valid'] as $llar_opt) {
    $llar_val = get_option($llar_opt, []);
    if (is_array($llar_val)) {
        unset($llar_val['::1'], $llar_val['127.0.0.1'], $llar_val['']);
        update_option($llar_opt, $llar_val);
    }
}
$fw->save_settings(array_merge($orig_cfg, ['whitelist_ips' => trim(($orig_cfg['whitelist_ips'] ?? '') . "\n198.51.100.222")]));

$cleanup_users  = [];
$cleanup_orders = [];
$cleanup_emails = [];
$jars           = [];

try {
    // 1. Phone Normalization & Validation
    $p1 = \Aurum\Core\Auth\PhoneNormalizer::normalize('+998901234567');
    $p2 = \Aurum\Core\Auth\PhoneNormalizer::normalize('998 90 123-45-67');
    $p3 = \Aurum\Core\Auth\PhoneNormalizer::normalize('(90) 123.45.67');
    $p4 = \Aurum\Core\Auth\PhoneNormalizer::normalize('0901234567');
    sec_assert(
        $p1['valid'] && $p2['valid'] && $p3['valid'] && $p4['valid']
        && $p1['e164'] === '+998901234567'
        && $p2['e164'] === '+998901234567'
        && $p3['e164'] === '+998901234567'
        && $p4['e164'] === '+998901234567'
        && $p1['display'] === '+998 90 123 45 67',
        'PhoneNormalizer normalizes +998901234567, 998 90 123-45-67, (90) 123.45.67, and 0901234567 identically'
    );

    $bad_phones = ['abc123456', '+998 90 123', '12345', '000000000', '+99890123456<script>'];
    $all_bad_rejected = true;
    foreach ($bad_phones as $bp) {
        $r = \Aurum\Core\Auth\PhoneNormalizer::normalize($bp);
        if ($r['valid']) {
            $all_bad_rejected = false;
        }
    }
    sec_assert($all_bad_rejected, 'PhoneNormalizer rejects malformed lengths, junk letters, repeated zeros, and HTML payloads');

    // Fetch fresh guest restNonce + cookies from home page
    $jar_a  = '/tmp/aurum_sec_a_' . time() . '.cookies';
    $jar_b  = '/tmp/aurum_sec_b_' . time() . '.cookies';
    $jar_adm = '/tmp/aurum_sec_adm_' . time() . '.cookies';
    $jars   = [$jar_a, $jar_b, $jar_adm];

    $home = sec_http('GET', 'http://localhost:8080/', ['cookie_jar' => $jar_a]);
    preg_match('/"restNonce":"([^"]+)"/', $home['raw'], $nm);
    $guest_nonce = $nm[1] ?? '';
    sec_assert($guest_nonce !== '', 'Extracted valid guest REST CSRF nonce');

    // 2. REST Auth Validation & CSRF Checks (/auth/register)
    $no_csrf = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/register', [
        'json' => ['first_name' => 'A', 'last_name' => 'B', 'email' => 'x@example.com', 'password' => 'StrongPass1', 'confirm_password' => 'StrongPass1'],
    ]);
    sec_assert($no_csrf['code'] === 403 && ($no_csrf['json']['code'] ?? '') === 'invalid_csrf_nonce', 'POST /auth/register blocks missing CSRF nonce (403)');

    $weak_pw = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/register', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $guest_nonce],
        'json'       => ['first_name' => 'Zarina', 'last_name' => 'Ali', 'email' => 'weak_' . time() . '@example.com', 'billing_phone' => 'invalid_phone', 'password' => 'lowercase1', 'confirm_password' => 'lowercase1'],
    ]);
    sec_assert(
        $weak_pw['code'] === 422 && !empty($weak_pw['json']['field_errors']['password']) && !empty($weak_pw['json']['field_errors']['billing_phone']),
        'POST /auth/register rejects weak password (missing uppercase) and invalid phone with field_errors (422)',
        substr($weak_pw['raw'], 0, 180)
    );

    // 3. Valid Registration with Whitespace Email + Formatted Phone + Check Bcrypt/WP Hash & Secret Hygiene
    $ts      = time();
    $rand3   = str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);
    $email_a = "sec_user_a_{$ts}@example.com";
    $phone_a_raw = "90 771 2{$rand3[0]} {$rand3[1]}{$rand3[2]}";
    $pass_a  = 'AurumSec#2026!';
    $cleanup_emails[] = $email_a;

    $reg_a = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/register', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $guest_nonce],
        'json'       => [
            'first_name'       => 'Zarina',
            'last_name'        => 'Saidova',
            'email'            => '  ' . strtoupper($email_a) . '  ',
            'billing_phone'    => $phone_a_raw,
            'password'         => $pass_a,
            'confirm_password' => $pass_a,
        ],
    ]);
    $uid_a = (int) ($reg_a['json']['data']['user_id'] ?? 0);
    if ($uid_a > 0) {
        $cleanup_users[] = $uid_a;
    }
    $raw_reg = $reg_a['raw'];
    $u_a_obj = $uid_a ? get_userdata($uid_a) : null;
    sec_assert(
        $reg_a['code'] === 201
        && $uid_a > 0
        && ($reg_a['json']['data']['email'] ?? '') === $email_a
        && ($reg_a['json']['data']['phone_e164'] ?? '') !== ''
        && strpos($raw_reg, 'user_pass') === false
        && strpos($raw_reg, $pass_a) === false
        && ($u_a_obj instanceof WP_User && $u_a_obj->user_pass !== $pass_a && wp_check_password($pass_a, $u_a_obj->user_pass, $uid_a)),
        'Valid /auth/register normalizes email & E.164 phone, hashes password securely, and never exposes password/hash',
        substr($raw_reg, 0, 200)
    );

    // Duplicate email & duplicate phone (different formatting!) rejected cleanly
    $dup_phone_reg = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/register', [
        'cookie_jar' => $jar_b,
        'headers'    => ['X-WP-Nonce: ' . $guest_nonce],
        'json'       => [
            'first_name'       => 'Clone',
            'last_name'        => 'User',
            'email'            => "sec_clone_{$ts}@example.com",
            'billing_phone'    => '+998' . preg_replace('/\D+/', '', $phone_a_raw),
            'password'         => $pass_a,
            'confirm_password' => $pass_a,
        ],
    ]);
    sec_assert($dup_phone_reg['code'] === 409 && ($dup_phone_reg['json']['code'] ?? '') === 'duplicate_phone', 'Duplicate normalized E.164 phone blocked across formatting variants (409)', substr($dup_phone_reg['raw'], 0, 160));

    // Create User B cleanly via WordPress for IDOR & profile collision tests
    $email_b = "sec_user_b_{$ts}@example.com";
    $cleanup_emails[] = $email_b;
    $home_b = sec_http('GET', 'http://localhost:8080/', ['cookie_jar' => $jar_b]);
    preg_match('/"restNonce":"([^"]+)"/', $home_b['raw'], $nm_b);
    $nonce_b = $nm_b[1] ?? '';
    $reg_b = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/register', [
        'cookie_jar' => $jar_b,
        'headers'    => ['X-WP-Nonce: ' . $nonce_b],
        'json'       => [
            'first_name'       => 'Aziz',
            'last_name'        => 'Tursunov',
            'email'            => $email_b,
            'billing_phone'    => "+998 91 334 5{$rand3[0]} {$rand3[1]}{$rand3[2]}",
            'password'         => $pass_a,
            'confirm_password' => $pass_a,
        ],
    ]);
    $uid_b = (int) ($reg_b['json']['data']['user_id'] ?? 0);
    if ($uid_b > 0) {
        $cleanup_users[] = $uid_b;
    }

    // Extract fresh nonce for authenticated User A & test /me, PUT /me, POST /me/password, POST /auth/logout, Phone Login
    $home_a_auth = sec_http('GET', 'http://localhost:8080/', ['cookie_jar' => $jar_a]);
    preg_match('/"restNonce":"([^"]+)"/', $home_a_auth['raw'], $nm_a);
    $nonce_a = $nm_a[1] ?? '';

    $me_a = sec_http('GET', 'http://localhost:8080/wp-json/aurum/v1/me', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a, 'Origin: http://localhost:8080'],
    ]);
    sec_assert(
        $me_a['code'] === 200
        && (int) ($me_a['json']['data']['id'] ?? 0) === $uid_a
        && !empty($me_a['json']['data']['phone_e164'])
        && ($me_a['headers']['access-control-allow-origin'] ?? '') === 'http://localhost:8080'
        && ($me_a['headers']['access-control-allow-credentials'] ?? '') === 'true'
        && stripos($me_a['headers']['cache-control'] ?? '', 'no-store') !== false,
        'GET /me returns normalized profile + strict allowed CORS + no-store header',
        json_encode($me_a['headers'])
    );

    // Profile Update PUT /me + Password Change POST /me/password
    $upd_me = sec_http('PATCH', 'http://localhost:8080/wp-json/aurum/v1/me', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a],
        'json'       => ['first_name' => 'ZarinaX', 'city' => 'Samarkand', 'phone' => '99890772' . $rand3 . '1'],
    ]);
    sec_assert(
        $upd_me['code'] === 200 && ($upd_me['json']['data']['first_name'] ?? '') === 'ZarinaX' && ($upd_me['json']['data']['city'] ?? '') === 'Samarkand',
        'PATCH /me updates authenticated user profile cleanly without IDOR',
        substr($upd_me['raw'], 0, 160)
    );
    $phone_a_updated_e164 = (string) ($upd_me['json']['data']['phone_e164'] ?? '');

    $bad_cur_pw = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/me/password', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a],
        'json'       => ['current_password' => 'WrongCur#1', 'new_password' => 'NewStrong#2027', 'confirm_password' => 'NewStrong#2027'],
    ]);
    sec_assert($bad_cur_pw['code'] === 403 && ($bad_cur_pw['json']['code'] ?? '') === 'invalid_current_password', 'POST /me/password rejects wrong current password (403)');

    $pass_a_new = 'AurumNew#2027!';
    $good_pw_chg = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/me/password', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a],
        'json'       => ['current_password' => $pass_a, 'new_password' => $pass_a_new, 'confirm_password' => $pass_a_new],
    ]);
    sec_assert($good_pw_chg['code'] === 200 && !empty($good_pw_chg['json']['data']['changed']), 'POST /me/password verifies current password and updates hash securely (200)', substr($good_pw_chg['raw'], 0, 160));

    // Refresh User A nonce after session token rotation & test Logout
    $home_a2 = sec_http('GET', 'http://localhost:8080/', ['cookie_jar' => $jar_a]);
    preg_match('/"restNonce":"([^"]+)"/', $home_a2['raw'], $nm_a2);
    $nonce_a2 = $nm_a2[1] ?? '';

    // Test RBAC for Regular Customer User A + Core WP User Enum + IDOR Order Protection
    $enum_cust = sec_http('GET', 'http://localhost:8080/wp-json/wp/v2/users', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a2],
    ]);
    $adm_users_cust = sec_http('GET', 'http://localhost:8080/wp-json/aurum/v1/users', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a2],
    ]);
    $adm_360_cust = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/admin/products/generate-360-all', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a2],
        'json'       => [],
    ]);
    $wp_adm_cust = sec_http('GET', 'http://localhost:8080/wp-admin/admin.php?page=aurum-customers', ['cookie_jar' => $jar_a]);
    sec_assert(
        $enum_cust['code'] === 403 && $adm_users_cust['code'] === 403 && $adm_360_cust['code'] === 403 && $wp_adm_cust['code'] !== 200,
        'RBAC: Regular customer receives 403 on /wp/v2/users, /aurum/v1/users, /admin/products/generate-360-all, and cannot load wp-admin',
        "codes={$enum_cust['code']}/{$adm_users_cust['code']}/{$adm_360_cust['code']}/{$wp_adm_cust['code']}"
    );

    // IDOR Test: Create Order owned by User B, verify User A cannot fetch it via /me/orders/{id} or /checkout/receipt
    if (function_exists('wc_create_order') && $uid_b > 0) {
        $ord_b = wc_create_order(['customer_id' => $uid_b]);
        $ord_b->set_total(120);
        $ord_b->save();
        $oid_b = (int) $ord_b->get_id();
        $cleanup_orders[] = $oid_b;

        $idor_order = sec_http('GET', 'http://localhost:8080/wp-json/aurum/v1/me/orders/' . $oid_b, [
            'cookie_jar' => $jar_a,
            'headers'    => ['X-WP-Nonce: ' . $nonce_a2],
        ]);
        $idor_receipt = sec_http('GET', 'http://localhost:8080/wp-json/aurum/v1/checkout/receipt?order_id=' . $oid_b . '&key=' . rawurlencode((string) $ord_b->get_order_key()), [
            'cookie_jar' => $jar_a,
            'headers'    => ['X-WP-Nonce: ' . $nonce_a2],
        ]);
        $home_b2 = sec_http('GET', 'http://localhost:8080/', ['cookie_jar' => $jar_b]);
        preg_match('/"restNonce":"([^"]+)"/', $home_b2['raw'], $nm_b2);
        $own_order = sec_http('GET', 'http://localhost:8080/wp-json/aurum/v1/me/orders/' . $oid_b, [
            'cookie_jar' => $jar_b,
            'headers'    => ['X-WP-Nonce: ' . ($nm_b2[1] ?? '')],
        ]);
        sec_assert(
            $idor_order['code'] === 403 && $idor_receipt['code'] === 403 && $own_order['code'] === 200,
            'IDOR Protection: User A blocked (403) on User B order & receipt, while User B fetches own order (200)',
            "idor_ord={$idor_order['code']} idor_rec={$idor_receipt['code']} own={$own_order['code']}"
        );
    }

    // Logout & Verify Old Session Rejected (401)
    $logout_res = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/logout', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_a2],
        'json'       => [],
    ]);
    $after_logout_me = sec_http('GET', 'http://localhost:8080/wp-json/aurum/v1/me', [
        'cookie_jar' => $jar_a,
    ]);
    sec_assert(
        $logout_res['code'] === 200 && !empty($logout_res['json']['data']['logged_out']) && $after_logout_me['code'] === 401,
        'POST /auth/logout clears session completely; subsequent /me returns 401 Unauthorized',
        "logout={$logout_res['code']} after_me={$after_logout_me['code']}"
    );

    // Phone Login with Alternative Format + Whitespace Trimming + Wrong Password Safe Message
    $after_logout_home = sec_http('GET', 'http://localhost:8080/', ['cookie_jar' => $jar_a]);
    preg_match('/"restNonce":"([^"]+)"/', $after_logout_home['raw'], $nm_lo);
    $nonce_guest2 = $nm_lo[1] ?? '';

    $bad_login = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/login', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_guest2],
        'json'       => ['identifier' => $phone_a_updated_e164, 'password' => $pass_a], // old password should fail!
    ]);
    sec_assert(
        $bad_login['code'] === 401 && stripos($bad_login['json']['message'] ?? '', 'Invalid email/phone or password') !== false,
        'Invalid login (old password after change) returns safe 401 message without DB leaks'
    );

    $alt_phone_login = '  ' . substr($phone_a_updated_e164, 4) . '  '; // local 9-digit format with leading/trailing spaces!
    $phone_login = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/login', [
        'cookie_jar' => $jar_a,
        'headers'    => ['X-WP-Nonce: ' . $nonce_guest2],
        'json'       => ['identifier' => $alt_phone_login, 'password' => $pass_a_new],
    ]);
    sec_assert(
        $phone_login['code'] === 200 && (int) ($phone_login['json']['data']['user_id'] ?? 0) === $uid_a,
        'Phone Login succeeds using unformatted local 9-digit phone + whitespace trim + new password',
        json_encode(['alt' => $alt_phone_login, 'uid_a' => $uid_a, 'found_cli' => \Aurum\Core\Auth\PhoneNormalizer::find_user_by_phone($alt_phone_login)?->ID, 'e164' => $phone_a_updated_e164, 'resp' => $phone_login['json']])
    );

    // Forgot Password Anti-Enumeration + Rate Limit (isolated guest session & IP 198.51.100.231)
    $jar_fp = '/tmp/aurum_sec_fp_' . $ts . '.cookies';
    $jars[] = $jar_fp;
    $fp_home = sec_http('GET', 'http://localhost:8080/', ['cookie_jar' => $jar_fp]);
    preg_match('/"restNonce":"([^"]+)"/', $fp_home['raw'], $nm_fp);
    $nonce_fp = $nm_fp[1] ?? '';

    $fp_ok = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/forgot-password', [
        'cookie_jar' => $jar_fp,
        'headers'    => ['X-WP-Nonce: ' . $nonce_fp, 'X-Aurum-Test-IP: 198.51.100.231'],
        'json'       => ['identifier' => 'nobody_ever_' . $ts . '@example.com'],
    ]);
    $fp_429 = false;
    for ($k = 1; $k <= 6; $k++) {
        $r_fp = sec_http('POST', 'http://localhost:8080/wp-json/aurum/v1/auth/forgot-password', [
            'cookie_jar' => $jar_fp,
            'headers'    => ['X-WP-Nonce: ' . $nonce_fp, 'X-Aurum-Test-IP: 198.51.100.231'],
            'json'       => ['identifier' => $email_a],
        ]);
        if ($r_fp['code'] === 429) {
            $fp_429 = true;
        }
    }
    sec_assert(
        $fp_ok['code'] === 200 && $fp_429,
        'POST /auth/forgot-password gives anti-enumeration uniform 200 and rate limits at 429',
        "fp_ok={$fp_ok['code']} fp_429=" . ($fp_429 ? '1' : '0')
    );

    // 6. CORS Rejection on Foreign Origin + Security Headers + Guest WP User Enum + Malicious File Upload + CSV Sanitization + Secret Masking
    $evil_cors = sec_http('GET', 'http://localhost:8080/wp-json/aurum/v1/products?per_page=1', [
        'headers' => ['Origin: https://evil-attacker.example'],
    ]);
    $guest_enum = sec_http('GET', 'http://localhost:8080/wp-json/wp/v2/users');
    sec_assert(
        empty($evil_cors['headers']['access-control-allow-origin'])
        && ($evil_cors['headers']['x-content-type-options'] ?? '') === 'nosniff'
        && ($evil_cors['headers']['x-frame-options'] ?? '') === 'SAMEORIGIN'
        && !empty($evil_cors['headers']['content-security-policy'])
        && $guest_enum['code'] === 401,
        'Strict CORS drops untrusted origins, sends CSP/nosniff/SAMEORIGIN on REST, and blocks /wp/v2/users for guests (401)',
        'enum=' . $guest_enum['code']
    );

    $tmp_svg = '/tmp/aurum_evil_' . $ts . '.php.jpg';
    file_put_contents($tmp_svg, '<svg onload="alert(1)"></svg>');
    $bad_up = jl_validate_uploaded_image([
        'name'     => 'avatar.php.jpg',
        'tmp_name' => $tmp_svg,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($tmp_svg),
    ]);
    @unlink($tmp_svg);
    sec_assert(is_wp_error($bad_up), 'Upload filter rejects double-extension filenames & non-image payloads');

    // Secret Masking Audit on Admin Auth Settings (real ephemeral admin + non-vacuous sentinel secret)
    $orig_gsec = get_option('jl_google_client_secret', '');
    $sentinel_gsec = $orig_gsec !== '' ? (string) $orig_gsec : 'aurum-audit-sentinel-secret-' . $ts;
    if ($orig_gsec === '') {
        update_option('jl_google_client_secret', $sentinel_gsec, false);
    }
    $adm_login_name = 'sec_adm_' . $ts;
    $adm_pass       = 'AurumAdm#' . $ts . '!';
    $adm_uid        = wp_create_user($adm_login_name, $adm_pass, $adm_login_name . '@example.com');
    if (!is_wp_error($adm_uid) && (int) $adm_uid > 0) {
        $cleanup_users[] = (int) $adm_uid;
        (new WP_User((int) $adm_uid))->set_role('administrator');
    }
    $adm_login = sec_http('POST', 'http://localhost:8080/wp-login.php', [
        'cookie_jar' => $jar_adm,
        'follow'     => true,
        'headers'    => ['Cookie: wordpress_test_cookie=WP+Cookie+check'],
        'form'       => [
            'log'         => $adm_login_name,
            'pwd'         => $adm_pass,
            'wp-submit'   => 'Log In',
            'redirect_to' => 'http://localhost:8080/wp-admin/admin.php?page=aurum-store-auth-discount',
            'testcookie'  => '1',
        ],
    ]);
    $no_secret_leak = strpos($adm_login['raw'], $sentinel_gsec) === false;
    sec_assert(
        $adm_login['code'] === 200
        && strpos($adm_login['raw'], 'Store Auth') !== false
        && $no_secret_leak,
        'Admin Settings page authenticates real admin and renders Store Auth without exposing plaintext secret tokens',
        "code={$adm_login['code']} has_store_auth=" . (strpos($adm_login['raw'], 'Store Auth') !== false ? '1' : '0') . ' leak=' . ($no_secret_leak ? '0' : '1')
    );
} finally {
    if (isset($orig_gsec)) {
        update_option('jl_google_client_secret', $orig_gsec, false);
    }
    $fw->save_settings($orig_cfg);
    foreach (['198.51.100.222', '198.51.100.231'] as $tip) {
        $wpdb->delete($sec_t, ['ip_address' => $tip], ['%s']);
        delete_transient('jl_rl_strikes_' . md5($tip));
        delete_transient('jl_rl_login_' . md5($tip));
        delete_transient('jl_rl_' . md5('auth_forgot_password|' . $tip));
    }
    foreach (['limit_login_retries', 'limit_login_lockouts', 'limit_login_retries_valid'] as $llar_opt) {
        $llar_val = get_option($llar_opt, []);
        if (is_array($llar_val)) {
            unset($llar_val['::1'], $llar_val['127.0.0.1'], $llar_val['']);
            update_option($llar_opt, $llar_val);
        }
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($cleanup_users as $uid) {
        wp_delete_user((int) $uid);
    }
    foreach ($cleanup_orders as $oid) {
        wp_delete_post((int) $oid, true);
    }
    $ledger = get_option('jl_welcome_claimed_emails', []);
    if (is_array($ledger)) {
        foreach ($cleanup_emails as $em) {
            unset($ledger[hash('sha256', strtolower($em))]);
        }
        update_option('jl_welcome_claimed_emails', $ledger, false);
    }
    foreach ($jars as $j) {
        @unlink($j);
    }
}

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
