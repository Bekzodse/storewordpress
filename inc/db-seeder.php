<?php
/**
 * AURUM Jewelry Store — Idempotent Database Seeder
 * Migrates initial catalog metadata, editorial sections, category banners,
 * boutiques, buyback rates, and existing WooCommerce orders into normalized DB tables.
 * Once seeded, the entire application reads exclusively from the database.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('JL_DB_SEED_VERSION', '2.0.0');

/**
 * Compute normalized filter keys from raw material, stone, proba, and SKU.
 */
function jl_compute_product_filter_keys($material, $stone, $proba, $sku = '') {
    $metal_key = 'yellow-gold';
    $mat_lower = mb_strtolower(trim((string) $material));
    if (strpos($mat_lower, 'oq') !== false || strpos($mat_lower, 'white') !== false) {
        $metal_key = 'white-gold';
    } elseif (strpos($mat_lower, 'qizil') !== false || strpos($mat_lower, 'rose') !== false || strpos($mat_lower, 'pushti') !== false) {
        $metal_key = 'rose-gold';
    } elseif (strpos($mat_lower, 'platinum') !== false || strpos($mat_lower, 'platina') !== false) {
        $metal_key = 'platinum';
    }
    if ((string) $proba === '750' && $metal_key === 'white-gold') {
        $metal_key = 'white-gold platinum';
    }

    $stone_trim = trim((string) $stone);
    $stone_low  = mb_strtolower($stone_trim);
    if ($stone_trim === '' || $stone_low === 'toshsiz' || $stone_low === 'no stone' || $stone_low === 'none') {
        $paving_key = 'non-paved';
        $stone_key  = 'none';
    } elseif (in_array($stone_trim, ['Oq fianit', 'Tabiiy marvarid'], true) || strpos($stone_low, 'pearl') !== false) {
        $paving_key = 'semi-paved';
        $stone_key  = strpos($stone_low, 'marvarid') !== false || strpos($stone_low, 'pearl') !== false ? 'pearl-onyx' : 'diamond';
    } else {
        $paving_key = 'paved';
        if (strpos($stone_low, 'briliant') !== false || strpos($stone_low, 'diamond') !== false || strpos($stone_low, 'fianit') !== false || strpos($stone_low, 'zircon') !== false) {
            $stone_key = 'diamond';
        } elseif (strpos($stone_low, 'rubin') !== false || strpos($stone_low, 'ruby') !== false) {
            $stone_key = 'ruby';
        } elseif (strpos($stone_low, 'sapfir') !== false || strpos($stone_low, 'sapphire') !== false || strpos($stone_low, 'topaz') !== false) {
            $stone_key = 'sapphire';
        } elseif (strpos($stone_low, 'zumrad') !== false || strpos($stone_low, 'emerald') !== false) {
            $stone_key = 'emerald';
        } elseif (strpos($stone_low, 'oniks') !== false || strpos($stone_low, 'onyx') !== false || strpos($stone_low, 'ametist') !== false || strpos($stone_low, 'amethyst') !== false) {
            $stone_key = 'pearl-onyx';
        } else {
            $stone_key = 'diamond';
        }
    }

    $him_skus    = ['AUR-RG-102','AUR-RG-108','AUR-CH-502','AUR-CH-507','AUR-CH-508','AUR-AC-601','AUR-AC-603','AUR-AC-604','AUR-AC-606','AUR-AC-608','AUR-AC-609','AUR-WT-702','AUR-WT-704','AUR-WT-707','AUR-WT-709','AUR-WT-710'];
    $unisex_skus = ['AUR-RG-102','AUR-RG-108','AUR-CH-502','AUR-CH-507','AUR-CH-508','AUR-AC-601','AUR-AC-606','AUR-WT-709','AUR-WT-710'];
    if ($sku && in_array($sku, $him_skus, true)) {
        $gender_key = in_array($sku, $unisex_skus, true) ? 'her him' : 'him';
    } else {
        $gender_key = 'her';
    }

    return [
        'metal_key'  => $metal_key,
        'paving_key' => $paving_key,
        'stone_key'  => $stone_key,
        'gender_key' => $gender_key,
    ];
}

/**
 * Run all seeders idempotently.
 */
function jl_seed_database_all($force = false) {
    if (!$force && get_option('jl_db_seed_version') === JL_DB_SEED_VERSION) {
        return;
    }

    jl_run_database_migrations();
    jl_seed_product_meta_table();
    jl_seed_sections_table();
    jl_seed_boutiques_table();
    jl_seed_buyback_rates_table();
    jl_seed_existing_orders_into_payments();
    if (function_exists('jl_sync_existing_media_to_assets')) {
        jl_sync_existing_media_to_assets();
    }

    update_option('jl_db_seed_version', JL_DB_SEED_VERSION);
}

/**
 * 1. Seed jl_product_meta from all WooCommerce products + initial translations.
 */
function jl_seed_product_meta_table() {
    global $wpdb;
    if (!function_exists('wc_get_products')) {
        return;
    }

    $table = jl_db_table('product_meta');

    // Load initial seed translations map once during seeding only
    $seed_by_sku = [];
    if (function_exists('jl_ensure_catalog_data_loaded')) {
        jl_ensure_catalog_data_loaded();
    }
    if (function_exists('jl_get_full_catalog_seed_data')) {
        foreach (jl_get_full_catalog_seed_data() as $idx => $item) {
            $item['_sort'] = $idx + 1;
            $seed_by_sku[$item['sku']] = $item;
        }
    }

    $product_ids = wc_get_products([
        'limit'  => -1,
        'status' => ['publish', 'draft', 'private'],
        'return' => 'ids',
    ]);

    foreach ($product_ids as $pid) {
        $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE product_id = %d", $pid));
        if ($exists > 0) {
            continue;
        }

        $product = wc_get_product($pid);
        if (!$product) {
            continue;
        }

        $sku      = trim((string) $product->get_sku()) ?: ('AUR-PRD-' . $pid);
        $seed     = isset($seed_by_sku[$sku]) ? $seed_by_sku[$sku] : null;
        $proba    = trim((string) $product->get_attribute('Proba')) ?: ($seed['proba'] ?? '585');
        $material = trim((string) $product->get_attribute('Material')) ?: ($seed['color'] ?? 'Yellow gold');
        $stone    = trim((string) $product->get_attribute('Tosh')) ?: ($seed['stone'] ?? 'No stone');
        $style    = get_post_meta($pid, '_jl_style_tag', true) ?: ($seed['style'] ?? 'elegant');
        $keys     = jl_compute_product_filter_keys($material, $stone, $proba, $sku);

        $terms    = wp_get_post_terms($pid, 'product_cat', ['fields' => 'slugs']);
        $cat_slug = (!is_wp_error($terms) && !empty($terms)) ? (string) $terms[0] : ($seed['cat'] ?? '');

        $now = current_time('mysql');
        $wpdb->insert(
            $table,
            [
                'product_id'          => (int) $pid,
                'sku'                 => $sku,
                'category_slug'       => $cat_slug,
                'proba'               => $proba,
                'metal_key'           => $keys['metal_key'],
                'material_label'      => $material,
                'stone_key'           => $keys['stone_key'],
                'stone_label'         => $stone,
                'paving_key'          => $keys['paving_key'],
                'gender_key'          => $keys['gender_key'],
                'style_tag'           => $style,
                'weight_grams'        => (float) ($product->get_weight() ?: ($seed['weight'] ?? 0)),
                'price_uzs'           => (float) ($product->get_regular_price() ?: $product->get_price() ?: ($seed['price'] ?? 0)),
                'stock_status'        => (string) $product->get_stock_status(),
                'name_en'             => $seed['en']['name'] ?? $product->get_name(),
                'name_uz'             => $seed['uz']['name'] ?? $product->get_name(),
                'name_ru'             => $seed['ru']['name'] ?? $product->get_name(),
                'short_en'            => $seed['en']['short'] ?? wp_strip_all_tags($product->get_short_description()),
                'short_uz'            => $seed['uz']['short'] ?? wp_strip_all_tags($product->get_short_description()),
                'short_ru'            => $seed['ru']['short'] ?? wp_strip_all_tags($product->get_short_description()),
                'desc_en'             => $seed['en']['desc'] ?? wp_strip_all_tags($product->get_description()),
                'desc_uz'             => $seed['uz']['desc'] ?? wp_strip_all_tags($product->get_description()),
                'desc_ru'             => $seed['ru']['desc'] ?? wp_strip_all_tags($product->get_description()),
                'image_attachment_id' => (int) $product->get_image_id(),
                'sort_order'          => (int) ($seed['_sort'] ?? 999),
                'created_at'          => $now,
                'updated_at'          => $now,
            ]
        );
    }
}

/**
 * 2. Seed jl_sections (story cards, featured collections, category heroes, category rotator slides).
 */
function jl_seed_sections_table() {
    global $wpdb;
    $table = jl_db_table('sections');

    $existing_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    if ($existing_count > 0) {
        return;
    }

    $editorial = get_stylesheet_directory_uri() . '/assets/images/editorial/';
    $now       = current_time('mysql');

    $sku_to_id = function ($sku) {
        return function_exists('wc_get_product_id_by_sku') ? (int) wc_get_product_id_by_sku($sku) : 0;
    };

    $rows = [
        // Story cards on All Jewelry landing
        [
            'section_key' => 'story_card',
            'slug'        => 'story-rings',
            'category_slug' => 'rings',
            'eyebrow'     => 'SIGNATURE RINGS',
            'title'       => 'Fine 585 & 750 Gold Rings',
            'subtitle'    => 'Handcrafted solitaires, sculpted bands, and heirloom diamond pieces.',
            'cta_label'   => 'Explore Rings',
            'cta_url'     => '/product-category/rings/',
            'image_url'   => $editorial . 'story-1-rings.jpg',
            'sort_order'  => 1,
        ],
        [
            'section_key' => 'story_card',
            'slug'        => 'story-burgundy',
            'category_slug' => '',
            'eyebrow'     => 'SEASONAL EDIT',
            'title'       => 'The Burgundy Collection',
            'subtitle'    => 'Deep royal tones paired with radiant 585 and 750 gold silhouettes.',
            'cta_label'   => 'Get Inspired',
            'cta_url'     => '#jlInspiredSection',
            'image_url'   => $editorial . 'story-2-model.jpg',
            'sort_order'  => 2,
        ],
        [
            'section_key' => 'story_card',
            'slug'        => 'story-earrings',
            'category_slug' => 'earrings',
            'eyebrow'     => 'LUMINOUS ACCENTS',
            'title'       => 'Sculpted Gold Earrings',
            'subtitle'    => 'Everyday hoops and diamond chandelier drops crafted for elegance.',
            'cta_label'   => 'Explore Earrings',
            'cta_url'     => '/product-category/earrings/',
            'image_url'   => $editorial . 'story-3-earrings.jpg',
            'sort_order'  => 3,
        ],

        // Featured collections tabs on All Jewelry landing
        [
            'section_key'       => 'featured_collection',
            'slug'              => 'metropolitan',
            'eyebrow'           => 'COLLECTION',
            'title'             => 'Metropolitan',
            'subtitle'          => 'Architectural solitaires with modern precision.',
            'cta_label'         => 'Buy now',
            'image_url'         => $editorial . 'collection-model.jpg',
            'linked_product_id' => $sku_to_id('AUR-RG-104'),
            'sort_order'        => 1,
        ],
        [
            'section_key'       => 'featured_collection',
            'slug'              => 'victorian',
            'eyebrow'           => 'COLLECTION',
            'title'             => 'Victorian',
            'subtitle'          => 'Heritage crown textures inspired by royal goldsmithing.',
            'cta_label'         => 'Buy now',
            'image_url'         => $editorial . 'collection-model.jpg',
            'linked_product_id' => $sku_to_id('AUR-RG-103'),
            'sort_order'        => 2,
        ],
        [
            'section_key'       => 'featured_collection',
            'slug'              => 'midnight',
            'eyebrow'           => 'COLLECTION',
            'title'             => 'Midnight',
            'subtitle'          => 'Sapphire and diamond luminescence in 750 white gold.',
            'cta_label'         => 'Buy now',
            'image_url'         => $editorial . 'collection-model.jpg',
            'linked_product_id' => $sku_to_id('AUR-BR-202'),
            'sort_order'        => 3,
        ],
        [
            'section_key'       => 'featured_collection',
            'slug'              => 'scarlet',
            'eyebrow'           => 'COLLECTION',
            'title'             => 'Scarlet',
            'subtitle'          => 'Bold split-band silhouettes crafted to make a statement.',
            'cta_label'         => 'Buy now',
            'image_url'         => $editorial . 'collection-model.jpg',
            'linked_product_id' => $sku_to_id('AUR-RG-101'),
            'sort_order'        => 4,
        ],

        // Category Hero Banners
        [
            'section_key'   => 'category_hero',
            'slug'          => 'hero-rings',
            'category_slug' => 'rings',
            'title'         => 'Rings',
            'description'   => 'Timeless symbols of love and elegance. Handcrafted 585 and 750 gold and diamond rings.',
            'image_url'     => $editorial . 'category-rings-burgundy.jpg',
            'sort_order'    => 1,
        ],
        [
            'section_key'   => 'category_hero',
            'slug'          => 'hero-earrings',
            'category_slug' => 'earrings',
            'title'         => 'Earrings',
            'description'   => 'Refined gold and gemstone earrings crafted to illuminate both everyday looks and evening occasions.',
            'image_url'     => $editorial . 'category-earrings-burgundy.jpg',
            'sort_order'    => 2,
        ],
        [
            'section_key'   => 'category_hero',
            'slug'          => 'hero-bracelets',
            'category_slug' => 'bracelets',
            'title'         => 'Bracelets',
            'description'   => 'Sculpted 585 and 750 gold bracelets, tennis settings, and fine layered chains.',
            'image_url'     => $editorial . 'category-bracelets-burgundy.jpg',
            'sort_order'    => 3,
        ],
        [
            'section_key'   => 'category_hero',
            'slug'          => 'hero-pendants',
            'category_slug' => 'pendants',
            'title'         => 'Pendants',
            'description'   => 'Luminous gold and precious gemstone pendants designed to sit gracefully near the heart.',
            'image_url'     => $editorial . 'category-pendants-burgundy.jpg',
            'sort_order'    => 4,
        ],
        [
            'section_key'   => 'category_hero',
            'slug'          => 'hero-chains',
            'category_slug' => 'chains',
            'title'         => 'Chains',
            'description'   => 'Mirror-polished link, herringbone, and box chains in yellow, white, and rose gold.',
            'image_url'     => $editorial . 'category-chains-burgundy.jpg',
            'sort_order'    => 5,
        ],
        [
            'section_key'   => 'category_hero',
            'slug'          => 'hero-watches',
            'category_slug' => 'watches',
            'title'         => 'Watches',
            'description'   => 'Precision luxury timepieces uniting sapphire crystals, luminous dials, and refined craftsmanship.',
            'image_url'     => $editorial . 'category-watches-burgundy.jpg',
            'sort_order'    => 6,
        ],
        [
            'section_key'   => 'category_hero',
            'slug'          => 'hero-accessories',
            'category_slug' => 'accessories',
            'title'         => 'Accessories',
            'description'   => 'Curated jewellery accessories, velvet travel cases, and signature gifting accents.',
            'image_url'     => $editorial . 'category-model-burgundy.jpg',
            'sort_order'    => 7,
        ],

        // Category Rotator Slides — Watches
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'watches-slide-1',
            'category_slug' => 'watches',
            'eyebrow'       => 'AURUM TIMEPIECES',
            'title'         => 'Stainless steel watches',
            'subtitle'      => 'Sporty luxury for your wrist.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/watches/',
            'image_url'     => $editorial . 'watch-photo-1.jpg',
            'image_fit'     => 'cover',
            'image_position'=> 'center center',
            'sort_order'    => 1,
        ],
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'watches-slide-2',
            'category_slug' => 'watches',
            'eyebrow'       => 'AURUM TIMEPIECES',
            'title'         => 'Black tone watches',
            'subtitle'      => 'Channel your inner mystery with black watches.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/watches/',
            'image_url'     => $editorial . 'watch-photo-2.jpg',
            'image_fit'     => 'contain',
            'image_position'=> 'center center',
            'sort_order'    => 2,
        ],
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'watches-slide-3',
            'category_slug' => 'watches',
            'eyebrow'       => 'AURUM TIMEPIECES',
            'title'         => 'White Watches',
            'subtitle'      => 'Explore timeless designs with luminous crystals.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/watches/',
            'image_url'     => $editorial . 'watch-photo-3.jpg',
            'image_fit'     => 'cover',
            'image_position'=> 'center center',
            'sort_order'    => 3,
        ],

        // Category Rotator Slides — Bracelets
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'bracelets-slide-1',
            'category_slug' => 'bracelets',
            'eyebrow'       => 'AURUM BRACELETS',
            'title'         => 'Sculpted gold link bracelets',
            'subtitle'      => 'Bold 585 yellow gold links for effortless everyday luxury.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/bracelets/',
            'image_url'     => $editorial . 'bracelet-photo-1.png',
            'image_fit'     => 'cover',
            'image_position'=> 'center 74%',
            'sort_order'    => 1,
        ],
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'bracelets-slide-2',
            'category_slug' => 'bracelets',
            'eyebrow'       => 'AURUM BRACELETS',
            'title'         => 'Layered fine chains',
            'subtitle'      => 'Stack white, yellow, and rose gold bracelets with grace.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/bracelets/',
            'image_url'     => $editorial . 'bracelet-photo-2.jpg',
            'image_fit'     => 'cover',
            'image_position'=> 'center 62%',
            'sort_order'    => 2,
        ],
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'bracelets-slide-3',
            'category_slug' => 'bracelets',
            'eyebrow'       => 'AURUM BRACELETS',
            'title'         => 'Signature wrist styling',
            'subtitle'      => 'Refined bangles and slender gold chains crafted to shine.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/bracelets/',
            'image_url'     => $editorial . 'bracelet-photo-3.png',
            'image_fit'     => 'cover',
            'image_position'=> 'center 68%',
            'sort_order'    => 3,
        ],

        // Category Rotator Slides — Chains
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'chains-slide-1',
            'category_slug' => 'chains',
            'eyebrow'       => 'AURUM CHAINS',
            'title'         => 'Architectural link chains',
            'subtitle'      => 'Bold 585 yellow gold links designed to command attention.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/chains/',
            'image_url'     => $editorial . 'chain-photo-1.jpg',
            'image_fit'     => 'cover',
            'image_position'=> 'center 25%',
            'sort_order'    => 1,
        ],
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'chains-slide-2',
            'category_slug' => 'chains',
            'eyebrow'       => 'AURUM CHAINS',
            'title'         => 'Statement collar chains',
            'subtitle'      => 'Sculpted toggle-clasp gold chains crafted for timeless poise.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/chains/',
            'image_url'     => $editorial . 'chain-photo-2.jpg',
            'image_fit'     => 'cover',
            'image_position'=> 'center 42%',
            'sort_order'    => 2,
        ],
        [
            'section_key'   => 'category_rotator',
            'slug'          => 'chains-slide-3',
            'category_slug' => 'chains',
            'eyebrow'       => 'AURUM CHAINS',
            'title'         => 'White, rose & yellow gold',
            'subtitle'      => 'Adjustable mirror-finish box chains in every precious tone.',
            'cta_label'     => 'Shop now',
            'cta_url'       => '/product-category/chains/',
            'image_url'     => $editorial . 'chain-photo-3.png',
            'image_fit'     => 'cover',
            'image_position'=> 'center 45%',
            'sort_order'    => 3,
        ],
    ];

    foreach ($rows as $row) {
        $wpdb->insert($table, array_merge([
            'section_key'         => '',
            'slug'                => '',
            'category_slug'       => '',
            'eyebrow'             => '',
            'title'               => '',
            'subtitle'            => '',
            'description'         => '',
            'cta_label'           => '',
            'cta_url'             => '',
            'image_url'           => '',
            'image_attachment_id' => 0,
            'image_fit'           => 'cover',
            'image_position'      => 'center center',
            'linked_product_id'   => 0,
            'sort_order'          => 0,
            'is_active'           => 1,
            'created_at'          => $now,
            'updated_at'          => $now,
        ], $row));
    }
}

/**
 * 3. Seed jl_boutiques (store salons).
 */
function jl_seed_boutiques_table() {
    global $wpdb;
    $table = jl_db_table('boutiques');
    if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}") > 0) {
        return;
    }

    $now = current_time('mysql');
    $boutiques = [
        [
            'slug'          => 'chilonzor-flagship',
            'badge'         => 'Flagship Boutique',
            'name'          => 'Chilonzor Salon',
            'address'       => '50 Chilonzor District, Tashkent 100097, Uzbekistan',
            'city'          => 'Tashkent',
            'working_hours' => 'Daily, 09:00 – 20:00',
            'phone'         => get_option('jl_store_phone', '+998 71 205 22 22'),
            'email'         => get_option('jl_store_email', 'info@aurum.uz'),
            'map_url'       => 'https://maps.google.com/?q=Chilonzor+Tashkent',
            'sort_order'    => 1,
            'is_active'     => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ],
        [
            'slug'          => 'amir-temur-centre',
            'badge'         => 'City Centre',
            'name'          => 'Amir Temur Avenue Salon',
            'address'       => '18 Amir Temur Avenue, Yunusabad District, Tashkent',
            'city'          => 'Tashkent',
            'working_hours' => 'Daily, 10:00 – 21:00',
            'phone'         => get_option('jl_store_phone', '+998 71 205 22 22'),
            'email'         => get_option('jl_store_email', 'info@aurum.uz'),
            'map_url'       => 'https://maps.google.com/?q=Amir+Temur+Avenue+Tashkent',
            'sort_order'    => 2,
            'is_active'     => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ],
    ];

    foreach ($boutiques as $b) {
        $wpdb->insert($table, $b);
    }
}

/**
 * 4. Seed jl_buyback_rates from current options.
 */
function jl_seed_buyback_rates_table() {
    global $wpdb;
    $table = jl_db_table('buyback_rates');
    if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}") > 0) {
        return;
    }

    $now      = current_time('mysql');
    $usd_rate = 1.0;
    $r999     = 112.0;
    $r750     = 84.0;
    $r585     = 59.0;

    $rates = [
        [
            'proba'              => '999.9',
            'price_per_gram_uzs' => $r999,
            'usd_rate'           => $usd_rate,
            'note_en'            => 'Today’s bullion buyback rate',
            'note_uz'            => 'Bugungi qabul narxi',
            'note_ru'            => 'Сегодняшний курс приёма',
            'is_active'          => 1,
            'updated_by'         => 0,
            'created_at'         => $now,
            'updated_at'         => $now,
        ],
        [
            'proba'              => '750',
            'price_per_gram_uzs' => $r750,
            'usd_rate'           => $usd_rate,
            'note_en'            => '750 hallmark gold buyback',
            'note_uz'            => '750 proba qayta xarid narxi',
            'note_ru'            => 'Курс выкупа золота 750 пробы',
            'is_active'          => 1,
            'updated_by'         => 0,
            'created_at'         => $now,
            'updated_at'         => $now,
        ],
        [
            'proba'              => '585',
            'price_per_gram_uzs' => $r585,
            'usd_rate'           => $usd_rate,
            'note_en'            => 'Active 585 gold buyback rate',
            'note_uz'            => 'Amaldagi qayta xarid narxi',
            'note_ru'            => 'Действующий курс выкупа',
            'is_active'          => 1,
            'updated_by'         => 0,
            'created_at'         => $now,
            'updated_at'         => $now,
        ],
    ];

    foreach ($rates as $r) {
        $wpdb->insert($table, $r);
    }
}

/**
 * 5. Sync existing WooCommerce orders into jl_payments ledger idempotently.
 */
function jl_seed_existing_orders_into_payments() {
    if (!function_exists('wc_get_orders') || !function_exists('jl_sync_payment_from_wc_order')) {
        return;
    }
    $orders = wc_get_orders(['limit' => 200, 'return' => 'objects']);
    if (!is_array($orders)) {
        return;
    }
    foreach ($orders as $order) {
        jl_sync_payment_from_wc_order($order);
    }
}

add_action('init', 'jl_bootstrap_database_seeder', 45);
function jl_bootstrap_database_seeder() {
    if (get_option('jl_db_seed_version') !== JL_DB_SEED_VERSION) {
        jl_seed_database_all(false);
    }
}
