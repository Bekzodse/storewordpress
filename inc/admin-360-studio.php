<?php
/**
 * AURUM Admin Panel — Modern SaaS 360° Rotation Studio
 *
 * Adds a sleek SaaS dashboard submenu ("360° Rotation Studio") with:
 *  - Collapsible dark sidebar navigation & sticky top bar with global search
 *  - Live KPI cards (Total Products, 360° Ready, Processing/Queued, Failed)
 *  - "Generate 360° for All Products" button with live progress bar
 *  - Enhanced Product Table with 360° Status Badges, error tooltips, Preview 360° modal,
 *    Regenerate / Retry buttons, and Enable/Disable 360° toggle switches
 *  - Live Dark-Mode SaaS Hero Preview ([aurum_360_hero])
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'jl_register_360_studio_submenu', 25);
function jl_register_360_studio_submenu() {
    add_submenu_page(
        'aurum-dashboard',
        '360° Rotation Studio',
        '360° Rotation Studio',
        'manage_options',
        'aurum-360-studio',
        'jl_admin_page_360_studio'
    );
}

add_action('admin_enqueue_scripts', 'jl_enqueue_360_admin_assets', 30);
function jl_enqueue_360_admin_assets($hook) {
    if (strpos((string) $hook, 'aurum-') === false) {
        return;
    }
    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();

    if (file_exists($dir . '/assets/css/admin-saas-360.css')) {
        wp_enqueue_style('aurum-admin-saas-360', $uri . '/assets/css/admin-saas-360.css', [], (string) filemtime($dir . '/assets/css/admin-saas-360.css'));
    }
    if (file_exists($dir . '/assets/js/admin-saas-360.js')) {
        wp_enqueue_script('aurum-admin-saas-360', $uri . '/assets/js/admin-saas-360.js', [], (string) filemtime($dir . '/assets/js/admin-saas-360.js'), true);
        wp_localize_script('aurum-admin-saas-360', 'aurumAdmin360', [
            'restUrl' => esc_url_raw(rest_url('aurum/v1')),
            'nonce'   => wp_create_nonce('wp_rest'),
        ]);
    }
}

function jl_admin_page_360_studio() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    $service = class_exists('\Aurum\Core\Media\Rotation360Service') ? \Aurum\Core\Media\Rotation360Service::instance() : null;
    $summary = $service ? $service->get_status_summary() : ['total' => 0, 'ready' => 0, 'processing' => 0, 'queued' => 0, 'failed' => 0, 'idle' => 0, 'mode' => 'demo'];

    $catalog  = function_exists('jl_query_products') ? jl_query_products(['page' => 1, 'per_page' => 100]) : ['items' => []];
    $products = $catalog['items'] ?? [];
    $cats     = function_exists('jl_get_db_categories') ? jl_get_db_categories(false, false) : [];
    $pct      = $summary['total'] > 0 ? round(($summary['ready'] / $summary['total']) * 100) : 0;
    ?>
    <div class="wrap aurum-saas-admin">
        <div id="aurum-saas-shell" class="aurum-saas-shell">
            <div id="aurum-sidebar-backdrop" class="aurum-sidebar-backdrop" aria-hidden="true"></div>
            <aside id="aurum-saas-sidebar" class="aurum-saas-sidebar" aria-label="AURUM Admin Navigation">
                <div class="aurum-saas-sidebar__head">
                    <span class="aurum-saas-sidebar__brand">AURUM STUDIO</span>
                    <button type="button" id="aurum-sidebar-toggle" class="aurum-saas-collapse-btn" title="Toggle sidebar" aria-label="Toggle sidebar">☰</button>
                    <button type="button" id="aurum-mobile-nav-close" class="aurum-saas-mobile-close" title="Close navigation" aria-label="Close navigation">&times;</button>
                </div>
                <nav class="aurum-saas-nav">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-dashboard')); ?>"><span>Dashboard</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-360-studio')); ?>" class="is-active"><span>360° Rotation Studio</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-products')); ?>"><span>Products</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-categories')); ?>"><span>Categories</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-orders')); ?>"><span>Orders</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-payments')); ?>"><span>Payments &amp; Finance</span></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=jewelry-store-settings')); ?>"><span>Settings</span></a>
                </nav>
            </aside>

            <main>
                <div class="aurum-saas-topbar">
                    <button type="button" id="aurum-mobile-nav-btn" class="aurum-mobile-nav-btn" aria-label="Open studio navigation" aria-expanded="false" aria-controls="aurum-saas-sidebar">
                        <span aria-hidden="true">☰</span>
                        <span>Menu</span>
                    </button>
                    <div class="aurum-saas-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="search" id="aurum-360-search" placeholder="Search products by name or SKU..." />
                    </div>
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <span class="aurum-st-badge aurum-st-badge--idle">Provider: <?php echo esc_html(strtoupper((string) $summary['mode'])); ?></span>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aurum-products')); ?>" class="aurum-btn">+ Add Product</a>
                        <button type="button" id="aurum-generate-all-360" class="aurum-btn aurum-btn--dark">Generate 360° for All Products</button>
                    </div>
                </div>

                <!-- KPI Summary Cards -->
                <div class="aurum-saas-kpis">
                    <div class="aurum-saas-kpi">
                        <div class="aurum-saas-kpi__label">Total Products</div>
                        <div class="aurum-saas-kpi__val" id="kpi-total"><?php echo (int) $summary['total']; ?></div>
                        <div class="aurum-saas-kpi__sub">Active catalog items</div>
                    </div>
                    <div class="aurum-saas-kpi">
                        <div class="aurum-saas-kpi__label">360° Ready</div>
                        <div class="aurum-saas-kpi__val" id="kpi-ready" style="color:#15803d;"><?php echo (int) $summary['ready']; ?></div>
                        <div class="aurum-saas-kpi__sub">Live on storefront</div>
                    </div>
                    <div class="aurum-saas-kpi">
                        <div class="aurum-saas-kpi__label">Processing / Queued</div>
                        <div class="aurum-saas-kpi__val" id="kpi-processing" style="color:#1d4ed8;"><?php echo (int) ($summary['processing'] + $summary['queued']); ?></div>
                        <div class="aurum-saas-kpi__sub">Background jobs</div>
                    </div>
                    <div class="aurum-saas-kpi">
                        <div class="aurum-saas-kpi__label">Failed Jobs</div>
                        <div class="aurum-saas-kpi__val" id="kpi-failed" style="color:#b91c1c;"><?php echo (int) $summary['failed']; ?></div>
                        <div class="aurum-saas-kpi__sub">One-click retry available</div>
                    </div>
                </div>

                <!-- Bulk Generation Progress Bar -->
                <div class="aurum-360-progress-wrap">
                    <div style="flex:1;min-width:240px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
                            <strong style="font-size:14px;">Automated 360° Coverage</strong>
                            <span id="aurum-360-progress-label" style="font-size:12.5px;color:#cbd5e1;"><?php echo (int) $summary['ready']; ?> / <?php echo (int) $summary['total']; ?> ready (<?php echo (int) $pct; ?>%)</span>
                        </div>
                        <div class="aurum-360-progress-bar">
                            <div id="aurum-360-progress-fill" class="aurum-360-progress-fill" style="width:<?php echo (int) $pct; ?>%;"></div>
                        </div>
                    </div>
                </div>

                <!-- Product Management Table -->
                <div class="aurum-saas-card">
                    <div class="aurum-saas-card__bar">
                        <strong style="font-size:14px;">Product 360° Media Pipeline</strong>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <select id="aurum-360-cat-filter" style="border-radius:8px;border:1px solid #cbd5e1;padding:5px 10px;font-size:12.5px;">
                                <option value="">All Categories</option>
                                <?php foreach ($cats as $c) : ?>
                                    <option value="<?php echo esc_attr($c['slug']); ?>"><?php echo esc_html($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select id="aurum-360-status-filter" style="border-radius:8px;border:1px solid #cbd5e1;padding:5px 10px;font-size:12.5px;">
                                <option value="">All 360° Statuses</option>
                                <option value="READY">Ready</option>
                                <option value="PROCESSING">Processing</option>
                                <option value="QUEUED">Queued</option>
                                <option value="FAILED">Failed</option>
                                <option value="IDLE">Not Generated</option>
                            </select>
                        </div>
                    </div>

                    <div style="overflow-x:auto;">
                        <table id="aurum-360-table" class="aurum-saas-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Price</th>
                                    <th>360° Status</th>
                                    <th>Storefront</th>
                                    <th style="text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($products)) : ?>
                                    <tr><td colspan="6" style="text-align:center;padding:30px;color:#64748b;">No products found yet.</td></tr>
                                <?php else : ?>
                                    <?php foreach ($products as $p) :
                                        $st = strtoupper((string) ($p['rotation360Status'] ?? 'IDLE'));
                                        $st_cls = match ($st) {
                                            'READY'      => 'ready',
                                            'PROCESSING' => 'processing',
                                            'QUEUED'     => 'queued',
                                            'FAILED'     => 'failed',
                                            default      => 'idle',
                                        };
                                        $st_lbl = $st === 'IDLE' ? 'Not Generated' : $st;
                                        $err = (string) ($p['rotation360Error'] ?? '');
                                        ?>
                                        <tr data-pid="<?php echo (int) $p['id']; ?>" data-status="<?php echo esc_attr($st); ?>" data-cat="<?php echo esc_attr($p['category_slug']); ?>" data-search="<?php echo esc_attr($p['name_en'] . ' ' . $p['sku']); ?>">
                                            <td>
                                                <div style="display:flex;align-items:center;gap:10px;">
                                                    <img src="<?php echo esc_url($p['image_url']); ?>" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:8px;border:1px solid #e2e8f0;background:#f8fafc;" />
                                                    <div>
                                                        <div style="font-weight:600;color:#0f172a;"><?php echo esc_html($p['name_en']); ?></div>
                                                        <div style="font-size:11.5px;color:#64748b;">SKU: <?php echo esc_html($p['sku']); ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?php echo esc_html($p['category_slug'] ?: '—'); ?></td>
                                            <td><strong>$<?php echo esc_html(number_format((float) $p['price_usd'], 2)); ?></strong></td>
                                            <td>
                                                <span class="aurum-st-badge aurum-st-badge--<?php echo esc_attr($st_cls); ?>" <?php if ($err !== '') echo 'title="' . esc_attr($err) . '"'; ?>>
                                                    <?php if ($st === 'PROCESSING' || $st === 'QUEUED') : ?>
                                                        <span class="aurum-spinner" aria-hidden="true"></span>
                                                    <?php endif; ?>
                                                    <?php echo esc_html($st_lbl); ?>
                                                </span>
                                                <?php if ($st === 'FAILED' && $err !== '') : ?>
                                                    <div style="font-size:11px;color:#b91c1c;margin-top:3px;max-width:220px;"><?php echo esc_html($err); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <label class="aurum-switch" title="Enable/Disable 360° view on storefront">
                                                    <input type="checkbox" data-action="toggle-360" data-pid="<?php echo (int) $p['id']; ?>" <?php checked(!empty($p['rotation360Enabled'])); ?> />
                                                    <span class="aurum-switch__slider"></span>
                                                </label>
                                            </td>
                                            <td style="text-align:right;white-space:nowrap;">
                                                <?php if ($st === 'READY') : ?>
                                                    <button type="button" class="aurum-btn" data-action="preview-360" data-title="<?php echo esc_attr($p['name_en']); ?>" data-img="<?php echo esc_attr($p['image_full_url'] ?: $p['image_url']); ?>" data-url="<?php echo esc_attr($p['rotation360Url']); ?>">Preview 360°</button>
                                                <?php endif; ?>
                                                <button type="button" class="aurum-btn" data-action="generate-360" data-pid="<?php echo (int) $p['id']; ?>">
                                                    <?php echo $st === 'FAILED' ? 'Retry' : ($st === 'READY' ? 'Regenerate' : 'Generate 360°'); ?>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Live Dark-Mode SaaS Hero Preview -->
                <div class="aurum-saas-card" style="margin-top:22px;">
                    <div class="aurum-saas-card__bar">
                        <strong style="font-size:14px;">Storefront Hero Showcase Preview</strong>
                        <code style="font-size:12px;background:#f1f5f9;padding:4px 8px;border-radius:6px;">[aurum_360_hero]</code>
                    </div>
                    <?php
                    if (function_exists('jl_render_360_saas_hero')) {
                        echo jl_render_360_saas_hero(['show_how_it_works' => '0']);
                    }
                    ?>
                </div>
            </main>
        </div>

        <!-- 360° Preview Modal -->
        <div id="aurum-360-preview-modal" class="aurum-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="aurum-360-modal-title">
            <div class="aurum-modal">
                <div class="aurum-modal__head">
                    <strong id="aurum-360-modal-title" style="font-size:15px;">360° Preview</strong>
                    <button type="button" class="aurum-btn" data-close-modal>Close</button>
                </div>
                <div class="aurum-modal__body">
                    <div id="aurum-360-modal-stage"></div>
                </div>
            </div>
        </div>
    </div>
    <?php
}
