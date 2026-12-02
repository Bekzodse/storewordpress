<?php
/**
 * AURUM Jewelry Store — Automated Integration, CRUD, Validation, REST API & Persistence Test Suite
 *
 * Usage:
 *   php tests/run-tests.php --wp=/Users/macbookprom2pro/Downloads/jewelry-wp-local
 *   php tests/run-tests.php --wp=/Users/macbookprom2pro/Downloads/jewelry-wp-local --verify-persist=<inquiry_id>
 */

$wp_path        = '/Users/macbookprom2pro/Downloads/jewelry-wp-local';
$verify_persist = 0;
foreach ($argv as $arg) {
    if (strpos($arg, '--wp=') === 0) {
        $wp_path = substr($arg, 5);
    } elseif (strpos($arg, '--verify-persist=') === 0) {
        $verify_persist = (int) substr($arg, 17);
    }
}

if (!file_exists($wp_path . '/wp-load.php')) {
    fwrite(STDERR, "ERROR: wp-load.php not found at {$wp_path}\n");
    exit(2);
}

$_SERVER['HTTP_HOST']   = 'localhost:8080';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require_once $wp_path . '/wp-load.php';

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

// Mode 2: Verify persistence across fresh process restart and clean up test record
if ($verify_persist > 0) {
    global $wpdb;
    $table = jl_db_table('inquiries');
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $verify_persist), ARRAY_A);
    t_assert(!empty($row) && $row['full_name'] === 'Persist Test Client', 'Inquiry record survived fresh process restart', var_export($row, true));
    if (!empty($row)) {
        jl_delete_inquiry_record($verify_persist);
        $after = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $verify_persist), ARRAY_A);
        t_assert(empty($after), 'Persistence test record cleaned up cleanly');
    }
    echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
    exit($failed > 0 ? 1 : 0);
}

echo "=== AURUM Full Database & Backend Integration Test Suite ===\n\n";

// 1. Migrations & Seeding
jl_run_database_migrations();
jl_seed_database_all(true);

$migs = jl_get_migrations_status();
t_assert(count($migs) >= 11, 'All 11 relational database migrations applied', 'count=' . count($migs));

$rerun = jl_run_database_migrations();
t_assert(count($rerun) === 0, 'Migration runner is idempotent (0 re-executed on second run)');

$stats = jl_get_dashboard_stats();
t_assert($stats['products_total'] >= 60, 'Products seeded into jl_product_meta table', 'count=' . $stats['products_total']);
t_assert($stats['categories_total'] >= 6, 'Categories loaded dynamically from DB', 'count=' . $stats['categories_total']);
t_assert($stats['sections_total'] >= 20, 'Editorial sections, heroes & rotator slides seeded in jl_sections', 'count=' . $stats['sections_total']);
t_assert($stats['boutiques_total'] >= 2, 'Boutiques seeded in jl_boutiques', 'count=' . $stats['boutiques_total']);

$rates = jl_get_active_buyback_rates();
t_assert(count($rates) >= 3, 'Active buyback rates seeded in jl_buyback_rates (999.9, 750, 585)', 'count=' . count($rates));

// 2. Product CRUD + Validation + Duplicate SKU Prevention
$invalid_prod = jl_save_product_record(['name_en' => 'A', 'sku' => '!', 'price_uzs' => -5]);
t_assert(is_wp_error($invalid_prod) && $invalid_prod->get_error_code() === 'validation_failed', 'Product validation rejects invalid name/SKU/price');

$test_sku = 'AUR-TEST-' . time();
$created  = jl_save_product_record([
    'sku'            => $test_sku,
    'name_en'        => 'Test Emerald Gold Ring 750',
    'name_uz'        => 'Test Zumrad Tillo Uzuk 750',
    'name_ru'        => 'Тест Изумрудное Кольцо 750',
    'category_slug'  => 'rings',
    'price_uzs'      => 9750000,
    'weight_grams'   => 4.25,
    'proba'          => '750',
    'material_label' => 'Oq oltin',
    'stone_label'    => 'Tabiiy zumrad',
    'gender_key'     => 'her',
    'style_tag'      => 'vintage',
    'short_en'       => 'Automated test product.',
]);
t_assert(!is_wp_error($created) && !empty($created['id']), 'Product CREATE persisted to WooCommerce + jl_product_meta');
$test_pid = (int) ($created['id'] ?? 0);

$dup_prod = jl_save_product_record([
    'sku'       => $test_sku,
    'name_en'   => 'Duplicate SKU Test',
    'price_uzs' => 1000000,
    'proba'     => '585',
]);
t_assert(is_wp_error($dup_prod) && $dup_prod->get_error_code() === 'duplicate_sku', 'Duplicate SKU prevented (409 conflict)');

$updated = jl_save_product_record([
    'sku'            => $test_sku,
    'name_en'        => 'Updated Emerald Gold Ring 750',
    'category_slug'  => 'rings',
    'price_uzs'      => 10250000,
    'weight_grams'   => 4.50,
    'proba'          => '750',
    'material_label' => 'Oq oltin',
    'stone_label'    => 'Tabiiy zumrad',
    'style_tag'      => 'vintage',
], $test_pid);
t_assert(!is_wp_error($updated) && (float) $updated['price_uzs'] === 10250000.0 && $updated['name_en'] === 'Updated Emerald Gold Ring 750', 'Product UPDATE reflected in DB');

// 3. Server-Side Filtering, Search, Sorting & Pagination
$search_res = jl_query_products(['search' => $test_sku, 'proba' => ['750'], 'stone' => ['emerald'], 'min_price' => 9000000, 'max_price' => 11000000]);
t_assert($search_res['total'] === 1 && $search_res['items'][0]['sku'] === $test_sku, 'DB multi-facet filter + search + price range matches exact product');

$p1 = jl_query_products(['page' => 1, 'per_page' => 5, 'sort' => 'price-asc']);
$p2 = jl_query_products(['page' => 2, 'per_page' => 5, 'sort' => 'price-asc']);
t_assert(count($p1['items']) === 5 && count($p2['items']) === 5 && $p1['items'][0]['id'] !== $p2['items'][0]['id'], 'DB pagination returns distinct pages');
t_assert($p1['items'][0]['price_uzs'] <= $p1['items'][4]['price_uzs'] && $p1['items'][4]['price_uzs'] <= $p2['items'][0]['price_uzs'], 'DB price-asc sorting is strictly monotonic across pages');

// 4. Category CRUD + Duplicate Slug Prevention
$cat_slug = 'test-cat-' . time();
$cat_res  = jl_save_category_record(['name' => 'Test Brooches', 'slug' => $cat_slug, 'description' => 'Bespoke gold brooches']);
t_assert(!is_wp_error($cat_res) && !empty($cat_res['id']), 'Category CREATE saved taxonomy + hero section');
$dup_cat = jl_save_category_record(['name' => 'Dup Cat', 'slug' => $cat_slug]);
t_assert(is_wp_error($dup_cat) && $dup_cat->get_error_code() === 'duplicate_slug', 'Category duplicate slug prevented');
$del_cat = jl_delete_category_record((int) $cat_res['id']);
t_assert(!is_wp_error($del_cat) && !empty($del_cat['deleted']), 'Category DELETE cleaned up taxonomy + hero');

// 5. Section & Boutique CRUD
$sec_res = jl_save_section_record(['section_key' => 'promo_banner', 'slug' => 'test-promo-' . time(), 'title' => 'Winter Sale', 'is_active' => 1]);
t_assert(!is_wp_error($sec_res) && !empty($sec_res['id']), 'Section CREATE works');
$sec_del = jl_delete_section_record((int) $sec_res['id']);
t_assert(!is_wp_error($sec_del), 'Section DELETE works');

$b_res = jl_save_boutique_record(['name' => 'Samarkand Test Salon', 'slug' => 'samarkand-test-' . time(), 'address' => '1 Registan St', 'email' => 'sam@aurum.uz', 'is_active' => 1]);
t_assert(!is_wp_error($b_res) && !empty($b_res['id']), 'Boutique CREATE works');
$b_del = jl_delete_boutique_record((int) $b_res['id']);
t_assert(!is_wp_error($b_del), 'Boutique DELETE works');

// 6. Wishlist DB Persistence + Duplicate Prevention + Guest->User Merge
$guest_tok = bin2hex(random_bytes(16));
jl_wishlist_add($test_pid, 0, $guest_tok);
jl_wishlist_add($test_pid, 0, $guest_tok); // duplicate attempt
$w_guest = jl_wishlist_get_items(0, $guest_tok);
t_assert(count($w_guest) === 1 && (int) $w_guest[0]['product_id'] === $test_pid, 'Guest DB wishlist stores item and prevents duplicates');

jl_wishlist_merge_session_to_user($guest_tok, 1);
$w_guest_after = jl_wishlist_get_items(0, $guest_tok);
$w_user_after  = jl_wishlist_get_items(1, '');
$user_has_pid  = false;
foreach ($w_user_after as $wi) {
    if ((int) $wi['product_id'] === $test_pid) $user_has_pid = true;
}
t_assert(count($w_guest_after) === 0 && $user_has_pid, 'Guest wishlist seamlessly merges into user account on login');
jl_wishlist_remove($test_pid, 1, '');

// 7. Inquiries (Form Submissions) + Validation + Buyback Calc + Duplicate Cooldown
$bad_inq = jl_create_inquiry_record(['form_type' => 'contact', 'full_name' => 'A', 'phone' => '', 'message' => 'hi']);
t_assert(is_wp_error($bad_inq) && $bad_inq->get_error_code() === 'validation_failed', 'Inquiry validation rejects incomplete form');

$bb_inq = jl_create_inquiry_record([
    'form_type'    => 'buyback',
    'full_name'    => 'Aziza Test',
    'phone'        => '+998 90 111 22 33',
    'proba'        => '585',
    'weight_grams' => 10,
    'message'      => 'Testing buyback valuation',
]);
t_assert(!is_wp_error($bb_inq) && (float) $bb_inq['estimated_uzs'] > 0, 'Buyback form saves to DB and computes live valuation from DB rate', 'est=' . ($bb_inq['estimated_uzs'] ?? 0));

$dup_inq = jl_create_inquiry_record([
    'form_type'    => 'buyback',
    'full_name'    => 'Aziza Test',
    'phone'        => '+998 90 111 22 33',
    'proba'        => '585',
    'weight_grams' => 10,
    'message'      => 'Testing buyback valuation',
]);
t_assert(is_wp_error($dup_inq) && $dup_inq->get_error_code() === 'duplicate_submission', 'Duplicate rapid inquiry submission prevented (409)');

$upd_inq = jl_update_inquiry_record((int) $bb_inq['id'], ['status' => 'resolved', 'admin_notes' => 'Appraised in salon']);
t_assert(!is_wp_error($upd_inq) && $upd_inq['status'] === 'resolved', 'Inquiry status & admin notes UPDATE works');
jl_delete_inquiry_record((int) $bb_inq['id']);

// 8. Payments Ledger CRUD, Verification, Audit Trail, Financial Analytics & Excel/PDF Exports
$tx_base = 'AUR-TEST-TX-' . time();
$idem    = 'idem_' . time();

$pay_paid = jl_save_payment_record([
    'transaction_ref' => $tx_base . '-PAID',
    'idempotency_key' => $idem,
    'provider'        => 'payme',
    'amount_uzs'      => 500,
    'status'          => 'paid',
    'customer_name'   => 'Analytics Paid Buyer',
    'customer_phone'  => '+998 90 555 66 77',
]);
t_assert(!is_wp_error($pay_paid) && (float) $pay_paid['amount_usd'] > 0, 'Payment CREATE persists USD pricing cleanly');

$dup_pay = jl_save_payment_record(['transaction_ref' => $tx_base . '-PAID', 'amount_uzs' => 100, 'status' => 'pending']);
t_assert(is_wp_error($dup_pay) && $dup_pay->get_error_code() === 'duplicate_tx', 'Duplicate payment transaction_ref prevented');

$dup_idem = jl_save_payment_record(['transaction_ref' => $tx_base . '-DIFF', 'idempotency_key' => $idem, 'amount_uzs' => 100, 'status' => 'pending']);
t_assert(is_wp_error($dup_idem) && $dup_idem->get_error_code() === 'duplicate_payment', 'Duplicate payment processing blocked via idempotency_key (409)');

$pay_pending   = jl_save_payment_record(['transaction_ref' => $tx_base . '-PEND', 'provider' => 'click', 'amount_uzs' => 200, 'status' => 'pending', 'customer_name' => 'Pending Client']);
$pay_failed    = jl_save_payment_record(['transaction_ref' => $tx_base . '-FAIL', 'provider' => 'uzum',  'amount_uzs' => 900, 'status' => 'failed', 'customer_name' => 'Failed Client']);
$pay_cancelled = jl_save_payment_record(['transaction_ref' => $tx_base . '-CANC', 'provider' => 'cod',   'amount_uzs' => 800, 'status' => 'cancelled', 'customer_name' => 'Cancelled Client']);
$pay_refunded  = jl_save_payment_record(['transaction_ref' => $tx_base . '-REF',  'provider' => 'payme', 'amount_uzs' => 300, 'status' => 'refunded', 'customer_name' => 'Refunded Client']);

// Verify Financial Analytics strictly excludes failed/cancelled/pending/refunded from revenue
$fin = jl_get_financial_analytics();
t_assert(
    $fin['successful_payments'] >= 1 && $fin['pending_payments'] >= 1 && $fin['failed_payments'] >= 1 && $fin['cancelled_and_refunded'] >= 2,
    'Financial dashboard counts paid, pending, failed, cancelled & refunded accurately'
);
// Compare revenue BEFORE vs AFTER adding failed/cancelled by checking exact difference via isolated test check
$rev_before_extra = $fin['total_revenue_uzs'];
$pay_fail2 = jl_save_payment_record(['transaction_ref' => $tx_base . '-FAIL2', 'provider' => 'click', 'amount_uzs' => 777, 'status' => 'failed', 'customer_name' => 'Zero Rev Test']);
$fin_after = jl_get_financial_analytics();
t_assert(abs($fin_after['total_revenue_uzs'] - $rev_before_extra) < 0.01, 'Failed payments are NEVER counted as revenue');
t_assert($fin_after['daily_revenue_uzs'] >= 500 && $fin_after['weekly_revenue_uzs'] >= 500 && $fin_after['monthly_revenue_uzs'] >= 500 && $fin_after['yearly_revenue_uzs'] >= 500, 'Daily/Weekly/Monthly/Yearly revenues computed from real DB records');

// Backend verification & secure status transition rules
$ver = jl_verify_payment_transaction((int) $pay_pending['id'], 'Backend verified');
t_assert(!is_wp_error($ver) && (int) $ver['is_verified'] === 1, 'Backend payment verification updates is_verified & logs event');

$bad_trans = jl_update_payment_status_secure((int) $pay_cancelled['id'], 'paid', 'Should fail');
t_assert(is_wp_error($bad_trans) && $bad_trans->get_error_code() === 'invalid_transition', 'Secure status machine blocks invalid cancelled -> paid transition');

$ok_trans = jl_update_payment_status_secure((int) $pay_pending['id'], 'paid', 'Gateway settled');
t_assert(!is_wp_error($ok_trans) && $ok_trans['status'] === 'paid', 'Secure status machine allows pending -> paid and syncs');

$p_det = jl_get_payment_details((int) $pay_pending['id']);
t_assert(!is_wp_error($p_det) && count($p_det['events']) >= 3, 'Payment details return complete audit event history', 'events=' . (is_array($p_det) ? count($p_det['events']) : 0));

// Date range + Search filtering
$today = date('Y-m-d');
$p_filt = jl_query_payments(['search' => $tx_base . '-PAID', 'status' => 'paid', 'date_from' => $today, 'date_to' => $today]);
t_assert($p_filt['total'] === 1, 'Payment history filters by TX ID, status, and date range');

// Excel (.xls) & Binary PDF (.pdf) Financial Exports
$xls = jl_build_financial_excel_xml(['date_from' => $today, 'date_to' => $today]);
t_assert(strpos($xls, '<Workbook') !== false && strpos($xls, 'Financial Summary') !== false && strpos($xls, $tx_base . '-PAID') !== false, 'Excel (.xls) financial report builds multi-sheet workbook with real transactions');

$pdf = jl_build_financial_pdf_binary(['date_from' => $today, 'date_to' => $today]);
t_assert(strpos($pdf, '%PDF-1.4') === 0 && strpos($pdf, '%%EOF') !== false && strpos($pdf, 'AURUM FINE JEWELLERY') !== false, 'Binary PDF (.pdf) financial report generates valid PDF 1.4 document');

// Clean up test payments & events
foreach ([$pay_paid, $pay_pending, $pay_failed, $pay_cancelled, $pay_refunded, $pay_fail2] as $tp) {
    if (!is_wp_error($tp) && !empty($tp['id'])) {
        global $wpdb;
        $wpdb->delete(jl_db_table('payment_events'), ['payment_id' => (int) $tp['id']]);
        jl_delete_payment_record((int) $tp['id']);
    }
}

// 8.5 Complete Image Management System + Stock + Category Assignment + Visibility Tests
// Create valid 1x1 PNG in /tmp
$png_bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
$tmp_img1  = '/tmp/jl_test_img1_' . time() . '.png';
$tmp_img2  = '/tmp/jl_test_img2_' . time() . '.png';
$tmp_bad   = '/tmp/jl_test_bad_' . time() . '.txt';
file_put_contents($tmp_img1, $png_bytes);
file_put_contents($tmp_img2, $png_bytes);
file_put_contents($tmp_bad, 'not an image');

$bad_up = jl_upload_media_asset(['name' => 'hack.txt', 'type' => 'text/plain', 'tmp_name' => $tmp_bad, 'error' => 0, 'size' => 12]);
t_assert(is_wp_error($bad_up) && $bad_up->get_error_code() === 'invalid_mime', 'Image upload rejects non-image MIME types');

$up1 = jl_upload_media_asset(
    ['name' => 'ring-test-1.png', 'type' => 'image/png', 'tmp_name' => $tmp_img1, 'error' => 0, 'size' => strlen($png_bytes)],
    ['usage_type' => 'product', 'entity_type' => 'product', 'entity_id' => $test_pid, 'title' => 'Test Ring Primary']
);
t_assert(!is_wp_error($up1) && !empty($up1['file_url']) && file_exists(get_attached_file((int) $up1['attachment_id'])), 'Image upload stores file on filesystem and URL/metadata in jl_media_assets');

$rep = jl_replace_media_asset((int) $up1['id'], ['name' => 'ring-test-2.png', 'type' => 'image/png', 'tmp_name' => $tmp_img2, 'error' => 0, 'size' => strlen($png_bytes)], ['title' => 'Replaced Primary']);
t_assert(!is_wp_error($rep) && (int) $rep['attachment_id'] !== (int) $up1['attachment_id'] && file_exists(get_attached_file((int) $rep['attachment_id'])), 'Image REPLACE swaps file on disk, updates DB metadata, and propagates to product');

// Gallery add & remove + Stock quantity test
jl_product_add_gallery_image($test_pid, (int) $rep['attachment_id']);
$pm_after_gal = jl_get_product_meta_row($test_pid);
t_assert(strpos((string) $pm_after_gal['gallery_ids'], (string) $rep['attachment_id']) !== false, 'Product gallery image persisted to WooCommerce & jl_product_meta');
jl_product_remove_gallery_image($test_pid, (int) $rep['attachment_id']);

$stock_upd = jl_save_product_record([
    'sku' => $test_sku, 'name_en' => 'Stock Tracked Ring', 'category_slug' => 'rings',
    'price_uzs' => 10250000, 'proba' => '750', 'manage_stock' => 1, 'stock_quantity' => 7,
], $test_pid);
t_assert(!is_wp_error($stock_upd) && $stock_upd['manage_stock'] === true && (int) $stock_upd['stock_quantity'] === 7, 'Product stock tracking & quantity persisted cleanly');

$del_media = jl_delete_media_asset((int) $rep['id']);
t_assert(!is_wp_error($del_media) && !empty($del_media['deleted']), 'Image DELETE removes asset from DB and disk');
@unlink($tmp_img1);
@unlink($tmp_img2);
@unlink($tmp_bad);

// Section visibility toggles test
$orig_vis = jl_get_section_visibility_settings();
jl_save_section_visibility_settings(array_merge($orig_vis, ['trust_section' => 0]));
$mod_vis  = jl_get_section_visibility_settings();
t_assert((int) $mod_vis['trust_section'] === 0, 'Website section visibility toggle persists in DB');
jl_save_section_visibility_settings($orig_vis);

// REST Financial Analytics Endpoint Check
wp_set_current_user(1);
$req_fin  = new WP_REST_Request('GET', '/aurum/v1/analytics/financial');
$resp_fin = rest_get_server()->dispatch($req_fin);
$fin_body = $resp_fin->get_data();
$fin_data = $fin_body['data'] ?? $fin_body;
t_assert($resp_fin->get_status() === 200 && array_key_exists('monthly_revenue_uzs', $fin_data), 'REST GET /aurum/v1/analytics/financial returns real financial KPIs');

// 8.9 WordPress Architecture, Plugin Separation, OOP REST PATCH, Redaction, Caching & Operational Logging
t_assert(defined('AURUM_CORE_VERSION') && class_exists('\Aurum\Core\Plugin'), 'Custom OOP plugin aurum-core is active and booted');

// Test PATCH partial update on product
$req_patch = new WP_REST_Request('PATCH', '/aurum/v1/products/' . $test_pid);
$req_patch->set_body_params(['price_uzs' => 11110000]);
$resp_patch = rest_get_server()->dispatch($req_patch);
t_assert($resp_patch->get_status() === 200 && (float) ($resp_patch->get_data()['data']['price_uzs'] ?? 0) === 11110000.0, 'REST PATCH /aurum/v1/products/{id} supports partial update cleanly');

// Test ApiResponder sensitive-field redaction
$redacted_sample = \Aurum\Core\Http\ApiResponder::strip_sensitive([
    'id'              => 1,
    'username'        => 'admin',
    'user_pass'       => '$P$SecretHash',
    'tg_token'        => '123456:SECRET',
    'session_token'   => 'abc123',
    'dedupe_hash'     => 'deadbeef',
    'idempotency_key' => 'idem_xyz',
]);
t_assert(
    isset($redacted_sample['username']) && !isset($redacted_sample['user_pass']) && !isset($redacted_sample['tg_token']) && !isset($redacted_sample['session_token']) && !isset($redacted_sample['dedupe_hash']),
    'ApiResponder unconditionally strips passwords, tokens, and internal hashes'
);

// Test Logger redaction + persistence + REST /logs endpoint
$log_id = \Aurum\Core\Logging\Logger::info('test_redaction', 'Testing secret redaction', ['password' => 'supersecret', 'api_key' => 'sk_123', 'safe' => 'ok'], 'system', 1);
$logs_q = \Aurum\Core\Logging\Logger::query(['action' => 'test_redaction', 'page' => 1, 'per_page' => 5]);
t_assert($log_id > 0 && !empty($logs_q['items']) && strpos($logs_q['items'][0]['context_json'], 'supersecret') === false && strpos($logs_q['items'][0]['context_json'], '[REDACTED]') !== false, 'Operational Logger persists logs and redacts secrets');

$req_logs  = new WP_REST_Request('GET', '/aurum/v1/logs');
$resp_logs = rest_get_server()->dispatch($req_logs);
t_assert($resp_logs->get_status() === 200 && ($resp_logs->get_data()['success'] ?? false) === true && ($resp_logs->get_data()['total'] ?? 0) >= 1, 'REST GET /aurum/v1/logs returns paginated operational logs for admin');

// Test /me auth protection & zero-secret payload
wp_set_current_user(0);
$resp_me_guest = rest_get_server()->dispatch(new WP_REST_Request('GET', '/aurum/v1/me'));
t_assert($resp_me_guest->get_status() === 401, 'REST GET /aurum/v1/me blocks unauthenticated guests (401)');

wp_set_current_user(1);
$resp_me_auth = rest_get_server()->dispatch(new WP_REST_Request('GET', '/aurum/v1/me'));
$me_data      = $resp_me_auth->get_data()['data'] ?? [];
t_assert($resp_me_auth->get_status() === 200 && !empty($me_data['username']) && !isset($me_data['user_pass']), 'REST GET /aurum/v1/me returns sanitized profile with zero passwords/tokens');

// Test CacheManager remember & invalidation
$c_hits = 0;
$v1 = \Aurum\Core\Cache\CacheManager::remember('unit_test_key', 60, function () use (&$c_hits) { $c_hits++; return 'cached_val'; });
$v2 = \Aurum\Core\Cache\CacheManager::remember('unit_test_key', 60, function () use (&$c_hits) { $c_hits++; return 'recomputed'; });
\Aurum\Core\Cache\CacheManager::forget('unit_test_key');
t_assert($v1 === 'cached_val' && $v2 === 'cached_val' && $c_hits === 1, 'CacheManager caches via WP Object Cache + Transients and avoids redundant recomputation');

// Clean up test log row
global $wpdb;
$wpdb->delete(jl_db_table('audit_logs'), ['id' => $log_id], ['%d']);

// 8.95 Sections 5 & 6: Native WooCommerce HPOS Payment Service, Partial Refunds, HMAC-SHA256 Webhook, CSV Export & Category Visibility
$wc_svc = \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance();
\Aurum\Core\Cache\CacheManager::flush_all();

// Create real WooCommerce orders using native WC CRUD APIs
$make_wc_order = function ($amount, $status, $name, $tx) {
    $o   = wc_create_order();
    $fee = new WC_Order_Item_Fee();
    $fee->set_name('Test Jewellery Sale');
    $fee->set_total($amount);
    $o->add_item($fee);
    $o->set_billing_first_name($name);
    $o->set_payment_method('stripe');
    $o->set_payment_method_title('Stripe');
    $o->set_currency('USD');
    $o->calculate_totals();
    $o->set_transaction_id($tx);
    $o->update_meta_data('_jl_tx_ref', $tx);
    if ($status === 'paid') {
        $o->payment_complete($tx);
    } else {
        $o->update_status($status);
    }
    $o->save();
    return $o;
};

$wc_base_rev = $wc_svc->get_financial_analytics()['total_revenue_uzs'];
$o_paid = $make_wc_order(600, 'paid',      'WC Paid Buyer',      'WC-TX-PAID-' . time());
$o_pend = $make_wc_order(200, 'pending',   'WC Pending Buyer',   'WC-TX-PEND-' . time());
$o_fail = $make_wc_order(900, 'failed',    'WC Failed Buyer',    'WC-TX-FAIL-' . time());
$o_canc = $make_wc_order(800, 'cancelled', 'WC Cancelled Buyer', 'WC-TX-CANC-' . time());

// Issue a partial refund of $150 USD on the paid order -> net revenue increase must be exactly $450 USD
$partial_ref = wc_create_refund(['amount' => 150, 'reason' => 'Partial test refund', 'order_id' => $o_paid->get_id()]);
\Aurum\Core\Cache\CacheManager::forget('wc_financial_analytics_v2');
$wc_fin = $wc_svc->get_financial_analytics();
$delta_rev = $wc_fin['total_revenue_uzs'] - $wc_base_rev;
t_assert(abs($delta_rev - 450.0) < 0.01, 'WooCommerce HPOS analytics calculates net revenue after partial refund ($600 - $150 = $450) and excludes failed/cancelled/pending', 'delta=' . $delta_rev);
t_assert(count($wc_fin['monthly_trend_12m']) === 12 && count($wc_fin['daily_trend_14d']) === 14 && isset($wc_fin['status_distribution']['paid']), 'Executive charts return 12-month revenue, 14-day sales, and status distribution');

// Search WooCommerce payment history by Order ID, Customer Name, and Transaction ID
$by_oid = $wc_svc->query_payments(['search' => (string) $o_paid->get_id()]);
$by_cus = $wc_svc->query_payments(['search' => 'WC Paid Buyer']);
t_assert($by_oid['total'] >= 1 && $by_cus['total'] >= 1, 'WooCommerce payment history searches by Order ID, Customer Name, and TX ID');

// CSV Export verification
$csv_out = $wc_svc->build_csv_report(['search' => 'WC Paid Buyer']);
t_assert(strpos($csv_out, 'Net Revenue (USD)') !== false && strpos($csv_out, '450') !== false, 'CSV financial export outputs real WooCommerce net revenue in USD');

// HMAC-SHA256 Webhook verification (rejects unsigned/spoofed frontend calls, rejects amount mismatch, settles valid signed call, handles replay idempotently)
$wh_payload = ['order_id' => $o_pend->get_id(), 'transaction_id' => 'GW-SIG-' . time(), 'event' => 'payment.succeeded', 'amount_usd' => 200];
$wh_raw     = wp_json_encode($wh_payload);
$wh_secret  = $wc_svc->get_webhook_secret();
$wh_sig     = 'sha256=' . hash_hmac('sha256', $wh_raw, $wh_secret);

$wh_unsigned = $wc_svc->process_verified_webhook($wh_raw, '', $wh_payload);
t_assert(is_wp_error($wh_unsigned) && $wh_unsigned->get_error_code() === 'invalid_signature', 'Unsigned/spoofed frontend payment webhook rejected (403)');

$wh_bad_amt_payload = array_merge($wh_payload, ['amount_usd' => 100]);
$wh_bad_raw         = wp_json_encode($wh_bad_amt_payload);
$wh_bad_sig         = 'sha256=' . hash_hmac('sha256', $wh_bad_raw, $wh_secret);
$wh_bad_amt         = $wc_svc->process_verified_webhook($wh_bad_raw, $wh_bad_sig, $wh_bad_amt_payload);
t_assert(is_wp_error($wh_bad_amt) && $wh_bad_amt->get_error_code() === 'amount_mismatch', 'Webhook with mismatched payment amount rejected (422)');

$wh_ok = $wc_svc->process_verified_webhook($wh_raw, $wh_sig, $wh_payload);
t_assert(!is_wp_error($wh_ok) && ($wh_ok['duplicate'] ?? true) === false && ($wh_ok['payment']['status'] ?? '') === 'paid', 'Valid HMAC-SHA256 webhook settles WooCommerce order securely');

$wh_replay = $wc_svc->process_verified_webhook($wh_raw, $wh_sig, $wh_payload);
t_assert(!is_wp_error($wh_replay) && ($wh_replay['duplicate'] ?? false) === true, 'Duplicate webhook replay handled idempotently without double-processing');

// Category visibility toggle check
$all_cats_before = jl_get_db_categories(true, false);
$vis_cat_id      = (int) ($all_cats_before[0]['id'] ?? 0);
if ($vis_cat_id > 0) {
    $t1 = jl_toggle_category_visibility($vis_cat_id);
    $vis_only = jl_get_db_categories(true, true);
    $still_shown = false;
    foreach ($vis_only as $vc) {
        if ((int) $vc['id'] === $vis_cat_id) $still_shown = true;
    }
    jl_toggle_category_visibility($vis_cat_id); // restore
    t_assert(!is_wp_error($t1) && !$still_shown, 'Category visibility toggle immediately hides category from frontend queries');
}

// Clean up temporary WooCommerce test orders & synced ledger rows
foreach ([$o_paid, $o_pend, $o_fail, $o_canc] as $to) {
    $oid = (int) $to->get_id();
    $wpdb->delete(jl_db_table('payments'), ['order_id' => $oid], ['%d']);
    $to->delete(true);
}
\Aurum\Core\Cache\CacheManager::flush_all();

// 8.99 Sections 7 & 8: Native WP User CRUD, Secure Password Hashing, Deactivation Login Block, RBAC & Financial Soft-Archive
wp_set_current_user(1);
$uo_svc = \Aurum\Core\Users\UserOrderService::instance();
\Aurum\Core\Security\SecurityGuard::instance()->ensure_capabilities();
t_assert(current_user_can('aurum_manage_store') && current_user_can('aurum_manage_users') && current_user_can('aurum_manage_orders'), 'Custom RBAC capabilities granted to administrator');

$test_uname = 'aurumtest_' . time();
$test_email = $test_uname . '@example.com';
$test_pass  = 'AurumSecure#2026';
$u_created  = $uo_svc->create_user([
    'username'   => $test_uname,
    'email'      => $test_email,
    'password'   => $test_pass,
    'first_name' => 'Test',
    'last_name'  => 'Client',
    'phone'      => '+998 90 123 45 67',
    'role'       => 'customer',
]);
t_assert(!is_wp_error($u_created) && !empty($u_created['id']), 'User CREATE via wp_insert_user() persists account & metadata');
$test_uid = (int) ($u_created['id'] ?? 0);

// Verify password is securely hashed (never stored in plain text)
$raw_wp_user = get_user_by('id', $test_uid);
t_assert($raw_wp_user && $raw_wp_user->user_pass !== $test_pass && wp_check_password($test_pass, $raw_wp_user->user_pass, $test_uid), 'User password securely hashed via WordPress API (never plain-text)');

// Verify non-admin customer is blocked (403) from admin REST routes
wp_set_current_user($test_uid);
$resp_cust_users = rest_get_server()->dispatch(new WP_REST_Request('GET', '/aurum/v1/users'));
$resp_cust_orders = rest_get_server()->dispatch(new WP_REST_Request('GET', '/aurum/v1/orders'));
t_assert($resp_cust_users->get_status() === 403 && $resp_cust_orders->get_status() === 403, 'RBAC blocks non-admin users from /users and /orders REST endpoints (403)');

// Update user profile, role, and deactivate account as admin
wp_set_current_user(1);
$u_upd = $uo_svc->update_user($test_uid, ['city' => 'Tashkent', 'role' => 'subscriber', 'account_status' => 'deactivated']);
t_assert(!is_wp_error($u_upd) && $u_upd['city'] === 'Tashkent' && $u_upd['primary_role'] === 'subscriber' && $u_upd['account_status'] === 'deactivated', 'User UPDATE changes metadata, role, and deactivates account');

// Deactivated user MUST be blocked on wp_authenticate
$auth_blocked = wp_authenticate($test_uname, $test_pass);
t_assert(is_wp_error($auth_blocked) && $auth_blocked->get_error_code() === 'account_deactivated', 'Deactivated user account is strictly blocked from logging in');

// Re-activate and verify profile retrieval + search/filter
$uo_svc->update_user($test_uid, ['account_status' => 'active']);
$auth_ok = wp_authenticate($test_uname, $test_pass);
t_assert($auth_ok instanceof WP_User && (int) $auth_ok->ID === $test_uid, 'Re-activated user can authenticate cleanly');

$u_prof = $uo_svc->get_user_profile($test_uid);
t_assert(!is_wp_error($u_prof) && isset($u_prof['orders'], $u_prof['payments'], $u_prof['wishlist'], $u_prof['activity']), 'User profile aggregates orders, payments, wishlist, and audit activity');

// Prevent self-deactivation and self-demotion for active admin
$self_deact = $uo_svc->update_user(1, ['account_status' => 'deactivated']);
$self_dem   = $uo_svc->update_user(1, ['role' => 'subscriber']);
t_assert(is_wp_error($self_deact) && is_wp_error($self_dem), 'Admin self-deactivation and self-demotion are blocked');

// Verify financial record permanent deletion is forbidden via REST API
$resp_del_pay = rest_get_server()->dispatch(new WP_REST_Request('DELETE', '/aurum/v1/payments/1'));
t_assert($resp_del_pay->get_status() === 403, 'REST DELETE /aurum/v1/payments/{id} forbids permanent financial record deletion (403)');

// Verify soft-archive on WooCommerce order preserves order record
$o_arch = wc_create_order();
$o_arch->set_currency('USD');
$o_arch->save();
$resp_arch = rest_get_server()->dispatch(new WP_REST_Request('DELETE', '/aurum/v1/orders/' . $o_arch->get_id()));
$arch_data = $resp_arch->get_data()['data'] ?? [];
t_assert($resp_arch->get_status() === 200 && !empty($arch_data['archived']) && $arch_data['permanently_deleted'] === false && wc_get_order($o_arch->get_id()) instanceof WC_Order, 'REST DELETE /aurum/v1/orders/{id} soft-archives and preserves financial order history');
$o_arch->delete(true);

// Verify environment variable secret precedence
putenv('AURUM_TEST_SECRET=env_wins_123');
t_assert(\Aurum\Core\Security\SecurityGuard::get_secret('AURUM_TEST_SECRET', 'jl_nonexistent_opt', 'fallback') === 'env_wins_123', 'SecurityGuard prioritizes server environment variables for sensitive credentials');
putenv('AURUM_TEST_SECRET');

// Clean up test user
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user($test_uid);

// 9. REST API Dispatch Verification (Public + Auth Guard + Admin)
$server = rest_get_server();
$req_pub = new WP_REST_Request('GET', '/aurum/v1/products');
$req_pub->set_param('per_page', 4);
$req_pub->set_param('sort', 'price-desc');
$resp_pub = $server->dispatch($req_pub);
t_assert($resp_pub->get_status() === 200 && count($resp_pub->get_data()['items']) === 4, 'REST GET /aurum/v1/products returns paginated DB items');

wp_set_current_user(0);
$req_unauth = new WP_REST_Request('POST', '/aurum/v1/products');
$resp_unauth = $server->dispatch($req_unauth);
t_assert(in_array($resp_unauth->get_status(), [401, 403], true), 'REST POST /aurum/v1/products blocks unauthenticated users (' . $resp_unauth->get_status() . ')');

wp_set_current_user(1);
$req_stats  = new WP_REST_Request('GET', '/aurum/v1/dashboard/stats');
$resp_stats = $server->dispatch($req_stats);
$stats_body = $resp_stats->get_data();
$stats_data = $stats_body['data'] ?? $stats_body;
t_assert($resp_stats->get_status() === 200 && ($stats_body['success'] ?? false) === true && ($stats_data['products_total'] ?? 0) >= 60, 'REST GET /aurum/v1/dashboard/stats returns standardized JSON envelope for admin');

// Clean up test product
$del_prod = jl_delete_product_record($test_pid);
t_assert(!is_wp_error($del_prod) && !empty($del_prod['deleted']), 'Product DELETE removes both WooCommerce post and jl_product_meta');

// 10. Create one record specifically to test persistence across process restart
$persist_rec = jl_create_inquiry_record([
    'form_type' => 'contact',
    'full_name' => 'Persist Test Client',
    'phone'     => '+998 99 888 77 66',
    'email'     => 'persist@aurum.uz',
    'subject'   => 'Restart Persistence Verification',
    'message'   => 'Verifying SQLite durability across PHP process restarts ' . time(),
]);
t_assert(!is_wp_error($persist_rec) && !empty($persist_rec['id']), 'Created persistence check record #' . ($persist_rec['id'] ?? 0));
echo "PERSIST_ID=" . (int) ($persist_rec['id'] ?? 0) . "\n";

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
