<?php
/**
 * AURUM Store — Modern Single Product Description, Specs & Shipping/Returns Section
 *
 * Uses official WooCommerce hooks (`woocommerce_product_tabs` &
 * `woocommerce_after_single_product_summary`) to replace dated default tabs with:
 *  - Minimal bordered desktop tabs converting cleanly to animated accordions on mobile
 *  - Constrained rich-text reading typography (line-height 1.65, styled WP editor HTML)
 *  - Scannable Key Highlights with minimal icons
 *  - Two-column Specifications / Details grid (auto-hidden when empty)
 *  - Shipping & Returns summary linked to policy pages
 *  - Mobile "Read more / Show less" toggle for long descriptions
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp', 'jl_setup_modern_product_details_hooks', 25);
function jl_setup_modern_product_details_hooks() {
    if (!function_exists('is_product') || !is_product()) {
        return;
    }
    remove_action('woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10);
    add_action('woocommerce_after_single_product_summary', 'jl_render_modern_product_details', 10);
}

add_filter('woocommerce_product_tabs', 'jl_filter_modern_product_tabs', 98);
function jl_filter_modern_product_tabs($tabs) {
    global $product;
    if (!$product instanceof WC_Product) {
        return $tabs;
    }

    $modern_tabs = [];
    $raw_desc    = trim((string) $product->get_description());
    $highlights  = jl_extract_product_key_highlights($product);

    if ($raw_desc !== '' || !empty($highlights)) {
        $modern_tabs['description'] = [
            'title'    => 'Description & Key Highlights',
            'priority' => 10,
            'callback' => 'jl_render_product_tab_description',
        ];
    }

    $specs = jl_collect_product_specifications($product);
    if (!empty($specs)) {
        $modern_tabs['specifications'] = [
            'title'    => 'Specifications / Details',
            'priority' => 20,
            'callback' => 'jl_render_product_tab_specifications',
        ];
    }

    $modern_tabs['shipping_returns'] = [
        'title'    => 'Shipping & Returns',
        'priority' => 30,
        'callback' => 'jl_render_product_tab_shipping_returns',
    ];

    if (isset($tabs['reviews']) && comments_open($product->get_id()) && (int) $product->get_review_count() > 0) {
        $modern_tabs['reviews'] = $tabs['reviews'];
    }

    return $modern_tabs;
}

function jl_collect_product_specifications(WC_Product $product): array {
    $specs = [];

    if ($product->has_weight()) {
        $specs[] = [
            'label' => 'Weight',
            'value' => wc_format_weight((float) $product->get_weight()),
        ];
    }

    if ($product->has_dimensions()) {
        $dims = wc_format_dimensions($product->get_dimensions(false));
        if ($dims !== '' && $dims !== 'N/A') {
            $specs[] = [
                'label' => 'Dimensions',
                'value' => $dims,
            ];
        }
    }

    foreach ($product->get_attributes() as $attribute) {
        if (!$attribute instanceof WC_Product_Attribute) {
            continue;
        }
        $label = wc_attribute_label($attribute->get_name(), $product);
        $vals  = $attribute->is_taxonomy()
            ? wc_get_product_terms($product->get_id(), $attribute->get_name(), ['fields' => 'names'])
            : $attribute->get_options();
        $val_str = trim(implode(', ', array_filter(array_map('strval', (array) $vals))));
        if ($val_str === '') {
            continue;
        }
        if (function_exists('jl_translate_attr_value')) {
            $val_str = jl_translate_attr_value($val_str);
        }
        $specs[] = [
            'label' => $label,
            'value' => $val_str,
        ];
    }

    if ($product->get_sku() !== '') {
        $specs[] = [
            'label' => 'SKU / Article',
            'value' => (string) $product->get_sku(),
        ];
    }

    if (!empty($specs)) {
        $specs[] = [
            'label' => 'Availability',
            'value' => $product->is_in_stock() ? 'In Stock — Ready to Dispatch' : 'Made to Order',
        ];
    }

    return $specs;
}

function jl_extract_product_key_highlights(WC_Product $product): array {
    $items = [];
    $proba    = function_exists('jl_get_product_proba') ? jl_get_product_proba($product) : '';
    $material = trim((string) $product->get_attribute('Material'));
    if ($material !== '' && function_exists('jl_translate_attr_value')) {
        $material = jl_translate_attr_value($material);
    }
    if ($proba !== '') {
        $items[] = [
            'icon'  => 'hallmark',
            'title' => $material !== '' ? sprintf('Certified %s · %s', $proba, $material) : sprintf('Certified %s Hallmark', $proba),
            'text'  => 'Assay-hallmarked precious metal purity verified prior to dispatch.',
        ];
    }
    if ($product->has_weight()) {
        $items[] = [
            'icon'  => 'scale',
            'title' => sprintf('%s g Precision Weight', $product->get_weight()),
            'text'  => 'Individually weighed and documented on your piece certificate.',
        ];
    }
    $stone = trim((string) $product->get_attribute('Tosh'));
    if ($stone !== '') {
        if (function_exists('jl_translate_attr_value')) {
            $stone = jl_translate_attr_value($stone);
        }
        $items[] = [
            'icon'  => 'gem',
            'title' => sprintf('Hand-Set %s', $stone),
            'text'  => 'Selected for clarity, brilliance, and secure setting longevity.',
        ];
    }
    $items[] = [
        'icon'  => 'box',
        'title' => 'Velvet Gift Presentation',
        'text'  => 'Delivered in signature burgundy velvet box with authenticity card.',
    ];
    return array_slice($items, 0, 4);
}

function jl_pd_highlight_svg(string $type): string {
    switch ($type) {
        case 'hallmark':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>';
        case 'gem':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12l4 6-10 13L2 9Z"/><path d="M11 3 8 9l4 13 4-13-3-6"/><path d="M2 9h20"/></svg>';
        case 'scale':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4l2.5 2.5"/></svg>';
        default:
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>';
    }
}

function jl_render_product_tab_description() {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $raw_desc   = trim((string) $product->get_description());
    $highlights = jl_extract_product_key_highlights($product);
    $rich_html  = wpautop(wptexturize(do_shortcode(wp_kses_post($raw_desc))));
    ?>
    <div class="jl-pd-desc-layout">
        <?php if ($raw_desc !== '') : ?>
            <div class="jl-pd-desc-col">
                <div class="jl-pd-narrative-head">
                    <span class="jl-pd-kicker">ARTISAN NARRATIVE</span>
                    <h3 class="jl-pd-narrative-title"><?php echo esc_html($product->get_name()); ?></h3>
                </div>
                <div class="jl-pd-rich-wrap" id="jlPdRichWrap" data-collapsed="true">
                    <div class="jl-pd-rich-content">
                        <?php echo wp_kses_post($rich_html); ?>
                    </div>
                </div>
                <button type="button" class="jl-pd-readmore-btn" id="jlPdReadMoreBtn" aria-expanded="false" hidden>
                    <span>Read more</span>
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="jl-pd-included-strip" aria-label="Included With Your Piece">
                    <div class="jl-pd-included-item">
                        <span class="jl-pd-included-dot" aria-hidden="true">◆</span>
                        <div>
                            <strong>Official Assay Stamp</strong>
                            <span>Verified gold hallmark</span>
                        </div>
                    </div>
                    <div class="jl-pd-included-item">
                        <span class="jl-pd-included-dot" aria-hidden="true">◆</span>
                        <div>
                            <strong>Certificate of Authenticity</strong>
                            <span>Weight &amp; stone passport</span>
                        </div>
                    </div>
                    <div class="jl-pd-included-item">
                        <span class="jl-pd-included-dot" aria-hidden="true">◆</span>
                        <div>
                            <strong>Velvet Gift Box</strong>
                            <span>Complimentary presentation</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($highlights)) : ?>
            <aside class="jl-pd-highlights" aria-label="Key Highlights">
                <h3 class="jl-pd-highlights__title">Key Highlights</h3>
                <ul class="jl-pd-highlights__list">
                    <?php foreach ($highlights as $hl) : ?>
                        <li class="jl-pd-highlight-item">
                            <span class="jl-pd-highlight-icon"><?php echo jl_pd_highlight_svg($hl['icon']); ?></span>
                            <div>
                                <strong><?php echo esc_html($hl['title']); ?></strong>
                                <p><?php echo esc_html($hl['text']); ?></p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </aside>
        <?php endif; ?>
    </div>
    <?php
}

function jl_render_product_tab_specifications() {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }
    $specs = jl_collect_product_specifications($product);
    if (empty($specs)) {
        return;
    }
    ?>
    <div class="jl-pd-spec-grid" role="list">
        <?php foreach ($specs as $item) : ?>
            <div class="jl-pd-spec-cell" role="listitem">
                <span class="jl-pd-spec-label"><?php echo esc_html($item['label']); ?></span>
                <span class="jl-pd-spec-value"><?php echo esc_html($item['value']); ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

function jl_render_product_tab_shipping_returns() {
    $shipping_url = function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('shipping-policy') : home_url('/shipping-policy/');
    $refund_url   = function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('refund-policy') : home_url('/refund-policy/');
    ?>
    <div class="jl-pd-policy-grid">
        <div class="jl-pd-policy-card">
            <div class="jl-pd-policy-head">
                <span class="jl-pd-policy-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13" rx="2"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                </span>
                <div>
                    <h4>Insured Courier &amp; Boutique Pickup</h4>
                    <span class="jl-pd-policy-tag">24h Tashkent • 1–2 Days Nationwide</span>
                </div>
            </div>
            <p>All orders are dispatched in discreet, insured packaging with real-time tracking, or prepared for complimentary same-day collection at our Tashkent salons.</p>
            <a href="<?php echo esc_url($shipping_url); ?>" class="jl-pd-policy-link">View Shipping Policy →</a>
        </div>

        <div class="jl-pd-policy-card">
            <div class="jl-pd-policy-head">
                <span class="jl-pd-policy-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                </span>
                <div>
                    <h4>14-Day Returns &amp; 30-Day Exchange</h4>
                    <span class="jl-pd-policy-tag">Hassle-Free Client Guarantee</span>
                </div>
            </div>
            <p>Unworn pieces with intact security tags, hallmark certificate, and velvet presentation box qualify for a full refund within 14 days or exchange within 30 days.</p>
            <a href="<?php echo esc_url($refund_url); ?>" class="jl-pd-policy-link">View Refund Policy →</a>
        </div>
    </div>
    <?php
}

function jl_render_modern_product_details() {
    $product_tabs = apply_filters('woocommerce_product_tabs', []);
    if (empty($product_tabs)) {
        return;
    }

    $keys      = array_keys($product_tabs);
    $first_key = (string) reset($keys);
    ?>
    <section class="jl-product-details-section" id="jlProductDetailsSection" aria-label="Product Details">
        <div class="jl-pd-tablist" role="tablist">
            <?php foreach ($product_tabs as $key => $product_tab) :
                $is_first = ($key === $first_key);
                $tab_id   = 'jl-pd-tab-' . sanitize_html_class((string) $key);
                $panel_id = 'jl-pd-panel-' . sanitize_html_class((string) $key);
            ?>
                <button
                    type="button"
                    class="jl-pd-tab<?php echo $is_first ? ' is-active' : ''; ?>"
                    id="<?php echo esc_attr($tab_id); ?>"
                    role="tab"
                    aria-selected="<?php echo $is_first ? 'true' : 'false'; ?>"
                    aria-controls="<?php echo esc_attr($panel_id); ?>"
                    data-pd-target="<?php echo esc_attr((string) $key); ?>"
                >
                    <?php echo esc_html(wp_strip_all_tags((string) apply_filters('woocommerce_product_' . $key . '_tab_title', $product_tab['title'], $key))); ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="jl-pd-panels">
            <?php foreach ($product_tabs as $key => $product_tab) :
                $is_first = ($key === $first_key);
                $tab_id   = 'jl-pd-tab-' . sanitize_html_class((string) $key);
                $panel_id = 'jl-pd-panel-' . sanitize_html_class((string) $key);
                $title    = wp_strip_all_tags((string) apply_filters('woocommerce_product_' . $key . '_tab_title', $product_tab['title'], $key));
            ?>
                <article
                    class="jl-pd-item<?php echo $is_first ? ' is-open' : ''; ?>"
                    data-pd-key="<?php echo esc_attr((string) $key); ?>"
                >
                    <button
                        type="button"
                        class="jl-pd-accordion-trigger"
                        aria-expanded="<?php echo $is_first ? 'true' : 'false'; ?>"
                        aria-controls="<?php echo esc_attr($panel_id); ?>"
                        data-pd-accordion="<?php echo esc_attr((string) $key); ?>"
                    >
                        <span><?php echo esc_html($title); ?></span>
                        <span class="jl-pd-accordion-chevron" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                        </span>
                    </button>

                    <div
                        class="jl-pd-panel"
                        id="<?php echo esc_attr($panel_id); ?>"
                        role="tabpanel"
                        aria-labelledby="<?php echo esc_attr($tab_id); ?>"
                    >
                        <div class="jl-pd-panel-inner">
                            <?php
                            if (isset($product_tab['callback']) && is_callable($product_tab['callback'])) {
                                call_user_func($product_tab['callback'], $key, $product_tab);
                            }
                            ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}
