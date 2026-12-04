<?php
/**
 * AURUM Jewelry Store — Complete Image & Media Asset Management System
 * Files are stored on disk via WordPress Uploads storage; URLs & metadata are stored in wp_jl_media_assets.
 */

if (!defined('ABSPATH')) {
    exit;
}

function jl_allowed_image_mimes() {
    return [
        'jpg|jpeg|jpe' => 'image/jpeg',
        'png'          => 'image/png',
        'webp'         => 'image/webp',
        'gif'          => 'image/gif',
    ];
}

/**
 * Validate an uploaded $_FILES entry before saving.
 */
function jl_validate_uploaded_image($file) {
    if (!is_array($file) || empty($file['tmp_name']) || !isset($file['error'])) {
        return new WP_Error('no_file', 'No image file was uploaded.', ['status' => 422]);
    }
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return new WP_Error('upload_error', 'File upload failed with error code ' . (int) $file['error'] . '.', ['status' => 422]);
    }
    $max_bytes = 8 * 1024 * 1024; // 8 MB
    if (!empty($file['size']) && (int) $file['size'] > $max_bytes) {
        return new WP_Error('file_too_large', 'Image size exceeds the 8 MB limit.', ['status' => 422]);
    }
    // 1. Validate filename safety (no null bytes or dangerous double extensions) & allowlist
    $raw_name = (string) ($file['name'] ?? '');
    if (strpos($raw_name, "\0") !== false || preg_match('/\.(php\d*|phtml|phar|cgi|pl|py|sh|exe|bat|cmd|js|mjs|html?|svg|xml)\./i', $raw_name)) {
        return new WP_Error('invalid_filename', 'Potentially unsafe filename rejected.', ['status' => 422]);
    }
    $ext = strtolower(pathinfo($raw_name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'jpe', 'png', 'webp', 'gif'], true)) {
        return new WP_Error('invalid_mime', 'Invalid file extension. Allowed: JPG, PNG, WEBP, GIF.', ['status' => 422]);
    }
    // 2. Validate fileinfo binary MIME & WordPress extension match
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        $f_mime = $finfo ? (string) @finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            @finfo_close($finfo);
        }
        if ($f_mime !== '' && !in_array($f_mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return new WP_Error('invalid_mime', 'Uploaded file MIME signature is not an allowed image format.', ['status' => 422]);
        }
    }
    $check = wp_check_filetype_and_ext($file['tmp_name'], $raw_name, jl_allowed_image_mimes());
    if (empty($check['type']) || strpos($check['type'], 'image/') !== 0) {
        return new WP_Error('invalid_mime', 'Only JPG, PNG, WEBP, and GIF images are allowed.', ['status' => 422]);
    }
    // 3. Verify genuine image binary headers via getimagesize()
    $img_info = @getimagesize($file['tmp_name']);
    if ($img_info === false || empty($img_info['mime']) || strpos($img_info['mime'], 'image/') !== 0) {
        return new WP_Error('invalid_mime', 'Uploaded file is not a valid image binary.', ['status' => 422]);
    }
    return true;
}

/**
 * Convenience wrapper using WordPress native media_handle_upload() for standard HTML form uploads.
 */
function jl_media_handle_form_upload($file_field_name, $meta = []) {
    if (empty($_FILES[$file_field_name]['name'])) {
        return new WP_Error('no_file', 'No image selected.', ['status' => 422]);
    }
    $valid = jl_validate_uploaded_image($_FILES[$file_field_name]);
    if (is_wp_error($valid)) {
        return $valid;
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    if (is_uploaded_file($_FILES[$file_field_name]['tmp_name'])) {
        $post_id = (($meta['entity_type'] ?? '') === 'product') ? (int) ($meta['entity_id'] ?? 0) : 0;
        $att_id  = media_handle_upload($file_field_name, $post_id);
        if (is_wp_error($att_id)) {
            return $att_id;
        }
        return jl_register_existing_attachment_as_asset((int) $att_id, $meta);
    }
    return jl_upload_media_asset($_FILES[$file_field_name], $meta);
}

function jl_register_existing_attachment_as_asset($attachment_id, $meta = []) {
    global $wpdb;
    $table         = jl_db_table('media_assets');
    $attachment_id = (int) $attachment_id;
    $file_path     = (string) get_attached_file($attachment_id);
    $url           = (string) wp_get_attachment_url($attachment_id);
    $title         = sanitize_text_field($meta['title'] ?? get_the_title($attachment_id));
    $alt_text      = sanitize_text_field($meta['alt_text'] ?? $title);
    $usage_type    = sanitize_key($meta['usage_type'] ?? 'general');
    $entity_type   = sanitize_key($meta['entity_type'] ?? '');
    $entity_id     = (int) ($meta['entity_id'] ?? 0);
    $att_meta      = wp_get_attachment_metadata($attachment_id);
    $now           = current_time('mysql');

    update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);

    $wpdb->insert($table, [
        'attachment_id' => $attachment_id,
        'usage_type'    => $usage_type,
        'entity_type'   => $entity_type,
        'entity_id'     => $entity_id,
        'title'         => $title,
        'alt_text'      => $alt_text,
        'file_name'     => basename($file_path ?: $url),
        'file_url'      => $url,
        'file_path'     => (string) get_post_meta($attachment_id, '_wp_attached_file', true),
        'mime_type'     => (string) get_post_mime_type($attachment_id),
        'file_size'     => ($file_path && file_exists($file_path)) ? (int) filesize($file_path) : 0,
        'width'         => is_array($att_meta) ? (int) ($att_meta['width'] ?? 0) : 0,
        'height'        => is_array($att_meta) ? (int) ($att_meta['height'] ?? 0) : 0,
        'uploaded_by'   => get_current_user_id(),
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);
    $asset_id = (int) $wpdb->insert_id;

    if ($entity_type === 'product' && $entity_id > 0) {
        if ($usage_type === 'gallery') {
            jl_product_add_gallery_image($entity_id, $attachment_id);
        } else {
            set_post_thumbnail($entity_id, $attachment_id);
            jl_sync_product_meta_from_wc($entity_id);
        }
    }
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $asset_id), ARRAY_A);
}

/**
 * Upload a new image to WordPress file storage and register its metadata in wp_jl_media_assets.
 */
function jl_upload_media_asset($file, $meta = []) {
    $valid = jl_validate_uploaded_image($file);
    if (is_wp_error($valid)) {
        return $valid;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $overrides = [
        'test_form' => false,
        'mimes'     => jl_allowed_image_mimes(),
    ];

    // Support both genuine HTTP uploads and local CLI/test temp files cleanly
    if (is_uploaded_file($file['tmp_name'])) {
        $uploaded = wp_handle_upload($file, $overrides);
    } else {
        $bits = @file_get_contents($file['tmp_name']);
        if ($bits === false) {
            return new WP_Error('read_failed', 'Could not read uploaded image.', ['status' => 500]);
        }
        $uploaded = wp_upload_bits(sanitize_file_name($file['name']), null, $bits);
        if (empty($uploaded['error'])) {
            $ft               = wp_check_filetype($uploaded['file'], jl_allowed_image_mimes());
            $uploaded['type'] = $ft['type'] ?: 'image/jpeg';
        }
    }

    if (!empty($uploaded['error']) || empty($uploaded['file'])) {
        return new WP_Error('upload_failed', $uploaded['error'] ?? 'Could not store uploaded image.', ['status' => 500]);
    }

    $title       = sanitize_text_field($meta['title'] ?? pathinfo($file['name'], PATHINFO_FILENAME));
    $alt_text    = sanitize_text_field($meta['alt_text'] ?? $title);
    $usage_type  = sanitize_key($meta['usage_type'] ?? 'general');
    $entity_type = sanitize_key($meta['entity_type'] ?? '');
    $entity_id   = (int) ($meta['entity_id'] ?? 0);

    $allowed_usages = ['product', 'gallery', 'banner', 'hero', 'section', 'general'];
    if (!in_array($usage_type, $allowed_usages, true)) {
        $usage_type = 'general';
    }

    $attachment_id = wp_insert_attachment([
        'post_mime_type' => $uploaded['type'],
        'post_title'     => $title,
        'post_content'   => '',
        'post_status'    => 'inherit',
    ], $uploaded['file'], $entity_type === 'product' ? $entity_id : 0);

    if (is_wp_error($attachment_id) || !$attachment_id) {
        @unlink($uploaded['file']);
        return new WP_Error('attachment_failed', 'Could not register image attachment.', ['status' => 500]);
    }

    $att_meta = wp_generate_attachment_metadata($attachment_id, $uploaded['file']);
    if (!empty($att_meta)) {
        wp_update_attachment_metadata($attachment_id, $att_meta);
    }
    update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);

    $dims      = @getimagesize($uploaded['file']);
    $width     = is_array($dims) ? (int) $dims[0] : (int) ($att_meta['width'] ?? 0);
    $height    = is_array($dims) ? (int) $dims[1] : (int) ($att_meta['height'] ?? 0);
    $file_size = file_exists($uploaded['file']) ? (int) filesize($uploaded['file']) : 0;
    $rel_path  = (string) get_post_meta($attachment_id, '_wp_attached_file', true);
    $url       = (string) wp_get_attachment_url($attachment_id);

    global $wpdb;
    $table = jl_db_table('media_assets');
    $now   = current_time('mysql');
    $wpdb->insert($table, [
        'attachment_id' => (int) $attachment_id,
        'usage_type'    => $usage_type,
        'entity_type'   => $entity_type,
        'entity_id'     => $entity_id,
        'title'         => $title,
        'alt_text'      => $alt_text,
        'file_name'     => basename($uploaded['file']),
        'file_url'      => $url,
        'file_path'     => $rel_path,
        'mime_type'     => $uploaded['type'],
        'file_size'     => $file_size,
        'width'         => $width,
        'height'        => $height,
        'uploaded_by'   => get_current_user_id(),
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);

    $asset_id = (int) $wpdb->insert_id;

    // Auto-link if entity specified
    if ($entity_type === 'product' && $entity_id > 0) {
        if ($usage_type === 'gallery') {
            jl_product_add_gallery_image($entity_id, $attachment_id);
        } else {
            set_post_thumbnail($entity_id, $attachment_id);
            jl_sync_product_meta_from_wc($entity_id);
        }
    } elseif ($entity_type === 'section' && $entity_id > 0) {
        $wpdb->update(
            jl_db_table('sections'),
            ['image_url' => $url, 'image_attachment_id' => (int) $attachment_id, 'updated_at' => $now],
            ['id' => $entity_id]
        );
        delete_transient('jl_editorial_showcase_v1');
    }

    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('media_uploaded', sprintf('Uploaded image #%d (%s).', $asset_id, $usage_type), ['file_name' => basename($uploaded['file'])], 'media', $asset_id);
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $asset_id), ARRAY_A);
}

/**
 * Replace an existing media asset's file on disk and propagate its new URL/attachment ID everywhere it is used.
 */
function jl_replace_media_asset($asset_id, $file, $meta = []) {
    global $wpdb;
    $table    = jl_db_table('media_assets');
    $asset_id = (int) $asset_id;
    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $asset_id), ARRAY_A);
    if (!$existing) {
        return new WP_Error('not_found', 'Media asset not found.', ['status' => 404]);
    }

    $valid = jl_validate_uploaded_image($file);
    if (is_wp_error($valid)) {
        return $valid;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    if (is_uploaded_file($file['tmp_name'])) {
        $uploaded = wp_handle_upload($file, ['test_form' => false, 'mimes' => jl_allowed_image_mimes()]);
    } else {
        $bits     = @file_get_contents($file['tmp_name']);
        $uploaded = wp_upload_bits(sanitize_file_name($file['name']), null, $bits);
        if (empty($uploaded['error'])) {
            $ft               = wp_check_filetype($uploaded['file'], jl_allowed_image_mimes());
            $uploaded['type'] = $ft['type'] ?: 'image/jpeg';
        }
    }
    if (!empty($uploaded['error']) || empty($uploaded['file'])) {
        return new WP_Error('upload_failed', $uploaded['error'] ?? 'Could not replace image.', ['status' => 500]);
    }

    $old_att_id = (int) $existing['attachment_id'];
    $old_url    = (string) $existing['file_url'];
    $title      = sanitize_text_field($meta['title'] ?? $existing['title'] ?: pathinfo($file['name'], PATHINFO_FILENAME));
    $alt_text   = sanitize_text_field($meta['alt_text'] ?? $existing['alt_text'] ?: $title);

    $new_att_id = wp_insert_attachment([
        'post_mime_type' => $uploaded['type'],
        'post_title'     => $title,
        'post_content'   => '',
        'post_status'    => 'inherit',
    ], $uploaded['file']);

    if (is_wp_error($new_att_id) || !$new_att_id) {
        @unlink($uploaded['file']);
        return new WP_Error('attachment_failed', 'Could not create replacement attachment.', ['status' => 500]);
    }

    $att_meta = wp_generate_attachment_metadata($new_att_id, $uploaded['file']);
    if (!empty($att_meta)) {
        wp_update_attachment_metadata($new_att_id, $att_meta);
    }
    update_post_meta($new_att_id, '_wp_attachment_image_alt', $alt_text);

    $dims      = @getimagesize($uploaded['file']);
    $new_url   = (string) wp_get_attachment_url($new_att_id);
    $rel_path  = (string) get_post_meta($new_att_id, '_wp_attached_file', true);
    $now       = current_time('mysql');

    $wpdb->update($table, [
        'attachment_id' => (int) $new_att_id,
        'title'         => $title,
        'alt_text'      => $alt_text,
        'file_name'     => basename($uploaded['file']),
        'file_url'      => $new_url,
        'file_path'     => $rel_path,
        'mime_type'     => $uploaded['type'],
        'file_size'     => file_exists($uploaded['file']) ? (int) filesize($uploaded['file']) : 0,
        'width'         => is_array($dims) ? (int) $dims[0] : 0,
        'height'        => is_array($dims) ? (int) $dims[1] : 0,
        'updated_at'    => $now,
    ], ['id' => $asset_id]);

    // Propagate replacement to any product primary image, gallery, or section referencing the old attachment/URL
    if ($old_att_id > 0) {
        $pm_table = jl_db_table('product_meta');
        $pids = $wpdb->get_col($wpdb->prepare("SELECT product_id FROM {$pm_table} WHERE image_attachment_id = %d", $old_att_id));
        foreach ((array) $pids as $pid) {
            set_post_thumbnail((int) $pid, (int) $new_att_id);
            jl_sync_product_meta_from_wc((int) $pid);
        }
        $wpdb->query($wpdb->prepare(
            "UPDATE " . jl_db_table('sections') . " SET image_attachment_id = %d, image_url = %s, updated_at = %s WHERE image_attachment_id = %d",
            $new_att_id,
            $new_url,
            $now,
            $old_att_id
        ));
        wp_delete_attachment($old_att_id, true);
    }

    if ($old_url !== '') {
        $wpdb->query($wpdb->prepare(
            "UPDATE " . jl_db_table('sections') . " SET image_url = %s, image_attachment_id = %d, updated_at = %s WHERE image_url = %s",
            $new_url,
            $new_att_id,
            $now,
            $old_url
        ));
    }

    delete_transient('jl_editorial_showcase_v1');
    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('media_replaced', sprintf('Replaced image #%d with %s.', $asset_id, basename($uploaded['file'])), ['file_name' => basename($uploaded['file'])], 'media', $asset_id);
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $asset_id), ARRAY_A);
}

/**
 * Update metadata (title, alt_text, usage_type) of an existing media asset.
 */
function jl_update_media_asset_meta($asset_id, $input) {
    global $wpdb;
    $table    = jl_db_table('media_assets');
    $asset_id = (int) $asset_id;
    $row      = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $asset_id), ARRAY_A);
    if (!$row) {
        return new WP_Error('not_found', 'Media asset not found.', ['status' => 404]);
    }

    $allowed_usages = ['product', 'gallery', 'banner', 'hero', 'section', 'general'];
    $usage          = sanitize_key($input['usage_type'] ?? $row['usage_type']);
    if (!in_array($usage, $allowed_usages, true)) {
        $usage = $row['usage_type'];
    }

    $title    = sanitize_text_field($input['title'] ?? $row['title']);
    $alt_text = sanitize_text_field($input['alt_text'] ?? $row['alt_text']);

    $wpdb->update($table, [
        'title'      => $title,
        'alt_text'   => $alt_text,
        'usage_type' => $usage,
        'updated_at' => current_time('mysql'),
    ], ['id' => $asset_id]);

    if ((int) $row['attachment_id'] > 0) {
        wp_update_post(['ID' => (int) $row['attachment_id'], 'post_title' => $title]);
        update_post_meta((int) $row['attachment_id'], '_wp_attachment_image_alt', $alt_text);
    }

    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info('media_updated', sprintf('Updated image metadata #%d.', $asset_id), ['usage_type' => $usage], 'media', $asset_id);
    }

    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $asset_id), ARRAY_A);
}

/**
 * Delete a media asset from DB, detach from linked entities, and remove file from disk.
 */
function jl_delete_media_asset($asset_id) {
    global $wpdb;
    $table    = jl_db_table('media_assets');
    $asset_id = (int) $asset_id;
    $row      = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $asset_id), ARRAY_A);
    if (!$row) {
        return new WP_Error('not_found', 'Media asset not found.', ['status' => 404]);
    }

    $att_id = (int) $row['attachment_id'];
    if ($att_id > 0) {
        // Detach from products
        $pm_table = jl_db_table('product_meta');
        $pids     = $wpdb->get_col($wpdb->prepare("SELECT product_id FROM {$pm_table} WHERE image_attachment_id = %d", $att_id));
        foreach ((array) $pids as $pid) {
            delete_post_thumbnail((int) $pid);
            jl_sync_product_meta_from_wc((int) $pid);
        }
        // Detach from galleries
        $gal_rows = $wpdb->get_results($wpdb->prepare("SELECT product_id, gallery_ids FROM {$pm_table} WHERE gallery_ids LIKE %s", '%' . $wpdb->esc_like((string) $att_id) . '%'), ARRAY_A);
        foreach ((array) $gal_rows as $gr) {
            jl_product_remove_gallery_image((int) $gr['product_id'], $att_id);
        }
        // Safely restore fallback image URL on sections so deleting an image never breaks website layout
        $safe_fallback = get_stylesheet_directory_uri() . '/assets/images/editorial/category-model-burgundy.jpg';
        $wpdb->query($wpdb->prepare(
            "UPDATE " . jl_db_table('sections') . " SET image_attachment_id = 0, image_url = %s WHERE image_attachment_id = %d",
            $safe_fallback,
            $att_id
        ));
        // Clear any site image slot referencing this URL so jl_get_site_image() cleanly falls back
        $site_map = get_option('jl_site_images_map', []);
        if (is_array($site_map) && !empty($row['file_url'])) {
            $changed = false;
            foreach ($site_map as $sk => $sv) {
                if ($sv === $row['file_url']) {
                    unset($site_map[$sk]);
                    $changed = true;
                }
            }
            if ($changed) {
                update_option('jl_site_images_map', $site_map);
            }
        }
        wp_delete_attachment($att_id, true);
    }

    $wpdb->delete($table, ['id' => $asset_id], ['%d']);
    delete_transient('jl_editorial_showcase_v1');
    return ['deleted' => true, 'id' => $asset_id];
}

function jl_query_media_assets($args = []) {
    global $wpdb;
    $table    = jl_db_table('media_assets');
    $page     = max(1, (int) ($args['page'] ?? 1));
    $per_page = min(100, max(1, (int) ($args['per_page'] ?? 24)));
    $offset   = ($page - 1) * $per_page;

    $where  = ['1=1'];
    $params = [];

    if (!empty($args['usage_type'])) {
        $where[]  = 'usage_type = %s';
        $params[] = sanitize_key($args['usage_type']);
    }
    if (!empty($args['entity_type'])) {
        $where[]  = 'entity_type = %s';
        $params[] = sanitize_key($args['entity_type']);
    }
    if (!empty($args['search'])) {
        $like = '%' . $wpdb->esc_like(sanitize_text_field($args['search'])) . '%';
        $where[] = '(title LIKE %s OR alt_text LIKE %s OR file_name LIKE %s)';
        array_push($params, $like, $like, $like);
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

/**
 * Product primary image delete + gallery add/remove helpers.
 */
function jl_product_delete_primary_image($product_id) {
    $product_id = (int) $product_id;
    $product    = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
    if (!$product) {
        return new WP_Error('not_found', 'Product not found.', ['status' => 404]);
    }
    $product->set_image_id('');
    $product->save();
    delete_post_thumbnail($product_id);
    jl_sync_product_meta_from_wc($product_id);
    return ['removed' => true, 'product_id' => $product_id];
}

function jl_product_add_gallery_image($product_id, $attachment_id) {
    $product_id    = (int) $product_id;
    $attachment_id = (int) $attachment_id;
    $product       = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
    if (!$product || $attachment_id <= 0) {
        return new WP_Error('invalid_input', 'Invalid product or image ID.', ['status' => 422]);
    }
    $ids = array_map('intval', (array) $product->get_gallery_image_ids());
    if (!in_array($attachment_id, $ids, true)) {
        $ids[] = $attachment_id;
        $product->set_gallery_image_ids($ids);
        $product->save();
        jl_sync_product_meta_from_wc($product_id);
    }
    return $ids;
}

function jl_product_remove_gallery_image($product_id, $attachment_id) {
    $product_id    = (int) $product_id;
    $attachment_id = (int) $attachment_id;
    $product       = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
    if (!$product) {
        return new WP_Error('not_found', 'Product not found.', ['status' => 404]);
    }
    $ids = array_values(array_filter(array_map('intval', (array) $product->get_gallery_image_ids()), function ($id) use ($attachment_id) {
        return $id !== $attachment_id;
    }));
    $product->set_gallery_image_ids($ids);
    $product->save();
    jl_sync_product_meta_from_wc($product_id);
    return $ids;
}

/**
 * Dynamic site-wide image slot helpers (stored in DB options + tracked in media_assets).
 */
function jl_get_site_image($slot, $fallback_url = '') {
    $map = get_option('jl_site_images_map', []);
    if (is_array($map) && !empty($map[$slot])) {
        return (string) $map[$slot];
    }
    return $fallback_url;
}

function jl_set_site_image($slot, $url) {
    $slot = sanitize_key($slot);
    $map  = get_option('jl_site_images_map', []);
    if (!is_array($map)) {
        $map = [];
    }
    if ($url === '') {
        unset($map[$slot]);
    } else {
        $map[$slot] = esc_url_raw($url);
    }
    update_option('jl_site_images_map', $map);
    delete_transient('jl_editorial_showcase_v1');
    return $map;
}

/**
 * Index existing WordPress product attachments into wp_jl_media_assets idempotently.
 */
function jl_sync_existing_media_to_assets() {
    global $wpdb;
    $table    = jl_db_table('media_assets');
    $pm_table = jl_db_table('product_meta');
    $rows     = $wpdb->get_results("SELECT product_id, name_en, image_attachment_id FROM {$pm_table} WHERE image_attachment_id > 0", ARRAY_A);
    $now      = current_time('mysql');

    foreach ((array) $rows as $r) {
        $att_id = (int) $r['image_attachment_id'];
        $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE attachment_id = %d LIMIT 1", $att_id));
        if ($exists > 0) {
            continue;
        }
        $file_path = (string) get_attached_file($att_id);
        $url       = (string) wp_get_attachment_url($att_id);
        if ($url === '') {
            continue;
        }
        $meta = wp_get_attachment_metadata($att_id);
        $wpdb->insert($table, [
            'attachment_id' => $att_id,
            'usage_type'    => 'product',
            'entity_type'   => 'product',
            'entity_id'     => (int) $r['product_id'],
            'title'         => (string) $r['name_en'],
            'alt_text'      => (string) $r['name_en'],
            'file_name'     => basename($file_path ?: $url),
            'file_url'      => $url,
            'file_path'     => (string) get_post_meta($att_id, '_wp_attached_file', true),
            'mime_type'     => (string) get_post_mime_type($att_id),
            'file_size'     => ($file_path && file_exists($file_path)) ? (int) filesize($file_path) : 0,
            'width'         => is_array($meta) ? (int) ($meta['width'] ?? 0) : 0,
            'height'        => is_array($meta) ? (int) ($meta['height'] ?? 0) : 0,
            'uploaded_by'   => 0,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
    }
}
