<?php
/**
 * AURUM Core — 10% Welcome Discount Service (WooCommerce Native Coupon Engine)
 *
 * Guarantees:
 *  - Issues a personal, single-use, email-locked 10% WooCommerce coupon on first registration
 *    (both standard Email/Password and Google OAuth sign-ups).
 *  - Anti-abuse normalized email ledger ensures each email address can only ever claim one
 *    welcome discount, even if an account is deleted and re-created.
 *  - Auto-applies cleanly on Cart & Checkout (respecting user dismissal) and tracks full
 *    redemption lifecycle across classic WooCommerce & Store API / Block Checkout orders.
 */

namespace Aurum\Core\Promotions;

use Aurum\Core\Cache\CacheManager;
use Aurum\Core\Logging\Logger;
use WC_Coupon;
use WC_Order;
use WP_Error;
use WP_User;

if (!defined('ABSPATH')) {
    exit;
}

final class WelcomeDiscountService {
    private const CLAIMED_EMAILS_OPTION = 'jl_welcome_claimed_emails';

    private static ?self $instance = null;
    private static bool $is_applying = false;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function get_settings(): array {
        $percent = (int) get_option('jl_welcome_discount_percent', 10);
        $days    = get_option('jl_welcome_discount_days', 30);
        $days    = is_numeric($days) ? max(0, min(365, (int) $days)) : 30;
        $prefix  = preg_replace('/[^A-Z0-9_-]/', '', strtoupper((string) get_option('jl_welcome_discount_prefix', '')));
        return [
            'enabled'    => get_option('jl_welcome_discount_enabled', '1') === '1',
            'percent'    => max(1, min(50, $percent ?: 10)),
            'days'       => $days,
            'prefix'     => $prefix !== '' ? $prefix : 'AURUM' . max(1, min(50, $percent ?: 10)) . '-',
            'auto_apply' => get_option('jl_welcome_discount_auto_apply', '1') === '1',
        ];
    }

    public function register_hooks(): void {
        // Auto-apply personal 10% welcome discount on Cart / Checkout
        add_action('woocommerce_before_calculate_totals', [$this, 'maybe_auto_apply_coupon'], 15);
        add_action('woocommerce_removed_coupon', [$this, 'track_coupon_dismissal'], 10, 1);

        // Enforce strict ownership and single-use validation
        add_filter('woocommerce_coupon_is_valid', [$this, 'validate_coupon_ownership'], 20, 2);

        // Track redemption across both Classic Checkout & WooCommerce Block Checkout (Store API)
        add_action('woocommerce_checkout_order_processed', [$this, 'handle_order_processed'], 20, 1);
        add_action('woocommerce_store_api_checkout_order_processed', [$this, 'handle_store_api_order'], 20, 1);
        add_action('woocommerce_order_status_changed', [$this, 'handle_order_status_changed'], 20, 3);

        // Storefront Cart & Checkout visual Welcome Privilege notice
        add_action('woocommerce_before_cart', [$this, 'render_cart_welcome_banner'], 8);
        add_action('woocommerce_before_checkout_form', [$this, 'render_cart_welcome_banner'], 8);
    }

    public static function normalize_email(string $email): string {
        return strtolower(trim(sanitize_email($email)));
    }

    public function has_email_claimed_welcome(string $email): bool {
        $norm = self::normalize_email($email);
        if ($norm === '') {
            return false;
        }
        $ledger = get_option(self::CLAIMED_EMAILS_OPTION, []);
        if (!is_array($ledger)) {
            return false;
        }
        return isset($ledger[hash('sha256', $norm)]);
    }

    private function record_email_claimed(string $email): void {
        $norm = self::normalize_email($email);
        if ($norm === '') {
            return;
        }
        $ledger = get_option(self::CLAIMED_EMAILS_OPTION, []);
        if (!is_array($ledger)) {
            $ledger = [];
        }
        $ledger[hash('sha256', $norm)] = current_time('mysql');
        update_option(self::CLAIMED_EMAILS_OPTION, $ledger, false);
    }

    /**
     * Issue a personal single-use 10% WooCommerce welcome coupon for a newly registered customer.
     */
    public function issue_for_user(int $user_id, string $email = '', bool $force_admin = false): array {
        $cfg = $this->get_settings();
        if (!$cfg['enabled'] && !$force_admin) {
            return ['issued' => false, 'reason' => 'disabled'];
        }

        $user = get_userdata($user_id);
        if (!$user instanceof WP_User) {
            return ['issued' => false, 'reason' => 'user_not_found'];
        }

        // Never issue customer welcome discounts to administrator accounts unless explicitly forced
        if (!$force_admin && in_array('administrator', (array) $user->roles, true)) {
            return ['issued' => false, 'reason' => 'admin_excluded'];
        }

        // Already issued for this user — return existing discount cleanly (strictly one per account)
        $existing_code = (string) get_user_meta($user_id, '_jl_welcome_coupon_code', true);
        if ($existing_code !== '') {
            return array_merge(['issued' => false, 'reason' => 'already_issued'], $this->get_user_discount($user_id));
        }

        $norm_email = self::normalize_email($email !== '' ? $email : (string) $user->user_email);
        if ($norm_email === '') {
            return ['issued' => false, 'reason' => 'missing_email'];
        }

        // Anti-abuse check: block re-claiming by deleting/re-creating an account with the same email
        if (!$force_admin && $this->has_email_claimed_welcome($norm_email)) {
            update_user_meta($user_id, '_jl_welcome_discount_status', 'ineligible');
            return ['issued' => false, 'reason' => 'email_already_claimed', 'status' => 'ineligible'];
        }

        $percent    = (int) $cfg['percent'];
        $days       = (int) $cfg['days'];
        $now_mysql  = current_time('mysql');
        $expires_ts = $days > 0 ? (current_time('timestamp') + ($days * DAY_IN_SECONDS)) : 0;
        $expires_my = $expires_ts > 0 ? gmdate('Y-m-d H:i:s', $expires_ts) : '';
        $code       = $this->generate_unique_coupon_code($percent, (string) $cfg['prefix']);

        $coupon_id = 0;
        if (class_exists('WC_Coupon')) {
            $coupon = new WC_Coupon();
            $coupon->set_code($code);
            $coupon->set_discount_type('percent');
            $coupon->set_amount($percent);
            $coupon->set_individual_use(true);
            $coupon->set_usage_limit(1);
            $coupon->set_usage_limit_per_user(1);
            $coupon->set_email_restrictions([$norm_email]);
            if ($expires_ts > 0) {
                $coupon->set_date_expires($expires_ts);
            }
            $coupon->set_description(sprintf('AURUM %d%% Welcome Privilege for %s (User #%d)', $percent, $norm_email, $user_id));
            $coupon->update_meta_data('_jl_welcome_coupon', '1');
            $coupon->update_meta_data('_jl_welcome_user_id', $user_id);
            $coupon->update_meta_data('_jl_welcome_email', $norm_email);
            $coupon_id = (int) $coupon->save();
        }

        update_user_meta($user_id, '_jl_welcome_coupon_code', $code);
        update_user_meta($user_id, '_jl_welcome_coupon_id', $coupon_id);
        update_user_meta($user_id, '_jl_welcome_discount_percent', $percent);
        update_user_meta($user_id, '_jl_welcome_discount_status', 'available');
        update_user_meta($user_id, '_jl_welcome_discount_issued_at', $now_mysql);
        update_user_meta($user_id, '_jl_welcome_discount_expires_at', $expires_my);
        update_user_meta($user_id, '_jl_welcome_discount_order_id', 0);

        $this->record_email_claimed($norm_email);

        if (function_exists('jl_sync_client_record')) {
            jl_sync_client_record($user_id);
        }

        CacheManager::forget('dashboard_stats');
        Logger::info(
            'welcome_discount_issued',
            sprintf('Issued %d%% Welcome Discount coupon %s to user #%d (%s).', $percent, $code, $user_id, $norm_email),
            ['code' => $code, 'percent' => $percent, 'expires_at' => $expires_my, 'coupon_id' => $coupon_id],
            'user',
            $user_id
        );

        return array_merge(['issued' => true], $this->get_user_discount($user_id));
    }

    private function generate_unique_coupon_code(int $percent, string $prefix = ''): string {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $prefix   = $prefix !== '' ? $prefix : ('AURUM' . $percent . '-');
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = $prefix . $suffix;
            if (!function_exists('wc_get_coupon_id_by_code') || !wc_get_coupon_id_by_code($code)) {
                return $code;
            }
        }
        return $prefix . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }

    /**
     * Return real-time normalized welcome discount DTO for a user.
     */
    public function get_user_discount(int $user_id): array {
        $code       = (string) get_user_meta($user_id, '_jl_welcome_coupon_code', true);
        $status     = (string) get_user_meta($user_id, '_jl_welcome_discount_status', true);
        $percent    = (int) (get_user_meta($user_id, '_jl_welcome_discount_percent', true) ?: 10);
        $issued_at  = (string) get_user_meta($user_id, '_jl_welcome_discount_issued_at', true);
        $expires_at = (string) get_user_meta($user_id, '_jl_welcome_discount_expires_at', true);
        $order_id   = (int) get_user_meta($user_id, '_jl_welcome_discount_order_id', true);
        $used_at    = (string) get_user_meta($user_id, '_jl_welcome_discount_used_at', true);

        if ($code === '') {
            return [
                'has_coupon' => false,
                'code'       => '',
                'percent'    => $percent,
                'status'     => $status !== '' ? $status : 'none',
                'issued_at'  => '',
                'expires_at' => '',
                'order_id'   => 0,
                'used_at'    => '',
                'is_active'  => false,
            ];
        }

        if ($status === '' || $status === 'none') {
            $status = 'available';
        }

        // Sync against native WooCommerce coupon usage & expiration
        if ($status === 'available') {
            if (class_exists('WC_Coupon')) {
                $coupon = new WC_Coupon($code);
                if ($coupon->get_id() > 0 && $coupon->get_usage_count() >= 1) {
                    $status = 'used';
                    update_user_meta($user_id, '_jl_welcome_discount_status', 'used');
                }
            }
            if ($status === 'available' && $expires_at !== '' && strtotime($expires_at) < current_time('timestamp')) {
                $status = 'expired';
                update_user_meta($user_id, '_jl_welcome_discount_status', 'expired');
            }
        }

        return [
            'has_coupon' => true,
            'code'       => $code,
            'percent'    => $percent,
            'status'     => $status,
            'issued_at'  => $issued_at,
            'expires_at' => $expires_at,
            'order_id'   => $order_id,
            'used_at'    => $used_at,
            'is_active'  => $status === 'available',
        ];
    }

    /**
     * Auto-apply the user's personal 10% Welcome Coupon on Cart/Checkout when eligible.
     */
    public function maybe_auto_apply_coupon(): void {
        if (self::$is_applying || is_admin() || !is_user_logged_in()) {
            return;
        }
        if (!function_exists('WC') || !WC()->cart || WC()->cart->is_empty()) {
            return;
        }
        $cfg = $this->get_settings();
        if (!$cfg['enabled'] || !$cfg['auto_apply']) {
            return;
        }

        $uid  = get_current_user_id();
        $disc = $this->get_user_discount($uid);
        if (!$disc['is_active'] || $disc['code'] === '') {
            return;
        }

        $code = strtolower($disc['code']);
        if (WC()->cart->has_discount($code)) {
            return;
        }

        // Respect manual removal by the user during this session
        if (WC()->session && WC()->session->get('jl_welcome_coupon_dismissed') === $code) {
            return;
        }

        // Don't override if user manually applied another coupon already
        if (!empty(WC()->cart->get_applied_coupons())) {
            return;
        }

        self::$is_applying = true;
        try {
            WC()->cart->apply_coupon($disc['code']);
        } finally {
            self::$is_applying = false;
        }
    }

    public function track_coupon_dismissal(string $coupon_code): void {
        if (!is_user_logged_in() || !function_exists('WC') || !WC()->session) {
            return;
        }
        $disc = $this->get_user_discount(get_current_user_id());
        if ($disc['code'] !== '' && strtolower($coupon_code) === strtolower($disc['code'])) {
            WC()->session->set('jl_welcome_coupon_dismissed', strtolower($coupon_code));
        }
    }

    /**
     * Programmatically apply the logged-in user's personal welcome coupon to their cart (1-click CTA).
     */
    public function apply_to_current_cart(): array|WP_Error {
        if (!is_user_logged_in()) {
            return new WP_Error('auth_required', 'Please sign in to apply your 10% Welcome Privilege.', ['status' => 401]);
        }
        $disc = $this->get_user_discount(get_current_user_id());
        if (!$disc['is_active'] || $disc['code'] === '') {
            return new WP_Error('not_eligible', 'Your 10% Welcome Privilege is no longer active or has already been redeemed.', ['status' => 422]);
        }
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('jl_welcome_coupon_dismissed', '');
        }
        $applied_now = false;
        if (function_exists('WC') && WC()->cart && !WC()->cart->is_empty()) {
            if (!WC()->cart->has_discount($disc['code'])) {
                $applied_now = (bool) WC()->cart->apply_coupon($disc['code']);
            } else {
                $applied_now = true;
            }
        }
        return [
            'code'        => $disc['code'],
            'percent'     => $disc['percent'],
            'applied_now' => $applied_now,
            'message'     => $applied_now
                ? sprintf('%d%% Welcome Privilege (%s) applied to your bag.', $disc['percent'], $disc['code'])
                : sprintf('Your personal %d%% code (%s) is ready and will apply automatically once you add a piece to your bag.', $disc['percent'], $disc['code']),
        ];
    }

    /**
     * Strictly validate that a Welcome Coupon can only be used by its verified owner once.
     */
    public function validate_coupon_ownership(bool $valid, $coupon): bool {
        if (!$valid || !$coupon instanceof WC_Coupon) {
            return $valid;
        }
        if ((string) $coupon->get_meta('_jl_welcome_coupon') !== '1') {
            return $valid;
        }

        $owner_id    = (int) $coupon->get_meta('_jl_welcome_user_id');
        $owner_email = self::normalize_email((string) $coupon->get_meta('_jl_welcome_email'));

        if ($owner_id > 0) {
            $status = (string) get_user_meta($owner_id, '_jl_welcome_discount_status', true);
            if ($status === 'used') {
                throw new \Exception(__('This 10% Welcome Privilege has already been redeemed on a previous order.', 'jewelry-luxury'));
            }
        }

        if (is_user_logged_in()) {
            $cur = wp_get_current_user();
            if ($owner_id > 0 && (int) $cur->ID !== $owner_id && self::normalize_email((string) $cur->user_email) !== $owner_email) {
                throw new \Exception(__('This personal 10% Welcome Privilege belongs to another AURUM client account.', 'jewelry-luxury'));
            }
        } else {
            throw new \Exception(__('Please sign in to your AURUM account to redeem your personal 10% Welcome Privilege.', 'jewelry-luxury'));
        }

        return $valid;
    }

    public function handle_order_processed($order_id): void {
        $order = function_exists('wc_get_order') ? wc_get_order((int) $order_id) : null;
        if ($order instanceof WC_Order) {
            $this->mark_redeemed_if_applicable($order);
        }
    }

    public function handle_store_api_order($order): void {
        if ($order instanceof WC_Order) {
            $this->mark_redeemed_if_applicable($order);
        }
    }

    public function mark_redeemed_if_applicable(WC_Order $order): void {
        $used_coupons = array_map('strtolower', (array) $order->get_coupon_codes());
        if (empty($used_coupons)) {
            return;
        }

        $user_id = (int) $order->get_customer_id();
        if ($user_id <= 0) {
            $billing_email = self::normalize_email((string) $order->get_billing_email());
            if ($billing_email !== '') {
                $u = get_user_by('email', $billing_email);
                if ($u instanceof WP_User) {
                    $user_id = (int) $u->ID;
                }
            }
        }

        foreach ($used_coupons as $code_lower) {
            if (!class_exists('WC_Coupon')) {
                continue;
            }
            $c = new WC_Coupon($code_lower);
            if ((string) $c->get_meta('_jl_welcome_coupon') !== '1') {
                continue;
            }
            $owner_id = (int) $c->get_meta('_jl_welcome_user_id') ?: $user_id;
            if ($owner_id <= 0) {
                continue;
            }
            $now = current_time('mysql');
            update_user_meta($owner_id, '_jl_welcome_discount_status', 'used');
            update_user_meta($owner_id, '_jl_welcome_discount_order_id', (int) $order->get_id());
            update_user_meta($owner_id, '_jl_welcome_discount_used_at', $now);

            $order->update_meta_data('_jl_welcome_discount_used', '1');
            $order->update_meta_data('_jl_welcome_discount_user_id', $owner_id);
            $order->update_meta_data('_jl_welcome_discount_code', strtoupper($code_lower));
            $order->save();

            if (function_exists('jl_sync_client_record')) {
                jl_sync_client_record($owner_id);
            }
            CacheManager::forget('dashboard_stats');
            Logger::info(
                'welcome_discount_redeemed',
                sprintf('User #%d redeemed 10%% Welcome Coupon %s on Order #%d.', $owner_id, strtoupper($code_lower), $order->get_id()),
                ['order_id' => $order->get_id(), 'code' => strtoupper($code_lower)],
                'user',
                $owner_id
            );
            break;
        }
    }

    public function handle_order_status_changed(int $order_id, string $old_status, string $new_status): void {
        if (!function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order($order_id);
        if (!$order instanceof WC_Order) {
            return;
        }

        // Mark redeemed if order transitioned to paid/processing/completed
        if (in_array($new_status, ['processing', 'completed', 'on-hold'], true)) {
            $this->mark_redeemed_if_applicable($order);
            return;
        }

        // If an unpaid order is cancelled/failed, restore the welcome discount so customer isn't penalized
        if (in_array($new_status, ['cancelled', 'failed'], true) && in_array($old_status, ['pending', 'on-hold'], true)) {
            if ((string) $order->get_meta('_jl_welcome_discount_used') === '1') {
                $owner_id = (int) $order->get_meta('_jl_welcome_discount_user_id');
                if ($owner_id > 0 && (int) get_user_meta($owner_id, '_jl_welcome_discount_order_id', true) === $order_id) {
                    update_user_meta($owner_id, '_jl_welcome_discount_status', 'available');
                    update_user_meta($owner_id, '_jl_welcome_discount_order_id', 0);
                    delete_user_meta($owner_id, '_jl_welcome_discount_used_at');
                    if (function_exists('jl_sync_client_record')) {
                        jl_sync_client_record($owner_id);
                    }
                    Logger::info('welcome_discount_restored', sprintf('Restored 10%% Welcome Privilege for user #%d after Order #%d became %s.', $owner_id, $order_id, $new_status), [], 'user', $owner_id);
                }
            }
        }
    }

    /**
     * Render a refined 10% Welcome Privilege banner on Cart & Checkout pages.
     */
    public function render_cart_welcome_banner(): void {
        if (!is_user_logged_in()) {
            $myacc = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
            ?>
            <div class="jl-welcome-cart-bar jl-welcome-cart-bar--guest">
                <div class="jl-welcome-cart-bar__copy">
                    <span class="jl-welcome-cart-bar__tag">◆ 10% WELCOME PRIVILEGE</span>
                    <p>New to AURUM? Create a free client account or continue with Google to unlock an instant <strong>10% off your first order</strong>.</p>
                </div>
                <a href="<?php echo esc_url($myacc . '#register'); ?>" class="jl-welcome-cart-bar__btn" data-open-auth="register">Unlock 10% Off</a>
            </div>
            <?php
            return;
        }

        $disc = $this->get_user_discount(get_current_user_id());
        if (!$disc['is_active']) {
            return;
        }

        $applied = function_exists('WC') && WC()->cart && WC()->cart->has_discount($disc['code']);
        ?>
        <div class="jl-welcome-cart-bar jl-welcome-cart-bar--member">
            <div class="jl-welcome-cart-bar__copy">
                <span class="jl-welcome-cart-bar__tag">◆ YOUR <?php echo (int) $disc['percent']; ?>% WELCOME PRIVILEGE</span>
                <?php if ($applied) : ?>
                    <p>Personal code <strong><?php echo esc_html($disc['code']); ?></strong> is automatically applied — enjoy <strong><?php echo (int) $disc['percent']; ?>% off</strong> this order.</p>
                <?php else : ?>
                    <p>Your personal code <strong><?php echo esc_html($disc['code']); ?></strong> is ready for <strong><?php echo (int) $disc['percent']; ?>% off</strong> your first acquisition.</p>
                <?php endif; ?>
            </div>
            <?php if (!$applied) : ?>
                <button type="button" class="jl-welcome-cart-bar__btn jl-apply-welcome-btn" data-code="<?php echo esc_attr($disc['code']); ?>">Apply <?php echo (int) $disc['percent']; ?>% Off</button>
            <?php else : ?>
                <span class="jl-welcome-cart-bar__applied">✓ Applied</span>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Admin analytics metrics for 10% Welcome Discount program.
     */
    public function get_admin_stats(): array {
        $users     = get_users(['fields' => 'ID', 'number' => -1]);
        $issued    = 0;
        $available = 0;
        $used      = 0;
        $expired   = 0;

        foreach ((array) $users as $uid) {
            $code = (string) get_user_meta((int) $uid, '_jl_welcome_coupon_code', true);
            if ($code === '') {
                continue;
            }
            $issued++;
            $d = $this->get_user_discount((int) $uid);
            if ($d['status'] === 'used') {
                $used++;
            } elseif ($d['status'] === 'expired') {
                $expired++;
            } elseif ($d['status'] === 'available') {
                $available++;
            }
        }

        return [
            'issued_count'    => $issued,
            'available_count' => $available,
            'used_count'      => $used,
            'expired_count'   => $expired,
            'conversion_rate' => $issued > 0 ? round(($used / $issued) * 100, 1) : 0.0,
        ];
    }
}
