<?php
/**
 * AURUM Store — Single Product Page UI/UX Enhancements
 *
 * Uses official WooCommerce hooks (`woocommerce_before_single_product`,
 * `woocommerce_single_product_summary`, `woocommerce_after_single_product`)
 * cleanly inside the child theme:
 *  - Minimal Breadcrumbs (`Home / Category / Product Name`)
 *  - Stock Availability & On-Sale Discount Badges
 *  - Trust & Service Highlights Strip beneath Buy Box CTA
 *  - Interactive Fullscreen Media Lightbox Markup
 *  - Mobile Sticky Purchase Bar (shown after scrolling past main Buy Box)
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp', 'jl_configure_single_product_layout_hooks', 25);
function jl_configure_single_product_layout_hooks() {
    if (!function_exists('is_product') || !is_product()) {
        return;
    }
    // Remove duplicate default WooCommerce breadcrumb on single product pages
    remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
}

// 0. Wrap ONLY Gallery + Summary inside a dedicated 2-column hero row so sticky gallery cannot overlap Details Tabs or Related Products
add_action('woocommerce_before_single_product_summary', 'jl_open_single_product_hero_grid', 1);
function jl_open_single_product_hero_grid() {
    echo '<div class="jl-sp-hero-grid">';
}

add_action('woocommerce_after_single_product_summary', 'jl_close_single_product_hero_grid', 1);
function jl_close_single_product_hero_grid() {
    echo '</div><!-- /.jl-sp-hero-grid -->';
}

add_filter('woocommerce_product_related_products_heading', function () {
    return 'You May Also Admire';
});

// 1. Minimal Breadcrumbs (`Home / Category / Product Name`)
add_action('woocommerce_before_single_product', 'jl_render_single_product_breadcrumbs', 5);
function jl_render_single_product_breadcrumbs() {
    global $post;
    if (!$post) {
        return;
    }
    $product = function_exists('wc_get_product') ? wc_get_product($post->ID) : null;
    if (!$product instanceof WC_Product) {
        return;
    }

    $terms    = wc_get_product_terms($product->get_id(), 'product_cat', ['orderby' => 'parent', 'order' => 'DESC']);
    $cat_term = !empty($terms) && $terms[0] instanceof WP_Term ? $terms[0] : null;
    $cat_link = $cat_term ? get_term_link($cat_term) : '';
    ?>
    <nav class="jl-sp-breadcrumbs" aria-label="Breadcrumb">
        <a href="<?php echo esc_url(home_url('/')); ?>">Home</a>
        <span class="jl-sp-bc-sep" aria-hidden="true">/</span>
        <?php if ($cat_term && !is_wp_error($cat_link)) : ?>
            <a href="<?php echo esc_url($cat_link); ?>"><?php echo esc_html($cat_term->name); ?></a>
            <span class="jl-sp-bc-sep" aria-hidden="true">/</span>
        <?php endif; ?>
        <span class="jl-sp-bc-current" aria-current="page"><?php echo esc_html($product->get_name()); ?></span>
    </nav>
    <?php
}

// 2. Stock Availability & On-Sale Discount Badge (inside Buy Box Header)
add_action('woocommerce_single_product_summary', 'jl_render_single_stock_and_sale_badges', 6);
function jl_render_single_stock_and_sale_badges() {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $stock_class = 'is-in-stock';
    $stock_label = 'In Stock';

    if (!$product->is_in_stock()) {
        $stock_class = 'is-out-of-stock';
        $stock_label = 'Out of Stock';
    } elseif ($product->managing_stock()) {
        $qty = (int) $product->get_stock_quantity();
        if ($qty > 0 && $qty <= 3) {
            $stock_class = 'is-low-stock';
            $stock_label = sprintf('Low Stock · Only %d left', $qty);
        }
    }

    $discount_pct = 0;
    if ($product->is_on_sale() && $product->is_type('simple')) {
        $reg  = (float) $product->get_regular_price();
        $sale = (float) $product->get_sale_price();
        if ($reg > 0 && $sale > 0 && $sale < $reg) {
            $discount_pct = (int) round((($reg - $sale) / $reg) * 100);
        }
    }

    echo '<div class="jl-sp-status-row">';
    echo '<span class="jl-sp-stock-badge ' . esc_attr($stock_class) . '"><span class="jl-sp-stock-dot" aria-hidden="true"></span>' . esc_html($stock_label) . '</span>';
    if ($discount_pct > 0) {
        echo '<span class="jl-sp-sale-badge">' . esc_html(sprintf('Save %d%%', $discount_pct)) . '</span>';
    } elseif ($product->is_on_sale()) {
        echo '<span class="jl-sp-sale-badge">Special Offer</span>';
    }
    echo '</div>';
}

// 3. Minimal Trust & Service Highlights Strip beneath Buy Box CTA
add_action('woocommerce_single_product_summary', 'jl_render_buybox_trust_strip', 25);
function jl_render_buybox_trust_strip() {
    ?>
    <div class="jl-buybox-trust-strip" aria-label="Client Assurances">
        <div class="jl-buybox-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
            <span>Authentic 585/750</span>
        </div>
        <div class="jl-buybox-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>Secure Payment</span>
        </div>
        <div class="jl-buybox-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
            <span>Fast Delivery · 14d Returns</span>
        </div>
    </div>
    <?php
}

// 4. Fullscreen Product Media Lightbox & Mobile Sticky Purchase Bar
add_action('woocommerce_after_single_product', 'jl_render_single_product_lightbox_and_sticky_bar', 20);
function jl_render_single_product_lightbox_and_sticky_bar() {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $price_html = $product->get_price_html();
    $thumb_url  = $product->get_image_id() ? wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') : wc_placeholder_img_src();
    $can_buy    = $product->is_purchasable() && $product->is_in_stock();
    ?>
    <!-- Fullscreen Gallery Lightbox -->
    <div class="jl-sp-lightbox" id="jlSpLightbox" role="dialog" aria-modal="true" aria-label="Product Image Lightbox" aria-hidden="true">
        <button type="button" class="jl-sp-lb-close" id="jlSpLbClose" aria-label="Close lightbox">×</button>
        <button type="button" class="jl-sp-lb-nav jl-sp-lb-prev" id="jlSpLbPrev" aria-label="Previous image">‹</button>
        <div class="jl-sp-lb-stage">
            <img src="" alt="<?php echo esc_attr($product->get_name()); ?>" id="jlSpLbImg">
            <div class="jl-sp-lb-counter" id="jlSpLbCounter"></div>
        </div>
        <button type="button" class="jl-sp-lb-nav jl-sp-lb-next" id="jlSpLbNext" aria-label="Next image">›</button>
    </div>

    <!-- Mobile Sticky Purchase Bar -->
    <?php if ($can_buy) : ?>
        <div class="jl-mobile-sticky-bar" id="jlMobileStickyBar" aria-hidden="true">
            <div class="jl-mobile-sticky-bar__info">
                <img src="<?php echo esc_url($thumb_url); ?>" alt="" class="jl-mobile-sticky-bar__thumb">
                <div class="jl-mobile-sticky-bar__meta">
                    <span class="jl-mobile-sticky-bar__title"><?php echo esc_html($product->get_name()); ?></span>
                    <span class="jl-mobile-sticky-bar__price"><?php echo wp_kses_post($price_html); ?></span>
                </div>
            </div>
            <button type="button" class="jl-mobile-sticky-bar__cta" id="jlMobileStickyAddBtn">
                <?php echo esc_html($product->single_add_to_cart_text()); ?>
            </button>
        </div>
    <?php endif; ?>
    <?php
}
