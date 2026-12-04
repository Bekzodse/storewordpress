<?php
/**
 * AURUM Jewelry Store — Relational Database Repository & CRUD Service Layer
 * Provides validated CRUD, duplicate prevention, pagination, filtering, searching,
 * sorting, and WooCommerce synchronization across all domain entities.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================================
 * 1. SESSION & WISHLIST IDENTITY HELPERS
 * ============================================================================ */

function jl_get_or_create_session_token($create = true) {
    static $runtime_token = null;
    if ($runtime_token !== null) {
        return $runtime_token;
    }

    if (!empty($_COOKIE['jl_session_token'])) {
        $tok = preg_replace('/[^a-f0-9]/', '', strtolower((string) $_COOKIE['jl_session_token']));
        if (strlen($tok) >= 32) {
            $runtime_token = substr($tok, 0, 64);
            return $runtime_token;
        }
    }

    if (!$create) {
        return '';
    }

    try {
        $tok = bin2hex(random_bytes(24));
    } catch (Exception $e) {
        $tok = md5(uniqid('jl_', true) . wp_rand());
    }

    $runtime_token = $tok;
    if (!headers_sent()) {
        setcookie('jl_session_token', $tok, [
            'expires'  => time() + 60 * DAY_IN_SECONDS,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE['jl_session_token'] = $tok;
    return $runtime_token;
}

function jl_resolve_wishlist_owner($create_guest = true) {
    $user_id = get_current_user_id();
    if ($user_id > 0) {
        return ['user_id' => $user_id, 'session_token' => ''];
    }
    return ['user_id' => 0, 'session_token' => jl_get_or_create_session_token($create_guest)];
}

// Merge guest DB wishlist into logged-in user's DB wishlist on login
add_action('wp_login', 'jl_merge_guest_wishlist_on_login', 10, 2);
function jl_merge_guest_wishlist_on_login($user_login, $user) {
    if (!$user || empty($user->ID)) {
        return;
    }
    $token = jl_get_or_create_session_token(false);
    if ($token === '') {
        return;
    }
    jl_wishlist_merge_session_to_user($token, (int) $user->ID);
}

/* ============================================================================
 * 2. PRODUCTS REPOSITORY (WooCommerce Product + jl_product_meta)
 * ============================================================================ */

function jl_sync_product_meta_from_wc($product_id, $extra = []) {
    global $wpdb;
    $product_id = (int) $product_id;
    if ($product_id <= 0 || !function_exists('wc_get_product')) {
        return false;
    }
    $product = wc_get_product($product_id);
    if (!$product) {
        return false;
    }

    $table    = jl_db_table('product_meta');
    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id = %d", $product_id), ARRAY_A);

    $sku      = isset($extra['sku']) ? sanitize_text_field($extra['sku']) : (trim((string) $product->get_sku()) ?: ('AUR-PRD-' . $product_id));
    $proba    = isset($extra['proba']) ? sanitize_text_field($extra['proba']) : (trim((string) $product->get_attribute('Proba')) ?: ($existing['proba'] ?? '585'));
    $material = isset($extra['material_label']) ? sanitize_text_field($extra['material_label']) : (trim((string) $product->get_attribute('Material')) ?: ($existing['material_label'] ?? 'Yellow gold'));
    $stone    = isset($extra['stone_label']) ? sanitize_text_field($extra['stone_label']) : (trim((string) $product->get_attribute('Tosh')) ?: ($existing['stone_label'] ?? 'No stone'));
    $style    = isset($extra['style_tag']) ? sanitize_key($extra['style_tag']) : (get_post_meta($product_id, '_jl_style_tag', true) ?: ($existing['style_tag'] ?? 'elegant'));

    $computed = jl_compute_product_filter_keys($material, $stone, $proba, $sku);
    $metal_key  = !empty($extra['metal_key']) ? sanitize_text_field($extra['metal_key']) : $computed['metal_key'];
    $stone_key  = !empty($extra['stone_key']) ? sanitize_text_field($extra['stone_key']) : $computed['stone_key'];
    $paving_key = !empty($extra['paving_key']) ? sanitize_text_field($extra['paving_key']) : $computed['paving_key'];
    $gender_key = !empty($extra['gender_key']) ? sanitize_text_field($extra['gender_key']) : ($existing['gender_key'] ?? $computed['gender_key']);

    $terms    = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'slugs']);
    $cat_slug = isset($extra['category_slug']) && $extra['category_slug'] !== ''
        ? sanitize_title($extra['category_slug'])
        : ((!is_wp_error($terms) && !empty($terms)) ? (string) $terms[0] : ($existing['category_slug'] ?? ''));

    $now  = current_time('mysql');
    $data = [
        'product_id'          => $product_id,
        'sku'                 => $sku,
        'category_slug'       => $cat_slug,
        'proba'               => $proba,
        'metal_key'           => $metal_key,
        'material_label'      => $material,
        'stone_key'           => $stone_key,
        'stone_label'         => $stone,
        'paving_key'          => $paving_key,
        'gender_key'          => $gender_key,
        'style_tag'           => $style,
        'weight_grams'        => isset($extra['weight_grams']) ? (float) $extra['weight_grams'] : (float) ($product->get_weight() ?: 0),
        'price_uzs'           => isset($extra['price_uzs']) ? (float) $extra['price_uzs'] : (float) ($product->get_price() ?: $product->get_regular_price() ?: 0),
        'stock_status'        => (string) $product->get_stock_status(),
        'name_en'             => isset($extra['name_en']) ? sanitize_text_field($extra['name_en']) : (!empty($existing['name_en']) ? $existing['name_en'] : $product->get_name()),
        'name_uz'             => isset($extra['name_uz']) ? sanitize_text_field($extra['name_uz']) : (!empty($existing['name_uz']) ? $existing['name_uz'] : $product->get_name()),
        'name_ru'             => isset($extra['name_ru']) ? sanitize_text_field($extra['name_ru']) : (!empty($existing['name_ru']) ? $existing['name_ru'] : $product->get_name()),
        'short_en'            => isset($extra['short_en']) ? sanitize_textarea_field($extra['short_en']) : ($existing['short_en'] ?? wp_strip_all_tags($product->get_short_description())),
        'short_uz'            => isset($extra['short_uz']) ? sanitize_textarea_field($extra['short_uz']) : ($existing['short_uz'] ?? wp_strip_all_tags($product->get_short_description())),
        'short_ru'            => isset($extra['short_ru']) ? sanitize_textarea_field($extra['short_ru']) : ($existing['short_ru'] ?? wp_strip_all_tags($product->get_short_description())),
        'desc_en'             => isset($extra['desc_en']) ? wp_kses_post($extra['desc_en']) : ($existing['desc_en'] ?? wp_strip_all_tags($product->get_description())),
        'desc_uz'             => isset($extra['desc_uz']) ? wp_kses_post($extra['desc_uz']) : ($existing['desc_uz'] ?? wp_strip_all_tags($product->get_description())),
        'desc_ru'             => isset($extra['desc_ru']) ? wp_kses_post($extra['desc_ru']) : ($existing['desc_ru'] ?? wp_strip_all_tags($product->get_description())),
        'image_attachment_id' => (int) $product->get_image_id(),
        'manage_stock'        => $product->get_manage_stock() ? 1 : 0,
        'stock_quantity'      => (int) ($product->get_stock_quantity() ?? 0),
        'gallery_ids'         => implode(',', array_map('intval', (array) $product->get_gallery_image_ids())),
        'sort_order'          => isset($extra['sort_order']) ? (int) $extra['sort_order'] : (int) ($existing['sort_order'] ?? 500),
        'updated_at'          => $now,
    ];

    if ($existing) {
        $wpdb->update($table, $data, ['product_id' => $product_id]);
    } else {
        $data['created_at'] = $now;
        $wpdb->insert($table, $data);
    }

    delete_transient('jl_editorial_showcase_v1');
    delete_transient('jl_product_en_map_v1');
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_catalog();
    }
    jl_reset_product_meta_runtime_cache($product_id);
    return true;
}

add_action('woocommerce_update_product', 'jl_on_wc_product_saved', 20, 1);
add_action('woocommerce_new_product', 'jl_on_wc_product_saved', 20, 1);
function jl_on_wc_product_saved($product_id) {
    static $in_sync = false;
    if ($in_sync) {
        return;
    }
    $in_sync = true;
    jl_sync_product_meta_from_wc($product_id);
    $in_sync = false;
}

add_action('before_delete_post', 'jl_on_wc_product_deleted', 10, 1);
function jl_on_wc_product_deleted($post_id) {
    if (get_post_type($post_id) !== 'product') {
        return;
    }
    global $wpdb;
    $wpdb->delete(jl_db_table('product_meta'), ['product_id' => (int) $post_id], ['%d']);
    $wpdb->delete(jl_db_table('wishlists'), ['product_id' => (int) $post_id], ['%d']);
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_catalog();
    }
    jl_reset_product_meta_runtime_cache((int) $post_id);
    delete_transient('jl_editorial_showcase_v1');
    delete_transient('jl_product_en_map_v1');
}

/**
 * Per-request batch preloader for jl_product_meta (eliminates N+1 queries in product loops).
 */
function &jl_product_meta_runtime_store() {
    static $store = [];
    return $store;
}

function jl_reset_product_meta_runtime_cache($product_id = 0) {
    $store = &jl_product_meta_runtime_store();
    if ((int) $product_id > 0) {
        unset($store[(int) $product_id]);
    } else {
        $store = [];
    }
}

function jl_preload_product_meta_cache($product_ids) {
    global $wpdb;
    $store = &jl_product_meta_runtime_store();
    $ids   = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));
    $need  = [];
    foreach ($ids as $id) {
        if (!array_key_exists($id, $store)) {
            $need[] = $id;
        }
    }
    if (empty($need)) {
        return;
    }
    $table = jl_db_table('product_meta');
    $ph    = implode(',', array_fill(0, count($need), '%d'));
    $rows  = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE product_id IN ({$ph})", $need), ARRAY_A);
    foreach ($need as $id) {
        $store[$id] = null;
    }
    foreach ((array) $rows as $r) {
        $store[(int) $r['product_id']] = $r;
    }
}

function jl_get_product_meta_row($product_id) {
    $pid   = (int) $product_id;
    $store = &jl_product_meta_runtime_store();
    if (array_key_exists($pid, $store)) {
        return $store[$pid];
    }
    global $wpdb;
    $table       = jl_db_table('product_meta');
    $row         = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE product_id = %d", $pid), ARRAY_A);
    $store[$pid] = $row ?: null;
    return $store[$pid];
}

function jl_get_product_meta_by_sku($sku) {
    global $wpdb;
    $table = jl_db_table('product_meta');
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE sku = %s", (string) $sku), ARRAY_A);
}

/**
 * Paginated, filtered, searchable, sortable product catalog query backed by jl_product_meta + wp_posts.
 */
function jl_query_products($args = []) {
    global $wpdb;
    $table = jl_db_table('product_meta');
    $posts = $wpdb->posts;

    $page     = max(1, (int) ($args['page'] ?? 1));
    $per_page = min(100, max(1, (int) ($args['per_page'] ?? 12)));
    $offset   = ($page - 1) * $per_page;

    $where  = ["p.post_type = 'product'", "p.post_status = 'publish'"];
    $params = [];

    if (!empty($args['category'])) {
        $where[]  = 'm.category_slug = %s';
        $params[] = sanitize_title($args['category']);
    }

    if (!empty($args['proba'])) {
        $probas = array_filter(array_map('sanitize_text_field', (array) $args['proba']));
        if (!empty($probas)) {
            $ph = implode(',', array_fill(0, count($probas), '%s'));
            $where[] = "m.proba IN ({$ph})";
            $params  = array_merge($params, $probas);
        }
    }

    if (!empty($args['metal'])) {
        $metals = array_filter(array_map('sanitize_title', (array) $args['metal']));
        if (!empty($metals)) {
            $or = [];
            foreach ($metals as $m) {
                $or[]     = 'm.metal_key LIKE %s';
                $params[] = '%' . $wpdb->esc_like($m) . '%';
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
    }

    if (!empty($args['stone'])) {
        $stones = array_filter(array_map('sanitize_title', (array) $args['stone']));
        if (!empty($stones)) {
            $ph = implode(',', array_fill(0, count($stones), '%s'));
            $where[] = "m.stone_key IN ({$ph})";
            $params  = array_merge($params, $stones);
        }
    }

    if (!empty($args['paving'])) {
        $pavings = array_filter(array_map('sanitize_title', (array) $args['paving']));
        if (!empty($pavings)) {
            $ph = implode(',', array_fill(0, count($pavings), '%s'));
            $where[] = "m.paving_key IN ({$ph})";
            $params  = array_merge($params, $pavings);
        }
    }

    if (!empty($args['gender'])) {
        $genders = array_filter(array_map('sanitize_title', (array) $args['gender']));
        if (!empty($genders)) {
            $or = [];
            foreach ($genders as $g) {
                $or[]     = 'm.gender_key LIKE %s';
                $params[] = '%' . $wpdb->esc_like($g) . '%';
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
    }

    if (!empty($args['style'])) {
        $where[]  = 'm.style_tag = %s';
        $params[] = sanitize_key($args['style']);
    }

    if (!empty($args['stock'])) {
        $stock_vals = (array) $args['stock'];
        if (in_array('online', $stock_vals, true) || in_array('instock', $stock_vals, true)) {
            $where[] = "m.stock_status = 'instock'";
        } elseif (in_array('outofstock', $stock_vals, true)) {
            $where[] = "m.stock_status = 'outofstock'";
        }
    }

    if (isset($args['min_price']) && $args['min_price'] !== '' && is_numeric($args['min_price'])) {
        $where[]  = 'm.price_uzs >= %f';
        $params[] = (float) $args['min_price'];
    }
    if (isset($args['max_price']) && $args['max_price'] !== '' && is_numeric($args['max_price'])) {
        $where[]  = 'm.price_uzs <= %f';
        $params[] = (float) $args['max_price'];
    }

    if (!empty($args['search'])) {
        $like = '%' . $wpdb->esc_like(sanitize_text_field($args['search'])) . '%';
        $where[] = '(m.sku LIKE %s OR m.name_en LIKE %s OR m.name_uz LIKE %s OR m.name_ru LIKE %s OR m.short_en LIKE %s OR m.stone_label LIKE %s OR m.material_label LIKE %s)';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
    }

    $sort = sanitize_key($args['sort'] ?? 'recommended');
    switch ($sort) {
        case 'price-asc':
        case 'price_asc':
            $order_by = 'm.price_uzs ASC, m.id ASC';
            break;
        case 'price-desc':
        case 'price_desc':
            $order_by = 'm.price_uzs DESC, m.id ASC';
            break;
        case 'newest':
            $order_by = 'm.created_at DESC, m.id DESC';
            break;
        case 'name-asc':
            $order_by = 'm.name_en ASC';
            break;
        default:
            $order_by = 'm.sort_order ASC, m.id ASC';
            break;
    }

    $where_sql = implode(' AND ', $where);
    $count_sql = "SELECT COUNT(*) FROM {$table} m INNER JOIN {$posts} p ON p.ID = m.product_id WHERE {$where_sql}";
    $total     = !empty($params) ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $params)) : (int) $wpdb->get_var($count_sql);

    $query_sql    = "SELECT m.* FROM {$table} m INNER JOIN {$posts} p ON p.ID = m.product_id WHERE {$where_sql} ORDER BY {$order_by} LIMIT %d OFFSET %d";
    $query_params = array_merge($params, [$per_page, $offset]);
    $rows         = $wpdb->get_results($wpdb->prepare($query_sql, $query_params), ARRAY_A);

    $items = [];
    foreach ((array) $rows as $row) {
        $items[] = jl_format_product_dto($row);
    }

    return [
        'items'       => $items,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $per_page,
        'total_pages' => (int) ceil($total / $per_page),
    ];
}

function jl_format_product_dto($row) {
    $pid      = (int) $row['product_id'];
    $img_id   = (int) ($row['image_attachment_id'] ?: get_post_thumbnail_id($pid));
    $img_url  = $img_id ? wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail') : (function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src() : '');
    $full_url = $img_id ? wp_get_attachment_image_url($img_id, 'large') : $img_url;
    $uzs      = (float) $row['price_uzs'];
    $usd_rate = function_exists('jl_get_usd_rate') ? jl_get_usd_rate() : 1.0;

    $gallery_ids = array_values(array_filter(array_map('intval', explode(',', (string) ($row['gallery_ids'] ?? '')))));
    $gallery_imgs = [];
    foreach ($gallery_ids as $gid) {
        $gurl = wp_get_attachment_image_url($gid, 'woocommerce_thumbnail');
        if ($gurl) {
            $gallery_imgs[] = ['id' => $gid, 'url' => $gurl];
        }
    }

    return [
        'id'                  => $pid,
        'meta_id'             => (int) $row['id'],
        'sku'                 => $row['sku'],
        'category_slug'       => $row['category_slug'],
        'proba'               => $row['proba'],
        'metal_key'           => $row['metal_key'],
        'material_label'      => $row['material_label'],
        'stone_key'           => $row['stone_key'],
        'stone_label'         => $row['stone_label'],
        'paving_key'          => $row['paving_key'],
        'gender_key'          => $row['gender_key'],
        'style_tag'           => $row['style_tag'],
        'weight_grams'        => (float) $row['weight_grams'],
        'price_uzs'           => $uzs,
        'price_usd'           => round($uzs / $usd_rate, 2),
        'currency'            => 'USD',
        'stock_status'        => $row['stock_status'],
        'manage_stock'        => !empty($row['manage_stock']),
        'stock_quantity'      => (int) ($row['stock_quantity'] ?? 0),
        'name_en'             => $row['name_en'],
        'name_uz'             => $row['name_uz'],
        'name_ru'             => $row['name_ru'],
        'short_en'            => $row['short_en'],
        'short_uz'            => $row['short_uz'],
        'short_ru'            => $row['short_ru'],
        'desc_en'             => $row['desc_en'],
        'desc_uz'             => $row['desc_uz'],
        'desc_ru'             => $row['desc_ru'],
        'image_attachment_id' => $img_id,
        'image_url'           => $img_url,
        'image_full_url'      => $full_url,
        'gallery_ids'         => $gallery_ids,
        'gallery_images'      => $gallery_imgs,
        'permalink'           => get_permalink($pid),
        'sort_order'          => (int) $row['sort_order'],
        'updated_at'          => $row['updated_at'],
        'rotation360Url'      => (string) ($row['rotation360_url'] ?? get_post_meta($pid, '_jl_rotation360_url', true)),
        'rotation360Status'   => (string) (($row['rotation360_status'] ?? '') ?: (get_post_meta($pid, '_jl_rotation360_status', true) ?: 'IDLE')),
        'rotation360Error'    => (($row['rotation360_error'] ?? '') !== '') ? (string) $row['rotation360_error'] : null,
        'rotation360Enabled'  => isset($row['rotation360_enabled']) ? (bool) ((int) $row['rotation360_enabled']) : (get_post_meta($pid, '_jl_rotation360_enabled', true) !== '0'),
    ];
}

/**
 * Create or Update a Jewelry Product (WooCommerce + jl_product_meta) with strict validation.
 */
function jl_save_product_record($input, $product_id = 0) {
    if (!class_exists('WC_Product_Simple')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
    }

    $product_id = (int) $product_id;
    $name_en    = sanitize_text_field($input['name_en'] ?? '');
    $name_uz    = sanitize_text_field($input['name_uz'] ?? $name_en);
    $name_ru    = sanitize_text_field($input['name_ru'] ?? $name_en);
    $sku        = strtoupper(sanitize_text_field($input['sku'] ?? ''));
    $price_uzs  = isset($input['price_usd']) ? (float) $input['price_usd'] : (isset($input['price_uzs']) ? (float) $input['price_uzs'] : -1);
    $weight     = isset($input['weight_grams']) ? (float) $input['weight_grams'] : 0.0;
    $proba      = sanitize_text_field($input['proba'] ?? '585');
    $material   = sanitize_text_field($input['material_label'] ?? 'Yellow gold');
    $stone      = sanitize_text_field($input['stone_label'] ?? 'No stone');
    $gender     = sanitize_text_field($input['gender_key'] ?? 'her');
    $style      = sanitize_key($input['style_tag'] ?? 'elegant');
    $cat_slug   = sanitize_title($input['category_slug'] ?? '');
    $raw_stock  = $input['stock_status'] ?? 'instock';
    $stock      = in_array($raw_stock, ['instock', 'outofstock', 'onbackorder'], true) ? $raw_stock : 'instock';

    $errors = [];
    if ($name_en === '' || mb_strlen($name_en) < 2) {
        $errors['name_en'] = 'Product name (EN) must be at least 2 characters.';
    }
    if ($sku === '' || !preg_match('/^[A-Z0-9._-]{3,64}$/', $sku)) {
        $errors['sku'] = 'SKU must be 3–64 characters (A-Z, 0-9, -, _, .).';
    }
    if ($price_uzs <= 0) {
        $errors['price_uzs'] = 'Price (USD) must be greater than 0.';
    }
    if ($weight < 0) {
        $errors['weight_grams'] = 'Weight cannot be negative.';
    }
    if (!in_array($proba, ['585', '750', '999.9', '375', '925', 'Steel'], true)) {
        $errors['proba'] = 'Invalid hallmark/proba value.';
    }
    if (!empty($errors)) {
        return new WP_Error('validation_failed', 'Product validation failed.', ['status' => 422, 'errors' => $errors]);
    }

    // Duplicate SKU check
    global $wpdb;
    $table   = jl_db_table('product_meta');
    $dup_pid = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT product_id FROM {$table} WHERE sku = %s AND product_id != %d",
        $sku,
        $product_id
    ));
    if ($dup_pid > 0) {
        return new WP_Error('duplicate_sku', sprintf('SKU "%s" already belongs to another product (#%d).', $sku, $dup_pid), ['status' => 409]);
    }

    if ($product_id > 0) {
        $product = wc_get_product($product_id);
        if (!$product) {
            return new WP_Error('not_found', 'Product not found.', ['status' => 404]);
        }
    } else {
        $product = new WC_Product_Simple();
    }

    $short_en = sanitize_textarea_field($input['short_en'] ?? '');
    $short_uz = sanitize_textarea_field($input['short_uz'] ?? $short_en);
    $short_ru = sanitize_textarea_field($input['short_ru'] ?? $short_en);
    $desc_en  = wp_kses_post($input['desc_en'] ?? $short_en);
    $desc_uz  = wp_kses_post($input['desc_uz'] ?? $desc_en);
    $desc_ru  = wp_kses_post($input['desc_ru'] ?? $desc_en);

    $product->set_name($name_en);
    $product->set_status('publish');
    $product->set_catalog_visibility('visible');
    $product->set_regular_price((string) $price_uzs);
    $product->set_sku($sku);
    $product->set_weight((string) $weight);
    $manage_stock = !empty($input['manage_stock']);
    $stock_qty    = isset($input['stock_quantity']) ? max(0, (int) $input['stock_quantity']) : 0;
    $product->set_manage_stock($manage_stock);
    if ($manage_stock) {
        $product->set_stock_quantity($stock_qty);
        $stock = $stock_qty > 0 ? 'instock' : 'outofstock';
    }
    $product->set_stock_status($stock);
    $product->set_short_description($short_en);
    $product->set_description($desc_en);

    if ($cat_slug !== '') {
        $term = get_term_by('slug', $cat_slug, 'product_cat');
        if ($term && !is_wp_error($term)) {
            $product->set_category_ids([(int) $term->term_id]);
        }
    }

    $attributes = [];
    foreach ([
        'Proba'    => $proba,
        'Tosh'     => $stone,
        'Material' => $material,
    ] as $attr_name => $attr_val) {
        $attr = new WC_Product_Attribute();
        $attr->set_name($attr_name);
        $attr->set_options([$attr_val]);
        $attr->set_visible(true);
        $attributes[] = $attr;
    }
    $product->set_attributes($attributes);

    $prev_img_id = $product_id > 0 ? (int) get_post_thumbnail_id($product_id) : 0;

    if (!empty($input['remove_primary_image'])) {
        $product->set_image_id('');
    } elseif (!empty($input['image_attachment_id'])) {
        $product->set_image_id((int) $input['image_attachment_id']);
    }

    if (isset($input['gallery_ids'])) {
        $gids = is_array($input['gallery_ids'])
            ? array_values(array_filter(array_map('intval', $input['gallery_ids'])))
            : array_values(array_filter(array_map('intval', explode(',', (string) $input['gallery_ids']))));
        $product->set_gallery_image_ids($gids);
    }

    $saved_id = $product->save();
    if (!$saved_id) {
        return new WP_Error('save_failed', 'Could not save product.', ['status' => 500]);
    }

    update_post_meta($saved_id, '_jl_style_tag', $style);

    jl_sync_product_meta_from_wc($saved_id, [
        'sku'            => $sku,
        'category_slug'  => $cat_slug,
        'proba'          => $proba,
        'material_label' => $material,
        'stone_label'    => $stone,
        'gender_key'     => $gender,
        'style_tag'      => $style,
        'weight_grams'   => $weight,
        'price_uzs'      => $price_uzs,
        'name_en'        => $name_en,
        'name_uz'        => $name_uz,
        'name_ru'        => $name_ru,
        'short_en'       => $short_en,
        'short_uz'       => $short_uz,
        'short_ru'       => $short_ru,
        'desc_en'        => $desc_en,
        'desc_uz'        => $desc_uz,
        'desc_ru'        => $desc_ru,
        'sort_order'     => isset($input['sort_order']) ? (int) $input['sort_order'] : 500,
    ]);

    $new_img_id      = (int) get_post_thumbnail_id($saved_id);
    $auto_gen_360    = !isset($input['auto_generate_360']) || !empty($input['auto_generate_360']);
    $image_changed   = ($product_id === 0 && $new_img_id > 0) || ($new_img_id > 0 && $new_img_id !== $prev_img_id);
    if ($auto_gen_360 && $image_changed && class_exists('\Aurum\Core\Media\Rotation360Service')) {
        \Aurum\Core\Media\Rotation360Service::instance()->queue_product($saved_id, true, false);
    }

    $row = jl_get_product_meta_row($saved_id);
    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info(
            $product_id > 0 ? 'product_updated' : 'product_created',
            sprintf('Product #%d (%s) saved.', $saved_id, $sku),
            ['sku' => $sku, 'price_uzs' => $price_uzs],
            'product',
            $saved_id
        );
    }
    return $row ? jl_format_product_dto($row) : ['id' => $saved_id];
}

function jl_delete_product_record($product_id) {
    $product_id = (int) $product_id;
    if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
        return new WP_Error('not_found', 'Product not found.', ['status' => 404]);
    }
    $deleted = wp_delete_post($product_id, true);
    if (!$deleted) {
        return new WP_Error('delete_failed', 'Failed to delete product.', ['status' => 500]);
    }
    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('product_deleted', sprintf('Product #%d deleted permanently.', $product_id), [], 'product', $product_id);
    }
    return ['deleted' => true, 'id' => $product_id];
}

/* ============================================================================
 * 3. CATEGORIES REPOSITORY (product_cat taxonomy + category_hero section)
 * ============================================================================ */

function jl_get_db_categories($include_empty = true, $visible_only = false) {
    $cache_key = ($include_empty ? 'categories_all' : 'categories_nonempty') . ($visible_only ? '_vis' : '');
    $resolver  = function () use ($include_empty, $visible_only) {
        $terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => !$include_empty,
            'exclude'    => [(int) get_option('default_product_cat', 0)],
            'orderby'    => 'term_id',
            'order'      => 'ASC',
        ]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }

        $heroes = jl_get_sections(['section_key' => 'category_hero', 'active_only' => false]);
        $hero_by_cat = [];
        foreach ($heroes as $h) {
            $hero_by_cat[$h['category_slug']] = $h;
        }

        $result = [];
        foreach ($terms as $t) {
            if ($t->slug === 'uncategorized') {
                continue;
            }
            $vis_meta   = get_term_meta($t->term_id, '_jl_cat_visible', true);
            $is_visible = ($vis_meta === '' || $vis_meta === '1' || $vis_meta === 1);
            if ($visible_only && !$is_visible) {
                continue;
            }
            $hero         = $hero_by_cat[$t->slug] ?? null;
            $thumb_id     = (int) get_term_meta($t->term_id, 'thumbnail_id', true);
            $thumb_url    = $thumb_id > 0 ? (string) wp_get_attachment_url($thumb_id) : '';
            $display_name = ($hero && !empty($hero['title'])) ? $hero['title'] : $t->name;
            $result[]     = [
                'id'           => (int) $t->term_id,
                'slug'         => $t->slug,
                'name'         => $display_name,
                'raw_name'     => $t->name,
                'description'  => ($hero && !empty($hero['description'])) ? $hero['description'] : $t->description,
                'count'        => (int) $t->count,
                'url'          => get_term_link($t, 'product_cat'),
                'hero_image'   => ($hero && !empty($hero['image_url'])) ? $hero['image_url'] : $thumb_url,
                'thumbnail_id' => $thumb_id,
                'hero_id'      => $hero ? (int) $hero['id'] : 0,
                'sort_order'   => $hero ? (int) $hero['sort_order'] : 99,
                'is_visible'   => $is_visible,
            ];
        }

        usort($result, function ($a, $b) {
            return ($a['sort_order'] <=> $b['sort_order']) ?: ($a['id'] <=> $b['id']);
        });

        return $result;
    };

    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        return \Aurum\Core\Cache\CacheManager::remember($cache_key, 300, $resolver);
    }
    return $resolver();
}

function jl_save_category_record($input, $term_id = 0) {
    $term_id = (int) $term_id;
    $name    = sanitize_text_field($input['name'] ?? '');
    $slug    = sanitize_title($input['slug'] ?? $name);
    $desc    = sanitize_textarea_field($input['description'] ?? '');
    $img_url = esc_url_raw($input['hero_image'] ?? '');
    $sort    = (int) ($input['sort_order'] ?? 10);

    if ($name === '' || mb_strlen($name) < 2) {
        return new WP_Error('validation_failed', 'Category name must be at least 2 characters.', ['status' => 422]);
    }
    if ($slug === '') {
        return new WP_Error('validation_failed', 'Category slug is required.', ['status' => 422]);
    }

    $existing = get_term_by('slug', $slug, 'product_cat');
    if ($existing && (int) $existing->term_id !== $term_id) {
        return new WP_Error('duplicate_slug', sprintf('Category slug "%s" already exists.', $slug), ['status' => 409]);
    }

    if ($term_id > 0) {
        $res = wp_update_term($term_id, 'product_cat', [
            'name'        => $name,
            'slug'        => $slug,
            'description' => $desc,
        ]);
    } else {
        $res = wp_insert_term($name, 'product_cat', [
            'slug'        => $slug,
            'description' => $desc,
        ]);
    }

    if (is_wp_error($res)) {
        return new WP_Error('save_failed', $res->get_error_message(), ['status' => 422]);
    }

    $saved_term_id = (int) $res['term_id'];
    $is_visible    = isset($input['is_visible']) ? (!empty($input['is_visible']) ? '1' : '0') : '1';
    update_term_meta($saved_term_id, '_jl_cat_visible', $is_visible);
    if (!empty($input['thumbnail_id'])) {
        update_term_meta($saved_term_id, 'thumbnail_id', (int) $input['thumbnail_id']);
    }

    $hero_slug     = 'hero-' . $slug;
    $existing_hero = jl_get_section_by_key_slug('category_hero', $hero_slug);
    jl_save_section_record([
        'section_key'         => 'category_hero',
        'slug'                => $hero_slug,
        'category_slug'       => $slug,
        'title'               => $name,
        'description'         => $desc,
        'image_url'           => $img_url,
        'image_attachment_id' => (int) ($input['thumbnail_id'] ?? 0),
        'sort_order'          => $sort,
        'is_active'           => $is_visible === '1' ? 1 : 0,
    ], $existing_hero ? (int) $existing_hero['id'] : 0);

    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::forget('categories_all');
        \Aurum\Core\Cache\CacheManager::forget('categories_all_vis');
        \Aurum\Core\Cache\CacheManager::forget('categories_nonempty');
        \Aurum\Core\Cache\CacheManager::forget('categories_nonempty_vis');
    }

    return [
        'id'          => $saved_term_id,
        'slug'        => $slug,
        'name'        => $name,
        'description' => $desc,
        'hero_image'  => $img_url,
        'sort_order'  => $sort,
        'is_visible'  => $is_visible === '1',
    ];
}

function jl_toggle_category_visibility($term_id) {
    $term_id = (int) $term_id;
    $term    = get_term($term_id, 'product_cat');
    if (!$term || is_wp_error($term)) {
        return new WP_Error('not_found', 'Category not found.', ['status' => 404]);
    }
    $cur  = get_term_meta($term_id, '_jl_cat_visible', true);
    $next = ($cur === '' || $cur === '1' || $cur === 1) ? '0' : '1';
    update_term_meta($term_id, '_jl_cat_visible', $next);

    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::forget('categories_all');
        \Aurum\Core\Cache\CacheManager::forget('categories_all_vis');
        \Aurum\Core\Cache\CacheManager::forget('categories_nonempty');
        \Aurum\Core\Cache\CacheManager::forget('categories_nonempty_vis');
    }
    return ['id' => $term_id, 'slug' => $term->slug, 'is_visible' => $next === '1'];
}

function jl_delete_category_record($term_id) {
    $term_id = (int) $term_id;
    $term    = get_term($term_id, 'product_cat');
    if (!$term || is_wp_error($term)) {
        return new WP_Error('not_found', 'Category not found.', ['status' => 404]);
    }
    $slug = $term->slug;
    $res  = wp_delete_term($term_id, 'product_cat');
    if (is_wp_error($res) || !$res) {
        return new WP_Error('delete_failed', 'Could not delete category.', ['status' => 500]);
    }
    global $wpdb;
    $wpdb->delete(jl_db_table('sections'), ['section_key' => 'category_hero', 'category_slug' => $slug]);
    return ['deleted' => true, 'id' => $term_id];
}

/**
 * Manage products belonging to a specific category (assign / reassign in WooCommerce + jl_product_meta).
 */
function jl_assign_products_to_category($term_id, $product_ids) {
    $term_id = (int) $term_id;
    $term    = get_term($term_id, 'product_cat');
    if (!$term || is_wp_error($term)) {
        return new WP_Error('not_found', 'Category not found.', ['status' => 404]);
    }

    $desired = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));

    // Existing products currently in this category
    $current_ids = get_posts([
        'post_type'      => 'product',
        'post_status'    => ['publish', 'draft', 'private'],
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'tax_query'      => [[
            'taxonomy' => 'product_cat',
            'field'    => 'term_id',
            'terms'    => [$term_id],
        ]],
    ]);
    $current_ids = array_map('intval', (array) $current_ids);

    // Add newly assigned products
    foreach (array_diff($desired, $current_ids) as $pid) {
        wp_set_object_terms($pid, [$term_id], 'product_cat', true);
        jl_sync_product_meta_from_wc($pid, ['category_slug' => $term->slug]);
    }

    // Remove unselected products from this category
    foreach (array_diff($current_ids, $desired) as $pid) {
        wp_remove_object_terms($pid, [$term_id], 'product_cat');
        jl_sync_product_meta_from_wc($pid);
    }

    wp_update_term_count_now([$term_id], 'product_cat');
    delete_transient('jl_editorial_showcase_v1');

    return ['category_id' => $term_id, 'slug' => $term->slug, 'assigned_count' => count($desired), 'product_ids' => $desired];
}

/**
 * Website section visibility toggles (stored in DB, controls storefront sections without code edits).
 */
function jl_get_section_visibility_settings() {
    $defaults = [
        'story_section'       => 1,
        'collections_section' => 1,
        'inspired_section'    => 1,
        'stores_section'      => 1,
        'trust_section'       => 1,
        'category_heroes'     => 1,
        'category_rotators'   => 1,
    ];
    $saved = get_option('jl_section_visibility_v1', []);
    if (!is_array($saved)) {
        return $defaults;
    }
    return array_merge($defaults, array_map('intval', $saved));
}

function jl_save_section_visibility_settings($input) {
    $defaults = jl_get_section_visibility_settings();
    $next     = [];
    foreach (array_keys($defaults) as $key) {
        $next[$key] = !empty($input[$key]) ? 1 : 0;
    }
    update_option('jl_section_visibility_v1', $next);
    delete_transient('jl_editorial_showcase_v1');
    return $next;
}

/* ============================================================================
 * 4. SECTIONS & BANNERS REPOSITORY (jl_sections)
 * ============================================================================ */

function jl_get_sections($args = []) {
    global $wpdb;
    $table  = jl_db_table('sections');
    $where  = ['1=1'];
    $params = [];

    if (!empty($args['section_key'])) {
        $where[]  = 'section_key = %s';
        $params[] = sanitize_key($args['section_key']);
    }
    if (isset($args['category_slug']) && $args['category_slug'] !== '') {
        $where[]  = 'category_slug = %s';
        $params[] = sanitize_title($args['category_slug']);
    }
    if (!isset($args['active_only']) || $args['active_only']) {
        $where[] = 'is_active = 1';
    }

    $sql  = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where) . ' ORDER BY sort_order ASC, id ASC';
    $rows = !empty($params) ? $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_get_section_by_key_slug($section_key, $slug) {
    global $wpdb;
    $table = jl_db_table('sections');
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE section_key = %s AND slug = %s",
        sanitize_key($section_key),
        sanitize_title($slug)
    ), ARRAY_A);
}

function jl_save_section_record($input, $id = 0) {
    global $wpdb;
    $table = jl_db_table('sections');
    $id    = (int) $id;

    $allowed_keys = ['story_card', 'featured_collection', 'category_hero', 'category_rotator', 'promo_banner'];
    $section_key  = sanitize_key($input['section_key'] ?? '');
    $title        = sanitize_text_field($input['title'] ?? '');
    $slug         = sanitize_title($input['slug'] ?? ($title ?: ('section-' . time())));

    if (!in_array($section_key, $allowed_keys, true)) {
        return new WP_Error('validation_failed', 'Invalid section_key.', ['status' => 422]);
    }
    if ($title === '') {
        return new WP_Error('validation_failed', 'Section title is required.', ['status' => 422]);
    }

    $dup = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE section_key = %s AND slug = %s AND id != %d",
        $section_key,
        $slug,
        $id
    ));
    if ($dup > 0) {
        return new WP_Error('duplicate_slug', 'A section with this type and slug already exists.', ['status' => 409]);
    }

    $img_attach_id = (int) ($input['image_attachment_id'] ?? 0);
    $img_url       = esc_url_raw($input['image_url'] ?? '');
    if ($img_attach_id > 0 && $img_url === '') {
        $img_url = (string) wp_get_attachment_image_url($img_attach_id, 'large');
    }

    $raw_fit = $input['image_fit'] ?? 'cover';
    $img_fit = in_array($raw_fit, ['cover', 'contain'], true) ? $raw_fit : 'cover';

    $now  = current_time('mysql');
    $data = [
        'section_key'         => $section_key,
        'slug'                => $slug,
        'category_slug'       => sanitize_title($input['category_slug'] ?? ''),
        'eyebrow'             => sanitize_text_field($input['eyebrow'] ?? ''),
        'title'               => $title,
        'subtitle'            => sanitize_text_field($input['subtitle'] ?? ''),
        'description'         => sanitize_textarea_field($input['description'] ?? ''),
        'cta_label'           => sanitize_text_field($input['cta_label'] ?? ''),
        'cta_url'             => sanitize_text_field($input['cta_url'] ?? ''),
        'image_url'           => $img_url,
        'image_attachment_id' => $img_attach_id,
        'image_fit'           => $img_fit,
        'image_position'      => sanitize_text_field($input['image_position'] ?? 'center center'),
        'linked_product_id'   => (int) ($input['linked_product_id'] ?? 0),
        'sort_order'          => (int) ($input['sort_order'] ?? 0),
        'is_active'           => !empty($input['is_active']) ? 1 : 0,
        'updated_at'          => $now,
    ];

    if ($id > 0) {
        $wpdb->update($table, $data, ['id' => $id]);
    } else {
        $data['created_at'] = $now;
        $wpdb->insert($table, $data);
        $id = (int) $wpdb->insert_id;
    }

    delete_transient('jl_editorial_showcase_v1');
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_sections();
    }
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
}

function jl_delete_section_record($id) {
    global $wpdb;
    $id      = (int) $id;
    $deleted = $wpdb->delete(jl_db_table('sections'), ['id' => $id], ['%d']);
    if (!$deleted) {
        return new WP_Error('not_found', 'Section not found.', ['status' => 404]);
    }
    delete_transient('jl_editorial_showcase_v1');
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_sections();
    }
    return ['deleted' => true, 'id' => $id];
}

/* ============================================================================
 * 5. BOUTIQUES REPOSITORY (jl_boutiques)
 * ============================================================================ */

function jl_get_boutiques($active_only = true) {
    global $wpdb;
    $table = jl_db_table('boutiques');
    $where = $active_only ? 'WHERE is_active = 1' : '';
    $rows  = $wpdb->get_results("SELECT * FROM {$table} {$where} ORDER BY sort_order ASC, id ASC", ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_save_boutique_record($input, $id = 0) {
    global $wpdb;
    $table   = jl_db_table('boutiques');
    $id      = (int) $id;
    $name    = sanitize_text_field($input['name'] ?? '');
    $address = sanitize_text_field($input['address'] ?? '');
    $slug    = sanitize_title($input['slug'] ?? $name);
    $email   = sanitize_email($input['email'] ?? '');

    if ($name === '' || $address === '') {
        return new WP_Error('validation_failed', 'Boutique name and address are required.', ['status' => 422]);
    }
    if (!empty($input['email']) && !is_email($email)) {
        return new WP_Error('validation_failed', 'Invalid boutique email address.', ['status' => 422]);
    }

    $dup = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE slug = %s AND id != %d", $slug, $id));
    if ($dup > 0) {
        return new WP_Error('duplicate_slug', 'Boutique slug already exists.', ['status' => 409]);
    }

    $now  = current_time('mysql');
    $data = [
        'slug'          => $slug,
        'badge'         => sanitize_text_field($input['badge'] ?? 'Boutique'),
        'name'          => $name,
        'address'       => $address,
        'city'          => sanitize_text_field($input['city'] ?? 'Tashkent'),
        'working_hours' => sanitize_text_field($input['working_hours'] ?? 'Daily, 09:00 – 20:00'),
        'phone'         => sanitize_text_field($input['phone'] ?? ''),
        'email'         => $email,
        'map_url'       => esc_url_raw($input['map_url'] ?? ''),
        'sort_order'    => (int) ($input['sort_order'] ?? 0),
        'is_active'     => !empty($input['is_active']) ? 1 : 0,
        'updated_at'    => $now,
    ];

    if ($id > 0) {
        $wpdb->update($table, $data, ['id' => $id]);
    } else {
        $data['created_at'] = $now;
        $wpdb->insert($table, $data);
        $id = (int) $wpdb->insert_id;
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
}

function jl_delete_boutique_record($id) {
    global $wpdb;
    $id      = (int) $id;
    $deleted = $wpdb->delete(jl_db_table('boutiques'), ['id' => $id], ['%d']);
    if (!$deleted) {
        return new WP_Error('not_found', 'Boutique not found.', ['status' => 404]);
    }
    return ['deleted' => true, 'id' => $id];
}

/* ============================================================================
 * 6. WISHLISTS REPOSITORY (jl_wishlists — DB-persisted for users & guests)
 * ============================================================================ */

function jl_wishlist_cache_store($key = null, $value = null, $reset = false) {
    static $cache = [];
    if ($reset) {
        $cache = [];
        return null;
    }
    if ($value !== null) {
        $cache[$key] = $value;
        return $value;
    }
    return array_key_exists($key, $cache) ? $cache[$key] : null;
}

function jl_wishlist_get_items($user_id = 0, $session_token = '') {
    $cache_key = ((int) $user_id) . ':' . (string) $session_token;
    $cached    = jl_wishlist_cache_store($cache_key);
    if ($cached !== null) {
        return $cached;
    }

    global $wpdb;
    $w_table = jl_db_table('wishlists');
    $m_table = jl_db_table('product_meta');
    $posts   = $wpdb->posts;

    if ($user_id > 0) {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT w.id AS wishlist_id, w.product_id, w.created_at, m.sku, m.name_en, m.price_uzs, m.proba, m.image_attachment_id
             FROM {$w_table} w
             INNER JOIN {$posts} p ON p.ID = w.product_id AND p.post_status = 'publish'
             LEFT JOIN {$m_table} m ON m.product_id = w.product_id
             WHERE w.user_id = %d
             ORDER BY w.created_at DESC",
            (int) $user_id
        ), ARRAY_A);
    } elseif ($session_token !== '') {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT w.id AS wishlist_id, w.product_id, w.created_at, m.sku, m.name_en, m.price_uzs, m.proba, m.image_attachment_id
             FROM {$w_table} w
             INNER JOIN {$posts} p ON p.ID = w.product_id AND p.post_status = 'publish'
             LEFT JOIN {$m_table} m ON m.product_id = w.product_id
             WHERE w.user_id = 0 AND w.session_token = %s
             ORDER BY w.created_at DESC",
            $session_token
        ), ARRAY_A);
    } else {
        return jl_wishlist_cache_store($cache_key, []);
    }

    $items = [];
    foreach ((array) $rows as $r) {
        $pid    = (int) $r['product_id'];
        $img_id = (int) ($r['image_attachment_id'] ?: get_post_thumbnail_id($pid));
        $img    = $img_id ? wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail') : (function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src() : '');
        $title  = !empty($r['name_en']) ? $r['name_en'] : get_the_title($pid);
        $price  = isset($r['price_uzs']) && $r['price_uzs'] !== null ? (float) $r['price_uzs'] : (float) get_post_meta($pid, '_price', true);
        $items[] = [
            'id'         => (string) $pid,
            'product_id' => $pid,
            'sku'        => (string) ($r['sku'] ?? ''),
            'title'      => $title,
            'price'      => $price,
            'proba'      => (string) ($r['proba'] ?? ''),
            'url'        => get_permalink($pid),
            'img'        => $img,
            'saved_at'   => $r['created_at'],
        ];
    }

    return jl_wishlist_cache_store($cache_key, $items);
}

function jl_wishlist_add($product_id, $user_id = 0, $session_token = '') {
    global $wpdb;
    $product_id = (int) $product_id;
    if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
        return new WP_Error('invalid_product', 'Invalid product ID.', ['status' => 422]);
    }
    if ($user_id <= 0 && $session_token === '') {
        return new WP_Error('missing_owner', 'Wishlist owner missing.', ['status' => 400]);
    }

    $table  = jl_db_table('wishlists');
    $uid    = $user_id > 0 ? (int) $user_id : 0;
    $stoken = $uid > 0 ? '' : $session_token;

    $exists = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE user_id = %d AND session_token = %s AND product_id = %d",
        $uid,
        $stoken,
        $product_id
    ));
    if ($exists === 0) {
        $wpdb->insert($table, [
            'user_id'       => $uid,
            'session_token' => $stoken,
            'product_id'    => $product_id,
            'created_at'    => current_time('mysql'),
        ], ['%d', '%s', '%d', '%s']);
    }

    jl_wishlist_cache_store(null, null, true);
    return jl_wishlist_get_items($uid, $stoken);
}

function jl_wishlist_remove($product_id, $user_id = 0, $session_token = '') {
    global $wpdb;
    $table  = jl_db_table('wishlists');
    $uid    = $user_id > 0 ? (int) $user_id : 0;
    $stoken = $uid > 0 ? '' : $session_token;

    $wpdb->delete($table, [
        'user_id'       => $uid,
        'session_token' => $stoken,
        'product_id'    => (int) $product_id,
    ], ['%d', '%s', '%d']);

    jl_wishlist_cache_store(null, null, true);
    return jl_wishlist_get_items($uid, $stoken);
}

function jl_wishlist_clear($user_id = 0, $session_token = '') {
    global $wpdb;
    $table  = jl_db_table('wishlists');
    $uid    = $user_id > 0 ? (int) $user_id : 0;
    $stoken = $uid > 0 ? '' : $session_token;

    $wpdb->delete($table, [
        'user_id'       => $uid,
        'session_token' => $stoken,
    ], ['%d', '%s']);

    jl_wishlist_cache_store(null, null, true);
    return [];
}

function jl_wishlist_merge_session_to_user($session_token, $user_id) {
    global $wpdb;
    $table = jl_db_table('wishlists');
    $pids  = $wpdb->get_col($wpdb->prepare(
        "SELECT product_id FROM {$table} WHERE user_id = 0 AND session_token = %s",
        $session_token
    ));
    foreach ((array) $pids as $pid) {
        jl_wishlist_add((int) $pid, (int) $user_id, '');
    }
    $wpdb->delete($table, ['user_id' => 0, 'session_token' => $session_token], ['%d', '%s']);
    jl_wishlist_cache_store(null, null, true);
}

/* ============================================================================
 * 7. INQUIRIES / FORM SUBMISSIONS REPOSITORY (jl_inquiries)
 * ============================================================================ */

function jl_create_inquiry_record($input) {
    global $wpdb;
    $table = jl_db_table('inquiries');

    $allowed_types = ['contact', 'concierge', 'buyback', 'consultation'];
    $form_type     = sanitize_key($input['form_type'] ?? 'contact');
    if (!in_array($form_type, $allowed_types, true)) {
        $form_type = 'contact';
    }

    $full_name   = sanitize_text_field($input['full_name'] ?? '');
    $phone       = sanitize_text_field($input['phone'] ?? '');
    $email       = sanitize_email($input['email'] ?? '');
    $subject     = sanitize_text_field($input['subject'] ?? '');
    $message     = sanitize_textarea_field($input['message'] ?? '');
    $boutique_id = (int) ($input['boutique_id'] ?? 0);
    $product_id  = (int) ($input['product_id'] ?? 0);
    $proba       = sanitize_text_field($input['proba'] ?? '');
    $weight      = isset($input['weight_grams']) ? (float) $input['weight_grams'] : 0.0;

    $errors = [];
    if ($full_name === '' || mb_strlen($full_name) < 2) {
        $errors['full_name'] = 'Please enter your full name (at least 2 characters).';
    }
    if ($phone === '' && $email === '') {
        $errors['phone'] = 'Please provide a phone number or email address.';
    }
    if ($phone !== '') {
        if (class_exists('\Aurum\Core\Auth\PhoneNormalizer')) {
            $p_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize($phone);
            if (!$p_norm['valid']) {
                $errors['phone'] = $p_norm['error'];
            } elseif (!$p_norm['empty']) {
                $phone = $p_norm['display'];
            }
        } elseif (!preg_match('/^\+?[\d\s\-()]{7,25}$/', $phone)) {
            $errors['phone'] = 'Please enter a valid phone number.';
        }
    }
    if (!empty($input['email']) && !is_email($email)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if ($form_type === 'buyback') {
        if (!in_array($proba, ['999.9', '750', '585'], true)) {
            $errors['proba'] = 'Please select a valid gold hallmark (999.9, 750, or 585).';
        }
        if ($weight <= 0 || $weight > 10000) {
            $errors['weight_grams'] = 'Please enter a valid gold weight in grams.';
        }
    } elseif ($message === '' || mb_strlen($message) < 5) {
        $errors['message'] = 'Please enter a message (at least 5 characters).';
    }

    if (!empty($errors)) {
        return new WP_Error('validation_failed', 'Please check the form fields.', ['status' => 422, 'errors' => $errors]);
    }

    // Prevent rapid duplicate submissions (same person + type + message within 2 minutes)
    $dedupe_hash = hash('sha256', strtolower($form_type . '|' . $full_name . '|' . $phone . '|' . $email . '|' . $subject . '|' . $message . '|' . $proba . '|' . $weight));
    $recent_dup  = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE dedupe_hash = %s AND created_at >= %s LIMIT 1",
        $dedupe_hash,
        gmdate('Y-m-d H:i:s', time() - 120)
    ));
    if ($recent_dup > 0) {
        return new WP_Error('duplicate_submission', 'This exact request was already submitted moments ago.', ['status' => 409, 'existing_id' => $recent_dup]);
    }

    $estimated_uzs = 0.0;
    if ($form_type === 'buyback' && $weight > 0) {
        $rate_row = jl_get_active_buyback_rate($proba);
        if ($rate_row) {
            $estimated_uzs = round($weight * (float) $rate_row['price_per_gram_uzs'], 2);
        }
    }

    $now = current_time('mysql');
    $ok  = $wpdb->insert($table, [
        'user_id'       => get_current_user_id(),
        'form_type'     => $form_type,
        'full_name'     => $full_name,
        'phone'         => $phone,
        'email'         => $email,
        'boutique_id'   => $boutique_id,
        'product_id'    => $product_id,
        'proba'         => $proba,
        'weight_grams'  => $weight,
        'estimated_uzs' => $estimated_uzs,
        'subject'       => $subject,
        'message'       => $message,
        'status'        => 'new',
        'admin_notes'   => '',
        'dedupe_hash'   => $dedupe_hash,
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);

    if (!$ok) {
        return new WP_Error('db_error', 'Failed to save your request.', ['status' => 500]);
    }

    $id  = (int) $wpdb->insert_id;
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);

    // Optional Telegram alert for new customer inquiries
    $tg_token   = class_exists('\Aurum\Core\Security\SecurityGuard')
        ? \Aurum\Core\Security\SecurityGuard::get_secret('AURUM_TG_TOKEN', 'jl_tg_token', '')
        : get_option('jl_tg_token', '');
    $tg_chat_id = class_exists('\Aurum\Core\Security\SecurityGuard')
        ? \Aurum\Core\Security\SecurityGuard::get_secret('AURUM_TG_CHAT_ID', 'jl_tg_chat_id', '')
        : get_option('jl_tg_chat_id', '');
    if (!empty($tg_token) && !empty($tg_chat_id)) {
        $tg_msg  = "📩 *New AURUM " . strtoupper($form_type) . " Request #{$id}*\n";
        $tg_msg .= "👤 {$full_name}\n";
        if ($phone) $tg_msg .= "📞 {$phone}\n";
        if ($email) $tg_msg .= "✉️ {$email}\n";
        if ($estimated_uzs > 0) {
            $tg_msg .= "🪙 {$proba} • {$weight}g • Est: $" . number_format($estimated_uzs, 2, '.', ',') . " USD\n";
        }
        if ($message) $tg_msg .= "💬 {$message}";
        wp_remote_post("https://api.telegram.org/bot{$tg_token}/sendMessage", [
            'timeout'  => 3,
            'blocking' => false,
            'body'     => ['chat_id' => $tg_chat_id, 'text' => $tg_msg, 'parse_mode' => 'Markdown'],
        ]);
    }

    return $row;
}

function jl_query_inquiries($args = []) {
    global $wpdb;
    $table    = jl_db_table('inquiries');
    $page     = max(1, (int) ($args['page'] ?? 1));
    $per_page = min(100, max(1, (int) ($args['per_page'] ?? 20)));
    $offset   = ($page - 1) * $per_page;

    $where  = ['1=1'];
    $params = [];

    if (!empty($args['form_type'])) {
        $where[]  = 'form_type = %s';
        $params[] = sanitize_key($args['form_type']);
    }
    if (!empty($args['status'])) {
        $where[]  = 'status = %s';
        $params[] = sanitize_key($args['status']);
    }
    if (!empty($args['search'])) {
        $like = '%' . $wpdb->esc_like(sanitize_text_field($args['search'])) . '%';
        $where[] = '(full_name LIKE %s OR phone LIKE %s OR email LIKE %s OR subject LIKE %s OR message LIKE %s)';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $where_sql = implode(' AND ', $where);
    $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
    $total     = !empty($params) ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $params)) : (int) $wpdb->get_var($count_sql);

    $sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
    $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($params, [$per_page, $offset])), ARRAY_A);

    return [
        'items'       => is_array($rows) ? $rows : [],
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $per_page,
        'total_pages' => (int) ceil($total / $per_page),
    ];
}

function jl_update_inquiry_record($id, $input) {
    global $wpdb;
    $table = jl_db_table('inquiries');
    $id    = (int) $id;
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
    if (!$row) {
        return new WP_Error('not_found', 'Inquiry not found.', ['status' => 404]);
    }

    $allowed_statuses = ['new', 'in_progress', 'resolved', 'archived'];
    $status = isset($input['status']) ? sanitize_key($input['status']) : $row['status'];
    if (!in_array($status, $allowed_statuses, true)) {
        return new WP_Error('validation_failed', 'Invalid status value.', ['status' => 422]);
    }

    $wpdb->update($table, [
        'status'      => $status,
        'admin_notes' => isset($input['admin_notes']) ? sanitize_textarea_field($input['admin_notes']) : $row['admin_notes'],
        'updated_at'  => current_time('mysql'),
    ], ['id' => $id]);

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
}

function jl_delete_inquiry_record($id) {
    global $wpdb;
    $deleted = $wpdb->delete(jl_db_table('inquiries'), ['id' => (int) $id], ['%d']);
    if (!$deleted) {
        return new WP_Error('not_found', 'Inquiry not found.', ['status' => 404]);
    }
    return ['deleted' => true, 'id' => (int) $id];
}

/* ============================================================================
 * 8. PAYMENTS & ORDERS LEDGER REPOSITORY (jl_payments)
 * ============================================================================ */

function jl_sync_payment_from_wc_order($order) {
    global $wpdb;
    if (is_numeric($order) && function_exists('wc_get_order')) {
        $order = wc_get_order((int) $order);
    }
    if (!$order || !is_object($order) || !method_exists($order, 'get_id')) {
        return false;
    }

    $order_id = (int) $order->get_id();
    $table    = jl_db_table('payments');
    $tx_ref   = 'WC-ORD-' . $order_id;
    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE order_id = %d OR transaction_ref = %s LIMIT 1", $order_id, $tx_ref), ARRAY_A);

    $wc_status = $order->get_status();
    $pay_status = 'pending';
    if (in_array($wc_status, ['processing', 'completed'], true) || $order->is_paid()) {
        $pay_status = 'paid';
    } elseif ($wc_status === 'refunded') {
        $pay_status = 'refunded';
    } elseif ($wc_status === 'failed') {
        $pay_status = 'failed';
    } elseif ($wc_status === 'cancelled') {
        $pay_status = 'cancelled';
    }

    $uzs      = (float) $order->get_total();
    $usd_rate = function_exists('jl_get_usd_rate') ? jl_get_usd_rate() : 1.0;
    $now      = current_time('mysql');

    $data = [
        'order_id'          => $order_id,
        'user_id'           => (int) $order->get_user_id(),
        'transaction_ref'   => $existing ? $existing['transaction_ref'] : $tx_ref,
        'provider'          => sanitize_key($order->get_payment_method() ?: 'cod'),
        'amount_uzs'        => $uzs,
        'amount_usd'        => round($uzs / $usd_rate, 2),
        'currency'          => $order->get_currency() ?: 'USD',
        'status'            => $pay_status,
        'customer_name'     => trim($order->get_formatted_billing_full_name()) ?: 'Guest Customer',
        'customer_phone'    => (string) $order->get_billing_phone(),
        'customer_email'    => (string) $order->get_billing_email(),
        'telegram_notified' => $order->get_meta('_jl_tg_notified') ? 1 : ($existing ? (int) $existing['telegram_notified'] : 0),
        'paid_at'           => $pay_status === 'paid' ? (($existing && !empty($existing['paid_at'])) ? $existing['paid_at'] : $now) : null,
        'updated_at'        => $now,
    ];

    if ($existing) {
        $old_st = $existing['status'];
        $wpdb->update($table, $data, ['id' => (int) $existing['id']]);
        if ($old_st !== $pay_status && function_exists('jl_log_payment_event')) {
            jl_log_payment_event((int) $existing['id'], 'wc_sync', $old_st, $pay_status, 'Synced from WooCommerce Order #' . $order_id);
        }
        return (int) $existing['id'];
    }

    $data['notes']           = '';
    $data['idempotency_key'] = 'wc_order_' . $order_id;
    $data['is_verified']     = $pay_status === 'paid' ? 1 : 0;
    $data['verified_at']     = $pay_status === 'paid' ? $now : null;
    $data['created_at']      = $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : $now;
    $wpdb->insert($table, $data);
    $new_id = (int) $wpdb->insert_id;
    if ($new_id > 0 && function_exists('jl_log_payment_event')) {
        jl_log_payment_event($new_id, 'created', '', $pay_status, 'Created from WooCommerce Order #' . $order_id);
    }
    return $new_id;
}

add_action('woocommerce_checkout_order_processed', 'jl_sync_payment_from_wc_order', 20, 1);
add_action('woocommerce_store_api_checkout_order_processed', 'jl_sync_payment_from_wc_order', 20, 1);
add_action('woocommerce_order_status_changed', function ($order_id) {
    jl_sync_payment_from_wc_order($order_id);
}, 20, 1);

function jl_query_payments($args = []) {
    global $wpdb;
    $table    = jl_db_table('payments');
    $page     = max(1, (int) ($args['page'] ?? 1));
    $per_page = min(5000, max(1, (int) ($args['per_page'] ?? 20)));
    $offset   = ($page - 1) * $per_page;

    $where  = ['1=1'];
    $params = [];

    if (!empty($args['status'])) {
        $where[]  = 'status = %s';
        $params[] = sanitize_key($args['status']);
    }
    if (!empty($args['provider'])) {
        $where[]  = 'provider = %s';
        $params[] = sanitize_key($args['provider']);
    }
    if (!empty($args['date_from'])) {
        $where[]  = 'created_at >= %s';
        $params[] = sanitize_text_field($args['date_from']) . ' 00:00:00';
    }
    if (!empty($args['date_to'])) {
        $where[]  = 'created_at <= %s';
        $params[] = sanitize_text_field($args['date_to']) . ' 23:59:59';
    }
    if (!empty($args['search'])) {
        $like = '%' . $wpdb->esc_like(sanitize_text_field($args['search'])) . '%';
        $where[] = '(transaction_ref LIKE %s OR customer_name LIKE %s OR customer_phone LIKE %s OR customer_email LIKE %s)';
        array_push($params, $like, $like, $like, $like);
    }

    $where_sql = implode(' AND ', $where);
    $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
    $total     = !empty($params) ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $params)) : (int) $wpdb->get_var($count_sql);

    $sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
    $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($params, [$per_page, $offset])), ARRAY_A);

    return [
        'items'       => is_array($rows) ? $rows : [],
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $per_page,
        'total_pages' => (int) ceil($total / $per_page),
    ];
}

function jl_save_payment_record($input, $id = 0) {
    global $wpdb;
    $table = jl_db_table('payments');
    $id    = (int) $id;

    $allowed_statuses  = ['pending', 'paid', 'failed', 'refunded', 'cancelled'];
    $allowed_providers = ['cod', 'payme', 'click', 'uzum', 'bank_card', 'cash_boutique', 'wire'];

    $tx_ref   = strtoupper(sanitize_text_field($input['transaction_ref'] ?? ('AUR-TX-' . gmdate('YmdHis') . '-' . wp_rand(100, 999))));
    $idem_key = sanitize_text_field($input['idempotency_key'] ?? '');
    $order_id = (int) ($input['order_id'] ?? 0);
    $provider = sanitize_key($input['provider'] ?? 'cod');
    $status   = sanitize_key($input['status'] ?? 'pending');
    $uzs      = isset($input['amount_usd']) ? (float) $input['amount_usd'] : (isset($input['amount_uzs']) ? (float) $input['amount_uzs'] : -1);
    $name     = sanitize_text_field($input['customer_name'] ?? '');

    if ($uzs <= 0) {
        return new WP_Error('validation_failed', 'Payment amount must be greater than 0.', ['status' => 422]);
    }
    if (!in_array($status, $allowed_statuses, true)) {
        return new WP_Error('validation_failed', 'Invalid payment status.', ['status' => 422]);
    }
    if (!in_array($provider, $allowed_providers, true)) {
        $provider = 'cod';
    }

    // Duplicate transaction_ref prevention
    $dup = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE transaction_ref = %s AND id != %d", $tx_ref, $id));
    if ($dup > 0) {
        return new WP_Error('duplicate_tx', 'Transaction reference already exists.', ['status' => 409]);
    }

    // Duplicate idempotency_key prevention
    if ($idem_key !== '') {
        $dup_idem = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE idempotency_key = %s AND id != %d", $idem_key, $id));
        if ($dup_idem > 0) {
            return new WP_Error('duplicate_payment', 'This payment has already been processed (duplicate idempotency key).', ['status' => 409, 'existing_id' => $dup_idem]);
        }
    }

    // Prevent duplicate PAID transaction for the same WooCommerce order
    if ($order_id > 0 && $status === 'paid') {
        $dup_ord = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE order_id = %d AND status = 'paid' AND id != %d LIMIT 1", $order_id, $id));
        if ($dup_ord > 0) {
            return new WP_Error('duplicate_order_payment', 'Order #' . $order_id . ' already has a paid payment record (#' . $dup_ord . ').', ['status' => 409]);
        }
    }

    $usd_rate = function_exists('jl_get_usd_rate') ? jl_get_usd_rate() : 1.0;
    $now      = current_time('mysql');
    $existing = $id > 0 ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A) : null;

    $data = [
        'order_id'        => $order_id,
        'user_id'         => (int) ($input['user_id'] ?? 0),
        'transaction_ref' => $tx_ref,
        'idempotency_key' => $idem_key,
        'provider'        => $provider,
        'amount_uzs'      => $uzs,
        'amount_usd'      => round($uzs / $usd_rate, 2),
        'currency'        => sanitize_text_field($input['currency'] ?? 'USD'),
        'status'          => $status,
        'customer_name'   => $name ?: 'Walk-in Client',
        'customer_phone'  => sanitize_text_field($input['customer_phone'] ?? ''),
        'customer_email'  => sanitize_email($input['customer_email'] ?? ''),
        'notes'           => sanitize_textarea_field($input['notes'] ?? ''),
        'paid_at'         => $status === 'paid' ? (($existing && !empty($existing['paid_at'])) ? $existing['paid_at'] : $now) : null,
        'updated_at'      => $now,
    ];

    if ($id > 0 && $existing) {
        $wpdb->update($table, $data, ['id' => $id]);
        if (function_exists('jl_log_payment_event')) {
            jl_log_payment_event($id, 'updated', $existing['status'], $status, 'Payment record updated.');
        }
    } else {
        $data['telegram_notified'] = 0;
        $data['is_verified']       = $status === 'paid' ? 1 : 0;
        $data['verified_by']       = $status === 'paid' ? get_current_user_id() : 0;
        $data['verified_at']       = $status === 'paid' ? $now : null;
        $data['created_at']        = !empty($input['created_at']) ? sanitize_text_field($input['created_at']) : $now;
        $wpdb->insert($table, $data);
        $id = (int) $wpdb->insert_id;
        if (function_exists('jl_log_payment_event')) {
            jl_log_payment_event($id, 'created', '', $status, 'Payment transaction recorded (' . strtoupper($provider) . ').');
        }
    }

    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_finance();
    }
    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('payment_saved', sprintf('Payment #%d (%s) saved with status %s.', $id, $tx_ref, $status), ['provider' => $provider, 'amount_uzs' => $uzs], 'payment', $id);
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
}

function jl_delete_payment_record($id) {
    global $wpdb;
    $deleted = $wpdb->delete(jl_db_table('payments'), ['id' => (int) $id], ['%d']);
    if (!$deleted) {
        return new WP_Error('not_found', 'Payment record not found.', ['status' => 404]);
    }
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::invalidate_finance();
    }
    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('payment_deleted', sprintf('Payment #%d deleted.', (int) $id), [], 'payment', (int) $id);
    }
    return ['deleted' => true, 'id' => (int) $id];
}

/* ============================================================================
 * 9. BUYBACK RATES REPOSITORY (jl_buyback_rates)
 * ============================================================================ */

function jl_get_active_buyback_rates() {
    global $wpdb;
    $table = jl_db_table('buyback_rates');
    $rows  = $wpdb->get_results("SELECT * FROM {$table} WHERE is_active = 1 ORDER BY price_per_gram_uzs DESC", ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function jl_get_active_buyback_rate($proba) {
    global $wpdb;
    $table = jl_db_table('buyback_rates');
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE proba = %s AND is_active = 1 ORDER BY id DESC LIMIT 1",
        sanitize_text_field($proba)
    ), ARRAY_A);
}

function jl_upsert_buyback_rate($input) {
    global $wpdb;
    $table = jl_db_table('buyback_rates');
    $proba = sanitize_text_field($input['proba'] ?? '');
    $price = isset($input['price_per_gram_usd']) ? (float) $input['price_per_gram_usd'] : (isset($input['price_per_gram_uzs']) ? (float) $input['price_per_gram_uzs'] : -1);
    $usd   = 1.0;

    if (!in_array($proba, ['999.9', '750', '585'], true)) {
        return new WP_Error('validation_failed', 'Hallmark must be 999.9, 750, or 585.', ['status' => 422]);
    }
    if ($price <= 0) {
        return new WP_Error('validation_failed', 'Buyback rate must be greater than 0.', ['status' => 422]);
    }

    // Archive previous active rate for this proba (preserves full rate history)
    $wpdb->update($table, ['is_active' => 0, 'updated_at' => current_time('mysql')], ['proba' => $proba, 'is_active' => 1]);

    $now = current_time('mysql');
    $wpdb->insert($table, [
        'proba'              => $proba,
        'price_per_gram_uzs' => $price,
        'usd_rate'           => $usd,
        'note_en'            => sanitize_text_field($input['note_en'] ?? ''),
        'note_uz'            => sanitize_text_field($input['note_uz'] ?? ($input['note_en'] ?? '')),
        'note_ru'            => sanitize_text_field($input['note_ru'] ?? ($input['note_en'] ?? '')),
        'is_active'          => 1,
        'updated_by'         => get_current_user_id(),
        'created_at'         => $now,
        'updated_at'         => $now,
    ]);

    if ($proba === '999.9') {
        update_option('jl_buyback_999', '$' . number_format($price, 2, '.', ','));
    } elseif ($proba === '585') {
        update_option('jl_buyback_585', '$' . number_format($price, 2, '.', ','));
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $wpdb->insert_id), ARRAY_A);
}

/* ============================================================================
 * 10. USERS / CUSTOMERS & DASHBOARD ANALYTICS
 * ============================================================================ */

function jl_query_customers($args = []) {
    global $wpdb;
    $page     = max(1, (int) ($args['page'] ?? 1));
    $per_page = min(100, max(1, (int) ($args['per_page'] ?? 20)));
    $search   = sanitize_text_field($args['search'] ?? '');

    $uq_args = [
        'number'  => $per_page,
        'offset'  => ($page - 1) * $per_page,
        'orderby' => 'registered',
        'order'   => 'DESC',
    ];
    if ($search !== '') {
        $uq_args['search']         = '*' . $search . '*';
        $uq_args['search_columns'] = ['user_login', 'user_email', 'display_name'];
    }

    $user_query = new WP_User_Query($uq_args);
    $users      = $user_query->get_results();
    $total      = (int) $user_query->get_total();

    $w_table = jl_db_table('wishlists');
    $i_table = jl_db_table('inquiries');
    $p_table = jl_db_table('payments');

    $items = [];
    foreach ($users as $u) {
        $uid = (int) $u->ID;
        $wish_cnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$w_table} WHERE user_id = %d", $uid));
        $inq_cnt  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$i_table} WHERE user_id = %d OR email = %s", $uid, $u->user_email));
        $pay_sum  = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount_uzs),0) FROM {$p_table} WHERE user_id = %d AND status = 'paid'", $uid));
        $pay_cnt  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p_table} WHERE user_id = %d", $uid));

        $items[] = [
            'id'             => $uid,
            'username'       => $u->user_login,
            'display_name'   => $u->display_name,
            'email'          => $u->user_email,
            'phone'          => (string) get_user_meta($uid, 'billing_phone', true),
            'roles'          => $u->roles,
            'registered_at'  => $u->user_registered,
            'wishlist_count' => $wish_cnt,
            'inquiry_count'  => $inq_cnt,
            'orders_count'   => $pay_cnt,
            'total_spent'    => $pay_sum,
        ];
    }

    return [
        'items'       => $items,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $per_page,
        'total_pages' => (int) ceil($total / $per_page),
    ];
}

function jl_get_dashboard_stats() {
    global $wpdb;
    $t_meta      = jl_db_table('product_meta');
    $t_sections  = jl_db_table('sections');
    $t_boutiques = jl_db_table('boutiques');
    $t_wishlists = jl_db_table('wishlists');
    $t_inquiries = jl_db_table('inquiries');
    $t_payments  = jl_db_table('payments');
    $t_mig       = jl_db_table('migrations');

    $paid_uzs    = (float) $wpdb->get_var("SELECT COALESCE(SUM(amount_uzs),0) FROM {$t_payments} WHERE status = 'paid'");
    $pending_uzs = (float) $wpdb->get_var("SELECT COALESCE(SUM(amount_uzs),0) FROM {$t_payments} WHERE status = 'pending'");
    $usd_rate    = function_exists('jl_get_usd_rate') ? jl_get_usd_rate() : 1.0;

    return [
        'products_total'      => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_meta}"),
        'products_instock'    => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_meta} WHERE stock_status = 'instock'"),
        'categories_total'    => count(jl_get_db_categories(true)),
        'sections_total'      => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_sections}"),
        'boutiques_total'     => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_boutiques} WHERE is_active = 1"),
        'wishlists_total'     => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_wishlists}"),
        'inquiries_total'     => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_inquiries}"),
        'inquiries_new'       => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_inquiries} WHERE status = 'new'"),
        'payments_total'      => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_payments}"),
        'revenue_paid_uzs'    => $paid_uzs,
        'revenue_paid_usd'    => round($paid_uzs / $usd_rate, 2),
        'revenue_pending_uzs' => $pending_uzs,
        'users_total'         => (int) count_users()['total_users'],
        'migrations_applied'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t_mig}"),
        'schema_version'      => (string) get_option('jl_db_schema_version', '0'),
        'db_engine'           => defined('DB_ENGINE') ? DB_ENGINE : 'mysql',
    ];
}
