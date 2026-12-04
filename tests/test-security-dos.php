<?php
/**
 * AURUM Security, DoS Shield, Per-IP REST API Rate Limiting & Brute-Force Lockout E2E Test Suite
 */

$wp_path = '/Users/macbookprom2pro/Downloads/jewelry-wp-local';
$_SERVER['HTTP_HOST']   = 'localhost:8080';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require_once $wp_path . '/wp-load.php';

$passed = 0;
$failed = 0;
function t_sec($cond, $label, $detail = '') {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

function http_req(string $url, array $headers = [], string $method = 'GET', string $body = ''): array {
    $resp_headers = [];
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$resp_headers) {
            $len = strlen($h);
            $parts = explode(':', $h, 2);
            if (count($parts) === 2) {
                $resp_headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
        CURLOPT_TIMEOUT => 15,
    ];
    if ($body !== '') {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $opts);
    $raw  = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'headers' => $resp_headers, 'body' => $raw];
}

echo "=== AURUM Security, DoS Shield & API Rate-Limiting E2E Suite ===\n\n";

// Ensure migrations applied
\Aurum\Core\Database\Migrator::instance()->run();
$fw = \Aurum\Core\Security\RateLimiterFirewall::instance();

// 1. Verify Security Layers & DB Table
$stats = $fw->get_security_stats();
t_sec(!empty($stats['plugins_active']['aurum_firewall']), 'AURUM RateLimiterFirewall engine is active');
t_sec(!empty($stats['plugins_active']['limit_login_attempts']), 'Plugin "Limit Login Attempts Reloaded" is active');
t_sec(!empty($stats['plugins_active']['bbq_firewall']), 'Plugin "BBQ Firewall" (block-bad-queries) is active');

global $wpdb;
$sec_table = \Aurum\Core\Database\Migrator::instance()->table('security_blocks');
$cnt       = $wpdb->get_var("SELECT COUNT(*) FROM {$sec_table}");
t_sec($wpdb->last_error === '' && $cnt !== null, 'Database table wp_jl_security_blocks created cleanly via dbDelta()');

// 2. Verify Enhanced HTTP Security Headers on live Home page
$home = http_req('http://localhost:8080/', ['X-Aurum-Test-IP: 198.51.100.11']);
t_sec(
    $home['code'] === 200
    && ($home['headers']['x-content-type-options'] ?? '') === 'nosniff'
    && ($home['headers']['x-frame-options'] ?? '') === 'SAMEORIGIN'
    && !empty($home['headers']['permissions-policy']),
    'Live storefront sends hardened HTTP security headers (nosniff, SAMEORIGIN, Permissions-Policy)'
);

// 3. Verify XML-RPC DDoS Amplification Blocked
$xmlrpc = http_req('http://localhost:8080/xmlrpc.php', ['X-Aurum-Test-IP: 198.51.100.12'], 'POST', '<methodCall><methodName>system.listMethods</methodName></methodCall>');
t_sec(in_array($xmlrpc['code'], [403, 405], true), 'XML-RPC DDoS amplification endpoint is blocked (' . $xmlrpc['code'] . ')');

// 4. Verify WAF Bad-Query (SQLi) & Author Enumeration Blocked
$sqli = http_req('http://localhost:8080/?s=1+UNION+SELECT+user_pass+FROM+wp_users', ['X-Aurum-Test-IP: 198.51.100.13']);
t_sec($sqli['code'] === 403, 'WAF blocks SQLi UNION SELECT probe in query string (403)', 'code=' . $sqli['code']);

$auth_enum = http_req('http://localhost:8080/?author=1', ['X-Aurum-Test-IP: 198.51.100.14']);
t_sec($auth_enum['code'] === 403, 'Author enumeration scan (?author=1) is blocked (403)', 'code=' . $auth_enum['code']);

// 5. Per-IP REST API Rate Limiting + Automatic IP Ban Escalation
$orig_settings = $fw->get_settings();
// Temporarily lower api_read_per_min to 5 & ban_strikes to 2 for deterministic fast live HTTP test
$fw->save_settings(array_merge($orig_settings, [
    'enabled'              => 1,
    'api_read_per_min'     => 5,
    'ban_strikes'          => 2,
    'ban_duration_minutes' => 15,
]));

$attacker_ip = '198.51.100.77';
// Clear any prior test state for attacker IP
$wpdb->delete($sec_table, ['ip_address' => $attacker_ip], ['%s']);
delete_transient('jl_rl_strikes_' . md5($attacker_ip));

$first_ok   = null;
$got_429    = false;
$auto_banned = false;
for ($i = 1; $i <= 8; $i++) {
    $r = http_req('http://localhost:8080/wp-json/aurum/v1/categories', ['X-Aurum-Test-IP: ' . $attacker_ip]);
    if ($i === 1) {
        $first_ok = $r;
    }
    if ($r['code'] === 429) {
        $got_429 = true;
    }
}

t_sec(
    $first_ok && $first_ok['code'] === 200 && isset($first_ok['headers']['x-ratelimit-limit'], $first_ok['headers']['x-ratelimit-remaining']),
    'Normal REST API call returns 200 with X-RateLimit-Limit & X-RateLimit-Remaining headers'
);
t_sec($got_429, 'Excessive REST API requests from one IP immediately trigger HTTP 429 Too Many Requests');

$active_block = $fw->get_active_block($attacker_ip);
t_sec(!empty($active_block) && $active_block['ip_address'] === $attacker_ip, 'Repeated API abuse automatically bans IP into wp_jl_security_blocks');

// Verify banned IP is blocked on BOTH storefront pages AND other API endpoints
$banned_home = http_req('http://localhost:8080/', ['X-Aurum-Test-IP: ' . $attacker_ip]);
$banned_api  = http_req('http://localhost:8080/wp-json/aurum/v1/products', ['X-Aurum-Test-IP: ' . $attacker_ip]);
t_sec($banned_home['code'] === 429 && $banned_api['code'] === 429, 'Auto-banned IP is rejected across storefront AND all REST endpoints (429)');

// 6. Admin REST API Unblock Immediately Restores Access
wp_set_current_user(1);
$req_unblock  = new WP_REST_Request('DELETE', '/aurum/v1/security/blocks/' . (int) $active_block['id']);
$resp_unblock = rest_get_server()->dispatch($req_unblock);
t_sec($resp_unblock->get_status() === 200 && $fw->get_active_block($attacker_ip) === null, 'Admin REST DELETE /security/blocks/{id} unblocks IP cleanly');

// Restore original production settings
$fw->save_settings($orig_settings);
$after_unblock = http_req('http://localhost:8080/wp-json/aurum/v1/products?per_page=1', ['X-Aurum-Test-IP: ' . $attacker_ip]);
t_sec($after_unblock['code'] === 200, 'Unblocked IP immediately regains normal HTTP 200 access');

// 7. Login Brute-Force Lockout Test (using isolated IP 198.51.100.88)
$brute_ip = '198.51.100.88';
$_SERVER['HTTP_X_AURUM_TEST_IP'] = $brute_ip;
$wpdb->delete($sec_table, ['ip_address' => $brute_ip], ['%s']);
delete_transient('jl_rl_login_' . md5($brute_ip));

for ($k = 1; $k <= 5; $k++) {
    $fw->record_failed_login_attempt('nonexistent_attacker');
}
$brute_block = $fw->get_active_block($brute_ip);
$lock_check  = $fw->guard_login_lockout(null, 'Admin9655', 'Admin5596');
t_sec(
    !empty($brute_block) && is_wp_error($lock_check) && $lock_check->get_error_code() === 'ip_login_locked',
    '5 failed login attempts trigger automatic IP brute-force lockout (ip_login_locked)'
);
if (!empty($brute_block['id'])) {
    $fw->unblock_ip((int) $brute_block['id']);
}
unset($_SERVER['HTTP_X_AURUM_TEST_IP']);

// 8. Verify Admin Security & Firewall Dashboard Screen Loads Cleanly
foreach (['limit_login_retries', 'limit_login_lockouts', 'limit_login_retries_valid'] as $llar_opt) {
    $llar_val = get_option($llar_opt, []);
    if (is_array($llar_val)) {
        unset($llar_val['::1'], $llar_val['127.0.0.1'], $llar_val['']);
        update_option($llar_opt, $llar_val);
    }
}
$sec_adm_login = 'aurum_sec_dash_adm_' . time();
$sec_adm_pass  = 'AurumSecDash#' . time() . '!';
$sec_adm_uid   = wp_insert_user([
    'user_login' => $sec_adm_login,
    'user_email' => $sec_adm_login . '@example.com',
    'user_pass'  => $sec_adm_pass,
    'role'       => 'administrator',
]);
$adm_jar = '/tmp/aurum_sec_adm_' . time() . '.cookies';
$ch = curl_init('http://localhost:8080/wp-login.php');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'log'         => $sec_adm_login,
        'pwd'         => $sec_adm_pass,
        'wp-submit'   => 'Log In',
        'redirect_to' => 'http://localhost:8080/wp-admin/admin.php?page=aurum-security',
        'testcookie'  => '1',
    ]),
    CURLOPT_COOKIE         => 'wordpress_test_cookie=WP+Cookie+check',
    CURLOPT_COOKIEJAR      => $adm_jar,
    CURLOPT_COOKIEFILE     => $adm_jar,
    CURLOPT_FOLLOWLOCATION => true,
]);
$sec_html = (string) curl_exec($ch);
$sec_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
@unlink($adm_jar);
if (!is_wp_error($sec_adm_uid) && (int) $sec_adm_uid > 0) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user((int) $sec_adm_uid);
}

t_sec(
    $sec_code === 200
    && strpos($sec_html, 'Security, DoS Shield') !== false
    && strpos($sec_html, 'Active Blocked IPs') !== false
    && strpos($sec_html, 'API Rate-Limiting') !== false,
    'Admin Security & Firewall Dashboard (/wp-admin/admin.php?page=aurum-security) renders cleanly'
);

// Clean up any test strike transients
foreach (['198.51.100.11', '198.51.100.12', '198.51.100.13', '198.51.100.14', '198.51.100.77', '198.51.100.88'] as $tip) {
    $wpdb->delete($sec_table, ['ip_address' => $tip], ['%s']);
    delete_transient('jl_rl_strikes_' . md5($tip));
    delete_transient('jl_rl_login_' . md5($tip));
}

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
