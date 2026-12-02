<?php
/**
 * Database-Backed Server-Side & Live Filtering, Searching, Sorting, and Pagination
 * Reads product filter attributes & categories 100% from the database (jl_product_meta + product_cat).
 */

if (!defined('ABSPATH')) {
    exit;
}

function jl_get_request_filter_state() {
    $csv = function ($key) {
        if (!isset($_GET[$key])) {
            return [];
        }
        $raw = $_GET[$key];
        if (is_array($raw)) {
            return array_values(array_filter(array_map('sanitize_text_field', $raw)));
        }
        return array_values(array_filter(array_map('sanitize_text_field', explode(',', (string) $raw))));
    };

    return [
        'q'         => isset($_GET['jl_q']) ? sanitize_text_field(wp_unslash($_GET['jl_q'])) : '',
        'proba'     => $csv('jl_proba'),
        'metal'     => $csv('jl_metal'),
        'stone'     => $csv('jl_stone'),
        'paving'    => $csv('jl_paving'),
        'gender'    => $csv('jl_gender'),
        'stock'     => $csv('jl_stock'),
        'min_price' => isset($_GET['jl_min_price']) && is_numeric($_GET['jl_min_price']) ? (float) $_GET['jl_min_price'] : '',
        'max_price' => isset($_GET['jl_max_price']) && is_numeric($_GET['jl_max_price']) ? (float) $_GET['jl_max_price'] : '',
        'sort'      => isset($_GET['jl_sort']) ? sanitize_key($_GET['jl_sort']) : 'recommended',
    ];
}

function jl_has_active_server_filters() {
    $f = jl_get_request_filter_state();
    return $f['q'] !== ''
        || !empty($f['proba'])
        || !empty($f['metal'])
        || !empty($f['stone'])
        || !empty($f['paving'])
        || !empty($f['gender'])
        || !empty($f['stock'])
        || $f['min_price'] !== ''
        || $f['max_price'] !== ''
        || ($f['sort'] !== '' && $f['sort'] !== 'recommended');
}

function jl_should_show_filter_sidebar() {
    if (is_admin()) {
        return false;
    }
    return (function_exists('is_product_category') && is_product_category())
        || is_search()
        || (function_exists('is_shop') && is_shop() && jl_has_active_server_filters());
}

// Server-Side Database JOIN Filtering, Searching & Sorting on Main Product Loop
add_filter('posts_clauses', 'jl_apply_db_catalog_filters_sql', 20, 2);
function jl_apply_db_catalog_filters_sql($clauses, $query) {
    if (is_admin() || !$query->is_main_query()) {
        return $clauses;
    }
    if (!function_exists('is_shop') || (!is_shop() && !is_product_category() && !is_product_tag())) {
        return $clauses;
    }
    if (!jl_has_active_server_filters()) {
        return $clauses;
    }

    global $wpdb;
    $meta_table = jl_db_table('product_meta');
    $f          = jl_get_request_filter_state();

    $clauses['join'] .= " INNER JOIN {$meta_table} AS jlm ON jlm.product_id = {$wpdb->posts}.ID ";

    if ($f['q'] !== '') {
        $like = '%' . $wpdb->esc_like($f['q']) . '%';
        $clauses['where'] .= $wpdb->prepare(
            " AND (jlm.sku LIKE %s OR jlm.name_en LIKE %s OR jlm.name_uz LIKE %s OR jlm.name_ru LIKE %s OR jlm.short_en LIKE %s OR jlm.stone_label LIKE %s OR jlm.material_label LIKE %s) ",
            $like, $like, $like, $like, $like, $like, $like
        );
    }

    if (!empty($f['proba'])) {
        $ph = implode(',', array_fill(0, count($f['proba']), '%s'));
        $clauses['where'] .= $wpdb->prepare(" AND jlm.proba IN ({$ph}) ", $f['proba']);
    }

    if (!empty($f['metal'])) {
        $or = [];
        foreach ($f['metal'] as $m) {
            $or[] = $wpdb->prepare('jlm.metal_key LIKE %s', '%' . $wpdb->esc_like($m) . '%');
        }
        $clauses['where'] .= ' AND (' . implode(' OR ', $or) . ') ';
    }

    if (!empty($f['stone'])) {
        $ph = implode(',', array_fill(0, count($f['stone']), '%s'));
        $clauses['where'] .= $wpdb->prepare(" AND jlm.stone_key IN ({$ph}) ", $f['stone']);
    }

    if (!empty($f['paving'])) {
        $ph = implode(',', array_fill(0, count($f['paving']), '%s'));
        $clauses['where'] .= $wpdb->prepare(" AND jlm.paving_key IN ({$ph}) ", $f['paving']);
    }

    if (!empty($f['gender'])) {
        $or = [];
        foreach ($f['gender'] as $g) {
            $or[] = $wpdb->prepare('jlm.gender_key LIKE %s', '%' . $wpdb->esc_like($g) . '%');
        }
        $clauses['where'] .= ' AND (' . implode(' OR ', $or) . ') ';
    }

    if (!empty($f['stock']) && in_array('online', $f['stock'], true)) {
        $clauses['where'] .= " AND jlm.stock_status = 'instock' ";
    }

    if ($f['min_price'] !== '') {
        $clauses['where'] .= $wpdb->prepare(' AND jlm.price_uzs >= %f ', $f['min_price']);
    }
    if ($f['max_price'] !== '') {
        $clauses['where'] .= $wpdb->prepare(' AND jlm.price_uzs <= %f ', $f['max_price']);
    }

    if ($f['sort'] === 'price-asc') {
        $clauses['orderby'] = 'jlm.price_uzs ASC, jlm.id ASC';
    } elseif ($f['sort'] === 'price-desc') {
        $clauses['orderby'] = 'jlm.price_uzs DESC, jlm.id ASC';
    } elseif ($f['sort'] === 'newest') {
        $clauses['orderby'] = 'jlm.created_at DESC, jlm.id DESC';
    } else {
        $clauses['orderby'] = 'jlm.sort_order ASC, jlm.id ASC';
    }

    return $clauses;
}

// Batch preload jl_product_meta rows for the current loop in ONE SQL query (eliminates N+1 queries)
add_action('woocommerce_before_shop_loop', 'jl_preload_current_loop_product_meta', 3);
function jl_preload_current_loop_product_meta() {
    global $wp_query;
    if (!$wp_query || empty($wp_query->posts) || !function_exists('jl_preload_product_meta_cache')) {
        return;
    }
    $ids = wp_list_pluck($wp_query->posts, 'ID');
    jl_preload_product_meta_cache($ids);
}

// Har bir mahsulot kartochkasi ichiga DB'dan olingan filtr metadata atributlarini joylash
add_action('woocommerce_before_shop_loop_item', 'jl_output_product_filter_meta', 2);
function jl_output_product_filter_meta() {
    global $product;
    if (!$product) {
        return;
    }

    $pid = $product->get_id();
    $row = function_exists('jl_get_product_meta_row') ? jl_get_product_meta_row($pid) : null;

    if ($row) {
        $price      = (float) $row['price_uzs'];
        $proba      = (string) $row['proba'];
        $metal_key  = (string) $row['metal_key'];
        $paving_key = (string) $row['paving_key'];
        $stone_key  = (string) $row['stone_key'];
        $gender_key = (string) $row['gender_key'];
        $stock_key  = $row['stock_status'] === 'instock' ? 'online' : 'order';
    } else {
        $price      = (float) wc_get_price_to_display($product);
        $proba      = function_exists('jl_get_product_proba') ? jl_get_product_proba($product) : '585';
        $keys       = jl_compute_product_filter_keys((string) $product->get_attribute('Material'), (string) $product->get_attribute('Tosh'), $proba, (string) $product->get_sku());
        $metal_key  = $keys['metal_key'];
        $paving_key = $keys['paving_key'];
        $stone_key  = $keys['stone_key'];
        $gender_key = $keys['gender_key'];
        $stock_key  = $product->is_in_stock() ? 'online' : 'order';
    }

    printf(
        '<span class="jl-filter-meta" hidden data-price="%s" data-proba="%s" data-metal="%s" data-paving="%s" data-stone="%s" data-gender="%s" data-stock="%s"></span>',
        esc_attr((string) $price),
        esc_attr($proba),
        esc_attr($metal_key),
        esc_attr($paving_key),
        esc_attr($stone_key),
        esc_attr($gender_key),
        esc_attr($stock_key)
    );
}

// 2 ustunli Katalog wrapper boshlanishi (Chap Filtr Sidebar + O'ng Mahsulotlar)
add_action('woocommerce_before_shop_loop', 'jl_open_shop_layout_with_sidebar', 4);
add_action('woocommerce_no_products_found', 'jl_open_shop_layout_with_sidebar', 4);
function jl_open_shop_layout_with_sidebar() {
    static $opened = false;
    if ($opened || !jl_should_show_filter_sidebar()) {
        return;
    }
    $opened = true;

    $shop_url   = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
    $f          = jl_get_request_filter_state();
    $has_active = jl_has_active_server_filters();
    $base_url   = is_product_category() ? get_term_link(get_queried_object()) : $shop_url;
    if (is_wp_error($base_url)) {
        $base_url = $shop_url;
    }
    ?>
    <div class="jl-mobile-filter-bar">
        <button type="button" class="jl-mobile-filter-btn" id="jlMobileFilterToggle">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
            <span>Filter &amp; Sort</span>
        </button>
    </div>

    <div class="jl-shop-layout">
        <aside class="jl-filter-sidebar" id="jlFilterSidebar" data-base-url="<?php echo esc_url($base_url); ?>" aria-label="Filters">
            <form id="jlServerFilterForm" method="get" action="<?php echo esc_url($base_url); ?>">
                <div class="jl-filter-top-row">
                    <span class="jl-filter-brand-label">FILTER &amp; REFINE</span>
                    <button type="button" class="jl-filter-reset-btn" id="jlFilterReset" style="<?php echo $has_active ? '' : 'display:none;'; ?>">Clear all</button>
                </div>

                <!-- SEARCH IN DATABASE -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>SEARCH</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <div class="jl-filter-search-row">
                            <input type="search" name="jl_q" id="jlFilterSearchInput" value="<?php echo esc_attr($f['q']); ?>" placeholder="Name, SKU, gemstone..." class="jl-filter-search-input">
                            <button type="submit" class="jl-filter-search-go">Go</button>
                        </div>
                    </div>
                </div>

                <!-- SORT BY -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>SORT BY</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <label class="jl-filter-radio"><input type="radio" name="jl_sort" value="recommended" <?php checked($f['sort'], 'recommended'); ?>><span>RECOMMENDED</span></label>
                        <label class="jl-filter-radio"><input type="radio" name="jl_sort" value="price-asc" <?php checked($f['sort'], 'price-asc'); ?>><span>PRICE LOW TO HIGH</span></label>
                        <label class="jl-filter-radio"><input type="radio" name="jl_sort" value="price-desc" <?php checked($f['sort'], 'price-desc'); ?>><span>PRICE HIGH TO LOW</span></label>
                        <label class="jl-filter-radio"><input type="radio" name="jl_sort" value="newest" <?php checked($f['sort'], 'newest'); ?>><span>NEWEST ARRIVALS</span></label>
                    </div>
                </div>

                <!-- PRICE RANGE (USD) -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>PRICE ($ USD)</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <div class="jl-filter-price-row">
                            <input type="number" name="jl_min_price" value="<?php echo esc_attr((string) $f['min_price']); ?>" placeholder="Min" min="0" step="10" class="jl-filter-num-input">
                            <span>–</span>
                            <input type="number" name="jl_max_price" value="<?php echo esc_attr((string) $f['max_price']); ?>" placeholder="Max" min="0" step="10" class="jl-filter-num-input">
                        </div>
                        <button type="submit" class="jl-filter-apply-btn">Apply Price</button>
                    </div>
                </div>

                <!-- FILTER BY -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>FILTER BY</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_stock[]" data-group="stock" value="online" <?php checked(in_array('online', $f['stock'], true)); ?>><span>AVAILABLE ONLINE</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_proba[]" data-group="proba" value="585" <?php checked(in_array('585', $f['proba'], true)); ?>><span>585 HALLMARK</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_proba[]" data-group="proba" value="750" <?php checked(in_array('750', $f['proba'], true)); ?>><span>750 HALLMARK</span></label>
                    </div>
                </div>

                <!-- SELECTION FOR -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>SELECTION FOR</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_gender[]" data-group="gender" value="her" <?php checked(in_array('her', $f['gender'], true)); ?>><span>HER</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_gender[]" data-group="gender" value="him" <?php checked(in_array('him', $f['gender'], true)); ?>><span>HIM</span></label>
                    </div>
                </div>

                <!-- METAL -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>METAL</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_metal[]" data-group="metal" value="white-gold" <?php checked(in_array('white-gold', $f['metal'], true)); ?>><span class="jl-swatch jl-swatch--white"></span><span>WHITE GOLD</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_metal[]" data-group="metal" value="rose-gold" <?php checked(in_array('rose-gold', $f['metal'], true)); ?>><span class="jl-swatch jl-swatch--rose"></span><span>ROSE GOLD</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_metal[]" data-group="metal" value="yellow-gold" <?php checked(in_array('yellow-gold', $f['metal'], true)); ?>><span class="jl-swatch jl-swatch--yellow"></span><span>YELLOW GOLD</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_metal[]" data-group="metal" value="platinum" <?php checked(in_array('platinum', $f['metal'], true)); ?>><span class="jl-swatch jl-swatch--platinum"></span><span>PLATINUM / 750</span></label>
                    </div>
                </div>

                <!-- PAVING -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>PAVING</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_paving[]" data-group="paving" value="non-paved" <?php checked(in_array('non-paved', $f['paving'], true)); ?>><span>NON-PAVED</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_paving[]" data-group="paving" value="paved" <?php checked(in_array('paved', $f['paving'], true)); ?>><span>PAVED</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_paving[]" data-group="paving" value="semi-paved" <?php checked(in_array('semi-paved', $f['paving'], true)); ?>><span>SEMI-PAVED</span></label>
                    </div>
                </div>

                <!-- STONE -->
                <div class="jl-filter-group is-open">
                    <button type="button" class="jl-filter-head" aria-expanded="true">
                        <span>GEMSTONE</span>
                        <span class="jl-filter-chev">^</span>
                    </button>
                    <div class="jl-filter-body">
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_stone[]" data-group="stone" value="diamond" <?php checked(in_array('diamond', $f['stone'], true)); ?>><span>DIAMOND / ZIRCONIA</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_stone[]" data-group="stone" value="ruby" <?php checked(in_array('ruby', $f['stone'], true)); ?>><span>RUBY / BURGUNDY</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_stone[]" data-group="stone" value="sapphire" <?php checked(in_array('sapphire', $f['stone'], true)); ?>><span>SAPPHIRE / TOPAZ</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_stone[]" data-group="stone" value="emerald" <?php checked(in_array('emerald', $f['stone'], true)); ?>><span>EMERALD</span></label>
                        <label class="jl-filter-check"><input type="checkbox" class="jl-filter-input" name="jl_stone[]" data-group="stone" value="pearl-onyx" <?php checked(in_array('pearl-onyx', $f['stone'], true)); ?>><span>PEARL / ONYX</span></label>
                    </div>
                </div>
            </form>
        </aside>

        <div class="jl-shop-main">
    <?php
}

add_action('woocommerce_after_shop_loop', 'jl_close_shop_layout_with_sidebar', 40);
add_action('woocommerce_no_products_found', 'jl_close_shop_layout_with_sidebar', 40);
function jl_close_shop_layout_with_sidebar() {
    static $closed = false;
    if ($closed || !jl_should_show_filter_sidebar()) {
        return;
    }
    $closed = true;
    echo '<div class="jl-filter-empty" id="jlFilterEmpty" style="display:none;">No pieces match the selected filters. <button type="button" id="jlFilterEmptyReset">Reset filters</button></div>';
    echo '</div><!-- .jl-shop-main -->';
    echo '</div><!-- .jl-shop-layout -->';
}
