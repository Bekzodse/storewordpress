<?php
/**
 * Jewelry Luxury Store — Child Theme Functions (Burgundy & Silver Glacier + 3-Language i18n)
 */

if (!defined('ABSPATH')) {
    exit;
}

// 1. Stil va skriptlarni ulash
add_action('wp_enqueue_scripts', 'jl_enqueue_assets', 20);
function jl_enqueue_assets() {
    wp_enqueue_style('astra-parent-style', get_template_directory_uri() . '/style.css');
    $css_ver = file_exists(get_stylesheet_directory() . '/style.css') ? (string) filemtime(get_stylesheet_directory() . '/style.css') : '4.0.0';
    $js_ver  = file_exists(get_stylesheet_directory() . '/assets/js/jewelry-store.js') ? (string) filemtime(get_stylesheet_directory() . '/assets/js/jewelry-store.js') : '4.0.0';
    wp_enqueue_style('jl-child-style', get_stylesheet_uri(), ['astra-parent-style'], $css_ver);
    wp_enqueue_script('jl-store-js', get_stylesheet_directory_uri() . '/assets/js/jewelry-store.js', ['jquery'], $js_ver, ['in_footer' => true, 'strategy' => 'defer']);
    $wish_owner = function_exists('jl_resolve_wishlist_owner') ? jl_resolve_wishlist_owner(false) : ['user_id' => 0, 'session_token' => ''];
    $wish_items = function_exists('jl_wishlist_get_items') ? jl_wishlist_get_items($wish_owner['user_id'], $wish_owner['session_token']) : [];
    wp_localize_script('jl-store-js', 'jlStoreConfig', [
        'lang'             => jl_get_lang(),
        'usdRate'          => jl_get_usd_rate(),
        'currencyLabel'    => jl_t('currency_label'),
        'qtyPcs'           => jl_t('qty_pcs'),
        'rotate360'        => jl_t('rotate_360'),
        'cartI18n'         => function_exists('jl_get_cart_i18n_js') ? jl_get_cart_i18n_js() : [],
        'restUrl'          => esc_url_raw(rest_url('aurum/v1')),
        'restNonce'        => wp_create_nonce('wp_rest'),
        'isLoggedIn'       => is_user_logged_in(),
        'shopUrl'          => esc_url_raw(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/')),
        'cartUrl'          => esc_url_raw(function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/')),
        'checkoutUrl'      => esc_url_raw(function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/')),
        'myAccountUrl'     => esc_url_raw(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/')),
        'googleConfigured' => class_exists('\Aurum\Core\Auth\GoogleOAuthService') && \Aurum\Core\Auth\GoogleOAuthService::instance()->is_configured(),
        'initialWishlist'  => $wish_items,
    ]);
}

// 1.1 Tezlikni oshirish: ortiqcha WP emoji, meta teglar va keraksiz stillarni olib tashlash
add_action('init', 'jl_optimize_wp_head_bloat', 1);
function jl_optimize_wp_head_bloat() {
    if (is_admin()) {
        return;
    }
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_filter('the_content_feed', 'wp_staticize_emoji');
    remove_filter('comment_text_rss', 'wp_staticize_emoji');
    remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
    remove_action('wp_head', 'wp_generator');
    remove_action('wp_head', 'rsd_link');
    remove_action('wp_head', 'wlwmanifest_link');
    remove_action('wp_head', 'wp_shortlink_wp_head');
    add_filter('emoji_svg_url', '__return_false');
}

add_action('wp_enqueue_scripts', 'jl_dequeue_unused_styles', 99);
function jl_dequeue_unused_styles() {
    if (is_admin()) {
        return;
    }
    wp_dequeue_style('woocommerce-coming-soon');
    // Remove unnecessary Gutenberg block CSS on classic WooCommerce catalog & product views
    if (function_exists('is_shop') && (is_shop() || is_product_category() || is_product_tag() || is_product())) {
        wp_dequeue_style('wp-block-library');
        wp_dequeue_style('wp-block-library-theme');
        wp_dequeue_style('classic-theme-styles');
    }
}

// Optimize responsive images: async decoding globally, eager high-priority LCP on single product main image
add_filter('wp_get_attachment_image_attributes', function ($attr, $attachment, $size) {
    if (is_admin()) {
        return $attr;
    }
    if (empty($attr['decoding'])) {
        $attr['decoding'] = 'async';
    }
    if (function_exists('is_product') && is_product() && ($size === 'woocommerce_single' || $size === 'full')) {
        $attr['fetchpriority'] = 'high';
        unset($attr['loading']);
    } elseif (empty($attr['loading'])) {
        $attr['loading'] = 'lazy';
    }
    return $attr;
}, 20, 3);

// Katalog seed faylini faqat kerak bo'lganda yuklash (har sahifada 38KB parsing oldini oladi)
function jl_ensure_catalog_data_loaded() {
    if (!function_exists('jl_get_full_catalog_seed_data')) {
        require_once get_stylesheet_directory() . '/inc/catalog-data.php';
    }
}

// 2. Separation of Concerns: Business logic lives in aurum-core plugin; theme loads presentation modules only.
if (!defined('AURUM_CORE_VERSION')) {
    require_once get_stylesheet_directory() . '/inc/db-migrations.php';
    require_once get_stylesheet_directory() . '/inc/db-repository.php';
    require_once get_stylesheet_directory() . '/inc/media-manager.php';
    require_once get_stylesheet_directory() . '/inc/financial-analytics.php';
    require_once get_stylesheet_directory() . '/inc/db-seeder.php';
    require_once get_stylesheet_directory() . '/inc/rest-api.php';
    require_once get_stylesheet_directory() . '/inc/admin-settings.php';
    require_once get_stylesheet_directory() . '/inc/admin-panel.php';
}
// Theme Presentation Modules
require_once get_stylesheet_directory() . '/inc/i18n.php';
require_once get_stylesheet_directory() . '/inc/header-footer-hooks.php';
require_once get_stylesheet_directory() . '/inc/demo-products.php';
require_once get_stylesheet_directory() . '/inc/editorial-shop.php';
require_once get_stylesheet_directory() . '/inc/catalog-filters.php';
require_once get_stylesheet_directory() . '/inc/pages-setup.php';
require_once get_stylesheet_directory() . '/inc/client-registration.php';
require_once get_stylesheet_directory() . '/inc/admin-auth-ux.php';
require_once get_stylesheet_directory() . '/inc/product-description-ui.php';
require_once get_stylesheet_directory() . '/inc/single-product-ui.php';
require_once get_stylesheet_directory() . '/inc/rotation-360-ui.php';
require_once get_stylesheet_directory() . '/inc/admin-360-studio.php';
require_once get_stylesheet_directory() . '/inc/stripe-checkout-ui.php';

// Har bir kategoriya sahifasida barcha 10 ta mahsulot birdaniga ko'rinishi uchun
add_filter('loop_shop_per_page', function () {
    return 12;
}, 20);

// 3. Menyularni ro'yxatdan o'tkazish
add_action('after_setup_theme', 'jl_register_menus');
function jl_register_menus() {
    register_nav_menus([
        'jl_primary_categories' => __('Tilla Kategoriyalar Menyusi', 'jewelry-luxury'),
    ]);
}

// 4. Katalog kartochkasini minimalist zargarlik uslubiga o'tkazish
add_action('init', 'jl_customize_shop_loop');
function jl_customize_shop_loop() {
    remove_action('woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_rating', 5);
    remove_action('woocommerce_before_shop_loop_item_title', 'woocommerce_template_loop_product_thumbnail', 10);
    add_action('woocommerce_before_shop_loop_item_title', 'jl_custom_loop_thumbnail_and_wishlist', 10);
}

function jl_get_usd_rate() {
    return 1.0;
}

add_action('save_post_product', 'jl_clear_editorial_transients');
add_action('update_option_jl_usd_rate', 'jl_clear_editorial_transients');
function jl_clear_editorial_transients() {
    delete_transient('jl_editorial_showcase_v1');
    delete_transient('jl_product_en_map_v1');
    delete_transient('jl_editorial_showcase_v2_en');
}

function jl_format_usd_amount($usd_amount, $decimals = 2, $trim_zeros = true) {
    $val = (float) $usd_amount;
    if ($trim_zeros) {
        $rounded = round($val, (int) $decimals);
        if (abs($rounded - round($rounded)) < 0.005) {
            return '$' . number_format($rounded, 0, '.', ',');
        }
    }
    return '$' . number_format($val, (int) $decimals, '.', ',');
}

function jl_get_product_proba($product) {
    if (!$product) {
        return '';
    }
    $proba = trim((string) $product->get_attribute('Proba'));
    if ($proba === '' && preg_match('/\b(585|750|999(?:[.,]9)?)\b/', $product->get_name(), $m)) {
        $proba = $m[1];
    }
    return $proba;
}

function jl_custom_loop_thumbnail_and_wishlist() {
    global $product;
    $product_id = $product->get_id();
    $proba      = jl_get_product_proba($product);
    $uzs_price  = (float) wc_get_price_to_display($product);
    $thumb_url  = $product->get_image_id() ? wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail') : wc_placeholder_img_src();

    $heart_svg = '<svg class="jl-heart-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>';
    echo '<button type="button" class="jl-360-btn" title="' . esc_attr(jl_t('rotate_360')) . '" aria-label="' . esc_attr(jl_t('rotate_360')) . '">360°</button>';
    echo '<button type="button" class="jewelry-wishlist-btn" data-product-id="' . esc_attr($product_id) . '" data-title="' . esc_attr($product->get_name()) . '" data-price="' . esc_attr((string) $uzs_price) . '" data-url="' . esc_attr($product->get_permalink()) . '" data-img="' . esc_attr($thumb_url) . '" aria-label="' . esc_attr(jl_t('wishlist')) . '" aria-pressed="false">' . $heart_svg . '</button>';
    echo '<div class="jl-card-img-wrap" title="' . esc_attr(jl_t('click_360')) . '">';
    echo woocommerce_get_product_thumbnail('woocommerce_thumbnail');

    $attachment_ids = $product->get_gallery_image_ids();
    if (!empty($attachment_ids)) {
        $hover_html = wp_get_attachment_image((int) $attachment_ids[0], 'woocommerce_thumbnail', false, [
            'class'    => 'jewelry-hover-img',
            'alt'      => $product->get_name(),
            'loading'  => 'lazy',
            'decoding' => 'async',
        ]);
        if ($hover_html) {
            echo $hover_html;
        }
    }
    if ($proba !== '') {
        echo '<span class="jl-proba-tag">' . esc_html($proba . ' ' . jl_t('proba_word')) . '</span>';
    }
    echo '</div>';
}

// Kartochkada proba, og'irlik, tavsif matni va Batafsil havolasi (sarlavha ostida)
add_action('astra_woo_shop_title_after', 'jl_render_card_meta_and_desc', 10);
function jl_render_card_meta_and_desc() {
    global $product;
    if (!$product) {
        return;
    }

    $proba  = jl_get_product_proba($product);
    $weight = $product->has_weight() ? $product->get_weight() . ' g' : '';
    $stone  = jl_translate_attr_value(trim((string) $product->get_attribute('Tosh')));
    $parts  = array_filter([
        $proba !== '' ? $proba . ' ' . jl_t('proba_word') : '',
        $weight,
        $stone,
    ]);

    if (!empty($parts)) {
        echo '<div class="jl-card-meta-row">';
        foreach ($parts as $part) {
            echo '<span class="jl-meta-chip">' . esc_html($part) . '</span>';
        }
        echo '</div>';
    }

    $summary_text = $product->get_short_description() ?: $product->get_description();
    if ($summary_text) {
        echo '<p class="jl-card-desc">' . esc_html(wp_trim_words(wp_strip_all_tags($summary_text), 16, '…')) . '</p>';
    }

    echo '<a class="jl-card-details-link" href="' . esc_url($product->get_permalink()) . '">' . esc_html(jl_t('view_details')) . '</a>';
}

// 5. Katalog tepasidagi Qayta xarid / Qidiruv bloki foydalanuvchi talabi bilan olib tashlangan
// (Shortcode [qayta_xarid_narxlari] alohida sahifalar uchun saqlab qolindi)

// Katalog kartochkasidagi "Add to cart" tugmasini ixcham Burgundy savatcha tugmasiga o'tkazish
add_filter('woocommerce_loop_add_to_cart_link', 'jl_circle_cart_button', 10, 3);
function jl_circle_cart_button($html, $product, $args = []) {
    if (!$product) {
        return $html;
    }
    $cart_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>';
    return sprintf(
        '<a href="%s" data-quantity="%s" class="%s jl-circle-cart-btn" %s title="%s">%s</a>',
        esc_url($product->add_to_cart_url()),
        esc_attr(isset($args['quantity']) ? $args['quantity'] : 1),
        esc_attr(isset($args['class']) ? $args['class'] : 'button'),
        isset($args['attributes']) ? wc_implode_html_attributes($args['attributes']) : '',
        esc_attr(jl_t('add_to_cart')),
        $cart_svg
    );
}

add_filter('woocommerce_product_single_add_to_cart_text', function () {
    return jl_t('add_to_cart');
});

// Narxlarni chiroyli ko'rinishga keltirish (Native USD)
add_action('init', 'jl_sync_currency_display_options', 20);
function jl_sync_currency_display_options() {
    if (get_option('jl_currency_options_usd_v1') === '1') {
        return;
    }
    update_option('woocommerce_currency', 'USD');
    update_option('woocommerce_currency_pos', 'left');
    update_option('woocommerce_price_thousand_sep', ',');
    update_option('woocommerce_price_decimal_sep', '.');
    update_option('woocommerce_price_num_decimals', '2');
    update_option('woocommerce_weight_unit', 'g');
    update_option('jl_currency_options_usd_v1', '1');
}

add_filter('woocommerce_price_trim_zeros', '__return_true');
add_filter('woocommerce_currency', function () {
    return 'USD';
}, 20);

add_filter('woocommerce_get_price_html', 'jl_add_usd_price_to_html', 20, 2);
function jl_add_usd_price_to_html($price_html, $product) {
    if (is_admin() || !$product || '' === $product->get_price() || strpos($price_html, 'jl-price-stack') !== false) {
        return $price_html;
    }

    $usd_price = (float) wc_get_price_to_display($product);
    if ($usd_price <= 0) {
        return $price_html;
    }

    return sprintf(
        '<span class="jl-price-stack" data-unit-price="%s" data-usd-rate="1"><span class="jl-price-main">%s</span><span class="jl-price-qty-note"></span></span>',
        esc_attr((string) $usd_price),
        $price_html
    );
}

add_shortcode('gold_buyback_rates', 'jl_render_gold_buyback_widget');
add_shortcode('qayta_xarid_narxlari', 'jl_render_gold_buyback_widget');
function jl_render_gold_buyback_widget() {
    $rates = function_exists('jl_get_active_buyback_rates') ? jl_get_active_buyback_rates() : [];

    ob_start(); ?>
    <div class="gold-buyback-wrapper">
        <div class="gold-buyback-header">
            <span class="gold-buyback-eyebrow"><?php echo esc_html(jl_t('buyback_eyebrow')); ?></span>
            <div class="gold-buyback-title"><?php echo esc_html(jl_t('buyback_title')); ?></div>
            <div class="gold-buyback-sub"><?php echo esc_html(jl_t('buyback_gold_1g')); ?> • Official USD Valuation</div>
        </div>
        <div class="gold-buyback-cards">
            <?php foreach ($rates as $r) :
                $price = (float) $r['price_per_gram_uzs'];
                $disp  = $price > 0 ? jl_format_usd_amount($price) . ' / g' : '$0 / g';
                $note  = $r['note_en'] ?: '';
            ?>
                <div class="buyback-card">
                    <div class="buyback-card-top">
                        <span class="buyback-proba-badge"><strong><?php echo esc_html($r['proba']); ?></strong> <small><?php echo esc_html(jl_t('proba_word')); ?></small></span>
                        <span class="buyback-note"><?php echo esc_html($note); ?></span>
                    </div>
                    <div class="buyback-price-row">
                        <div class="buyback-price"><?php echo esc_html($disp); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// 6. Mahsulot ichki sahifasida Artikul (SKU), Proba va Texnik Tavsif jadvali
add_action('woocommerce_single_product_summary', 'jl_show_sku_top', 4);
function jl_show_sku_top() {
    global $product;
    if (!$product) {
        return;
    }
    $proba = jl_get_product_proba($product);
    echo '<div class="jl-top-badges">';
    if ($product->get_sku()) {
        echo '<span class="jewelry-sku">' . esc_html(jl_t('sku_label')) . ': ' . esc_html($product->get_sku()) . '</span>';
    }
    if ($proba !== '') {
        $weight_txt = $product->has_weight() ? ' • ' . $product->get_weight() . ' g' : '';
        echo '<span class="jl-proba-pill">' . esc_html($proba . ' ' . jl_t('proba_word') . $weight_txt) . '</span>';
    }
    echo '</div>';
}

add_action('woocommerce_single_product_summary', 'jl_specs_and_delivery_block', 20);
function jl_specs_and_delivery_block() {
    global $product;
    if (!$product) return;

    $attributes = $product->get_attributes();
    $address    = jl_get_lang() === 'uz'
        ? get_option('jl_store_address', jl_t('store_address_default'))
        : jl_t('store_address_default');
    $spec_count = count($attributes) + ($product->has_weight() ? 1 : 0) + ($product->get_sku() ? 1 : 0) + 1;
    ?>
    <div class="jewelry-specs-box">
        <button type="button" class="jewelry-specs-header" id="jlSpecsToggle" aria-expanded="false" aria-controls="jlSpecsList">
            <span class="jl-specs-title-wrap">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6"/><path d="M9 16h4"/></svg>
                <span><?php echo esc_html(jl_t('specs_title')); ?></span>
                <small class="jl-specs-count"><?php echo esc_html(sprintf('%d details', $spec_count)); ?></small>
            </span>
            <span class="jl-chevron" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
            </span>
        </button>
        <div class="jewelry-specs-list" id="jlSpecsList" style="display:none;">
            <?php if ($product->has_weight()) : ?>
                <div class="spec-row">
                    <span class="spec-label"><?php echo esc_html(jl_t('spec_weight')); ?></span>
                    <span class="spec-dots"></span>
                    <span class="spec-value"><?php echo esc_html($product->get_weight()); ?> G</span>
                </div>
            <?php endif; ?>

            <?php foreach ($attributes as $attribute) :
                $raw_name = wc_attribute_label($attribute->get_name());
                $raw_vals = $attribute->is_taxonomy()
                    ? implode(', ', wc_get_product_terms($product->get_id(), $attribute->get_name(), ['fields' => 'names']))
                    : implode(', ', $attribute->get_options());

                $label_key = '';
                $lower = mb_strtolower($raw_name);
                if ($lower === 'proba') $label_key = 'spec_proba';
                elseif ($lower === 'tosh') $label_key = 'spec_stone';
                elseif ($lower === 'material') $label_key = 'spec_material';

                $display_label = $label_key ? jl_t($label_key) : mb_strtoupper($raw_name);
                $display_val   = jl_translate_attr_value($raw_vals);
            ?>
                <div class="spec-row">
                    <span class="spec-label"><?php echo esc_html($display_label); ?></span>
                    <span class="spec-dots"></span>
                    <span class="spec-value"><?php echo esc_html(mb_strtoupper($display_val)); ?></span>
                </div>
            <?php endforeach; ?>

            <?php if ($product->get_sku()) : ?>
                <div class="spec-row">
                    <span class="spec-label"><?php echo esc_html(jl_t('spec_sku')); ?></span>
                    <span class="spec-dots"></span>
                    <span class="spec-value"><?php echo esc_html($product->get_sku()); ?></span>
                </div>
            <?php endif; ?>

            <div class="spec-row">
                <span class="spec-label"><?php echo esc_html(jl_t('spec_avail')); ?></span>
                <span class="spec-dots"></span>
                <span class="spec-value spec-in-stock"><?php echo esc_html($product->is_in_stock() ? jl_t('in_stock') : jl_t('on_order')); ?></span>
            </div>
        </div>
    </div>

    <div class="jewelry-delivery-box">
        <h4><?php echo esc_html(jl_t('delivery_title')); ?></h4>
        <div class="jl-delivery-grid">
            <div class="jl-delivery-item">
                <span class="jl-delivery-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                </span>
                <div>
                    <strong><?php echo esc_html(jl_t('pickup_title')); ?></strong>
                    <p><?php echo esc_html(jl_t('pickup_desc') . ' ' . $address); ?></p>
                </div>
            </div>
            <div class="jl-delivery-item">
                <span class="jl-delivery-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/></svg>
                </span>
                <div>
                    <strong><?php echo esc_html(jl_t('courier_title')); ?></strong>
                    <p><?php echo esc_html(jl_t('courier_desc')); ?></p>
                </div>
            </div>
        </div>
    </div>
    <?php
}

add_action('woocommerce_single_product_summary', 'jl_render_single_actions_bar', 15);
function jl_render_single_actions_bar() {
    global $product;
    if (!$product) return;
    $pid       = $product->get_id();
    $uzs_price = (float) wc_get_price_to_display($product);
    $thumb_url = $product->get_image_id() ? wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail') : wc_placeholder_img_src();
    $sku       = (string) $product->get_sku();
    ?>
    <div class="jl-single-actions">
        <button type="button" class="jl-action-pill jl-single-wishlist-btn" data-product-id="<?php echo esc_attr($pid); ?>" data-title="<?php echo esc_attr($product->get_name()); ?>" data-price="<?php echo esc_attr((string) $uzs_price); ?>" data-url="<?php echo esc_attr($product->get_permalink()); ?>" data-img="<?php echo esc_attr($thumb_url); ?>">
            <span class="jl-heart-glyph">♡</span>
            <span class="jl-wish-label">Wishlist</span>
        </button>
        <button type="button" class="jl-action-pill jl-ask-jeweler-btn" data-product-name="<?php echo esc_attr($product->get_name()); ?>" data-product-sku="<?php echo esc_attr($sku); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span>Ask Jeweler</span>
        </button>
        <button type="button" class="jl-action-pill jl-share-btn" data-share-url="<?php echo esc_attr($product->get_permalink()); ?>" data-share-title="<?php echo esc_attr($product->get_name()); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
            <span>Share</span>
        </button>
    </div>
    <?php
}

// AJAX Add to Cart bo'lganda header savatcha sonini jonli yangilash
add_filter('woocommerce_add_to_cart_fragments', 'jl_header_cart_count_fragment');
function jl_header_cart_count_fragment($fragments) {
    $count = function_exists('WC') && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
    $style = $count > 0 ? '' : 'display:none;';
    $fragments['#jlHeaderCartCount'] = '<span class="jl-badge-count" id="jlHeaderCartCount" style="' . esc_attr($style) . '">' . esc_html($count) . '</span>';
    return $fragments;
}

// 7. Mahsulot ichki sahifasida "- 1 +" tugmalari
add_action('woocommerce_before_quantity_input_field', 'jl_qty_minus_button');
function jl_qty_minus_button() {
    if (is_product()) {
        echo '<div class="jl-qty-wrapper"><button type="button" class="jl-qty-btn jl-minus">−</button>';
    }
}

add_action('woocommerce_after_quantity_input_field', 'jl_qty_plus_button');
function jl_qty_plus_button() {
    if (is_product()) {
        echo '<button type="button" class="jl-qty-btn jl-plus">+</button></div>';
    }
}

// 8. Yangi buyurtma tushganda Telegram botga xabar yuborish (HPOS-compatible WC_Order CRUD)
add_action('woocommerce_thankyou', 'jl_notify_telegram_on_order', 10, 1);
function jl_notify_telegram_on_order($order_id) {
    if (!$order_id || !function_exists('wc_get_order')) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order || $order->get_meta('_jl_tg_notified')) {
        return;
    }

    $token   = class_exists('\Aurum\Core\Security\SecurityGuard') ? \Aurum\Core\Security\SecurityGuard::get_secret('AURUM_TG_TOKEN', 'jl_tg_token', '') : get_option('jl_tg_token', '');
    $chat_id = class_exists('\Aurum\Core\Security\SecurityGuard') ? \Aurum\Core\Security\SecurityGuard::get_secret('AURUM_TG_CHAT_ID', 'jl_tg_chat_id', '') : get_option('jl_tg_chat_id', '');
    if (empty($token) || empty($chat_id)) {
        return;
    }

    $items_text = "";
    foreach ($order->get_items() as $item) {
        $items_text .= "• " . $item->get_name() . " (x" . $item->get_quantity() . ")\n";
    }

    $msg  = "💎 *New Jewellery Order #" . $order->get_order_number() . "*\n\n";
    $msg .= "👤 Client: " . $order->get_formatted_billing_full_name() . "\n";
    $msg .= "📞 Phone: " . $order->get_billing_phone() . "\n";
    $msg .= "💳 Payment Method: " . $order->get_payment_method_title() . "\n";
    $msg .= "💰 Total: $" . number_format((float) $order->get_total(), 2, '.', ',') . " USD\n\n";
    $msg .= "💍 *Items:*\n" . $items_text;

    wp_remote_post("https://api.telegram.org/bot{$token}/sendMessage", [
        'body' => [
            'chat_id'    => $chat_id,
            'text'       => $msg,
            'parse_mode' => 'Markdown',
        ]
    ]);

    $order->update_meta_data('_jl_tg_notified', '1');
    $order->save();
    if (function_exists('jl_sync_payment_from_wc_order')) {
        jl_sync_payment_from_wc_order($order);
    }
}

add_action('template_redirect', 'jl_redirect_legacy_uzbek_slugs', 5);
function jl_redirect_legacy_uzbek_slugs() {
    if (is_admin() || wp_doing_ajax()) {
        return;
    }
    $uri_path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    if ($uri_path === '') {
        return;
    }
    $legacy_map = [
        'product-category/uzuklar'      => '/product-category/rings/',
        'product-category/ziraklar'     => '/product-category/earrings/',
        'product-category/bilaguzuklar' => '/product-category/bracelets/',
        'product-category/kulonlar'     => '/product-category/pendants/',
        'product-category/zanjirlar'    => '/product-category/chains/',
        'product-category/aksessuarlar' => '/product-category/accessories/',
        'kontaktlar'                    => '/contact/',
        'biz-haqimizda'                 => '/about/',
        'yetkazib-berish'               => '/delivery-payment/',
        'ommaviy-oferta'                => '/terms-conditions/',
    ];
    if (isset($legacy_map[$uri_path])) {
        $target = home_url($legacy_map[$uri_path]);
        $qs     = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        if ($qs !== '') {
            $target .= '?' . $qs;
        }
        wp_safe_redirect($target, 301);
        exit;
    }
}
