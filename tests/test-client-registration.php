<?php
/**
 * Comprehensive E2E Test:
 *  1. Modern Login & Registration Form (/my-account/) with First Name, Last Name, Email, Password & Confirm Password + Google OAuth buttons
 *  2. Server-side Confirm Password validation & Strict One-Account-Per-Email enforcement (case-insensitive)
 *  3. WordPress (wp_users, wp_usermeta), WooCommerce customer fields & wp_jl_clients synchronization
 *  4. 10% Welcome Discount automatic issuance (native WC_Coupon locked to email, single-use, anti-abuse ledger)
 *  5. Google OAuth 2.0 verified profile registration (with avatar sync + 10% welcome discount),
 *     safe linking to existing email (zero duplicate accounts, zero duplicate 10% discount),
 *     unverified email rejection & admin auto-link protection
 *  6. Live Admin Dashboard & Users Tracking verification
 */

$wp_path = '/Users/macbookprom2pro/Downloads/jewelry-wp-local';
$_SERVER['HTTP_HOST']   = 'localhost:8080';
$_SERVER['REQUEST_URI'] = '/my-account/';
define('WP_USE_THEMES', false);
require_once $wp_path . '/wp-load.php';

$passed = 0;
$failed = 0;
function t_ok($cond, $label, $detail = '') {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

echo "=== AURUM Auth, Google OAuth, 10% Welcome Discount & Admin Tracking E2E Test ===\n\n";

// Ensure schema 3.3.0 migration ran cleanly
\Aurum\Core\Database\Migrator::instance()->run();

$oauth   = \Aurum\Core\Auth\GoogleOAuthService::instance();
$welcome = \Aurum\Core\Promotions\WelcomeDiscountService::instance();
$svc     = \Aurum\Core\Users\UserOrderService::instance();

// 1. Fetch live /my-account/ HTML and verify upgraded Auth UI + Google OAuth buttons + Footer Privé
$cookie_jar = '/tmp/aurum_reg_test_' . time() . '.cookies';
$ch = curl_init('http://localhost:8080/my-account/');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEJAR      => $cookie_jar,
    CURLOPT_COOKIEFILE     => $cookie_jar,
    CURLOPT_FOLLOWLOCATION => true,
]);
$html = (string) curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

t_ok($code === 200, 'Live /my-account/ returns HTTP 200');
t_ok(strpos($html, 'name="first_name"') !== false, 'Registration form contains First Name (first_name) field');
t_ok(strpos($html, 'name="last_name"') !== false, 'Registration form contains Last Name (last_name) field');
t_ok(strpos($html, 'name="email"') !== false, 'Registration form contains Email (email) field');
t_ok(strpos($html, 'name="password"') !== false, 'Registration form contains Password field');
t_ok(strpos($html, 'name="confirm_password"') !== false, 'Registration form contains Confirm Password field');
t_ok(substr_count($html, 'jl-google-btn') >= 2, 'Official Continue with Google button appears on BOTH Login and Register views');
t_ok(strpos($html, 'id="jlAuthModal"') !== false, 'Storefront Quick Auth Modal rendered cleanly for guests');
t_ok(strpos($html, 'jl-footer-prive') !== false, 'Redesigned Footer Privé 10% Welcome Club strip rendered');

preg_match('/name="woocommerce-register-nonce"[^>]*value="([^"]+)"/', $html, $m);
$reg_nonce = $m[1] ?? '';
t_ok($reg_nonce !== '', 'Extracted valid WooCommerce registration CSRF nonce');

// Verify Google OAuth start endpoint redirects safely (HTTP 200 final page when unconfigured, never 500)
$ch = curl_init('http://localhost:8080/wp-json/aurum/v1/auth/google/start?intent=register');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
]);
$g_html = (string) curl_exec($ch);
$g_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
t_ok($g_code === 200 && strpos($g_html, 'Google') !== false, 'Google OAuth start endpoint gracefully handles redirect without errors', "HTTP {$g_code}");

$before_stat   = $svc->get_registration_stats();
$cleanup_users = [];
$cleanup_codes = [];

// 2. Test Confirm Password Mismatch is Rejected
$ts    = time();
$email = 'madina_' . $ts . '@example.com';
$pass  = 'MadinaPass#2026';

$mismatch = $oauth->register_email_password([
    'first_name'       => 'Madina',
    'last_name'        => 'Karimova',
    'email'            => $email,
    'password'         => $pass,
    'confirm_password' => 'DifferentPass#99',
], false);
t_ok(is_wp_error($mismatch) && $mismatch->get_error_code() === 'validation_failed', 'Confirm Password mismatch is strictly blocked');

// 3. Submit real HTTP POST registration to /my-account/ (First Name, Last Name, Email, Password, Confirm Password)
$post_fields = http_build_query([
    'first_name'                 => 'Madina',
    'last_name'                  => 'Karimova',
    'email'                      => $email,
    'password'                   => $pass,
    'confirm_password'           => $pass,
    'woocommerce-register-nonce' => $reg_nonce,
    '_wp_http_referer'           => '/my-account/',
    'register'                   => 'Register',
]);

$ch = curl_init('http://localhost:8080/my-account/');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $post_fields,
    CURLOPT_COOKIEJAR      => $cookie_jar,
    CURLOPT_COOKIEFILE     => $cookie_jar,
    CURLOPT_FOLLOWLOCATION => true,
]);
$after_html = (string) curl_exec($ch);
$after_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

t_ok($after_code === 200, 'Live HTTP POST client registration completed with HTTP 200');

wp_cache_flush();
$new_user = $oauth->find_user_by_email_ci($email);
t_ok($new_user instanceof WP_User && $new_user->ID > 0, 'New client account persisted in wp_users table (auto-generated clean login)', $email);

$uid = $new_user ? (int) $new_user->ID : 0;
if ($uid > 0) {
    $cleanup_users[] = $uid;

    $f_name  = get_user_meta($uid, 'first_name', true);
    $l_name  = get_user_meta($uid, 'last_name', true);
    $bf_name = get_user_meta($uid, 'billing_first_name', true);
    $bl_name = get_user_meta($uid, 'billing_last_name', true);
    $sf_name = get_user_meta($uid, 'shipping_first_name', true);
    $status  = get_user_meta($uid, '_jl_account_status', true);
    $prov    = get_user_meta($uid, '_jl_auth_provider', true);

    t_ok($f_name === 'Madina' && $l_name === 'Karimova' && $bf_name === 'Madina' && $bl_name === 'Karimova' && $sf_name === 'Madina', 'First Name & Last Name synced to WP usermeta & WooCommerce billing/shipping fields');
    t_ok($new_user->display_name === 'Madina Karimova', 'Display Name formatted cleanly as Full Name', $new_user->display_name);
    t_ok($new_user->user_email === $email, 'Canonical lowercase email saved to wp_users', $new_user->user_email);
    t_ok($status === 'active' && $prov === 'email', 'Account status active and auth_provider=email');

    // Verify 10% Welcome Discount auto-issued & locked to email
    $disc = $welcome->get_user_discount($uid);
    if (!empty($disc['code'])) {
        $cleanup_codes[] = $disc['code'];
    }
    $wc_coupon = !empty($disc['code']) && class_exists('WC_Coupon') ? new WC_Coupon($disc['code']) : null;
    t_ok(
        !empty($disc['has_coupon'])
        && $disc['status'] === 'available'
        && (int) $disc['percent'] === 10
        && $wc_coupon && $wc_coupon->get_id() > 0
        && $wc_coupon->get_discount_type() === 'percent'
        && (float) $wc_coupon->get_amount() === 10.0
        && (int) $wc_coupon->get_usage_limit() === 1
        && in_array($email, (array) $wc_coupon->get_email_restrictions(), true),
        'Personal single-use email-locked 10% WooCommerce Welcome Coupon auto-issued',
        var_export($disc, true)
    );

    // Verify dedicated wp_jl_clients relational table stored auth_provider & welcome discount fields
    global $wpdb;
    $clients_t  = jl_db_table('clients');
    $client_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$clients_t} WHERE user_id = %d", $uid), ARRAY_A);
    t_ok(
        !empty($client_row)
        && $client_row['first_name'] === 'Madina'
        && $client_row['last_name'] === 'Karimova'
        && $client_row['email'] === $email
        && $client_row['auth_provider'] === 'email'
        && $client_row['welcome_coupon_code'] === $disc['code']
        && $client_row['welcome_discount_status'] === 'available',
        'All client fields + auth_provider + 10% welcome discount saved in wp_jl_clients',
        var_export($client_row, true)
    );

    // 4. STRICT ONE-ACCOUNT-PER-EMAIL TEST (Case-insensitive Duplicate Email Blocked)
    $dup_res = $oauth->register_email_password([
        'first_name'       => 'Duplicate',
        'last_name'        => 'Attempt',
        'email'            => strtoupper($email),
        'password'         => 'AnotherPass#2026',
        'confirm_password' => 'AnotherPass#2026',
    ], false);
    $dup_data = is_wp_error($dup_res) ? $dup_res->get_error_data() : [];
    t_ok(
        is_wp_error($dup_res) && $dup_res->get_error_code() === 'duplicate_email' && !empty($dup_data['existing_email']),
        'Strict One-Account-Per-Email: Case-insensitive duplicate Email/Password registration blocked (409)'
    );

    // 5. GOOGLE OAUTH SAFE LINKING ON EXISTING EMAIL (ZERO DUPLICATE ACCOUNTS, ZERO DUPLICATE DISCOUNT)
    $google_link = $oauth->handle_verified_google_profile([
        'sub'            => 'google_sub_existing_' . $ts,
        'email'          => strtoupper($email),
        'email_verified' => true,
        'given_name'     => 'Madina',
        'family_name'    => 'Karimova',
        'picture'        => 'https://lh3.googleusercontent.com/a/test-avatar-existing=s96-c',
    ], 'register', false);

    t_ok(
        !is_wp_error($google_link)
        && $google_link['action'] === 'linked_existing'
        && (int) $google_link['user_id'] === $uid
        && get_user_meta($uid, '_jl_auth_provider', true) === 'both'
        && get_user_meta($uid, '_jl_google_avatar_url', true) === 'https://lh3.googleusercontent.com/a/test-avatar-existing=s96-c'
        && ($google_link['welcome_discount']['code'] ?? '') === $disc['code'],
        'Strict One-Account-Per-Email: Google OAuth safely linked to existing email account without creating duplicate or second 10% coupon',
        var_export($google_link, true)
    );

    // Verify WordPress get_avatar_url() now returns synced Google avatar
    $wp_avatar = get_avatar_url($uid);
    t_ok($wp_avatar === 'https://lh3.googleusercontent.com/a/test-avatar-existing=s96-c', 'WordPress get_avatar_url() serves synced Google profile avatar', $wp_avatar);

    // Verify client can log in by Email & Password
    $auth_login = $oauth->authenticate_email_password($email, $pass, false);
    t_ok(!is_wp_error($auth_login) && (int) $auth_login['user_id'] === $uid, 'Client can log in using Email & Password');
}

// 6. GOOGLE OAUTH BRAND-NEW REGISTRATION + AVATAR + 10% WELCOME DISCOUNT
$g_email = 'nilufar_google_' . $ts . '@example.com';
$g_new   = $oauth->handle_verified_google_profile([
    'sub'            => 'google_sub_new_' . $ts,
    'email'          => $g_email,
    'email_verified' => true,
    'given_name'     => 'Nilufar',
    'family_name'    => 'Azizova',
    'picture'        => 'https://lh3.googleusercontent.com/a/test-avatar-new=s96-c',
], 'register', false);

$g_uid = !is_wp_error($g_new) ? (int) ($g_new['user_id'] ?? 0) : 0;
if ($g_uid > 0) {
    $cleanup_users[] = $g_uid;
    if (!empty($g_new['welcome_discount']['code'])) {
        $cleanup_codes[] = $g_new['welcome_discount']['code'];
    }
}
t_ok(
    !is_wp_error($g_new)
    && $g_new['action'] === 'registered'
    && $g_uid > 0
    && get_user_meta($g_uid, 'first_name', true) === 'Nilufar'
    && get_user_meta($g_uid, 'last_name', true) === 'Azizova'
    && get_user_meta($g_uid, '_jl_auth_provider', true) === 'google'
    && get_user_meta($g_uid, '_jl_google_avatar_url', true) === 'https://lh3.googleusercontent.com/a/test-avatar-new=s96-c'
    && !empty($g_new['welcome_discount']['code']),
    'Google OAuth brand-new registration syncs First Name, Last Name, Email, Avatar & auto-issues 10% Welcome Discount',
    var_export($g_new, true)
);

// 7. GOOGLE OAUTH SECURITY CHECKS (Unverified Email Blocked & Admin Auto-Link Blocked)
$unverified = $oauth->handle_verified_google_profile([
    'sub'            => 'google_sub_unv_' . $ts,
    'email'          => 'unverified_' . $ts . '@example.com',
    'email_verified' => false,
    'given_name'     => 'Bad',
    'family_name'    => 'Actor',
], 'login', false);
t_ok(is_wp_error($unverified) && $unverified->get_error_code() === 'google_email_unverified', 'Security: Google OAuth rejects unverified email accounts');

$adm_tmp_login = 'aurum_reg_adm_' . $ts;
$adm_tmp_pass  = 'AurumRegAdm#' . $ts . '!';
$adm_tmp_uid   = wp_insert_user([
    'user_login' => $adm_tmp_login,
    'user_email' => $adm_tmp_login . '@example.com',
    'user_pass'  => $adm_tmp_pass,
    'role'       => 'administrator',
]);
$admin_user = !is_wp_error($adm_tmp_uid) ? get_user_by('id', (int) $adm_tmp_uid) : get_user_by('login', 'Admin9655');
if (!is_wp_error($adm_tmp_uid) && (int) $adm_tmp_uid > 0) {
    $cleanup_users[] = (int) $adm_tmp_uid;
}
foreach (['limit_login_retries', 'limit_login_lockouts', 'limit_login_retries_valid'] as $llar_opt) {
    $llar_val = get_option($llar_opt, []);
    if (is_array($llar_val)) {
        unset($llar_val['::1'], $llar_val['127.0.0.1'], $llar_val['']);
        update_option($llar_opt, $llar_val);
    }
}
if ($admin_user instanceof WP_User && $admin_user->user_email) {
    $adm_link = $oauth->handle_verified_google_profile([
        'sub'            => 'google_sub_adm_probe_' . $ts,
        'email'          => $admin_user->user_email,
        'email_verified' => true,
        'given_name'     => 'Admin',
        'family_name'    => 'Probe',
    ], 'login', false);
    t_ok(is_wp_error($adm_link) && $adm_link->get_error_code() === 'admin_password_required', 'Security: Google OAuth blocks unlinked auto-link onto privileged Administrator accounts');
}

// 8. ADMIN USER TRACKING METRICS & LIVE ADMIN DASHBOARD / CUSTOMERS VERIFICATION
$after_stat = $svc->get_registration_stats();
t_ok(
    $after_stat['total_clients'] >= $before_stat['total_clients'] + 2
    && $after_stat['google_clients'] >= ($before_stat['google_clients'] ?? 0) + 2
    && ($after_stat['welcome_discounts']['issued_count'] ?? 0) >= ($before_stat['welcome_discounts']['issued_count'] ?? 0) + 2,
    'Admin User Tracking stats updated in real time (Total Clients, Google OAuth count & 10% Welcome Discounts issued)'
);

$adm_jar = '/tmp/aurum_adm_test_' . time() . '.cookies';
$ch = curl_init('http://localhost:8080/wp-login.php');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'log'         => $adm_tmp_login,
        'pwd'         => $adm_tmp_pass,
        'wp-submit'   => 'Log In',
        'redirect_to' => 'http://localhost:8080/wp-admin/admin.php?page=aurum-customers',
        'testcookie'  => '1',
    ]),
    CURLOPT_COOKIE         => 'wordpress_test_cookie=WP+Cookie+check',
    CURLOPT_COOKIEJAR      => $adm_jar,
    CURLOPT_COOKIEFILE     => $adm_jar,
    CURLOPT_FOLLOWLOCATION => true,
]);
$cust_html = (string) curl_exec($ch);
$cust_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

t_ok(
    $cust_code === 200
    && strpos($cust_html, 'Users, Auth Tracking &amp; 10% Welcome Discounts') !== false
    && strpos($cust_html, 'Madina Karimova') !== false
    && strpos($cust_html, 'Nilufar Azizova') !== false
    && strpos($cust_html, 'Email + Google') !== false
    && strpos($cust_html, 'Google OAuth') !== false
    && (!empty($disc['code']) && strpos($cust_html, $disc['code']) !== false),
    'Live Admin Users & Auth Tracking page displays both clients, Auth Method badges & 10% Welcome Coupon codes'
);
@unlink($adm_jar);

// Cleanup temporary test users, coupons & claimed-email hashes
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ($cleanup_users as $cid) {
    wp_delete_user((int) $cid);
}
foreach ($cleanup_codes as $ccode) {
    if (function_exists('wc_get_coupon_id_by_code')) {
        $cpid = wc_get_coupon_id_by_code($ccode);
        if ($cpid) {
            wp_delete_post($cpid, true);
        }
    }
}
$ledger = get_option('jl_welcome_claimed_emails', []);
if (is_array($ledger)) {
    unset($ledger[hash('sha256', $email)], $ledger[hash('sha256', $g_email)]);
    update_option('jl_welcome_claimed_emails', $ledger, false);
}

@unlink($cookie_jar);
echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
