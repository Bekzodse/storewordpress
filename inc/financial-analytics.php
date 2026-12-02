<?php
/**
 * AURUM Jewelry Store — Payment Verification, Audit Trail, Real SQL Financial Analytics
 * & Excel (.xls) / Binary PDF (.pdf) Report Exporters
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================================
 * 1. IMMUTABLE PAYMENT AUDIT TRAIL (wp_jl_payment_events)
 * ============================================================================ */

function jl_log_payment_event($payment_id, $event_type, $old_status = '', $new_status = '', $note = '') {
    global $wpdb;
    $wpdb->insert(jl_db_table('payment_events'), [
        'payment_id'    => (int) $payment_id,
        'event_type'    => sanitize_key($event_type),
        'old_status'    => sanitize_key($old_status),
        'new_status'    => sanitize_key($new_status),
        'actor_user_id' => get_current_user_id(),
        'note'          => sanitize_textarea_field($note),
        'created_at'    => current_time('mysql'),
    ]);
}

function jl_get_payment_events($payment_id) {
    global $wpdb;
    $table = jl_db_table('payment_events');
    $rows  = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE payment_id = %d ORDER BY id DESC",
        (int) $payment_id
    ), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

/**
 * Return complete payment details: payment record, linked WooCommerce order + line items, and full audit timeline.
 */
function jl_get_payment_details($payment_id) {
    global $wpdb;
    $table = jl_db_table('payments');
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $payment_id), ARRAY_A);
    if (!$row) {
        return new WP_Error('not_found', 'Payment transaction not found.', ['status' => 404]);
    }

    $order_info = null;
    if ((int) $row['order_id'] > 0 && function_exists('wc_get_order')) {
        $order = wc_get_order((int) $row['order_id']);
        if ($order) {
            $items = [];
            foreach ($order->get_items() as $item) {
                $items[] = [
                    'name'     => $item->get_name(),
                    'quantity' => (int) $item->get_quantity(),
                    'total'    => (float) $item->get_total(),
                ];
            }
            $order_info = [
                'id'           => $order->get_id(),
                'order_number' => $order->get_order_number(),
                'status'       => $order->get_status(),
                'total'        => (float) $order->get_total(),
                'currency'     => $order->get_currency(),
                'payment_title'=> $order->get_payment_method_title(),
                'billing_city' => $order->get_billing_city(),
                'edit_url'     => admin_url('post.php?post=' . $order->get_id() . '&action=edit'),
                'items'        => $items,
            ];
        }
    }

    return [
        'payment' => $row,
        'order'   => $order_info,
        'events'  => jl_get_payment_events((int) $row['id']),
    ];
}

/* ============================================================================
 * 2. BACKEND TRANSACTION VERIFICATION & SECURE STATUS MACHINE
 * ============================================================================ */

function jl_allowed_payment_transitions() {
    return [
        'pending'   => ['paid', 'failed', 'cancelled'],
        'paid'      => ['refunded'],
        'failed'    => ['pending', 'cancelled'],
        'cancelled' => [],
        'refunded'  => [],
    ];
}

/**
 * Verify a payment transaction on the backend (amount integrity, duplicate-paid guard, WC order match).
 */
function jl_verify_payment_transaction($payment_id, $note = '') {
    global $wpdb;
    $table = jl_db_table('payments');
    $id    = (int) $payment_id;
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
    if (!$row) {
        return new WP_Error('not_found', 'Payment record not found.', ['status' => 404]);
    }

    if ((float) $row['amount_uzs'] <= 0) {
        return new WP_Error('verification_failed', 'Transaction amount must be positive to verify.', ['status' => 422]);
    }

    if (in_array($row['status'], ['failed', 'cancelled'], true)) {
        return new WP_Error('verification_failed', 'Cannot verify a failed or cancelled payment.', ['status' => 422]);
    }

    // Check linked WooCommerce order amount consistency if order_id > 0
    if ((int) $row['order_id'] > 0 && function_exists('wc_get_order')) {
        $order = wc_get_order((int) $row['order_id']);
        if (!$order) {
            return new WP_Error('verification_failed', 'Linked WooCommerce order #' . (int) $row['order_id'] . ' does not exist.', ['status' => 422]);
        }
        $order_total = (float) $order->get_total();
        if (abs($order_total - (float) $row['amount_uzs']) > 1.0) {
            return new WP_Error('amount_mismatch', sprintf('Payment amount (%s) does not match WooCommerce order total (%s).', $row['amount_uzs'], $order_total), ['status' => 422]);
        }
        // Prevent duplicate paid verification for the same order
        $other_paid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE order_id = %d AND status = 'paid' AND id != %d LIMIT 1",
            (int) $row['order_id'],
            $id
        ));
        if ($other_paid > 0) {
            return new WP_Error('duplicate_order_payment', 'Another paid transaction (#' . $other_paid . ') already exists for Order #' . (int) $row['order_id'] . '.', ['status' => 409]);
        }
    }

    $now = current_time('mysql');
    $wpdb->update($table, [
        'is_verified' => 1,
        'verified_by' => get_current_user_id(),
        'verified_at' => $now,
        'updated_at'  => $now,
    ], ['id' => $id]);

    jl_log_payment_event($id, 'verified', $row['status'], $row['status'], $note ?: 'Transaction verified on backend.');
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_finance();
    }
    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('payment_verified', sprintf('Payment #%d (%s) verified.', $id, $row['transaction_ref']), ['amount_uzs' => $row['amount_uzs']], 'payment', $id);
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
}

/**
 * Secure payment status update with workflow transition enforcement, duplicate guard, WC sync, and audit log.
 */
function jl_update_payment_status_secure($payment_id, $new_status, $note = '') {
    global $wpdb;
    $table      = jl_db_table('payments');
    $id         = (int) $payment_id;
    $new_status = sanitize_key($new_status);

    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
    if (!$row) {
        return new WP_Error('not_found', 'Payment record not found.', ['status' => 404]);
    }

    $old_status = $row['status'];
    if ($old_status === $new_status) {
        return $row;
    }

    $transitions = jl_allowed_payment_transitions();
    if (!isset($transitions[$old_status]) || !in_array($new_status, $transitions[$old_status], true)) {
        return new WP_Error(
            'invalid_transition',
            sprintf('Status transition "%s" → "%s" is not permitted.', $old_status, $new_status),
            ['status' => 422]
        );
    }

    // Prevent duplicate paid payment for the same WooCommerce order
    if ($new_status === 'paid' && (int) $row['order_id'] > 0) {
        $other_paid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE order_id = %d AND status = 'paid' AND id != %d LIMIT 1",
            (int) $row['order_id'],
            $id
        ));
        if ($other_paid > 0) {
            return new WP_Error('duplicate_order_payment', 'Order #' . (int) $row['order_id'] . ' already has a paid transaction (#' . $other_paid . ').', ['status' => 409]);
        }
    }

    $now    = current_time('mysql');
    $update = [
        'status'     => $new_status,
        'updated_at' => $now,
    ];
    if ($new_status === 'paid') {
        $update['paid_at']     = $row['paid_at'] ?: $now;
        $update['is_verified'] = 1;
        $update['verified_by'] = get_current_user_id();
        $update['verified_at'] = $now;
    }
    if ($note !== '') {
        $update['notes'] = trim(($row['notes'] ? $row['notes'] . "\n" : '') . '[' . $now . '] ' . sanitize_textarea_field($note));
    }

    $wpdb->update($table, $update, ['id' => $id]);
    jl_log_payment_event($id, 'status_change', $old_status, $new_status, $note ?: "Status updated from {$old_status} to {$new_status}.");
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_finance();
    }
    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('payment_status_changed', sprintf('Payment #%d status %s -> %s.', $id, $old_status, $new_status), ['old' => $old_status, 'new' => $new_status], 'payment', $id);
    }

    // Sync linked WooCommerce order status cleanly
    if ((int) $row['order_id'] > 0 && function_exists('wc_get_order')) {
        $order = wc_get_order((int) $row['order_id']);
        if ($order) {
            $map = [
                'paid'      => 'processing',
                'failed'    => 'failed',
                'cancelled' => 'cancelled',
                'refunded'  => 'refunded',
                'pending'   => 'pending',
            ];
            if (isset($map[$new_status]) && $order->get_status() !== $map[$new_status]) {
                $order->update_status($map[$new_status], 'Updated from AURUM Payment Ledger: ' . ($note ?: $new_status));
            }
        }
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
}

/* ============================================================================
 * 3. REAL SQL FINANCIAL ANALYTICS ENGINE (ZERO FAKE NUMBERS)
 * ============================================================================ */

function jl_get_financial_analytics($filters = []) {
    $is_unfiltered = empty($filters['date_from']) && empty($filters['date_to']);
    if ($is_unfiltered && class_exists('\Aurum\Core\Cache\CacheManager')) {
        return \Aurum\Core\Cache\CacheManager::remember('financial_analytics_all', 120, function () {
            return jl_compute_financial_analytics([]);
        });
    }
    return jl_compute_financial_analytics($filters);
}

function jl_compute_financial_analytics($filters = []) {
    global $wpdb;
    $table    = jl_db_table('payments');
    $usd_rate = function_exists('jl_get_usd_rate') ? jl_get_usd_rate() : 1.0;

    // Optional date range filter for scoped reports
    $where  = ['1=1'];
    $params = [];
    if (!empty($filters['date_from'])) {
        $where[]  = 'created_at >= %s';
        $params[] = sanitize_text_field($filters['date_from']) . ' 00:00:00';
    }
    if (!empty($filters['date_to'])) {
        $where[]  = 'created_at <= %s';
        $params[] = sanitize_text_field($filters['date_to']) . ' 23:59:59';
    }
    $scope_sql = implode(' AND ', $where);

    $q = function ($sql, $extra = []) use ($wpdb, $params) {
        $all = array_merge($params, $extra);
        return !empty($all) ? $wpdb->get_var($wpdb->prepare($sql, $all)) : $wpdb->get_var($sql);
    };

    $total_payments     = (int) $q("SELECT COUNT(*) FROM {$table} WHERE {$scope_sql}");
    $successful         = (int) $q("SELECT COUNT(*) FROM {$table} WHERE {$scope_sql} AND status = 'paid'");
    $pending            = (int) $q("SELECT COUNT(*) FROM {$table} WHERE {$scope_sql} AND status = 'pending'");
    $failed             = (int) $q("SELECT COUNT(*) FROM {$table} WHERE {$scope_sql} AND status = 'failed'");
    $cancelled          = (int) $q("SELECT COUNT(*) FROM {$table} WHERE {$scope_sql} AND status = 'cancelled'");
    $refunded           = (int) $q("SELECT COUNT(*) FROM {$table} WHERE {$scope_sql} AND status = 'refunded'");
    $verified_count     = (int) $q("SELECT COUNT(*) FROM {$table} WHERE {$scope_sql} AND is_verified = 1");

    // STRICT: Only status = 'paid' is counted as revenue! Never failed/cancelled/refunded/pending.
    $total_rev_uzs      = (float) $q("SELECT COALESCE(SUM(amount_uzs), 0) FROM {$table} WHERE {$scope_sql} AND status = 'paid'");
    $pending_amt_uzs    = (float) $q("SELECT COALESCE(SUM(amount_uzs), 0) FROM {$table} WHERE {$scope_sql} AND status = 'pending'");
    $refunded_amt_uzs   = (float) $q("SELECT COALESCE(SUM(amount_uzs), 0) FROM {$table} WHERE {$scope_sql} AND status = 'refunded'");

    // Time-window revenue strictly from actual DB timestamps (COALESCE(paid_at, created_at))
    $now_ts      = current_time('timestamp');
    $day_start   = date('Y-m-d 00:00:00', $now_ts);
    $week_start  = date('Y-m-d 00:00:00', strtotime('-6 days', $now_ts));
    $month_start = date('Y-m-01 00:00:00', $now_ts);
    $year_start  = date('Y-01-01 00:00:00', $now_ts);

    $daily_rev_uzs   = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount_uzs), 0) FROM {$table} WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= %s", $day_start));
    $weekly_rev_uzs  = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount_uzs), 0) FROM {$table} WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= %s", $week_start));
    $monthly_rev_uzs = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount_uzs), 0) FROM {$table} WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= %s", $month_start));
    $yearly_rev_uzs  = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount_uzs), 0) FROM {$table} WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= %s", $year_start));

    // Revenue by provider (paid only)
    $prov_sql  = "SELECT provider, COUNT(*) AS tx_count, COALESCE(SUM(amount_uzs), 0) AS total_uzs FROM {$table} WHERE {$scope_sql} AND status = 'paid' GROUP BY provider ORDER BY total_uzs DESC";
    $providers = !empty($params) ? $wpdb->get_results($wpdb->prepare($prov_sql, $params), ARRAY_A) : $wpdb->get_results($prov_sql, ARRAY_A);

    // 14-day daily paid revenue series
    $trend_start = date('Y-m-d 00:00:00', strtotime('-13 days', $now_ts));
    $raw_trend   = $wpdb->get_results($wpdb->prepare(
        "SELECT SUBSTR(COALESCE(paid_at, created_at), 1, 10) AS rev_day, COUNT(*) AS tx_count, COALESCE(SUM(amount_uzs), 0) AS total_uzs
         FROM {$table}
         WHERE status = 'paid' AND COALESCE(paid_at, created_at) >= %s
         GROUP BY rev_day
         ORDER BY rev_day ASC",
        $trend_start
    ), ARRAY_A);
    $trend_map = [];
    foreach ((array) $raw_trend as $rt) {
        $trend_map[$rt['rev_day']] = ['tx_count' => (int) $rt['tx_count'], 'total_uzs' => (float) $rt['total_uzs']];
    }
    $daily_trend = [];
    for ($i = 13; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days", $now_ts));
        $daily_trend[] = [
            'date'      => $d,
            'tx_count'  => $trend_map[$d]['tx_count'] ?? 0,
            'total_uzs' => $trend_map[$d]['total_uzs'] ?? 0.0,
        ];
    }

    return [
        'total_payments'          => $total_payments,
        'successful_payments'     => $successful,
        'pending_payments'        => $pending,
        'failed_payments'         => $failed,
        'cancelled_payments'      => $cancelled,
        'refunded_payments'       => $refunded,
        'cancelled_and_refunded'  => $cancelled + $refunded,
        'verified_payments'       => $verified_count,
        'total_revenue_uzs'       => $total_rev_uzs,
        'total_revenue_usd'       => round($total_rev_uzs / $usd_rate, 2),
        'daily_revenue_uzs'       => $daily_rev_uzs,
        'daily_revenue_usd'       => round($daily_rev_uzs / $usd_rate, 2),
        'weekly_revenue_uzs'      => $weekly_rev_uzs,
        'weekly_revenue_usd'      => round($weekly_rev_uzs / $usd_rate, 2),
        'monthly_revenue_uzs'     => $monthly_rev_uzs,
        'monthly_revenue_usd'     => round($monthly_rev_uzs / $usd_rate, 2),
        'yearly_revenue_uzs'      => $yearly_rev_uzs,
        'yearly_revenue_usd'      => round($yearly_rev_uzs / $usd_rate, 2),
        'pending_amount_uzs'      => $pending_amt_uzs,
        'refunded_amount_uzs'     => $refunded_amt_uzs,
        'revenue_by_provider'     => is_array($providers) ? $providers : [],
        'daily_trend_14d'         => $daily_trend,
        'generated_at'            => current_time('mysql'),
    ];
}

/* ============================================================================
 * 4. EXCEL (.xls SpreadsheetML) & BINARY PDF (.pdf) FINANCIAL EXPORTERS
 * ============================================================================ */

function jl_build_financial_excel_xml($filters = []) {
    $use_wc    = !empty($filters['source']) && $filters['source'] === 'wc' && class_exists('\Aurum\Core\WooCommerce\PaymentAnalyticsService');
    $analytics = $use_wc ? \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->get_financial_analytics($filters) : jl_get_financial_analytics($filters);
    $txs       = $use_wc ? \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->query_payments(array_merge($filters, ['page' => 1, 'per_page' => 5000])) : jl_query_payments(array_merge($filters, ['page' => 1, 'per_page' => 5000]));

    $x = function ($val) {
        return htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
    $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";

    // Sheet 1: Financial Summary
    $xml .= '<Worksheet ss:Name="Financial Summary"><Table>' . "\n";
    $summary_rows = [
        ['AURUM Fine Jewellery — Financial Analytics Report', $analytics['generated_at']],
        ['Metric', 'Value'],
        ['Total Payments', $analytics['total_payments']],
        ['Successful Payments (Paid)', $analytics['successful_payments']],
        ['Pending Payments', $analytics['pending_payments']],
        ['Failed Payments', $analytics['failed_payments']],
        ['Cancelled Payments', $analytics['cancelled_payments']],
        ['Refunded Payments', $analytics['refunded_payments']],
        ['Total Revenue (USD)', $analytics['total_revenue_usd']],
        ['Daily Revenue (USD)', $analytics['daily_revenue_usd']],
        ['Weekly Revenue (USD)', $analytics['weekly_revenue_usd']],
        ['Monthly Revenue (USD)', $analytics['monthly_revenue_usd']],
        ['Yearly Revenue (USD)', $analytics['yearly_revenue_usd']],
        ['Pending Amount (USD)', $analytics['pending_amount_uzs']],
        ['Refunded Amount (USD)', $analytics['refunded_amount_uzs']],
    ];
    foreach ($summary_rows as $r) {
        $type = is_numeric($r[1]) ? 'Number' : 'String';
        $xml .= '<Row><Cell><Data ss:Type="String">' . $x($r[0]) . '</Data></Cell><Cell><Data ss:Type="' . $type . '">' . $x($r[1]) . '</Data></Cell></Row>' . "\n";
    }
    $xml .= '</Table></Worksheet>' . "\n";

    // Sheet 2: Transactions Ledger
    $xml .= '<Worksheet ss:Name="Payment Transactions"><Table>' . "\n";
    $headers = ['ID', 'Transaction Ref', 'Order ID', 'Customer', 'Phone', 'Email', 'Provider', 'Amount (USD)', 'Status', 'Verified', 'Paid At', 'Created At'];
    $xml .= '<Row>';
    foreach ($headers as $h) {
        $xml .= '<Cell><Data ss:Type="String">' . $x($h) . '</Data></Cell>';
    }
    $xml .= '</Row>' . "\n";

    foreach ($txs['items'] as $row) {
        $xml .= '<Row>';
        $xml .= '<Cell><Data ss:Type="Number">' . (int) $row['id'] . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x($row['transaction_ref']) . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="Number">' . (int) $row['order_id'] . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x($row['customer_name']) . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x($row['customer_phone']) . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x($row['customer_email']) . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x(strtoupper($row['provider'])) . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="Number">' . (float) $row['amount_usd'] . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x(strtoupper($row['status'])) . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . (!empty($row['is_verified']) ? 'YES' : 'NO') . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x($row['paid_at'] ?? '') . '</Data></Cell>';
        $xml .= '<Cell><Data ss:Type="String">' . $x($row['created_at']) . '</Data></Cell>';
        $xml .= '</Row>' . "\n";
    }

    $xml .= '</Table></Worksheet></Workbook>';
    return $xml;
}

/**
 * Pure-PHP valid binary PDF 1.4 Financial Report Generator (zero external dependencies).
 */
function jl_build_financial_pdf_binary($filters = []) {
    $use_wc    = !empty($filters['source']) && $filters['source'] === 'wc' && class_exists('\Aurum\Core\WooCommerce\PaymentAnalyticsService');
    $analytics = $use_wc ? \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->get_financial_analytics($filters) : jl_get_financial_analytics($filters);
    $txs       = $use_wc ? \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->query_payments(array_merge($filters, ['page' => 1, 'per_page' => 200])) : jl_query_payments(array_merge($filters, ['page' => 1, 'per_page' => 200]));

    $esc = function ($s) {
        $ascii = preg_replace('/[^\x20-\x7E]/', ' ', (string) $s);
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    };

    $lines = [];
    $lines[] = ['bold', 16, 'AURUM FINE JEWELLERY - FINANCIAL ANALYTICS REPORT'];
    $lines[] = ['norm', 9,  'Generated: ' . $analytics['generated_at'] . '   |   Revenue strictly reflects PAID transactions only'];
    $lines[] = ['norm', 10, str_repeat('-', 96)];
    $lines[] = ['bold', 11, 'PAYMENT SUMMARY'];
    $lines[] = ['norm', 9,  sprintf('Total Payments: %d   |   Successful (Paid): %d   |   Pending: %d   |   Failed: %d   |   Cancelled: %d   |   Refunded: %d',
        $analytics['total_payments'], $analytics['successful_payments'], $analytics['pending_payments'],
        $analytics['failed_payments'], $analytics['cancelled_payments'], $analytics['refunded_payments'])];
    $lines[] = ['bold', 11, 'REVENUE ANALYTICS (PAID ONLY, USD)'];
    $lines[] = ['norm', 9,  sprintf('Total Revenue:   $%s USD', number_format($analytics['total_revenue_usd'], 2))];
    $lines[] = ['norm', 9,  sprintf('Daily Revenue:   $%s USD  |  Weekly Revenue:  $%s USD', number_format($analytics['daily_revenue_usd'], 2), number_format($analytics['weekly_revenue_usd'], 2))];
    $lines[] = ['norm', 9,  sprintf('Monthly Revenue: $%s USD  |  Yearly Revenue:  $%s USD', number_format($analytics['monthly_revenue_usd'], 2), number_format($analytics['yearly_revenue_usd'], 2))];
    $lines[] = ['norm', 10, str_repeat('-', 96)];
    $lines[] = ['bold', 11, 'PAYMENT TRANSACTIONS LEDGER (' . count($txs['items']) . ' shown / ' . $txs['total'] . ' total)'];
    $lines[] = ['bold', 8,  sprintf('%-18s %-18s %-10s %14s %-10s %-19s', 'TX REF', 'CUSTOMER', 'METHOD', 'AMOUNT (USD)', 'STATUS', 'CREATED AT')];

    foreach ($txs['items'] as $row) {
        $lines[] = ['norm', 8, sprintf(
            '%-18s %-18s %-10s %14s %-10s %-19s',
            substr($row['transaction_ref'], 0, 18),
            substr($row['customer_name'], 0, 18),
            substr(strtoupper($row['provider']), 0, 10),
            '$' . number_format((float) $row['amount_usd'], 2),
            strtoupper($row['status']),
            substr($row['created_at'], 0, 19)
        )];
    }

    // Paginate lines across A4 portrait pages (595 x 842 pt)
    $pages_lines = array_chunk($lines, 46);
    if (empty($pages_lines)) {
        $pages_lines = [[]];
    }

    $objects = [];
    // 1: Catalog, 2: Pages, 3: Font Courier, 4: Font Courier-Bold
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold >>';

    $page_ids = [];
    $next_id  = 5;
    foreach ($pages_lines as $p_idx => $p_lines) {
        $content_id = $next_id++;
        $page_id    = $next_id++;
        $page_ids[] = $page_id;

        $stream = "BT\n";
        $y      = 800;
        foreach ($p_lines as $l) {
            $font    = $l[0] === 'bold' ? '/F2' : '/F1';
            $size    = (int) $l[1];
            $stream .= sprintf("%s %d Tf 36 %d Td (%s) Tj\n", $font, $size, $y, $esc($l[2]));
            $stream .= "1 0 0 1 0 0 Tm\n";
            $y      -= ($size + 6);
        }
        $stream .= sprintf("/F1 8 Tf 36 28 Td (Page %d of %d) Tj\n", $p_idx + 1, count($pages_lines));
        $stream .= "ET\n";

        $objects[$content_id] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        $objects[$page_id]    = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
            $content_id
        );
    }

    $kids_str   = implode(' ', array_map(function ($id) { return $id . ' 0 R'; }, $page_ids));
    $objects[2] = sprintf('<< /Type /Pages /Kids [ %s ] /Count %d >>', $kids_str, count($page_ids));
    ksort($objects);

    $pdf     = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf         .= "{$id} 0 obj\n{$body}\nendobj\n";
    }

    $xref_pos = strlen($pdf);
    $count    = count($objects) + 1;
    $pdf     .= "xref\n0 {$count}\n";
    $pdf     .= "0000000000 65535 f \n";
    for ($i = 1; $i < $count; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref_pos}\n%%EOF";

    return $pdf;
}

// Secure Admin Download Endpoint for Excel & PDF Reports
add_action('admin_post_jl_export_financial_report', 'jl_handle_export_financial_report');
function jl_handle_export_financial_report() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized', 403);
    }
    check_admin_referer('jl_export_financial');

    $format  = sanitize_key($_GET['format'] ?? 'excel');
    $source  = sanitize_key($_GET['source'] ?? 'wc');
    $filters = [
        'source'    => $source,
        'status'    => sanitize_key($_GET['status'] ?? ''),
        'provider'  => sanitize_key($_GET['provider'] ?? ''),
        'search'    => sanitize_text_field($_GET['s'] ?? ''),
        'date_from' => sanitize_text_field($_GET['date_from'] ?? ''),
        'date_to'   => sanitize_text_field($_GET['date_to'] ?? ''),
    ];
    $stamp = date('Y-m-d');

    if ($format === 'csv' && class_exists('\Aurum\Core\WooCommerce\PaymentAnalyticsService')) {
        $csv = \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->build_csv_report($filters);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="aurum-financial-report-' . $stamp . '.csv"');
        header('Content-Length: ' . strlen($csv));
        echo $csv;
        exit;
    }

    if ($format === 'pdf') {
        $bin = jl_build_financial_pdf_binary($filters);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="aurum-financial-report-' . $stamp . '.pdf"');
        header('Content-Length: ' . strlen($bin));
        echo $bin;
        exit;
    }

    $xml = jl_build_financial_excel_xml($filters);
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="aurum-financial-report-' . $stamp . '.xls"');
    header('Content-Length: ' . strlen($xml));
    echo $xml;
    exit;
}
