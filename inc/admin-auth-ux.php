<?php
/**
 * AURUM Store — WordPress Admin Panel UX & Management Interface
 *
 * Provides a clean, non-technical management experience across WP Admin:
 *  1. Enhanced `Users -> All Users` table with Customer Avatar+Name, Email,
 *     Sign-in Method badge, local-time Registration Date, 10% Welcome Discount
 *     code & status pill, Orders/Spent summary, one-click filter tabs, and
 *     Name/Email/Coupon search.
 *  2. Read-only "Customer Auth & Discount Summary" card on User Profile screens.
 *  3. WP Admin Dashboard KPI Overview Widget (4 clear cards).
 *  4. Dedicated tabbed `Store Auth & Discount` settings page (Google OAuth,
 *     Welcome Discount, Footer & Legal Pages) protected by capabilities & nonces.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================================
 * 1. SHARED ADMIN STYLES & CAPABILITY HELPER
 * ============================================================================ */

function jl_admin_can_manage_store_auth(): bool {
    return current_user_can('manage_options') || current_user_can('manage_woocommerce');
}

add_action('admin_head', 'jl_render_admin_auth_ux_styles');
function jl_render_admin_auth_ux_styles() {
    global $pagenow;
    $page = isset($_GET['page']) ? sanitize_key((string) $_GET['page']) : '';
    if (!in_array($pagenow, ['users.php', 'user-edit.php', 'profile.php', 'index.php'], true) && !in_array($page, ['aurum-store-auth-discount', 'jewelry-store-settings'], true)) {
        return;
    }
    ?>
    <style>
        .jl-u-customer { display: flex; align-items: center; gap: 10px; }
        .jl-u-avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; flex-shrink: 0; border: 1px solid #e2e8f0; background: #f8fafc; }
        .jl-u-name { font-weight: 600; color: #0f172a; display: block; line-height: 1.3; }
        .jl-u-sub { font-size: 11.5px; color: #64748b; }
        .jl-u-badge { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 600; line-height: 1.4; white-space: nowrap; }
        .jl-u-badge--google { background: #e8f0fe; color: #1967d2; border: 1px solid #d2e3fc; }
        .jl-u-badge--both { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .jl-u-badge--email { background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; }
        .jl-u-badge--active { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .jl-u-badge--used { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .jl-u-badge--expired { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .jl-u-code { display: inline-block; margin-top: 4px; padding: 1px 6px; border-radius: 4px; background: #f8fafc; border: 1px solid #e2e8f0; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11px; color: #0f172a; }

        /* Profile Detail Card */
        .jl-profile-auth-card { margin: 20px 0; background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #7A1626; border-radius: 10px; padding: 20px 22px; max-width: 820px; box-shadow: 0 2px 8px rgba(0,0,0,0.03); }
        .jl-profile-auth-card h2 { margin: 0 0 14px; font-size: 16px; color: #1d2327; }
        .jl-profile-auth-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; }
        .jl-profile-auth-item { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 11px 14px; }
        .jl-profile-auth-label { display: block; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-bottom: 5px; }
        .jl-profile-auth-val { font-size: 13.5px; font-weight: 600; color: #0f172a; }

        /* Dashboard Overview Widget */
        .jl-dash-kpi-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
        .jl-dash-kpi-card { background: #f8fafc; border: 1px solid #e2e8f0; border-top: 3px solid #7A1626; border-radius: 8px; padding: 12px 14px; }
        .jl-dash-kpi-card--blue { border-top-color: #1967d2; }
        .jl-dash-kpi-card--green { border-top-color: #15803d; }
        .jl-dash-kpi-card--slate { border-top-color: #475569; }
        .jl-dash-kpi-num { font-size: 24px; font-weight: 700; color: #0f172a; line-height: 1.2; }
        .jl-dash-kpi-lbl { font-size: 12px; color: #475569; margin-top: 3px; font-weight: 500; }
        .jl-dash-widget-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; padding-top: 10px; border-top: 1px solid #e2e8f0; }

        /* Tabbed Settings Page */
        .jl-settings-wrap { max-width: 980px; width: 100%; margin: 16px 0 0 0; padding-right: 16px; box-sizing: border-box; overflow-x: clip; }
        .jl-settings-wrap *, .jl-settings-wrap *::before, .jl-settings-wrap *::after { box-sizing: border-box; }
        .jl-settings-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; }
        .jl-settings-card { background: #fff; border: 1px solid #dcdcde; border-radius: 10px; padding: 22px 26px; margin-top: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.03); max-width: 100%; overflow-x: auto; }
        .jl-settings-card h2 { margin-top: 0; font-size: 17px; padding-bottom: 10px; border-bottom: 1px solid #eef2f6; }
        .jl-copy-uri-row { display: flex; align-items: center; gap: 8px; max-width: 640px; }
        .jl-copy-uri-row input { flex: 1; min-width: 0; background: #f8fafc; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        @media (max-width: 782px) {
            .jl-dash-kpi-grid { grid-template-columns: minmax(0, 1fr); }
            .jl-copy-uri-row { flex-direction: column; align-items: stretch; }
            .jl-settings-wrap { margin-right: 10px; }
            .jl-settings-card { padding: 16px; }
            .jl-settings-wrap .nav-tab-wrapper { display: flex; flex-wrap: wrap; gap: 4px; padding-top: 6px; }
            .jl-settings-wrap .nav-tab { margin: 0; float: none; min-height: 40px; display: inline-flex; align-items: center; }
            .jl-settings-wrap .form-table th,
            .jl-settings-wrap .form-table td { display: block; width: 100%; padding-left: 0; padding-right: 0; }
            .jl-settings-wrap input[type="text"],
            .jl-settings-wrap input[type="email"],
            .jl-settings-wrap input[type="url"],
            .jl-settings-wrap input[type="number"],
            .jl-settings-wrap input[type="password"],
            .jl-settings-wrap select,
            .jl-settings-wrap textarea { width: 100%; max-width: 100%; }
            .jl-settings-wrap .button { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
        }
    </style>
    <?php
}

/* ============================================================================
 * 2. ENHANCED USERS -> ALL USERS TABLE (COLUMNS, TABS, FILTERS & SEARCH)
 * ============================================================================ */

add_filter('manage_users_columns', 'jl_enhanced_users_columns', 20);
function jl_enhanced_users_columns($columns) {
    $new = [];
    if (isset($columns['cb'])) {
        $new['cb'] = $columns['cb'];
    }
    $new['jl_customer']         = 'Customer';
    $new['email']               = 'Email';
    $new['jl_auth_method']      = 'Sign-in Method';
    $new['jl_registered_at']    = 'Registered';
    $new['jl_welcome_discount'] = '10% Welcome Discount';
    $new['jl_orders_spent']     = 'Orders / Spent';
    if (isset($columns['role'])) {
        $new['role'] = $columns['role'];
    }
    return $new;
}

add_filter('manage_users_sortable_columns', function ($columns) {
    $columns['jl_registered_at'] = 'user_registered';
    return $columns;
});

function jl_format_auth_provider_badge(string $provider): string {
    $google_svg = '<svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.3h6.44a5.5 5.5 0 0 1-2.39 3.61v3h3.87c2.26-2.08 3.57-5.15 3.57-8.64Z"/><path fill="#34A853" d="M12 24c3.24 0 5.96-1.07 7.95-2.91l-3.87-3c-1.07.72-2.45 1.15-4.08 1.15-3.14 0-5.8-2.12-6.75-4.97H1.25v3.1A12 12 0 0 0 12 24Z"/><path fill="#FBBC05" d="M5.25 14.27A7.22 7.22 0 0 1 4.88 12c0-.79.14-1.56.37-2.27v-3.1H1.25A12 12 0 0 0 0 12c0 1.94.46 3.77 1.25 5.37l4-3.1Z"/><path fill="#EA4335" d="M12 4.75c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.95 1.19 15.23 0 12 0A12 12 0 0 0 1.25 6.63l4 3.1C6.2 6.87 8.86 4.75 12 4.75Z"/></svg>';
    if ($provider === 'google') {
        return '<span class="jl-u-badge jl-u-badge--google">' . $google_svg . '<span>Google</span></span>';
    }
    if ($provider === 'both') {
        return '<span class="jl-u-badge jl-u-badge--both">' . $google_svg . '<span>Email + Google</span></span>';
    }
    return '<span class="jl-u-badge jl-u-badge--email">Email / Password</span>';
}

add_filter('manage_users_custom_column', 'jl_render_enhanced_users_column', 20, 3);
function jl_render_enhanced_users_column($output, $column_name, $user_id) {
    $uid = (int) $user_id;
    $u   = get_userdata($uid);
    if (!$u instanceof WP_User) {
        return $output;
    }

    if ($column_name === 'jl_customer') {
        $first = trim((string) get_user_meta($uid, 'first_name', true));
        $last  = trim((string) get_user_meta($uid, 'last_name', true));
        $full  = trim($first . ' ' . $last) ?: $u->display_name ?: $u->user_login;
        $edit  = get_edit_user_link($uid);
        $ava   = get_avatar_url($uid, ['size' => 64]);
        return '<div class="jl-u-customer">'
            . '<img src="' . esc_url($ava) . '" alt="" class="jl-u-avatar" referrerpolicy="no-referrer">'
            . '<div><a href="' . esc_url($edit) . '" class="jl-u-name">' . esc_html($full) . '</a>'
            . '<span class="jl-u-sub">@' . esc_html($u->user_login) . '</span></div>'
            . '</div>';
    }

    if ($column_name === 'jl_auth_method') {
        $prov = (string) (get_user_meta($uid, '_jl_auth_provider', true) ?: 'email');
        return jl_format_auth_provider_badge($prov);
    }

    if ($column_name === 'jl_registered_at') {
        if (empty($u->user_registered)) {
            return '—';
        }
        $ts = strtotime($u->user_registered . ' UTC');
        return $ts ? esc_html(wp_date('M j, Y · H:i', $ts)) : esc_html(substr((string) $u->user_registered, 0, 16));
    }

    if ($column_name === 'jl_welcome_discount') {
        if (!class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')) {
            return '—';
        }
        $d = \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_user_discount($uid);
        if (!$d['has_coupon']) {
            return '<span class="jl-u-sub">Not issued</span>';
        }
        $labels = [
            'available' => ['Active', 'jl-u-badge--active'],
            'used'      => ['Used', 'jl-u-badge--used'],
            'expired'   => ['Expired', 'jl-u-badge--expired'],
        ];
        $st   = (string) $d['status'];
        $meta = $labels[$st] ?? [ucfirst($st), 'jl-u-badge--used'];
        return '<span class="jl-u-badge ' . esc_attr($meta[1]) . '">' . esc_html($meta[0]) . '</span>'
            . '<br><code class="jl-u-code">' . esc_html($d['code']) . '</code>';
    }

    if ($column_name === 'jl_orders_spent') {
        $orders_cnt = function_exists('wc_get_customer_order_count') ? (int) wc_get_customer_order_count($uid) : 0;
        $total_raw  = function_exists('wc_get_customer_total_spent') ? (float) wc_get_customer_total_spent($uid) : 0.0;
        $spent_html = function_exists('wc_price') ? wp_strip_all_tags(wc_price($total_raw)) : number_format($total_raw, 0, '.', ' ');
        return '<strong>' . (int) $orders_cnt . '</strong> ' . ($orders_cnt === 1 ? 'order' : 'orders')
            . '<br><span class="jl-u-sub">' . esc_html($spent_html) . '</span>';
    }

    return $output;
}

// Helper for live Admin Dashboard & Filter Tabs counts
function jl_get_admin_auth_discount_metrics(): array {
    global $wpdb;
    $total_customers = (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT u.ID) FROM {$wpdb->users} u
         INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
         WHERE um.meta_key = '{$wpdb->prefix}capabilities' AND um.meta_value LIKE '%customer%'"
    );
    if ($total_customers === 0) {
        $total_customers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
    }

    $google_signups = (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta}
         WHERE meta_key = '_jl_auth_provider' AND meta_value IN ('google', 'both')"
    );
    $email_signups = (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT u.ID) FROM {$wpdb->users} u
         LEFT JOIN {$wpdb->usermeta} um ON u.ID = um.user_id AND um.meta_key = '_jl_auth_provider'
         WHERE um.meta_value = 'email' OR um.meta_value IS NULL"
    );
    $active_coupons = (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta}
         WHERE meta_key = '_jl_welcome_discount_status' AND meta_value = 'available'"
    );
    $used_coupons = (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta}
         WHERE meta_key = '_jl_welcome_discount_status' AND meta_value = 'used'"
    );

    return [
        'total_customers' => $total_customers,
        'google_signups'  => $google_signups,
        'email_signups'   => $email_signups,
        'active_coupons'  => $active_coupons,
        'used_coupons'    => $used_coupons,
    ];
}

// One-Click Quick Filter Tabs above Users Table
add_filter('views_users', 'jl_add_users_quick_filter_tabs');
function jl_add_users_quick_filter_tabs($views) {
    if (!jl_admin_can_manage_store_auth()) {
        return $views;
    }

    $cur_filter = isset($_GET['jl_quick_filter']) ? sanitize_key(wp_unslash((string) $_GET['jl_quick_filter'])) : '';
    $metrics    = jl_get_admin_auth_discount_metrics();
    $base_url   = admin_url('users.php');

    $tabs = [
        'all_customers' => ['label' => 'All Customers', 'count' => $metrics['total_customers'], 'url' => add_query_arg('jl_quick_filter', 'all_customers', $base_url)],
        'google'        => ['label' => 'Google Sign-Ups', 'count' => $metrics['google_signups'], 'url' => add_query_arg('jl_quick_filter', 'google', $base_url)],
        'email'         => ['label' => 'Email Sign-Ups', 'count' => $metrics['email_signups'], 'url' => add_query_arg('jl_quick_filter', 'email', $base_url)],
        'disc_active'   => ['label' => '10% Discount Active', 'count' => $metrics['active_coupons'], 'url' => add_query_arg('jl_quick_filter', 'disc_active', $base_url)],
        'disc_used'     => ['label' => '10% Discount Used', 'count' => $metrics['used_coupons'], 'url' => add_query_arg('jl_quick_filter', 'disc_used', $base_url)],
    ];

    foreach ($tabs as $key => $tab) {
        $cls = ($cur_filter === $key) ? ' class="current" aria-current="page"' : '';
        $views['jl_' . $key] = sprintf(
            '<a href="%s"%s>%s <span class="count">(%d)</span></a>',
            esc_url($tab['url']),
            $cls,
            esc_html($tab['label']),
            (int) $tab['count']
        );
    }

    return $views;
}

// Filter Dropdowns above Users Table
add_action('restrict_manage_users', 'jl_render_users_filter_dropdowns');
function jl_render_users_filter_dropdowns($which) {
    if ($which !== 'top' || !jl_admin_can_manage_store_auth()) {
        return;
    }
    $sel_prov = isset($_GET['jl_auth_provider']) ? sanitize_key(wp_unslash((string) $_GET['jl_auth_provider'])) : '';
    $sel_disc = isset($_GET['jl_welcome_status']) ? sanitize_key(wp_unslash((string) $_GET['jl_welcome_status'])) : '';
    ?>
    <label class="screen-reader-text" for="jl_auth_provider">Filter by Sign-in Method</label>
    <select name="jl_auth_provider" id="jl_auth_provider" style="float:none;margin:0 6px;">
        <option value="">All Sign-in Methods</option>
        <option value="google" <?php selected($sel_prov, 'google'); ?>>Google</option>
        <option value="email" <?php selected($sel_prov, 'email'); ?>>Email / Password</option>
        <option value="both" <?php selected($sel_prov, 'both'); ?>>Email + Google</option>
    </select>
    <label class="screen-reader-text" for="jl_welcome_status">Filter by 10% Discount</label>
    <select name="jl_welcome_status" id="jl_welcome_status" style="float:none;margin:0 6px 0 0;">
        <option value="">All 10% Discounts</option>
        <option value="available" <?php selected($sel_disc, 'available'); ?>>10% Active</option>
        <option value="used" <?php selected($sel_disc, 'used'); ?>>10% Used</option>
        <option value="expired" <?php selected($sel_disc, 'expired'); ?>>10% Expired</option>
    </select>
    <?php
    submit_button(__('Filter', 'jewelry-luxury'), 'secondary', 'jl_users_filter_submit', false);
}

// Apply Quick Tabs & Dropdown Filters on Users Query
add_action('pre_get_users', 'jl_apply_users_admin_filters');
function jl_apply_users_admin_filters($query) {
    global $pagenow;
    if (!is_admin() || $pagenow !== 'users.php' || !jl_admin_can_manage_store_auth()) {
        return;
    }

    $quick    = isset($_GET['jl_quick_filter']) ? sanitize_key(wp_unslash((string) $_GET['jl_quick_filter'])) : '';
    $sel_prov = isset($_GET['jl_auth_provider']) ? sanitize_key(wp_unslash((string) $_GET['jl_auth_provider'])) : '';
    $sel_disc = isset($_GET['jl_welcome_status']) ? sanitize_key(wp_unslash((string) $_GET['jl_welcome_status'])) : '';

    if ($quick === 'all_customers') {
        $query->set('role', 'customer');
    } elseif ($quick === 'google' && $sel_prov === '') {
        $sel_prov = 'google_any';
    } elseif ($quick === 'email' && $sel_prov === '') {
        $sel_prov = 'email';
    } elseif ($quick === 'disc_active' && $sel_disc === '') {
        $sel_disc = 'available';
    } elseif ($quick === 'disc_used' && $sel_disc === '') {
        $sel_disc = 'used';
    }

    if ($sel_prov === '' && $sel_disc === '') {
        return;
    }

    $meta_query = (array) $query->get('meta_query');
    if ($sel_prov === 'google_any') {
        $meta_query[] = [
            'key'     => '_jl_auth_provider',
            'value'   => ['google', 'both'],
            'compare' => 'IN',
        ];
    } elseif (in_array($sel_prov, ['google', 'both'], true)) {
        $meta_query[] = [
            'key'     => '_jl_auth_provider',
            'value'   => $sel_prov,
            'compare' => '=',
        ];
    } elseif ($sel_prov === 'email') {
        $meta_query[] = [
            'relation' => 'OR',
            [
                'key'     => '_jl_auth_provider',
                'value'   => 'email',
                'compare' => '=',
            ],
            [
                'key'     => '_jl_auth_provider',
                'compare' => 'NOT EXISTS',
            ],
        ];
    }

    if (in_array($sel_disc, ['available', 'used', 'expired'], true)) {
        $meta_query[] = [
            'key'     => '_jl_welcome_discount_status',
            'value'   => $sel_disc,
            'compare' => '=',
        ];
    }

    if (!empty($meta_query)) {
        $query->set('meta_query', $meta_query);
    }
}

// Extend Users Search to match First Name, Last Name & 10% Coupon Code
add_action('pre_user_query', 'jl_extend_users_admin_search');
function jl_extend_users_admin_search($user_query) {
    global $pagenow, $wpdb;
    if (!is_admin() || $pagenow !== 'users.php' || !jl_admin_can_manage_store_auth()) {
        return;
    }
    $search = trim((string) $user_query->get('search'), '* ');
    if ($search === '') {
        return;
    }

    $like = '%' . $wpdb->esc_like($search) . '%';
    $matched_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT user_id FROM {$wpdb->usermeta}
         WHERE meta_key IN ('first_name', 'last_name', '_jl_welcome_coupon_code')
         AND meta_value LIKE %s",
        $like
    ));

    if (!empty($matched_ids)) {
        $ids_sql = implode(',', array_map('intval', $matched_ids));
        $user_query->query_where = preg_replace(
            '/WHERE\s+1=1\s+AND\s+\(/i',
            "WHERE 1=1 AND ({$wpdb->users}.ID IN ({$ids_sql}) OR ",
            $user_query->query_where,
            1
        );
    }
}

/* ============================================================================
 * 3. READ-ONLY "CUSTOMER AUTH & DISCOUNT SUMMARY" CARD ON USER PROFILE
 * ============================================================================ */

add_action('show_user_profile', 'jl_render_user_profile_auth_summary_card');
add_action('edit_user_profile', 'jl_render_user_profile_auth_summary_card');
function jl_render_user_profile_auth_summary_card($user) {
    if (!$user instanceof WP_User || !jl_admin_can_manage_store_auth()) {
        return;
    }
    $uid        = (int) $user->ID;
    $prov       = (string) (get_user_meta($uid, '_jl_auth_provider', true) ?: 'email');
    $g_sub      = (string) get_user_meta($uid, '_jl_google_sub', true);
    $g_email    = (string) get_user_meta($uid, '_jl_google_email', true);
    $discount   = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
        ? \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_user_discount($uid)
        : ['has_coupon' => false, 'code' => '', 'status' => 'none', 'order_id' => 0];

    global $wpdb;
    $last_login = 'Never recorded';
    if (function_exists('jl_db_table')) {
        $row = $wpdb->get_row($wpdb->prepare('SELECT last_login_at, login_count FROM ' . jl_db_table('clients') . ' WHERE user_id = %d LIMIT 1', $uid), ARRAY_A);
        if (!empty($row['last_login_at'])) {
            $ts         = strtotime((string) $row['last_login_at']);
            $last_login = ($ts ? wp_date('M j, Y · H:i', $ts) : $row['last_login_at']) . ' (' . (int) $row['login_count'] . ' logins)';
        }
    }

    $order_id   = (int) ($discount['order_id'] ?? 0);
    $order_link = $order_id > 0 ? admin_url('post.php?post=' . $order_id . '&action=edit') : '';
    ?>
    <div class="jl-profile-auth-card">
        <h2>Customer Auth &amp; Discount Summary</h2>
        <div class="jl-profile-auth-grid">
            <div class="jl-profile-auth-item">
                <span class="jl-profile-auth-label">Sign-in Method</span>
                <div class="jl-profile-auth-val"><?php echo jl_format_auth_provider_badge($prov); ?></div>
            </div>
            <div class="jl-profile-auth-item">
                <span class="jl-profile-auth-label">Linked Google Account</span>
                <div class="jl-profile-auth-val">
                    <?php echo $g_sub !== '' ? esc_html('Linked (' . ($g_email ?: $user->user_email) . ')') : 'Not linked'; ?>
                </div>
            </div>
            <div class="jl-profile-auth-item">
                <span class="jl-profile-auth-label">Last Login</span>
                <div class="jl-profile-auth-val"><?php echo esc_html($last_login); ?></div>
            </div>
            <div class="jl-profile-auth-item">
                <span class="jl-profile-auth-label">Assigned 10% Coupon</span>
                <div class="jl-profile-auth-val">
                    <?php echo !empty($discount['code']) ? '<code class="jl-u-code">' . esc_html($discount['code']) . '</code>' : 'None'; ?>
                </div>
            </div>
            <div class="jl-profile-auth-item">
                <span class="jl-profile-auth-label">Discount Status &amp; Order</span>
                <div class="jl-profile-auth-val">
                    <?php
                    if (empty($discount['has_coupon'])) {
                        echo 'Not issued';
                    } else {
                        echo esc_html(ucfirst((string) $discount['status']));
                        if ($order_id > 0) {
                            echo ' · <a href="' . esc_url($order_link) . '">Order #' . (int) $order_id . '</a>';
                        }
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 4. WP ADMIN DASHBOARD OVERVIEW WIDGET (4 KPI CARDS)
 * ============================================================================ */

add_action('wp_dashboard_setup', 'jl_register_dashboard_auth_discount_widget');
function jl_register_dashboard_auth_discount_widget() {
    if (!jl_admin_can_manage_store_auth()) {
        return;
    }
    wp_add_dashboard_widget(
        'jl_auth_discount_overview_widget',
        'Store Customers & 10% Welcome Discount Overview',
        'jl_render_dashboard_auth_discount_widget'
    );
}

function jl_render_dashboard_auth_discount_widget() {
    $m = jl_get_admin_auth_discount_metrics();
    ?>
    <div class="jl-dash-kpi-grid">
        <div class="jl-dash-kpi-card">
            <div class="jl-dash-kpi-num"><?php echo (int) $m['total_customers']; ?></div>
            <div class="jl-dash-kpi-lbl">Total Registered Customers</div>
        </div>
        <div class="jl-dash-kpi-card jl-dash-kpi-card--blue">
            <div class="jl-dash-kpi-num"><?php echo (int) $m['google_signups']; ?></div>
            <div class="jl-dash-kpi-lbl">Google Account Sign-Ups</div>
        </div>
        <div class="jl-dash-kpi-card jl-dash-kpi-card--green">
            <div class="jl-dash-kpi-num"><?php echo (int) $m['active_coupons']; ?></div>
            <div class="jl-dash-kpi-lbl">Active 10% Welcome Coupons</div>
        </div>
        <div class="jl-dash-kpi-card jl-dash-kpi-card--slate">
            <div class="jl-dash-kpi-num"><?php echo (int) $m['used_coupons']; ?></div>
            <div class="jl-dash-kpi-lbl">Redeemed 10% Coupons</div>
        </div>
    </div>
    <div class="jl-dash-widget-foot">
        <a href="<?php echo esc_url(admin_url('users.php')); ?>" class="button button-secondary">View All Customers</a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-store-auth-discount')); ?>" class="button button-primary">Store Auth &amp; Discount Settings</a>
    </div>
    <?php
}

/* ============================================================================
 * 5. DEDICATED TABBED SETTINGS PAGE: "Store Auth & Discount"
 * ============================================================================ */

add_action('admin_menu', 'jl_register_store_auth_discount_menu', 25);
function jl_register_store_auth_discount_menu() {
    $cap = current_user_can('manage_options') ? 'manage_options' : 'manage_woocommerce';
    add_submenu_page(
        'aurum-dashboard',
        'Store Auth & Discount',
        'Store Auth & Discount',
        $cap,
        'aurum-store-auth-discount',
        'jl_render_store_auth_discount_settings_page'
    );
}

add_action('admin_post_jl_save_store_auth_discount_settings', 'jl_handle_save_store_auth_discount_settings');
function jl_handle_save_store_auth_discount_settings() {
    if (!jl_admin_can_manage_store_auth()) {
        wp_die('Unauthorized.', 403);
    }
    check_admin_referer('jl_store_auth_discount_nonce');

    $tab = isset($_POST['jl_active_tab']) ? sanitize_key(wp_unslash((string) $_POST['jl_active_tab'])) : 'google';

    if ($tab === 'google') {
        $cid = isset($_POST['jl_google_client_id']) ? sanitize_text_field(wp_unslash((string) $_POST['jl_google_client_id'])) : '';
        $sec = isset($_POST['jl_google_client_secret']) ? trim((string) wp_unslash((string) $_POST['jl_google_client_secret'])) : '';
        update_option('jl_google_client_id', $cid, false);
        if (!class_exists('\Aurum\Core\WooCommerce\StripeSecurityService') || !\Aurum\Core\WooCommerce\StripeSecurityService::is_masked_placeholder($sec)) {
            update_option('jl_google_client_secret', $sec, false);
        }
    } elseif ($tab === 'discount') {
        $enabled    = !empty($_POST['jl_welcome_discount_enabled']) ? '1' : '0';
        $auto_apply = !empty($_POST['jl_welcome_discount_auto_apply']) ? '1' : '0';
        $percent    = max(1, min(50, (int) ($_POST['jl_welcome_discount_percent'] ?? 10)));
        $days       = max(0, min(365, (int) ($_POST['jl_welcome_discount_days'] ?? 30)));
        $prefix_raw = isset($_POST['jl_welcome_discount_prefix']) ? strtoupper(sanitize_text_field(wp_unslash((string) $_POST['jl_welcome_discount_prefix']))) : 'AURUM10-';
        $prefix     = preg_replace('/[^A-Z0-9_-]/', '', $prefix_raw);
        if ($prefix === '') {
            $prefix = 'AURUM' . $percent . '-';
        }
        $popup_msg = isset($_POST['jl_reg_success_message'])
            ? sanitize_text_field(wp_unslash((string) $_POST['jl_reg_success_message']))
            : "Registration successful! You've unlocked a 10% welcome discount!";

        update_option('jl_welcome_discount_enabled', $enabled, false);
        update_option('jl_welcome_discount_auto_apply', $auto_apply, false);
        update_option('jl_welcome_discount_percent', $percent, false);
        update_option('jl_welcome_discount_days', $days, false);
        update_option('jl_welcome_discount_prefix', $prefix, false);
        update_option('jl_reg_success_message', $popup_msg, false);
    } elseif ($tab === 'footer') {
        $headline = isset($_POST['jl_footer_newsletter_headline'])
            ? sanitize_text_field(wp_unslash((string) $_POST['jl_footer_newsletter_headline']))
            : 'Sign up for our newsletter + save 10% on your next order';
        $brand    = isset($_POST['jl_brand_name'])
            ? sanitize_text_field(wp_unslash((string) $_POST['jl_brand_name']))
            : 'AURUM';

        update_option('jl_footer_newsletter_headline', $headline);
        update_option('jl_brand_name', $brand);

        $page_keys = [
            'jl_policy_page_refund',
            'jl_policy_page_privacy',
            'jl_policy_page_terms',
            'jl_policy_page_shipping',
            'jl_policy_page_contact',
        ];
        foreach ($page_keys as $pk) {
            update_option($pk, isset($_POST[$pk]) ? absint($_POST[$pk]) : 0);
        }
    } elseif ($tab === 'stripe') {
        if (class_exists('\Aurum\Core\WooCommerce\StripeSecurityService')) {
            $res = \Aurum\Core\WooCommerce\StripeSecurityService::instance()->save_settings([
                'enabled'              => !empty($_POST['jl_stripe_enabled']) ? 'yes' : 'no',
                'testmode'             => isset($_POST['jl_stripe_mode']) && $_POST['jl_stripe_mode'] === 'live' ? 'no' : 'yes',
                'test_publishable_key' => isset($_POST['jl_stripe_test_pk']) ? wp_unslash((string) $_POST['jl_stripe_test_pk']) : '',
                'test_secret_key'      => isset($_POST['jl_stripe_test_sk']) ? wp_unslash((string) $_POST['jl_stripe_test_sk']) : '',
                'test_webhook_secret'  => isset($_POST['jl_stripe_test_whsec']) ? wp_unslash((string) $_POST['jl_stripe_test_whsec']) : '',
                'publishable_key'      => isset($_POST['jl_stripe_live_pk']) ? wp_unslash((string) $_POST['jl_stripe_live_pk']) : '',
                'secret_key'           => isset($_POST['jl_stripe_live_sk']) ? wp_unslash((string) $_POST['jl_stripe_live_sk']) : '',
                'webhook_secret'       => isset($_POST['jl_stripe_live_whsec']) ? wp_unslash((string) $_POST['jl_stripe_live_whsec']) : '',
                'statement_descriptor' => isset($_POST['jl_stripe_descriptor']) ? wp_unslash((string) $_POST['jl_stripe_descriptor']) : '',
                'capture'              => !empty($_POST['jl_stripe_capture']),
                'saved_cards'          => !empty($_POST['jl_stripe_saved_cards']),
            ]);
            if (is_wp_error($res)) {
                set_transient('jl_admin_auth_settings_err_' . get_current_user_id(), $res->get_error_message(), 60);
                wp_safe_redirect(add_query_arg([
                    'page'  => 'aurum-store-auth-discount',
                    'tab'   => 'stripe',
                    'error' => '1',
                ], admin_url('admin.php')));
                exit;
            }
        }
    }

    wp_safe_redirect(add_query_arg([
        'page'    => 'aurum-store-auth-discount',
        'tab'     => $tab,
        'updated' => '1',
    ], admin_url('admin.php')));
    exit;
}

function jl_render_store_auth_discount_settings_page() {
    if (!jl_admin_can_manage_store_auth()) {
        wp_die('You do not have permission to access this page.', 403);
    }

    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : 'google';
    if (!in_array($tab, ['google', 'discount', 'footer', 'stripe'], true)) {
        $tab = 'google';
    }

    $oauth_svc     = class_exists('\Aurum\Core\Auth\GoogleOAuthService') ? \Aurum\Core\Auth\GoogleOAuthService::instance() : null;
    $oauth_ready   = $oauth_svc ? $oauth_svc->is_configured() : false;
    $redirect_uri  = $oauth_svc ? $oauth_svc->get_redirect_uri() : rest_url('aurum/v1/auth/google/callback');
    $stripe_svc    = class_exists('\Aurum\Core\WooCommerce\StripeSecurityService') ? \Aurum\Core\WooCommerce\StripeSecurityService::instance() : null;
    $stripe_status = $stripe_svc ? $stripe_svc->get_status() : null;
    $err_msg       = !empty($_GET['error']) ? (string) get_transient('jl_admin_auth_settings_err_' . get_current_user_id()) : '';
    if ($err_msg !== '') {
        delete_transient('jl_admin_auth_settings_err_' . get_current_user_id());
    }
    ?>
    <div class="wrap jl-settings-wrap">
        <div class="jl-settings-header">
            <h1>Store Auth &amp; Discount Settings</h1>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <?php if ($oauth_ready) : ?>
                    <span class="jl-u-badge jl-u-badge--active">● Google OAuth Connected</span>
                <?php else : ?>
                    <span class="jl-u-badge jl-u-badge--both">○ Google OAuth Pending</span>
                <?php endif; ?>
                <?php if ($stripe_status && !empty($stripe_status['enabled']) && !empty($stripe_status['keys_configured'])) : ?>
                    <span class="jl-u-badge jl-u-badge--active">● Stripe <?php echo $stripe_status['testmode'] ? 'Test Mode' : 'Live'; ?> Ready</span>
                <?php else : ?>
                    <span class="jl-u-badge jl-u-badge--email">○ Stripe Keys Pending</span>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($_GET['updated'])) : ?>
            <div class="notice notice-success is-dismissible"><p>Settings saved successfully.</p></div>
        <?php endif; ?>
        <?php if ($err_msg !== '') : ?>
            <div class="notice notice-error is-dismissible"><p><?php echo esc_html($err_msg); ?></p></div>
        <?php endif; ?>

        <nav class="nav-tab-wrapper" aria-label="Settings Sections">
            <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-store-auth-discount&tab=google')); ?>" class="nav-tab <?php echo $tab === 'google' ? 'nav-tab-active' : ''; ?>">Google OAuth</a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-store-auth-discount&tab=discount')); ?>" class="nav-tab <?php echo $tab === 'discount' ? 'nav-tab-active' : ''; ?>">Welcome Discount</a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-store-auth-discount&tab=stripe')); ?>" class="nav-tab <?php echo $tab === 'stripe' ? 'nav-tab-active' : ''; ?>">Stripe Payments</a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-store-auth-discount&tab=footer')); ?>" class="nav-tab <?php echo $tab === 'footer' ? 'nav-tab-active' : ''; ?>">Footer &amp; Legal Pages</a>
        </nav>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="jl-settings-card">
            <?php wp_nonce_field('jl_store_auth_discount_nonce'); ?>
            <input type="hidden" name="action" value="jl_save_store_auth_discount_settings">
            <input type="hidden" name="jl_active_tab" value="<?php echo esc_attr($tab); ?>">

            <?php if ($tab === 'google') : ?>
                <h2>Google Sign-In Configuration</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Configuration Status</th>
                        <td>
                            <?php if ($oauth_ready) : ?>
                                <span class="jl-u-badge jl-u-badge--active">● Connected</span>
                            <?php else : ?>
                                <span class="jl-u-badge jl-u-badge--both">○ Missing Credentials</span>
                            <?php endif; ?>
                            <p class="description">Indicates whether both a Google Client ID and Client Secret are active.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_google_client_id">Google Client ID</label></th>
                        <td>
                            <input type="text" id="jl_google_client_id" name="jl_google_client_id" value="<?php echo esc_attr(get_option('jl_google_client_id', '')); ?>" class="large-text" placeholder="123456789-xxxx.apps.googleusercontent.com">
                            <p class="description">Paste the OAuth 2.0 Client ID from Google Cloud Console (or define <code>AURUM_GOOGLE_CLIENT_ID</code> in <code>wp-config.php</code>).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_google_client_secret">Google Client Secret</label></th>
                        <td>
                            <?php
                            $raw_gsec = (string) get_option('jl_google_client_secret', '');
                            $masked_gsec = class_exists('\Aurum\Core\WooCommerce\StripeSecurityService')
                                ? \Aurum\Core\WooCommerce\StripeSecurityService::mask_secret($raw_gsec)
                                : ($raw_gsec !== '' ? str_repeat('•', 16) : '');
                            ?>
                            <input type="password" id="jl_google_client_secret" name="jl_google_client_secret" value="<?php echo esc_attr($masked_gsec); ?>" class="regular-text" autocomplete="new-password" placeholder="GOCSPX-...">
                            <p class="description">Masked on display — leave unchanged to preserve saved secret, or define <code>AURUM_GOOGLE_CLIENT_SECRET</code> in server environment / <code>wp-config.php</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_google_redirect_uri">Authorized Redirect URI</label></th>
                        <td>
                            <div class="jl-copy-uri-row">
                                <input type="text" id="jl_google_redirect_uri" readonly value="<?php echo esc_attr($redirect_uri); ?>" onclick="this.select();">
                                <button type="button" class="button button-secondary" id="jlCopyRedirectUriBtn" data-uri="<?php echo esc_attr($redirect_uri); ?>">Copy</button>
                            </div>
                            <p class="description">Copy this exact callback URL into Google Cloud Console → Credentials → Authorized redirect URIs.</p>
                        </td>
                    </tr>
                </table>

            <?php elseif ($tab === 'discount') : ?>
                <h2>New Customer 10% Welcome Discount</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Enable Welcome Discount</th>
                        <td>
                            <label><input type="checkbox" name="jl_welcome_discount_enabled" value="1" <?php checked('1', get_option('jl_welcome_discount_enabled', '1')); ?>> Automatically grant a single-use discount coupon to new Email &amp; Google registrations</label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_welcome_discount_percent">Discount Percentage (%)</label></th>
                        <td>
                            <input type="number" id="jl_welcome_discount_percent" name="jl_welcome_discount_percent" value="<?php echo esc_attr((string) get_option('jl_welcome_discount_percent', 10)); ?>" min="1" max="50" class="small-text"> %
                            <p class="description">Percentage off the customer's first order (default: 10%).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_welcome_discount_prefix">Coupon Prefix</label></th>
                        <td>
                            <input type="text" id="jl_welcome_discount_prefix" name="jl_welcome_discount_prefix" value="<?php echo esc_attr((string) get_option('jl_welcome_discount_prefix', 'AURUM10-')); ?>" class="regular-text" placeholder="WELCOME10-">
                            <p class="description">Prefix used when generating unique single-use coupon codes (e.g. <code>WELCOME10-</code> or <code>AURUM10-</code>).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_welcome_discount_days">Expiration Days</label></th>
                        <td>
                            <input type="number" id="jl_welcome_discount_days" name="jl_welcome_discount_days" value="<?php echo esc_attr((string) get_option('jl_welcome_discount_days', 30)); ?>" min="0" max="365" class="small-text"> days
                            <p class="description">Number of days before an unused welcome coupon expires (enter <code>0</code> for no expiration).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Auto-Apply at Checkout</th>
                        <td>
                            <label><input type="checkbox" name="jl_welcome_discount_auto_apply" value="1" <?php checked('1', get_option('jl_welcome_discount_auto_apply', '1')); ?>> Automatically apply the customer's welcome coupon in Cart &amp; Checkout</label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_reg_success_message">Success Popup Headline</label></th>
                        <td>
                            <input type="text" id="jl_reg_success_message" name="jl_reg_success_message" value="<?php echo esc_attr((string) get_option('jl_reg_success_message', "Registration successful! You've unlocked a 10% welcome discount!")); ?>" class="large-text">
                            <p class="description">Displayed immediately in the post-registration success popup after Email or Google sign-up.</p>
                        </td>
                    </tr>
                </table>

            <?php elseif ($tab === 'stripe') : ?>
                <?php
                $st = $stripe_status ?: [
                    'plugin_active' => false, 'plugin_version' => '', 'enabled' => false, 'testmode' => true,
                    'keys_configured' => false, 'webhook_url' => add_query_arg('wc-api', 'wc_stripe', home_url('/')),
                    'ssl_ready' => is_ssl(), 'currency' => 'USD', 'test_publishable_key' => '', 'publishable_key' => '',
                    'masked_test_secret' => '', 'masked_live_secret' => '', 'masked_test_webhook' => '',
                    'masked_live_webhook' => '', 'statement_descriptor' => '', 'saved_cards' => true, 'capture' => true,
                ];
                $stripe_ajax_nonce = wp_create_nonce('jl_stripe_admin_nonce');
                ?>
                <h2>Stripe Card Payments &amp; Security (Test Mode &amp; Live)</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row">Gateway &amp; Security Status</th>
                        <td>
                            <?php if (!empty($st['plugin_active'])) : ?>
                                <span class="jl-u-badge jl-u-badge--active">● Official WooCommerce Stripe v<?php echo esc_html($st['plugin_version'] ?: '11.2'); ?> Active</span>
                            <?php else : ?>
                                <span class="jl-u-badge jl-u-badge--expired">✕ WooCommerce Stripe Plugin Inactive</span>
                            <?php endif; ?>
                            <?php if (!empty($st['keys_configured']) && !empty($st['enabled'])) : ?>
                                <span class="jl-u-badge jl-u-badge--active" style="margin-left:6px;">● Ready on Checkout (<?php echo $st['testmode'] ? 'Test Mode' : 'Live Mode'; ?>)</span>
                            <?php else : ?>
                                <span class="jl-u-badge jl-u-badge--both" style="margin-left:6px;">○ Enter Publishable &amp; Secret Keys Below</span>
                            <?php endif; ?>
                            <p class="description">PCI-DSS tokenization via Stripe Elements, checkout rate limiting (12 attempts / 10 min), and HTTPS Live Mode guard are enforced automatically.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Enable Stripe Card Payments</th>
                        <td>
                            <label><input type="checkbox" name="jl_stripe_enabled" value="1" <?php checked(true, !empty($st['enabled'])); ?>> Show Credit / Debit Card (Stripe) on WooCommerce Checkout</label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_mode">Environment Mode</label></th>
                        <td>
                            <select name="jl_stripe_mode" id="jl_stripe_mode">
                                <option value="test" <?php selected(true, !empty($st['testmode'])); ?>>Test Mode (Sandbox — Free Demo Cards)</option>
                                <option value="live" <?php selected(false, !empty($st['testmode'])); ?>>Live Mode (Production — Requires HTTPS)</option>
                            </select>
                            <p class="description">Store currency: <code><?php echo esc_html($st['currency']); ?></code>. Live Mode is blocked automatically if SSL/HTTPS is inactive.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_test_pk">Test Publishable Key</label></th>
                        <td>
                            <input type="text" id="jl_stripe_test_pk" name="jl_stripe_test_pk" value="<?php echo esc_attr($st['test_publishable_key']); ?>" class="large-text" placeholder="pk_test_51...">
                            <p class="description">Starts with <code>pk_test_</code> (or define <code>AURUM_STRIPE_TEST_PUBLISHABLE_KEY</code> in <code>wp-config.php</code>).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_test_sk">Test Secret Key</label></th>
                        <td>
                            <input type="password" id="jl_stripe_test_sk" name="jl_stripe_test_sk" value="<?php echo esc_attr($st['masked_test_secret']); ?>" class="large-text" autocomplete="new-password" placeholder="sk_test_51...">
                            <p class="description">Starts with <code>sk_test_</code>. Masked on display — leave unchanged to keep the saved key.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_test_whsec">Test Webhook Secret</label></th>
                        <td>
                            <input type="password" id="jl_stripe_test_whsec" name="jl_stripe_test_whsec" value="<?php echo esc_attr($st['masked_test_webhook']); ?>" class="large-text" autocomplete="new-password" placeholder="whsec_...">
                            <p class="description">Used by WooCommerce Stripe to cryptographically verify <code>Stripe-Signature</code> HMAC headers.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_live_pk">Live Publishable Key</label></th>
                        <td>
                            <input type="text" id="jl_stripe_live_pk" name="jl_stripe_live_pk" value="<?php echo esc_attr($st['publishable_key']); ?>" class="large-text" placeholder="pk_live_51...">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_live_sk">Live Secret Key</label></th>
                        <td>
                            <input type="password" id="jl_stripe_live_sk" name="jl_stripe_live_sk" value="<?php echo esc_attr($st['masked_live_secret']); ?>" class="large-text" autocomplete="new-password" placeholder="sk_live_51...">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_live_whsec">Live Webhook Secret</label></th>
                        <td>
                            <input type="password" id="jl_stripe_live_whsec" name="jl_stripe_live_whsec" value="<?php echo esc_attr($st['masked_live_webhook']); ?>" class="large-text" autocomplete="new-password" placeholder="whsec_...">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_webhook_url">Stripe Webhook Endpoint</label></th>
                        <td>
                            <div class="jl-copy-uri-row">
                                <input type="text" id="jl_stripe_webhook_url" readonly value="<?php echo esc_attr($st['webhook_url']); ?>" onclick="this.select();">
                                <button type="button" class="button button-secondary jl-copy-btn" data-copy-target="#jl_stripe_webhook_url">Copy</button>
                            </div>
                            <p class="description">Add this endpoint in Stripe Dashboard → Developers → Webhooks (listen for <code>payment_intent.succeeded</code>, <code>payment_intent.payment_failed</code>, <code>charge.refunded</code>).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_stripe_descriptor">Statement Descriptor</label></th>
                        <td>
                            <input type="text" id="jl_stripe_descriptor" name="jl_stripe_descriptor" value="<?php echo esc_attr($st['statement_descriptor']); ?>" maxlength="22" class="regular-text" placeholder="AURUM JEWELLERY">
                            <p class="description">Max 22 uppercase alphanumeric characters shown on customer card statements.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Card Handling Options</th>
                        <td>
                            <label style="display:block;margin-bottom:6px;"><input type="checkbox" name="jl_stripe_capture" value="1" <?php checked(true, !empty($st['capture'])); ?>> Capture payment immediately on order placement</label>
                            <label style="display:block;"><input type="checkbox" name="jl_stripe_saved_cards" value="1" <?php checked(true, !empty($st['saved_cards'])); ?>> Allow signed-in customers to save tokenized cards via Stripe</label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Live API Diagnostics</th>
                        <td>
                            <button type="button" class="button button-secondary" id="jlVerifyStripeBtn" data-nonce="<?php echo esc_attr($stripe_ajax_nonce); ?>">Verify Stripe API Connection</button>
                            <span id="jlVerifyStripeResult" style="margin-left:10px;font-weight:600;"></span>
                        </td>
                    </tr>
                </table>

                <div style="margin-top:16px;padding:14px 18px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;">
                    <strong>Stripe Test Mode Demo Cards:</strong>
                    <span style="margin-left:8px;">Success Visa: <code>4242 4242 4242 4242</code></span> ·
                    <span>3D Secure: <code>4000 0025 0000 3155</code></span> ·
                    <span>Declined: <code>4000 0000 0000 0002</code></span>
                    <span style="color:#64748b;">(Any future MM/YY &amp; 3-digit CVC)</span>
                </div>

            <?php else : ?>
                <h2>Footer Newsletter, Copyright &amp; Legal Pages</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="jl_footer_newsletter_headline">Newsletter Headline</label></th>
                        <td>
                            <input type="text" id="jl_footer_newsletter_headline" name="jl_footer_newsletter_headline" value="<?php echo esc_attr((string) get_option('jl_footer_newsletter_headline', 'Sign up for our newsletter + save 10% on your next order')); ?>" class="large-text">
                            <p class="description">Headline shown above the footer email subscription box.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="jl_brand_name">Copyright Store Name</label></th>
                        <td>
                            <input type="text" id="jl_brand_name" name="jl_brand_name" value="<?php echo esc_attr((string) get_option('jl_brand_name', 'AURUM')); ?>" class="regular-text">
                            <p class="description">Appears in the bottom footer copyright bar as <code>&copy; <?php echo esc_html(date('Y')); ?>, [STORE NAME]</code>.</p>
                        </td>
                    </tr>
                    <?php
                    $policy_selectors = [
                        'jl_policy_page_refund'   => ['label' => 'Refund policy page', 'slug' => 'refund-policy'],
                        'jl_policy_page_privacy'  => ['label' => 'Privacy policy page', 'slug' => 'privacy-policy'],
                        'jl_policy_page_terms'    => ['label' => 'Terms of service page', 'slug' => 'terms-of-service'],
                        'jl_policy_page_shipping' => ['label' => 'Shipping policy page', 'slug' => 'shipping-policy'],
                        'jl_policy_page_contact'  => ['label' => 'Contact information page', 'slug' => 'contact-information'],
                    ];
                    foreach ($policy_selectors as $opt_key => $info) :
                        $sel_id = (int) get_option($opt_key, 0);
                        if ($sel_id <= 0) {
                            $fallback_page = get_page_by_path($info['slug'], OBJECT, 'page');
                            if ($fallback_page instanceof WP_Post) {
                                $sel_id = (int) $fallback_page->ID;
                            }
                        }
                    ?>
                        <tr>
                            <th scope="row"><label for="<?php echo esc_attr($opt_key); ?>"><?php echo esc_html($info['label']); ?></label></th>
                            <td>
                                <?php
                                wp_dropdown_pages([
                                    'name'              => $opt_key,
                                    'id'                => $opt_key,
                                    'selected'          => $sel_id,
                                    'show_option_none'  => '— Default (' . $info['slug'] . ') —',
                                    'option_none_value' => '0',
                                ]);
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>

            <?php submit_button('Save Changes'); ?>
        </form>
    </div>
    <script>
        (function() {
            function jlCopyText(btn, text, fallbackInp) {
                if (!btn || !text) return;
                var origLabel = btn.dataset.origLabel || btn.textContent || 'Copy';
                btn.dataset.origLabel = origLabel;
                var done = function() {
                    btn.textContent = 'Copied!';
                    setTimeout(function() { btn.textContent = origLabel; }, 1800);
                };
                var fallback = function() {
                    if (fallbackInp) {
                        fallbackInp.select();
                        try { document.execCommand('copy'); } catch (e) {}
                    }
                    done();
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(fallback);
                } else {
                    fallback();
                }
            }

            var copyBtn = document.getElementById('jlCopyRedirectUriBtn');
            if (copyBtn) {
                copyBtn.addEventListener('click', function() {
                    var uri = copyBtn.getAttribute('data-uri') || '';
                    jlCopyText(copyBtn, uri, document.getElementById('jl_google_redirect_uri'));
                });
            }

            document.querySelectorAll('.jl-copy-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var sel = btn.getAttribute('data-copy-target');
                    var inp = sel ? document.querySelector(sel) : null;
                    if (!inp) return;
                    jlCopyText(btn, inp.value || '', inp);
                });
            });

            var verifyBtn = document.getElementById('jlVerifyStripeBtn');
            var verifyRes = document.getElementById('jlVerifyStripeResult');
            if (verifyBtn && verifyRes) {
                verifyBtn.addEventListener('click', function() {
                    verifyBtn.disabled = true;
                    verifyRes.style.color = '#475569';
                    verifyRes.textContent = 'Testing connection to Stripe API...';
                    var fd = new FormData();
                    fd.append('action', 'jl_test_stripe_connection');
                    fd.append('nonce', verifyBtn.getAttribute('data-nonce') || '');
                    fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(function(r) { return r.json(); })
                        .then(function(payload) {
                            verifyBtn.disabled = false;
                            if (payload && payload.success) {
                                verifyRes.style.color = '#15803d';
                                verifyRes.textContent = '✓ ' + (payload.data && payload.data.message ? payload.data.message : 'Connected');
                            } else {
                                verifyRes.style.color = '#b91c1c';
                                verifyRes.textContent = '✕ ' + ((payload && payload.data && payload.data.message) || 'Verification failed');
                            }
                        })
                        .catch(function() {
                            verifyBtn.disabled = false;
                            verifyRes.style.color = '#b91c1c';
                            verifyRes.textContent = '✕ Network error while verifying Stripe.';
                        });
                });
            }
        })();
    </script>
    <?php
}
