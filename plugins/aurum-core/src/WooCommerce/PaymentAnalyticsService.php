<?php
/**
 * Native WooCommerce HPOS-Compatible Payment Management, Financial Analytics & Webhook Verification.
 * Single Source of Truth: Uses wc_get_orders(), wc_get_order(), WC_Order CRUD APIs, and wc_create_refund()
 * — never queries raw WooCommerce order tables directly and never duplicates WooCommerce's order system.
 */

namespace Aurum\Core\WooCommerce;

use Aurum\Core\Cache\CacheManager;
use Aurum\Core\Logging\Logger;
use WC_Order;
use WP_Error;

if (!defined('ABSPATH')) {
    exit;
}

final class PaymentAnalyticsService {
    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Map WooCommerce native order status to normalized payment status.
     */
    public static function map_wc_status(string $wc_status): string {
        $s = str_replace('wc-', '', strtolower($wc_status));
        if (in_array($s, ['processing', 'completed'], true)) {
            return 'paid';
        }
        if (in_array($s, ['pending', 'on-hold'], true)) {
            return 'pending';
        }
        if ($s === 'failed') {
            return 'failed';
        }
        if ($s === 'refunded') {
            return 'refunded';
        }
        if ($s === 'cancelled') {
            return 'cancelled';
        }
        return 'pending';
    }

    /**
     * Format a WC_Order into a unified, HPOS-safe payment transaction DTO.
     */
    public static function order_to_payment_dto(WC_Order $order): array {
        $order_id     = (int) $order->get_id();
        $wc_status    = (string) $order->get_status();
        $pay_status   = self::map_wc_status($wc_status);
        $gross_uzs    = (float) $order->get_total();
        $refunded_uzs = (float) $order->get_total_refunded();
        $net_uzs      = $pay_status === 'paid' ? max(0.0, $gross_uzs - $refunded_uzs) : 0.0;
        $usd_rate     = function_exists('jl_get_usd_rate') ? jl_get_usd_rate() : 1.0;

        $tx_id = (string) $order->get_transaction_id();
        if ($tx_id === '') {
            $tx_id = (string) $order->get_meta('_jl_tx_ref');
        }
        if ($tx_id === '') {
            $tx_id = 'WC-ORD-' . $order_id;
        }

        $created_dt = $order->get_date_created();
        $paid_dt    = $order->get_date_paid();
        $created_at = $created_dt ? $created_dt->date('Y-m-d H:i:s') : current_time('mysql');
        $paid_at    = $paid_dt ? $paid_dt->date('Y-m-d H:i:s') : ($pay_status === 'paid' ? $created_at : null);

        $customer_name = trim($order->get_formatted_billing_full_name());
        if ($customer_name === '') {
            $customer_name = $order->get_billing_email() ?: 'Guest Customer';
        }

        return [
            'id'              => $order_id,
            'order_id'        => $order_id,
            'order_number'    => (string) $order->get_order_number(),
            'user_id'         => (int) $order->get_user_id(),
            'transaction_ref' => $tx_id,
            'provider'        => (string) ($order->get_payment_method() ?: 'cod'),
            'provider_title'  => (string) ($order->get_payment_method_title() ?: strtoupper($order->get_payment_method() ?: 'cod')),
            'amount_uzs'      => $gross_uzs,
            'refunded_uzs'    => $refunded_uzs,
            'net_revenue_uzs' => $net_uzs,
            'amount_usd'      => round($gross_uzs / $usd_rate, 2),
            'currency'        => (string) ($order->get_currency() ?: 'USD'),
            'wc_status'       => $wc_status,
            'status'          => $pay_status,
            'is_verified'     => (bool) $order->get_meta('_jl_payment_verified') || ($pay_status === 'paid' && $paid_dt !== null),
            'verified_at'     => (string) $order->get_meta('_jl_verified_at'),
            'customer_name'   => $customer_name,
            'customer_phone'  => (string) $order->get_billing_phone(),
            'customer_email'  => (string) $order->get_billing_email(),
            'edit_url'        => $order->get_edit_order_url(),
            'paid_at'         => $paid_at,
            'created_at'      => $created_at,
        ];
    }

    /**
     * Fetch all WooCommerce orders using HPOS-compatible wc_get_orders() API.
     *
     * @return WC_Order[]
     */
    private function fetch_wc_orders(array $filters = []): array {
        if (!function_exists('wc_get_orders')) {
            return [];
        }
        $args = [
            'limit'   => -1,
            'type'    => 'shop_order',
            'status'  => ['pending', 'on-hold', 'processing', 'completed', 'failed', 'cancelled', 'refunded'],
            'orderby' => 'date',
            'order'   => 'DESC',
            'return'  => 'objects',
        ];

        if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
            $args['date_created'] = sanitize_text_field($filters['date_from']) . '...' . sanitize_text_field($filters['date_to']);
        } elseif (!empty($filters['date_from'])) {
            $args['date_created'] = '>=' . sanitize_text_field($filters['date_from']);
        } elseif (!empty($filters['date_to'])) {
            $args['date_created'] = '<=' . sanitize_text_field($filters['date_to']);
        }

        $orders = wc_get_orders($args);
        return is_array($orders) ? $orders : [];
    }

    /**
     * Query WooCommerce payment history with search (customer, order ID, transaction ID),
     * date filter, status filter, provider filter, and pagination.
     */
    public function query_payments(array $args = []): array {
        $orders   = $this->fetch_wc_orders([
            'date_from' => $args['date_from'] ?? '',
            'date_to'   => $args['date_to'] ?? '',
        ]);
        $status   = sanitize_key((string) ($args['status'] ?? ''));
        $provider = sanitize_key((string) ($args['provider'] ?? ''));
        $search   = mb_strtolower(trim(sanitize_text_field((string) ($args['search'] ?? ''))));
        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(5000, max(1, (int) ($args['per_page'] ?? 20)));

        $matched = [];
        foreach ($orders as $order) {
            if (!$order instanceof WC_Order) {
                continue;
            }
            $dto = self::order_to_payment_dto($order);

            if ($status !== '' && $dto['status'] !== $status) {
                continue;
            }
            if ($provider !== '' && strtolower($dto['provider']) !== $provider) {
                continue;
            }
            if ($search !== '') {
                $clean_num = ltrim($search, '#');
                $haystack  = mb_strtolower(implode(' ', [
                    (string) $dto['order_id'],
                    $dto['order_number'],
                    $dto['transaction_ref'],
                    $dto['customer_name'],
                    $dto['customer_email'],
                    $dto['customer_phone'],
                    $dto['provider'],
                    $dto['provider_title'],
                ]));
                if (strpos($haystack, $search) === false && strpos((string) $dto['order_id'], $clean_num) === false) {
                    continue;
                }
            }
            $matched[] = $dto;
        }

        $total  = count($matched);
        $offset = ($page - 1) * $per_page;
        $slice  = array_slice($matched, $offset, $per_page);

        return [
            'items'       => $slice,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => max(1, (int) ceil($total / $per_page)),
        ];
    }

    /**
     * Real Financial Analytics calculated strictly from WooCommerce WC_Order objects (HPOS-compatible).
     * Revenue counts ONLY valid paid orders (processing/completed) NET of any partial refunds.
     * Excludes failed, cancelled, pending/on-hold, and fully refunded orders.
     */
    public function get_financial_analytics(array $filters = []): array {
        $is_unfiltered = empty($filters['date_from']) && empty($filters['date_to']);
        if ($is_unfiltered) {
            return CacheManager::remember('wc_financial_analytics_v2', 120, fn() => $this->compute_analytics([]));
        }
        return $this->compute_analytics($filters);
    }

    private function compute_analytics(array $filters): array {
        $orders   = $this->fetch_wc_orders($filters);
        $usd_rate = function_exists('jl_get_usd_rate') ? jl_get_usd_rate() : 1.0;
        $now_ts   = current_time('timestamp');

        $today_ymd = date('Y-m-d', $now_ts);
        $week_ymd  = date('Y-m-d', strtotime('-6 days', $now_ts));
        $month_ym  = date('Y-m', $now_ts);
        $year_y    = date('Y', $now_ts);

        $counts = [
            'total'     => 0,
            'paid'      => 0,
            'pending'   => 0,
            'failed'    => 0,
            'cancelled' => 0,
            'refunded'  => 0,
            'verified'  => 0,
        ];

        $total_rev   = 0.0;
        $daily_rev   = 0.0;
        $weekly_rev  = 0.0;
        $monthly_rev = 0.0;
        $yearly_rev  = 0.0;
        $pending_amt = 0.0;
        $refund_amt  = 0.0;

        $by_provider = [];
        $daily_map   = [];
        $monthly_map = [];

        foreach ($orders as $order) {
            if (!$order instanceof WC_Order) {
                continue;
            }
            $dto = self::order_to_payment_dto($order);
            $counts['total']++;
            if (isset($counts[$dto['status']])) {
                $counts[$dto['status']]++;
            }
            if ($dto['is_verified']) {
                $counts['verified']++;
            }

            $refund_amt += $dto['refunded_uzs'];
            if ($dto['status'] === 'pending') {
                $pending_amt += $dto['amount_uzs'];
            }

            // STRICT BUSINESS RULE: Count ONLY valid paid orders (processing/completed), NET of refunds!
            if ($dto['status'] === 'paid' && $dto['net_revenue_uzs'] > 0) {
                $net   = $dto['net_revenue_uzs'];
                $ts    = $dto['paid_at'] ?: $dto['created_at'];
                $d_ymd = substr($ts, 0, 10);
                $d_ym  = substr($ts, 0, 7);
                $d_y   = substr($ts, 0, 4);

                $total_rev += $net;
                if ($d_ymd === $today_ymd) {
                    $daily_rev += $net;
                }
                if ($d_ymd >= $week_ymd) {
                    $weekly_rev += $net;
                }
                if ($d_ym === $month_ym) {
                    $monthly_rev += $net;
                }
                if ($d_y === $year_y) {
                    $yearly_rev += $net;
                }

                $pk = $dto['provider'];
                if (!isset($by_provider[$pk])) {
                    $by_provider[$pk] = ['provider' => $pk, 'provider_title' => $dto['provider_title'], 'tx_count' => 0, 'total_uzs' => 0.0];
                }
                $by_provider[$pk]['tx_count']++;
                $by_provider[$pk]['total_uzs'] += $net;

                if (!isset($daily_map[$d_ymd])) {
                    $daily_map[$d_ymd] = ['tx_count' => 0, 'total_uzs' => 0.0];
                }
                $daily_map[$d_ymd]['tx_count']++;
                $daily_map[$d_ymd]['total_uzs'] += $net;

                if (!isset($monthly_map[$d_ym])) {
                    $monthly_map[$d_ym] = ['tx_count' => 0, 'total_uzs' => 0.0];
                }
                $monthly_map[$d_ym]['tx_count']++;
                $monthly_map[$d_ym]['total_uzs'] += $net;
            }
        }

        usort($by_provider, fn($a, $b) => $b['total_uzs'] <=> $a['total_uzs']);

        // 14-day daily sales series
        $daily_trend = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days", $now_ts));
            $daily_trend[] = [
                'date'      => $d,
                'tx_count'  => $daily_map[$d]['tx_count'] ?? 0,
                'total_uzs' => $daily_map[$d]['total_uzs'] ?? 0.0,
            ];
        }

        // 12-month monthly revenue series
        $monthly_trend = [];
        for ($m = 11; $m >= 0; $m--) {
            $ym = date('Y-m', strtotime("first day of -{$m} months", $now_ts));
            $monthly_trend[] = [
                'month'     => $ym,
                'label'     => date('M Y', strtotime($ym . '-01')),
                'tx_count'  => $monthly_map[$ym]['tx_count'] ?? 0,
                'total_uzs' => $monthly_map[$ym]['total_uzs'] ?? 0.0,
            ];
        }

        $status_dist = [
            'paid'      => $counts['paid'],
            'pending'   => $counts['pending'],
            'failed'    => $counts['failed'],
            'refunded'  => $counts['refunded'],
            'cancelled' => $counts['cancelled'],
        ];

        return [
            'source'                 => 'woocommerce_hpos_crud',
            'total_orders'           => $counts['total'],
            'total_payments'         => $counts['total'],
            'successful_payments'    => $counts['paid'],
            'pending_payments'       => $counts['pending'],
            'pending_orders'         => $counts['pending'],
            'failed_payments'        => $counts['failed'],
            'cancelled_payments'     => $counts['cancelled'],
            'refunded_payments'      => $counts['refunded'],
            'cancelled_and_refunded' => $counts['cancelled'] + $counts['refunded'],
            'verified_payments'      => $counts['verified'],
            'total_revenue_uzs'      => $total_rev,
            'total_revenue_usd'      => round($total_rev / $usd_rate, 2),
            'daily_revenue_uzs'      => $daily_rev,
            'daily_revenue_usd'      => round($daily_rev / $usd_rate, 2),
            'weekly_revenue_uzs'     => $weekly_rev,
            'weekly_revenue_usd'     => round($weekly_rev / $usd_rate, 2),
            'monthly_revenue_uzs'    => $monthly_rev,
            'monthly_revenue_usd'    => round($monthly_rev / $usd_rate, 2),
            'yearly_revenue_uzs'     => $yearly_rev,
            'yearly_revenue_usd'     => round($yearly_rev / $usd_rate, 2),
            'pending_amount_uzs'     => $pending_amt,
            'refunded_amount_uzs'    => $refund_amt,
            'revenue_by_provider'    => array_values($by_provider),
            'daily_trend_14d'        => $daily_trend,
            'monthly_trend_12m'      => $monthly_trend,
            'status_distribution'    => $status_dist,
            'generated_at'           => current_time('mysql'),
        ];
    }

    /**
     * Rich Dashboard Overview data using actual WordPress & WooCommerce DB records.
     */
    public function get_executive_dashboard_data(): array {
        $analytics = $this->get_financial_analytics();
        $recent    = $this->query_payments(['page' => 1, 'per_page' => 8])['items'];

        // Best-selling products via native WooCommerce wc_get_products()
        $best_sellers = [];
        if (function_exists('wc_get_products')) {
            $bs_prods = wc_get_products([
                'status'   => 'publish',
                'limit'    => 8,
                'meta_key' => 'total_sales',
                'orderby'  => 'meta_value_num',
                'order'    => 'DESC',
            ]);
            foreach ((array) $bs_prods as $p) {
                $best_sellers[] = [
                    'id'          => $p->get_id(),
                    'sku'         => $p->get_sku(),
                    'name'        => $p->get_name(),
                    'price_uzs'   => (float) $p->get_price(),
                    'total_sales' => (int) $p->get_total_sales(),
                    'stock_status'=> $p->get_stock_status(),
                ];
            }
        }

        // Low-stock / Out-of-stock products via native WooCommerce wc_get_products()
        $low_stock = [];
        if (function_exists('wc_get_products')) {
            $all_pub = wc_get_products(['status' => 'publish', 'limit' => -1]);
            foreach ((array) $all_pub as $p) {
                $is_low = ($p->get_stock_status() === 'outofstock')
                    || ($p->get_manage_stock() && (int) $p->get_stock_quantity() <= 5);
                if ($is_low) {
                    $low_stock[] = [
                        'id'             => $p->get_id(),
                        'sku'            => $p->get_sku(),
                        'name'           => $p->get_name(),
                        'stock_status'   => $p->get_stock_status(),
                        'manage_stock'   => (bool) $p->get_manage_stock(),
                        'stock_quantity' => $p->get_manage_stock() ? (int) $p->get_stock_quantity() : null,
                    ];
                }
            }
        }

        $client_stats = class_exists('\Aurum\Core\Users\UserOrderService')
            ? \Aurum\Core\Users\UserOrderService::instance()->get_registration_stats()
            : [
                'total_users'           => (int) (count_users()['total_users'] ?? 0),
                'total_clients'         => 0,
                'active_clients'        => 0,
                'deactivated_clients'   => 0,
                'registered_today'      => 0,
                'registered_this_month' => 0,
                'daily_signups_14d'     => [],
                'recent_clients'        => [],
            ];

        return [
            'analytics'       => $analytics,
            'client_stats'    => $client_stats,
            'recent_orders'   => $recent,
            'recent_payments' => $recent,
            'best_sellers'    => $best_sellers,
            'low_stock'       => array_slice($low_stock, 0, 12),
            'low_stock_count' => count($low_stock),
        ];
    }

    /**
     * Get detailed payment + order items + WooCommerce order notes + audit events (HPOS-safe).
     */
    public function get_payment_details(int $order_id) {
        if (!function_exists('wc_get_order')) {
            return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
        }
        $order = wc_get_order($order_id);
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order / Payment transaction not found.', ['status' => 404]);
        }

        $dto   = self::order_to_payment_dto($order);
        $items = [];
        foreach ($order->get_items() as $item) {
            $items[] = [
                'name'     => $item->get_name(),
                'quantity' => (int) $item->get_quantity(),
                'total'    => (float) $item->get_total(),
            ];
        }

        $notes = function_exists('wc_get_order_notes') ? wc_get_order_notes(['order_id' => $order_id, 'limit' => 30]) : [];
        $events = [];
        foreach ((array) $notes as $n) {
            $events[] = [
                'created_at' => is_object($n->date_created) ? $n->date_created->date('Y-m-d H:i:s') : (string) $n->date_created,
                'event_type' => $n->added_by === 'system' ? 'system' : 'admin_note',
                'old_status' => '',
                'new_status' => $dto['status'],
                'note'       => wp_strip_all_tags((string) $n->content),
            ];
        }

        return [
            'payment' => $dto,
            'order'   => [
                'id'            => $order_id,
                'order_number'  => $dto['order_number'],
                'status'        => $dto['wc_status'],
                'total'         => $dto['amount_uzs'],
                'refunded'      => $dto['refunded_uzs'],
                'net_revenue'   => $dto['net_revenue_uzs'],
                'currency'      => $dto['currency'],
                'payment_title' => $dto['provider_title'],
                'billing_city'  => $order->get_billing_city(),
                'edit_url'      => $dto['edit_url'],
                'items'         => $items,
            ],
            'events'  => $events,
        ];
    }

    /**
     * Securely verify a WooCommerce order payment on the backend (HPOS-safe).
     */
    public function verify_order_payment(int $order_id, string $note = '') {
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order not found.', ['status' => 404]);
        }
        $dto = self::order_to_payment_dto($order);
        if ($dto['amount_uzs'] <= 0) {
            return new WP_Error('verification_failed', 'Order total must be greater than 0.', ['status' => 422]);
        }
        if (in_array($dto['status'], ['failed', 'cancelled'], true)) {
            return new WP_Error('verification_failed', 'Cannot verify a failed or cancelled order payment.', ['status' => 422]);
        }

        $now = current_time('mysql');
        $order->update_meta_data('_jl_payment_verified', '1');
        $order->update_meta_data('_jl_verified_at', $now);
        $order->update_meta_data('_jl_verified_by', (string) get_current_user_id());
        $order->add_order_note('AURUM Backend Verification: ' . ($note ?: 'Payment verified by administrator.'));
        $order->save();

        if (function_exists('jl_sync_payment_from_wc_order')) {
            jl_sync_payment_from_wc_order($order);
        }
        CacheManager::invalidate_finance();
        CacheManager::forget('wc_financial_analytics_v2');
        Logger::info('wc_payment_verified', "Order #{$order_id} payment verified.", ['tx_ref' => $dto['transaction_ref']], 'payment', $order_id);

        return self::order_to_payment_dto($order);
    }

    /**
     * Securely update WooCommerce order payment status using WC CRUD & wc_create_refund() for refunds.
     */
    public function update_order_payment_status(int $order_id, string $new_status, string $note = '') {
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order not found.', ['status' => 404]);
        }

        $new_status  = sanitize_key($new_status);
        $dto         = self::order_to_payment_dto($order);
        $old_status  = $dto['status'];
        $transitions = function_exists('jl_allowed_payment_transitions') ? jl_allowed_payment_transitions() : [
            'pending'   => ['paid', 'failed', 'cancelled'],
            'paid'      => ['refunded'],
            'failed'    => ['pending', 'cancelled'],
            'cancelled' => [],
            'refunded'  => [],
        ];

        if ($old_status === $new_status) {
            return $dto;
        }
        if (!isset($transitions[$old_status]) || !in_array($new_status, $transitions[$old_status], true)) {
            return new WP_Error('invalid_transition', sprintf('Status transition "%s" → "%s" is not permitted.', $old_status, $new_status), ['status' => 422]);
        }

        if ($new_status === 'paid') {
            $tx_id = $order->get_transaction_id() ?: ('WC-ORD-' . $order_id);
            $order->payment_complete($tx_id);
            $order->update_meta_data('_jl_payment_verified', '1');
            $order->update_meta_data('_jl_verified_at', current_time('mysql'));
            $order->add_order_note('AURUM Payment Settled: ' . ($note ?: 'Marked paid via Admin Dashboard.'));
            $order->save();
        } elseif ($new_status === 'refunded') {
            $remaining = max(0.0, (float) $order->get_total() - (float) $order->get_total_refunded());
            if ($remaining > 0 && function_exists('wc_create_refund')) {
                wc_create_refund([
                    'amount'   => $remaining,
                    'reason'   => $note ?: 'Refunded via AURUM Payment Dashboard',
                    'order_id' => $order_id,
                ]);
            }
            $order->update_status('refunded', 'AURUM Refund: ' . ($note ?: 'Full refund processed.'));
        } else {
            $wc_map = ['pending' => 'pending', 'failed' => 'failed', 'cancelled' => 'cancelled'];
            $order->update_status($wc_map[$new_status], 'AURUM Status Update: ' . ($note ?: $new_status));
        }

        if (function_exists('jl_sync_payment_from_wc_order')) {
            jl_sync_payment_from_wc_order($order);
        }
        CacheManager::invalidate_finance();
        CacheManager::forget('wc_financial_analytics_v2');
        Logger::info('wc_payment_status_updated', "Order #{$order_id} payment status {$old_status} -> {$new_status}.", ['note' => $note], 'payment', $order_id);

        return self::order_to_payment_dto(wc_get_order($order_id));
    }

    /**
     * HMAC-SHA256 Verified Payment Gateway Webhook Processor.
     * NEVER trusts unverified frontend payment statuses and prevents duplicate payment processing.
     */
    public function process_verified_webhook(string $raw_body, string $signature_header, array $payload) {
        $secret = $this->get_webhook_secret();
        if ($secret === '' || $signature_header === '') {
            Logger::security('webhook_missing_signature', 'Rejected payment webhook without signature header.');
            return new WP_Error('invalid_signature', 'Missing webhook signature.', ['status' => 403]);
        }

        $expected = hash_hmac('sha256', $raw_body, $secret);
        $provided = preg_replace('/^sha256=/i', '', trim($signature_header));
        if (!hash_equals($expected, $provided)) {
            Logger::security('webhook_invalid_signature', 'Rejected payment webhook with invalid HMAC-SHA256 signature.');
            return new WP_Error('invalid_signature', 'Invalid webhook signature.', ['status' => 403]);
        }

        $order_id = (int) ($payload['order_id'] ?? 0);
        $tx_id    = strtoupper(sanitize_text_field((string) ($payload['transaction_id'] ?? '')));
        $event    = strtolower(preg_replace('/[^a-z0-9._-]/i', '', (string) ($payload['event'] ?? 'payment.succeeded')));
        $amount   = isset($payload['amount_usd']) ? (float) $payload['amount_usd'] : (isset($payload['amount_uzs']) ? (float) $payload['amount_uzs'] : -1.0);

        if ($order_id <= 0 || $tx_id === '') {
            return new WP_Error('validation_failed', 'order_id and transaction_id are required.', ['status' => 422]);
        }

        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order not found.', ['status' => 404]);
        }

        // Idempotency / duplicate webhook guard
        $processed_tx = (string) $order->get_meta('_jl_webhook_tx_id');
        if ($processed_tx !== '' && $processed_tx === $tx_id) {
            return [
                'duplicate' => true,
                'message'   => 'Webhook already processed idempotently.',
                'payment'   => self::order_to_payment_dto($order),
            ];
        }
        if ($event === 'payment.succeeded' && $order->is_paid()) {
            return new WP_Error('duplicate_payment', 'Order #' . $order_id . ' is already paid.', ['status' => 409]);
        }

        // Amount integrity verification against WooCommerce order total
        if ($amount <= 0 || abs((float) $order->get_total() - $amount) > 1.0) {
            Logger::security('webhook_amount_mismatch', "Webhook amount {$amount} != Order #{$order_id} total {$order->get_total()}.", ['order_id' => $order_id]);
            return new WP_Error('amount_mismatch', 'Webhook payment amount does not match WooCommerce order total.', ['status' => 422]);
        }

        $order->update_meta_data('_jl_webhook_tx_id', $tx_id);
        $order->update_meta_data('_jl_tx_ref', $tx_id);
        $order->set_transaction_id($tx_id);

        if ($event === 'payment.succeeded') {
            $order->payment_complete($tx_id);
            $order->update_meta_data('_jl_payment_verified', '1');
            $order->update_meta_data('_jl_verified_at', current_time('mysql'));
            $order->add_order_note("Verified gateway webhook settled payment (TX: {$tx_id}).");
            $order->save();
        } elseif ($event === 'payment.failed') {
            $order->update_status('failed', "Gateway webhook reported failure (TX: {$tx_id}).");
        } elseif ($event === 'payment.refunded') {
            $remaining = max(0.0, (float) $order->get_total() - (float) $order->get_total_refunded());
            if ($remaining > 0 && function_exists('wc_create_refund')) {
                wc_create_refund(['amount' => $remaining, 'reason' => "Gateway refund (TX: {$tx_id})", 'order_id' => $order_id]);
            }
            $order->update_status('refunded', "Gateway webhook processed refund (TX: {$tx_id}).");
        } elseif ($event === 'payment.cancelled') {
            $order->update_status('cancelled', "Gateway webhook cancelled payment (TX: {$tx_id}).");
        } else {
            return new WP_Error('invalid_event', 'Unsupported webhook event.', ['status' => 422]);
        }

        if (function_exists('jl_sync_payment_from_wc_order')) {
            jl_sync_payment_from_wc_order($order);
        }
        CacheManager::invalidate_finance();
        CacheManager::forget('wc_financial_analytics_v2');
        Logger::info('webhook_processed', "Processed verified webhook {$event} for Order #{$order_id}.", ['tx_id' => $tx_id], 'payment', $order_id);

        return [
            'duplicate' => false,
            'event'     => $event,
            'payment'   => self::order_to_payment_dto(wc_get_order($order_id)),
        ];
    }

    public function get_webhook_secret(): string {
        $secret = \Aurum\Core\Security\SecurityGuard::get_secret('AURUM_WEBHOOK_SECRET', 'jl_payment_webhook_secret', '');
        if ($secret === '') {
            $secret = wp_generate_password(40, false, false);
            update_option('jl_payment_webhook_secret', $secret, false);
        }
        return $secret;
    }

    /**
     * Export filtered WooCommerce payment report as UTF-8 BOM CSV.
     */
    private static function safe_csv_cell($val): string {
        $s = (string) ($val ?? '');
        if ($s !== '' && (preg_match('/^[=\t\r@]/', $s) || (preg_match('/^[+\-]/', $s) && !preg_match('/^\+?\d+(?:\s+\d+)*$/', $s) && !is_numeric($s)))) {
            return "'" . $s;
        }
        return $s;
    }

    public function build_csv_report(array $filters = []): string {
        $txs = $this->query_payments(array_merge($filters, ['page' => 1, 'per_page' => 5000]));
        $fp  = fopen('php://temp', 'r+');
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, ['Order ID', 'Transaction ID', 'Customer', 'Phone', 'Email', 'Method', 'Gross (USD)', 'Refunded (USD)', 'Net Revenue (USD)', 'Amount (USD)', 'Status', 'Verified', 'Paid At', 'Created At']);
        foreach ($txs['items'] as $r) {
            fputcsv($fp, [
                $r['order_id'],
                self::safe_csv_cell($r['transaction_ref']),
                self::safe_csv_cell($r['customer_name']),
                self::safe_csv_cell($r['customer_phone']),
                self::safe_csv_cell($r['customer_email']),
                self::safe_csv_cell($r['provider_title']),
                $r['amount_uzs'],
                $r['refunded_uzs'],
                $r['net_revenue_uzs'],
                $r['amount_usd'],
                strtoupper($r['status']),
                $r['is_verified'] ? 'YES' : 'NO',
                $r['paid_at'] ?? '',
                $r['created_at'],
            ]);
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);
        return (string) $csv;
    }
}
