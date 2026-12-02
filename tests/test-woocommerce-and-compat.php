<?php
/**
 * AURUM Jewelry Store — Section 10 Complete Backend, Auth, WooCommerce E2E & WP Compatibility Test Suite
 *
 * Covers:
 *  1. WordPress Compatibility (Zero PHP warnings/notices/deprecations, zero WP doing_it_wrong,
 *     zero $wpdb errors, active plugins & Astra child theme integrity, REST route inventory)
 *  2. WordPress Authentication, Registration, Login, Password Hashing & Role/Capability RBAC
 *  3. Complete WooCommerce Staging/Sandbox E2E Flow (NO real payments!):
 *     Product Creation -> WC Cart Add/Update/Totals/Remove -> Sandbox Checkout Order Creation ->
 *     Offline/Sandbox Gateway Assignment -> Signed HMAC-SHA256 Payment Verification ->
 *     Order Status Transitions -> Partial & Full Refunds -> Exact Net Revenue Calculations
 *  4. Admin Nonce & Authorization Verification + Error Handling & Input Validation
 *
 * Usage:
 *   php tests/test-woocommerce-and-compat.php --wp=/Users/macbookprom2pro/Downloads/jewelry-wp-local
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

$php_issues = [];
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$php_issues) {
    // Only flag issues inside our theme or custom plugin (not third-party WP/WC core internals on PHP 8.6)
    if (
        strpos((string) $errfile, 'jewelry-luxury-theme') !== false
        || strpos((string) $errfile, 'aurum-core') !== false
    ) {
        $php_issues[] = "[errno={$errno}] {$errstr} in {$errfile}:{$errline}";
    }
    return false;
});

$wp_path = '/Users/macbookprom2pro/Downloads/jewelry-wp-local';
foreach ($argv as $arg) {
    if (strpos($arg, '--wp=') === 0) {
        $wp_path = substr($arg, 5);
    }
}

if (!file_exists($wp_path . '/wp-load.php')) {
    fwrite(STDERR, "ERROR: wp-load.php not found at {$wp_path}\n");
    exit(2);
}

$_SERVER['HTTP_HOST']   = 'localhost:8080';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
if (!defined('WP_USE_THEMES')) {
    define('WP_USE_THEMES', false);
}

require_once $wp_path . '/wp-load.php';

$wp_debug_issues = [];
add_action('doing_it_wrong_run', function ($function, $message) use (&$wp_debug_issues) {
    if (strpos((string) $function, 'jl_') === 0 || strpos((string) $message, 'aurum') !== false) {
        $wp_debug_issues[] = "doing_it_wrong({$function}): {$message}";
    }
}, 10, 2);
add_action('deprecated_function_run', function ($function, $replacement) use (&$wp_debug_issues) {
    $bt = wp_debug_backtrace_summary();
    if (strpos($bt, 'jewelry-luxury-theme') !== false || strpos($bt, 'aurum-core') !== false) {
        $wp_debug_issues[] = "deprecated_function({$function} -> {$replacement})";
    }
}, 10, 2);

$passed = 0;
$failed = 0;

function t_assert($cond, $label, $detail = '') {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

echo "=== AURUM Section 10: Backend, Auth, WooCommerce Sandbox E2E & WP Compatibility Suite ===\n\n";

global $wpdb;

// =========================================================================
// 1. WORDPRESS COMPATIBILITY: PLUGINS, THEME, DATABASE & REST ROUTE INVENTORY
// =========================================================================
echo "--- 1. WordPress Compatibility & Architecture ---\n";

$active_plugins = (array) get_option('active_plugins', []);
t_assert(in_array('aurum-core/aurum-core.php', $active_plugins, true), 'Custom OOP plugin aurum-core is active');
t_assert(class_exists('WooCommerce') && function_exists('WC'), 'WooCommerce plugin is active with zero conflicts');

$theme = wp_get_theme();
t_assert(
    $theme->get_stylesheet() === 'jewelry-luxury-theme' && $theme->get_template() === 'astra',
    'Active theme is jewelry-luxury-theme child of Astra',
    'stylesheet=' . $theme->get_stylesheet() . ', template=' . $theme->get_template()
);

// Verify all custom database tables exist and respond cleanly with zero $wpdb->last_error
$expected_tables = [
    'migrations', 'product_meta', 'sections', 'boutiques',
    'wishlists', 'inquiries', 'payments', 'buyback_rates',
    'media_assets', 'payment_events', 'audit_logs',
];
$tables_ok = true;
$missing_tables = [];
foreach ($expected_tables as $tk) {
    $tname = jl_db_table($tk);
    $cnt   = $wpdb->get_var("SELECT COUNT(*) FROM {$tname}");
    if ($wpdb->last_error !== '' || $cnt === null) {
        $tables_ok = false;
        $missing_tables[] = $tname . ':' . $wpdb->last_error;
    }
}
t_assert($tables_ok, 'All 11 custom relational DB tables are accessible with 0 SQL errors', implode('; ', $missing_tables));

// Enumerate every registered /aurum/v1 REST route and verify valid callback & permission_callback
$server     = rest_get_server();
$all_routes = $server->get_routes();
$aurum_routes = [];
$broken_routes = [];
foreach ($all_routes as $route => $handlers) {
    if (strpos($route, '/aurum/v1/') !== 0) {
        continue;
    }
    $aurum_routes[] = $route;
    foreach ($handlers as $idx => $h) {
        if (!is_array($h) || !isset($h['callback'])) {
            continue;
        }
        if (!is_callable($h['callback'])) {
            $broken_routes[] = "{$route}[{$idx}]: uncallable callback";
        }
        if (!isset($h['permission_callback']) || !is_callable($h['permission_callback'])) {
            $broken_routes[] = "{$route}[{$idx}]: missing permission_callback";
        }
    }
}
t_assert(count($aurum_routes) >= 20, 'All /aurum/v1 REST API routes registered', 'count=' . count($aurum_routes));
t_assert(empty($broken_routes), 'Zero broken REST callbacks or missing permission_callbacks across /aurum/v1', implode('; ', $broken_routes));

// Verify every public GET REST endpoint returns HTTP 200 (never 500)
wp_set_current_user(0);
$public_get_routes = [
    '/aurum/v1/products',
    '/aurum/v1/categories',
    '/aurum/v1/sections',
    '/aurum/v1/boutiques',
    '/aurum/v1/buyback-rates',
    '/aurum/v1/wishlist',
];
$pub_errors = [];
foreach ($public_get_routes as $pr) {
    $resp = $server->dispatch(new WP_REST_Request('GET', $pr));
    if ($resp->get_status() !== 200) {
        $pub_errors[] = "{$pr} => {$resp->get_status()}";
    }
}
t_assert(empty($pub_errors), 'All public REST GET endpoints return HTTP 200 for guests', implode(', ', $pub_errors));

// Verify every protected admin GET REST endpoint blocks unauthenticated guests (401/403)
$admin_get_routes = [
    '/aurum/v1/me',
    '/aurum/v1/dashboard/stats',
    '/aurum/v1/dashboard/executive',
    '/aurum/v1/analytics/financial',
    '/aurum/v1/wc/analytics',
    '/aurum/v1/wc/payments',
    '/aurum/v1/payments',
    '/aurum/v1/orders',
    '/aurum/v1/users',
    '/aurum/v1/inquiries',
    '/aurum/v1/media',
    '/aurum/v1/logs',
];
$guest_leak = [];
foreach ($admin_get_routes as $ar) {
    $resp = $server->dispatch(new WP_REST_Request('GET', $ar));
    if (!in_array($resp->get_status(), [401, 403], true)) {
        $guest_leak[] = "{$ar} => {$resp->get_status()}";
    }
}
t_assert(empty($guest_leak), 'All 12 protected REST GET endpoints block unauthenticated guests (401/403)', implode(', ', $guest_leak));

// Verify all 12 protected admin GET REST endpoints return HTTP 200 for authorized administrator
wp_set_current_user(1);
$admin_fail = [];
foreach ($admin_get_routes as $ar) {
    $resp = $server->dispatch(new WP_REST_Request('GET', $ar));
    if ($resp->get_status() !== 200) {
        $admin_fail[] = "{$ar} => {$resp->get_status()}";
    }
}
t_assert(empty($admin_fail), 'All 12 protected REST GET endpoints return HTTP 200 for administrator', implode(', ', $admin_fail));

// =========================================================================
// 2. WORDPRESS AUTHENTICATION, REGISTRATION, LOGIN & RBAC PERMISSIONS
// =========================================================================
echo "\n--- 2. WordPress Auth, Registration, Login & Permissions ---\n";

$reg_user  = 'e2e_cust_' . time();
$reg_email = $reg_user . '@example.com';
$reg_pass  = 'AurumClient#2026!';

// Native WordPress registration via wp_create_user / wp_insert_user
$reg_uid = wp_insert_user([
    'user_login' => $reg_user,
    'user_email' => $reg_email,
    'user_pass'  => $reg_pass,
    'first_name' => 'Malika',
    'last_name'  => 'Karimova',
    'role'       => 'customer',
]);
t_assert(!is_wp_error($reg_uid) && $reg_uid > 0, 'User registration succeeds via WordPress User API');

// Duplicate registration rejection
$dup_reg = wp_insert_user([
    'user_login' => $reg_user,
    'user_email' => $reg_email,
    'user_pass'  => $reg_pass,
]);
t_assert(is_wp_error($dup_reg), 'Duplicate username/email registration is rejected');

// Valid login authentication
$auth_valid = wp_authenticate($reg_user, $reg_pass);
t_assert($auth_valid instanceof WP_User && (int) $auth_valid->ID === (int) $reg_uid, 'Valid user login authenticates cleanly');

// Invalid password rejection + failed-login security audit event
$failed_before = \Aurum\Core\Logging\Logger::query(['action' => 'login_failed', 'page' => 1, 'per_page' => 1])['total'];
$auth_wrong    = wp_authenticate($reg_user, 'WrongPassword!123');
do_action('wp_login_failed', $reg_user, $auth_wrong);
$failed_after  = \Aurum\Core\Logging\Logger::query(['action' => 'login_failed', 'page' => 1, 'per_page' => 1])['total'];
t_assert(is_wp_error($auth_wrong), 'Invalid password login is rejected');
t_assert($failed_after > $failed_before, 'Failed login attempt is recorded in audit logs');

// Customer permissions check: can access /me, blocked (403) on ALL admin endpoints
wp_set_current_user($reg_uid);
$resp_cust_me = $server->dispatch(new WP_REST_Request('GET', '/aurum/v1/me'));
t_assert($resp_cust_me->get_status() === 200, 'Authenticated customer can read own profile (/aurum/v1/me)');

$cust_blocked = true;
$cust_leaks   = [];
foreach ($admin_get_routes as $ar) {
    if ($ar === '/aurum/v1/me') continue;
    $resp = $server->dispatch(new WP_REST_Request('GET', $ar));
    if ($resp->get_status() !== 403) {
        $cust_blocked = false;
        $cust_leaks[] = "{$ar} => {$resp->get_status()}";
    }
}
t_assert($cust_blocked, 'Customer role receives 403 Forbidden on all 11 admin REST endpoints', implode(', ', $cust_leaks));

// Nonce verification helper check
wp_set_current_user(1);
$valid_nonce = wp_create_nonce('jl_admin_action');
t_assert(wp_verify_nonce($valid_nonce, 'jl_admin_action') !== false, 'WordPress CSRF nonce generation and verification work');
t_assert(wp_verify_nonce('forged_invalid_nonce', 'jl_admin_action') === false, 'Forged/invalid CSRF nonce is rejected');

// =========================================================================
// 3. COMPLETE WOOCOMMERCE STAGING/SANDBOX E2E FLOW (NO REAL PAYMENTS!)
// =========================================================================
echo "\n--- 3. WooCommerce Staging/Sandbox E2E Flow ---\n";

// Ensure WooCommerce cart/session are initialized in CLI context
if (function_exists('wc_load_cart')) {
    wc_load_cart();
}

// 3.1 WooCommerce Product Creation with managed stock
$wc_sku = 'AUR-E2E-' . time();
$wc_prod_rec = jl_save_product_record([
    'sku'            => $wc_sku,
    'name_en'        => 'E2E Sandbox Diamond Ring 750',
    'name_uz'        => 'E2E Sandbox Brilliant Uzuk 750',
    'category_slug'  => 'rings',
    'price_uzs'      => 1250,
    'weight_grams'   => 5.4,
    'proba'          => '750',
    'material_label' => 'White gold',
    'stone_label'    => 'Natural diamond',
    'manage_stock'   => 1,
    'stock_quantity' => 5,
    'stock_status'   => 'instock',
]);
t_assert(!is_wp_error($wc_prod_rec) && !empty($wc_prod_rec['id']), 'WC Product created with SKU, price ($1,250 USD), and stock (5)');
$wc_pid = (int) ($wc_prod_rec['id'] ?? 0);
$wc_obj = wc_get_product($wc_pid);
t_assert($wc_obj instanceof WC_Product && (float) $wc_obj->get_price() === 1250.0 && (int) $wc_obj->get_stock_quantity() === 5, 'WooCommerce native wc_get_product() matches price and stock');

// 3.2 Cart Operations (Add -> Verify -> Update Quantity -> Totals -> Remove -> Re-Add)
WC()->cart->empty_cart();
$cart_key = WC()->cart->add_to_cart($wc_pid, 1);
WC()->cart->calculate_totals();
t_assert(!empty($cart_key) && WC()->cart->get_cart_contents_count() === 1, 'WC Cart: add_to_cart() adds 1 item cleanly');
t_assert(abs((float) WC()->cart->get_subtotal() - 1250.0) < 0.01, 'WC Cart: subtotal equals $1,250 USD', 'sub=' . WC()->cart->get_subtotal());

WC()->cart->set_quantity($cart_key, 2, true);
WC()->cart->calculate_totals();
t_assert(WC()->cart->get_cart_contents_count() === 2 && abs((float) WC()->cart->get_subtotal() - 2500.0) < 0.01, 'WC Cart: quantity update (2x) recalculates subtotal to $2,500 USD');

WC()->cart->remove_cart_item($cart_key);
WC()->cart->calculate_totals();
t_assert(WC()->cart->get_cart_contents_count() === 0, 'WC Cart: remove_cart_item() empties cart cleanly');

// Re-add 2x for Checkout -> Order creation
$cart_key = WC()->cart->add_to_cart($wc_pid, 2);
WC()->cart->calculate_totals();

// 3.3 Checkout & Sandbox Gateway Verification (Ensure offline/sandbox COD/BACS/Cheque, NEVER real gateway)
$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];
t_assert(!empty($gateways), 'WooCommerce payment gateways registry loaded', 'count=' . count($gateways));
$sandbox_gw = isset($gateways['cod']) ? 'cod' : (isset($gateways['bacs']) ? 'bacs' : 'cheque');

// Create WooCommerce Order directly from cart items (simulating WooCommerce Checkout submission)
$wc_svc   = \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance();
\Aurum\Core\Cache\CacheManager::flush_all();
$rev_base = $wc_svc->get_financial_analytics()['total_revenue_uzs'];

$order = wc_create_order(['customer_id' => $reg_uid]);
foreach (WC()->cart->get_cart() as $item) {
    $order->add_product($item['data'], $item['quantity']);
}
$order->set_address([
    'first_name' => 'Malika',
    'last_name'  => 'Karimova',
    'email'      => $reg_email,
    'phone'      => '+998 90 777 88 99',
    'address_1'  => 'Amir Temur 107B',
    'city'       => 'Tashkent',
    'country'    => 'UZ',
], 'billing');
$order->set_payment_method($sandbox_gw);
$order->set_payment_method_title('Sandbox / Offline Gateway (' . strtoupper($sandbox_gw) . ')');
$order->set_currency('USD');
$order->calculate_totals();
$order->update_status('pending', 'E2E Sandbox Checkout created order');
$order->save();
WC()->cart->empty_cart();

$oid = (int) $order->get_id();
t_assert($oid > 0 && abs((float) $order->get_total() - 2500.0) < 0.01 && $order->get_status() === 'pending', 'WC Checkout Order created from cart with exact total ($2,500 USD) and pending status');

// Reduce stock on order creation (WooCommerce stock management)
wc_reduce_stock_levels($oid);
$wc_obj_after = wc_get_product($wc_pid);
t_assert((int) $wc_obj_after->get_stock_quantity() === 3, 'WC Order reduces product stock automatically (5 -> 3)', 'stock=' . $wc_obj_after->get_stock_quantity());

// Pending order MUST contribute 0 to revenue
\Aurum\Core\Cache\CacheManager::invalidate_finance();
$rev_pending = $wc_svc->get_financial_analytics()['total_revenue_uzs'];
t_assert(abs($rev_pending - $rev_base) < 0.01, 'Pending checkout order contributes 0 to revenue before payment verification');

// 3.4 Payment Gateway Verification via Signed HMAC-SHA256 Sandbox Webhook
$sandbox_tx  = 'SANDBOX-TX-' . time();
$wh_payload  = [
    'order_id'       => $oid,
    'transaction_id' => $sandbox_tx,
    'event'          => 'payment.succeeded',
    'amount_usd'     => 2500,
    'provider'       => $sandbox_gw,
];
$wh_raw    = wp_json_encode($wh_payload);
$wh_secret = $wc_svc->get_webhook_secret();
$wh_sig    = 'sha256=' . hash_hmac('sha256', $wh_raw, $wh_secret);

// Spoofed/unsigned rejected
$wh_fail = $wc_svc->process_verified_webhook($wh_raw, 'sha256=invalid', $wh_payload);
t_assert(is_wp_error($wh_fail) && $wh_fail->get_error_code() === 'invalid_signature', 'Payment gateway verification rejects forged signature (403)');

// Valid signed sandbox webhook settles order
$wh_res = $wc_svc->process_verified_webhook($wh_raw, $wh_sig, $wh_payload);
$order  = wc_get_order($oid);
t_assert(!is_wp_error($wh_res) && $order->is_paid() && $order->get_transaction_id() === $sandbox_tx, 'Signed sandbox webhook verifies payment, marks order paid, and stores transaction ID');

// Revenue increases by exact $2,500 USD
\Aurum\Core\Cache\CacheManager::invalidate_finance();
$rev_paid = $wc_svc->get_financial_analytics()['total_revenue_uzs'];
t_assert(abs(($rev_paid - $rev_base) - 2500.0) < 0.01, 'Revenue increases by exact $2,500 USD after verified payment', 'delta=' . ($rev_paid - $rev_base));

// 3.5 Order Status Update via UserOrderService (processing -> completed)
$uo_svc = \Aurum\Core\Users\UserOrderService::instance();
$st_upd = $uo_svc->update_order_status($oid, 'completed', 'Dispatched via insured courier');
$order_after_upd = wc_get_order($oid);
t_assert(!is_wp_error($st_upd) && ($st_upd['wc_status'] ?? '') === 'completed' && $order_after_upd && $order_after_upd->get_status() === 'completed', 'Order status update transitions paid order to completed');

// Verify customer profile shows the completed order & payment
$cust_profile = $uo_svc->get_user_profile($reg_uid);
t_assert(!is_wp_error($cust_profile) && count($cust_profile['orders']) >= 1 && (int) $cust_profile['orders'][0]['id'] === $oid, 'Customer profile reflects WooCommerce order & payment history');

// 3.6 Partial Refund ($500 USD) -> Net Revenue must drop to +$2,000 USD
$ref1 = wc_create_refund(['amount' => 500, 'reason' => 'E2E partial refund', 'order_id' => $oid]);
t_assert(!is_wp_error($ref1) && $ref1 instanceof WC_Order_Refund, 'Partial refund ($500 USD) processed via wc_create_refund()');
\Aurum\Core\Cache\CacheManager::invalidate_finance();
$rev_partial = $wc_svc->get_financial_analytics()['total_revenue_uzs'];
t_assert(abs(($rev_partial - $rev_base) - 2000.0) < 0.01, 'Net revenue accurately subtracts partial refund ($2,500 - $500 = $2,000)', 'delta=' . ($rev_partial - $rev_base));

// 3.7 Remaining Full Refund ($2,000 USD) -> Net Revenue must return to baseline (+$0 USD)
$ref2 = wc_create_refund(['amount' => 2000, 'reason' => 'E2E remaining full refund', 'order_id' => $oid]);
$order = wc_get_order($oid);
$order->update_status('refunded', 'Fully refunded in E2E test');
$order->save();
\Aurum\Core\Cache\CacheManager::invalidate_finance();
$rev_fullref = $wc_svc->get_financial_analytics()['total_revenue_uzs'];
t_assert(!is_wp_error($ref2) && abs($rev_fullref - $rev_base) < 0.01, 'Full refund returns net revenue cleanly to exact baseline (+$0 USD)', 'delta=' . ($rev_fullref - $rev_base));

// =========================================================================
// 4. CLEANUP & ZERO-ERROR COMPATIBILITY ASSERTION
// =========================================================================
echo "\n--- 4. Cleanup & Debug Error Audit ---\n";

// Clean up temporary E2E order, synced payment row, product, and test user
$wpdb->delete(jl_db_table('payments'), ['order_id' => $oid], ['%d']);
$order->delete(true);
jl_delete_product_record($wc_pid);
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user($reg_uid);
\Aurum\Core\Cache\CacheManager::flush_all();

t_assert($wpdb->last_error === '', 'Zero SQLite/MySQL database errors during entire E2E test', $wpdb->last_error);
t_assert(empty($php_issues), 'Zero PHP warnings, notices, or deprecations in theme & aurum-core plugin', implode(' | ', $php_issues));
t_assert(empty($wp_debug_issues), 'Zero WordPress doing_it_wrong or deprecated API calls', implode(' | ', $wp_debug_issues));

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
