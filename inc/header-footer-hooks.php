<?php
/**
 * Maxsus Header va Footer (100% DB-Driven Categories, Boutiques, User Identity & Concierge DB Form)
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp', 'jl_replace_astra_header_footer', 20);
function jl_replace_astra_header_footer() {
    remove_action('astra_header', 'astra_header_markup');
    remove_action('astra_footer', 'astra_footer_markup');

    if (class_exists('Astra_Builder_Header')) {
        remove_action('astra_header', [Astra_Builder_Header::get_instance(), 'global_astra_header'], 0);
        remove_action('astra_footer', [Astra_Builder_Header::get_instance(), 'mobile_popup'], 10);
        remove_action('astra_footer', [Astra_Builder_Header::get_instance(), 'mobile_cart_flyout'], 10);
    }
    if (class_exists('Astra_Mobile_Header')) {
        remove_action('astra_header', [Astra_Mobile_Header::get_instance(), 'mobile_header_markup'], 5);
    }
    if (class_exists('Astra_Builder_Footer')) {
        remove_action('astra_footer', [Astra_Builder_Footer::get_instance(), 'footer_markup'], 10);
    }

    add_action('astra_header', 'jl_render_custom_header', 10);
    add_action('astra_footer', 'jl_render_custom_footer', 10);
}

function jl_build_db_nav_items($shop_url) {
    $items = [
        [
            'slug'   => '',
            'url'    => $shop_url,
            'label'  => jl_t('cat_all'),
            'active' => (function_exists('is_shop') && is_shop() && !is_product_category()),
        ],
    ];
    $db_cats = function_exists('jl_get_db_categories') ? jl_get_db_categories(false, true) : [];
    foreach ($db_cats as $cat) {
        $items[] = [
            'slug'   => $cat['slug'],
            'url'    => $cat['url'],
            'label'  => $cat['name'],
            'active' => function_exists('is_product_category') && is_product_category($cat['slug']),
        ];
    }
    return $items;
}

function jl_render_custom_header() {
    $brand      = get_option('jl_brand_name', 'AURUM');
    $subtitle   = jl_t('brand_sub_default');
    $phone      = get_option('jl_store_phone', '+998 71 205 22 22');
    $cart_count = function_exists('WC') && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
    $shop_url   = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
    $nav_items  = jl_build_db_nav_items($shop_url);

    $user_label  = jl_t('login');
    $user_avatar = '';
    if (is_user_logged_in()) {
        $u           = wp_get_current_user();
        $user_label  = $u->display_name ?: $u->user_login;
        $user_avatar = (string) get_user_meta((int) $u->ID, '_jl_google_avatar_url', true);
    }

    $wish_owner = function_exists('jl_resolve_wishlist_owner') ? jl_resolve_wishlist_owner(false) : ['user_id' => 0, 'session_token' => ''];
    $wish_count = function_exists('jl_wishlist_get_items') ? count(jl_wishlist_get_items($wish_owner['user_id'], $wish_owner['session_token'])) : 0;
    ?>
    <div class="jl-topbar">
        <div class="jl-topbar-inner">
            <span><?php echo esc_html(jl_t('topbar_1')); ?></span>
            <span class="jl-topbar-dot">•</span>
            <span><?php echo esc_html(jl_t('topbar_2')); ?></span>
        </div>
    </div>

    <header class="jl-header">
        <div class="jl-header-container">
            <div class="jl-header-top">
                <!-- Left -->
                <div class="jl-header-left">
                    <button type="button" class="jl-mobile-menu-btn" id="jlMobileMenuTrigger" aria-label="Open menu" aria-controls="jlMobileNavDrawer" aria-expanded="false">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <div class="jl-catalog-dropdown">
                        <button type="button" class="jl-header-link-strong jl-catalog-trigger" id="jlCatalogTrigger" aria-expanded="false" aria-controls="jlCatalogMenu">
                            <span><?php echo esc_html(jl_t('nav_catalog')); ?></span>
                            <svg class="jl-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div class="jl-catalog-menu" id="jlCatalogMenu" role="menu">
                            <?php foreach ($nav_items as $item) : ?>
                                <a href="<?php echo esc_url($item['url']); ?>" class="jl-catalog-menu-item <?php echo $item['active'] ? 'is-active' : ''; ?>" role="menuitem">
                                    <span><?php echo esc_html($item['label']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <span class="jl-header-contact-links">
                        <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $phone)); ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            <span><?php echo esc_html($phone); ?></span>
                        </a>
                        <a href="<?php echo esc_url(home_url('/contact/')); ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                            <span><?php echo esc_html(jl_t('nav_find_store')); ?></span>
                        </a>
                    </span>
                </div>

                <!-- Center Logo -->
                <a href="<?php echo esc_url(home_url('/')); ?>" class="jl-logo">
                    <span class="jl-logo-mark" aria-hidden="true">
                        <svg viewBox="0 0 36 36" fill="none">
                            <rect x="18" y="2.5" width="21.9" height="21.9" rx="4.5" transform="rotate(45 18 2.5)" stroke="currentColor" stroke-width="3.2"/>
                            <rect x="18" y="10.2" width="11" height="11" rx="2" transform="rotate(45 18 10.2)" fill="currentColor"/>
                        </svg>
                    </span>
                    <span class="jl-logo-text">
                        <span class="jl-logo-title"><?php echo esc_html($brand); ?></span>
                        <span class="jl-logo-sub"><?php echo esc_html($subtitle); ?></span>
                    </span>
                </a>

                <!-- Right Actions -->
                <div class="jl-header-right">
                    <a href="#wishlist" class="jl-icon-btn jl-icon-btn--square <?php echo $wish_count > 0 ? 'has-items' : ''; ?>" id="jlHeaderWishlist" title="<?php echo esc_attr(jl_t('wishlist')); ?>" aria-label="<?php echo esc_attr(jl_t('wishlist')); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
                        <span class="jl-badge-count" id="jlWishlistCount" style="<?php echo $wish_count > 0 ? '' : 'display:none;'; ?>"><?php echo (int) $wish_count; ?></span>
                    </a>
                    <a href="<?php echo esc_url(function_exists('wc_get_cart_url') ? wc_get_cart_url() : '#'); ?>" class="jl-icon-btn" id="jlHeaderCartTrigger" title="<?php echo esc_attr(jl_t('cart')); ?>" aria-label="<?php echo esc_attr(jl_t('cart')); ?>" aria-controls="jlCartDrawer" aria-expanded="false">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
                        <span class="jl-btn-label"><?php echo esc_html(jl_t('cart')); ?></span>
                        <span class="jl-badge-count" id="jlHeaderCartCount" style="<?php echo $cart_count > 0 ? '' : 'display:none;'; ?>"><?php echo esc_html($cart_count); ?></span>
                    </a>
                    <a href="<?php echo esc_url(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : '#'); ?>" class="jl-icon-btn" title="<?php echo esc_attr($user_label); ?>" aria-label="<?php echo esc_attr($user_label); ?>">
                        <?php if ($user_avatar !== '') : ?>
                            <img src="<?php echo esc_url($user_avatar); ?>" alt="" class="jl-header-avatar" referrerpolicy="no-referrer">
                        <?php else : ?>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <?php endif; ?>
                        <span class="jl-btn-label"><?php echo esc_html($user_label); ?></span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Kategoriyalar menyusi (100% DB-driven) -->
        <div class="jl-header-nav-wrap">
            <nav class="jl-header-nav">
                <?php
                if (has_nav_menu('jl_primary_categories')) {
                    wp_nav_menu([
                        'theme_location' => 'jl_primary_categories',
                        'container'      => false,
                        'menu_class'     => 'jl-nav-list',
                    ]);
                } else {
                    ?>
                    <ul class="jl-nav-list">
                        <?php foreach ($nav_items as $nav) : ?>
                            <li class="<?php echo $nav['active'] ? 'current-menu-item' : ''; ?>">
                                <a href="<?php echo esc_url($nav['url']); ?>"><?php echo esc_html($nav['label']); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php
                }
                ?>
            </nav>
        </div>
    </header>

    <!-- Mobile Navigation Slide-Over Drawer (<= 991px) -->
    <div class="jl-mobile-nav-backdrop" id="jlMobileNavBackdrop" aria-hidden="true"></div>
    <aside class="jl-mobile-nav-drawer" id="jlMobileNavDrawer" aria-label="Mobile Navigation" aria-hidden="true">
        <div class="jl-mobile-nav-head">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="jl-logo jl-mobile-nav-logo">
                <span class="jl-logo-mark" aria-hidden="true">
                    <svg viewBox="0 0 36 36" fill="none">
                        <rect x="18" y="2.5" width="21.9" height="21.9" rx="4.5" transform="rotate(45 18 2.5)" stroke="currentColor" stroke-width="3.2"/>
                        <rect x="18" y="10.2" width="11" height="11" rx="2" transform="rotate(45 18 10.2)" fill="currentColor"/>
                    </svg>
                </span>
                <span class="jl-logo-text">
                    <span class="jl-logo-title"><?php echo esc_html($brand); ?></span>
                    <span class="jl-logo-sub"><?php echo esc_html($subtitle); ?></span>
                </span>
            </a>
            <button type="button" class="jl-mobile-nav-close" id="jlMobileNavClose" aria-label="Close menu">×</button>
        </div>
        <div class="jl-mobile-nav-body">
            <div class="jl-mobile-nav-section-label"><?php echo esc_html(jl_t('nav_catalog')); ?></div>
            <ul class="jl-mobile-nav-list">
                <?php foreach ($nav_items as $item) : ?>
                    <li>
                        <a href="<?php echo esc_url($item['url']); ?>" class="jl-mobile-nav-link <?php echo $item['active'] ? 'is-active' : ''; ?>">
                            <span><?php echo esc_html($item['label']); ?></span>
                            <span class="jl-mobile-nav-arrow" aria-hidden="true">›</span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="jl-mobile-nav-section-label">Client Services</div>
            <div class="jl-mobile-nav-actions">
                <a href="<?php echo esc_url(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/')); ?>" class="jl-mobile-nav-action">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <span><?php echo esc_html($user_label); ?></span>
                </a>
                <?php if (is_user_logged_in()) : ?>
                <a href="<?php echo esc_url(wp_logout_url(home_url('/my-account/'))); ?>" class="jl-mobile-nav-action jl-logout-trigger">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span>Sign Out</span>
                </a>
                <?php endif; ?>
                <a href="<?php echo esc_url(home_url('/contact/')); ?>" class="jl-mobile-nav-action">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                    <span><?php echo esc_html(jl_t('nav_find_store')); ?></span>
                </a>
                <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $phone)); ?>" class="jl-mobile-nav-action">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    <span><?php echo esc_html($phone); ?></span>
                </a>
            </div>
        </div>
    </aside>
    <?php
}

function jl_render_custom_footer() {
    $brand     = get_option('jl_brand_name', 'AURUM');
    $subtitle  = jl_t('brand_sub_default');
    $boutiques = function_exists('jl_get_boutiques') ? jl_get_boutiques(true) : [];
    $primary_b = !empty($boutiques) ? $boutiques[0] : null;
    $phone     = ($primary_b && !empty($primary_b['phone'])) ? $primary_b['phone'] : get_option('jl_store_phone', '+998 71 205 22 22');
    $email     = ($primary_b && !empty($primary_b['email'])) ? $primary_b['email'] : get_option('jl_store_email', 'info@aurum.uz');
    $address   = ($primary_b && !empty($primary_b['address'])) ? $primary_b['address'] : get_option('jl_store_address', jl_t('store_address_default'));
    $hours     = ($primary_b && !empty($primary_b['working_hours'])) ? $primary_b['working_hours'] : 'Daily, 09:00 – 20:00';
    $shop_url  = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
    $myacc_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
    $db_cats   = function_exists('jl_get_db_categories') ? jl_get_db_categories(false) : [];
    $col1_cats = array_slice($db_cats, 0, 4);
    $col2_cats = array_slice($db_cats, 4);

    $logged_in   = is_user_logged_in();
    $cur_user    = $logged_in ? wp_get_current_user() : null;
    $cur_first   = $cur_user ? trim((string) get_user_meta((int) $cur_user->ID, 'first_name', true) ?: $cur_user->display_name) : '';
    $welcome_cfg = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
        ? \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_settings()
        : ['enabled' => true, 'percent' => 10];
    $user_disc   = ($logged_in && class_exists('\Aurum\Core\Promotions\WelcomeDiscountService'))
        ? \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_user_discount((int) $cur_user->ID)
        : null;
    $google_reg  = function_exists('jl_get_google_auth_start_url') ? jl_get_google_auth_start_url('register') : ($myacc_url . '#register');

    $policy_links = [
        [
            'label' => 'Refund policy',
            'url'   => function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('refund-policy') : home_url('/refund-policy/'),
        ],
        [
            'label' => 'Privacy policy',
            'url'   => function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('privacy-policy') : home_url('/privacy-policy/'),
        ],
        [
            'label' => 'Terms of service',
            'url'   => function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('terms-of-service') : home_url('/terms-of-service/'),
        ],
        [
            'label' => 'Shipping policy',
            'url'   => function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('shipping-policy') : home_url('/shipping-policy/'),
        ],
        [
            'label' => 'Contact information',
            'url'   => function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('contact-information') : home_url('/contact-information/'),
        ],
    ];
    ?>
    <footer class="jl-footer" aria-label="<?php echo esc_attr($brand); ?> Footer">
        <div class="jl-footer-inner">
            <!-- Top Newsletter & 10% Welcome Privilege Block -->
            <div class="jl-footer-prive">
                <div class="jl-footer-prive__copy">
                    <span class="jl-footer-prive__kicker">◆ <?php echo esc_html(strtoupper($brand)); ?> PRIVÉ • NEWSLETTER &amp; PRIVILEGE</span>
                    <?php $nl_headline = (string) get_option('jl_footer_newsletter_headline', 'Sign up for our newsletter + save 10% on your next order'); ?>
                    <h3><?php echo esc_html($nl_headline !== '' ? $nl_headline : 'Sign up for our newsletter + save 10% on your next order'); ?></h3>
                    <?php if ($logged_in && $user_disc && !empty($user_disc['is_active'])) : ?>
                        <p>Your personal <?php echo (int) $user_disc['percent']; ?>% code <strong class="jl-footer-code-pill"><?php echo esc_html($user_disc['code']); ?></strong> is active for your next order, <?php echo esc_html($cur_first); ?>.</p>
                    <?php else : ?>
                        <p>Enter your email to subscribe for new fine jewellery releases and unlock your personal single-use <?php echo (int) $welcome_cfg['percent']; ?>% Welcome Discount.</p>
                    <?php endif; ?>
                </div>
                <div class="jl-footer-prive__newsletter">
                    <form class="jl-footer-newsletter-form" id="jlFooterNewsletterForm" novalidate>
                        <div class="jl-footer-newsletter-input-wrap">
                            <input
                                type="email"
                                name="email"
                                id="jlFooterNewsletterEmail"
                                class="jl-footer-newsletter-input"
                                placeholder="Enter your email address"
                                aria-label="Email address"
                                value="<?php echo esc_attr($cur_user ? $cur_user->user_email : ''); ?>"
                                required
                            >
                            <button type="submit" class="jl-footer-prive__primary jl-footer-newsletter-btn" data-default-label="Sign up &amp; Save 10%">
                                <span class="jl-btn-text">Sign up &amp; Save 10%</span>
                            </button>
                        </div>
                        <div class="jl-footer-newsletter-feedback" role="status" aria-live="polite"></div>
                    </form>
                    <?php if (!$logged_in) : ?>
                        <div class="jl-footer-prive__actions">
                            <a href="<?php echo esc_url($myacc_url . '#register'); ?>" class="jl-footer-prive__outline" data-open-auth="register">
                                Create Account
                            </a>
                            <a href="<?php echo esc_url($google_reg); ?>" class="jl-footer-prive__google">
                                <?php echo function_exists('jl_google_g_svg') ? jl_google_g_svg() : ''; ?>
                                <span>Continue with Google</span>
                            </a>
                            <a href="<?php echo esc_url($myacc_url); ?>" class="jl-footer-prive__signin" data-open-auth="login">Already a member? Sign in</a>
                        </div>
                    <?php elseif ($user_disc && !empty($user_disc['is_active'])) : ?>
                        <div class="jl-footer-prive__actions">
                            <button type="button" class="jl-footer-prive__outline jl-welcome-copy-btn" data-copy-code="<?php echo esc_attr($user_disc['code']); ?>">
                                Copy Code: <?php echo esc_html($user_disc['code']); ?>
                            </button>
                            <a href="<?php echo esc_url($shop_url); ?>" class="jl-footer-prive__outline">Shop Collection →</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Main 4-Column Architectural Grid -->
            <div class="jl-footer-grid">
                <div class="jl-footer-contact">
                    <a href="<?php echo esc_url(home_url('/')); ?>" class="jl-logo jl-footer-logo">
                        <span class="jl-logo-mark" aria-hidden="true">
                            <svg viewBox="0 0 36 36" fill="none">
                                <rect x="18" y="2.5" width="21.9" height="21.9" rx="4.5" transform="rotate(45 18 2.5)" stroke="currentColor" stroke-width="3.2"/>
                                <rect x="18" y="10.2" width="11" height="11" rx="2" transform="rotate(45 18 10.2)" fill="currentColor"/>
                            </svg>
                        </span>
                        <span class="jl-logo-text">
                            <span class="jl-logo-title"><?php echo esc_html($brand); ?></span>
                            <span class="jl-logo-sub"><?php echo esc_html($subtitle); ?></span>
                        </span>
                    </a>
                    <p class="jl-footer-tagline"><?php echo esc_html(jl_t('footer_tagline')); ?></p>
                    <div class="jl-footer-meta-list">
                        <p>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                            <span><?php echo esc_html($address); ?></span>
                        </p>
                        <p>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $phone)); ?>"><?php echo esc_html($phone); ?></a>
                        </p>
                        <p>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                            <a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a>
                        </p>
                        <p>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <span><?php echo esc_html($hours); ?></span>
                        </p>
                    </div>
                    <div class="jl-footer-socials">
                        <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $phone)); ?>" aria-label="Call Boutique">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        </a>
                        <a href="mailto:<?php echo esc_attr($email); ?>" aria-label="Email Concierge">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        </a>
                        <a href="<?php echo esc_url(home_url('/contact/')); ?>" aria-label="Find a Boutique">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        </a>
                    </div>
                </div>

                <div class="jl-footer-col">
                    <h5><?php echo esc_html(jl_t('footer_col1')); ?></h5>
                    <ul>
                        <li><a href="<?php echo esc_url($shop_url); ?>"><?php echo esc_html(jl_t('nav_catalog')); ?></a></li>
                        <?php foreach ($col1_cats as $c) : ?>
                            <li><a href="<?php echo esc_url($c['url']); ?>"><?php echo esc_html($c['name']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="jl-footer-col">
                    <h5><?php echo esc_html(jl_t('footer_col2')); ?></h5>
                    <ul>
                        <li><a href="<?php echo esc_url($myacc_url); ?>"><?php echo $logged_in ? 'My Client Account' : 'Sign In / Register'; ?></a></li>
                        <?php if ($logged_in) : ?>
                        <li><a href="<?php echo esc_url(wp_logout_url(home_url('/my-account/'))); ?>" class="jl-logout-trigger">Sign Out</a></li>
                        <?php endif; ?>
                        <li><a href="<?php echo esc_url(home_url('/about/')); ?>"><?php echo esc_html(jl_t('footer_about')); ?></a></li>
                        <li><a href="<?php echo esc_url(home_url('/contact#jlBuybackFormSection')); ?>"><?php echo esc_html(jl_t('footer_buyback')); ?></a></li>
                        <?php foreach ($col2_cats as $c) : ?>
                            <li><a href="<?php echo esc_url($c['url']); ?>"><?php echo esc_html($c['name']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="jl-footer-col">
                    <h5>Policies &amp; Information</h5>
                    <ul>
                        <?php foreach ($policy_links as $plink) : ?>
                            <li><a href="<?php echo esc_url($plink['url']); ?>"><?php echo esc_html($plink['label']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <!-- Hallmark Assurance & Trusted Payments Bar -->
            <div class="jl-footer-assurance">
                <div class="jl-footer-trust-pills">
                    <span>
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                        585 &amp; 750 Certified Gold
                    </span>
                    <span>
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="2"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                        Insured Nationwide Delivery
                    </span>
                    <span>
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        SSL Protected Checkout
                    </span>
                </div>
                <div class="jl-footer-payments" aria-label="Accepted payment methods">
                    <span>Stripe</span>
                    <span>VISA</span>
                    <span>Mastercard</span>
                    <span>Apple Pay</span>
                    <span>Bank Card</span>
                    <span>Boutique Pickup</span>
                </div>
            </div>

            <div class="jl-footer-bottom">
                <div class="jl-footer-copyright">&copy; <?php echo esc_html(date('Y')); ?>, <?php echo esc_html($brand); ?></div>
                <div class="jl-footer-bottom-links" aria-label="Legal and Policy Links">
                    <?php foreach ($policy_links as $idx => $plink) : ?>
                        <?php if ($idx > 0) : ?><span aria-hidden="true">·</span><?php endif; ?>
                        <a href="<?php echo esc_url($plink['url']); ?>"><?php echo esc_html($plink['label']); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </footer>

    <!-- Wishlist Drawer (Database-Persisted) -->
    <div class="jl-wishlist-backdrop" id="jlWishlistBackdrop"></div>
    <aside class="jl-wishlist-drawer" id="jlWishlistDrawer" aria-label="Wishlist" aria-hidden="true">
        <div class="jl-wishlist-head">
            <h3>Wishlist</h3>
            <button type="button" class="jl-wishlist-close" id="jlWishlistClose" aria-label="Close">×</button>
        </div>
        <div class="jl-wishlist-body" id="jlWishlistBody"></div>
        <div class="jl-wishlist-foot">
            <button type="button" class="jl-wishlist-clear" id="jlWishlistClear">Clear Wishlist</button>
            <a href="<?php echo esc_url($shop_url); ?>" class="jl-wishlist-browse">Explore Collection</a>
        </div>
    </aside>

    <!-- Slide-Out Shopping Bag Drawer (Live Zero-Reload WooCommerce Cart Sync) -->
    <div class="jl-cart-backdrop" id="jlCartBackdrop"></div>
    <aside class="jl-cart-drawer" id="jlCartDrawer" aria-label="Shopping Cart" aria-hidden="true">
        <div class="jl-cart-drawer__head">
            <div class="jl-cart-drawer__title">
                <h3>Shopping Bag</h3>
                <span class="jl-cart-drawer__count" id="jlCartDrawerCount">0</span>
            </div>
            <button type="button" class="jl-cart-drawer__close" id="jlCartDrawerClose" aria-label="Close bag">×</button>
        </div>
        <div class="jl-cart-drawer__body" id="jlCartDrawerBody"></div>
        <div class="jl-cart-drawer__foot" id="jlCartDrawerFoot" hidden>
            <div class="jl-cart-drawer__totals">
                <div class="jl-cart-drawer__row">
                    <span>Subtotal</span>
                    <strong id="jlCartDrawerSubtotal">$0.00</strong>
                </div>
                <div class="jl-cart-drawer__row jl-cart-drawer__row--disc" id="jlCartDrawerDiscRow" hidden>
                    <span>Discount</span>
                    <strong id="jlCartDrawerDiscount">−$0.00</strong>
                </div>
                <div class="jl-cart-drawer__row jl-cart-drawer__row--total">
                    <span>Total</span>
                    <strong id="jlCartDrawerTotal">$0.00</strong>
                </div>
            </div>
            <div class="jl-cart-drawer__actions">
                <a href="<?php echo esc_url(function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/')); ?>" class="jl-co-primary-btn jl-cart-drawer__checkout" id="jlCartDrawerCheckoutBtn">
                    Proceed to Checkout →
                </a>
                <div class="jl-cart-drawer__secondary-row">
                    <a href="<?php echo esc_url(function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/')); ?>" class="jl-cart-drawer__viewcart">
                        View Full Cart
                    </a>
                    <button type="button" class="jl-cart-drawer__clear" id="jlCartDrawerClear">Clear Bag</button>
                </div>
            </div>
        </div>
    </aside>

    <!-- Floating Concierge Button & Popover (with DB-persisted Callback Form) -->
    <div class="jl-concierge-wrap">
        <div class="jl-concierge-popover" id="jlConciergePopover" aria-hidden="true">
            <div class="jl-concierge-title"><?php echo esc_html($brand); ?> Concierge</div>
            <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $phone)); ?>" class="jl-concierge-link">Call <?php echo esc_html($phone); ?></a>
            <a href="mailto:<?php echo esc_attr($email); ?>" class="jl-concierge-link">Email <?php echo esc_html($email); ?></a>
            <a href="<?php echo esc_url(home_url('/contact/')); ?>" class="jl-concierge-link">Find a Store</a>
            <form class="jl-concierge-form jl-db-inquiry-form" data-form-type="concierge">
                <div class="jl-concierge-form-label">Request a Private Callback</div>
                <input type="text" name="full_name" placeholder="Your full name *" required>
                <input type="tel" name="phone" placeholder="Phone (+998 ...) *" required>
                <textarea name="message" rows="2" placeholder="How can our stylist assist you? *" required></textarea>
                <button type="submit" class="jl-concierge-submit">Send Request</button>
                <div class="jl-form-feedback" aria-live="polite"></div>
            </form>
        </div>
        <button type="button" class="jl-floating-support" id="jlConciergeBtn" title="Concierge: <?php echo esc_attr($phone); ?>" aria-label="Contact Concierge" aria-expanded="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </button>
    </div>
    <div class="jl-toast" id="jlToast" role="status" aria-live="polite"></div>
    <div class="jl-top-progress" id="jlTopProgress" aria-hidden="true"></div>
    <?php
}
