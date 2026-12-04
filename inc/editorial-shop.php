<?php
/**
 * "Barcha taqinchoqlar" va kategoriya sahifalari uchun 100% Database-Driven Editorial Bo'limlar
 * Reads all category heroes, story cards, featured collections, inspired items, boutiques, and rotator slides from DB.
 */

if (!defined('ABSPATH')) {
    exit;
}

function jl_is_all_jewelry_landing() {
    return function_exists('is_shop') && is_shop() && !is_search() && !is_paged() && !jl_has_active_server_filters();
}

/**
 * Cached data provider for the All Jewellery flagship landing page (eliminates N+1 queries).
 */
function jl_get_all_jewelry_showcase_data() {
    $cache_key = 'editorial_showcase_v2_' . jl_get_lang();

    $compute_showcase = function () {
        $theme_uri = get_stylesheet_directory_uri();
        $shop_url  = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
        $cur_label = jl_t('currency_label');

        // 1. Story cards from DB
        $story_cards = jl_get_sections(['section_key' => 'story_card', 'active_only' => true]);

        // 2. Featured collections from DB + batch-preloaded product meta
        $featured_rows = jl_get_sections(['section_key' => 'featured_collection', 'active_only' => true]);
        $linked_ids    = array_values(array_filter(array_map(fn($r) => (int) ($r['linked_product_id'] ?? 0), $featured_rows)));
        if (!empty($linked_ids) && function_exists('jl_preload_product_meta_cache')) {
            jl_preload_product_meta_cache($linked_ids);
        }

        $total_cols       = count($featured_rows);
        $collections_json = [];
        $col_idx          = 0;
        foreach ($featured_rows as $col) {
            $col_idx++;
            $pid  = (int) ($col['linked_product_id'] ?? 0);
            $meta = $pid > 0 ? jl_get_product_meta_row($pid) : null;
            $dto  = $meta ? jl_format_product_dto($meta) : null;
            $uzs  = $dto ? (float) $dto['price_uzs'] : 0;

            $meta_parts = [];
            if ($dto && !empty($dto['proba'])) {
                $meta_parts[] = $dto['proba'] . ' Gold';
            }
            if ($dto && !empty($dto['weight_grams']) && (float) $dto['weight_grams'] > 0) {
                $meta_parts[] = rtrim(rtrim(number_format((float) $dto['weight_grams'], 2, '.', ''), '0'), '.') . ' g';
            }

            $collections_json[$col['slug']] = [
                'index'      => sprintf('%02d / %02d', $col_idx, max(1, $total_cols)),
                'label'      => $col['title'],
                'subtitle'   => $col['subtitle'] ?: '',
                'title'      => $dto ? $dto['name_en'] : ($col['subtitle'] ?: $col['title']),
                'meta'       => implode(' • ', $meta_parts),
                'uzs'        => $uzs > 0 ? jl_format_usd_amount($uzs) : '',
                'usd'        => '',
                'img'        => $dto && !empty($dto['image_url']) ? $dto['image_url'] : ($col['image_url'] ?: $theme_uri . '/assets/images/products/ring-solitaire-classic.png'),
                'banner_img' => $col['image_url'] ?: ($theme_uri . '/assets/images/editorial/collection-model.jpg'),
                'url'        => $dto ? $dto['permalink'] : ($col['cta_url'] ? home_url($col['cta_url']) : $shop_url),
                'cta'        => $col['cta_label'] ?: jl_t('buy_now'),
            ];
        }

        // 3. Active DB categories + one crisp studio thumbnail per category + diversified Inspired selection
        $db_cats = function_exists('jl_get_db_categories') ? jl_get_db_categories(false, true) : [];
        $cat_label_map = [];
        foreach ($db_cats as $c) {
            $cat_label_map[$c['slug']] = $c['name'];
        }

        $catalog_pool = jl_query_products([
            'stock'    => 'instock',
            'sort'     => 'recommended',
            'page'     => 1,
            'per_page' => 80,
        ]);
        $pool_items   = $catalog_pool['items'] ?? [];
        $total_pieces = (int) ($catalog_pool['total'] ?? count($pool_items));

        // Group products by category for category tiles & round-robin curation
        $by_category = [];
        foreach ($pool_items as $dto) {
            $cslug = $dto['category_slug'] ?: 'other';
            if (!isset($by_category[$cslug])) {
                $by_category[$cslug] = [];
            }
            $by_category[$cslug][] = $dto;
        }

        $category_tiles = [];
        foreach ($db_cats as $cat) {
            $slug      = $cat['slug'];
            $first_dto = !empty($by_category[$slug][0]) ? $by_category[$slug][0] : null;
            $thumb     = ($first_dto && !empty($first_dto['image_url']))
                ? $first_dto['image_url']
                : (!empty($cat['hero_image']) ? $cat['hero_image'] : ($theme_uri . '/assets/images/products/ring-solitaire-classic.png'));

            $category_tiles[] = [
                'slug'  => $slug,
                'name'  => $cat['name'],
                'count' => (int) $cat['count'],
                'url'   => $cat['url'],
                'img'   => $thumb,
            ];
        }

        // Diversify "Get Inspired" across categories via round-robin so every jewelry type shines
        $preferred_order = ['rings', 'earrings', 'bracelets', 'pendants', 'chains', 'watches', 'accessories'];
        $ordered_buckets = [];
        foreach ($preferred_order as $ps) {
            if (!empty($by_category[$ps])) {
                $ordered_buckets[$ps] = $by_category[$ps];
            }
        }
        foreach ($by_category as $slug => $list) {
            if (!isset($ordered_buckets[$slug])) {
                $ordered_buckets[$slug] = $list;
            }
        }

        $selected_dtos = [];
        $seen_ids      = [];
        $max_inspired  = 14;
        $round         = 0;
        while (count($selected_dtos) < $max_inspired && $round < 8) {
            $added_in_round = false;
            foreach ($ordered_buckets as $list) {
                if (isset($list[$round])) {
                    $dto = $list[$round];
                    $pid = (int) $dto['id'];
                    if (!isset($seen_ids[$pid])) {
                        $seen_ids[$pid]  = true;
                        $selected_dtos[] = $dto;
                        $added_in_round  = true;
                        if (count($selected_dtos) >= $max_inspired) {
                            break;
                        }
                    }
                }
            }
            if (!$added_in_round) {
                break;
            }
            $round++;
        }

        $inspired_items = [];
        foreach ($selected_dtos as $dto) {
            $uzs    = (float) $dto['price_uzs'];
            $weight = (float) ($dto['weight_grams'] ?? 0);
            $cslug  = $dto['category_slug'] ?? '';
            $inspired_items[] = [
                'id'        => (int) $dto['id'],
                'style'     => $dto['style_tag'] ?: 'elegant',
                'category'  => $cat_label_map[$cslug] ?? ucfirst($cslug),
                'url'       => $dto['permalink'],
                'img'       => $dto['image_url'],
                'name'      => $dto['name_en'],
                'proba'     => $dto['proba'],
                'weight'    => $weight > 0 ? (rtrim(rtrim(number_format($weight, 2, '.', ''), '0'), '.') . ' g') : '',
                'price_raw' => $uzs,
                'uzs'       => jl_format_usd_amount($uzs),
                'usd'       => '',
            ];
        }

        // 4. Boutiques count & primary boutique
        $boutiques = function_exists('jl_get_boutiques') ? jl_get_boutiques(true) : [];

        return [
            'story_cards'      => $story_cards,
            'collections_json' => $collections_json,
            'category_tiles'   => $category_tiles,
            'inspired_items'   => $inspired_items,
            'total_pieces'     => $total_pieces,
            'boutiques_count'  => count($boutiques),
            'primary_boutique' => !empty($boutiques) ? $boutiques[0] : null,
        ];
    };

    return class_exists('\Aurum\Core\Cache\CacheManager')
        ? \Aurum\Core\Cache\CacheManager::remember($cache_key, 300, $compute_showcase)
        : $compute_showcase();
}

// 0A. All Jewellery Flagship Luxury Hero Banner (directly below navbar on Home / Shop landing)
add_action('astra_header', 'jl_render_all_jewelry_hero', 20);
function jl_render_all_jewelry_hero() {
    if (!jl_is_all_jewelry_landing()) {
        return;
    }

    $brand          = get_option('jl_brand_name', 'AURUM');
    $theme_uri      = get_stylesheet_directory_uri();
    $shop_url       = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
    $browse_all_url = add_query_arg('jl_sort', 'newest', $shop_url);
    $showcase       = jl_get_all_jewelry_showcase_data();
    $total_pieces   = max(1, (int) ($showcase['total_pieces'] ?? 60));
    $boutiques_cnt  = max(1, (int) ($showcase['boutiques_count'] ?? 2));
    $collections    = $showcase['collections_json'] ?? [];
    $hero_piece     = !empty($collections) ? reset($collections) : null;
    $hero_model_img = function_exists('jl_get_site_image')
        ? jl_get_site_image('category_fallback_hero', $theme_uri . '/assets/images/editorial/category-model-burgundy.jpg')
        : ($theme_uri . '/assets/images/editorial/category-model-burgundy.jpg');
    ?>
    <section class="jl-home-hero" aria-label="<?php echo esc_attr($brand . ' Fine Jewellery'); ?>">
        <div class="jl-home-hero-ambient" aria-hidden="true"></div>
        <div class="jl-home-hero-inner">
            <div class="jl-home-hero-copy">
                <div class="jl-home-hero-kicker">
                    <span class="jl-kicker-diamond" aria-hidden="true">◆</span>
                    <span>MAISON <?php echo esc_html(strtoupper($brand)); ?></span>
                    <span class="jl-kicker-sep" aria-hidden="true">•</span>
                    <span>TASHKENT ATELIER</span>
                </div>
                <h1 class="jl-home-hero-title">
                    Timeless Gold, <em>Modern Radiance</em>
                </h1>
                <p class="jl-home-hero-desc">
                    Handcrafted 585 &amp; 750 hallmarked gold, natural diamonds, and precious gemstones curated for enduring everyday luxury and milestone celebrations.
                </p>
                <div class="jl-home-hero-actions">
                    <a href="#jlCollectionsSection" class="jl-hero-btn jl-hero-btn--primary">
                        <span>Explore Collections</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                    </a>
                    <a href="<?php echo esc_url($browse_all_url); ?>" class="jl-hero-btn jl-hero-btn--ghost">
                        <span>Browse All Pieces</span>
                    </a>
                </div>
                <div class="jl-home-hero-metrics" aria-label="Maison highlights">
                    <div class="jl-hero-metric">
                        <strong><?php echo esc_html($total_pieces . '+'); ?></strong>
                        <span>Curated Pieces</span>
                    </div>
                    <div class="jl-hero-metric-div" aria-hidden="true"></div>
                    <div class="jl-hero-metric">
                        <strong>585 &amp; 750</strong>
                        <span>Certified Gold</span>
                    </div>
                    <div class="jl-hero-metric-div" aria-hidden="true"></div>
                    <div class="jl-hero-metric">
                        <strong><?php echo esc_html((string) $boutiques_cnt); ?></strong>
                        <span>Flagship Salons</span>
                    </div>
                </div>
            </div>

            <div class="jl-home-hero-visual">
                <div class="jl-home-hero-portrait">
                    <img src="<?php echo esc_url($hero_model_img); ?>" alt="<?php echo esc_attr($brand); ?> Haute Joaillerie" decoding="async" fetchpriority="high">
                </div>
                <?php if ($hero_piece) : ?>
                    <a href="<?php echo esc_url($hero_piece['url']); ?>" class="jl-hero-float-card">
                        <div class="jl-hero-float-thumb">
                            <img src="<?php echo esc_url($hero_piece['img']); ?>" alt="<?php echo esc_attr($hero_piece['title']); ?>" decoding="async">
                        </div>
                        <div class="jl-hero-float-info">
                            <span class="jl-hero-float-tag">SIGNATURE PIECE</span>
                            <strong class="jl-hero-float-name"><?php echo esc_html($hero_piece['title']); ?></strong>
                            <?php if (!empty($hero_piece['uzs'])) : ?>
                                <span class="jl-hero-float-price"><?php echo esc_html($hero_piece['uzs']); ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="jl-hero-float-arrow" aria-hidden="true">→</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
}

// 0B. Navbar ostidagi Burgundy Kategoriya Hero Banneri (DB: jl_sections[category_hero])
add_action('astra_header', 'jl_render_category_hero_banner', 20);
function jl_render_category_hero_banner() {
    if (!function_exists('is_product_category') || !is_product_category()) {
        return;
    }
    $vis = function_exists('jl_get_section_visibility_settings') ? jl_get_section_visibility_settings() : ['category_heroes' => 1];
    if (empty($vis['category_heroes'])) {
        return;
    }

    $term = get_queried_object();
    if (!$term || empty($term->slug)) {
        return;
    }

    $brand    = get_option('jl_brand_name', 'AURUM');
    $shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');

    $heroes   = jl_get_sections(['section_key' => 'category_hero', 'category_slug' => $term->slug, 'active_only' => true]);
    $hero     = !empty($heroes) ? $heroes[0] : null;
    $title    = ($hero && !empty($hero['title'])) ? $hero['title'] : $term->name;
    $desc     = ($hero && !empty($hero['description'])) ? $hero['description'] : ($term->description ?: jl_t('trust4_desc'));
    $fallback = function_exists('jl_get_site_image')
        ? jl_get_site_image('category_fallback_hero', get_stylesheet_directory_uri() . '/assets/images/editorial/category-model-burgundy.jpg')
        : (get_stylesheet_directory_uri() . '/assets/images/editorial/category-model-burgundy.jpg');
    $img_url  = ($hero && !empty($hero['image_url'])) ? $hero['image_url'] : $fallback;
    ?>
    <section class="jl-cat-hero" aria-label="<?php echo esc_attr($title); ?>">
        <div class="jl-cat-hero-inner">
            <div class="jl-cat-hero-left">
                <div class="jl-cat-hero-crumb">
                    <a href="<?php echo esc_url($shop_url); ?>"><?php echo esc_html($brand); ?></a>
                    <span>/</span>
                    <span><?php echo esc_html($title); ?></span>
                </div>
                <h1 class="jl-cat-hero-title"><?php echo esc_html($title); ?></h1>
                <p class="jl-cat-hero-desc"><?php echo esc_html($desc); ?></p>
            </div>
            <div class="jl-cat-hero-right">
                <img src="<?php echo esc_url($img_url); ?>" alt="<?php echo esc_attr($title); ?>" decoding="async" fetchpriority="high">
            </div>
        </div>
    </section>
    <?php
}

// 1. Katalog tepasidagi editorial bo'limlar (100% DB: jl_sections + jl_product_meta)
add_action('woocommerce_before_shop_loop', 'jl_render_editorial_showcase_top', 5);
function jl_render_editorial_showcase_top() {
    if (!jl_is_all_jewelry_landing()) {
        return;
    }

    $brand          = get_option('jl_brand_name', 'AURUM');
    $shop_url       = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
    $browse_all_url = add_query_arg('jl_sort', 'newest', $shop_url);
    $showcase       = jl_get_all_jewelry_showcase_data();

    $story_cards      = $showcase['story_cards'];
    $collections_json = $showcase['collections_json'];
    $category_tiles   = $showcase['category_tiles'] ?? [];
    $inspired_items   = $showcase['inspired_items'];

    $first_col_key = !empty($collections_json) ? array_key_first($collections_json) : null;
    $first_col     = $first_col_key !== null ? $collections_json[$first_col_key] : null;
    $vis           = function_exists('jl_get_section_visibility_settings') ? jl_get_section_visibility_settings() : ['story_section' => 1, 'collections_section' => 1, 'inspired_section' => 1];

    $heart_svg = '<svg class="jl-heart-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>';
    ?>
    <div class="jl-editorial-wrap">

        <!-- 0. SHOP BY CATEGORY (DB-DRIVEN VISUAL GALLERY) -->
        <?php if (!empty($category_tiles)) : ?>
        <section class="jl-ed-section jl-cat-strip-section" aria-label="Shop by Category">
            <div class="jl-ed-header-row">
                <div class="jl-ed-heading-group">
                    <span class="jl-ed-kicker">CURATED DEPARTMENTS</span>
                    <h2 class="jl-ed-heading"><em>Shop by</em> category</h2>
                </div>
                <a href="<?php echo esc_url($browse_all_url); ?>" class="jl-ed-view-all">
                    <span>View full catalog</span>
                    <span aria-hidden="true">→</span>
                </a>
            </div>
            <div class="jl-cat-strip-grid">
                <?php foreach ($category_tiles as $tile) : ?>
                    <a href="<?php echo esc_url($tile['url']); ?>" class="jl-cat-tile">
                        <div class="jl-cat-tile-stage">
                            <img src="<?php echo esc_url($tile['img']); ?>" alt="<?php echo esc_attr($tile['name']); ?>" loading="lazy" decoding="async">
                        </div>
                        <div class="jl-cat-tile-meta">
                            <strong><?php echo esc_html($tile['name']); ?></strong>
                            <span><?php echo esc_html($tile['count'] . ' pieces'); ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- 1. ENTER THE WORLD OF AURUM (FULL-BLEED EDITORIAL LOOKBOOK) -->
        <?php if (!empty($vis['story_section']) && !empty($story_cards)) : ?>
        <section class="jl-ed-section jl-story-section">
            <div class="jl-ed-header-row">
                <div class="jl-ed-heading-group">
                    <span class="jl-ed-kicker">THE ATELIER JOURNAL</span>
                    <h2 class="jl-ed-heading">
                        <?php if (jl_t('ed_world_mode') === 'prefix') : ?>
                            <em><?php echo esc_html(jl_t('ed_world_prefix')); ?></em> <?php echo esc_html($brand); ?>
                        <?php else : ?>
                            <em><?php echo esc_html($brand); ?></em> <?php echo esc_html(jl_t('ed_world_prefix')); ?>
                        <?php endif; ?>
                    </h2>
                </div>
            </div>
            <div class="jl-story-grid">
                <?php foreach ($story_cards as $idx => $card) :
                    $href = !empty($card['cta_url'])
                        ? (strpos($card['cta_url'], '#') === 0 || preg_match('#^https?://#i', $card['cta_url']) ? $card['cta_url'] : home_url($card['cta_url']))
                        : $shop_url;
                    $eyebrow = !empty($card['eyebrow']) ? $card['eyebrow'] : ('EDIT 0' . ($idx + 1));
                    $cta_lbl = !empty($card['cta_label']) ? $card['cta_label'] : 'Discover';
                ?>
                    <a href="<?php echo esc_url($href); ?>" class="jl-story-card">
                        <div class="jl-story-img-box">
                            <img src="<?php echo esc_url($card['image_url']); ?>" alt="<?php echo esc_attr($card['title']); ?>" loading="lazy" decoding="async">
                            <div class="jl-story-scrim" aria-hidden="true"></div>
                            <span class="jl-story-eyebrow"><?php echo esc_html($eyebrow); ?></span>
                        </div>
                        <div class="jl-story-body">
                            <h3><?php echo esc_html($card['title']); ?></h3>
                            <p><?php echo esc_html($card['subtitle']); ?></p>
                            <span class="jl-story-cta">
                                <span><?php echo esc_html($cta_lbl); ?></span>
                                <span class="jl-story-cta-arrow" aria-hidden="true">→</span>
                            </span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- 2. OUR TOP COLLECTIONS (CINEMATIC VELVET SHOWCASE) -->
        <?php if (!empty($vis['collections_section']) && $first_col) : ?>
        <section id="jlCollectionsSection" class="jl-ed-section jl-collections-section">
            <div class="jl-ed-header-row">
                <div class="jl-ed-heading-group">
                    <span class="jl-ed-kicker">SIGNATURE LINES</span>
                    <h2 class="jl-ed-heading"><?php echo wp_kses_post(jl_t('ed_top_col')); ?></h2>
                </div>
                <div class="jl-pill-tabs" role="tablist" aria-label="Collections">
                    <?php foreach ($collections_json as $slug => $col_data) : ?>
                        <button type="button" role="tab" aria-selected="<?php echo $slug === $first_col_key ? 'true' : 'false'; ?>" class="jl-pill-tab <?php echo $slug === $first_col_key ? 'is-active' : ''; ?>" data-collection="<?php echo esc_attr($slug); ?>">
                            <?php echo esc_html(strtoupper($col_data['label'])); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="jl-collection-banner" data-collections="<?php echo esc_attr(wp_json_encode($collections_json)); ?>">
                <div class="jl-collection-photo">
                    <img id="jlCollectionBannerImg" src="<?php echo esc_url($first_col['banner_img']); ?>" alt="<?php echo esc_attr($first_col['label']); ?>" loading="lazy" decoding="async">
                    <div class="jl-collection-vignette" aria-hidden="true"></div>
                </div>

                <div class="jl-collection-caption">
                    <div class="jl-collection-top-meta">
                        <span class="jl-collection-index" id="jlCollectionIndex"><?php echo esc_html($first_col['index']); ?></span>
                        <span class="jl-collection-kicker"><?php echo esc_html(jl_t('collection_word')); ?></span>
                    </div>
                    <strong id="jlCollectionTitle"><?php echo esc_html($first_col['label']); ?></strong>
                    <p class="jl-collection-sub" id="jlCollectionSubtitle"><?php echo esc_html($first_col['subtitle']); ?></p>
                    <div class="jl-collection-hallmarks">
                        <span>585 &amp; 750 Hallmark</span>
                        <span>Certified Stones</span>
                    </div>
                </div>

                <div class="jl-collection-spot-card">
                    <div class="jl-spot-head">
                        <span class="jl-spot-eyebrow">FEATURED CREATION</span>
                        <span class="jl-spot-meta" id="jlSpotMeta"><?php echo esc_html($first_col['meta']); ?></span>
                    </div>
                    <div class="jl-spot-img">
                        <img id="jlSpotImg" src="<?php echo esc_url($first_col['img']); ?>" alt="<?php echo esc_attr($first_col['title']); ?>" loading="lazy" decoding="async">
                    </div>
                    <h4 id="jlSpotTitle"><?php echo esc_html($first_col['title']); ?></h4>
                    <div class="jl-spot-prices">
                        <span class="jl-spot-uzs" id="jlSpotUzs"><?php echo esc_html($first_col['uzs']); ?></span>
                        <span class="jl-spot-usd" id="jlSpotUsd"><?php echo esc_html($first_col['usd']); ?></span>
                    </div>
                    <a href="<?php echo esc_url($first_col['url']); ?>" id="jlSpotLink" class="jl-spot-btn"><?php echo esc_html($first_col['cta']); ?></a>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <!-- 3. GET INSPIRED (DIVERSIFIED MULTI-CATEGORY LUXURY CAROUSEL) -->
        <?php if (!empty($vis['inspired_section']) && !empty($inspired_items)) : ?>
        <section id="jlInspiredSection" class="jl-ed-section jl-inspired-section">
            <div class="jl-ed-header-row">
                <div class="jl-ed-heading-group">
                    <span class="jl-ed-kicker">CURATED SELECTION</span>
                    <h2 class="jl-ed-heading"><?php echo wp_kses_post(jl_t('ed_inspired')); ?></h2>
                </div>
                <div class="jl-inspired-controls">
                    <div class="jl-pill-tabs" aria-label="Styles">
                        <button type="button" class="jl-pill-tab jl-style-tab is-active" data-style="all"><?php echo esc_html(jl_t('tab_all')); ?></button>
                        <button type="button" class="jl-pill-tab jl-style-tab" data-style="elegant">ELEGANT</button>
                        <button type="button" class="jl-pill-tab jl-style-tab" data-style="minimalist">MINIMALIST</button>
                        <button type="button" class="jl-pill-tab jl-style-tab" data-style="vintage">VINTAGE</button>
                    </div>
                    <div class="jl-carousel-nav-group" aria-label="Carousel navigation">
                        <button type="button" class="jl-carousel-arrow jl-carousel-prev" aria-label="Prev">‹</button>
                        <button type="button" class="jl-carousel-arrow jl-carousel-next" aria-label="Next">›</button>
                    </div>
                </div>
            </div>

            <div class="jl-carousel-outer">
                <div class="jl-inspired-track" id="jlInspiredTrack">
                    <?php foreach ($inspired_items as $item) : ?>
                        <article class="jl-inspired-card" data-style="<?php echo esc_attr($item['style']); ?>">
                            <div class="jl-inspired-media">
                                <a href="<?php echo esc_url($item['url']); ?>" class="jl-inspired-img" tabindex="-1" aria-hidden="true">
                                    <img src="<?php echo esc_url($item['img']); ?>" alt="<?php echo esc_attr($item['name']); ?>" loading="lazy" decoding="async">
                                </a>
                                <?php if (!empty($item['proba'])) : ?>
                                    <span class="jl-inspired-proba"><?php echo esc_html($item['proba']); ?></span>
                                <?php endif; ?>
                                <button
                                    type="button"
                                    class="jewelry-wishlist-btn jl-inspired-wish"
                                    data-product-id="<?php echo esc_attr((string) $item['id']); ?>"
                                    data-title="<?php echo esc_attr($item['name']); ?>"
                                    data-price="<?php echo esc_attr((string) $item['price_raw']); ?>"
                                    data-url="<?php echo esc_attr($item['url']); ?>"
                                    data-img="<?php echo esc_attr($item['img']); ?>"
                                    aria-label="<?php echo esc_attr(jl_t('wishlist')); ?>"
                                    aria-pressed="false"
                                ><?php echo $heart_svg; ?></button>
                            </div>
                            <a href="<?php echo esc_url($item['url']); ?>" class="jl-inspired-body">
                                <div class="jl-inspired-meta">
                                    <span class="jl-inspired-cat"><?php echo esc_html($item['category']); ?></span>
                                    <?php if (!empty($item['weight'])) : ?>
                                        <span class="jl-inspired-weight"><?php echo esc_html($item['weight']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="jl-inspired-title"><?php echo esc_html($item['name']); ?></div>
                                <div class="jl-inspired-footer">
                                    <div class="jl-inspired-prices">
                                        <div class="jl-inspired-uzs"><?php echo esc_html($item['uzs']); ?></div>
                                        <div class="jl-inspired-usd"><?php echo esc_html($item['usd']); ?></div>
                                    </div>
                                    <span class="jl-inspired-go" aria-hidden="true">→</span>
                                </div>
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="jl-inspired-empty" id="jlInspiredEmpty" style="display:none;">No pieces found for this style right now.</div>
        </section>
        <?php endif; ?>
    </div>
    <?php
}

// "Barcha taqinchoqlar" bosh sahifasida pastki dublikat katalog qismini olib tashlash (faqat filtrsiz landingda)
add_action('wp', 'jl_hide_duplicate_catalog_on_landing', 25);
function jl_hide_duplicate_catalog_on_landing() {
    if (!jl_is_all_jewelry_landing()) {
        return;
    }
    remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
    remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
    remove_action('woocommerce_after_shop_loop', 'woocommerce_pagination', 10);
    add_filter('woocommerce_product_loop_start', '__return_empty_string', 99);
    add_filter('woocommerce_product_loop_end', '__return_empty_string', 99);
}

add_action('woocommerce_before_shop_loop', 'jl_suppress_landing_product_loop', 10);
function jl_suppress_landing_product_loop() {
    if (jl_is_all_jewelry_landing() && function_exists('wc_set_loop_prop')) {
        wc_set_loop_prop('total', 0);
    }
}

// 2. Katalog pastidagi "AURUM Salonlari", Back to top va 4 ta kafolat belgisi
add_action('woocommerce_after_shop_loop', 'jl_render_editorial_showcase_bottom', 25);
function jl_render_editorial_showcase_bottom() {
    if (!jl_is_all_jewelry_landing()) {
        return;
    }

    $brand     = get_option('jl_brand_name', 'AURUM');
    $editorial = get_stylesheet_directory_uri() . '/assets/images/editorial/';
    $vis       = function_exists('jl_get_section_visibility_settings') ? jl_get_section_visibility_settings() : ['stores_section' => 1, 'trust_section' => 1];
    $store_img = function_exists('jl_get_site_image') ? jl_get_site_image('store_interior_banner', $editorial . 'store-interior.jpg') : ($editorial . 'store-interior.jpg');
    $showcase  = jl_get_all_jewelry_showcase_data();
    $boutique  = $showcase['primary_boutique'] ?? null;
    $address   = ($boutique && !empty($boutique['address'])) ? $boutique['address'] : get_option('jl_store_address', jl_t('store_address_default'));
    $hours     = ($boutique && !empty($boutique['working_hours'])) ? $boutique['working_hours'] : 'Daily, 09:00 – 20:00';
    $phone     = ($boutique && !empty($boutique['phone'])) ? $boutique['phone'] : get_option('jl_store_phone', '+998 71 205 22 22');
    ?>
    <div class="jl-editorial-bottom">
        <?php if (!empty($vis['stores_section'])) : ?>
        <section class="jl-stores-split">
            <div class="jl-stores-photo">
                <img src="<?php echo esc_url($store_img); ?>" alt="<?php echo esc_attr($brand); ?> boutique" loading="lazy" decoding="async">
                <span class="jl-stores-photo-badge">TASHKENT FLAGSHIP</span>
            </div>
            <div class="jl-stores-panel">
                <span class="jl-stores-kicker">PRIVATE BOUTIQUE EXPERIENCE</span>
                <h2><?php echo esc_html($brand . ' ' . jl_t('stores_suffix')); ?></h2>
                <p><?php echo esc_html(jl_t('stores_desc')); ?></p>

                <div class="jl-stores-details">
                    <div class="jl-stores-detail-item">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        <span><?php echo esc_html($address); ?></span>
                    </div>
                    <div class="jl-stores-detail-item">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        <span><?php echo esc_html($hours); ?></span>
                    </div>
                </div>

                <div class="jl-stores-actions">
                    <a href="<?php echo esc_url(home_url('/contact/')); ?>" class="jl-stores-btn">
                        <span><?php echo esc_html(jl_t('stores_btn')); ?></span>
                        <span aria-hidden="true">→</span>
                    </a>
                    <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $phone)); ?>" class="jl-stores-ghost-btn">
                        <span><?php echo esc_html($phone); ?></span>
                    </a>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <div class="jl-back-top-wrap">
            <button type="button" class="jl-back-top-btn" id="jlBackToTop">
                <span><?php echo esc_html(jl_t('back_to_top')); ?></span>
                <span class="jl-back-top-arrow" aria-hidden="true">↑</span>
            </button>
        </div>

        <?php if (!empty($vis['trust_section'])) : ?>
        <section class="jl-trust-grid" aria-label="Trust">
            <div class="jl-trust-item">
                <span class="jl-trust-num" aria-hidden="true">01</span>
                <span class="jl-trust-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5v0a5.5 5.5 0 0 1-5.5 5.5H11"/></svg>
                </span>
                <strong><?php echo esc_html(jl_t('trust1_title')); ?></strong>
                <p><?php echo esc_html(jl_t('trust1_desc')); ?></p>
            </div>
            <div class="jl-trust-item">
                <span class="jl-trust-num" aria-hidden="true">02</span>
                <span class="jl-trust-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                </span>
                <strong><?php echo esc_html(jl_t('trust2_title')); ?></strong>
                <p><?php echo esc_html(jl_t('trust2_desc')); ?></p>
            </div>
            <div class="jl-trust-item">
                <span class="jl-trust-num" aria-hidden="true">03</span>
                <span class="jl-trust-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M12 20v2"/><path d="m10 12 2-2 2 2-2 2Z"/></svg>
                </span>
                <strong><?php echo esc_html(jl_t('trust3_title')); ?></strong>
                <p><?php echo esc_html(jl_t('trust3_desc')); ?></p>
            </div>
            <div class="jl-trust-item">
                <span class="jl-trust-num" aria-hidden="true">04</span>
                <span class="jl-trust-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
                </span>
                <strong><?php echo esc_html(jl_t('trust4_title')); ?></strong>
                <p><?php echo esc_html(jl_t('trust4_desc')); ?></p>
            </div>
        </section>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Load category rotator banner slides 100% from DB (jl_sections[category_rotator]).
 */
function jl_get_category_rotator_slides_from_db($slug) {
    $rows = jl_get_sections([
        'section_key'   => 'category_rotator',
        'category_slug' => $slug,
        'active_only'   => true,
    ]);
    if (empty($rows)) {
        return null;
    }

    $slides = [];
    foreach ($rows as $r) {
        $slides[] = [
            'img'     => $r['image_url'],
            'title'   => $r['title'],
            'sub'     => $r['subtitle'],
            'contain' => ($r['image_fit'] === 'contain'),
            'pos'     => $r['image_position'] ?: 'center center',
        ];
    }

    $first = $rows[0];
    $url   = !empty($first['cta_url'])
        ? (preg_match('#^https?://#i', $first['cta_url']) ? $first['cta_url'] : home_url($first['cta_url']))
        : home_url('/product-category/' . $slug . '/');

    return [
        'eyebrow' => $first['eyebrow'] ?: ('AURUM ' . strtoupper($slug)),
        'cta'     => $first['cta_label'] ?: 'Shop now',
        'url'     => $url,
        'slides'  => $slides,
    ];
}

function jl_render_watch_rotator_banner($slug = 'watches') {
    $cfg = jl_get_category_rotator_slides_from_db($slug);
    if (!$cfg || empty($cfg['slides'])) {
        return;
    }

    $slides  = $cfg['slides'];
    $cta_url = $cfg['url'];
    $first   = $slides[0];
    ?>
    <div class="jl-watch-rotator" data-interval="4000" data-slides="<?php echo esc_attr(wp_json_encode($slides)); ?>">
        <div class="jl-watch-slides">
            <?php foreach ($slides as $idx => $slide) :
                $img_style = !empty($slide['pos']) ? 'object-position: ' . $slide['pos'] . ';' : '';
            ?>
                <a href="<?php echo esc_url($cta_url); ?>" class="jl-watch-slide <?php echo $idx === 0 ? 'is-active' : ''; ?> <?php echo !empty($slide['contain']) ? 'jl-watch-slide--contain' : ''; ?>" data-slide-index="<?php echo esc_attr((string) $idx); ?>">
                    <img src="<?php echo esc_url($slide['img']); ?>" alt="<?php echo esc_attr($slide['title']); ?>" <?php echo $img_style ? 'style="' . esc_attr($img_style) . '"' : ''; ?> decoding="async" loading="<?php echo $idx === 0 ? 'eager' : 'lazy'; ?>">
                </a>
            <?php endforeach; ?>
            <button type="button" class="jl-watch-nav jl-watch-prev" aria-label="Previous showcase">‹</button>
            <button type="button" class="jl-watch-nav jl-watch-next" aria-label="Next showcase">›</button>
            <div class="jl-watch-dots" role="tablist" aria-label="Showcase slides">
                <?php foreach ($slides as $idx => $slide) : ?>
                    <button type="button" class="jl-watch-dot <?php echo $idx === 0 ? 'is-active' : ''; ?>" data-slide-index="<?php echo esc_attr((string) $idx); ?>" aria-label="Slide <?php echo esc_attr((string) ($idx + 1)); ?>"></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="jl-watch-caption-bar">
            <div class="jl-watch-caption-text">
                <span class="jl-watch-eyebrow"><?php echo esc_html($cfg['eyebrow']); ?></span>
                <h3 class="jl-watch-caption-title"><?php echo esc_html($first['title']); ?></h3>
                <p class="jl-watch-caption-sub"><?php echo esc_html($first['sub']); ?></p>
            </div>
            <a href="<?php echo esc_url($cta_url); ?>" class="jl-watch-shop-btn"><?php echo esc_html($cfg['cta']); ?></a>
        </div>
    </div>
    <?php
}

// Kategoriya sahifalarida DB'da rotator slaydlar bo'lsa 2-qator boshiga joylashtirish
add_action('woocommerce_shop_loop', 'jl_inject_mid_grid_watch_banner', 5);
function jl_inject_mid_grid_watch_banner() {
    if (!function_exists('is_product_category') || !is_product_category()) {
        return;
    }
    $vis = function_exists('jl_get_section_visibility_settings') ? jl_get_section_visibility_settings() : ['category_rotators' => 1];
    if (empty($vis['category_rotators'])) {
        return;
    }
    $term = get_queried_object();
    $slug = ($term && !empty($term->slug)) ? $term->slug : '';
    if ($slug === '') {
        return;
    }
    $cfg = jl_get_category_rotator_slides_from_db($slug);
    if (!$cfg || empty($cfg['slides'])) {
        return;
    }
    global $wp_query;
    if ($wp_query && (int) $wp_query->current_post === 3) {
        echo '<li class="jl-watch-mid-banner-item">';
        jl_render_watch_rotator_banner($slug);
        echo '</li>';
    }
}
