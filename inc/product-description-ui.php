<?php
/**
 * AURUM Store — Maison Atelier Single Product Details, Passport, Care & Boutiques Section
 *
 * Uses official WooCommerce hooks (`woocommerce_product_tabs` &
 * `woocommerce_after_single_product_summary`) to deliver a Haute Joaillerie dossier:
 *  - Architectural desktop tabs with bespoke icons converting cleanly to mobile accordions
 *  - Tab 1: Artisan Narrative + Provenance Strip + Royal Velvet Burgundy Key Highlights Card
 *  - Tab 2: Technical Specifications Ledger + Embossed AURUM Piece Passport Preview
 *  - Tab 3: Category-Aware Sizing Guide (Rings / Chains / Bracelets / Watches / Earrings) + Gold Care Ritual
 *  - Tab 4: Insured Courier, 14d Returns / 30d Exchange & Live DB Tashkent Boutiques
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
            'title'    => 'Craftsmanship & Story',
            'priority' => 10,
            'callback' => 'jl_render_product_tab_description',
        ];
    }

    $specs = jl_collect_product_specifications($product);
    if (!empty($specs)) {
        $modern_tabs['specifications'] = [
            'title'    => 'Specifications & Passport',
            'priority' => 20,
            'callback' => 'jl_render_product_tab_specifications',
        ];
    }

    $modern_tabs['care_sizing'] = [
        'title'    => 'Sizing & Care Guide',
        'priority' => 25,
        'callback' => 'jl_render_product_tab_care_sizing',
    ];

    $modern_tabs['shipping_returns'] = [
        'title'    => 'Delivery & Returns',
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
        $raw_label = wc_attribute_label($attribute->get_name(), $product);
        $lower     = mb_strtolower($raw_label);
        if ($lower === 'proba') {
            $label = 'Hallmark';
        } elseif ($lower === 'tosh') {
            $label = 'Stone';
        } elseif ($lower === 'material') {
            $label = 'Material';
        } else {
            $label = $raw_label;
        }

        $vals = $attribute->is_taxonomy()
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
    $items    = [];
    $proba    = function_exists('jl_get_product_proba') ? jl_get_product_proba($product) : '';
    $material = trim((string) $product->get_attribute('Material'));
    if ($material !== '' && function_exists('jl_translate_attr_value')) {
        $material = jl_translate_attr_value($material);
    }
    if ($proba !== '') {
        $items[] = [
            'icon'  => 'hallmark',
            'title' => $material !== '' ? sprintf('Certified %s · %s', $proba, $material) : sprintf('Certified %s Hallmark', $proba),
            'text'  => 'State assay-hallmarked precious metal purity verified before dispatch.',
        ];
    }
    if ($product->has_weight()) {
        $items[] = [
            'icon'  => 'scale',
            'title' => sprintf('%s g Precision Weight', $product->get_weight()),
            'text'  => 'Individually calibrated and inscribed on your numbered passport.',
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
            'text'  => 'Selected for clarity, optical brilliance, and secure setting longevity.',
        ];
    }
    $items[] = [
        'icon'  => 'box',
        'title' => 'Signature Atelier Presentation',
        'text'  => 'Presented in our royal burgundy velvet box with complimentary boutique polishing.',
    ];
    return array_slice($items, 0, 4);
}

function jl_pd_highlight_svg(string $type): string {
    switch ($type) {
        case 'hallmark':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>';
        case 'gem':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12l4 6-10 13L2 9Z"/><path d="M11 3 8 9l4 13 4-13-3-6"/><path d="M2 9h20"/></svg>';
        case 'scale':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4l2.5 2.5"/></svg>';
        default:
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>';
    }
}

function jl_pd_tab_icon_svg(string $key): string {
    switch ($key) {
        case 'description':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2.6 5.3 5.9.9-4.3 4.2 1 5.9L12 16.5 6.8 19.3l1-5.9-4.3-4.2 5.9-.9L12 3z"/></svg>';
        case 'specifications':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6"/><path d="M9 16h4"/></svg>';
        case 'care_sizing':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.4 2.4 0 0 1 0-3.4l2.6-2.6a2.4 2.4 0 0 1 3.4 0Z"/><path d="m14.5 12.5 2-2"/><path d="m11.5 9.5 2-2"/><path d="m8.5 6.5 2-2"/><path d="m17.5 15.5 2-2"/></svg>';
        case 'shipping_returns':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="2"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';
        default:
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>';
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
                    <span class="jl-pd-kicker"><span class="jl-pd-kicker-gem" aria-hidden="true">◆</span> ARTISAN NARRATIVE</span>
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

                <div class="jl-pd-included-block">
                    <div class="jl-pd-included-heading">Included With Every Piece</div>
                    <div class="jl-pd-included-strip" aria-label="Included With Your Piece">
                        <div class="jl-pd-included-item">
                            <span class="jl-pd-included-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                            </span>
                            <div>
                                <strong>Official Assay Stamp</strong>
                                <span>Verified gold hallmark</span>
                            </div>
                        </div>
                        <div class="jl-pd-included-item">
                            <span class="jl-pd-included-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
                            </span>
                            <div>
                                <strong>Piece Passport</strong>
                                <span>Weight &amp; stone certificate</span>
                            </div>
                        </div>
                        <div class="jl-pd-included-item">
                            <span class="jl-pd-included-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                            </span>
                            <div>
                                <strong>Velvet Gift Box</strong>
                                <span>Signature presentation</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($highlights)) : ?>
            <aside class="jl-pd-highlights" aria-label="Key Highlights">
                <div class="jl-pd-highlights__head">
                    <span class="jl-pd-highlights__eyebrow">SIGNATURE HALLMARKS</span>
                    <h3 class="jl-pd-highlights__title">Key Highlights</h3>
                </div>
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
                <div class="jl-pd-highlights__seal">
                    <span aria-hidden="true">◆</span>
                    <span>Hand-Inspected by AURUM Master Jewelers</span>
                    <span aria-hidden="true">◆</span>
                </div>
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

    $proba    = function_exists('jl_get_product_proba') ? jl_get_product_proba($product) : '';
    $weight   = $product->has_weight() ? wc_format_weight((float) $product->get_weight()) : 'Calibrated per piece';
    $material = trim((string) $product->get_attribute('Material'));
    $stone    = trim((string) $product->get_attribute('Tosh'));
    if ($material !== '' && function_exists('jl_translate_attr_value')) {
        $material = jl_translate_attr_value($material);
    }
    if ($stone !== '' && function_exists('jl_translate_attr_value')) {
        $stone = jl_translate_attr_value($stone);
    }
    $sku = $product->get_sku() ?: ('AUR-' . $product->get_id());
    ?>
    <div class="jl-pd-spec-layout">
        <div class="jl-pd-spec-col">
            <div class="jl-pd-subhead">
                <span class="jl-pd-kicker"><span class="jl-pd-kicker-gem" aria-hidden="true">◆</span> TECHNICAL DOSSIER</span>
                <h4 class="jl-pd-subhead-title">Measured Craftsmanship &amp; Attributes</h4>
            </div>
            <div class="jl-pd-spec-grid" role="list">
                <?php foreach ($specs as $item) : ?>
                    <div class="jl-pd-spec-cell" role="listitem">
                        <span class="jl-pd-spec-label"><?php echo esc_html($item['label']); ?></span>
                        <span class="jl-pd-spec-value"><?php echo esc_html($item['value']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <aside class="jl-pd-passport-card" aria-label="Certificate of Authenticity Preview">
            <div class="jl-pd-passport-inner">
                <div class="jl-pd-passport-crest">
                    <span class="jl-pd-passport-monogram">AURUM</span>
                    <span class="jl-pd-passport-sub">CERTIFICATE OF AUTHENTICITY</span>
                </div>
                <div class="jl-pd-passport-rows">
                    <div class="jl-pd-passport-row">
                        <span>Article No.</span>
                        <strong><?php echo esc_html($sku); ?></strong>
                    </div>
                    <div class="jl-pd-passport-row">
                        <span>Hallmark Purity</span>
                        <strong><?php echo esc_html($proba !== '' ? $proba . ' Official Stamp' : 'Assay Certified'); ?></strong>
                    </div>
                    <div class="jl-pd-passport-row">
                        <span>Verified Weight</span>
                        <strong><?php echo esc_html($weight); ?></strong>
                    </div>
                    <?php if ($material !== '') : ?>
                        <div class="jl-pd-passport-row">
                            <span>Precious Metal</span>
                            <strong><?php echo esc_html($material); ?></strong>
                        </div>
                    <?php endif; ?>
                    <?php if ($stone !== '') : ?>
                        <div class="jl-pd-passport-row">
                            <span>Gemstone Setting</span>
                            <strong><?php echo esc_html($stone); ?></strong>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="jl-pd-passport-foot">
                    <span>◆ Assay Verified</span>
                    <span>Tashkent Maison</span>
                </div>
            </div>
        </aside>
    </div>
    <?php
}

function jl_render_product_tab_care_sizing() {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $terms = wc_get_product_terms($product->get_id(), 'product_cat', ['fields' => 'slugs']);
    $slugs = array_map('strtolower', is_array($terms) ? $terms : []);
    $is_ring     = !empty(array_intersect($slugs, ['rings', 'uzuklar']));
    $is_chain    = !empty(array_intersect($slugs, ['chains', 'pendants', 'zanjirlar', 'kulonlar']));
    $is_wrist    = !empty(array_intersect($slugs, ['bracelets', 'watches', 'bilaguzuklar']));
    ?>
    <div class="jl-pd-care-layout">
        <div class="jl-pd-sizing-col">
            <div class="jl-pd-subhead">
                <span class="jl-pd-kicker"><span class="jl-pd-kicker-gem" aria-hidden="true">◆</span> FIT &amp; PROPORTIONS</span>
                <?php if ($is_ring) : ?>
                    <h4 class="jl-pd-subhead-title">Ring Sizing Guide</h4>
                <?php elseif ($is_chain) : ?>
                    <h4 class="jl-pd-subhead-title">Necklace &amp; Chain Length Guide</h4>
                <?php elseif ($is_wrist) : ?>
                    <h4 class="jl-pd-subhead-title">Wrist Fit &amp; Sizing Guide</h4>
                <?php else : ?>
                    <h4 class="jl-pd-subhead-title">Proportions &amp; Comfort Fit</h4>
                <?php endif; ?>
            </div>

            <?php if ($is_ring) : ?>
                <p class="jl-pd-care-lead">Measure your finger at room temperature in the evening for the most comfortable fit. Complimentary first-time sizing consultation is available at our Tashkent boutiques.</p>
                <div class="jl-pd-size-table-wrap">
                    <table class="jl-pd-size-table">
                        <thead>
                            <tr>
                                <th>UZ / RU Size</th>
                                <th>US Size</th>
                                <th>Inner Diameter</th>
                                <th>Circumference</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>16.0</strong></td><td>5.5</td><td>16.0 mm</td><td>50.3 mm</td></tr>
                            <tr><td><strong>16.5</strong></td><td>6.0</td><td>16.5 mm</td><td>51.9 mm</td></tr>
                            <tr><td><strong>17.0</strong></td><td>6.5</td><td>17.0 mm</td><td>53.4 mm</td></tr>
                            <tr><td><strong>17.5</strong></td><td>7.25</td><td>17.5 mm</td><td>55.0 mm</td></tr>
                            <tr><td><strong>18.0</strong></td><td>8.0</td><td>18.0 mm</td><td>56.5 mm</td></tr>
                            <tr><td><strong>18.5</strong></td><td>8.5</td><td>18.5 mm</td><td>58.1 mm</td></tr>
                        </tbody>
                    </table>
                </div>
            <?php elseif ($is_chain) : ?>
                <p class="jl-pd-care-lead">Select the drape that complements your neckline. Our stylists can also pair custom clasp extensions upon request.</p>
                <div class="jl-pd-size-table-wrap">
                    <table class="jl-pd-size-table">
                        <thead>
                            <tr>
                                <th>Style</th>
                                <th>Length</th>
                                <th>Placement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>Collar / Choker</strong></td><td>40 cm</td><td>Rests gracefully at the collarbone</td></tr>
                            <tr><td><strong>Princess</strong></td><td>45 cm</td><td>Signature everyday neckline drop</td></tr>
                            <tr><td><strong>Matinee</strong></td><td>50 cm</td><td>Ideal for pendants and layering</td></tr>
                            <tr><td><strong>Opera</strong></td><td>55 – 60 cm</td><td>Elongated evening silhouette</td></tr>
                        </tbody>
                    </table>
                </div>
            <?php elseif ($is_wrist) : ?>
                <p class="jl-pd-care-lead">Measure snugly above the wrist bone and add 1.0–1.5 cm for fluid articulation and comfortable clasp closure.</p>
                <div class="jl-pd-size-table-wrap">
                    <table class="jl-pd-size-table">
                        <thead>
                            <tr>
                                <th>Size</th>
                                <th>Wrist Measure</th>
                                <th>Recommended Piece Length</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>Small (S)</strong></td><td>14.5 – 15.5 cm</td><td>16.5 – 17.0 cm</td></tr>
                            <tr><td><strong>Medium (M)</strong></td><td>16.0 – 17.0 cm</td><td>17.5 – 18.5 cm</td></tr>
                            <tr><td><strong>Large (L)</strong></td><td>17.5 – 18.5 cm</td><td>19.0 – 20.0 cm</td></tr>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <p class="jl-pd-care-lead">Every AURUM piece is balanced for effortless day-to-evening comfort, with precision-tested clasps and smooth hypoallergenic 585/750 gold finishing.</p>
                <div class="jl-pd-fit-notes">
                    <div class="jl-pd-fit-note">
                        <strong>Balanced Weight Distribution</strong>
                        <span>Engineered for secure, comfortable wear throughout celebrations and daily styling.</span>
                    </div>
                    <div class="jl-pd-fit-note">
                        <strong>Complimentary Salon Adjustment</strong>
                        <span>Visit our Tashkent specialists anytime for clasp tension checks and fit tuning.</span>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <aside class="jl-pd-care-col" aria-label="Precious Metal & Stone Care Ritual">
            <div class="jl-pd-subhead">
                <span class="jl-pd-kicker"><span class="jl-pd-kicker-gem" aria-hidden="true">◆</span> MAISON CARE RITUAL</span>
                <h4 class="jl-pd-subhead-title">Preserving Lasting Brilliance</h4>
            </div>
            <ol class="jl-pd-care-steps">
                <li>
                    <span class="jl-pd-step-num">01</span>
                    <div>
                        <strong>Last On, First Off</strong>
                        <p>Apply fragrances, cosmetics, and lotions before wearing fine gold; remove before swimming or vigorous exercise.</p>
                    </div>
                </li>
                <li>
                    <span class="jl-pd-step-num">02</span>
                    <div>
                        <strong>Gentle Warm Rinse</strong>
                        <p>Refresh radiance using lukewarm water, a drop of mild soap, and a soft lint-free microfiber cloth.</p>
                    </div>
                </li>
                <li>
                    <span class="jl-pd-step-num">03</span>
                    <div>
                        <strong>Separate Velvet Storage</strong>
                        <p>Store individually inside your AURUM velvet box to protect mirror-polished gold surfaces from micro-scratches.</p>
                    </div>
                </li>
            </ol>
            <div class="jl-pd-care-perk">
                <strong>Complimentary Atelier Care:</strong> Enjoy annual ultrasonic cleaning &amp; prong inspection at any AURUM Tashkent boutique.
            </div>
        </aside>
    </div>
    <?php
}

function jl_render_product_tab_shipping_returns() {
    $shipping_url = function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('shipping-policy') : home_url('/shipping-policy/');
    $refund_url   = function_exists('jl_get_policy_page_url') ? jl_get_policy_page_url('refund-policy') : home_url('/refund-policy/');
    $contact_url  = home_url('/contact/');
    $boutiques    = function_exists('jl_get_boutiques') ? jl_get_boutiques(true) : [];
    ?>
    <div class="jl-pd-shipping-wrap">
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
                <p>All orders are dispatched in discreet, tamper-evident insured packaging with live tracking, or prepared for complimentary same-day collection at our Tashkent salons.</p>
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

        <?php if (!empty($boutiques)) : ?>
            <div class="jl-pd-boutiques-bar">
                <div class="jl-pd-boutiques-head">
                    <div>
                        <span class="jl-pd-kicker"><span class="jl-pd-kicker-gem" aria-hidden="true">◆</span> PRIVATE VIEWING &amp; COLLECTION</span>
                        <h4>Visit Our Tashkent Salons</h4>
                    </div>
                    <a href="<?php echo esc_url($contact_url); ?>" class="jl-pd-boutique-cta">Book Private Appointment →</a>
                </div>
                <div class="jl-pd-boutiques-grid">
                    <?php foreach (array_slice($boutiques, 0, 3) as $bt) : ?>
                        <div class="jl-pd-boutique-item">
                            <span class="jl-pd-boutique-badge"><?php echo esc_html($bt['badge'] ?: 'Boutique'); ?></span>
                            <strong><?php echo esc_html($bt['name']); ?></strong>
                            <p><?php echo esc_html($bt['address']); ?></p>
                            <div class="jl-pd-boutique-meta">
                                <?php if (!empty($bt['working_hours'])) : ?>
                                    <span><?php echo esc_html($bt['working_hours']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($bt['phone'])) : ?>
                                    <span><?php echo esc_html($bt['phone']); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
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
        <div class="jl-pd-header">
            <div class="jl-pd-dossier-eyebrow">
                <span aria-hidden="true">◆</span>
                <span>MAISON AURUM ATELIER DOSSIER</span>
                <span aria-hidden="true">◆</span>
            </div>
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
                        <span class="jl-pd-tab-icon"><?php echo jl_pd_tab_icon_svg((string) $key); ?></span>
                        <span><?php echo esc_html(wp_strip_all_tags((string) apply_filters('woocommerce_product_' . $key . '_tab_title', $product_tab['title'], $key))); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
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
                        <span class="jl-pd-acc-label">
                            <span class="jl-pd-tab-icon"><?php echo jl_pd_tab_icon_svg((string) $key); ?></span>
                            <span><?php echo esc_html($title); ?></span>
                        </span>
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
