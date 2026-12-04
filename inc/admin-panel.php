<?php
/**
 * AURUM Studio — Complete WordPress Admin Panel (Full Database CRUD, Image Management & Financial Analytics)
 * Subpages: Dashboard, Products, Categories, Sections & Visibility, Media & Images,
 * Boutiques, Inquiries, Payments & Financial Analytics, Customers, Buyback Rates, Settings.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'jl_register_aurum_admin_suite', 20);
function jl_register_aurum_admin_suite() {
    add_menu_page(
        'AURUM Store Dashboard',
        'AURUM Store',
        'manage_options',
        'aurum-dashboard',
        'jl_admin_page_dashboard',
        'dashicons-awards',
        55
    );

    add_submenu_page('aurum-dashboard', 'Dashboard', 'Dashboard', 'manage_options', 'aurum-dashboard', 'jl_admin_page_dashboard');
    add_submenu_page('aurum-dashboard', 'Products (DB)', 'Products', 'manage_options', 'aurum-products', 'jl_admin_page_products');
    add_submenu_page('aurum-dashboard', 'Categories (DB)', 'Categories', 'manage_options', 'aurum-categories', 'jl_admin_page_categories');
    add_submenu_page('aurum-dashboard', 'Sections & Visibility', 'Sections & Banners', 'manage_options', 'aurum-sections', 'jl_admin_page_sections');
    add_submenu_page('aurum-dashboard', 'Image & Media Manager', 'Media & Images', 'manage_options', 'aurum-media', 'jl_admin_page_media');
    add_submenu_page('aurum-dashboard', 'Boutiques / Salons', 'Boutiques', 'manage_options', 'aurum-boutiques', 'jl_admin_page_boutiques');
    add_submenu_page('aurum-dashboard', 'Customer Inquiries', 'Inquiries', 'manage_options', 'aurum-inquiries', 'jl_admin_page_inquiries');
    add_submenu_page('aurum-dashboard', 'Orders Management', 'Orders', 'manage_options', 'aurum-orders', 'jl_admin_page_orders');
    add_submenu_page('aurum-dashboard', 'Payments & Financial Analytics', 'Payments & Finance', 'manage_options', 'aurum-payments', 'jl_admin_page_payments');
    add_submenu_page('aurum-dashboard', 'Users & Customer Profiles', 'Users & Customers', 'manage_options', 'aurum-customers', 'jl_admin_page_customers');
    add_submenu_page('aurum-dashboard', 'Gold Buyback Rates', 'Buyback Rates', 'manage_options', 'aurum-buyback', 'jl_admin_page_buyback');
    add_submenu_page('aurum-dashboard', 'Security & DoS Firewall', 'Security & Firewall', 'manage_options', 'aurum-security', 'jl_admin_page_security');
    add_submenu_page('aurum-dashboard', 'SQLite / Database Viewer', 'Database Viewer', 'manage_options', 'aurum-database', 'jl_admin_page_database_viewer');
    add_submenu_page('aurum-dashboard', 'Operational Audit Logs', 'Audit Logs', 'manage_options', 'aurum-logs', 'jl_admin_page_logs');
    add_submenu_page('aurum-dashboard', 'Store Settings', 'Settings', 'manage_options', 'jewelry-store-settings', 'jl_render_admin_settings_page');
}

add_action('admin_enqueue_scripts', 'jl_enqueue_aurum_admin_assets');
function jl_enqueue_aurum_admin_assets($hook) {
    if (strpos((string) $hook, 'aurum-') === false && strpos((string) $hook, 'jewelry-store-settings') === false) {
        return;
    }
    wp_enqueue_media();
}

function jl_admin_render_styles() {
    ?>
    <style>
        .jl-adm-wrap { max-width: 1380px; width: 100%; margin: 10px 0 0 0 !important; padding-right: 16px; box-sizing: border-box; overflow-x: clip; }
        .jl-adm-wrap *, .jl-adm-wrap *::before, .jl-adm-wrap *::after { box-sizing: border-box; }
        .jl-adm-wrap code, .jl-adm-card code { overflow-wrap: anywhere; word-break: break-word; }
        .jl-adm-db-layout a { min-width: 0; gap: 8px; }
        .jl-adm-db-layout a span:first-child { min-width: 0; overflow-wrap: anywhere; word-break: break-word; }
        .jl-adm-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: 14px; margin: 16px 0 22px; }
        .jl-adm-kpi { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #7A1626; border-radius: 8px; padding: 15px; box-shadow: 0 2px 6px rgba(0,0,0,0.03); }
        .jl-adm-kpi--green { border-left-color: #15803d; }
        .jl-adm-kpi--amber { border-left-color: #b45309; }
        .jl-adm-kpi--red { border-left-color: #b91c1c; }
        .jl-adm-kpi--slate { border-left-color: #334155; }
        .jl-adm-kpi-label { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: #646970; font-weight: 600; }
        .jl-adm-kpi-val { font-size: 24px; font-weight: 700; color: #1d2327; margin-top: 5px; }
        .jl-adm-kpi-sub { font-size: 12px; color: #646970; margin-top: 4px; }
        .jl-adm-card { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 18px; margin-bottom: 20px; min-width: 0; max-width: 100%; }
        .jl-adm-table-wrap { width: 100%; max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 6px; }
        .jl-adm-table-wrap > table.widefat { width: 100%; margin: 0; }
        .jl-adm-table-wrap > table.widefat th { white-space: nowrap; }
        .jl-adm-db-layout { display: grid; grid-template-columns: 280px minmax(0, 1fr); gap: 18px; align-items: start; }
        .jl-adm-db-layout > * { min-width: 0; }
        .jl-adm-grid2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .jl-adm-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .jl-adm-grid4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .jl-adm-field label { display: block; font-weight: 600; margin-bottom: 4px; font-size: 12px; }
        .jl-adm-field input[type="text"], .jl-adm-field input[type="number"], .jl-adm-field input[type="email"], .jl-adm-field input[type="url"], .jl-adm-field input[type="date"], .jl-adm-field select, .jl-adm-field textarea { width: 100%; }
        .jl-adm-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; text-transform: uppercase; }
        .jl-adm-badge--paid, .jl-adm-badge--resolved, .jl-adm-badge--instock, .jl-adm-badge--active, .jl-adm-badge--verified { background: #dcfce7; color: #166534; }
        .jl-adm-badge--new, .jl-adm-badge--pending, .jl-adm-badge--onbackorder { background: #fef3c7; color: #92400e; }
        .jl-adm-badge--in_progress { background: #dbeafe; color: #1e40af; }
        .jl-adm-badge--failed, .jl-adm-badge--cancelled, .jl-adm-badge--outofstock, .jl-adm-badge--inactive { background: #fee2e2; color: #991b1b; }
        .jl-adm-badge--refunded, .jl-adm-badge--archived { background: #e5e7eb; color: #374151; }
        .jl-adm-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px; }
        .jl-adm-thumb { width: 48px; height: 48px; object-fit: cover; border-radius: 6px; border: 1px solid #e2e8f0; background: #f8fafc; }
        .jl-adm-preview { display: none; max-width: 140px; max-height: 110px; object-fit: cover; border-radius: 6px; border: 1px solid #cbd5e1; margin-top: 8px; background: #f8fafc; }
        .jl-adm-preview.has-src { display: block; }
        .jl-adm-gallery-strip { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px; }
        .jl-adm-gallery-item { position: relative; border: 1px solid #dcdcde; border-radius: 6px; padding: 4px; background: #f8fafc; text-align: center; }
        .jl-adm-gallery-item img { width: 68px; height: 68px; object-fit: cover; border-radius: 4px; display: block; }
        .jl-adm-pager { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 14px; align-items: center; }
        .jl-adm-checklist { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px; max-height: 360px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; background: #fafafa; }
        .jl-adm-checklist label { display: flex; align-items: center; gap: 6px; font-size: 12.5px; background: #fff; padding: 6px 8px; border: 1px solid #e5e7eb; border-radius: 5px; }
        .jl-adm-bars { display: flex; align-items: flex-end; gap: 6px; height: 140px; padding: 12px 8px 4px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; }
        .jl-adm-bar-col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; }
        .jl-adm-bar-fill { width: 100%; max-width: 34px; background: linear-gradient(180deg, #8F1D30, #7A1626); border-radius: 4px 4px 0 0; min-height: 3px; }
        .jl-adm-bar-lbl { font-size: 10px; color: #646970; margin-top: 4px; }
        .jl-adm-toggle-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 10px; }
        .jl-adm-toggle-item { display: flex; align-items: center; gap: 8px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 6px; background: #f8fafc; font-weight: 600; font-size: 13px; }
        @media (max-width: 960px) { .jl-adm-grid2, .jl-adm-grid3, .jl-adm-grid4, .jl-adm-db-layout { grid-template-columns: minmax(0, 1fr); } }
        @media (max-width: 782px) {
            .jl-adm-wrap { margin-right: 0 !important; padding-right: 10px; }
            .jl-adm-card { padding: 14px; }
            .jl-adm-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
            .jl-adm-toolbar > * { flex: 1 1 170px; min-width: 0 !important; max-width: 100%; }
            .jl-adm-toolbar input[type="search"], .jl-adm-toolbar input[type="text"], .jl-adm-toolbar input[type="date"], .jl-adm-toolbar select { min-height: 42px; min-width: 0 !important; width: 100%; }
            .jl-adm-wrap .button, .jl-adm-wrap button.button, .jl-adm-wrap input[type="submit"].button { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
        }
        @media (max-width: 479px) {
            .jl-adm-kpi-grid { grid-template-columns: minmax(0, 1fr); }
        }
    </style>
    <script>
        jQuery(function($) {
            $(document).on('click', '.jl-media-pick-btn', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var frame = wp.media({ title: 'Select Image', button: { text: 'Use this image' }, multiple: false });
                frame.on('select', function() {
                    var att = frame.state().get('selection').first().toJSON();
                    if ($btn.data('target-id')) $($btn.data('target-id')).val(att.id);
                    if ($btn.data('target-url')) $($btn.data('target-url')).val(att.url);
                    if ($btn.data('preview')) {
                        $($btn.data('preview')).attr('src', att.url).addClass('has-src');
                    }
                });
                frame.open();
            });

            // Live client-side image preview BEFORE saving for any file input
            $(document).on('change', '.jl-file-preview-input', function() {
                var targetSel = $(this).data('preview');
                if (!targetSel || !this.files || !this.files.length) return;
                var $target = $(targetSel);
                if (this.multiple && $target.is('div')) {
                    $target.empty();
                    Array.prototype.forEach.call(this.files, function(file) {
                        if (!file.type || file.type.indexOf('image/') !== 0) return;
                        var reader = new FileReader();
                        reader.onload = function(ev) {
                            $target.append('<img src="' + ev.target.result + '" style="width:68px;height:68px;object-fit:cover;border-radius:4px;border:1px solid #cbd5e1;">');
                        };
                        reader.readAsDataURL(file);
                    });
                } else {
                    var file = this.files[0];
                    if (!file || !file.type || file.type.indexOf('image/') !== 0) return;
                    var reader = new FileReader();
                    reader.onload = function(ev) {
                        $target.attr('src', ev.target.result).addClass('has-src');
                    };
                    reader.readAsDataURL(file);
                }
            });
        });
    </script>
    <?php
}

function jl_admin_notice($msg, $type = 'success') {
    if (!$msg) return;
    printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($type), esc_html($msg));
}

function jl_admin_render_pagination($page_slug, $current_page, $total_pages, $extra_args = []) {
    if ($total_pages <= 1) return;
    echo '<div class="jl-adm-pager">';
    for ($p = 1; $p <= $total_pages; $p++) {
        $url = add_query_arg(array_merge(['page' => $page_slug, 'paged' => $p], $extra_args), admin_url('admin.php'));
        $cls = $p === $current_page ? 'button button-primary' : 'button';
        printf('<a class="%s" href="%s">%d</a>', esc_attr($cls), esc_url($url), $p);
    }
    echo '</div>';
}

/* ============================================================================
 * 1. DASHBOARD OVERVIEW
 * ============================================================================ */
function jl_admin_page_dashboard() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    if (!empty($_POST['jl_run_maintenance']) && check_admin_referer('jl_dashboard_maint')) {
        jl_run_database_migrations();
        jl_seed_database_all(true);
        if (class_exists('\Aurum\Core\Cache\CacheManager')) {
            \Aurum\Core\Cache\CacheManager::flush_all();
        }
        $notice = 'Database migrations verified, caches refreshed, and all WooCommerce data synced.';
    }
    $stats   = jl_get_dashboard_stats();
    $exec    = class_exists('\Aurum\Core\WooCommerce\PaymentAnalyticsService')
        ? \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->get_executive_dashboard_data()
        : ['analytics' => jl_get_financial_analytics(), 'recent_orders' => [], 'best_sellers' => [], 'low_stock' => [], 'low_stock_count' => 0];
    $fin          = $exec['analytics'];
    $client_stats = $exec['client_stats'] ?? [
        'total_users'           => (int) $stats['users_total'],
        'total_clients'         => 0,
        'active_clients'        => 0,
        'registered_today'      => 0,
        'registered_this_month' => 0,
        'daily_signups_14d'     => [],
        'recent_clients'        => [],
    ];
    $migs    = jl_get_migrations_status();
    $media_c = jl_query_media_assets(['page' => 1, 'per_page' => 1])['total'];
    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>AURUM Store — WordPress &amp; WooCommerce Executive Dashboard</h1>
        <?php jl_admin_notice($notice); ?>

        <!-- Core Real-DB KPIs -->
        <?php
        $wd_stats = $client_stats['welcome_discounts'] ?? ['issued_count' => 0, 'available_count' => 0, 'used_count' => 0, 'conversion_rate' => 0];
        ?>
        <div class="jl-adm-kpi-grid">
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Registered Clients</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $client_stats['total_clients']; ?></div>
                <div class="jl-adm-kpi-sub">+<?php echo (int) $client_stats['registered_today']; ?> today • <?php echo (int) ($client_stats['google_clients'] ?? 0); ?> Google • <?php echo (int) ($client_stats['email_clients'] ?? 0); ?> Email</div>
            </div>
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">10% Welcome Discounts</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $wd_stats['used_count']; ?> / <?php echo (int) $wd_stats['issued_count']; ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) $wd_stats['available_count']; ?> active • <?php echo esc_html((string) $wd_stats['conversion_rate']); ?>% redemption rate</div>
            </div>
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Products &amp; Categories</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $stats['products_total']; ?> / <?php echo (int) $stats['categories_total']; ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) $stats['products_instock']; ?> in stock • <?php echo (int) $exec['low_stock_count']; ?> low/out of stock</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--slate">
                <div class="jl-adm-kpi-label">Total Orders &amp; Payments</div>
                <div class="jl-adm-kpi-val"><?php echo (int) ($fin['total_orders'] ?? $fin['total_payments']); ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) $fin['successful_payments']; ?> successful • <?php echo (int) ($fin['pending_orders'] ?? $fin['pending_payments']); ?> pending</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--green">
                <div class="jl-adm-kpi-label">Total Net Revenue</div>
                <div class="jl-adm-kpi-val">$<?php echo esc_html(number_format((float) $fin['total_revenue_usd'], 2)); ?></div>
                <div class="jl-adm-kpi-sub">USD (paid net of refunds)</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--amber">
                <div class="jl-adm-kpi-label">Monthly &amp; Daily Revenue</div>
                <div class="jl-adm-kpi-val">$<?php echo esc_html(number_format((float) $fin['monthly_revenue_uzs'], 2)); ?></div>
                <div class="jl-adm-kpi-sub">Today: $<?php echo esc_html(number_format((float) $fin['daily_revenue_uzs'], 2)); ?> • <?php echo (int) $media_c; ?> media</div>
            </div>
        </div>

        <!-- Registered Clients Analytics & Recent Sign-Ups Dashboard Section -->
        <div class="jl-adm-grid2">
            <div class="jl-adm-card">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <h2 style="margin:0;">Registered Clients Overview (<?php echo (int) $client_stats['total_clients']; ?>)</h2>
                    <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aurum-customers')); ?>">Manage All Clients →</a>
                </div>
                <div class="jl-adm-table-wrap">
                <table class="widefat striped">
                    <thead><tr><th>Client</th><th>Email / Phone</th><th>Auth</th><th>10% Welcome</th><th>Registered</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php if (empty($client_stats['recent_clients'])) : ?>
                            <tr><td colspan="6">No clients registered yet. Clients can sign up at <code>/my-account/</code>.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($client_stats['recent_clients'] as $rc) :
                            $full  = trim(($rc['first_name'] ?? '') . ' ' . ($rc['last_name'] ?? '')) ?: $rc['display_name'];
                            $prov  = $rc['auth_provider'] ?? 'email';
                            $wst   = $rc['welcome_discount_status'] ?? 'none';
                            $wcode = $rc['welcome_coupon_code'] ?? '';
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($full); ?></strong><br>
                                    <small><code>@<?php echo esc_html($rc['username']); ?></code></small>
                                </td>
                                <td>
                                    <?php echo esc_html($rc['email']); ?>
                                    <?php if (!empty($rc['phone'])) : ?><br><small><?php echo esc_html($rc['phone']); ?></small><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($prov === 'google') : ?>
                                        <span class="jl-adm-badge" style="background:#e8f0fe;color:#1a73e8;">Google</span>
                                    <?php elseif ($prov === 'both') : ?>
                                        <span class="jl-adm-badge" style="background:#fef3c7;color:#92400e;">Email + Google</span>
                                    <?php else : ?>
                                        <span class="jl-adm-badge" style="background:#f1f5f9;color:#475569;">Email</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($wcode !== '') : ?>
                                        <span class="jl-adm-badge jl-adm-badge--<?php echo $wst === 'available' ? 'active' : ($wst === 'used' ? 'paid' : 'inactive'); ?>"><?php echo esc_html(strtoupper($wst)); ?></span><br>
                                        <small><code><?php echo esc_html($wcode); ?></code></small>
                                    <?php else : ?>
                                        <small style="color:#94a3b8;">—</small>
                                    <?php endif; ?>
                                </td>
                                <td><small><?php echo esc_html(substr((string) $rc['registered_at'], 0, 16)); ?></small></td>
                                <td><a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aurum-customers&profile=' . (int) $rc['id'])); ?>">Profile</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>

            <div class="jl-adm-card">
                <h2>New Client Sign-Ups (Last 14 Days)</h2>
                <?php
                $c_trend = $client_stats['daily_signups_14d'] ?? [];
                $max_c   = 1;
                foreach ($c_trend as $cd) {
                    if ($cd['count'] > $max_c) $max_c = (int) $cd['count'];
                }
                ?>
                <div class="jl-adm-bars">
                    <?php foreach ($c_trend as $cd) :
                        $pct = $cd['count'] > 0 ? max(10, round(($cd['count'] / $max_c) * 100)) : 2;
                    ?>
                        <div class="jl-adm-bar-col" title="<?php echo esc_attr($cd['date'] . ': ' . (int) $cd['count'] . ' registered client(s)'); ?>">
                            <div class="jl-adm-bar-fill" style="height:<?php echo (int) $pct; ?>%;<?php echo $cd['count'] <= 0 ? 'background:#e2e8f0;' : 'background:linear-gradient(180deg,#7A1626,#4A0B17);'; ?>"></div>
                            <span class="jl-adm-bar-lbl"><?php echo esc_html(substr($cd['date'], 5)); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p style="margin:10px 0 0;font-size:12.5px;color:#646970;">
                    Active clients: <strong><?php echo (int) $client_stats['active_clients']; ?></strong> •
                    Deactivated: <strong><?php echo (int) ($client_stats['deactivated_clients'] ?? 0); ?></strong> •
                    Registered today: <strong><?php echo (int) $client_stats['registered_today']; ?></strong> •
                    This month: <strong><?php echo (int) $client_stats['registered_this_month']; ?></strong>
                </p>
            </div>
        </div>

        <!-- Real Charts: Monthly Revenue (12m), Daily Sales (14d), Payment Status Distribution -->
        <div class="jl-adm-grid2">
            <div class="jl-adm-card">
                <h2>Monthly Revenue Chart (Last 12 Months — Real WooCommerce Orders)</h2>
                <?php
                $m_trend = $fin['monthly_trend_12m'] ?? [];
                $max_m   = 1.0;
                foreach ($m_trend as $m) {
                    if ($m['total_uzs'] > $max_m) $max_m = $m['total_uzs'];
                }
                ?>
                <div class="jl-adm-bars">
                    <?php foreach ($m_trend as $m) :
                        $pct = $m['total_uzs'] > 0 ? max(6, round(($m['total_uzs'] / $max_m) * 100)) : 2;
                    ?>
                        <div class="jl-adm-bar-col" title="<?php echo esc_attr($m['label'] . ': $' . number_format((float) $m['total_uzs'], 2) . ' USD (' . $m['tx_count'] . ' paid)'); ?>">
                            <div class="jl-adm-bar-fill" style="height:<?php echo (int) $pct; ?>%;<?php echo $m['total_uzs'] <= 0 ? 'background:#e2e8f0;' : ''; ?>"></div>
                            <span class="jl-adm-bar-lbl"><?php echo esc_html(substr($m['month'], 5)); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="jl-adm-card">
                <h2>Daily Sales Chart (Last 14 Days)</h2>
                <?php
                $d_trend = $fin['daily_trend_14d'] ?? [];
                $max_d   = 1.0;
                foreach ($d_trend as $d) {
                    if ($d['total_uzs'] > $max_d) $max_d = $d['total_uzs'];
                }
                ?>
                <div class="jl-adm-bars">
                    <?php foreach ($d_trend as $d) :
                        $pct = $d['total_uzs'] > 0 ? max(6, round(($d['total_uzs'] / $max_d) * 100)) : 2;
                    ?>
                        <div class="jl-adm-bar-col" title="<?php echo esc_attr($d['date'] . ': $' . number_format((float) $d['total_uzs'], 2) . ' USD (' . $d['tx_count'] . ' paid)'); ?>">
                            <div class="jl-adm-bar-fill" style="height:<?php echo (int) $pct; ?>%;<?php echo $d['total_uzs'] <= 0 ? 'background:#e2e8f0;' : 'background:linear-gradient(180deg,#15803d,#166534);'; ?>"></div>
                            <span class="jl-adm-bar-lbl"><?php echo esc_html(substr($d['date'], 5)); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Payment Status Distribution -->
        <div class="jl-adm-card">
            <h2>Payment Status Distribution (Actual WooCommerce Order Statuses)</h2>
            <?php
            $dist   = $fin['status_distribution'] ?? ['paid' => 0, 'pending' => 0, 'failed' => 0, 'refunded' => 0, 'cancelled' => 0];
            $d_tot  = max(1, array_sum($dist));
            $colors = ['paid' => '#16a34a', 'pending' => '#d97706', 'failed' => '#dc2626', 'refunded' => '#6b7280', 'cancelled' => '#991b1b'];
            ?>
            <div style="display:flex;height:18px;border-radius:9px;overflow:hidden;background:#e5e7eb;margin-bottom:10px;">
                <?php foreach ($dist as $st => $cnt) :
                    if ($cnt <= 0) continue;
                    $w = round(($cnt / $d_tot) * 100, 1);
                ?>
                    <div style="width:<?php echo esc_attr((string) $w); ?>%;background:<?php echo esc_attr($colors[$st] ?? '#64748b'); ?>;" title="<?php echo esc_attr(strtoupper($st) . ': ' . $cnt . ' (' . $w . '%)'); ?>"></div>
                <?php endforeach; ?>
            </div>
            <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:12.5px;">
                <?php foreach ($dist as $st => $cnt) : ?>
                    <span><span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($st); ?>"><?php echo esc_html($st); ?></span> <strong><?php echo (int) $cnt; ?></strong> (<?php echo round(($cnt / $d_tot) * 100, 1); ?>%)</span>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Recent Orders & Payments + Best-Selling & Low-Stock Products -->
        <div class="jl-adm-grid2">
            <div class="jl-adm-card">
                <h2>Recent Orders &amp; Payments</h2>
                <div class="jl-adm-table-wrap">
                <table class="widefat striped">
                    <thead><tr><th>Order</th><th>Customer</th><th>Amount (USD)</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php if (empty($exec['recent_orders'])) : ?>
                            <tr><td colspan="5">No WooCommerce orders recorded yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($exec['recent_orders'] as $ro) : ?>
                            <tr>
                                <td><a href="<?php echo esc_url(admin_url('admin.php?page=aurum-payments&view=' . (int) $ro['order_id'])); ?>"><strong>#<?php echo esc_html($ro['order_number']); ?></strong></a></td>
                                <td><?php echo esc_html($ro['customer_name']); ?></td>
                                <td>$<?php echo esc_html(number_format((float) $ro['amount_uzs'], 2)); ?></td>
                                <td><span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($ro['status']); ?>"><?php echo esc_html($ro['status']); ?></span></td>
                                <td><small><?php echo esc_html(substr($ro['created_at'], 0, 16)); ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>

            <div class="jl-adm-card">
                <h2>Best-Selling &amp; Low-Stock Products</h2>
                <h3 style="margin-top:0;">Best-Selling Products</h3>
                <div class="jl-adm-table-wrap" style="margin-bottom:14px;">
                <table class="widefat striped">
                    <thead><tr><th>SKU</th><th>Product</th><th>Sales</th><th>Price (USD)</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($exec['best_sellers'], 0, 5) as $bs) : ?>
                            <tr>
                                <td><code><?php echo esc_html($bs['sku']); ?></code></td>
                                <td><a href="<?php echo esc_url(admin_url('admin.php?page=aurum-products&edit=' . (int) $bs['id'])); ?>"><?php echo esc_html($bs['name']); ?></a></td>
                                <td><strong><?php echo (int) $bs['total_sales']; ?></strong></td>
                                <td>$<?php echo esc_html(number_format((float) $bs['price_uzs'], 2)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>

                <h3>Low-Stock / Out-of-Stock Alerts (<?php echo (int) $exec['low_stock_count']; ?>)</h3>
                <div class="jl-adm-table-wrap">
                <table class="widefat striped">
                    <thead><tr><th>SKU</th><th>Product</th><th>Stock</th></tr></thead>
                    <tbody>
                        <?php if (empty($exec['low_stock'])) : ?>
                            <tr><td colspan="3">All products are adequately stocked.</td></tr>
                        <?php endif; ?>
                        <?php foreach (array_slice($exec['low_stock'], 0, 5) as $ls) : ?>
                            <tr>
                                <td><code><?php echo esc_html($ls['sku']); ?></code></td>
                                <td><a href="<?php echo esc_url(admin_url('admin.php?page=aurum-products&edit=' . (int) $ls['id'])); ?>"><?php echo esc_html($ls['name']); ?></a></td>
                                <td><span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($ls['stock_status']); ?>"><?php echo $ls['manage_stock'] ? ('Qty: ' . (int) $ls['stock_quantity']) : esc_html($ls['stock_status']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <div class="jl-adm-card">
            <h2>Quick Navigation</h2>
            <p style="display:flex;flex-wrap:wrap;gap:8px;">
                <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aurum-products')); ?>">Manage Products</a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aurum-categories')); ?>">Categories &amp; Visibility</a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aurum-sections')); ?>">Sections &amp; Banners</a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aurum-media')); ?>">Media &amp; Image Manager</a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aurum-payments')); ?>">WooCommerce Payments &amp; Finance</a>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aurum-logs')); ?>">Operational Audit Logs</a>
            </p>
        </div>

        <div class="jl-adm-card">
            <h2>Applied Database Migrations</h2>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>ID</th><th>Migration Key</th><th>Batch</th><th>Executed At</th></tr></thead>
                <tbody>
                    <?php foreach ($migs as $m) : ?>
                        <tr>
                            <td><?php echo (int) $m['id']; ?></td>
                            <td><code><?php echo esc_html($m['migration']); ?></code></td>
                            <td><?php echo (int) $m['batch']; ?></td>
                            <td><?php echo esc_html($m['executed_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <form method="post" style="margin-top:14px;">
                <?php wp_nonce_field('jl_dashboard_maint'); ?>
                <button type="submit" name="jl_run_maintenance" value="1" class="button button-primary">Verify Migrations &amp; Sync All Data</button>
            </form>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 2. PRODUCTS MANAGER (CRUD + STOCK + IMAGE UPLOAD/DELETE + GALLERY)
 * ============================================================================ */
function jl_admin_page_products() {
    if (!current_user_can('manage_options')) return;
    $notice      = '';
    $notice_type = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_product_action']) && check_admin_referer('jl_product_crud')) {
        $act = sanitize_key($_POST['jl_product_action']);
        if ($act === 'save') {
            $pid   = (int) ($_POST['product_id'] ?? 0);
            $input = wp_unslash($_POST);

            // Handle direct primary image upload if provided
            if (!empty($_FILES['primary_image_file']['name'])) {
                $up = jl_upload_media_asset($_FILES['primary_image_file'], [
                    'usage_type'  => 'product',
                    'entity_type' => 'product',
                    'entity_id'   => $pid,
                    'title'       => $input['name_en'] ?? '',
                ]);
                if (is_wp_error($up)) {
                    $notice      = $up->get_error_message();
                    $notice_type = 'error';
                } else {
                    $input['image_attachment_id'] = (int) $up['attachment_id'];
                }
            }

            if ($notice_type !== 'error') {
                $res = jl_save_product_record($input, $pid);
                if (is_wp_error($res)) {
                    $notice      = $res->get_error_message();
                    $notice_type = 'error';
                } else {
                    $saved_pid = (int) $res['id'];
                    // Handle multiple gallery image uploads if provided
                    if (!empty($_FILES['gallery_files']['name']) && is_array($_FILES['gallery_files']['name'])) {
                        $cnt = count($_FILES['gallery_files']['name']);
                        for ($i = 0; $i < $cnt; $i++) {
                            if (empty($_FILES['gallery_files']['name'][$i])) continue;
                            $single_file = [
                                'name'     => $_FILES['gallery_files']['name'][$i],
                                'type'     => $_FILES['gallery_files']['type'][$i],
                                'tmp_name' => $_FILES['gallery_files']['tmp_name'][$i],
                                'error'    => $_FILES['gallery_files']['error'][$i],
                                'size'     => $_FILES['gallery_files']['size'][$i],
                            ];
                            $gup = jl_upload_media_asset($single_file, [
                                'usage_type'  => 'gallery',
                                'entity_type' => 'product',
                                'entity_id'   => $saved_pid,
                                'title'       => ($input['name_en'] ?? 'Product') . ' Gallery',
                            ]);
                            if (!is_wp_error($gup)) {
                                jl_product_add_gallery_image($saved_pid, (int) $gup['attachment_id']);
                            }
                        }
                    }
                    $notice = $pid > 0 ? "Product #{$saved_pid} updated in database." : "Product #{$saved_pid} created in database.";
                }
            }
        } elseif ($act === 'delete') {
            $res = jl_delete_product_record((int) ($_POST['product_id'] ?? 0));
            $notice      = is_wp_error($res) ? $res->get_error_message() : 'Product deleted permanently.';
            $notice_type = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'remove_primary_image') {
            $res = jl_product_delete_primary_image((int) ($_POST['product_id'] ?? 0));
            $notice      = is_wp_error($res) ? $res->get_error_message() : 'Product primary image removed.';
            $notice_type = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'remove_gallery_image') {
            $res = jl_product_remove_gallery_image((int) ($_POST['product_id'] ?? 0), (int) ($_POST['attachment_id'] ?? 0));
            $notice      = is_wp_error($res) ? $res->get_error_message() : 'Gallery image removed from product.';
            $notice_type = is_wp_error($res) ? 'error' : 'success';
        }
    }

    $edit_id  = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
    $edit_row = $edit_id > 0 ? jl_get_product_meta_row($edit_id) : null;
    $edit_dto = $edit_row ? jl_format_product_dto($edit_row) : null;
    $cats     = jl_get_db_categories(true);

    $filter_cat   = sanitize_title($_GET['cat'] ?? '');
    $filter_proba = sanitize_text_field($_GET['proba'] ?? '');
    $filter_stock = sanitize_key($_GET['stock'] ?? '');
    $search       = sanitize_text_field($_GET['s'] ?? '');
    $sort         = sanitize_key($_GET['sort'] ?? 'recommended');
    $paged        = max(1, (int) ($_GET['paged'] ?? 1));

    $listing = jl_query_products([
        'category' => $filter_cat,
        'proba'    => $filter_proba ? [$filter_proba] : [],
        'stock'    => $filter_stock ? [$filter_stock] : [],
        'search'   => $search,
        'sort'     => $sort,
        'page'     => $paged,
        'per_page' => 15,
    ]);

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Products Manager (Full DB CRUD, Stock &amp; Images)</h1>
        <?php jl_admin_notice($notice, $notice_type); ?>

        <div class="jl-adm-card">
            <h2><?php echo $edit_dto ? 'Edit Product #' . (int) $edit_dto['id'] : 'Add New Jewelry Product'; ?></h2>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('jl_product_crud'); ?>
                <input type="hidden" name="jl_product_action" value="save">
                <input type="hidden" name="product_id" value="<?php echo $edit_dto ? (int) $edit_dto['id'] : 0; ?>">

                <div class="jl-adm-grid3">
                    <div class="jl-adm-field"><label>SKU *</label><input type="text" name="sku" required value="<?php echo esc_attr($edit_dto['sku'] ?? ''); ?>" placeholder="AUR-RG-999"></div>
                    <div class="jl-adm-field"><label>Name (EN) *</label><input type="text" name="name_en" required value="<?php echo esc_attr($edit_dto['name_en'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Name (UZ)</label><input type="text" name="name_uz" value="<?php echo esc_attr($edit_dto['name_uz'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Name (RU)</label><input type="text" name="name_ru" value="<?php echo esc_attr($edit_dto['name_ru'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Category</label>
                        <select name="category_slug">
                            <?php foreach ($cats as $c) : ?>
                                <option value="<?php echo esc_attr($c['slug']); ?>" <?php selected($edit_dto['category_slug'] ?? '', $c['slug']); ?>><?php echo esc_html($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="jl-adm-field"><label>Price (USD) *</label><input type="number" name="price_uzs" required min="1" step="0.01" value="<?php echo esc_attr($edit_dto['price_uzs'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Weight (grams)</label><input type="number" name="weight_grams" min="0" step="0.01" value="<?php echo esc_attr($edit_dto['weight_grams'] ?? '2.50'); ?>"></div>
                    <div class="jl-adm-field"><label>Hallmark</label>
                        <select name="proba">
                            <?php foreach (['585', '750', '999.9', '925', 'Steel'] as $pr) : ?>
                                <option value="<?php echo esc_attr($pr); ?>" <?php selected($edit_dto['proba'] ?? '585', $pr); ?>><?php echo esc_html($pr); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="jl-adm-field"><label>Material</label><input type="text" name="material_label" value="<?php echo esc_attr($edit_dto['material_label'] ?? 'Yellow gold'); ?>"></div>
                    <div class="jl-adm-field"><label>Gemstone</label><input type="text" name="stone_label" value="<?php echo esc_attr($edit_dto['stone_label'] ?? 'No stone'); ?>"></div>
                    <div class="jl-adm-field"><label>Gender / Style</label>
                        <div style="display:flex;gap:6px;">
                            <select name="gender_key">
                                <option value="her" <?php selected($edit_dto['gender_key'] ?? 'her', 'her'); ?>>Her</option>
                                <option value="him" <?php selected($edit_dto['gender_key'] ?? '', 'him'); ?>>Him</option>
                                <option value="her him" <?php selected($edit_dto['gender_key'] ?? '', 'her him'); ?>>Unisex</option>
                            </select>
                            <select name="style_tag">
                                <?php foreach (['elegant', 'minimalist', 'vintage'] as $st) : ?>
                                    <option value="<?php echo esc_attr($st); ?>" <?php selected($edit_dto['style_tag'] ?? 'elegant', $st); ?>><?php echo esc_html(ucfirst($st)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="jl-adm-field"><label>Availability &amp; Stock</label>
                        <div style="display:flex;gap:6px;align-items:center;">
                            <select name="stock_status">
                                <option value="instock" <?php selected($edit_dto['stock_status'] ?? 'instock', 'instock'); ?>>In Stock</option>
                                <option value="outofstock" <?php selected($edit_dto['stock_status'] ?? '', 'outofstock'); ?>>Out of Stock</option>
                                <option value="onbackorder" <?php selected($edit_dto['stock_status'] ?? '', 'onbackorder'); ?>>On Order</option>
                            </select>
                            <label style="white-space:nowrap;font-weight:500;"><input type="checkbox" name="manage_stock" value="1" <?php checked(!empty($edit_dto['manage_stock'])); ?>> Track Qty</label>
                            <input type="number" name="stock_quantity" min="0" style="width:72px;" value="<?php echo esc_attr($edit_dto['stock_quantity'] ?? 10); ?>" title="Stock Quantity">
                        </div>
                    </div>
                </div>

                <div class="jl-adm-grid2" style="margin-top:10px;">
                    <div class="jl-adm-field"><label>Short Description (EN)</label><textarea name="short_en" rows="2"><?php echo esc_textarea($edit_dto['short_en'] ?? ''); ?></textarea></div>
                    <div class="jl-adm-field"><label>Full Description (EN)</label><textarea name="desc_en" rows="2"><?php echo esc_textarea($edit_dto['desc_en'] ?? ''); ?></textarea></div>
                    <div class="jl-adm-field">
                        <label>Primary Product Image (Upload or Pick from Media Library)</label>
                        <input type="file" name="primary_image_file" accept="image/*" class="jl-file-preview-input" data-preview="#jlProdPrimaryPreview">
                        <div style="display:flex;gap:6px;margin-top:6px;">
                            <input type="number" id="jlProdImgId" name="image_attachment_id" value="<?php echo esc_attr($edit_dto['image_attachment_id'] ?? 0); ?>" placeholder="Attachment ID">
                            <button type="button" class="button jl-media-pick-btn" data-target-id="#jlProdImgId" data-preview="#jlProdPrimaryPreview">Media Library</button>
                        </div>
                        <img id="jlProdPrimaryPreview" class="jl-adm-preview <?php echo !empty($edit_dto['image_url']) ? 'has-src' : ''; ?>" src="<?php echo esc_url($edit_dto['image_url'] ?? ''); ?>" alt="Preview">
                    </div>
                    <div class="jl-adm-field">
                        <label>Product Gallery Images (Upload Multiple with Live Preview)</label>
                        <input type="file" name="gallery_files[]" accept="image/*" multiple class="jl-file-preview-input" data-preview="#jlProdGalleryPreview">
                        <div id="jlProdGalleryPreview" class="jl-adm-gallery-strip"></div>
                        <div style="margin-top:8px;">
                            <label>Sort Order</label>
                            <input type="number" name="sort_order" value="<?php echo esc_attr($edit_dto['sort_order'] ?? 500); ?>" style="max-width:120px;">
                        </div>
                    </div>
                </div>

                <p style="margin-top:14px;">
                    <button type="submit" class="button button-primary"><?php echo $edit_dto ? 'Update Product' : 'Create Product'; ?></button>
                    <?php if ($edit_dto) : ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-products')); ?>" class="button">Cancel Edit</a>
                    <?php endif; ?>
                </p>
            </form>

            <?php if ($edit_dto && (!empty($edit_dto['image_attachment_id']) || !empty($edit_dto['gallery_images']))) : ?>
                <hr>
                <h3>Current Product Images (Delete / Detach)</h3>
                <div class="jl-adm-gallery-strip">
                    <?php if (!empty($edit_dto['image_attachment_id'])) : ?>
                        <div class="jl-adm-gallery-item">
                            <img src="<?php echo esc_url($edit_dto['image_url']); ?>" alt="Primary">
                            <small style="display:block;margin:3px 0;">Primary</small>
                            <form method="post" onsubmit="return confirm('Remove primary product image?');">
                                <?php wp_nonce_field('jl_product_crud'); ?>
                                <input type="hidden" name="jl_product_action" value="remove_primary_image">
                                <input type="hidden" name="product_id" value="<?php echo (int) $edit_dto['id']; ?>">
                                <button type="submit" class="button button-small">Remove</button>
                            </form>
                        </div>
                    <?php endif; ?>
                    <?php foreach ((array) $edit_dto['gallery_images'] as $gi) : ?>
                        <div class="jl-adm-gallery-item">
                            <img src="<?php echo esc_url($gi['url']); ?>" alt="Gallery">
                            <small style="display:block;margin:3px 0;">Gallery #<?php echo (int) $gi['id']; ?></small>
                            <form method="post" onsubmit="return confirm('Remove gallery image?');">
                                <?php wp_nonce_field('jl_product_crud'); ?>
                                <input type="hidden" name="jl_product_action" value="remove_gallery_image">
                                <input type="hidden" name="product_id" value="<?php echo (int) $edit_dto['id']; ?>">
                                <input type="hidden" name="attachment_id" value="<?php echo (int) $gi['id']; ?>">
                                <button type="submit" class="button button-small">Remove</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="jl-adm-card">
            <form method="get" class="jl-adm-toolbar">
                <input type="hidden" name="page" value="aurum-products">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search SKU, name, stone...">
                <select name="cat">
                    <option value="">All Categories</option>
                    <?php foreach ($cats as $c) : ?>
                        <option value="<?php echo esc_attr($c['slug']); ?>" <?php selected($filter_cat, $c['slug']); ?>><?php echo esc_html($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="proba">
                    <option value="">All Hallmarks</option>
                    <option value="585" <?php selected($filter_proba, '585'); ?>>585</option>
                    <option value="750" <?php selected($filter_proba, '750'); ?>>750</option>
                </select>
                <select name="stock">
                    <option value="">All Availability</option>
                    <option value="instock" <?php selected($filter_stock, 'instock'); ?>>In Stock</option>
                    <option value="outofstock" <?php selected($filter_stock, 'outofstock'); ?>>Out of Stock</option>
                </select>
                <select name="sort">
                    <option value="recommended" <?php selected($sort, 'recommended'); ?>>Sort: Recommended</option>
                    <option value="price-asc" <?php selected($sort, 'price-asc'); ?>>Price: Low → High</option>
                    <option value="price-desc" <?php selected($sort, 'price-desc'); ?>>Price: High → Low</option>
                    <option value="newest" <?php selected($sort, 'newest'); ?>>Newest</option>
                </select>
                <button type="submit" class="button">Filter</button>
                <span style="margin-left:auto;color:#646970;">Showing <?php echo count($listing['items']); ?> of <?php echo (int) $listing['total']; ?> products</span>
            </form>

            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Image</th><th>SKU</th><th>Name</th><th>Category</th><th>Specs</th><th>Price (USD)</th><th>Stock</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($listing['items'] as $item) : ?>
                        <tr>
                            <td><?php if ($item['image_url']) : ?><img class="jl-adm-thumb" src="<?php echo esc_url($item['image_url']); ?>" alt=""><?php endif; ?></td>
                            <td><code><?php echo esc_html($item['sku']); ?></code></td>
                            <td><strong><?php echo esc_html($item['name_en']); ?></strong><?php if (!empty($item['gallery_ids'])) : ?> <small>(+<?php echo count($item['gallery_ids']); ?> gallery)</small><?php endif; ?></td>
                            <td><?php echo esc_html($item['category_slug']); ?></td>
                            <td><?php echo esc_html($item['proba'] . ' • ' . $item['weight_grams'] . 'g • ' . $item['material_label']); ?></td>
                            <td>$<?php echo esc_html(number_format((float) $item['price_uzs'], 2)); ?></td>
                            <td>
                                <span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($item['stock_status']); ?>"><?php echo esc_html($item['stock_status']); ?></span>
                                <?php if (!empty($item['manage_stock'])) : ?><br><small>Qty: <?php echo (int) $item['stock_quantity']; ?></small><?php endif; ?>
                            </td>
                            <td>
                                <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aurum-products&edit=' . (int) $item['id'])); ?>">Edit</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Delete product permanently?');">
                                    <?php wp_nonce_field('jl_product_crud'); ?>
                                    <input type="hidden" name="jl_product_action" value="delete">
                                    <input type="hidden" name="product_id" value="<?php echo (int) $item['id']; ?>">
                                    <button type="submit" class="button button-small">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php jl_admin_render_pagination('aurum-products', $paged, $listing['total_pages'], ['cat' => $filter_cat, 'proba' => $filter_proba, 'stock' => $filter_stock, 's' => $search, 'sort' => $sort]); ?>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 3. CATEGORIES MANAGER (CRUD + PRODUCT ASSIGNMENT PER CATEGORY)
 * ============================================================================ */
function jl_admin_page_categories() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_cat_action']) && check_admin_referer('jl_cat_crud')) {
        $act = sanitize_key($_POST['jl_cat_action']);
        if ($act === 'assign_products') {
            $res = jl_assign_products_to_category((int) ($_POST['term_id'] ?? 0), $_POST['product_ids'] ?? []);
            $notice = is_wp_error($res) ? $res->get_error_message() : ('Updated category membership (' . (int) $res['assigned_count'] . ' products assigned).');
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'toggle_visibility') {
            $res    = jl_toggle_category_visibility((int) ($_POST['term_id'] ?? 0));
            $notice = is_wp_error($res) ? $res->get_error_message() : ($res['is_visible'] ? 'Category is now visible on storefront.' : 'Category hidden from storefront navigation.');
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'delete') {
            $res    = jl_delete_category_record((int) ($_POST['term_id'] ?? 0));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'Category deleted.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } else {
            $input = wp_unslash($_POST);
            if (!empty($_FILES['hero_image_file']['name'])) {
                $up = jl_media_handle_form_upload('hero_image_file', ['usage_type' => 'hero', 'title' => ($input['name'] ?? 'Category') . ' Hero']);
                if (is_wp_error($up)) {
                    $notice = $up->get_error_message();
                    $type   = 'error';
                } else {
                    $input['hero_image']   = $up['file_url'];
                    $input['thumbnail_id'] = (int) $up['attachment_id'];
                }
            }
            if ($type !== 'error') {
                $res    = jl_save_category_record($input, (int) ($_POST['term_id'] ?? 0));
                $notice = is_wp_error($res) ? $res->get_error_message() : 'Category saved to database.';
                $type   = is_wp_error($res) ? 'error' : 'success';
            }
        }
    }

    $cats        = jl_get_db_categories(true);
    $edit_id     = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
    $manage_cat  = isset($_GET['manage_products']) ? (int) $_GET['manage_products'] : 0;
    $edit_cat    = null;
    $managed_obj = null;
    foreach ($cats as $c) {
        if ($c['id'] === $edit_id) $edit_cat = $c;
        if ($c['id'] === $manage_cat) $managed_obj = $c;
    }

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Categories &amp; Category Product Assignment (DB CRUD)</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <?php if ($managed_obj) :
            $all_prods = jl_query_products(['page' => 1, 'per_page' => 100])['items'];
            $in_cat_ids = array_map('intval', (array) get_posts([
                'post_type'      => 'product',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'tax_query'      => [['taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => [$managed_obj['id']]]],
            ]));
        ?>
            <div class="jl-adm-card">
                <h2>Manage Products in Category: <?php echo esc_html($managed_obj['name']); ?> (<?php echo count($in_cat_ids); ?> assigned)</h2>
                <form method="post">
                    <?php wp_nonce_field('jl_cat_crud'); ?>
                    <input type="hidden" name="jl_cat_action" value="assign_products">
                    <input type="hidden" name="term_id" value="<?php echo (int) $managed_obj['id']; ?>">
                    <div class="jl-adm-checklist">
                        <?php foreach ($all_prods as $p) : ?>
                            <label>
                                <input type="checkbox" name="product_ids[]" value="<?php echo (int) $p['id']; ?>" <?php checked(in_array((int) $p['id'], $in_cat_ids, true)); ?>>
                                <span><code><?php echo esc_html($p['sku']); ?></code> <?php echo esc_html($p['name_en']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p style="margin-top:12px;">
                        <button type="submit" class="button button-primary">Save Category Products</button>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-categories')); ?>" class="button">Done</a>
                    </p>
                </form>
            </div>
        <?php endif; ?>

        <div class="jl-adm-card">
            <h2><?php echo $edit_cat ? 'Edit Category: ' . esc_html($edit_cat['name']) : 'Add Category'; ?></h2>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('jl_cat_crud'); ?>
                <input type="hidden" name="jl_cat_action" value="save">
                <input type="hidden" name="term_id" value="<?php echo $edit_cat ? (int) $edit_cat['id'] : 0; ?>">
                <div class="jl-adm-grid3">
                    <div class="jl-adm-field"><label>Name *</label><input type="text" name="name" required value="<?php echo esc_attr($edit_cat['name'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Slug *</label><input type="text" name="slug" required value="<?php echo esc_attr($edit_cat['slug'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Sort Order &amp; Visibility</label>
                        <div style="display:flex;gap:10px;align-items:center;">
                            <input type="number" name="sort_order" value="<?php echo esc_attr($edit_cat['sort_order'] ?? 10); ?>" style="width:90px;">
                            <label><input type="checkbox" name="is_visible" value="1" <?php checked(!isset($edit_cat['is_visible']) || !empty($edit_cat['is_visible'])); ?>> Visible on Storefront</label>
                        </div>
                    </div>
                </div>
                <div class="jl-adm-grid2" style="margin-top:10px;">
                    <div class="jl-adm-field"><label>Hero Description</label><textarea name="description" rows="2"><?php echo esc_textarea($edit_cat['description'] ?? ''); ?></textarea></div>
                    <div class="jl-adm-field">
                        <label>Hero Banner Image (Upload or URL)</label>
                        <input type="file" name="hero_image_file" accept="image/*" class="jl-file-preview-input" data-preview="#jlCatHeroPreview">
                        <div style="display:flex;gap:6px;margin-top:6px;">
                            <input type="url" id="jlCatHeroImg" name="hero_image" value="<?php echo esc_attr($edit_cat['hero_image'] ?? ''); ?>">
                            <button type="button" class="button jl-media-pick-btn" data-target-url="#jlCatHeroImg" data-preview="#jlCatHeroPreview">Media</button>
                        </div>
                        <img id="jlCatHeroPreview" class="jl-adm-preview <?php echo !empty($edit_cat['hero_image']) ? 'has-src' : ''; ?>" src="<?php echo esc_url($edit_cat['hero_image'] ?? ''); ?>" alt="Hero Preview">
                    </div>
                </div>
                <p style="margin-top:12px;"><button type="submit" class="button button-primary">Save Category</button></p>
            </form>
        </div>

        <div class="jl-adm-card">
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Hero</th><th>Name</th><th>Slug</th><th>Products</th><th>Visibility</th><th>Sort</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($cats as $c) :
                        $vis = !isset($c['is_visible']) || !empty($c['is_visible']);
                    ?>
                        <tr>
                            <td><?php if ($c['hero_image']) : ?><img class="jl-adm-thumb" src="<?php echo esc_url($c['hero_image']); ?>" alt=""><?php endif; ?></td>
                            <td><strong><?php echo esc_html($c['name']); ?></strong></td>
                            <td><code><?php echo esc_html($c['slug']); ?></code></td>
                            <td><?php echo (int) $c['count']; ?></td>
                            <td><span class="jl-adm-badge jl-adm-badge--<?php echo $vis ? 'active' : 'inactive'; ?>"><?php echo $vis ? 'Visible' : 'Hidden'; ?></span></td>
                            <td><?php echo (int) $c['sort_order']; ?></td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field('jl_cat_crud'); ?>
                                    <input type="hidden" name="jl_cat_action" value="toggle_visibility">
                                    <input type="hidden" name="term_id" value="<?php echo (int) $c['id']; ?>">
                                    <button type="submit" class="button button-small"><?php echo $vis ? 'Hide' : 'Show'; ?></button>
                                </form>
                                <a class="button button-small button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aurum-categories&manage_products=' . (int) $c['id'])); ?>">Manage Products</a>
                                <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aurum-categories&edit=' . (int) $c['id'])); ?>">Edit</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Delete category?');">
                                    <?php wp_nonce_field('jl_cat_crud'); ?>
                                    <input type="hidden" name="jl_cat_action" value="delete">
                                    <input type="hidden" name="term_id" value="<?php echo (int) $c['id']; ?>">
                                    <button type="submit" class="button button-small">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
    <?php
}


/* ============================================================================
 * 4. SECTIONS, BANNERS & WEBSITE VISIBILITY CONTROLS
 * ============================================================================ */
function jl_admin_page_sections() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_vis_save']) && check_admin_referer('jl_sec_vis')) {
        jl_save_section_visibility_settings(wp_unslash($_POST));
        $notice = 'Storefront section visibility updated live.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_sec_action']) && check_admin_referer('jl_sec_crud')) {
        $act = sanitize_key($_POST['jl_sec_action']);
        if ($act === 'delete') {
            $res    = jl_delete_section_record((int) ($_POST['id'] ?? 0));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'Section deleted.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'toggle') {
            global $wpdb;
            $id  = (int) ($_POST['id'] ?? 0);
            $cur = (int) $wpdb->get_var($wpdb->prepare('SELECT is_active FROM ' . jl_db_table('sections') . ' WHERE id = %d', $id));
            $wpdb->update(jl_db_table('sections'), ['is_active' => $cur ? 0 : 1, 'updated_at' => current_time('mysql')], ['id' => $id]);
            delete_transient('jl_editorial_showcase_v1');
            $notice = $cur ? 'Section hidden from storefront.' : 'Section activated on storefront.';
        } else {
            $input = wp_unslash($_POST);
            if (!empty($_FILES['section_image_file']['name'])) {
                $up = jl_upload_media_asset($_FILES['section_image_file'], ['usage_type' => 'banner', 'title' => $input['title'] ?? 'Banner']);
                if (is_wp_error($up)) {
                    $notice = $up->get_error_message();
                    $type   = 'error';
                } else {
                    $input['image_url']           = $up['file_url'];
                    $input['image_attachment_id'] = (int) $up['attachment_id'];
                }
            }
            if ($type !== 'error') {
                $res    = jl_save_section_record($input, (int) ($_POST['id'] ?? 0));
                $notice = is_wp_error($res) ? $res->get_error_message() : 'Section saved to database.';
                $type   = is_wp_error($res) ? 'error' : 'success';
            }
        }
    }

    $vis        = jl_get_section_visibility_settings();
    $filter_key = sanitize_key($_GET['key'] ?? '');
    $sections   = jl_get_sections(['section_key' => $filter_key, 'active_only' => false]);
    $edit_id    = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
    $edit_sec   = null;
    foreach ($sections as $s) {
        if ((int) $s['id'] === $edit_id) $edit_sec = $s;
    }

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Sections, Banners &amp; Visibility Controls (DB CRUD)</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <div class="jl-adm-card">
            <h2>Storefront Section Visibility (Show / Hide Without Code Changes)</h2>
            <form method="post">
                <?php wp_nonce_field('jl_sec_vis'); ?>
                <input type="hidden" name="jl_vis_save" value="1">
                <div class="jl-adm-toggle-grid">
                    <?php
                    $labels = [
                        'story_section'       => 'Story Cards ("Enter the World")',
                        'collections_section' => 'Our Top Collections Showcase',
                        'inspired_section'    => 'Get Inspired Carousel',
                        'stores_section'      => 'AURUM Boutiques Split Banner',
                        'trust_section'       => 'Trust & Guarantee 4-Grid',
                        'category_heroes'     => 'Category Burgundy Hero Banners',
                        'category_rotators'   => 'Category Mid-Grid Rotator Slides',
                    ];
                    foreach ($labels as $k => $lbl) : ?>
                        <label class="jl-adm-toggle-item">
                            <input type="checkbox" name="<?php echo esc_attr($k); ?>" value="1" <?php checked(!empty($vis[$k])); ?>>
                            <span><?php echo esc_html($lbl); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p style="margin-top:12px;"><button type="submit" class="button button-primary">Save Visibility Settings</button></p>
            </form>
        </div>

        <div class="jl-adm-card">
            <h2><?php echo $edit_sec ? 'Edit Section #' . (int) $edit_sec['id'] : 'Add New Section / Banner / Slide'; ?></h2>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('jl_sec_crud'); ?>
                <input type="hidden" name="jl_sec_action" value="save">
                <input type="hidden" name="id" value="<?php echo $edit_sec ? (int) $edit_sec['id'] : 0; ?>">
                <div class="jl-adm-grid3">
                    <div class="jl-adm-field"><label>Section Type *</label>
                        <select name="section_key">
                            <?php foreach (['story_card', 'featured_collection', 'category_hero', 'category_rotator', 'promo_banner'] as $k) : ?>
                                <option value="<?php echo esc_attr($k); ?>" <?php selected($edit_sec['section_key'] ?? 'story_card', $k); ?>><?php echo esc_html($k); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="jl-adm-field"><label>Slug *</label><input type="text" name="slug" required value="<?php echo esc_attr($edit_sec['slug'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Category Slug</label><input type="text" name="category_slug" value="<?php echo esc_attr($edit_sec['category_slug'] ?? ''); ?>" placeholder="watches, rings..."></div>
                    <div class="jl-adm-field"><label>Eyebrow</label><input type="text" name="eyebrow" value="<?php echo esc_attr($edit_sec['eyebrow'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Title *</label><input type="text" name="title" required value="<?php echo esc_attr($edit_sec['title'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Subtitle</label><input type="text" name="subtitle" value="<?php echo esc_attr($edit_sec['subtitle'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>CTA Label</label><input type="text" name="cta_label" value="<?php echo esc_attr($edit_sec['cta_label'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>CTA URL</label><input type="text" name="cta_url" value="<?php echo esc_attr($edit_sec['cta_url'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Linked Product ID</label><input type="number" name="linked_product_id" value="<?php echo esc_attr($edit_sec['linked_product_id'] ?? 0); ?>"></div>
                    <div class="jl-adm-field">
                        <label>Banner Image (Upload with Preview or URL)</label>
                        <input type="file" name="section_image_file" accept="image/*" class="jl-file-preview-input" data-preview="#jlSecImgPreview">
                        <div style="display:flex;gap:6px;margin-top:6px;">
                            <input type="url" id="jlSecImgUrl" name="image_url" value="<?php echo esc_attr($edit_sec['image_url'] ?? ''); ?>">
                            <button type="button" class="button jl-media-pick-btn" data-target-url="#jlSecImgUrl" data-preview="#jlSecImgPreview">Media</button>
                        </div>
                        <img id="jlSecImgPreview" class="jl-adm-preview <?php echo !empty($edit_sec['image_url']) ? 'has-src' : ''; ?>" src="<?php echo esc_url($edit_sec['image_url'] ?? ''); ?>" alt="Banner Preview">
                    </div>
                    <div class="jl-adm-field"><label>Image Fit / Position</label>
                        <div style="display:flex;gap:6px;">
                            <select name="image_fit">
                                <option value="cover" <?php selected($edit_sec['image_fit'] ?? 'cover', 'cover'); ?>>cover</option>
                                <option value="contain" <?php selected($edit_sec['image_fit'] ?? '', 'contain'); ?>>contain</option>
                            </select>
                            <input type="text" name="image_position" value="<?php echo esc_attr($edit_sec['image_position'] ?? 'center center'); ?>">
                        </div>
                    </div>
                    <div class="jl-adm-field"><label>Sort Order &amp; Active</label>
                        <div style="display:flex;gap:10px;align-items:center;">
                            <input type="number" name="sort_order" value="<?php echo esc_attr($edit_sec['sort_order'] ?? 1); ?>" style="width:90px;">
                            <label><input type="checkbox" name="is_active" value="1" <?php checked(!isset($edit_sec['is_active']) || (int) $edit_sec['is_active'] === 1); ?>> Visible</label>
                        </div>
                    </div>
                </div>
                <p style="margin-top:12px;"><button type="submit" class="button button-primary">Save Section</button></p>
            </form>
        </div>

        <div class="jl-adm-card">
            <form method="get" class="jl-adm-toolbar">
                <input type="hidden" name="page" value="aurum-sections">
                <select name="key">
                    <option value="">All Section Types</option>
                    <?php foreach (['story_card', 'featured_collection', 'category_hero', 'category_rotator', 'promo_banner'] as $k) : ?>
                        <option value="<?php echo esc_attr($k); ?>" <?php selected($filter_key, $k); ?>><?php echo esc_html($k); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button">Filter</button>
            </form>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Img</th><th>Type</th><th>Slug</th><th>Category</th><th>Title</th><th>Sort</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($sections as $s) : ?>
                        <tr>
                            <td><?php if ($s['image_url']) : ?><img class="jl-adm-thumb" src="<?php echo esc_url($s['image_url']); ?>" alt=""><?php endif; ?></td>
                            <td><code><?php echo esc_html($s['section_key']); ?></code></td>
                            <td><?php echo esc_html($s['slug']); ?></td>
                            <td><?php echo esc_html($s['category_slug']); ?></td>
                            <td><strong><?php echo esc_html($s['title']); ?></strong></td>
                            <td><?php echo (int) $s['sort_order']; ?></td>
                            <td><span class="jl-adm-badge jl-adm-badge--<?php echo $s['is_active'] ? 'active' : 'inactive'; ?>"><?php echo $s['is_active'] ? 'Visible' : 'Hidden'; ?></span></td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field('jl_sec_crud'); ?>
                                    <input type="hidden" name="jl_sec_action" value="toggle">
                                    <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                                    <button type="submit" class="button button-small"><?php echo $s['is_active'] ? 'Hide' : 'Show'; ?></button>
                                </form>
                                <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aurum-sections&edit=' . (int) $s['id'])); ?>">Edit</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Delete section?');">
                                    <?php wp_nonce_field('jl_sec_crud'); ?>
                                    <input type="hidden" name="jl_sec_action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                                    <button type="submit" class="button button-small">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
    <?php
}


/* ============================================================================
 * 5. COMPLETE IMAGE & MEDIA MANAGEMENT SYSTEM (Filesystem + DB Metadata)
 * ============================================================================ */
function jl_admin_page_media() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_media_action']) && check_admin_referer('jl_media_crud')) {
        $act = sanitize_key($_POST['jl_media_action']);
        if ($act === 'upload') {
            $res    = jl_upload_media_asset($_FILES['image_file'] ?? [], wp_unslash($_POST));
            $notice = is_wp_error($res) ? $res->get_error_message() : ('Image uploaded to file storage and registered (#' . (int) $res['id'] . ').');
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'replace') {
            $res    = jl_replace_media_asset((int) ($_POST['asset_id'] ?? 0), $_FILES['replace_file'] ?? [], wp_unslash($_POST));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'Image replaced on disk and updated across all linked products/sections.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'update_meta') {
            $res    = jl_update_media_asset_meta((int) ($_POST['asset_id'] ?? 0), wp_unslash($_POST));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'Image metadata updated.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'delete') {
            $res    = jl_delete_media_asset((int) ($_POST['asset_id'] ?? 0));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'Image deleted from disk and detached from linked records.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'site_slot') {
            $slot = sanitize_key($_POST['slot'] ?? '');
            $url  = esc_url_raw($_POST['slot_url'] ?? '');
            if (!empty($_FILES['slot_file']['name'])) {
                $up = jl_upload_media_asset($_FILES['slot_file'], ['usage_type' => 'banner', 'title' => 'Site Slot: ' . $slot]);
                if (is_wp_error($up)) {
                    $notice = $up->get_error_message();
                    $type   = 'error';
                } else {
                    $url = $up['file_url'];
                }
            }
            if ($type !== 'error' && $slot !== '') {
                jl_set_site_image($slot, $url);
                $notice = 'Website image slot "' . $slot . '" updated.';
            }
        } elseif ($act === 'sync') {
            jl_sync_existing_media_to_assets();
            $notice = 'Synced all product images into media asset database.';
        }
    }

    $usage   = sanitize_key($_GET['usage_type'] ?? '');
    $search  = sanitize_text_field($_GET['s'] ?? '');
    $paged   = max(1, (int) ($_GET['paged'] ?? 1));
    $listing = jl_query_media_assets(['usage_type' => $usage, 'search' => $search, 'page' => $paged, 'per_page' => 20]);
    $prods   = jl_query_products(['page' => 1, 'per_page' => 100])['items'];

    $editorial   = get_stylesheet_directory_uri() . '/assets/images/editorial/';
    $store_img   = jl_get_site_image('store_interior_banner', $editorial . 'store-interior.jpg');
    $cat_fb_img  = jl_get_site_image('category_fallback_hero', $editorial . 'category-model-burgundy.jpg');

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Image &amp; Media Management System (Filesystem Storage + DB Metadata)</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <div class="jl-adm-grid2">
            <div class="jl-adm-card">
                <h2>Upload New Image (with Live Preview)</h2>
                <form method="post" enctype="multipart/form-data">
                    <?php wp_nonce_field('jl_media_crud'); ?>
                    <input type="hidden" name="jl_media_action" value="upload">
                    <div class="jl-adm-grid2">
                        <div class="jl-adm-field"><label>Image File (JPG/PNG/WEBP/GIF, max 8MB) *</label><input type="file" name="image_file" accept="image/*" required class="jl-file-preview-input" data-preview="#jlNewUploadPreview"></div>
                        <div class="jl-adm-field"><label>Usage Category</label>
                            <select name="usage_type">
                                <option value="product">Product Primary Image</option>
                                <option value="gallery">Product Gallery Image</option>
                                <option value="banner">Promotional Banner</option>
                                <option value="hero">Category Hero</option>
                                <option value="section">Editorial Section</option>
                                <option value="general" selected>General Website Image</option>
                            </select>
                        </div>
                        <div class="jl-adm-field"><label>Title</label><input type="text" name="title" placeholder="e.g. Diamond Ring Front View"></div>
                        <div class="jl-adm-field"><label>Alt Text (SEO / Accessibility)</label><input type="text" name="alt_text" placeholder="Descriptive alt text"></div>
                        <div class="jl-adm-field"><label>Assign to Product (Optional)</label>
                            <input type="hidden" name="entity_type" value="product">
                            <select name="entity_id">
                                <option value="0">— Do not attach —</option>
                                <?php foreach ($prods as $p) : ?>
                                    <option value="<?php echo (int) $p['id']; ?>"><?php echo esc_html($p['sku'] . ' — ' . $p['name_en']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="jl-adm-field"><label>Live Preview Before Saving</label><img id="jlNewUploadPreview" class="jl-adm-preview" alt="Preview"></div>
                    </div>
                    <p style="margin-top:12px;"><button type="submit" class="button button-primary">Upload &amp; Save Image</button></p>
                </form>
            </div>

            <div class="jl-adm-card">
                <h2>Website Global Banner Slots</h2>
                <form method="post" enctype="multipart/form-data" style="margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #e5e7eb;">
                    <?php wp_nonce_field('jl_media_crud'); ?>
                    <input type="hidden" name="jl_media_action" value="site_slot">
                    <input type="hidden" name="slot" value="store_interior_banner">
                    <label style="font-weight:600;display:block;margin-bottom:4px;">Boutiques Split-Banner Image (Homepage)</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <img id="jlSlotStorePrev" class="jl-adm-thumb" src="<?php echo esc_url($store_img); ?>" alt="">
                        <div style="flex:1;">
                            <input type="file" name="slot_file" accept="image/*" class="jl-file-preview-input" data-preview="#jlSlotStorePrev">
                            <input type="url" name="slot_url" value="<?php echo esc_url($store_img); ?>" style="width:100%;margin-top:4px;">
                        </div>
                        <button type="submit" class="button button-primary">Update</button>
                    </div>
                </form>
                <form method="post" enctype="multipart/form-data">
                    <?php wp_nonce_field('jl_media_crud'); ?>
                    <input type="hidden" name="jl_media_action" value="site_slot">
                    <input type="hidden" name="slot" value="category_fallback_hero">
                    <label style="font-weight:600;display:block;margin-bottom:4px;">Default Category Hero Fallback Image</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <img id="jlSlotCatPrev" class="jl-adm-thumb" src="<?php echo esc_url($cat_fb_img); ?>" alt="">
                        <div style="flex:1;">
                            <input type="file" name="slot_file" accept="image/*" class="jl-file-preview-input" data-preview="#jlSlotCatPrev">
                            <input type="url" name="slot_url" value="<?php echo esc_url($cat_fb_img); ?>" style="width:100%;margin-top:4px;">
                        </div>
                        <button type="submit" class="button button-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="jl-adm-card">
            <div class="jl-adm-toolbar">
                <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;">
                    <input type="hidden" name="page" value="aurum-media">
                    <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search filename, title, alt...">
                    <select name="usage_type">
                        <option value="">All Usage Types</option>
                        <?php foreach (['product', 'gallery', 'banner', 'hero', 'section', 'general'] as $u) : ?>
                            <option value="<?php echo esc_attr($u); ?>" <?php selected($usage, $u); ?>><?php echo esc_html(ucfirst($u)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="button">Filter</button>
                </form>
                <form method="post" style="margin-left:auto;">
                    <?php wp_nonce_field('jl_media_crud'); ?>
                    <button type="submit" name="jl_media_action" value="sync" class="button">Sync Existing WP Media</button>
                </form>
            </div>

            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Preview</th><th>Title &amp; Metadata</th><th>Usage</th><th>Storage Path / URL</th><th>Replace Image</th><th>Delete</th></tr></thead>
                <tbody>
                    <?php foreach ($listing['items'] as $a) : ?>
                        <tr>
                            <td><a href="<?php echo esc_url($a['file_url']); ?>" target="_blank"><img id="jlMedPrev<?php echo (int) $a['id']; ?>" class="jl-adm-thumb" src="<?php echo esc_url($a['file_url']); ?>" alt=""></a></td>
                            <td>
                                <form method="post" style="display:flex;gap:4px;flex-wrap:wrap;align-items:center;">
                                    <?php wp_nonce_field('jl_media_crud'); ?>
                                    <input type="hidden" name="jl_media_action" value="update_meta">
                                    <input type="hidden" name="asset_id" value="<?php echo (int) $a['id']; ?>">
                                    <input type="text" name="title" value="<?php echo esc_attr($a['title']); ?>" style="width:160px;" title="Title">
                                    <input type="text" name="alt_text" value="<?php echo esc_attr($a['alt_text']); ?>" style="width:140px;" placeholder="Alt text">
                                    <button type="submit" class="button button-small">Save</button>
                                </form>
                                <small><?php echo esc_html($a['mime_type'] . ' • ' . $a['width'] . '×' . $a['height'] . ' • ' . round(((int) $a['file_size']) / 1024, 1) . ' KB'); ?></small>
                            </td>
                            <td><code><?php echo esc_html($a['usage_type']); ?></code><?php if ($a['entity_id']) : ?><br><small><?php echo esc_html($a['entity_type'] . ' #' . $a['entity_id']); ?></small><?php endif; ?></td>
                            <td><code style="font-size:11px;"><?php echo esc_html($a['file_path'] ?: $a['file_name']); ?></code><br><small>Att #<?php echo (int) $a['attachment_id']; ?></small></td>
                            <td>
                                <form method="post" enctype="multipart/form-data" style="display:flex;gap:4px;align-items:center;">
                                    <?php wp_nonce_field('jl_media_crud'); ?>
                                    <input type="hidden" name="jl_media_action" value="replace">
                                    <input type="hidden" name="asset_id" value="<?php echo (int) $a['id']; ?>">
                                    <input type="file" name="replace_file" accept="image/*" required style="width:170px;" class="jl-file-preview-input" data-preview="#jlMedPrev<?php echo (int) $a['id']; ?>">
                                    <button type="submit" class="button button-small">Replace</button>
                                </form>
                            </td>
                            <td>
                                <form method="post" onsubmit="return confirm('Delete image from disk and detach from all products/sections?');">
                                    <?php wp_nonce_field('jl_media_crud'); ?>
                                    <input type="hidden" name="jl_media_action" value="delete">
                                    <input type="hidden" name="asset_id" value="<?php echo (int) $a['id']; ?>">
                                    <button type="submit" class="button button-small">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php jl_admin_render_pagination('aurum-media', $paged, $listing['total_pages'], ['usage_type' => $usage, 's' => $search]); ?>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 6. BOUTIQUES / SALONS MANAGER (CRUD)
 * ============================================================================ */
function jl_admin_page_boutiques() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_boutique_action']) && check_admin_referer('jl_boutique_crud')) {
        $act = sanitize_key($_POST['jl_boutique_action']);
        $res = $act === 'delete'
            ? jl_delete_boutique_record((int) ($_POST['id'] ?? 0))
            : jl_save_boutique_record(wp_unslash($_POST), (int) ($_POST['id'] ?? 0));
        $notice = is_wp_error($res) ? $res->get_error_message() : ($act === 'delete' ? 'Boutique deleted.' : 'Boutique saved.');
        $type   = is_wp_error($res) ? 'error' : 'success';
    }

    $boutiques = jl_get_boutiques(false);
    $edit_id   = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
    $edit_b    = null;
    foreach ($boutiques as $b) {
        if ((int) $b['id'] === $edit_id) $edit_b = $b;
    }

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Boutiques &amp; Salons (DB CRUD)</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <div class="jl-adm-card">
            <h2><?php echo $edit_b ? 'Edit Boutique' : 'Add Boutique'; ?></h2>
            <form method="post">
                <?php wp_nonce_field('jl_boutique_crud'); ?>
                <input type="hidden" name="jl_boutique_action" value="save">
                <input type="hidden" name="id" value="<?php echo $edit_b ? (int) $edit_b['id'] : 0; ?>">
                <div class="jl-adm-grid3">
                    <div class="jl-adm-field"><label>Name *</label><input type="text" name="name" required value="<?php echo esc_attr($edit_b['name'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Slug</label><input type="text" name="slug" value="<?php echo esc_attr($edit_b['slug'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Badge</label><input type="text" name="badge" value="<?php echo esc_attr($edit_b['badge'] ?? 'Flagship Boutique'); ?>"></div>
                    <div class="jl-adm-field"><label>Address *</label><input type="text" name="address" required value="<?php echo esc_attr($edit_b['address'] ?? ''); ?>"></div>
                    <div class="jl-adm-field"><label>Hours</label><input type="text" name="working_hours" value="<?php echo esc_attr($edit_b['working_hours'] ?? 'Daily, 09:00 – 20:00'); ?>"></div>
                    <div class="jl-adm-field"><label>Phone</label><input type="text" name="phone" value="<?php echo esc_attr($edit_b['phone'] ?? '+998 71 205 22 22'); ?>"></div>
                    <div class="jl-adm-field"><label>Email</label><input type="email" name="email" value="<?php echo esc_attr($edit_b['email'] ?? 'info@aurum.uz'); ?>"></div>
                    <div class="jl-adm-field"><label>Sort Order</label><input type="number" name="sort_order" value="<?php echo esc_attr($edit_b['sort_order'] ?? 1); ?>"></div>
                    <div class="jl-adm-field"><label>Status</label><label><input type="checkbox" name="is_active" value="1" <?php checked(!isset($edit_b['is_active']) || (int) $edit_b['is_active'] === 1); ?>> Active on Storefront</label></div>
                </div>
                <p style="margin-top:12px;"><button type="submit" class="button button-primary">Save Boutique</button></p>
            </form>
        </div>

        <div class="jl-adm-card">
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Name</th><th>Badge</th><th>Address</th><th>Phone / Email</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($boutiques as $b) : ?>
                        <tr>
                            <td><strong><?php echo esc_html($b['name']); ?></strong></td>
                            <td><?php echo esc_html($b['badge']); ?></td>
                            <td><?php echo esc_html($b['address']); ?></td>
                            <td><?php echo esc_html($b['phone'] . ' • ' . $b['email']); ?></td>
                            <td><span class="jl-adm-badge jl-adm-badge--<?php echo $b['is_active'] ? 'active' : 'inactive'; ?>"><?php echo $b['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
                            <td>
                                <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aurum-boutiques&edit=' . (int) $b['id'])); ?>">Edit</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Delete boutique?');">
                                    <?php wp_nonce_field('jl_boutique_crud'); ?>
                                    <input type="hidden" name="jl_boutique_action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                                    <button type="submit" class="button button-small">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
    <?php
}


/* ============================================================================
 * 7. CUSTOMER INQUIRIES & FORM SUBMISSIONS
 * ============================================================================ */
function jl_admin_page_inquiries() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_inq_action']) && check_admin_referer('jl_inq_crud')) {
        $act    = sanitize_key($_POST['jl_inq_action']);
        $id     = (int) ($_POST['id'] ?? 0);
        $res    = $act === 'delete' ? jl_delete_inquiry_record($id) : jl_update_inquiry_record($id, wp_unslash($_POST));
        $notice = is_wp_error($res) ? $res->get_error_message() : ($act === 'delete' ? 'Inquiry deleted.' : "Inquiry #{$id} updated.");
        $type   = is_wp_error($res) ? 'error' : 'success';
    }

    $ftype   = sanitize_key($_GET['form_type'] ?? '');
    $status  = sanitize_key($_GET['status'] ?? '');
    $search  = sanitize_text_field($_GET['s'] ?? '');
    $paged   = max(1, (int) ($_GET['paged'] ?? 1));
    $listing = jl_query_inquiries(['form_type' => $ftype, 'status' => $status, 'search' => $search, 'page' => $paged, 'per_page' => 20]);

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Customer Inquiries &amp; Form Submissions (DB)</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <div class="jl-adm-card">
            <form method="get" class="jl-adm-toolbar">
                <input type="hidden" name="page" value="aurum-inquiries">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search name, phone, email...">
                <select name="form_type">
                    <option value="">All Form Types</option>
                    <?php foreach (['contact', 'concierge', 'buyback', 'consultation'] as $ft) : ?>
                        <option value="<?php echo esc_attr($ft); ?>" <?php selected($ftype, $ft); ?>><?php echo esc_html(ucfirst($ft)); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status">
                    <option value="">All Statuses</option>
                    <?php foreach (['new', 'in_progress', 'resolved', 'archived'] as $st) : ?>
                        <option value="<?php echo esc_attr($st); ?>" <?php selected($status, $st); ?>><?php echo esc_html($st); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button">Filter</button>
                <span style="margin-left:auto;color:#646970;">Total: <?php echo (int) $listing['total']; ?></span>
            </form>

            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>#</th><th>Type</th><th>Customer</th><th>Details</th><th>Status &amp; Notes</th><th>Date</th><th>Delete</th></tr></thead>
                <tbody>
                    <?php if (empty($listing['items'])) : ?>
                        <tr><td colspan="7">No form submissions recorded yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($listing['items'] as $row) : ?>
                        <tr>
                            <td>#<?php echo (int) $row['id']; ?></td>
                            <td><code><?php echo esc_html($row['form_type']); ?></code></td>
                            <td><strong><?php echo esc_html($row['full_name']); ?></strong><br><?php echo esc_html($row['phone']); ?><br><small><?php echo esc_html($row['email']); ?></small></td>
                            <td>
                                <?php if (!empty($row['subject'])) : ?><strong><?php echo esc_html($row['subject']); ?></strong><br><?php endif; ?>
                                <?php if ((float) $row['weight_grams'] > 0) : ?><div><strong>Gold:</strong> <?php echo esc_html($row['proba'] . ' • ' . $row['weight_grams'] . 'g • Est: $' . number_format((float) $row['estimated_uzs'], 2) . ' USD'); ?></div><?php endif; ?>
                                <div><?php echo esc_html($row['message']); ?></div>
                            </td>
                            <td>
                                <form method="post" style="display:flex;flex-direction:column;gap:5px;">
                                    <?php wp_nonce_field('jl_inq_crud'); ?>
                                    <input type="hidden" name="jl_inq_action" value="update">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <select name="status">
                                        <?php foreach (['new', 'in_progress', 'resolved', 'archived'] as $st) : ?>
                                            <option value="<?php echo esc_attr($st); ?>" <?php selected($row['status'], $st); ?>><?php echo esc_html($st); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="admin_notes" value="<?php echo esc_attr($row['admin_notes']); ?>" placeholder="Internal note...">
                                    <button type="submit" class="button button-small button-primary">Save</button>
                                </form>
                            </td>
                            <td><small><?php echo esc_html($row['created_at']); ?></small></td>
                            <td>
                                <form method="post" onsubmit="return confirm('Delete inquiry?');">
                                    <?php wp_nonce_field('jl_inq_crud'); ?>
                                    <input type="hidden" name="jl_inq_action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button type="submit" class="button button-small">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php jl_admin_render_pagination('aurum-inquiries', $paged, $listing['total_pages'], ['form_type' => $ftype, 'status' => $status, 's' => $search]); ?>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 8. NATIVE WOOCOMMERCE PAYMENT MANAGEMENT & FINANCIAL ANALYTICS (HPOS-SAFE)
 * ============================================================================ */
function jl_admin_page_payments() {
    if (!current_user_can('manage_options')) return;
    $notice  = '';
    $type    = 'success';
    $svc     = class_exists('\Aurum\Core\WooCommerce\PaymentAnalyticsService') ? \Aurum\Core\WooCommerce\PaymentAnalyticsService::instance() : null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_pay_action']) && check_admin_referer('jl_pay_crud')) {
        $act = sanitize_key($_POST['jl_pay_action']);
        if ($act === 'verify' && $svc) {
            $res    = $svc->verify_order_payment((int) ($_POST['id'] ?? 0), sanitize_text_field($_POST['note'] ?? 'Verified from Admin Dashboard'));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'WooCommerce order payment verified and logged.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'status_update' && $svc) {
            $res    = $svc->update_order_payment_status((int) ($_POST['id'] ?? 0), sanitize_key($_POST['new_status'] ?? ''), sanitize_text_field($_POST['note'] ?? ''));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'WooCommerce order & payment status updated securely.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'create_wc_order' && function_exists('wc_create_order')) {
            $amt   = (float) ($_POST['amount_uzs'] ?? 0);
            $cname = sanitize_text_field($_POST['customer_name'] ?? 'Boutique Client');
            $phone = sanitize_text_field($_POST['customer_phone'] ?? '');
            $prov  = sanitize_key($_POST['provider'] ?? 'cod');
            $st    = sanitize_key($_POST['status'] ?? 'pending');
            if ($amt <= 0) {
                $notice = 'Payment amount must be greater than 0.';
                $type   = 'error';
            } else {
                $order = wc_create_order();
                $fee   = new WC_Order_Item_Fee();
                $fee->set_name('AURUM Boutique Sale — ' . $cname);
                $fee->set_total($amt);
                $order->add_item($fee);
                $order->set_billing_first_name($cname);
                $order->set_billing_phone($phone);
                $order->set_payment_method($prov);
                $order->set_payment_method_title(strtoupper($prov));
                $order->set_currency('USD');
                $order->calculate_totals();
                $tx_ref = 'AUR-WC-' . gmdate('YmdHis') . '-' . $order->get_id();
                $order->set_transaction_id($tx_ref);
                $order->update_meta_data('_jl_tx_ref', $tx_ref);
                if ($st === 'paid') {
                    $order->payment_complete($tx_ref);
                    $order->update_meta_data('_jl_payment_verified', '1');
                    $order->update_meta_data('_jl_verified_at', current_time('mysql'));
                    $order->save();
                } else {
                    $order->update_status(in_array($st, ['pending', 'failed', 'cancelled', 'refunded'], true) ? $st : 'pending');
                }
                if (class_exists('\Aurum\Core\Cache\CacheManager')) {
                    \Aurum\Core\Cache\CacheManager::forget('wc_financial_analytics_v2');
                    \Aurum\Core\Cache\CacheManager::invalidate_finance();
                }
                $notice = 'Native WooCommerce Order #' . $order->get_id() . ' created (TX: ' . $tx_ref . ').';
            }
        }
    }

    $status    = sanitize_key($_GET['status'] ?? '');
    $provider  = sanitize_key($_GET['provider'] ?? '');
    $search    = sanitize_text_field($_GET['s'] ?? '');
    $date_from = sanitize_text_field($_GET['date_from'] ?? '');
    $date_to   = sanitize_text_field($_GET['date_to'] ?? '');
    $paged     = max(1, (int) ($_GET['paged'] ?? 1));
    $view_id   = isset($_GET['view']) ? (int) $_GET['view'] : 0;

    $filters   = ['status' => $status, 'provider' => $provider, 'search' => $search, 'date_from' => $date_from, 'date_to' => $date_to];
    $analytics = $svc ? $svc->get_financial_analytics(['date_from' => $date_from, 'date_to' => $date_to]) : jl_get_financial_analytics(['date_from' => $date_from, 'date_to' => $date_to]);
    $list      = $svc ? $svc->query_payments(array_merge($filters, ['page' => $paged, 'per_page' => 20])) : jl_query_payments(array_merge($filters, ['page' => $paged, 'per_page' => 20]));
    $details   = ($view_id > 0 && $svc) ? $svc->get_payment_details($view_id) : null;
    if (is_wp_error($details)) $details = null;

    $export_base = [
        'action'    => 'jl_export_financial_report',
        'source'    => 'wc',
        'status'    => $status,
        'provider'  => $provider,
        's'         => $search,
        'date_from' => $date_from,
        'date_to'   => $date_to,
    ];
    $csv_url     = wp_nonce_url(add_query_arg(array_merge($export_base, ['format' => 'csv']), admin_url('admin-post.php')), 'jl_export_financial');
    $excel_url   = wp_nonce_url(add_query_arg(array_merge($export_base, ['format' => 'excel']), admin_url('admin-post.php')), 'jl_export_financial');
    $pdf_url     = wp_nonce_url(add_query_arg(array_merge($export_base, ['format' => 'pdf']), admin_url('admin-post.php')), 'jl_export_financial');
    $transitions = jl_allowed_payment_transitions();

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
            <h1 style="margin-bottom:0;">WooCommerce Payment Management &amp; Financial Analytics (Native HPOS CRUD)</h1>
            <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-store-auth-discount&tab=stripe')); ?>" class="button button-primary">Configure Stripe Card Payments</a>
        </div>
        <?php jl_admin_notice($notice, $type); ?>

        <!-- Payment Count KPIs -->
        <div class="jl-adm-kpi-grid">
            <div class="jl-adm-kpi jl-adm-kpi--slate">
                <div class="jl-adm-kpi-label">Total Payments</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $analytics['total_payments']; ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) $analytics['verified_payments']; ?> backend-verified</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--green">
                <div class="jl-adm-kpi-label">Successful Payments</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $analytics['successful_payments']; ?></div>
                <div class="jl-adm-kpi-sub">Counted in net revenue</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--amber">
                <div class="jl-adm-kpi-label">Pending Payments</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $analytics['pending_payments']; ?></div>
                <div class="jl-adm-kpi-sub">$<?php echo esc_html(number_format((float) $analytics['pending_amount_uzs'], 2)); ?> USD awaiting</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--red">
                <div class="jl-adm-kpi-label">Failed Payments</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $analytics['failed_payments']; ?></div>
                <div class="jl-adm-kpi-sub">Excluded from revenue</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--red">
                <div class="jl-adm-kpi-label">Refunded &amp; Cancelled</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $analytics['refunded_payments']; ?> / <?php echo (int) $analytics['cancelled_payments']; ?></div>
                <div class="jl-adm-kpi-sub">Refunded: $<?php echo esc_html(number_format((float) $analytics['refunded_amount_uzs'], 2)); ?> USD</div>
            </div>
        </div>

        <!-- Revenue Analytics KPIs (STRICTLY PAID NET OF REFUNDS) -->
        <div class="jl-adm-kpi-grid">
            <div class="jl-adm-kpi jl-adm-kpi--green">
                <div class="jl-adm-kpi-label">Total Revenue</div>
                <div class="jl-adm-kpi-val">$<?php echo esc_html(number_format((float) $analytics['total_revenue_usd'], 2)); ?></div>
                <div class="jl-adm-kpi-sub">USD (paid net of refunds)</div>
            </div>
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Daily Revenue (Today)</div>
                <div class="jl-adm-kpi-val">$<?php echo esc_html(number_format((float) $analytics['daily_revenue_usd'], 2)); ?></div>
                <div class="jl-adm-kpi-sub">USD</div>
            </div>
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Weekly Revenue (7 Days)</div>
                <div class="jl-adm-kpi-val">$<?php echo esc_html(number_format((float) $analytics['weekly_revenue_usd'], 2)); ?></div>
                <div class="jl-adm-kpi-sub">USD</div>
            </div>
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Monthly Revenue</div>
                <div class="jl-adm-kpi-val">$<?php echo esc_html(number_format((float) $analytics['monthly_revenue_usd'], 2)); ?></div>
                <div class="jl-adm-kpi-sub">USD</div>
            </div>
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Yearly Revenue</div>
                <div class="jl-adm-kpi-val">$<?php echo esc_html(number_format((float) $analytics['yearly_revenue_usd'], 2)); ?></div>
                <div class="jl-adm-kpi-sub">USD</div>
            </div>
        </div>

        <!-- Daily Trend + Method Breakdown -->
        <div class="jl-adm-grid2">
            <div class="jl-adm-card">
                <h2>14-Day Paid Revenue Trend (WooCommerce Orders)</h2>
                <?php
                $max_day = 1.0;
                foreach ($analytics['daily_trend_14d'] as $d) {
                    if ($d['total_uzs'] > $max_day) $max_day = $d['total_uzs'];
                }
                ?>
                <div class="jl-adm-bars">
                    <?php foreach ($analytics['daily_trend_14d'] as $d) :
                        $pct = $d['total_uzs'] > 0 ? max(6, round(($d['total_uzs'] / $max_day) * 100)) : 2;
                    ?>
                        <div class="jl-adm-bar-col" title="<?php echo esc_attr($d['date'] . ': $' . number_format((float) $d['total_uzs'], 2) . ' USD (' . $d['tx_count'] . ' paid)'); ?>">
                            <div class="jl-adm-bar-fill" style="height:<?php echo (int) $pct; ?>%;<?php echo $d['total_uzs'] <= 0 ? 'background:#e2e8f0;' : ''; ?>"></div>
                            <span class="jl-adm-bar-lbl"><?php echo esc_html(substr($d['date'], 5)); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="jl-adm-card">
                <h2>Paid Revenue by Payment Method &amp; Webhook Security</h2>
                <div class="jl-adm-table-wrap">
                <table class="widefat striped">
                    <thead><tr><th>Payment Method</th><th>Paid Orders</th><th>Net Revenue (USD)</th></tr></thead>
                    <tbody>
                        <?php if (empty($analytics['revenue_by_provider'])) : ?>
                            <tr><td colspan="3">No paid WooCommerce orders yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($analytics['revenue_by_provider'] as $prov) : ?>
                            <tr>
                                <td><strong><?php echo esc_html($prov['provider_title'] ?? strtoupper($prov['provider'])); ?></strong></td>
                                <td><?php echo (int) $prov['tx_count']; ?></td>
                                <td>$<?php echo esc_html(number_format((float) $prov['total_uzs'], 2)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <p style="margin-top:12px;font-size:12px;color:#475569;">
                    <strong>Verified Gateway Webhook:</strong> <code>POST <?php echo esc_html(rest_url('aurum/v1/webhooks/payment')); ?></code><br>
                    Requires <code>X-Aurum-Signature: sha256=&lt;hmac&gt;</code> header. Unsigned or frontend-submitted payment statuses are strictly rejected (HTTP 403).
                </p>
            </div>
        </div>

        <!-- Payment & Order Details Panel -->
        <?php if ($details) :
            $p   = $details['payment'];
            $ord = $details['order'];
            $allowed_next = $transitions[$p['status']] ?? [];
        ?>
            <div class="jl-adm-card" style="border-left:4px solid #1e40af;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <h2>Order #<?php echo esc_html($ord['order_number']); ?> — Payment Details (<code><?php echo esc_html($p['transaction_ref']); ?></code>)</h2>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-payments')); ?>" class="button">Close</a>
                </div>
                <div class="jl-adm-grid3" style="margin-top:10px;">
                    <div>
                        <p><strong>Customer:</strong> <?php echo esc_html($p['customer_name']); ?></p>
                        <p><strong>Phone:</strong> <?php echo esc_html($p['customer_phone'] ?: '—'); ?></p>
                        <p><strong>Email:</strong> <?php echo esc_html($p['customer_email'] ?: '—'); ?></p>
                    </div>
                    <div>
                        <p><strong>Gross:</strong> $<?php echo esc_html(number_format((float) $p['amount_uzs'], 2)); ?> USD</p>
                        <p><strong>Refunded:</strong> $<?php echo esc_html(number_format((float) $p['refunded_uzs'], 2)); ?> USD • <strong>Net:</strong> $<?php echo esc_html(number_format((float) $p['net_revenue_uzs'], 2)); ?> USD</p>
                        <p><strong>Method:</strong> <?php echo esc_html($p['provider_title']); ?> • <span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($p['status']); ?>"><?php echo esc_html($p['status']); ?></span> <?php if (!empty($p['is_verified'])) : ?><span class="jl-adm-badge jl-adm-badge--verified">Verified</span><?php endif; ?></p>
                    </div>
                    <div>
                        <p><strong>WooCommerce Order:</strong> <a href="<?php echo esc_url($ord['edit_url']); ?>">Edit Order #<?php echo esc_html($ord['order_number']); ?> (<?php echo esc_html($ord['status']); ?>)</a></p>
                        <p><strong>Created:</strong> <?php echo esc_html($p['created_at']); ?></p>
                        <p><strong>Paid At:</strong> <?php echo esc_html($p['paid_at'] ?: '—'); ?></p>
                    </div>
                </div>

                <?php if (!empty($ord['items'])) : ?>
                    <h3>Order Items</h3>
                    <ul>
                        <?php foreach ($ord['items'] as $oi) : ?>
                            <li><?php echo esc_html($oi['name'] . ' × ' . $oi['quantity'] . ' — $' . number_format((float) $oi['total'], 2) . ' USD'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <div style="display:flex;gap:12px;flex-wrap:wrap;margin:14px 0;">
                    <?php if (empty($p['is_verified']) && !in_array($p['status'], ['failed', 'cancelled'], true)) : ?>
                        <form method="post">
                            <?php wp_nonce_field('jl_pay_crud'); ?>
                            <input type="hidden" name="jl_pay_action" value="verify">
                            <input type="hidden" name="id" value="<?php echo (int) $p['order_id']; ?>">
                            <button type="submit" class="button button-primary">Verify Payment on Backend</button>
                        </form>
                    <?php endif; ?>
                    <?php if (!empty($allowed_next)) : ?>
                        <form method="post" style="display:flex;gap:6px;align-items:center;">
                            <?php wp_nonce_field('jl_pay_crud'); ?>
                            <input type="hidden" name="jl_pay_action" value="status_update">
                            <input type="hidden" name="id" value="<?php echo (int) $p['order_id']; ?>">
                            <select name="new_status">
                                <?php foreach ($allowed_next as $ns) : ?>
                                    <option value="<?php echo esc_attr($ns); ?>">Transition → <?php echo esc_html(strtoupper($ns)); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="note" placeholder="Audit note..." style="width:220px;">
                            <button type="submit" class="button">Update WooCommerce Status</button>
                        </form>
                    <?php endif; ?>
                </div>

                <h3>Order &amp; Transaction History</h3>
                <div class="jl-adm-table-wrap">
                <table class="widefat striped">
                    <thead><tr><th>Time</th><th>Source</th><th>Note</th></tr></thead>
                    <tbody>
                        <?php if (empty($details['events'])) : ?>
                            <tr><td colspan="3">No order notes recorded yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($details['events'] as $ev) : ?>
                            <tr>
                                <td><small><?php echo esc_html($ev['created_at']); ?></small></td>
                                <td><code><?php echo esc_html($ev['event_type']); ?></code></td>
                                <td><?php echo esc_html($ev['note']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Record Boutique Sale Directly as Native WooCommerce Order -->
        <div class="jl-adm-card">
            <h2>Record Boutique Sale (Creates Native WooCommerce Order)</h2>
            <form method="post">
                <?php wp_nonce_field('jl_pay_crud'); ?>
                <input type="hidden" name="jl_pay_action" value="create_wc_order">
                <div class="jl-adm-grid3">
                    <div class="jl-adm-field"><label>Customer Name *</label><input type="text" name="customer_name" required></div>
                    <div class="jl-adm-field"><label>Phone</label><input type="text" name="customer_phone"></div>
                    <div class="jl-adm-field"><label>Amount (USD) *</label><input type="number" name="amount_uzs" required min="1" step="0.01" placeholder="1200"></div>
                    <div class="jl-adm-field"><label>Payment Method</label>
                        <select name="provider">
                            <?php foreach (['stripe', 'bank_card', 'cash_boutique', 'cod', 'payme', 'click', 'uzum'] as $pr) : ?>
                                <option value="<?php echo esc_attr($pr); ?>"><?php echo esc_html(strtoupper($pr)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="jl-adm-field"><label>Initial Status</label>
                        <select name="status">
                            <?php foreach (['pending', 'paid', 'failed', 'cancelled'] as $st) : ?>
                                <option value="<?php echo esc_attr($st); ?>"><?php echo esc_html(strtoupper($st)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <p style="margin-top:12px;"><button type="submit" class="button button-primary">Create WooCommerce Order &amp; Payment</button></p>
            </form>
        </div>

        <!-- Payment History, Search (Customer / Order ID / TX ID), Filters & CSV/Excel/PDF Export -->
        <div class="jl-adm-card">
            <div class="jl-adm-toolbar">
                <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <input type="hidden" name="page" value="aurum-payments">
                    <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Customer, Order #, or TX ID...">
                    <select name="status">
                        <option value="">All Statuses</option>
                        <?php foreach (['paid', 'pending', 'failed', 'refunded', 'cancelled'] as $st) : ?>
                            <option value="<?php echo esc_attr($st); ?>" <?php selected($status, $st); ?>><?php echo esc_html(ucfirst($st)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="provider">
                        <option value="">All Methods</option>
                        <?php foreach (['payme', 'click', 'uzum', 'bank_card', 'cash_boutique', 'cod'] as $pr) : ?>
                            <option value="<?php echo esc_attr($pr); ?>" <?php selected($provider, $pr); ?>><?php echo esc_html(strtoupper($pr)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>" title="From date">
                    <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>" title="To date">
                    <button type="submit" class="button">Filter</button>
                </form>
                <div style="margin-left:auto;display:flex;gap:6px;flex-wrap:wrap;">
                    <a href="<?php echo esc_url($csv_url); ?>" class="button">Export CSV</a>
                    <a href="<?php echo esc_url($excel_url); ?>" class="button button-primary">Export Excel (.xls)</a>
                    <a href="<?php echo esc_url($pdf_url); ?>" class="button">Export PDF</a>
                </div>
            </div>

            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Order</th><th>Transaction ID</th><th>Customer</th><th>Method</th><th>Gross / Net Revenue</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
                <tbody>
                    <?php if (empty($list['items'])) : ?>
                        <tr><td colspan="8">No WooCommerce payment transactions match the current filter.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($list['items'] as $r) : ?>
                        <tr>
                            <td><a href="<?php echo esc_url($r['edit_url']); ?>"><strong>#<?php echo esc_html($r['order_number']); ?></strong></a></td>
                            <td><code><?php echo esc_html($r['transaction_ref']); ?></code><?php if (!empty($r['is_verified'])) : ?><br><span class="jl-adm-badge jl-adm-badge--verified">Verified</span><?php endif; ?></td>
                            <td><strong><?php echo esc_html($r['customer_name']); ?></strong><br><small><?php echo esc_html($r['customer_phone'] ?: $r['customer_email']); ?></small></td>
                            <td><?php echo esc_html($r['provider_title']); ?></td>
                            <td>$<?php echo esc_html(number_format((float) $r['amount_uzs'], 2)); ?> USD<br><small>Net: $<?php echo esc_html(number_format((float) $r['net_revenue_uzs'], 2)); ?></small></td>
                            <td><span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($r['status']); ?>"><?php echo esc_html($r['status']); ?></span></td>
                            <td><small><?php echo esc_html($r['created_at']); ?></small></td>
                            <td><a class="button button-small button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aurum-payments&view=' . (int) $r['order_id'])); ?>">Details</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php jl_admin_render_pagination('aurum-payments', $paged, $list['total_pages'], ['status' => $status, 'provider' => $provider, 's' => $search, 'date_from' => $date_from, 'date_to' => $date_to]); ?>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 8.5 WOOCOMMERCE ORDERS MANAGER (NATIVE WC CRUD — SOFT-ARCHIVE ONLY)
 * ============================================================================ */
function jl_admin_page_orders() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';
    $svc    = class_exists('\Aurum\Core\Users\UserOrderService') ? \Aurum\Core\Users\UserOrderService::instance() : null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_ord_action']) && check_admin_referer('jl_ord_crud') && $svc) {
        $act = sanitize_key($_POST['jl_ord_action']);
        $oid = (int) ($_POST['order_id'] ?? 0);
        if ($act === 'update_status') {
            $res    = $svc->update_order_status($oid, sanitize_key($_POST['wc_status'] ?? ''), sanitize_text_field($_POST['note'] ?? ''));
            $notice = is_wp_error($res) ? $res->get_error_message() : "Order #{$oid} status updated.";
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'archive') {
            $res    = $svc->archive_order($oid, sanitize_text_field($_POST['reason'] ?? 'Archived from Orders Manager'));
            $notice = is_wp_error($res) ? $res->get_error_message() : "Order #{$oid} soft-archived (financial record preserved).";
            $type   = is_wp_error($res) ? 'error' : 'success';
        }
    }

    $status    = sanitize_key($_GET['status'] ?? '');
    $search    = sanitize_text_field($_GET['s'] ?? '');
    $date_from = sanitize_text_field($_GET['date_from'] ?? '');
    $date_to   = sanitize_text_field($_GET['date_to'] ?? '');
    $paged     = max(1, (int) ($_GET['paged'] ?? 1));
    $view_id   = isset($_GET['view']) ? (int) $_GET['view'] : 0;

    $list    = $svc ? $svc->list_orders(['status' => $status, 'search' => $search, 'date_from' => $date_from, 'date_to' => $date_to, 'page' => $paged, 'per_page' => 20]) : ['items' => [], 'total' => 0, 'total_pages' => 1];
    $details = ($view_id > 0 && $svc) ? $svc->get_order_details($view_id) : null;
    if (is_wp_error($details)) $details = null;

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>WooCommerce Order Management (HPOS-Safe • Financial History Protected)</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <?php if ($details) :
            $p   = $details['payment'];
            $ord = $details['order'];
        ?>
            <div class="jl-adm-card" style="border-left:4px solid #7A1626;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <h2>Order #<?php echo esc_html($ord['order_number']); ?> Details</h2>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-orders')); ?>" class="button">Close</a>
                </div>
                <div class="jl-adm-grid3" style="margin-top:10px;">
                    <div>
                        <p><strong>Customer:</strong> <?php echo esc_html($p['customer_name']); ?></p>
                        <p><strong>Phone / Email:</strong> <?php echo esc_html($p['customer_phone'] . ' • ' . $p['customer_email']); ?></p>
                        <?php if ($p['user_id'] > 0) : ?>
                            <p><a href="<?php echo esc_url(admin_url('admin.php?page=aurum-customers&profile=' . (int) $p['user_id'])); ?>">View Customer Profile →</a></p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <p><strong>Order Status:</strong> <code><?php echo esc_html($ord['status']); ?></code> (<span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($p['status']); ?>"><?php echo esc_html($p['status']); ?></span>)</p>
                        <p><strong>Payment Method:</strong> <?php echo esc_html($ord['payment_title']); ?> • <code><?php echo esc_html($p['transaction_ref']); ?></code></p>
                        <p><strong>Total:</strong> $<?php echo esc_html(number_format((float) $ord['total'], 2)); ?> USD • <strong>Refunded:</strong> $<?php echo esc_html(number_format((float) $ord['refunded'], 2)); ?> USD</p>
                    </div>
                    <div>
                        <p><a href="<?php echo esc_url($ord['edit_url']); ?>" class="button">Open in WooCommerce</a></p>
                        <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;">
                            <?php wp_nonce_field('jl_ord_crud'); ?>
                            <input type="hidden" name="jl_ord_action" value="update_status">
                            <input type="hidden" name="order_id" value="<?php echo (int) $ord['id']; ?>">
                            <select name="wc_status">
                                <?php foreach (['pending', 'on-hold', 'processing', 'completed', 'cancelled', 'refunded', 'failed'] as $ws) : ?>
                                    <option value="<?php echo esc_attr($ws); ?>" <?php selected($ord['status'], $ws); ?>><?php echo esc_html(ucfirst($ws)); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="note" placeholder="Status note..." style="width:160px;">
                            <button type="submit" class="button button-primary">Update Status</button>
                        </form>
                    </div>
                </div>
                <?php if (!empty($ord['items'])) : ?>
                    <h3>Order Items</h3>
                    <ul>
                        <?php foreach ($ord['items'] as $oi) : ?>
                            <li><?php echo esc_html($oi['name'] . ' × ' . $oi['quantity'] . ' — $' . number_format((float) $oi['total'], 2) . ' USD'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <form method="post" style="margin-top:10px;" onsubmit="return confirm('Soft-archive this order? Financial and audit history will remain preserved.');">
                    <?php wp_nonce_field('jl_ord_crud'); ?>
                    <input type="hidden" name="jl_ord_action" value="archive">
                    <input type="hidden" name="order_id" value="<?php echo (int) $ord['id']; ?>">
                    <button type="submit" class="button">Soft-Archive Order (Preserves Audit History)</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="jl-adm-card">
            <form method="get" class="jl-adm-toolbar">
                <input type="hidden" name="page" value="aurum-orders">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Order ID, customer, TX ref...">
                <select name="status">
                    <option value="">All Statuses</option>
                    <?php foreach (['paid', 'pending', 'failed', 'refunded', 'cancelled'] as $st) : ?>
                        <option value="<?php echo esc_attr($st); ?>" <?php selected($status, $st); ?>><?php echo esc_html(ucfirst($st)); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>">
                <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>">
                <button type="submit" class="button">Filter</button>
                <span style="margin-left:auto;color:#646970;">Total orders: <?php echo (int) $list['total']; ?></span>
            </form>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Order</th><th>Customer</th><th>Method</th><th>Total (USD)</th><th>WC Status</th><th>Payment</th><th>Date</th><th>Action</th></tr></thead>
                <tbody>
                    <?php if (empty($list['items'])) : ?>
                        <tr><td colspan="8">No WooCommerce orders match the filter.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($list['items'] as $o) : ?>
                        <tr>
                            <td><strong>#<?php echo esc_html($o['order_number']); ?></strong></td>
                            <td><?php echo esc_html($o['customer_name']); ?><br><small><?php echo esc_html($o['customer_phone'] ?: $o['customer_email']); ?></small></td>
                            <td><?php echo esc_html($o['provider_title']); ?></td>
                            <td>$<?php echo esc_html(number_format((float) $o['amount_uzs'], 2)); ?></td>
                            <td><code><?php echo esc_html($o['wc_status']); ?></code></td>
                            <td><span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($o['status']); ?>"><?php echo esc_html($o['status']); ?></span></td>
                            <td><small><?php echo esc_html($o['created_at']); ?></small></td>
                            <td><a class="button button-small button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aurum-orders&view=' . (int) $o['order_id'])); ?>">Manage</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php jl_admin_render_pagination('aurum-orders', $paged, $list['total_pages'], ['status' => $status, 's' => $search, 'date_from' => $date_from, 'date_to' => $date_to]); ?>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 9. COMPLETE WORDPRESS USER MANAGEMENT, AUTH & GOOGLE TRACKING, 10% DISCOUNT & CSV EXPORT
 * ============================================================================ */
add_action('admin_init', function () {
    if (!isset($_GET['page'], $_GET['jl_export_clients']) || $_GET['page'] !== 'aurum-customers' || $_GET['jl_export_clients'] !== '1') {
        return;
    }
    if (!current_user_can('manage_options') || !check_admin_referer('jl_export_clients_csv')) {
        wp_die('Unauthorized export request.');
    }
    $svc  = class_exists('\Aurum\Core\Users\UserOrderService') ? \Aurum\Core\Users\UserOrderService::instance() : null;
    $list = $svc ? $svc->list_users([
        'search'          => sanitize_text_field($_GET['s'] ?? ''),
        'role'            => sanitize_key($_GET['role'] ?? ''),
        'account_status'  => sanitize_key($_GET['account_status'] ?? ''),
        'auth_provider'   => sanitize_key($_GET['auth_provider'] ?? ''),
        'discount_status' => sanitize_key($_GET['discount_status'] ?? ''),
        'page'            => 1,
        'per_page'        => 1000,
    ]) : ['items' => []];

    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="aurum-clients-' . gmdate('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'First Name', 'Last Name', 'Email', 'Username', 'Phone', 'Role', 'Status', 'Auth Provider', 'Google Linked', '10% Coupon Code', 'Discount Status', 'Discount Order ID', 'Login Count', 'Last Login', 'Registration IP', 'Orders', 'Total Spent (USD)', 'Registered At']);
    $csv_safe = static function ($v) {
        $s = (string) $v;
        return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
    };
    foreach ($list['items'] as $u) {
        fputcsv($out, [
            (int) $u['id'],
            $csv_safe($u['first_name'] ?? ''),
            $csv_safe($u['last_name'] ?? ''),
            $csv_safe($u['email'] ?? ''),
            $csv_safe($u['username'] ?? ''),
            $csv_safe($u['phone'] ?? ''),
            $csv_safe($u['primary_role'] ?? ''),
            $csv_safe($u['account_status'] ?? 'active'),
            $csv_safe($u['auth_provider'] ?? 'email'),
            !empty($u['google_linked']) ? 'Yes' : 'No',
            $csv_safe($u['welcome_coupon_code'] ?? ''),
            $csv_safe($u['welcome_discount_status'] ?? 'none'),
            (int) ($u['welcome_discount_order_id'] ?? 0),
            (int) ($u['login_count'] ?? 0),
            $csv_safe($u['last_login_at'] ?? ''),
            $csv_safe($u['registration_ip'] ?? ''),
            (int) ($u['orders_count'] ?? 0),
            (float) ($u['total_spent'] ?? 0),
            $csv_safe($u['registered_at'] ?? ''),
        ]);
    }
    fclose($out);
    exit;
});

function jl_admin_page_customers() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';
    $svc    = class_exists('\Aurum\Core\Users\UserOrderService') ? \Aurum\Core\Users\UserOrderService::instance() : null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_user_action']) && check_admin_referer('jl_user_crud') && $svc) {
        $act = sanitize_key($_POST['jl_user_action']);
        if ($act === 'create') {
            $res    = $svc->create_user(wp_unslash($_POST));
            $notice = is_wp_error($res) ? $res->get_error_message() : ('User account #' . (int) $res['id'] . ' created securely.');
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'update') {
            $uid    = (int) ($_POST['user_id'] ?? 0);
            $res    = $svc->update_user($uid, wp_unslash($_POST));
            $notice = is_wp_error($res) ? $res->get_error_message() : "User #{$uid} updated.";
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'toggle_status') {
            $uid    = (int) ($_POST['user_id'] ?? 0);
            $next   = sanitize_key($_POST['account_status'] ?? 'active');
            $res    = $svc->update_user($uid, ['account_status' => $next]);
            $notice = is_wp_error($res) ? $res->get_error_message() : "User #{$uid} account marked {$next}.";
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'issue_welcome' && class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')) {
            $uid    = (int) ($_POST['user_id'] ?? 0);
            $res    = \Aurum\Core\Promotions\WelcomeDiscountService::instance()->issue_for_user($uid, '', true);
            $notice = !empty($res['code']) ? ("10% Welcome Discount code {$res['code']} issued for User #{$uid}.") : 'Unable to issue welcome discount for this user.';
            $type   = !empty($res['code']) ? 'success' : 'error';
        }
    }

    $search     = sanitize_text_field($_GET['s'] ?? '');
    $role_f     = sanitize_key($_GET['role'] ?? '');
    $acc_f      = sanitize_key($_GET['account_status'] ?? '');
    $prov_f     = sanitize_key($_GET['auth_provider'] ?? '');
    $disc_f     = sanitize_key($_GET['discount_status'] ?? '');
    $paged      = max(1, (int) ($_GET['paged'] ?? 1));
    $profile_id = isset($_GET['profile']) ? (int) $_GET['profile'] : 0;

    $list    = $svc ? $svc->list_users([
        'search'          => $search,
        'role'            => $role_f,
        'account_status'  => $acc_f,
        'auth_provider'   => $prov_f,
        'discount_status' => $disc_f,
        'page'            => $paged,
        'per_page'        => 20,
    ]) : jl_query_customers(['search' => $search, 'page' => $paged, 'per_page' => 20]);
    $stats   = $svc ? $svc->get_registration_stats() : ['total_clients' => 0, 'google_clients' => 0, 'email_clients' => 0, 'linked_both_clients' => 0, 'welcome_discounts' => ['issued_count' => 0, 'available_count' => 0, 'used_count' => 0, 'conversion_rate' => 0]];
    $wstats  = $stats['welcome_discounts'] ?? ['issued_count' => 0, 'available_count' => 0, 'used_count' => 0, 'conversion_rate' => 0];
    $profile = ($profile_id > 0 && $svc) ? $svc->get_user_profile($profile_id) : null;
    if (is_wp_error($profile)) $profile = null;
    $roles   = wp_roles()->get_names();

    $export_url = wp_nonce_url(add_query_arg([
        'page'              => 'aurum-customers',
        'jl_export_clients' => '1',
        's'                 => $search,
        'role'              => $role_f,
        'account_status'    => $acc_f,
        'auth_provider'     => $prov_f,
        'discount_status'   => $disc_f,
    ], admin_url('admin.php')), 'jl_export_clients_csv');

    jl_admin_render_styles();
    ?>    <div class="wrap jl-adm-wrap">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <h1 style="margin:0;">Users, Auth Tracking &amp; 10% Welcome Discounts</h1>
            <a href="<?php echo esc_url($export_url); ?>" class="button button-secondary">Export Filtered Users CSV</a>
        </div>
        <?php jl_admin_notice($notice, $type); ?>

        <!-- User Auth & Welcome Discount KPI Strip -->
        <div class="jl-adm-kpi-grid" style="margin-top:16px;">
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Total Clients</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $stats['total_clients']; ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) ($stats['active_clients'] ?? 0); ?> active • <?php echo (int) ($stats['registered_today'] ?? 0); ?> joined today</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--slate">
                <div class="jl-adm-kpi-label">Google OAuth Accounts</div>
                <div class="jl-adm-kpi-val"><?php echo (int) ($stats['google_clients'] ?? 0); ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) ($stats['linked_both_clients'] ?? 0); ?> linked Email + Google • <?php echo (int) ($stats['email_clients'] ?? 0); ?> Email-only</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--green">
                <div class="jl-adm-kpi-label">10% Coupons Issued</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $wstats['issued_count']; ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) $wstats['available_count']; ?> available right now</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--amber">
                <div class="jl-adm-kpi-label">10% Discounts Redeemed</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $wstats['used_count']; ?></div>
                <div class="jl-adm-kpi-sub"><?php echo esc_html((string) $wstats['conversion_rate']); ?>% welcome-to-order conversion</div>
            </div>
        </div>

        <?php if ($profile) :
            $u = $profile['user'];
        ?>
            <div class="jl-adm-card" style="border-left:4px solid #7A1626;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                    <div style="display:flex;align-items:center;gap:12px;">
                        <?php if (!empty($u['avatar_url'])) : ?>
                            <img src="<?php echo esc_url($u['avatar_url']); ?>" alt="" style="width:44px;height:44px;border-radius:50%;object-fit:cover;border:2px solid #C9A96E;" referrerpolicy="no-referrer">
                        <?php endif; ?>
                        <div>
                            <h2 style="margin:0;">User Profile: <?php echo esc_html($u['display_name']); ?> (<code>@<?php echo esc_html($u['username']); ?></code>)</h2>
                            <small style="color:#646970;">Registered via <code><?php echo esc_html($u['registered_via'] ?? 'wordpress'); ?></code> • Provider: <strong><?php echo esc_html(strtoupper($u['auth_provider'] ?? 'email')); ?></strong><?php if (!empty($u['google_sub_masked'])) : ?> • Google ID: <code><?php echo esc_html($u['google_sub_masked']); ?></code><?php endif; ?></small>
                        </div>
                    </div>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-customers')); ?>" class="button">Close Profile</a>
                </div>

                <!-- Security, Auth & 10% Welcome Discount Telemetry Strip -->
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:14px 0;padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
                    <div>
                        <small style="text-transform:uppercase;color:#64748b;font-weight:700;">Auth Method</small><br>
                        <strong><?php echo esc_html(ucfirst($u['auth_provider'] ?? 'email')); ?></strong> <?php echo !empty($u['google_linked']) ? '(Google Verified)' : '(Email / Password)'; ?>
                    </div>
                    <div>
                        <small style="text-transform:uppercase;color:#64748b;font-weight:700;">Login Activity</small><br>
                        <strong><?php echo (int) ($u['login_count'] ?? 0); ?> login(s)</strong> • Last: <?php echo esc_html(!empty($u['last_login_at']) ? substr((string) $u['last_login_at'], 0, 16) : 'Never'); ?>
                    </div>
                    <div>
                        <small style="text-transform:uppercase;color:#64748b;font-weight:700;">IP Telemetry</small><br>
                        Reg: <code><?php echo esc_html($u['registration_ip'] ?: '—'); ?></code> • Last: <code><?php echo esc_html($u['last_ip'] ?: '—'); ?></code>
                    </div>
                    <div>
                        <small style="text-transform:uppercase;color:#64748b;font-weight:700;">10% Welcome Privilege</small><br>
                        <?php if (!empty($u['welcome_coupon_code'])) : ?>
                            <code><?php echo esc_html($u['welcome_coupon_code']); ?></code>
                            <strong>(<?php echo esc_html(strtoupper($u['welcome_discount_status'] ?? 'available')); ?>)</strong>
                            <?php if (!empty($u['welcome_discount_order_id'])) : ?>
                                <br><a href="<?php echo esc_url(admin_url('admin.php?page=aurum-orders&view=' . (int) $u['welcome_discount_order_id'])); ?>">Order #<?php echo (int) $u['welcome_discount_order_id']; ?></a>
                            <?php endif; ?>
                        <?php else : ?>
                            <span style="color:#64748b;">Not issued</span>
                            <form method="post" style="display:inline;margin-left:6px;">
                                <?php wp_nonce_field('jl_user_crud'); ?>
                                <input type="hidden" name="jl_user_action" value="issue_welcome">
                                <input type="hidden" name="user_id" value="<?php echo (int) $u['id']; ?>">
                                <button type="submit" class="button button-small">Issue 10% Code</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <form method="post" style="margin-top:12px;">
                    <?php wp_nonce_field('jl_user_crud'); ?>
                    <input type="hidden" name="jl_user_action" value="update">
                    <input type="hidden" name="user_id" value="<?php echo (int) $u['id']; ?>">
                    <div class="jl-adm-grid3">
                        <div class="jl-adm-field"><label>Display Name</label><input type="text" name="display_name" value="<?php echo esc_attr($u['display_name']); ?>"></div>
                        <div class="jl-adm-field"><label>First Name</label><input type="text" name="first_name" value="<?php echo esc_attr($u['first_name']); ?>"></div>
                        <div class="jl-adm-field"><label>Last Name</label><input type="text" name="last_name" value="<?php echo esc_attr($u['last_name']); ?>"></div>
                        <div class="jl-adm-field"><label>Email *</label><input type="email" name="email" required value="<?php echo esc_attr($u['email']); ?>"></div>
                        <div class="jl-adm-field"><label>Phone</label><input type="text" name="phone" value="<?php echo esc_attr($u['phone']); ?>"></div>
                        <div class="jl-adm-field"><label>City</label><input type="text" name="city" value="<?php echo esc_attr($u['city']); ?>"></div>
                        <div class="jl-adm-field"><label>Address</label><input type="text" name="address" value="<?php echo esc_attr($u['address']); ?>"></div>
                        <div class="jl-adm-field"><label>Role (Authorized Only)</label>
                            <select name="role" <?php disabled(!current_user_can('promote_users')); ?>>
                                <?php foreach ($roles as $rk => $rlabel) : ?>
                                    <option value="<?php echo esc_attr($rk); ?>" <?php selected($u['primary_role'], $rk); ?>><?php echo esc_html($rlabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="jl-adm-field"><label>Account Status</label>
                            <select name="account_status">
                                <option value="active" <?php selected($u['account_status'], 'active'); ?>>Active</option>
                                <option value="deactivated" <?php selected($u['account_status'], 'deactivated'); ?>>Deactivated (Login Blocked)</option>
                            </select>
                        </div>
                    </div>
                    <p style="margin-top:12px;"><button type="submit" class="button button-primary">Save User Changes</button></p>
                </form>

                <div class="jl-adm-grid2" style="margin-top:16px;">
                    <div>
                        <h3>Customer Order &amp; Payment History (<?php echo count($profile['orders']); ?>)</h3>
                        <div class="jl-adm-table-wrap">
                        <table class="widefat striped">
                            <thead><tr><th>Order</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php if (empty($profile['orders'])) : ?><tr><td colspan="5">No orders placed yet.</td></tr><?php endif; ?>
                                <?php foreach ($profile['orders'] as $po) : ?>
                                    <tr>
                                        <td><a href="<?php echo esc_url(admin_url('admin.php?page=aurum-orders&view=' . (int) $po['order_id'])); ?>">#<?php echo esc_html($po['order_number']); ?></a></td>
                                        <td>$<?php echo esc_html(number_format((float) $po['amount_uzs'], 2)); ?></td>
                                        <td><?php echo esc_html($po['provider_title']); ?></td>
                                        <td><span class="jl-adm-badge jl-adm-badge--<?php echo esc_attr($po['status']); ?>"><?php echo esc_html($po['status']); ?></span></td>
                                        <td><small><?php echo esc_html(substr($po['created_at'], 0, 10)); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    </div>
                    <div>
                        <h3>Customer Activity &amp; Audit Trail</h3>
                        <div class="jl-adm-table-wrap">
                        <table class="widefat striped">
                            <thead><tr><th>Action</th><th>Details</th><th>Time</th></tr></thead>
                            <tbody>
                                <?php if (empty($profile['activity'])) : ?><tr><td colspan="3">No activity recorded yet.</td></tr><?php endif; ?>
                                <?php foreach (array_slice($profile['activity'], 0, 10) as $ac) : ?>
                                    <tr>
                                        <td><code><?php echo esc_html($ac['action']); ?></code></td>
                                        <td><?php echo esc_html($ac['message']); ?></td>
                                        <td><small><?php echo esc_html($ac['created_at']); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="jl-adm-card">
            <h2>Add New User Account (WP Secure Password Hashing)</h2>
            <form method="post">
                <?php wp_nonce_field('jl_user_crud'); ?>
                <input type="hidden" name="jl_user_action" value="create">
                <div class="jl-adm-grid3">
                    <div class="jl-adm-field"><label>Username *</label><input type="text" name="username" required></div>
                    <div class="jl-adm-field"><label>Email *</label><input type="email" name="email" required></div>
                    <div class="jl-adm-field"><label>Password (min 8 chars) *</label><input type="password" name="password" required minlength="8" autocomplete="new-password"></div>
                    <div class="jl-adm-field"><label>First Name</label><input type="text" name="first_name"></div>
                    <div class="jl-adm-field"><label>Last Name</label><input type="text" name="last_name"></div>
                    <div class="jl-adm-field"><label>Role</label>
                        <select name="role">
                            <?php foreach ($roles as $rk => $rlabel) : ?>
                                <option value="<?php echo esc_attr($rk); ?>" <?php selected('customer', $rk); ?>><?php echo esc_html($rlabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <p style="margin-top:12px;"><button type="submit" class="button button-primary">Create User</button></p>
            </form>
        </div>

        <div class="jl-adm-card">
            <form method="get" class="jl-adm-toolbar">
                <input type="hidden" name="page" value="aurum-customers">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search name, email, coupon, phone...">
                <select name="role">
                    <option value="">All Roles</option>
                    <?php foreach ($roles as $rk => $rlabel) : ?>
                        <option value="<?php echo esc_attr($rk); ?>" <?php selected($role_f, $rk); ?>><?php echo esc_html($rlabel); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="auth_provider">
                    <option value="">All Auth Methods</option>
                    <option value="email" <?php selected($prov_f, 'email'); ?>>Email / Password</option>
                    <option value="google" <?php selected($prov_f, 'google'); ?>>Google OAuth</option>
                    <option value="both" <?php selected($prov_f, 'both'); ?>>Email + Google Linked</option>
                </select>
                <select name="discount_status">
                    <option value="">All Welcome Discounts</option>
                    <option value="available" <?php selected($disc_f, 'available'); ?>>10% Available</option>
                    <option value="used" <?php selected($disc_f, 'used'); ?>>10% Redeemed</option>
                    <option value="expired" <?php selected($disc_f, 'expired'); ?>>Expired</option>
                    <option value="none" <?php selected($disc_f, 'none'); ?>>None</option>
                </select>
                <select name="account_status">
                    <option value="">All Statuses</option>
                    <option value="active" <?php selected($acc_f, 'active'); ?>>Active</option>
                    <option value="deactivated" <?php selected($acc_f, 'deactivated'); ?>>Deactivated</option>
                </select>
                <button type="submit" class="button">Filter</button>
                <span style="margin-left:auto;color:#646970;">Total users: <?php echo (int) $list['total']; ?></span>
            </form>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Client</th><th>Email &amp; Phone</th><th>Auth Method</th><th>10% Welcome Discount</th><th>Activity &amp; Status</th><th>Orders / Paid</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php if (empty($list['items'])) : ?>
                        <tr><td colspan="7">No users match the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($list['items'] as $u) :
                        $is_act   = ($u['account_status'] ?? 'active') === 'active';
                        $fullname = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: $u['display_name'];
                        $prov     = $u['auth_provider'] ?? 'email';
                        $wst      = $u['welcome_discount_status'] ?? 'none';
                        $wcode    = $u['welcome_coupon_code'] ?? '';
                        $init     = mb_strtoupper(mb_substr($u['first_name'] ?: $fullname, 0, 1) . mb_substr($u['last_name'] ?: '', 0, 1));
                    ?>
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <?php if (!empty($u['avatar_url'])) : ?>
                                        <img src="<?php echo esc_url($u['avatar_url']); ?>" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid #d4dce6;flex-shrink:0;" referrerpolicy="no-referrer">
                                    <?php else : ?>
                                        <span style="width:32px;height:32px;border-radius:50%;background:#7A1626;color:#fff;font-size:11px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;"><?php echo esc_html($init ?: 'U'); ?></span>
                                    <?php endif; ?>
                                    <div>
                                        <strong><?php echo esc_html($fullname); ?></strong> <small style="color:#64748b;">#<?php echo (int) $u['id']; ?></small><br>
                                        <small><code>@<?php echo esc_html($u['username']); ?></code> • <?php echo esc_html(implode(', ', (array) $u['roles'])); ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php echo esc_html($u['email']); ?><br>
                                <small>Tel: <?php echo esc_html($u['phone'] ?: '—'); ?></small>
                            </td>
                            <td>
                                <?php if ($prov === 'google') : ?>
                                    <span class="jl-adm-badge" style="background:#e8f0fe;color:#1a73e8;">Google OAuth</span>
                                <?php elseif ($prov === 'both') : ?>
                                    <span class="jl-adm-badge" style="background:#fef3c7;color:#92400e;">Email + Google</span>
                                <?php else : ?>
                                    <span class="jl-adm-badge" style="background:#f1f5f9;color:#475569;">Email / Pass</span>
                                <?php endif; ?>
                                <br><small style="color:#64748b;"><?php echo esc_html(substr((string) ($u['registered_at'] ?? ''), 0, 10)); ?></small>
                            </td>
                            <td>
                                <?php if ($wcode !== '') : ?>
                                    <span class="jl-adm-badge jl-adm-badge--<?php echo $wst === 'available' ? 'active' : ($wst === 'used' ? 'paid' : 'inactive'); ?>"><?php echo esc_html(strtoupper($wst)); ?></span><br>
                                    <small><code><?php echo esc_html($wcode); ?></code><?php if (!empty($u['welcome_discount_order_id'])) : ?> • #<?php echo (int) $u['welcome_discount_order_id']; ?><?php endif; ?></small>
                                <?php else : ?>
                                    <small style="color:#94a3b8;">None</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="jl-adm-badge jl-adm-badge--<?php echo $is_act ? 'active' : 'inactive'; ?>"><?php echo $is_act ? 'Active' : 'Deactivated'; ?></span><br>
                                <small style="color:#64748b;"><?php echo (int) ($u['login_count'] ?? 0); ?> logins<?php echo !empty($u['last_login_at']) ? ' • ' . esc_html(substr((string) $u['last_login_at'], 0, 10)) : ''; ?></small>
                            </td>
                            <td>
                                <?php echo (int) $u['orders_count']; ?> orders<br>
                                <small>$<?php echo esc_html(number_format((float) $u['total_spent'], 2)); ?> USD</small>
                            </td>
                            <td>
                                <a class="button button-small button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aurum-customers&profile=' . (int) $u['id'])); ?>">Profile</a>
                                <?php if ((int) $u['id'] !== get_current_user_id()) : ?>
                                    <form method="post" style="display:inline;">
                                        <?php wp_nonce_field('jl_user_crud'); ?>
                                        <input type="hidden" name="jl_user_action" value="toggle_status">
                                        <input type="hidden" name="user_id" value="<?php echo (int) $u['id']; ?>">
                                        <input type="hidden" name="account_status" value="<?php echo $is_act ? 'deactivated' : 'active'; ?>">
                                        <button type="submit" class="button button-small"><?php echo $is_act ? 'Deactivate' : 'Activate'; ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php jl_admin_render_pagination('aurum-customers', $paged, $list['total_pages'], ['s' => $search, 'role' => $role_f, 'account_status' => $acc_f, 'auth_provider' => $prov_f, 'discount_status' => $disc_f]); ?>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 10. GOLD BUYBACK RATES & HISTORY
 * ============================================================================ */
function jl_admin_page_buyback() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_bb_save']) && check_admin_referer('jl_bb_crud')) {
        $res    = jl_upsert_buyback_rate(wp_unslash($_POST));
        $notice = is_wp_error($res) ? $res->get_error_message() : 'Buyback rate updated and archived in history.';
        $type   = is_wp_error($res) ? 'error' : 'success';
    }

    global $wpdb;
    $table   = jl_db_table('buyback_rates');
    $active  = jl_get_active_buyback_rates();
    $history = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT 25", ARRAY_A);

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Gold Buyback Rates &amp; History (DB)</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <div class="jl-adm-card">
            <h2>Update Active Buyback Rate</h2>
            <form method="post">
                <?php wp_nonce_field('jl_bb_crud'); ?>
                <input type="hidden" name="jl_bb_save" value="1">
                <div class="jl-adm-grid3">
                    <div class="jl-adm-field"><label>Gold Hallmark</label>
                        <select name="proba">
                            <option value="999.9">999.9</option>
                            <option value="750">750</option>
                            <option value="585">585</option>
                        </select>
                    </div>
                    <div class="jl-adm-field"><label>Price per 1g (USD) *</label><input type="number" name="price_per_gram_uzs" required min="1" step="0.01" placeholder="112"></div>
                    <div class="jl-adm-field"><label>Note (EN)</label><input type="text" name="note_en" placeholder="Today's certified rate"></div>
                </div>
                <p style="margin-top:12px;"><button type="submit" class="button button-primary">Publish New Rate</button></p>
            </form>
        </div>

        <div class="jl-adm-card">
            <h2>Active Rates</h2>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>Hallmark</th><th>USD / g</th><th>Note</th><th>Updated At</th></tr></thead>
                <tbody>
                    <?php foreach ($active as $r) : ?>
                        <tr>
                            <td><strong><?php echo esc_html($r['proba']); ?></strong></td>
                            <td>$<?php echo esc_html(number_format((float) $r['price_per_gram_uzs'], 2)); ?> / g</td>
                            <td><?php echo esc_html($r['note_en']); ?></td>
                            <td><?php echo esc_html($r['updated_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <h2 style="margin-top:20px;">Rate Audit History</h2>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>ID</th><th>Hallmark</th><th>USD / g</th><th>Status</th><th>Timestamp</th></tr></thead>
                <tbody>
                    <?php foreach ((array) $history as $h) : ?>
                        <tr>
                            <td>#<?php echo (int) $h['id']; ?></td>
                            <td><?php echo esc_html($h['proba']); ?></td>
                            <td>$<?php echo esc_html(number_format((float) $h['price_per_gram_uzs'], 2)); ?> / g</td>
                            <td><span class="jl-adm-badge jl-adm-badge--<?php echo $h['is_active'] ? 'active' : 'archived'; ?>"><?php echo $h['is_active'] ? 'Active' : 'Archived'; ?></span></td>
                            <td><?php echo esc_html($h['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 11. OPERATIONAL AUDIT LOGS (Aurum\Core\Logging\Logger)
 * ============================================================================ */
function jl_admin_page_logs() {
    if (!current_user_can('manage_options')) return;
    $level  = sanitize_key($_GET['level'] ?? '');
    $search = sanitize_text_field($_GET['s'] ?? '');
    $paged  = max(1, (int) ($_GET['paged'] ?? 1));
    $list   = class_exists('\Aurum\Core\Logging\Logger')
        ? \Aurum\Core\Logging\Logger::query(['level' => $level, 'search' => $search, 'page' => $paged, 'per_page' => 25])
        : ['items' => [], 'total' => 0, 'total_pages' => 1];

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Operational Audit Logs (Secrets Redacted)</h1>
        <div class="jl-adm-card">
            <form method="get" class="jl-adm-toolbar">
                <input type="hidden" name="page" value="aurum-logs">
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search action, message, entity...">
                <select name="level">
                    <option value="">All Levels</option>
                    <?php foreach (['info', 'warning', 'error', 'security'] as $lv) : ?>
                        <option value="<?php echo esc_attr($lv); ?>" <?php selected($level, $lv); ?>><?php echo esc_html(strtoupper($lv)); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button">Filter</button>
                <span style="margin-left:auto;color:#646970;">Total entries: <?php echo (int) $list['total']; ?></span>
            </form>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>ID</th><th>Level</th><th>Action</th><th>Entity</th><th>Message</th><th>Context</th><th>Timestamp</th></tr></thead>
                <tbody>
                    <?php if (empty($list['items'])) : ?>
                        <tr><td colspan="7">No audit logs recorded yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($list['items'] as $l) : ?>
                        <tr>
                            <td>#<?php echo (int) $l['id']; ?></td>
                            <td><span class="jl-adm-badge jl-adm-badge--<?php echo $l['level'] === 'info' ? 'active' : ($l['level'] === 'warning' ? 'pending' : 'failed'); ?>"><?php echo esc_html($l['level']); ?></span></td>
                            <td><code><?php echo esc_html($l['action']); ?></code></td>
                            <td><?php echo $l['entity_type'] ? esc_html($l['entity_type'] . ' #' . $l['entity_id']) : '—'; ?></td>
                            <td><?php echo esc_html($l['message']); ?></td>
                            <td><code style="font-size:11px;"><?php echo esc_html($l['context_json']); ?></code></td>
                            <td><small><?php echo esc_html($l['created_at']); ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php jl_admin_render_pagination('aurum-logs', $paged, $list['total_pages'], ['level' => $level, 's' => $search]); ?>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 12. SECURITY, DoS SHIELD & API RATE-LIMIT FIREWALL (AURUM Firewall + Plugins)
 * ============================================================================ */
function jl_admin_page_security() {
    if (!current_user_can('manage_options')) return;
    $notice = '';
    $type   = 'success';
    $fw     = class_exists('\Aurum\Core\Security\RateLimiterFirewall')
        ? \Aurum\Core\Security\RateLimiterFirewall::instance()
        : null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['jl_sec_action']) && check_admin_referer('jl_sec_firewall') && $fw) {
        $act = sanitize_key($_POST['jl_sec_action']);
        if ($act === 'save_settings') {
            $fw->save_settings(wp_unslash($_POST));
            $notice = 'Firewall & API rate-limiting rules saved.';
        } elseif ($act === 'block_ip') {
            $res = $fw->block_ip(
                sanitize_text_field(wp_unslash($_POST['ip_address'] ?? '')),
                sanitize_text_field(wp_unslash($_POST['reason'] ?? 'manual_admin_block')),
                (int) ($_POST['duration_minutes'] ?? 60),
                'manual',
                !empty($_POST['is_permanent'])
            );
            $notice = is_wp_error($res) ? $res->get_error_message() : 'IP address added to blocklist.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        } elseif ($act === 'unblock_ip') {
            $res = $fw->unblock_ip((int) ($_POST['block_id'] ?? 0));
            $notice = is_wp_error($res) ? $res->get_error_message() : 'IP address unblocked.';
            $type   = is_wp_error($res) ? 'error' : 'success';
        }
    }

    $stats = $fw ? $fw->get_security_stats() : [
        'active_blocked_ips' => 0, 'rate_limits_24h' => 0, 'waf_blocks_24h' => 0, 'login_threats_24h' => 0,
        'plugins_active' => [], 'settings' => [], 'blocked_ips' => [],
    ];
    $cfg    = $stats['settings'];
    $blocks = $stats['blocked_ips'];
    $plugs  = $stats['plugins_active'];

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Security, DoS Shield &amp; API Rate-Limit Firewall</h1>
        <?php jl_admin_notice($notice, $type); ?>

        <div class="jl-adm-kpi-grid">
            <div class="jl-adm-kpi jl-adm-kpi--red">
                <div class="jl-adm-kpi-label">Active Blocked IPs</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $stats['active_blocked_ips']; ?></div>
                <div class="jl-adm-kpi-sub">Auto-banned &amp; manual blocklist</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--amber">
                <div class="jl-adm-kpi-label">API Rate Limits (24h)</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $stats['rate_limits_24h']; ?></div>
                <div class="jl-adm-kpi-sub">HTTP 429 throttled API requests</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--slate">
                <div class="jl-adm-kpi-label">DoS / WAF Probes Blocked (24h)</div>
                <div class="jl-adm-kpi-val"><?php echo (int) $stats['waf_blocks_24h']; ?></div>
                <div class="jl-adm-kpi-sub">XML-RPC, SQLi/XSS &amp; flood shield</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--green">
                <div class="jl-adm-kpi-label">Security Layers Active</div>
                <div class="jl-adm-kpi-val"><?php echo (int) array_sum(array_map('intval', $plugs)); ?> / 3</div>
                <div class="jl-adm-kpi-sub">
                    AURUM Firewall: <?php echo !empty($plugs['aurum_firewall']) ? 'ON' : 'OFF'; ?> •
                    Limit Login: <?php echo !empty($plugs['limit_login_attempts']) ? 'ON' : 'OFF'; ?> •
                    BBQ WAF: <?php echo !empty($plugs['bbq_firewall']) ? 'ON' : 'OFF'; ?>
                </div>
            </div>
        </div>

        <div class="jl-adm-grid2">
            <div class="jl-adm-card">
                <h2>API Rate-Limiting &amp; DoS Protection Rules</h2>
                <form method="post">
                    <?php wp_nonce_field('jl_sec_firewall'); ?>
                    <input type="hidden" name="jl_sec_action" value="save_settings">
                    <div class="jl-adm-grid2">
                        <div class="jl-adm-field"><label>API Read Limit (req / min / IP)</label><input type="number" name="api_read_per_min" min="5" max="2000" value="<?php echo (int) ($cfg['api_read_per_min'] ?? 60); ?>"></div>
                        <div class="jl-adm-field"><label>API Write Limit (req / min / IP)</label><input type="number" name="api_write_per_min" min="3" max="500" value="<?php echo (int) ($cfg['api_write_per_min'] ?? 15); ?>"></div>
                        <div class="jl-adm-field"><label>Storefront Flood Limit (req / min / IP)</label><input type="number" name="page_flood_per_min" min="20" max="5000" value="<?php echo (int) ($cfg['page_flood_per_min'] ?? 180); ?>"></div>
                        <div class="jl-adm-field"><label>Login Brute-Force Max Attempts</label><input type="number" name="login_max_attempts" min="3" max="50" value="<?php echo (int) ($cfg['login_max_attempts'] ?? 5); ?>"></div>
                        <div class="jl-adm-field"><label>Strikes Before Auto-Ban</label><input type="number" name="ban_strikes" min="1" max="20" value="<?php echo (int) ($cfg['ban_strikes'] ?? 3); ?>"></div>
                        <div class="jl-adm-field"><label>Auto-Ban Duration (minutes)</label><input type="number" name="ban_duration_minutes" min="1" max="10080" value="<?php echo (int) ($cfg['ban_duration_minutes'] ?? 30); ?>"></div>
                    </div>
                    <div class="jl-adm-field" style="margin-top:10px;">
                        <label>IP Whitelist (one IP per line — never throttled)</label>
                        <textarea name="whitelist_ips" rows="2" placeholder="e.g. 203.0.113.10"><?php echo esc_textarea((string) ($cfg['whitelist_ips'] ?? '')); ?></textarea>
                    </div>
                    <p style="margin-top:10px;display:flex;gap:16px;flex-wrap:wrap;">
                        <label><input type="checkbox" name="enabled" value="1" <?php checked(!empty($cfg['enabled'])); ?>> Enable Firewall &amp; Rate Limiter</label>
                        <label><input type="checkbox" name="block_xmlrpc" value="1" <?php checked(!empty($cfg['block_xmlrpc'])); ?>> Block XML-RPC DDoS</label>
                        <label><input type="checkbox" name="waf_bad_queries" value="1" <?php checked(!empty($cfg['waf_bad_queries'])); ?>> Enable WAF Probe Shield</label>
                    </p>
                    <p><button type="submit" class="button button-primary">Save Security Rules</button></p>
                </form>
            </div>

            <div class="jl-adm-card">
                <h2>Manual IP Block</h2>
                <form method="post">
                    <?php wp_nonce_field('jl_sec_firewall'); ?>
                    <input type="hidden" name="jl_sec_action" value="block_ip">
                    <div class="jl-adm-field"><label>IP Address (IPv4 / IPv6) *</label><input type="text" name="ip_address" required placeholder="e.g. 198.51.100.25"></div>
                    <div class="jl-adm-field" style="margin-top:8px;"><label>Reason</label><input type="text" name="reason" value="Suspicious API abuse / DoS" placeholder="Reason for blocking"></div>
                    <div class="jl-adm-grid2" style="margin-top:8px;">
                        <div class="jl-adm-field"><label>Duration (minutes)</label><input type="number" name="duration_minutes" min="1" value="60"></div>
                        <div class="jl-adm-field" style="padding-top:22px;"><label><input type="checkbox" name="is_permanent" value="1"> Permanent Ban</label></div>
                    </div>
                    <p style="margin-top:12px;"><button type="submit" class="button button-primary">Block IP Address</button></p>
                </form>
            </div>
        </div>

        <div class="jl-adm-card">
            <h2>Active Blocked IPs (<?php echo count($blocks); ?>)</h2>
            <div class="jl-adm-table-wrap">
            <table class="widefat striped">
                <thead><tr><th>IP Address</th><th>Reason</th><th>Endpoint</th><th>Hits / Strikes</th><th>Blocked Until</th><th>Action</th></tr></thead>
                <tbody>
                    <?php if (empty($blocks)) : ?>
                        <tr><td colspan="6">No IPs currently blocked.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($blocks as $b) : ?>
                        <tr>
                            <td><code><?php echo esc_html($b['ip_address']); ?></code></td>
                            <td><?php echo esc_html($b['reason']); ?></td>
                            <td><code><?php echo esc_html($b['endpoint'] ?: '—'); ?></code></td>
                            <td><?php echo (int) $b['hits']; ?> / <?php echo (int) $b['strikes']; ?></td>
                            <td><?php echo !empty($b['is_permanent']) ? '<span class="jl-adm-badge jl-adm-badge--failed">Permanent</span>' : esc_html((string) $b['blocked_until']); ?></td>
                            <td>
                                <form method="post" style="display:inline;">
                                    <?php wp_nonce_field('jl_sec_firewall'); ?>
                                    <input type="hidden" name="jl_sec_action" value="unblock_ip">
                                    <input type="hidden" name="block_id" value="<?php echo (int) $b['id']; ?>">
                                    <button type="submit" class="button button-small">Unblock</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
    <?php
}

/* ============================================================================
 * 13. LIVE SQLITE / MYSQL DATABASE VIEWER (Read-Only Inspector, Admin Only)
 * ============================================================================ */
function jl_admin_page_database_viewer() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized.', 403);
    }
    global $wpdb;

    // Detect engine & discover all tables safely (works on both SQLite drop-in and MySQL/MariaDB)
    $is_sqlite = defined('DB_ENGINE') && DB_ENGINE === 'sqlite';
    $db_file   = '';
    if (!$is_sqlite && defined('FQDB') && file_exists(FQDB)) {
        $is_sqlite = true;
    }
    if ($is_sqlite && defined('FQDB') && file_exists(FQDB)) {
        $db_file = (string) FQDB;
    } elseif (file_exists(WP_CONTENT_DIR . '/database')) {
        $found = glob(WP_CONTENT_DIR . '/database/*/*.sqlite');
        if (!empty($found)) {
            $is_sqlite = true;
            $db_file   = (string) $found[0];
        }
    }

    $all_tables = [];
    if ($is_sqlite) {
        $raw = $wpdb->get_col("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name ASC");
        if (is_array($raw)) {
            $all_tables = $raw;
        }
    }
    if (empty($all_tables)) {
        $raw = $wpdb->get_col('SHOW TABLES');
        if (is_array($raw)) {
            $all_tables = $raw;
        }
    }

    // Separate AURUM custom tables vs core WP/WC tables and fetch counts
    $aurum_tables = [];
    $core_tables  = [];
    $table_counts = [];
    foreach ($all_tables as $t) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $t)) {
            continue;
        }
        $cnt = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$t}`");
        $table_counts[$t] = $cnt;
        if (strpos($t, $wpdb->prefix . 'jl_') === 0) {
            $aurum_tables[] = $t;
        } else {
            $core_tables[] = $t;
        }
    }

    $default_table = in_array($wpdb->prefix . 'users', $all_tables, true)
        ? $wpdb->prefix . 'users'
        : ($aurum_tables[0] ?? ($all_tables[0] ?? ''));
    $selected = isset($_GET['table']) ? sanitize_text_field(wp_unslash($_GET['table'])) : $default_table;
    if (!in_array($selected, $all_tables, true)) {
        $selected = $default_table;
    }

    $search   = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $paged    = max(1, (int) ($_GET['paged'] ?? 1));
    $per_page = 25;
    $offset   = ($paged - 1) * $per_page;

    $columns    = [];
    $rows       = [];
    $total_rows = 0;

    if ($selected !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $selected)) {
        if ($is_sqlite) {
            $col_info = $wpdb->get_results("PRAGMA table_info(`{$selected}`)", ARRAY_A);
            foreach ((array) $col_info as $ci) {
                $columns[] = ['name' => (string) $ci['name'], 'type' => (string) $ci['type']];
            }
        }
        if (empty($columns)) {
            $col_info = $wpdb->get_results("DESCRIBE `{$selected}`", ARRAY_A);
            foreach ((array) $col_info as $ci) {
                $columns[] = ['name' => (string) ($ci['Field'] ?? ''), 'type' => (string) ($ci['Type'] ?? '')];
            }
        }

        $where_sql = '';
        if ($search !== '' && !empty($columns)) {
            $like  = '%' . $wpdb->esc_like($search) . '%';
            $parts = [];
            foreach ($columns as $c) {
                if (preg_match('/^[a-zA-Z0-9_]+$/', $c['name'])) {
                    $parts[] = $wpdb->prepare("CAST(`{$c['name']}` AS CHAR) LIKE %s", $like);
                }
            }
            if (!empty($parts)) {
                $where_sql = ' WHERE (' . implode(' OR ', $parts) . ')';
            }
        }

        $total_rows = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$selected}`{$where_sql}");
        $order_col  = !empty($columns) && preg_match('/^[a-zA-Z0-9_]+$/', $columns[0]['name']) ? $columns[0]['name'] : '';
        $order_sql  = $order_col !== '' ? " ORDER BY `{$order_col}` DESC" : '';
        $rows       = (array) $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM `{$selected}`{$where_sql}{$order_sql} LIMIT %d OFFSET %d", $per_page, $offset),
            ARRAY_A
        );
    }

    $total_pages    = max(1, (int) ceil($total_rows / $per_page));
    $sensitive_cols = ['user_pass', 'user_activation_key', 'password', 'session_token', 'tg_token', 'api_key', 'secret'];
    $db_size_kb     = ($db_file !== '' && file_exists($db_file)) ? round(filesize($db_file) / 1024, 1) : 0;

    jl_admin_render_styles();
    ?>
    <div class="wrap jl-adm-wrap">
        <h1>Database Viewer (<?php echo $is_sqlite ? 'SQLite 3' : 'MySQL / MariaDB'; ?> Live Inspector)</h1>

        <div class="jl-adm-kpi-grid">
            <div class="jl-adm-kpi">
                <div class="jl-adm-kpi-label">Database Engine</div>
                <div class="jl-adm-kpi-val"><?php echo $is_sqlite ? 'SQLite 3' : 'MySQL'; ?></div>
                <div class="jl-adm-kpi-sub"><?php echo $db_size_kb > 0 ? esc_html($db_size_kb . ' KB on disk') : 'Connected via $wpdb'; ?></div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--green">
                <div class="jl-adm-kpi-label">Total Tables</div>
                <div class="jl-adm-kpi-val"><?php echo count($all_tables); ?></div>
                <div class="jl-adm-kpi-sub"><?php echo count($aurum_tables); ?> AURUM tables • <?php echo count($core_tables); ?> WP/WC tables</div>
            </div>
            <div class="jl-adm-kpi jl-adm-kpi--slate">
                <div class="jl-adm-kpi-label">Selected Table</div>
                <div class="jl-adm-kpi-val" style="font-size:17px;word-break:break-all;"><?php echo esc_html($selected ?: '—'); ?></div>
                <div class="jl-adm-kpi-sub"><?php echo (int) $total_rows; ?> matching rows • <?php echo count($columns); ?> columns</div>
            </div>
        </div>

        <?php if ($db_file !== '') : ?>
            <div class="jl-adm-card" style="padding:12px 16px;">
                <strong>SQLite File Path:</strong> <code><?php echo esc_html($db_file); ?></code>
            </div>
        <?php endif; ?>

        <div class="jl-adm-db-layout">
            <!-- Left Sidebar: Table List -->
            <div class="jl-adm-card" style="padding:14px;max-height:760px;overflow-y:auto;">
                <h3 style="margin:0 0 8px;font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#7A1626;">AURUM Tables (<?php echo count($aurum_tables); ?>)</h3>
                <ul style="margin:0 0 16px;padding:0;list-style:none;">
                    <?php foreach ($aurum_tables as $t) :
                        $active = ($t === $selected);
                        $url    = add_query_arg(['page' => 'aurum-database', 'table' => $t], admin_url('admin.php'));
                    ?>
                        <li style="margin-bottom:3px;">
                            <a href="<?php echo esc_url($url); ?>" style="display:flex;justify-content:space-between;align-items:center;padding:6px 9px;border-radius:6px;text-decoration:none;font-size:12.5px;<?php echo $active ? 'background:#7A1626;color:#fff;font-weight:700;' : 'color:#1d2327;background:#f8fafc;'; ?>">
                                <span><?php echo esc_html($t); ?></span>
                                <span style="opacity:.8;font-size:11px;"><?php echo (int) ($table_counts[$t] ?? 0); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <h3 style="margin:0 0 8px;font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#334155;">WordPress &amp; WooCommerce (<?php echo count($core_tables); ?>)</h3>
                <ul style="margin:0;padding:0;list-style:none;">
                    <?php foreach ($core_tables as $t) :
                        $active = ($t === $selected);
                        $url    = add_query_arg(['page' => 'aurum-database', 'table' => $t], admin_url('admin.php'));
                    ?>
                        <li style="margin-bottom:3px;">
                            <a href="<?php echo esc_url($url); ?>" style="display:flex;justify-content:space-between;align-items:center;padding:5px 9px;border-radius:6px;text-decoration:none;font-size:12px;<?php echo $active ? 'background:#7A1626;color:#fff;font-weight:700;' : 'color:#334155;background:#f8fafc;'; ?>">
                                <span><?php echo esc_html($t); ?></span>
                                <span style="opacity:.75;font-size:11px;"><?php echo (int) ($table_counts[$t] ?? 0); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- Right Panel: Rows & Schema -->
            <div class="jl-adm-card" style="overflow-x:auto;">
                <form method="get" class="jl-adm-toolbar">
                    <input type="hidden" name="page" value="aurum-database">
                    <input type="hidden" name="table" value="<?php echo esc_attr($selected); ?>">
                    <strong style="font-size:15px;"><code><?php echo esc_html($selected); ?></code></strong>
                    <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search in table rows..." style="min-width:220px;">
                    <button type="submit" class="button button-primary">Search</button>
                    <?php if ($search !== '') : ?>
                        <a class="button" href="<?php echo esc_url(add_query_arg(['page' => 'aurum-database', 'table' => $selected], admin_url('admin.php'))); ?>">Reset</a>
                    <?php endif; ?>
                    <span style="margin-left:auto;color:#646970;font-size:12px;">Page <?php echo (int) $paged; ?> / <?php echo (int) $total_pages; ?> (<?php echo (int) $total_rows; ?> rows)</span>
                </form>

                <div class="jl-adm-table-wrap">
                    <table class="widefat striped" style="font-size:12px;">
                        <thead>
                            <tr>
                                <?php foreach ($columns as $col) : ?>
                                    <th style="white-space:nowrap;"><strong><?php echo esc_html($col['name']); ?></strong><br><small style="color:#646970;font-weight:400;"><?php echo esc_html($col['type']); ?></small></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)) : ?>
                                <tr><td colspan="<?php echo max(1, count($columns)); ?>">No rows found in this table.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $row) : ?>
                                <tr>
                                    <?php foreach ($columns as $col) :
                                        $cname = $col['name'];
                                        $val   = array_key_exists($cname, $row) ? $row[$cname] : null;
                                        $lower = strtolower($cname);
                                        $is_secret_meta = isset($row['meta_key']) && preg_match('/(session_tokens|wp_user_level|google_sub|application_passwords)/i', (string) $row['meta_key']) && $lower === 'meta_value';
                                        $is_secret_opt  = isset($row['option_name']) && preg_match('/(secret|token|api_key|stripe_settings|jl_welcome_claimed|password|nonce|salt)/i', (string) $row['option_name']) && $lower === 'option_value';
                                        if ($val === null) {
                                            $disp = 'NULL';
                                        } elseif (in_array($lower, $sensitive_cols, true) || $is_secret_meta || $is_secret_opt) {
                                            $disp = '[PROTECTED]';
                                        } else {
                                            $str  = (string) $val;
                                            $disp = mb_strlen($str) > 120 ? (mb_substr($str, 0, 120) . '…') : $str;
                                        }
                                    ?>
                                        <td style="max-width:260px;word-break:break-word;"><?php echo $val === null ? '<em style="color:#94a3b8;">NULL</em>' : esc_html($disp); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php jl_admin_render_pagination('aurum-database', $paged, $total_pages, ['table' => $selected, 's' => $search]); ?>
            </div>
        </div>
    </div>
    <?php
}
