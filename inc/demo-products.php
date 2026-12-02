<?php
/**
 * 60 ta namuna tillo taqinchoq mahsulotlarini rasmlari bilan avtomatik yuklash (har bo'limda 10 tadan)
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('init', 'jl_seed_ring_products_once', 30);
function jl_seed_ring_products_once() {
    if (get_option('jl_demo_rings_imported_v6') === '1') {
        return;
    }
    if (function_exists('jl_ensure_catalog_data_loaded')) {
        jl_ensure_catalog_data_loaded();
    }
    if (!class_exists('WC_Product_Simple') || !function_exists('wc_get_product_id_by_sku') || !function_exists('jl_get_full_catalog_seed_data')) {
        return;
    }

    @set_time_limit(180);

    // Oldingi rasmsiz namuna mahsulotlarni tozalash
    foreach (['AUR-UZ-001', 'AUR-ZR-002', 'AUR-BL-003'] as $old_sku) {
        $old_id = wc_get_product_id_by_sku($old_sku);
        if ($old_id && !has_post_thumbnail($old_id)) {
            wp_delete_post($old_id, true);
        }
    }

    // Barcha 6 ta bo'lim kategoriyalarini yaratish yoki olish
    $cat_map = [];
    foreach ([
        'rings'       => 'Rings',
        'earrings'    => 'Earrings',
        'bracelets'   => 'Bracelets',
        'pendants'    => 'Pendants',
        'chains'      => 'Chains',
        'watches'     => 'Watches',
        'accessories' => 'Accessories',
    ] as $slug => $label) {
        $term = term_exists($slug, 'product_cat');
        if (!$term) {
            $term = wp_insert_term($label, 'product_cat', ['slug' => $slug]);
        }
        if (!is_wp_error($term) && isset($term['term_id'])) {
            $cat_map[$slug] = (int) $term['term_id'];
        }
    }

    // Tezkor import uchun faqat asosiy katalog thumbnail o'lchamini yaratish
    $thumb_filter = function ($sizes) {
        return isset($sizes['woocommerce_thumbnail']) ? ['woocommerce_thumbnail' => $sizes['woocommerce_thumbnail']] : [];
    };
    add_filter('intermediate_image_sizes_advanced', $thumb_filter, 99);

    $products = jl_get_full_catalog_seed_data();
    $img_dir  = get_stylesheet_directory() . '/assets/images/products/';

    foreach ($products as $item) {
        $existing_id = wc_get_product_id_by_sku($item['sku']);
        $product     = $existing_id ? wc_get_product($existing_id) : new WC_Product_Simple();
        if (!$product) {
            $product = new WC_Product_Simple();
        }

        $product->set_name($item['en']['name']);
        $product->set_status('publish');
        $product->set_catalog_visibility('visible');
        $product->set_description($item['en']['desc']);
        $product->set_short_description($item['en']['short']);
        $product->set_regular_price($item['price']);
        $product->set_sku($item['sku']);
        $product->set_weight($item['weight']);
        $product->set_manage_stock(false);
        $product->set_stock_status('instock');

        if (isset($cat_map[$item['cat']])) {
            $product->set_category_ids([$cat_map[$item['cat']]]);
        }

        $attributes = [];
        foreach ([
            'Proba'    => $item['proba'],
            'Tosh'     => $item['stone'],
            'Material' => $item['color'],
        ] as $attr_name => $attr_val) {
            $attr = new WC_Product_Attribute();
            $attr->set_name($attr_name);
            $attr->set_options([$attr_val]);
            $attr->set_visible(true);
            $attributes[] = $attr;
        }
        $product->set_attributes($attributes);

        $product_id = $product->save();
        if ($product_id) {
            update_post_meta($product_id, '_jl_style_tag', $item['style']);
        }

        $img_path = $img_dir . $item['image'];
        if ($product_id && file_exists($img_path)) {
            $attach_id = jl_import_product_image($img_path, $item['image'], $product_id, $item['uz']['name']);
            if ($attach_id) {
                set_post_thumbnail($product_id, $attach_id);
            }
        }
    }

    remove_filter('intermediate_image_sizes_advanced', $thumb_filter, 99);
    delete_transient('jl_product_en_map_v1');
    delete_transient('jl_editorial_showcase_v1');
    update_option('jl_demo_rings_imported_v6', '1');
}

function jl_import_product_image($file_path, $filename, $post_id, $title) {
    $existing = get_posts([
        'post_type'      => 'attachment',
        'posts_per_page' => 1,
        'meta_key'       => '_jl_seed_file',
        'meta_value'     => $filename,
        'fields'         => 'ids',
    ]);
    if (!empty($existing)) {
        return (int) $existing[0];
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $contents = file_get_contents($file_path);
    if ($contents === false) {
        return 0;
    }

    $upload = wp_upload_bits($filename, null, $contents);
    if (!empty($upload['error'])) {
        return 0;
    }

    $filetype   = wp_check_filetype($upload['file'], null);
    $attachment = [
        'post_mime_type' => $filetype['type'] ?: 'image/jpeg',
        'post_title'     => sanitize_text_field($title),
        'post_content'   => '',
        'post_status'    => 'inherit',
    ];

    $attach_id = wp_insert_attachment($attachment, $upload['file'], $post_id);
    if (is_wp_error($attach_id) || !$attach_id) {
        return 0;
    }

    $attach_data = wp_generate_attachment_metadata($attach_id, $upload['file']);
    if (!empty($attach_data)) {
        wp_update_attachment_metadata($attach_id, $attach_data);
    }
    update_post_meta($attach_id, '_jl_seed_file', $filename);

    return (int) $attach_id;
}
