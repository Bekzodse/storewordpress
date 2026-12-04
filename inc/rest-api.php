<?php
/**
 * AURUM Jewelry Store — REST API (/wp-json/aurum/v1/*)
 * Full CRUD + Filtering/Search/Sorting/Pagination + DB Wishlist + Form Submissions.
 */

if (!defined('ABSPATH')) {
    exit;
}

// When aurum-core plugin is active, \Aurum\Core\Rest\RestController registers all /aurum/v1 routes.
if (defined('AURUM_CORE_VERSION')) {
    return;
}

add_action('rest_api_init', 'jl_register_rest_routes');
function jl_register_rest_routes() {
    $ns = 'aurum/v1';

    $admin_perm = function () {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        if (!current_user_can('manage_options')) {
            return new WP_Error('rest_forbidden', 'Administrator privileges required.', ['status' => 403]);
        }
        return true;
    };

    // 1. Products (Public GET + Admin CRUD)
    register_rest_route($ns, '/products', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'jl_rest_list_products',
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => 'jl_rest_create_product',
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/products/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'jl_rest_get_product',
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => 'jl_rest_update_product',
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => 'jl_rest_delete_product',
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 2. Categories (Public GET + Admin CRUD)
    register_rest_route($ns, '/categories', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function () {
                return rest_ensure_response(['items' => jl_get_db_categories(true)]);
            },
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_save_category_record($req->get_json_params() ?: $req->get_params(), 0), 201);
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/categories/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_save_category_record($req->get_json_params() ?: $req->get_params(), (int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_delete_category_record((int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 3. Sections & Banners (Public GET + Admin CRUD)
    register_rest_route($ns, '/sections', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                $items = jl_get_sections([
                    'section_key'   => $req->get_param('section_key') ?: '',
                    'category_slug' => $req->get_param('category_slug') ?: '',
                    'active_only'   => $req->get_param('all') ? false : true,
                ]);
                return rest_ensure_response(['items' => $items]);
            },
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_save_section_record($req->get_json_params() ?: $req->get_params(), 0), 201);
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/sections/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_save_section_record($req->get_json_params() ?: $req->get_params(), (int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_delete_section_record((int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 4. Boutiques (Public GET + Admin CRUD)
    register_rest_route($ns, '/boutiques', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                return rest_ensure_response(['items' => jl_get_boutiques(!$req->get_param('all'))]);
            },
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_save_boutique_record($req->get_json_params() ?: $req->get_params(), 0), 201);
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/boutiques/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_save_boutique_record($req->get_json_params() ?: $req->get_params(), (int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_delete_boutique_record((int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 5. Persistent DB Wishlist (User or Guest Session Cookie)
    register_rest_route($ns, '/wishlist', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'jl_rest_wishlist_get',
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => 'jl_rest_wishlist_add',
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => 'jl_rest_wishlist_clear',
            'permission_callback' => '__return_true',
        ],
    ]);
    register_rest_route($ns, '/wishlist/(?P<product_id>\d+)', [
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => 'jl_rest_wishlist_remove',
            'permission_callback' => '__return_true',
        ],
    ]);

    // 6. Inquiries / Form Submissions (Public POST + Admin List/Update/Delete)
    register_rest_route($ns, '/inquiries', [
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_create_inquiry_record($req->get_json_params() ?: $req->get_params()), 201);
            },
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                return rest_ensure_response(jl_query_inquiries([
                    'form_type' => $req->get_param('form_type'),
                    'status'    => $req->get_param('status'),
                    'search'    => $req->get_param('search'),
                    'page'      => $req->get_param('page') ?: 1,
                    'per_page'  => $req->get_param('per_page') ?: 20,
                ]));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/inquiries/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_update_inquiry_record((int) $req['id'], $req->get_json_params() ?: $req->get_params()));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_delete_inquiry_record((int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 7. Payments, Verification, Audit Trail & Financial Analytics (Admin)
    register_rest_route($ns, '/payments', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                return rest_ensure_response(jl_query_payments([
                    'status'    => $req->get_param('status'),
                    'provider'  => $req->get_param('provider'),
                    'search'    => $req->get_param('search'),
                    'date_from' => $req->get_param('date_from'),
                    'date_to'   => $req->get_param('date_to'),
                    'page'      => $req->get_param('page') ?: 1,
                    'per_page'  => $req->get_param('per_page') ?: 20,
                ]));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_save_payment_record($req->get_json_params() ?: $req->get_params(), 0), 201);
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/payments/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_get_payment_details((int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                $body = $req->get_json_params() ?: $req->get_params();
                if (isset($body['status']) && count($body) <= 2) {
                    return jl_rest_respond(jl_update_payment_status_secure((int) $req['id'], $body['status'], $body['note'] ?? ''));
                }
                return jl_rest_respond(jl_save_payment_record($body, (int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => function () {
                return jl_rest_respond(new WP_Error('financial_deletion_forbidden', 'Financial payment records cannot be permanently deleted.', ['status' => 403]));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/payments/(?P<id>\d+)/verify', [
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                $body = $req->get_json_params() ?: $req->get_params();
                return jl_rest_respond(jl_verify_payment_transaction((int) $req['id'], $body['note'] ?? ''));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/analytics/financial', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                return rest_ensure_response(jl_get_financial_analytics([
                    'date_from' => $req->get_param('date_from'),
                    'date_to'   => $req->get_param('date_to'),
                ]));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 7.5 Media & Image Management + Category Products + Section Visibility (Admin)
    register_rest_route($ns, '/media', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                return rest_ensure_response(jl_query_media_assets([
                    'usage_type' => $req->get_param('usage_type'),
                    'search'     => $req->get_param('search'),
                    'page'       => $req->get_param('page') ?: 1,
                    'per_page'   => $req->get_param('per_page') ?: 24,
                ]));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                $files = $req->get_file_params();
                if (empty($files['image'])) {
                    return jl_rest_respond(new WP_Error('no_file', 'Image file field "image" is required.', ['status' => 422]));
                }
                return jl_rest_respond(jl_upload_media_asset($files['image'], $req->get_params()), 201);
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/media/(?P<id>\d+)', [
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                $files = $req->get_file_params();
                if (!empty($files['image'])) {
                    return jl_rest_respond(jl_replace_media_asset((int) $req['id'], $files['image'], $req->get_params()));
                }
                return jl_rest_respond(jl_update_media_asset_meta((int) $req['id'], $req->get_json_params() ?: $req->get_params()));
            },
            'permission_callback' => $admin_perm,
        ],
        [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_delete_media_asset((int) $req['id']));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/categories/(?P<id>\d+)/products', [
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                $body = $req->get_json_params() ?: $req->get_params();
                return jl_rest_respond(jl_assign_products_to_category((int) $req['id'], $body['product_ids'] ?? []));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/sections/visibility', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function () {
                return rest_ensure_response(jl_get_section_visibility_settings());
            },
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::EDITABLE,
            'callback'            => function (WP_REST_Request $req) {
                return rest_ensure_response(jl_save_section_visibility_settings($req->get_json_params() ?: $req->get_params()));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 8. Buyback Rates (Public GET + Admin POST)
    register_rest_route($ns, '/buyback-rates', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function () {
                return rest_ensure_response([
                    'items'    => jl_get_active_buyback_rates(),
                    'usd_rate' => jl_get_usd_rate(),
                ]);
            },
            'permission_callback' => '__return_true',
        ],
        [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => function (WP_REST_Request $req) {
                return jl_rest_respond(jl_upsert_buyback_rate($req->get_json_params() ?: $req->get_params()), 201);
            },
            'permission_callback' => $admin_perm,
        ],
    ]);

    // 9. Customers & Dashboard KPIs (Admin)
    register_rest_route($ns, '/users', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function (WP_REST_Request $req) {
                return rest_ensure_response(jl_query_customers([
                    'search'   => $req->get_param('search'),
                    'page'     => $req->get_param('page') ?: 1,
                    'per_page' => $req->get_param('per_page') ?: 20,
                ]));
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
    register_rest_route($ns, '/dashboard/stats', [
        [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => function () {
                return rest_ensure_response(jl_get_dashboard_stats());
            },
            'permission_callback' => $admin_perm,
        ],
    ]);
}

function jl_rest_respond($result, $success_status = 200) {
    if (is_wp_error($result)) {
        $data   = $result->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 400;
        return new WP_REST_Response([
            'ok'      => false,
            'code'    => $result->get_error_code(),
            'message' => $result->get_error_message(),
            'errors'  => is_array($data) && isset($data['errors']) ? $data['errors'] : null,
        ], $status);
    }
    return new WP_REST_Response(['ok' => true, 'data' => $result], $success_status);
}

function jl_rest_csv_param($val) {
    if (is_array($val)) {
        return array_filter(array_map('trim', $val));
    }
    if (!is_string($val) || trim($val) === '') {
        return [];
    }
    return array_filter(array_map('trim', explode(',', $val)));
}

function jl_rest_list_products(WP_REST_Request $req) {
    return rest_ensure_response(jl_query_products([
        'category'  => $req->get_param('category'),
        'proba'     => jl_rest_csv_param($req->get_param('proba')),
        'metal'     => jl_rest_csv_param($req->get_param('metal')),
        'stone'     => jl_rest_csv_param($req->get_param('stone')),
        'paving'    => jl_rest_csv_param($req->get_param('paving')),
        'gender'    => jl_rest_csv_param($req->get_param('gender')),
        'style'     => $req->get_param('style'),
        'stock'     => jl_rest_csv_param($req->get_param('stock')),
        'min_price' => $req->get_param('min_price'),
        'max_price' => $req->get_param('max_price'),
        'search'    => $req->get_param('search'),
        'sort'      => $req->get_param('sort') ?: 'recommended',
        'page'      => $req->get_param('page') ?: 1,
        'per_page'  => $req->get_param('per_page') ?: 12,
    ]));
}

function jl_rest_get_product(WP_REST_Request $req) {
    $row = jl_get_product_meta_row((int) $req['id']);
    if (!$row) {
        return new WP_REST_Response(['ok' => false, 'message' => 'Product not found.'], 404);
    }
    return rest_ensure_response(['ok' => true, 'data' => jl_format_product_dto($row)]);
}

function jl_rest_create_product(WP_REST_Request $req) {
    return jl_rest_respond(jl_save_product_record($req->get_json_params() ?: $req->get_params(), 0), 201);
}

function jl_rest_update_product(WP_REST_Request $req) {
    return jl_rest_respond(jl_save_product_record($req->get_json_params() ?: $req->get_params(), (int) $req['id']));
}

function jl_rest_delete_product(WP_REST_Request $req) {
    return jl_rest_respond(jl_delete_product_record((int) $req['id']));
}

function jl_rest_wishlist_get() {
    $owner = jl_resolve_wishlist_owner(false);
    $items = jl_wishlist_get_items($owner['user_id'], $owner['session_token']);
    return rest_ensure_response(['ok' => true, 'items' => $items, 'count' => count($items)]);
}

function jl_rest_wishlist_add(WP_REST_Request $req) {
    $body  = $req->get_json_params() ?: $req->get_params();
    $owner = jl_resolve_wishlist_owner(true);

    // Support batch sync from legacy localStorage (product_ids array)
    if (!empty($body['product_ids']) && is_array($body['product_ids'])) {
        foreach ($body['product_ids'] as $pid) {
            jl_wishlist_add((int) $pid, $owner['user_id'], $owner['session_token']);
        }
        $items = jl_wishlist_get_items($owner['user_id'], $owner['session_token']);
        return rest_ensure_response(['ok' => true, 'items' => $items, 'count' => count($items)]);
    }

    $pid = (int) ($body['product_id'] ?? 0);
    $res = jl_wishlist_add($pid, $owner['user_id'], $owner['session_token']);
    if (is_wp_error($res)) {
        return jl_rest_respond($res);
    }
    return rest_ensure_response(['ok' => true, 'items' => $res, 'count' => count($res)]);
}

function jl_rest_wishlist_remove(WP_REST_Request $req) {
    $owner = jl_resolve_wishlist_owner(false);
    $items = jl_wishlist_remove((int) $req['product_id'], $owner['user_id'], $owner['session_token']);
    return rest_ensure_response(['ok' => true, 'items' => $items, 'count' => count($items)]);
}

function jl_rest_wishlist_clear() {
    $owner = jl_resolve_wishlist_owner(false);
    jl_wishlist_clear($owner['user_id'], $owner['session_token']);
    return rest_ensure_response(['ok' => true, 'items' => [], 'count' => 0]);
}
