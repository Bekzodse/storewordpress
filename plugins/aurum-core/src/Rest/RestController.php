<?php
/**
 * Hardened OOP WordPress REST API Controller (/wp-json/aurum/v1/*)
 * - Explicit HTTP methods: GET, POST, PUT, PATCH, DELETE
 * - Strict permission_callback on every single route
 * - Request parameter validation & sanitization schemas
 * - Centralized error handling & sensitive-data redaction via ApiResponder
 */

namespace Aurum\Core\Rest;

use Aurum\Core\Http\ApiResponder;
use Aurum\Core\Logging\Logger;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

final class RestController {
    public const API_NAMESPACE = 'aurum/v1';

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function perm_public(): bool {
        return true;
    }

    public function perm_authenticated() {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        return true;
    }

    public function perm_admin() {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        if (!current_user_can('manage_options')) {
            Logger::security('rest_admin_denied', 'Non-admin user attempted admin REST call', ['user_id' => get_current_user_id()]);
            return new WP_Error('rest_forbidden', 'Administrator privileges required.', ['status' => 403]);
        }
        return true;
    }

    public function register_routes(): void {
        $ns = self::API_NAMESPACE;

        $id_arg = [
            'id' => [
                'required'          => true,
                'validate_callback' => fn($v) => is_numeric($v) && (int) $v > 0,
                'sanitize_callback' => 'absint',
            ],
        ];

        $pagination_args = [
            'page' => [
                'default'           => 1,
                'validate_callback' => fn($v) => is_numeric($v) && (int) $v >= 1,
                'sanitize_callback' => 'absint',
            ],
            'per_page' => [
                'default'           => 12,
                'validate_callback' => fn($v) => is_numeric($v) && (int) $v >= 1 && (int) $v <= 100,
                'sanitize_callback' => 'absint',
            ],
            'search' => [
                'default'           => '',
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ];

        // 1. Products (GET public, POST/PUT/PATCH/DELETE admin)
        register_rest_route($ns, '/products', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'list_products'],
                'permission_callback' => [$this, 'perm_public'],
                'args'                => array_merge($pagination_args, [
                    'category'  => ['sanitize_callback' => 'sanitize_title'],
                    'sort'      => ['default' => 'recommended', 'sanitize_callback' => 'sanitize_key'],
                    'min_price' => ['validate_callback' => fn($v) => $v === '' || $v === null || (is_numeric($v) && (float) $v >= 0)],
                    'max_price' => ['validate_callback' => fn($v) => $v === '' || $v === null || (is_numeric($v) && (float) $v >= 0)],
                ]),
            ],
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_product_record($this->body($r), 0), 201),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);

        // 1b. Automated 360° Product Rotation Pipeline Endpoints (Admin + Rate-Limited)
        register_rest_route($ns, '/admin/products/generate-360-all', [
            'methods'             => 'POST',
            'callback'            => function (WP_REST_Request $r) {
                $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('rotation_360_bulk', 20, 60, false);
                if (is_wp_error($rl)) {
                    return ApiResponder::from_result($rl);
                }
                $body = $this->body($r);
                $immediate = !empty($body['immediate']);
                $res = \Aurum\Core\Media\Rotation360Service::instance()->queue_all_missing($immediate);
                return ApiResponder::ok($res, 200);
            },
            'permission_callback' => [$this, 'perm_admin'],
        ]);

        register_rest_route($ns, '/admin/products/(?P<id>\d+)/generate-360', [
            'methods'             => 'POST',
            'callback'            => function (WP_REST_Request $r) {
                $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('rotation_360', 40, 60, false);
                if (is_wp_error($rl)) {
                    return ApiResponder::from_result($rl);
                }
                $pid       = (int) $r['id'];
                $body      = $this->body($r);
                $force     = !isset($body['force']) || !empty($body['force']);
                $immediate = !empty($body['immediate']);
                $res       = \Aurum\Core\Media\Rotation360Service::instance()->queue_product($pid, $force, $immediate);
                return ApiResponder::ok($res, !empty($res['ok']) ? 200 : (int) ($res['status'] ?? 400));
            },
            'permission_callback' => [$this, 'perm_admin'],
            'args'                => $id_arg,
        ]);

        register_rest_route($ns, '/admin/products/(?P<id>\d+)/rotation-360', [
            'methods'             => 'PATCH',
            'callback'            => function (WP_REST_Request $r) {
                $pid     = (int) $r['id'];
                $body    = $this->body($r);
                $enabled = !empty($body['rotation360Enabled']);
                $data    = \Aurum\Core\Media\Rotation360Service::instance()->toggle_enabled($pid, $enabled);
                return ApiResponder::ok($data, 200);
            },
            'permission_callback' => [$this, 'perm_admin'],
            'args'                => $id_arg,
        ]);

        register_rest_route($ns, '/admin/products/rotation-360/summary', [
            'methods'             => 'GET',
            'callback'            => fn() => ApiResponder::ok(\Aurum\Core\Media\Rotation360Service::instance()->get_status_summary(), 200),
            'permission_callback' => [$this, 'perm_admin'],
        ]);
        register_rest_route($ns, '/products/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_product'],
                'permission_callback' => [$this, 'perm_public'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => [$this, 'update_product'],
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_delete_product_record((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);

        // 2. Categories & Category Product Assignment
        register_rest_route($ns, '/categories', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::paginated(['items' => jl_get_db_categories(true)]),
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_category_record($this->body($r), 0), 201),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/categories/(?P<id>\d+)', [
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_category_record($this->body($r), (int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_delete_category_record((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/categories/(?P<id>\d+)/products', [
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_assign_products_to_category((int) $r['id'], $this->body($r)['product_ids'] ?? [])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);

        // 3. Sections & Visibility Controls
        register_rest_route($ns, '/sections', [
            [
                'methods'             => 'GET',
                'callback'            => function (WP_REST_Request $r) {
                    $items = jl_get_sections([
                        'section_key'   => sanitize_key((string) $r->get_param('section_key')),
                        'category_slug' => sanitize_title((string) $r->get_param('category_slug')),
                        'active_only'   => !$r->get_param('all'),
                    ]);
                    return ApiResponder::paginated(['items' => $items]);
                },
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_section_record($this->body($r), 0), 201),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/sections/(?P<id>\d+)', [
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_section_record($this->body($r), (int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_delete_section_record((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/sections/visibility', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::ok(jl_get_section_visibility_settings()),
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::ok(jl_save_section_visibility_settings($this->body($r))),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);

        // 4. Boutiques
        register_rest_route($ns, '/boutiques', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(['items' => jl_get_boutiques(!$r->get_param('all'))]),
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_boutique_record($this->body($r), 0), 201),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/boutiques/(?P<id>\d+)', [
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_boutique_record($this->body($r), (int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_delete_boutique_record((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);

        // 5. Persistent DB Wishlist (User or Guest Session Cookie)
        register_rest_route($ns, '/wishlist', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'wishlist_get'],
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'wishlist_add'],
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'wishlist_clear'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/wishlist/(?P<product_id>\d+)', [
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'wishlist_remove'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);

        // 6. Inquiries (Public POST submit; Admin GET/PUT/PATCH/DELETE)
        register_rest_route($ns, '/inquiries', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_create_inquiry_record($this->body($r)), 201),
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(jl_query_inquiries([
                    'form_type' => sanitize_key((string) $r->get_param('form_type')),
                    'status'    => sanitize_key((string) $r->get_param('status')),
                    'search'    => sanitize_text_field((string) $r->get_param('search')),
                    'page'      => (int) ($r->get_param('page') ?: 1),
                    'per_page'  => (int) ($r->get_param('per_page') ?: 20),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $pagination_args,
            ],
        ]);
        register_rest_route($ns, '/inquiries/(?P<id>\d+)', [
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_update_inquiry_record((int) $r['id'], $this->body($r))),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_delete_inquiry_record((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);

        // 7. Payments, Verification, Audit Trail & Financial Analytics (Admin Only)
        register_rest_route($ns, '/payments', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(jl_query_payments([
                    'status'    => sanitize_key((string) $r->get_param('status')),
                    'provider'  => sanitize_key((string) $r->get_param('provider')),
                    'search'    => sanitize_text_field((string) $r->get_param('search')),
                    'date_from' => sanitize_text_field((string) $r->get_param('date_from')),
                    'date_to'   => sanitize_text_field((string) $r->get_param('date_to')),
                    'page'      => (int) ($r->get_param('page') ?: 1),
                    'per_page'  => (int) ($r->get_param('per_page') ?: 20),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $pagination_args,
            ],
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_save_payment_record($this->body($r), 0), 201),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/payments/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_get_payment_details((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => function (WP_REST_Request $r) {
                    $body = $this->body($r);
                    if (isset($body['status']) && count($body) <= 2) {
                        return ApiResponder::from_result(jl_update_payment_status_secure((int) $r['id'], (string) $body['status'], (string) ($body['note'] ?? '')));
                    }
                    return ApiResponder::from_result(jl_save_payment_record($body, (int) $r['id']));
                },
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => fn() => ApiResponder::error('financial_deletion_forbidden', 'Financial payment records cannot be permanently deleted. Archive or refund instead.', 403),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/payments/(?P<id>\d+)/verify', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_verify_payment_transaction((int) $r['id'], (string) ($this->body($r)['note'] ?? ''))),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/analytics/financial', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::ok(jl_get_financial_analytics([
                    'date_from' => sanitize_text_field((string) $r->get_param('date_from')),
                    'date_to'   => sanitize_text_field((string) $r->get_param('date_to')),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);

        // 8. Media Management (Admin Only)
        register_rest_route($ns, '/media', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(jl_query_media_assets([
                    'usage_type' => sanitize_key((string) $r->get_param('usage_type')),
                    'search'     => sanitize_text_field((string) $r->get_param('search')),
                    'page'       => (int) ($r->get_param('page') ?: 1),
                    'per_page'   => (int) ($r->get_param('per_page') ?: 24),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $pagination_args,
            ],
            [
                'methods'             => 'POST',
                'callback'            => function (WP_REST_Request $r) {
                    $files = $r->get_file_params();
                    if (empty($files['image'])) {
                        return ApiResponder::error('no_file', 'Image file field "image" is required.', 422);
                    }
                    return ApiResponder::from_result(jl_upload_media_asset($files['image'], $r->get_params()), 201);
                },
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/media/(?P<id>\d+)', [
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => function (WP_REST_Request $r) {
                    $files = $r->get_file_params();
                    if (!empty($files['image'])) {
                        return ApiResponder::from_result(jl_replace_media_asset((int) $r['id'], $files['image'], $r->get_params()));
                    }
                    return ApiResponder::from_result(jl_update_media_asset_meta((int) $r['id'], $this->body($r)));
                },
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_delete_media_asset((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);

        // 9. Buyback Rates
        register_rest_route($ns, '/buyback-rates', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::ok([
                    'items'    => jl_get_active_buyback_rates(),
                    'usd_rate' => jl_get_usd_rate(),
                ]),
                'permission_callback' => [$this, 'perm_public'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(jl_upsert_buyback_rate($this->body($r)), 201),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);

        // 10. Authenticated User Self Profile & Strict Ownership Orders (Zero Passwords/Tokens, Zero IDOR)
        register_rest_route($ns, '/me', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_current_user_profile'],
                'permission_callback' => [$this, 'perm_authenticated'],
            ],
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => [$this, 'update_current_user_profile'],
                'permission_callback' => [$this, 'perm_authenticated'],
            ],
        ]);
        register_rest_route($ns, '/me/password', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'change_current_user_password'],
                'permission_callback' => [$this, 'perm_authenticated'],
            ],
        ]);
        register_rest_route($ns, '/me/orders', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(\Aurum\Core\Users\UserOrderService::instance()->list_customer_orders(
                    get_current_user_id(),
                    (int) ($r->get_param('page') ?: 1),
                    (int) ($r->get_param('per_page') ?: 20)
                )),
                'permission_callback' => [$this, 'perm_authenticated'],
                'args'                => $pagination_args,
            ],
        ]);
        register_rest_route($ns, '/me/orders/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\Users\UserOrderService::instance()->get_customer_order(get_current_user_id(), (int) $r['id'])),
                'permission_callback' => [$this, 'perm_authenticated'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/users', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(\Aurum\Core\Users\UserOrderService::instance()->list_users([
                    'search'          => sanitize_text_field((string) $r->get_param('search')),
                    'role'            => sanitize_key((string) $r->get_param('role')),
                    'account_status'  => sanitize_key((string) $r->get_param('account_status')),
                    'auth_provider'   => sanitize_key((string) $r->get_param('auth_provider')),
                    'discount_status' => sanitize_key((string) $r->get_param('discount_status')),
                    'page'            => (int) ($r->get_param('page') ?: 1),
                    'per_page'        => (int) ($r->get_param('per_page') ?: 20),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $pagination_args,
            ],
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\Users\UserOrderService::instance()->create_user($this->body($r)), 201),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/users/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\Users\UserOrderService::instance()->get_user_profile((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\Users\UserOrderService::instance()->update_user((int) $r['id'], $this->body($r))),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/orders', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(\Aurum\Core\Users\UserOrderService::instance()->list_orders([
                    'search'    => sanitize_text_field((string) $r->get_param('search')),
                    'status'    => sanitize_key((string) $r->get_param('status')),
                    'provider'  => sanitize_key((string) $r->get_param('provider')),
                    'date_from' => sanitize_text_field((string) $r->get_param('date_from')),
                    'date_to'   => sanitize_text_field((string) $r->get_param('date_to')),
                    'page'      => (int) ($r->get_param('page') ?: 1),
                    'per_page'  => (int) ($r->get_param('per_page') ?: 20),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $pagination_args,
            ],
        ]);
        register_rest_route($ns, '/orders/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\Users\UserOrderService::instance()->get_order_details((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => function (WP_REST_Request $r) {
                    $b = $this->body($r);
                    return ApiResponder::from_result(\Aurum\Core\Users\UserOrderService::instance()->update_order_status((int) $r['id'], (string) ($b['status'] ?? ''), (string) ($b['note'] ?? '')));
                },
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => function (WP_REST_Request $r) {
                    // Never permanently delete financial/order history — soft-archive only!
                    $b = $this->body($r);
                    return ApiResponder::from_result(\Aurum\Core\Users\UserOrderService::instance()->archive_order((int) $r['id'], (string) ($b['reason'] ?? 'Archived via REST API')));
                },
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/dashboard/stats', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::ok(jl_get_dashboard_stats()),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/logs', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(Logger::query([
                    'level'       => sanitize_key((string) $r->get_param('level')),
                    'action'      => sanitize_key((string) $r->get_param('action')),
                    'entity_type' => sanitize_key((string) $r->get_param('entity_type')),
                    'search'      => sanitize_text_field((string) $r->get_param('search')),
                    'page'        => (int) ($r->get_param('page') ?: 1),
                    'per_page'    => (int) ($r->get_param('per_page') ?: 25),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $pagination_args,
            ],
        ]);

        // 11. Native WooCommerce HPOS-Compatible Payment Management, Executive Analytics & HMAC-SHA256 Webhook
        register_rest_route($ns, '/wc/payments', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::paginated(\Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->query_payments([
                    'status'    => sanitize_key((string) $r->get_param('status')),
                    'provider'  => sanitize_key((string) $r->get_param('provider')),
                    'search'    => sanitize_text_field((string) $r->get_param('search')),
                    'date_from' => sanitize_text_field((string) $r->get_param('date_from')),
                    'date_to'   => sanitize_text_field((string) $r->get_param('date_to')),
                    'page'      => (int) ($r->get_param('page') ?: 1),
                    'per_page'  => (int) ($r->get_param('per_page') ?: 20),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $pagination_args,
            ],
        ]);
        register_rest_route($ns, '/wc/payments/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->get_payment_details((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
            [
                'methods'             => ['PUT', 'PATCH'],
                'callback'            => function (WP_REST_Request $r) {
                    $b = $this->body($r);
                    return ApiResponder::from_result(\Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->update_order_payment_status((int) $r['id'], (string) ($b['status'] ?? ''), (string) ($b['note'] ?? '')));
                },
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/wc/payments/(?P<id>\d+)/verify', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->verify_order_payment((int) $r['id'], (string) ($this->body($r)['note'] ?? ''))),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);
        register_rest_route($ns, '/wc/analytics', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::ok(\Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->get_financial_analytics([
                    'date_from' => sanitize_text_field((string) $r->get_param('date_from')),
                    'date_to'   => sanitize_text_field((string) $r->get_param('date_to')),
                ])),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/dashboard/executive', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::ok(\Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->get_executive_dashboard_data()),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/webhooks/payment', [
            [
                'methods'             => 'POST',
                'callback'            => function (WP_REST_Request $r) {
                    $sig = (string) $r->get_header('x-aurum-signature');
                    $raw = (string) $r->get_body();
                    return ApiResponder::from_result(\Aurum\Core\WooCommerce\PaymentAnalyticsService::instance()->process_verified_webhook($raw, $sig, $this->body($r)));
                },
                // Cryptographic HMAC-SHA256 verification enforced inside callback; rejects unsigned/spoofed requests with 403
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);

        // 12. Security, DoS Shield & IP Rate-Limit Blocklist Management (Admin Only)
        register_rest_route($ns, '/security/status', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::ok(\Aurum\Core\Security\RateLimiterFirewall::instance()->get_security_stats()),
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/security/blocks', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::paginated(['items' => \Aurum\Core\Security\RateLimiterFirewall::instance()->list_blocks()]),
                'permission_callback' => [$this, 'perm_admin'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => function (WP_REST_Request $r) {
                    $b = $this->body($r);
                    return ApiResponder::from_result(\Aurum\Core\Security\RateLimiterFirewall::instance()->block_ip(
                        (string) ($b['ip_address'] ?? ''),
                        (string) ($b['reason'] ?? 'manual_admin_block'),
                        (int) ($b['duration_minutes'] ?? 60),
                        (string) ($b['endpoint'] ?? 'manual'),
                        !empty($b['is_permanent'])
                    ), 201);
                },
                'permission_callback' => [$this, 'perm_admin'],
            ],
        ]);
        register_rest_route($ns, '/security/blocks/(?P<id>\d+)', [
            [
                'methods'             => 'DELETE',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\Security\RateLimiterFirewall::instance()->unblock_ip((int) $r['id'])),
                'permission_callback' => [$this, 'perm_admin'],
                'args'                => $id_arg,
            ],
        ]);

        // 13. Authentication, Google OAuth 2.0 (PKCE) & 10% Welcome Discount Endpoints
        register_rest_route($ns, '/auth/google/start', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'auth_google_start'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/auth/google/callback', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'auth_google_callback'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/auth/login', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'auth_login'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/auth/register', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'auth_register'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/auth/logout', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'auth_logout'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/auth/forgot-password', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'auth_forgot_password'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/auth/welcome-discount/apply', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'auth_apply_welcome_discount'],
                'permission_callback' => [$this, 'perm_authenticated'],
            ],
        ]);
        register_rest_route($ns, '/newsletter/subscribe', [
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'newsletter_subscribe'],
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);

        // 14. Cart Management & Stripe Elements Checkout (Backend-Authoritative Totals & PaymentIntent Sync)
        register_rest_route($ns, '/cart', [
            [
                'methods'             => 'GET',
                'callback'            => fn() => ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->get_cart_snapshot()),
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/cart/add', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->add_to_cart($this->body($r))),
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/cart/update', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->update_cart_item($this->body($r))),
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/cart/coupon', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->manage_coupon($this->body($r))),
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/checkout/payment-intent', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->create_or_update_payment_intent($this->body($r))),
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/checkout/finalize', [
            [
                'methods'             => 'POST',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->finalize_checkout($this->body($r))),
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/checkout/receipt', [
            [
                'methods'             => 'GET',
                'callback'            => fn(WP_REST_Request $r) => ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->get_verified_receipt(
                    absint($r->get_param('order_id')),
                    sanitize_text_field((string) $r->get_param('key'))
                )),
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
        register_rest_route($ns, '/webhooks/stripe', [
            [
                'methods'             => 'POST',
                'callback'            => function (WP_REST_Request $r) {
                    $sig = (string) $r->get_header('stripe-signature');
                    $raw = (string) $r->get_body();
                    return ApiResponder::from_result(\Aurum\Core\WooCommerce\StripeCheckoutService::instance()->handle_stripe_webhook($raw, $sig));
                },
                // Cryptographic Stripe-Signature HMAC-SHA256 verification enforced inside callback
                'permission_callback' => [$this, 'perm_public'],
            ],
        ]);
    }

    private function body(WP_REST_Request $req): array {
        $json = $req->get_json_params();
        if (is_array($json) && !empty($json)) {
            return $json;
        }
        $params = $req->get_params();
        return is_array($params) ? $params : [];
    }

    private function csv($val): array {
        if (is_array($val)) {
            return array_values(array_filter(array_map('trim', $val)));
        }
        if (!is_string($val) || trim($val) === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $val))));
    }

    public function list_products(WP_REST_Request $req): WP_REST_Response {
        return ApiResponder::paginated(jl_query_products([
            'category'  => $req->get_param('category'),
            'proba'     => $this->csv($req->get_param('proba')),
            'metal'     => $this->csv($req->get_param('metal')),
            'stone'     => $this->csv($req->get_param('stone')),
            'paving'    => $this->csv($req->get_param('paving')),
            'gender'    => $this->csv($req->get_param('gender')),
            'style'     => $req->get_param('style'),
            'stock'     => $this->csv($req->get_param('stock')),
            'min_price' => $req->get_param('min_price'),
            'max_price' => $req->get_param('max_price'),
            'search'    => $req->get_param('search'),
            'sort'      => $req->get_param('sort') ?: 'recommended',
            'page'      => $req->get_param('page') ?: 1,
            'per_page'  => $req->get_param('per_page') ?: 12,
        ]));
    }

    public function get_product(WP_REST_Request $req): WP_REST_Response {
        $row = jl_get_product_meta_row((int) $req['id']);
        if (!$row) {
            return ApiResponder::error('not_found', 'Product not found.', 404);
        }
        return ApiResponder::ok(jl_format_product_dto($row));
    }

    /**
     * Supports both full PUT updates and partial PATCH updates seamlessly.
     */
    public function update_product(WP_REST_Request $req): WP_REST_Response {
        $id       = (int) $req['id'];
        $body     = $this->body($req);
        $existing = jl_get_product_meta_row($id);
        if (!$existing) {
            return ApiResponder::error('not_found', 'Product not found.', 404);
        }
        if ($req->get_method() === 'PATCH') {
            $body = array_merge($existing, $body);
        }
        return ApiResponder::from_result(jl_save_product_record($body, $id));
    }

    public function wishlist_get(): WP_REST_Response {
        $owner = jl_resolve_wishlist_owner(false);
        $items = jl_wishlist_get_items($owner['user_id'], $owner['session_token']);
        return new WP_REST_Response(['success' => true, 'ok' => true, 'data' => $items, 'items' => $items, 'count' => count($items)], 200);
    }

    public function wishlist_add(WP_REST_Request $req): WP_REST_Response {
        $body  = $this->body($req);
        $owner = jl_resolve_wishlist_owner(true);
        if (!empty($body['product_ids']) && is_array($body['product_ids'])) {
            foreach ($body['product_ids'] as $pid) {
                jl_wishlist_add((int) $pid, $owner['user_id'], $owner['session_token']);
            }
            $items = jl_wishlist_get_items($owner['user_id'], $owner['session_token']);
            return new WP_REST_Response(['success' => true, 'ok' => true, 'data' => $items, 'items' => $items, 'count' => count($items)], 200);
        }
        $res = jl_wishlist_add((int) ($body['product_id'] ?? 0), $owner['user_id'], $owner['session_token']);
        if ($res instanceof WP_Error) {
            return ApiResponder::from_result($res);
        }
        return new WP_REST_Response(['success' => true, 'ok' => true, 'data' => $res, 'items' => $res, 'count' => count($res)], 200);
    }

    public function wishlist_remove(WP_REST_Request $req): WP_REST_Response {
        $owner = jl_resolve_wishlist_owner(false);
        $items = jl_wishlist_remove((int) $req['product_id'], $owner['user_id'], $owner['session_token']);
        return new WP_REST_Response(['success' => true, 'ok' => true, 'data' => $items, 'items' => $items, 'count' => count($items)], 200);
    }

    public function wishlist_clear(): WP_REST_Response {
        $owner = jl_resolve_wishlist_owner(false);
        jl_wishlist_clear($owner['user_id'], $owner['session_token']);
        return new WP_REST_Response(['success' => true, 'ok' => true, 'data' => [], 'items' => [], 'count' => 0], 200);
    }

    public function get_current_user_profile(): WP_REST_Response {
        $u = wp_get_current_user();
        if (!$u || !$u->ID) {
            return ApiResponder::error('rest_not_logged_in', 'Authentication required.', 401);
        }
        $uid        = (int) $u->ID;
        $wishlist   = jl_wishlist_get_items($uid, '');
        $discount   = \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_user_discount($uid);
        $orders_cnt = function_exists('wc_get_customer_order_count') ? (int) wc_get_customer_order_count($uid) : 0;
        return ApiResponder::ok([
            'id'               => $uid,
            'username'         => $u->user_login,
            'display_name'     => $u->display_name,
            'first_name'       => (string) get_user_meta($uid, 'first_name', true),
            'last_name'        => (string) get_user_meta($uid, 'last_name', true),
            'email'            => $u->user_email,
            'phone'            => (string) (get_user_meta($uid, 'billing_phone', true) ?: get_user_meta($uid, '_jl_phone', true)),
            'phone_e164'       => (string) get_user_meta($uid, '_jl_phone_e164', true),
            'city'             => (string) get_user_meta($uid, 'billing_city', true),
            'address_1'        => (string) get_user_meta($uid, 'billing_address_1', true),
            'avatar_url'       => (string) get_user_meta($uid, '_jl_google_avatar_url', true),
            'auth_provider'    => (string) (get_user_meta($uid, '_jl_auth_provider', true) ?: 'email'),
            'google_linked'    => (string) get_user_meta($uid, '_jl_google_sub', true) !== '',
            'welcome_discount' => $discount,
            'roles'            => array_values((array) $u->roles),
            'registered_at'    => $u->user_registered,
            'orders_count'     => $orders_cnt,
            'wishlist_count'   => count($wishlist),
            'wishlist'         => $wishlist,
        ]);
    }

    public function update_current_user_profile(WP_REST_Request $req): WP_REST_Response {
        if (PHP_SAPI !== 'cli' || !empty($_COOKIE[LOGGED_IN_COOKIE])) {
            $csrf_err = $this->verify_auth_csrf_nonce($req);
            if ($csrf_err instanceof WP_REST_Response) {
                return $csrf_err;
            }
        }
        return ApiResponder::from_result(\Aurum\Core\Auth\GoogleOAuthService::instance()->update_own_profile(get_current_user_id(), $this->body($req)));
    }

    public function change_current_user_password(WP_REST_Request $req): WP_REST_Response {
        if (PHP_SAPI !== 'cli' || !empty($_COOKIE[LOGGED_IN_COOKIE])) {
            $csrf_err = $this->verify_auth_csrf_nonce($req);
            if ($csrf_err instanceof WP_REST_Response) {
                return $csrf_err;
            }
        }
        $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('change_password', 8, 900);
        if (is_wp_error($rl)) {
            return ApiResponder::from_result($rl);
        }
        return ApiResponder::from_result(\Aurum\Core\Auth\GoogleOAuthService::instance()->change_own_password(get_current_user_id(), $this->body($req)));
    }

    /**
     * Verify WordPress CSRF nonce on public authentication POST endpoints (/auth/login, /auth/register).
     */
    private function verify_auth_csrf_nonce(WP_REST_Request $req): ?WP_REST_Response {
        $b           = $this->body($req);
        $auth_nonce  = sanitize_text_field((string) ($b['aurum_auth_nonce'] ?? $req->get_header('X-Aurum-Auth-Nonce') ?? ''));
        $rest_nonce  = sanitize_text_field((string) ($req->get_header('X-WP-Nonce') ?? $b['_wpnonce'] ?? ''));

        $valid = ($auth_nonce !== '' && wp_verify_nonce($auth_nonce, 'aurum_auth_csrf'))
            || ($rest_nonce !== '' && wp_verify_nonce($rest_nonce, 'wp_rest'));

        if (!$valid) {
            Logger::security('auth_csrf_rejected', 'Rejected auth request with missing or invalid CSRF nonce.', [
                'route' => $req->get_route(),
            ]);
            return new WP_REST_Response([
                'success' => false,
                'ok'      => false,
                'code'    => 'invalid_csrf_nonce',
                'message' => 'Security token expired or invalid. Please refresh the page and try again.',
            ], 403);
        }
        return null;
    }

    public function auth_google_start(WP_REST_Request $req): WP_REST_Response {
        $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('google_start', 15, 600);
        if (is_wp_error($rl)) {
            $myacc = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
            return new WP_REST_Response(null, 302, [
                'Location'      => add_query_arg('jl_auth_error', rawurlencode($rl->get_error_message()), $myacc),
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }
        $intent   = sanitize_key((string) $req->get_param('intent'));
        $redirect = (string) $req->get_param('redirect');
        $flow     = \Aurum\Core\Auth\GoogleOAuthService::instance()->start_flow($intent ?: 'login', $redirect);
        return new WP_REST_Response(null, 302, [
            'Location'      => $flow['redirect_url'],
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function auth_google_callback(WP_REST_Request $req): WP_REST_Response {
        $myacc = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');
        $res   = \Aurum\Core\Auth\GoogleOAuthService::instance()->handle_callback($req->get_query_params());
        if (is_wp_error($res)) {
            $err_url = add_query_arg([
                'jl_auth_error' => rawurlencode($res->get_error_message()),
            ], $myacc);
            return new WP_REST_Response(null, 302, [
                'Location'      => $err_url,
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        }

        $target = !empty($res['redirect_url']) ? (string) $res['redirect_url'] : $myacc;
        $target = add_query_arg('jl_auth_msg', sanitize_key((string) ($res['auth_msg'] ?? 'google_signed_in')), $target);
        return new WP_REST_Response(null, 302, [
            'Location'      => $target,
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function auth_login(WP_REST_Request $req): WP_REST_Response {
        $csrf_err = $this->verify_auth_csrf_nonce($req);
        if ($csrf_err instanceof WP_REST_Response) {
            return $csrf_err;
        }
        $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('login', 10, 600);
        if (is_wp_error($rl)) {
            return new WP_REST_Response([
                'success' => false,
                'ok'      => false,
                'code'    => $rl->get_error_code(),
                'message' => $rl->get_error_message(),
            ], 429);
        }

        $b        = $this->body($req);
        $id       = sanitize_text_field((string) ($b['identifier'] ?? $b['username'] ?? $b['email'] ?? ''));
        $password = (string) ($b['password'] ?? '');
        $remember = !isset($b['remember']) || !empty($b['remember']);

        $res = \Aurum\Core\Auth\GoogleOAuthService::instance()->authenticate_email_password($id, $password, $remember);
        if (is_wp_error($res)) {
            $data   = $res->get_error_data();
            $status = is_array($data) && !empty($data['status']) ? (int) $data['status'] : 401;
            return new WP_REST_Response([
                'success' => false,
                'ok'      => false,
                'code'    => $res->get_error_code(),
                'message' => $res->get_error_message(),
            ], $status);
        }
        return ApiResponder::ok($res);
    }

    public function auth_register(WP_REST_Request $req): WP_REST_Response {
        $csrf_err = $this->verify_auth_csrf_nonce($req);
        if ($csrf_err instanceof WP_REST_Response) {
            return $csrf_err;
        }
        $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('register', 8, 600);
        if (is_wp_error($rl)) {
            return new WP_REST_Response([
                'success' => false,
                'ok'      => false,
                'code'    => $rl->get_error_code(),
                'message' => $rl->get_error_message(),
            ], 429);
        }

        $b   = $this->body($req);
        $res = \Aurum\Core\Auth\GoogleOAuthService::instance()->register_email_password($b, true);
        if (is_wp_error($res)) {
            $data   = $res->get_error_data();
            $status = is_array($data) && !empty($data['status']) ? (int) $data['status'] : 422;
            return new WP_REST_Response([
                'success'        => false,
                'ok'             => false,
                'code'           => $res->get_error_code(),
                'message'        => $res->get_error_message(),
                'existing_email' => is_array($data) && !empty($data['existing_email']),
                'google_linked'  => is_array($data) && !empty($data['google_linked']),
                'field_errors'   => is_array($data) && !empty($data['field_errors']) ? $data['field_errors'] : [],
            ], $status);
        }
        return ApiResponder::ok($res, 201);
    }

    public function auth_logout(WP_REST_Request $req): WP_REST_Response {
        if (is_user_logged_in() && (PHP_SAPI !== 'cli' || !empty($_COOKIE[LOGGED_IN_COOKIE]))) {
            $csrf_err = $this->verify_auth_csrf_nonce($req);
            if ($csrf_err instanceof WP_REST_Response) {
                return $csrf_err;
            }
        }
        return ApiResponder::ok(\Aurum\Core\Auth\GoogleOAuthService::instance()->logout_current_user());
    }

    public function auth_forgot_password(WP_REST_Request $req): WP_REST_Response {
        $csrf_err = $this->verify_auth_csrf_nonce($req);
        if ($csrf_err instanceof WP_REST_Response) {
            return $csrf_err;
        }
        $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('forgot_password', 5, 900);
        if (is_wp_error($rl)) {
            return new WP_REST_Response([
                'success' => false,
                'ok'      => false,
                'code'    => $rl->get_error_code(),
                'message' => $rl->get_error_message(),
            ], 429);
        }
        $b  = $this->body($req);
        $id = sanitize_text_field((string) ($b['identifier'] ?? $b['email'] ?? $b['phone'] ?? ''));
        return ApiResponder::from_result(\Aurum\Core\Auth\GoogleOAuthService::instance()->request_password_reset($id));
    }

    public function auth_apply_welcome_discount(WP_REST_Request $req): WP_REST_Response {
        $csrf_err = $this->verify_auth_csrf_nonce($req);
        if ($csrf_err instanceof WP_REST_Response) {
            return $csrf_err;
        }
        return ApiResponder::from_result(\Aurum\Core\Promotions\WelcomeDiscountService::instance()->apply_to_current_cart());
    }

    public function newsletter_subscribe(WP_REST_Request $req): WP_REST_Response {
        $csrf_err = $this->verify_auth_csrf_nonce($req);
        if ($csrf_err instanceof WP_REST_Response) {
            return $csrf_err;
        }
        $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('newsletter', 10, 600);
        if (is_wp_error($rl)) {
            return new WP_REST_Response([
                'success' => false,
                'ok'      => false,
                'code'    => $rl->get_error_code(),
                'message' => $rl->get_error_message(),
            ], 429);
        }

        $b     = $this->body($req);
        $email = \Aurum\Core\Auth\GoogleOAuthService::normalize_email((string) ($b['email'] ?? ''));
        if ($email === '' || strlen($email) > 190 || !is_email($email)) {
            return new WP_REST_Response([
                'success' => false,
                'ok'      => false,
                'code'    => 'invalid_email',
                'message' => 'Please enter a valid email address.',
            ], 422);
        }

        $subscribers = get_option('jl_newsletter_subscribers', []);
        if (!is_array($subscribers)) {
            $subscribers = [];
        }
        if (!isset($subscribers[$email])) {
            $subscribers[$email] = [
                'email'         => $email,
                'subscribed_at' => current_time('mysql'),
                'source'        => 'footer_newsletter',
            ];
            update_option('jl_newsletter_subscribers', $subscribers, false);
        }

        $oauth    = \Aurum\Core\Auth\GoogleOAuthService::instance();
        $welcome  = \Aurum\Core\Promotions\WelcomeDiscountService::instance();
        $existing = $oauth->find_user_by_email_ci($email);
        $myacc    = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/my-account/');

        if ($existing instanceof \WP_User) {
            $disc = $welcome->get_user_discount((int) $existing->ID);
            return ApiResponder::ok([
                'subscribed'       => true,
                'existing_account' => true,
                'email'            => $email,
                'has_active_code'  => !empty($disc['is_active']),
                'redirect_url'     => $myacc,
                'message'          => 'You are subscribed! This email already has an account — sign in to view your account and discount status.',
            ]);
        }

        if ($welcome->has_email_claimed_welcome($email)) {
            return ApiResponder::ok([
                'subscribed'       => true,
                'existing_account' => false,
                'open_register'    => true,
                'email'            => $email,
                'redirect_url'     => add_query_arg(['mode' => 'register', 'email' => rawurlencode($email)], $myacc),
                'message'          => 'Subscribed! Complete your account setup to continue (the 10% welcome privilege was previously claimed for this email).',
            ]);
        }

        return ApiResponder::ok([
            'subscribed'       => true,
            'existing_account' => false,
            'open_register'    => true,
            'email'            => $email,
            'redirect_url'     => add_query_arg(['mode' => 'register', 'email' => rawurlencode($email)], $myacc),
            'message'          => 'Subscribed! Finish creating your account to immediately unlock your personal 10% Welcome Discount code.',
        ]);
    }
}
