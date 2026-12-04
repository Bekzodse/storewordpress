<?php
/**
 * AURUM Live HTTP REST API Exhaustive Verification Suite
 * Calls EVERY custom endpoint under http://localhost:8080/wp-json/aurum/v1/* over real HTTP
 * (both Guest and Authenticated Admin via wp-login cookie + X-WP-Nonce) and verifies exact status codes,
 * JSON schema, CRUD round-trips, and clean teardown.
 */

$wp_path = '/Users/macbookprom2pro/Downloads/jewelry-wp-local';
$_SERVER['HTTP_HOST']   = 'localhost:8080';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require_once $wp_path . '/wp-load.php';

$base   = 'http://localhost:8080/wp-json/aurum/v1';
$passed = 0;
$failed = 0;

function api_assert(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

function live_call(string $method, string $path, array $opts = []): array {
    global $base;
    $url     = $base . $path;
    $headers = ['Accept: application/json', 'X-Aurum-Test-IP: 198.51.100.201'];
    if (!empty($opts['nonce'])) {
        $headers[] = 'X-WP-Nonce: ' . $opts['nonce'];
    }
    if (!empty($opts['headers'])) {
        $headers = array_merge($headers, $opts['headers']);
    }

    $ch = curl_init($url);
    $curl_opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 20,
    ];
    if (!empty($opts['cookie_jar'])) {
        $curl_opts[CURLOPT_COOKIEFILE] = $opts['cookie_jar'];
        $curl_opts[CURLOPT_COOKIEJAR]  = $opts['cookie_jar'];
    }
    if (array_key_exists('raw_body', $opts)) {
        $headers[]                    = 'Content-Type: application/json';
        $curl_opts[CURLOPT_HTTPHEADER] = $headers;
        $curl_opts[CURLOPT_POSTFIELDS] = $opts['raw_body'];
    } elseif (array_key_exists('json', $opts)) {
        $headers[]                    = 'Content-Type: application/json';
        $curl_opts[CURLOPT_HTTPHEADER] = $headers;
        $curl_opts[CURLOPT_POSTFIELDS] = wp_json_encode($opts['json']);
    } elseif (!empty($opts['multipart'])) {
        $curl_opts[CURLOPT_POSTFIELDS] = $opts['multipart'];
    }

    curl_setopt_array($ch, $curl_opts);
    $raw  = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = json_decode($raw, true);
    return ['code' => $code, 'data' => $data, 'raw' => $raw];
}

// Clear any test IP rate bucket before running
global $wpdb;
$sec_t = \Aurum\Core\Database\Migrator::instance()->table('security_blocks');
$wpdb->delete($sec_t, ['ip_address' => '198.51.100.201'], ['%s']);
delete_transient('jl_rl_strikes_' . md5('198.51.100.201'));
// Whitelist test IP temporarily so running 45+ live API calls in 3 seconds does not trip 15/min write limit
$fw       = \Aurum\Core\Security\RateLimiterFirewall::instance();
$orig_cfg = $fw->get_settings();
$fw->save_settings(array_merge($orig_cfg, ['whitelist_ips' => trim(($orig_cfg['whitelist_ips'] ?? '') . "\n198.51.100.201")]));

echo "=== AURUM Live HTTP REST API Exhaustive Verification ===\n\n";

// 1. Authenticate as ephemeral administrator over live HTTP and grab real wp_rest nonce
foreach (['limit_login_retries', 'limit_login_lockouts', 'limit_login_retries_valid'] as $llar_opt) {
    $llar_val = get_option($llar_opt, []);
    if (is_array($llar_val)) {
        unset($llar_val['::1'], $llar_val['127.0.0.1'], $llar_val['']);
        update_option($llar_opt, $llar_val);
    }
}
$live_adm_login = 'aurum_live_adm_' . time();
$live_adm_pass  = 'AurumLiveAdm#' . time() . '!';
$live_adm_uid   = wp_insert_user([
    'user_login' => $live_adm_login,
    'user_email' => $live_adm_login . '@example.com',
    'user_pass'  => $live_adm_pass,
    'role'       => 'administrator',
]);
$jar = '/tmp/aurum_live_api_' . time() . '.cookies';
$ch  = curl_init('http://localhost:8080/wp-login.php');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'log'         => $live_adm_login,
        'pwd'         => $live_adm_pass,
        'wp-submit'   => 'Log In',
        'redirect_to' => 'http://localhost:8080/',
        'testcookie'  => '1',
    ]),
    CURLOPT_COOKIE         => 'wordpress_test_cookie=WP+Cookie+check',
    CURLOPT_COOKIEJAR      => $jar,
    CURLOPT_COOKIEFILE     => $jar,
    CURLOPT_FOLLOWLOCATION => true,
]);
$home_html = (string) curl_exec($ch);
unset($ch); // Flush login cookies to $jar before subsequent curl calls
preg_match('/"restNonce":"([^"]+)"/', $home_html, $nm);
$nonce = $nm[1] ?? '';
api_assert($nonce !== '', 'Authenticated via live /wp-login.php and extracted X-WP-Nonce');

$adm = ['cookie_jar' => $jar, 'nonce' => $nonce];

// 2. PUBLIC GET ENDPOINTS (Guest)
$pub_gets = [
    '/products?per_page=3&sort=price-asc',
    '/categories',
    '/sections',
    '/sections/visibility',
    '/boutiques',
    '/wishlist',
    '/buyback-rates',
];
foreach ($pub_gets as $ep) {
    $r = live_call('GET', $ep);
    api_assert($r['code'] === 200 && is_array($r['data']) && !empty($r['data']['success']), "PUBLIC GET {$ep} => 200 OK", "code={$r['code']}");
}

// 3. AUTH GUARD CHECK (Guest must receive 401 on protected endpoints)
foreach (['/me', '/users', '/orders', '/payments', '/wc/payments', '/wc/analytics', '/dashboard/executive', '/dashboard/stats', '/logs', '/security/status'] as $ep) {
    $r = live_call('GET', $ep);
    api_assert($r['code'] === 401, "GUEST GET {$ep} => 401 Unauthorized", "code={$r['code']}");
}

// 4. ADMIN GET ENDPOINTS (All return 200 OK with valid JSON envelope)
$adm_gets = [
    '/me',
    '/users',
    '/orders',
    '/payments',
    '/wc/payments',
    '/wc/analytics',
    '/analytics/financial',
    '/dashboard/executive',
    '/dashboard/stats',
    '/inquiries',
    '/media',
    '/logs',
    '/security/status',
    '/security/blocks',
];
foreach ($adm_gets as $ep) {
    $r = live_call('GET', $ep, $adm);
    api_assert($r['code'] === 200 && is_array($r['data']) && !empty($r['data']['success']), "ADMIN GET {$ep} => 200 OK", "code={$r['code']} raw=" . substr($r['raw'], 0, 140));
}

// 5. FULL LIVE CRUD ROUND-TRIPS OVER HTTP
$ts = time();

// 5.1 Products: POST -> GET/{id} -> PATCH/{id} -> DELETE/{id}
$p_post = live_call('POST', '/products', array_merge($adm, ['json' => [
    'sku' => 'LIVE-API-' . $ts, 'name_en' => 'Live API Ring 750', 'category_slug' => 'rings', 'price_uzs' => 8900000, 'proba' => '750', 'weight_grams' => 3.4,
]]));
$pid = (int) ($p_post['data']['data']['id'] ?? 0);
api_assert($p_post['code'] === 201 && $pid > 0, "POST /products => 201 Created (#{$pid})", "code={$p_post['code']}");

$p_get   = live_call('GET', "/products/{$pid}");
$p_patch = live_call('PATCH', "/products/{$pid}", array_merge($adm, ['json' => ['price_uzs' => 9100000]]));
api_assert($p_get['code'] === 200 && $p_patch['code'] === 200 && (float) ($p_patch['data']['data']['price_uzs'] ?? 0) === 9100000.0, "GET & PATCH /products/{$pid} => 200 OK");

// 5.2 Wishlist: POST -> GET -> DELETE/{pid}
$w_add = live_call('POST', '/wishlist', array_merge($adm, ['json' => ['product_id' => $pid]]));
$w_del = live_call('DELETE', "/wishlist/{$pid}", $adm);
api_assert($w_add['code'] === 200 && $w_del['code'] === 200, "POST & DELETE /wishlist/{$pid} => 200 OK");

// Delete temp product
$p_del = live_call('DELETE', "/products/{$pid}", $adm);
api_assert($p_del['code'] === 200, "DELETE /products/{$pid} => 200 OK");

// 5.3 Categories: POST -> PATCH -> DELETE
$c_post = live_call('POST', '/categories', array_merge($adm, ['json' => ['name' => 'Live API Cat ' . $ts, 'slug' => 'live-api-cat-' . $ts]]));
$cid    = (int) ($c_post['data']['data']['id'] ?? 0);
$c_put  = live_call('PATCH', "/categories/{$cid}", array_merge($adm, ['json' => ['name' => 'Updated API Cat', 'slug' => 'live-api-cat-' . $ts]]));
$c_del  = live_call('DELETE', "/categories/{$cid}", $adm);
api_assert($c_post['code'] === 201 && $c_put['code'] === 200 && $c_del['code'] === 200, "POST, PATCH & DELETE /categories => 201/200/200");

// 5.4 Sections: POST -> PATCH -> DELETE
$s_post = live_call('POST', '/sections', array_merge($adm, ['json' => ['section_key' => 'promo_banner', 'slug' => 'live-sec-' . $ts, 'title' => 'Live Banner', 'is_active' => 1]]));
$sid    = (int) ($s_post['data']['data']['id'] ?? 0);
$s_put  = live_call('PATCH', "/sections/{$sid}", array_merge($adm, ['json' => ['section_key' => 'promo_banner', 'slug' => 'live-sec-' . $ts, 'title' => 'Updated Banner', 'is_active' => 1]]));
$s_del  = live_call('DELETE', "/sections/{$sid}", $adm);
api_assert($s_post['code'] === 201 && $s_put['code'] === 200 && $s_del['code'] === 200, "POST, PATCH & DELETE /sections => 201/200/200");

// 5.5 Boutiques: POST -> PATCH -> DELETE
$b_post = live_call('POST', '/boutiques', array_merge($adm, ['json' => ['name' => 'Live Salon ' . $ts, 'slug' => 'live-salon-' . $ts, 'address' => 'Tashkent Center', 'is_active' => 1]]));
$bid    = (int) ($b_post['data']['data']['id'] ?? 0);
$b_put  = live_call('PATCH', "/boutiques/{$bid}", array_merge($adm, ['json' => ['name' => 'Updated Salon', 'slug' => 'live-salon-' . $ts, 'address' => 'Tashkent Center', 'is_active' => 1]]));
$b_del  = live_call('DELETE', "/boutiques/{$bid}", $adm);
api_assert($b_post['code'] === 201 && $b_put['code'] === 200 && $b_del['code'] === 200, "POST, PATCH & DELETE /boutiques => 201/200/200");

// 5.6 Inquiries: Public POST -> Admin PATCH -> Admin DELETE
$i_post = live_call('POST', '/inquiries', ['json' => ['form_type' => 'contact', 'full_name' => 'API Client', 'phone' => '+998 90 321 12 34', 'message' => 'Live API test ' . $ts]]);
$iid    = (int) ($i_post['data']['data']['id'] ?? 0);
$i_put  = live_call('PATCH', "/inquiries/{$iid}", array_merge($adm, ['json' => ['status' => 'resolved']]));
$i_del  = live_call('DELETE', "/inquiries/{$iid}", $adm);
api_assert($i_post['code'] === 201 && $i_put['code'] === 200 && $i_del['code'] === 200, "PUBLIC POST + ADMIN PATCH/DELETE /inquiries => 201/200/200");

// 5.7 Media Upload: POST multipart -> DELETE
$png     = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
$tmp_png = '/tmp/aurum_api_img_' . $ts . '.png';
file_put_contents($tmp_png, $png);
$m_post = live_call('POST', '/media', array_merge($adm, ['multipart' => [
    'image'      => new CURLFile($tmp_png, 'image/png', 'live-test.png'),
    'usage_type' => 'banner',
    'title'      => 'Live API Upload',
]]));
$mid   = (int) ($m_post['data']['data']['id'] ?? 0);
$m_del = $mid > 0 ? live_call('DELETE', "/media/{$mid}", $adm) : ['code' => 0];
@unlink($tmp_png);
api_assert($m_post['code'] === 201 && $m_del['code'] === 200, "POST multipart & DELETE /media => 201/200", "post={$m_post['code']} del={$m_del['code']}");

// 5.8 Users: POST -> GET/{id} -> PATCH/{id} + cleanup
$u_post = live_call('POST', '/users', array_merge($adm, ['json' => [
    'username' => 'live_u_' . $ts, 'email' => 'live_u_' . $ts . '@example.com', 'password' => 'LiveApiPass#2026', 'first_name' => 'Live', 'last_name' => 'User', 'role' => 'customer',
]]));
$uid   = (int) ($u_post['data']['data']['id'] ?? 0);
$u_get = $uid > 0 ? live_call('GET', "/users/{$uid}", $adm) : ['code' => 0];
$u_put = $uid > 0 ? live_call('PATCH', "/users/{$uid}", array_merge($adm, ['json' => ['city' => 'Bukhara']])) : ['code' => 0];
api_assert($u_post['code'] === 201 && $u_get['code'] === 200 && $u_put['code'] === 200, "POST, GET & PATCH /users => 201/200/200");
if ($uid > 0) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($uid);
}

// 5.9 Payments DELETE forbidden (403) + Security Blocks POST -> DELETE + Webhook unsigned (403)
$pay_del = live_call('DELETE', '/payments/1', $adm);
api_assert($pay_del['code'] === 403, "DELETE /payments/1 => 403 Forbidden (financial protection)");

$sb_post = live_call('POST', '/security/blocks', array_merge($adm, ['json' => ['ip_address' => '198.51.100.250', 'reason' => 'API test', 'duration_minutes' => 5]]));
$sbid    = (int) ($sb_post['data']['data']['id'] ?? 0);
$sb_del  = $sbid > 0 ? live_call('DELETE', "/security/blocks/{$sbid}", $adm) : ['code' => 0];
api_assert($sb_post['code'] === 201 && $sb_del['code'] === 200, "POST & DELETE /security/blocks => 201/200");

$wh_bad = live_call('POST', '/webhooks/payment', ['json' => ['order_id' => 1, 'event' => 'payment.succeeded', 'amount_uzs' => 1000]]);
api_assert($wh_bad['code'] === 403, "POST /webhooks/payment (unsigned) => 403 Forbidden");

// Restore firewall settings & clean temp admin + cookies
if (!is_wp_error($live_adm_uid) && (int) $live_adm_uid > 0) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user((int) $live_adm_uid);
}
$fw->save_settings($orig_cfg);
@unlink($jar);

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
