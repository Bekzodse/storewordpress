<?php
/**
 * AURUM Store — Single Product Page UI/UX Enhancements (Haute Joaillerie Edition)
 *
 * Uses official WooCommerce hooks cleanly inside the child theme:
 *  - Editorial Breadcrumbs bar (`Home / Category / Product Name` + `Back to Category`)
 *  - Dedicated 2-column Hero Vitrine Grid (`.jl-sp-hero-grid` -> `.jl-sp-gallery-col` + `.summary`)
 *  - Signature Atelier Piece Bar beneath the product gallery inside the sticky left column
 *  - Quick Atelier Attributes Strip directly above Add to Cart CTA
 *  - Stock Availability & On-Sale Discount Badges
 *  - Refined Client Assurances Footer Strip beneath Buy Box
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
    // Remove duplicate default WooCommerce breadcrumb & floating sale flash on single product pages
    remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
    remove_action('woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10);
}

// 0. Wrap Gallery + Summary inside a dedicated 2-column hero row so sticky vitrine never overlaps Details Tabs
add_action('woocommerce_before_single_product_summary', 'jl_open_single_product_hero_grid', 1);
function jl_open_single_product_hero_grid() {
    echo '<div class="jl-sp-hero-grid">';
}

add_action('woocommerce_before_single_product_summary', 'jl_open_single_product_gallery_col', 5);
function jl_open_single_product_gallery_col() {
    echo '<div class="jl-sp-gallery-col">';
}

add_action('woocommerce_before_single_product_summary', 'jl_render_gallery_atelier_bar_and_close', 25);
function jl_render_gallery_atelier_bar_and_close() {
    global $product;
    if ($product instanceof WC_Product) {
        $proba    = function_exists('jl_get_product_proba') ? jl_get_product_proba($product) : '';
        $weight   = $product->has_weight() ? trim((string) $product->get_weight()) . ' g' : '';
        $material = trim((string) $product->get_attribute('Material'));
        if ($material !== '' && function_exists('jl_translate_attr_value')) {
            $material = jl_translate_attr_value($material);
        }
        $hallmark_val = $proba !== '' ? $proba . ' Certified' : 'Assay Verified';
        $metal_val    = $material !== '' ? $material : 'Fine Gold';
        ?>
        <div class="jl-sp-vitrine-bar" aria-label="Atelier Verification Summary">
            <div class="jl-sp-vitrine-item">
                <span class="jl-sp-vitrine-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                </span>
                <div>
                    <small>Hallmark</small>
                    <strong><?php echo esc_html($hallmark_val); ?></strong>
                </div>
            </div>
            <?php if ($weight !== '') : ?>
                <div class="jl-sp-vitrine-item">
                    <span class="jl-sp-vitrine-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4l2.5 2.5"/></svg>
                    </span>
                    <div>
                        <small>Net Weight</small>
                        <strong><?php echo esc_html($weight); ?></strong>
                    </div>
                </div>
            <?php endif; ?>
            <div class="jl-sp-vitrine-item">
                <span class="jl-sp-vitrine-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 13L2 9Z"/><path d="M11 3 8 9l4 13 4-13-3-6"/><path d="M2 9h20"/></svg>
                </span>
                <div>
                    <small>Metal</small>
                    <strong><?php echo esc_html($metal_val); ?></strong>
                </div>
            </div>
            <div class="jl-sp-vitrine-item">
                <span class="jl-sp-vitrine-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                </span>
                <div>
                    <small>Presentation</small>
                    <strong>Velvet Box</strong>
                </div>
            </div>
        </div>
        <?php
    }
    echo '</div><!-- /.jl-sp-gallery-col -->';
}

add_action('woocommerce_after_single_product_summary', 'jl_close_single_product_hero_grid', 1);
function jl_close_single_product_hero_grid() {
    echo '</div><!-- /.jl-sp-hero-grid -->';
}

add_filter('woocommerce_product_related_products_heading', function () {
    return 'You May Also Admire';
});

// 1. Editorial Breadcrumbs Bar (`Home / Category / Product Name` + `Back to Category`)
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
    $back_url = ($cat_term && !is_wp_error($cat_link)) ? $cat_link : home_url('/');
    $back_lbl = $cat_term ? sprintf('Back to %s', $cat_term->name) : 'Back to Collection';
    ?>
    <div class="jl-sp-top-nav">
        <nav class="jl-sp-breadcrumbs" aria-label="Breadcrumb">
            <a href="<?php echo esc_url(home_url('/')); ?>">Home</a>
            <span class="jl-sp-bc-sep" aria-hidden="true">›</span>
            <?php if ($cat_term && !is_wp_error($cat_link)) : ?>
                <a href="<?php echo esc_url($cat_link); ?>"><?php echo esc_html($cat_term->name); ?></a>
                <span class="jl-sp-bc-sep" aria-hidden="true">›</span>
            <?php endif; ?>
            <span class="jl-sp-bc-current" aria-current="page"><?php echo esc_html($product->get_name()); ?></span>
        </nav>
        <a href="<?php echo esc_url($back_url); ?>" class="jl-sp-back-link">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            <span><?php echo esc_html($back_lbl); ?></span>
        </a>
    </div>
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

// 2.5 Quick Atelier Specs Strip directly above Add to Cart CTA
add_action('woocommerce_before_add_to_cart_form', 'jl_render_buybox_quick_facts', 10);
function jl_render_buybox_quick_facts() {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $proba    = function_exists('jl_get_product_proba') ? jl_get_product_proba($product) : '';
    $weight   = $product->has_weight() ? trim((string) $product->get_weight()) . ' g' : '';
    $material = trim((string) $product->get_attribute('Material'));
    $stone    = trim((string) $product->get_attribute('Tosh'));

    if ($material !== '' && function_exists('jl_translate_attr_value')) {
        $material = jl_translate_attr_value($material);
    }
    if ($stone !== '' && function_exists('jl_translate_attr_value')) {
        $stone = jl_translate_attr_value($stone);
    }

    $facts = [];
    if ($material !== '') {
        $facts[] = ['label' => 'Metal', 'value' => $material];
    }
    if ($proba !== '') {
        $facts[] = ['label' => 'Purity', 'value' => $proba . ' Gold'];
    }
    if ($weight !== '') {
        $facts[] = ['label' => 'Weight', 'value' => $weight];
    }
    if ($stone !== '') {
        $facts[] = ['label' => 'Stone', 'value' => $stone];
    }

    if (empty($facts)) {
        return;
    }
    ?>
    <div class="jl-sp-quick-facts" aria-label="Piece At-a-Glance Specifications">
        <?php foreach (array_slice($facts, 0, 4) as $fact) : ?>
            <div class="jl-sp-quick-fact">
                <span class="jl-sp-qf-label"><?php echo esc_html($fact['label']); ?></span>
                <strong class="jl-sp-qf-val"><?php echo esc_html($fact['value']); ?></strong>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

// 3. Minimal Trust & Service Highlights Strip beneath Buy Box CTA
add_action('woocommerce_single_product_summary', 'jl_render_buybox_trust_strip', 25);
function jl_render_buybox_trust_strip() {
    ?>
    <div class="jl-buybox-trust-strip" aria-label="Client Assurances">
        <div class="jl-buybox-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
            <span>Authentic 585/750</span>
        </div>
        <div class="jl-buybox-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>Secure Payment</span>
        </div>
        <div class="jl-buybox-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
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
            <div class="jl-sp-lb-meta">
                <span class="jl-sp-lb-title"><?php echo esc_html($product->get_name()); ?></span>
                <span class="jl-sp-lb-counter" id="jlSpLbCounter"></span>
            </div>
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
