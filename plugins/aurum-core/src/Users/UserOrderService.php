<?php
/**
 * WordPress Native User & WooCommerce Order Management Service.
 * - Uses WP_User, get_users(), wp_insert_user(), wp_update_user(), get_user_meta(), update_user_meta()
 * - Uses WooCommerce HPOS-compatible CRUD (wc_get_orders(), wc_get_order(), WC_Order)
 * - Soft-archives financial/order records instead of permanently deleting audit history
 * - Independently enforces authorization & logs every administrative action
 */

namespace Aurum\Core\Users;

use Aurum\Core\Cache\CacheManager;
use Aurum\Core\Logging\Logger;
use Aurum\Core\Security\SecurityGuard;
use Aurum\Core\WooCommerce\PaymentAnalyticsService;
use WC_Order;
use WP_Error;
use WP_User;

if (!defined('ABSPATH')) {
    exit;
}

final class UserOrderService {
    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /* ========================================================================
     * 1. WORDPRESS USER MANAGEMENT (get_users, WP_User, wp_insert_user, wp_update_user)
     * ======================================================================== */

    public function list_users(array $args = []): array {
        $role_filter     = sanitize_key((string) ($args['role'] ?? ''));
        $status_filter   = sanitize_key((string) ($args['account_status'] ?? ''));
        $provider_filter = sanitize_key((string) ($args['auth_provider'] ?? ''));
        $discount_filter = sanitize_key((string) ($args['discount_status'] ?? ''));
        $search          = sanitize_text_field((string) ($args['search'] ?? ''));
        $page            = max(1, (int) ($args['page'] ?? 1));
        $per_page        = min(100, max(1, (int) ($args['per_page'] ?? 20)));

        $q = [
            'orderby' => 'registered',
            'order'   => 'DESC',
            'number'  => -1,
        ];
        if ($role_filter !== '') {
            $q['role'] = $role_filter;
        }

        $users        = get_users($q);
        $matched      = [];
        $search_lower = $search !== '' ? mb_strtolower($search) : '';

        foreach ((array) $users as $u) {
            if (!$u instanceof WP_User) {
                continue;
            }
            $acc_status = $this->get_account_status((int) $u->ID);
            if ($status_filter !== '' && $acc_status !== $status_filter) {
                continue;
            }
            $summary = $this->format_user_summary($u);
            if ($provider_filter !== '' && $summary['auth_provider'] !== $provider_filter) {
                continue;
            }
            if ($discount_filter !== '' && $summary['welcome_discount_status'] !== $discount_filter) {
                continue;
            }
            if ($search_lower !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $summary['username'],
                    $summary['display_name'],
                    $summary['first_name'],
                    $summary['last_name'],
                    $summary['email'],
                    $summary['phone'],
                    $summary['welcome_coupon_code'],
                    $summary['auth_provider'],
                ]));
                if (strpos($haystack, $search_lower) === false) {
                    continue;
                }
            }
            $matched[] = $summary;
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
     * Real-time registered client analytics for Admin Dashboard & REST API
     * (includes Email vs Google OAuth breakdown and 10% Welcome Discount metrics).
     */
    public function get_registration_stats(): array {
        $all_users = get_users([
            'orderby' => 'registered',
            'order'   => 'DESC',
            'number'  => -1,
        ]);

        $now_ts         = current_time('timestamp');
        $today_str      = gmdate('Y-m-d', $now_ts);
        $month_prefix   = gmdate('Y-m', $now_ts);
        $total_users    = 0;
        $total_clients  = 0;
        $active_clients = 0;
        $today_clients  = 0;
        $month_clients  = 0;
        $google_clients = 0;
        $email_clients  = 0;
        $linked_both    = 0;
        $recent_clients = [];

        $daily_map = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', strtotime("-{$i} days", $now_ts));
            $daily_map[$d] = ['date' => $d, 'count' => 0];
        }

        foreach ((array) $all_users as $u) {
            if (!$u instanceof WP_User) {
                continue;
            }
            $total_users++;
            $roles    = (array) $u->roles;
            $is_admin = in_array('administrator', $roles, true);
            if ($is_admin) {
                continue;
            }

            $total_clients++;
            if ($this->get_account_status((int) $u->ID) === 'active') {
                $active_clients++;
            }

            $prov = (string) (get_user_meta((int) $u->ID, '_jl_auth_provider', true) ?: 'email');
            if ($prov === 'google') {
                $google_clients++;
            } elseif ($prov === 'both') {
                $linked_both++;
                $google_clients++;
            } else {
                $email_clients++;
            }

            $reg_date = substr((string) $u->user_registered, 0, 10);
            if ($reg_date === $today_str) {
                $today_clients++;
            }
            if (strpos((string) $u->user_registered, $month_prefix) === 0) {
                $month_clients++;
            }
            if (isset($daily_map[$reg_date])) {
                $daily_map[$reg_date]['count']++;
            }

            if (count($recent_clients) < 10) {
                $recent_clients[] = $this->format_user_summary($u);
            }
        }

        $discount_stats = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
            ? \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_admin_stats()
            : ['issued_count' => 0, 'available_count' => 0, 'used_count' => 0, 'expired_count' => 0, 'conversion_rate' => 0.0];

        return [
            'total_users'           => $total_users,
            'total_clients'         => $total_clients,
            'active_clients'        => $active_clients,
            'deactivated_clients'   => max(0, $total_clients - $active_clients),
            'registered_today'      => $today_clients,
            'registered_this_month' => $month_clients,
            'google_clients'        => $google_clients,
            'email_clients'         => $email_clients,
            'linked_both_clients'   => $linked_both,
            'welcome_discounts'     => $discount_stats,
            'daily_signups_14d'     => array_values($daily_map),
            'recent_clients'        => $recent_clients,
        ];
    }

    public function get_account_status(int $user_id): string {
        $st = (string) get_user_meta($user_id, '_jl_account_status', true);
        return $st === 'deactivated' ? 'deactivated' : 'active';
    }

    public function format_user_summary(WP_User $u): array {
        global $wpdb;
        $uid       = (int) $u->ID;
        $orders    = function_exists('wc_get_orders') ? wc_get_orders(['customer_id' => $uid, 'limit' => -1, 'return' => 'objects']) : [];
        $ord_count = is_array($orders) ? count($orders) : 0;
        $spent     = 0.0;
        foreach ((array) $orders as $o) {
            if ($o instanceof WC_Order) {
                $dto = PaymentAnalyticsService::order_to_payment_dto($o);
                if ($dto['status'] === 'paid') {
                    $spent += $dto['net_revenue_uzs'];
                }
            }
        }

        $w_table  = jl_db_table('wishlists');
        $i_table  = jl_db_table('inquiries');
        $c_table  = jl_db_table('clients');
        $wish_cnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$w_table} WHERE user_id = %d", $uid));
        $inq_cnt  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$i_table} WHERE user_id = %d OR email = %s", $uid, $u->user_email));
        $c_row    = $wpdb->get_row($wpdb->prepare("SELECT login_count, last_login_at, registration_ip, last_ip, registered_via FROM {$c_table} WHERE user_id = %d LIMIT 1", $uid), ARRAY_A);

        $google_sub    = (string) get_user_meta($uid, '_jl_google_sub', true);
        $avatar_url    = (string) get_user_meta($uid, '_jl_google_avatar_url', true);
        $auth_provider = (string) get_user_meta($uid, '_jl_auth_provider', true);
        if ($auth_provider === '') {
            $auth_provider = $google_sub !== '' ? 'google' : 'email';
        }

        $welcome = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
            ? \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_user_discount($uid)
            : ['code' => '', 'status' => 'none', 'order_id' => 0, 'used_at' => '', 'expires_at' => '', 'percent' => 10];

        return [
            'id'                        => $uid,
            'username'                  => $u->user_login,
            'display_name'              => $u->display_name,
            'first_name'                => (string) get_user_meta($uid, 'first_name', true),
            'last_name'                 => (string) get_user_meta($uid, 'last_name', true),
            'email'                     => $u->user_email,
            'phone'                     => (string) (get_user_meta($uid, 'billing_phone', true) ?: get_user_meta($uid, '_jl_phone', true)),
            'city'                      => (string) get_user_meta($uid, 'billing_city', true),
            'address'                   => (string) get_user_meta($uid, 'billing_address_1', true),
            'avatar_url'                => $avatar_url,
            'auth_provider'             => $auth_provider,
            'google_linked'             => $google_sub !== '',
            'google_sub_masked'         => $google_sub !== '' ? (substr($google_sub, 0, 4) . '••••' . substr($google_sub, -4)) : '',
            'registered_via'            => (string) ($c_row['registered_via'] ?? get_user_meta($uid, '_jl_registered_via', true) ?: 'wordpress'),
            'registration_ip'           => (string) ($c_row['registration_ip'] ?? ''),
            'last_ip'                   => (string) ($c_row['last_ip'] ?? ''),
            'login_count'               => (int) ($c_row['login_count'] ?? 0),
            'last_login_at'             => (string) ($c_row['last_login_at'] ?? ''),
            'welcome_coupon_code'       => (string) ($welcome['code'] ?? ''),
            'welcome_discount_status'   => (string) ($welcome['status'] ?? 'none'),
            'welcome_discount_order_id' => (int) ($welcome['order_id'] ?? 0),
            'welcome_discount_used_at'  => (string) ($welcome['used_at'] ?? ''),
            'welcome_discount_expires'  => (string) ($welcome['expires_at'] ?? ''),
            'roles'                     => array_values((array) $u->roles),
            'primary_role'              => !empty($u->roles) ? (string) reset($u->roles) : 'subscriber',
            'account_status'            => $this->get_account_status($uid),
            'registered_at'             => $u->user_registered,
            'orders_count'              => $ord_count,
            'total_spent'               => $spent,
            'wishlist_count'            => $wish_cnt,
            'inquiry_count'             => $inq_cnt,
        ];
    }

    /**
     * Complete User Profile + Customer Order History + Payment History + Wishlist + Activity.
     */
    public function get_user_profile(int $user_id) {
        $u = new WP_User($user_id);
        if (!$u->exists()) {
            return new WP_Error('not_found', 'User account not found.', ['status' => 404]);
        }

        $summary = $this->format_user_summary($u);

        $orders = [];
        if (function_exists('wc_get_orders')) {
            $wc_orders = wc_get_orders(['customer_id' => $user_id, 'limit' => 50, 'orderby' => 'date', 'order' => 'DESC']);
            foreach ((array) $wc_orders as $o) {
                if ($o instanceof WC_Order) {
                    $orders[] = PaymentAnalyticsService::order_to_payment_dto($o);
                }
            }
        }

        $wishlist = function_exists('jl_wishlist_get_items') ? jl_wishlist_get_items($user_id, '') : [];

        global $wpdb;
        $i_table   = jl_db_table('inquiries');
        $inquiries = $wpdb->get_results($wpdb->prepare(
            "SELECT id, form_type, subject, status, created_at FROM {$i_table} WHERE user_id = %d OR email = %s ORDER BY id DESC LIMIT 20",
            $user_id,
            $u->user_email
        ), ARRAY_A);

        $l_table  = jl_db_table('audit_logs');
        $activity = $wpdb->get_results($wpdb->prepare(
            "SELECT id, level, action, message, created_at FROM {$l_table} WHERE actor_user_id = %d OR (entity_type = 'user' AND entity_id = %d) ORDER BY id DESC LIMIT 25",
            $user_id,
            $user_id
        ), ARRAY_A);

        return [
            'user'      => $summary,
            'orders'    => $orders,
            'payments'  => $orders,
            'wishlist'  => $wishlist,
            'inquiries' => is_array($inquiries) ? $inquiries : [],
            'activity'  => is_array($activity) ? $activity : [],
        ];
    }

    /**
     * Create a new WordPress user via wp_insert_user() (secure WP password hashing, never plain-text).
     */
    public function create_user(array $input) {
        if (!SecurityGuard::can('aurum_manage_users')) {
            return new WP_Error('rest_forbidden', 'Not authorized to create users.', ['status' => 403]);
        }

        $username = sanitize_user((string) ($input['username'] ?? ''), true);
        $email    = sanitize_email((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $first    = sanitize_text_field((string) ($input['first_name'] ?? ''));
        $last     = sanitize_text_field((string) ($input['last_name'] ?? ''));
        $display  = sanitize_text_field((string) ($input['display_name'] ?? trim($first . ' ' . $last) ?: $username));
        $role     = sanitize_key((string) ($input['role'] ?? 'customer'));

        $errors = [];
        if ($username === '' || strlen($username) < 3) {
            $errors['username'] = 'Username must be at least 3 characters.';
        } elseif (username_exists($username)) {
            return new WP_Error('duplicate_username', 'Username already exists.', ['status' => 409]);
        }
        if ($email === '' || !is_email($email)) {
            $errors['email'] = 'A valid email address is required.';
        } elseif (\Aurum\Core\Auth\GoogleOAuthService::instance()->find_user_by_email_ci($email)) {
            return new WP_Error('duplicate_email', 'Email address is already registered.', ['status' => 409]);
        }
        $pw_err = \Aurum\Core\Auth\GoogleOAuthService::validate_strong_password($password, $email, $first, $last);
        if ($pw_err !== null) {
            $errors['password'] = $pw_err;
        }
        $phone_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize((string) ($input['phone'] ?? ''));
        if (!$phone_norm['valid']) {
            $errors['phone'] = $phone_norm['error'];
        } elseif (!$phone_norm['empty'] && \Aurum\Core\Auth\PhoneNormalizer::find_user_by_phone($phone_norm['e164'])) {
            return new WP_Error('duplicate_phone', 'Phone number is already registered.', ['status' => 409]);
        }
        if (!empty($errors)) {
            return new WP_Error('validation_failed', reset($errors), ['status' => 422, 'errors' => $errors]);
        }

        $allowed_roles = array_keys(wp_roles()->roles);
        if (!in_array($role, $allowed_roles, true)) {
            $role = in_array('customer', $allowed_roles, true) ? 'customer' : 'subscriber';
        }
        if ($role === 'administrator' && !current_user_can('promote_users')) {
            return new WP_Error('rest_forbidden', 'Not authorized to assign administrator role.', ['status' => 403]);
        }

        $uid = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $password, // wp_insert_user hashes securely via wp_hash_password()
            'first_name'   => $first,
            'last_name'    => $last,
            'display_name' => $display,
            'role'         => $role,
        ]);

        if (is_wp_error($uid)) {
            return new WP_Error('create_failed', $uid->get_error_message(), ['status' => 422]);
        }

        update_user_meta($uid, '_jl_account_status', 'active');
        if (!$phone_norm['empty']) {
            \Aurum\Core\Auth\PhoneNormalizer::sync_user_phone((int) $uid, $phone_norm['e164']);
        }
        if (!empty($input['city'])) {
            update_user_meta($uid, 'billing_city', sanitize_text_field((string) $input['city']));
        }

        Logger::info('user_created', sprintf('Created user #%d (%s, role: %s).', $uid, $username, $role), ['role' => $role], 'user', (int) $uid);
        return $this->format_user_summary(new WP_User($uid));
    }

    /**
     * Update user profile, metadata, role (when authorized), and active/deactivated status.
     */
    public function update_user(int $user_id, array $input) {
        if (!SecurityGuard::can('aurum_manage_users')) {
            return new WP_Error('rest_forbidden', 'Not authorized to update users.', ['status' => 403]);
        }

        $u = new WP_User($user_id);
        if (!$u->exists()) {
            return new WP_Error('not_found', 'User account not found.', ['status' => 404]);
        }

        $update_args = ['ID' => $user_id];
        if (isset($input['email'])) {
            $email = \Aurum\Core\Auth\GoogleOAuthService::normalize_email((string) $input['email']);
            if (!is_email($email)) {
                return new WP_Error('validation_failed', 'Invalid email address.', ['status' => 422]);
            }
            $owner = \Aurum\Core\Auth\GoogleOAuthService::instance()->find_user_by_email_ci($email);
            if ($owner instanceof WP_User && (int) $owner->ID !== $user_id) {
                return new WP_Error('duplicate_email', 'Email already belongs to another account.', ['status' => 409]);
            }
            $update_args['user_email'] = $email;
        }
        if (isset($input['display_name'])) {
            $update_args['display_name'] = sanitize_text_field((string) $input['display_name']);
        }
        if (isset($input['first_name'])) {
            $update_args['first_name'] = sanitize_text_field((string) $input['first_name']);
        }
        if (isset($input['last_name'])) {
            $update_args['last_name'] = sanitize_text_field((string) $input['last_name']);
        }
        if (!empty($input['password'])) {
            $pw_err = \Aurum\Core\Auth\GoogleOAuthService::validate_strong_password((string) $input['password'], $u->user_email);
            if ($pw_err !== null) {
                return new WP_Error('validation_failed', $pw_err, ['status' => 422]);
            }
            $update_args['user_pass'] = (string) $input['password'];
        }
        if (isset($input['phone'])) {
            $p_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize((string) $input['phone']);
            if (!$p_norm['valid']) {
                return new WP_Error('validation_failed', $p_norm['error'], ['status' => 422]);
            }
            if (!$p_norm['empty'] && \Aurum\Core\Auth\PhoneNormalizer::find_user_by_phone($p_norm['e164'], $user_id)) {
                return new WP_Error('duplicate_phone', 'Phone number already belongs to another account.', ['status' => 409]);
            }
        }

        $res = wp_update_user($update_args);
        if (is_wp_error($res)) {
            return new WP_Error('update_failed', $res->get_error_message(), ['status' => 422]);
        }

        if (isset($input['phone'])) {
            \Aurum\Core\Auth\PhoneNormalizer::sync_user_phone($user_id, (string) $input['phone']);
        }
        if (isset($input['city'])) {
            update_user_meta($user_id, 'billing_city', sanitize_text_field((string) $input['city']));
        }
        if (isset($input['address'])) {
            update_user_meta($user_id, 'billing_address_1', sanitize_text_field((string) $input['address']));
        }

        // Role change (requires promote_users & prevents self-demotion)
        if (!empty($input['role'])) {
            $new_role      = sanitize_key((string) $input['role']);
            $allowed_roles = array_keys(wp_roles()->roles);
            if (!in_array($new_role, $allowed_roles, true)) {
                return new WP_Error('validation_failed', 'Invalid user role.', ['status' => 422]);
            }
            if (!current_user_can('promote_users')) {
                return new WP_Error('rest_forbidden', 'Not authorized to change user roles.', ['status' => 403]);
            }
            if ($user_id === get_current_user_id() && $new_role !== 'administrator' && in_array('administrator', (array) $u->roles, true)) {
                return new WP_Error('self_demote_blocked', 'You cannot remove your own administrator role.', ['status' => 422]);
            }
            $u->set_role($new_role);
            Logger::info('user_role_changed', sprintf('Changed user #%d role to %s.', $user_id, $new_role), ['role' => $new_role], 'user', $user_id);
        }

        // Account activation / deactivation (prevents self-lockout)
        if (isset($input['account_status'])) {
            $acc_st = sanitize_key((string) $input['account_status']);
            if (!in_array($acc_st, ['active', 'deactivated'], true)) {
                return new WP_Error('validation_failed', 'Account status must be active or deactivated.', ['status' => 422]);
            }
            if ($acc_st === 'deactivated' && $user_id === get_current_user_id()) {
                return new WP_Error('self_deactivate_blocked', 'You cannot deactivate your own active administrator account.', ['status' => 422]);
            }
            update_user_meta($user_id, '_jl_account_status', $acc_st);
            if ($acc_st === 'deactivated' && class_exists('WP_Session_Tokens')) {
                \WP_Session_Tokens::get_instance($user_id)->destroy_all();
            }
            Logger::security('user_account_' . $acc_st, sprintf('User #%d account marked %s.', $user_id, $acc_st), [], 'user', $user_id);
        }

        if (function_exists('jl_sync_client_record')) {
            jl_sync_client_record($user_id);
        }
        Logger::info('user_updated', sprintf('Updated profile for user #%d.', $user_id), [], 'user', $user_id);
        return $this->format_user_summary(new WP_User($user_id));
    }

    /* ========================================================================
     * 2. WOOCOMMERCE ORDER MANAGEMENT (NO PERMANENT DELETION OF ORDER HISTORY)
     * ======================================================================== */

    public function list_customer_orders(int $user_id, int $page = 1, int $per_page = 20) {
        if ($user_id <= 0) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        if (!function_exists('wc_get_orders')) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $per_page, 'total_pages' => 1];
        }
        $page     = max(1, $page);
        $per_page = min(50, max(1, $per_page));
        $res      = wc_get_orders([
            'customer_id' => $user_id,
            'limit'       => $per_page,
            'page'        => $page,
            'paginate'    => true,
            'orderby'     => 'date',
            'order'       => 'DESC',
        ]);
        $items = [];
        foreach ((array) ($res->orders ?? []) as $o) {
            if ($o instanceof WC_Order) {
                $items[] = PaymentAnalyticsService::order_to_payment_dto($o);
            }
        }
        return [
            'items'       => $items,
            'total'       => (int) ($res->total ?? count($items)),
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => max(1, (int) ($res->max_num_pages ?? 1)),
        ];
    }

    public function get_customer_order(int $user_id, int $order_id) {
        if ($user_id <= 0) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order not found.', ['status' => 404]);
        }
        if ((int) $order->get_user_id() !== $user_id && !SecurityGuard::can('aurum_manage_orders')) {
            Logger::security('idor_order_blocked', sprintf('Blocked user #%d accessing order #%d.', $user_id, $order_id), [
                'actor'    => $user_id,
                'owner'    => (int) $order->get_user_id(),
                'order_id' => $order_id,
            ], 'order', $order_id);
            return new WP_Error('rest_forbidden', 'You do not have permission to view this order.', ['status' => 403]);
        }
        return PaymentAnalyticsService::instance()->get_payment_details($order_id);
    }

    public function list_orders(array $args = []): array {
        $svc = PaymentAnalyticsService::instance();
        return $svc->query_payments($args);
    }

    public function get_order_details(int $order_id) {
        return PaymentAnalyticsService::instance()->get_payment_details($order_id);
    }

    public function update_order_status(int $order_id, string $new_wc_status, string $note = '') {
        if (!SecurityGuard::can('aurum_manage_orders')) {
            return new WP_Error('rest_forbidden', 'Not authorized to update orders.', ['status' => 403]);
        }
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order not found.', ['status' => 404]);
        }
        $allowed = ['pending', 'on-hold', 'processing', 'completed', 'cancelled', 'refunded', 'failed'];
        $clean   = str_replace('wc-', '', sanitize_key($new_wc_status));
        if (!in_array($clean, $allowed, true)) {
            return new WP_Error('validation_failed', 'Invalid WooCommerce order status.', ['status' => 422]);
        }

        $old = (string) $order->get_status();
        if ($clean === 'refunded') {
            $rem = max(0.0, (float) $order->get_total() - (float) $order->get_total_refunded());
            if ($rem > 0 && function_exists('wc_create_refund')) {
                wc_create_refund(['amount' => $rem, 'reason' => $note ?: 'Refunded via Order Manager', 'order_id' => $order_id]);
            }
        }
        $order->update_status($clean, 'AURUM Order Manager: ' . ($note ?: "Status changed {$old} → {$clean}"));
        CacheManager::invalidate_finance();
        Logger::info('order_status_updated', sprintf('Order #%d status %s -> %s.', $order_id, $old, $clean), ['old' => $old, 'new' => $clean], 'order', $order_id);

        return PaymentAnalyticsService::order_to_payment_dto(wc_get_order($order_id));
    }

    /**
     * Soft-archive a financial/order record (NEVER permanently delete financial history from dashboard).
     */
    public function archive_order(int $order_id, string $reason = '') {
        if (!SecurityGuard::can('aurum_manage_orders')) {
            return new WP_Error('rest_forbidden', 'Not authorized to archive orders.', ['status' => 403]);
        }
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order not found.', ['status' => 404]);
        }
        $order->update_meta_data('_jl_archived', '1');
        $order->update_meta_data('_jl_archived_at', current_time('mysql'));
        $order->add_order_note('Order soft-archived (financial history preserved): ' . ($reason ?: 'Archived by administrator'));
        $order->save();

        Logger::info('order_archived', sprintf('Order #%d soft-archived (financial record preserved).', $order_id), ['reason' => $reason], 'order', $order_id);
        return ['archived' => true, 'permanently_deleted' => false, 'order_id' => $order_id];
    }
}
