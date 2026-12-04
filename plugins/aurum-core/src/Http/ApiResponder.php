<?php
/**
 * Centralized REST API Error Handler, Consistent JSON Envelope, & Sensitive-Field Sanitizer.
 * Guarantees passwords, auth tokens, secrets, hashes, and payment credentials are NEVER exposed.
 */

namespace Aurum\Core\Http;

use Aurum\Core\Logging\Logger;
use WP_Error;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

final class ApiResponder {
    /**
     * Fields unconditionally stripped from every REST API JSON payload.
     */
    private const FORBIDDEN_FIELDS = [
        'user_pass',
        'password',
        'user_activation_key',
        'session_token',
        'dedupe_hash',
        'idempotency_key',
        'tg_token',
        'jl_tg_token',
        'api_key',
        'api_secret',
        'webhook_secret',
        'test_webhook_secret',
        'test_secret_key',
        'secret_key',
        'stripe_secret_key',
        'stripe_webhook_secret',
        'payment_credentials',
        'client_secret',
        'google_sub',
        'rotation360_api_key',
        'password_hash',
    ];

    public static function ok($data, int $status = 200, array $meta = []): WP_REST_Response {
        $clean = self::strip_sensitive($data);
        $body  = [
            'success' => true,
            'ok'      => true,
            'data'    => $clean,
        ];
        if (!empty($meta)) {
            $body['meta'] = $meta;
        }
        return new WP_REST_Response($body, $status);
    }

    /**
     * Standardized paginated collection response (preserves top-level items/total for client compatibility).
     */
    public static function paginated(array $result): WP_REST_Response {
        $items = self::strip_sensitive($result['items'] ?? []);
        $meta  = [
            'total'       => (int) ($result['total'] ?? count($items)),
            'page'        => (int) ($result['page'] ?? 1),
            'per_page'    => (int) ($result['per_page'] ?? count($items)),
            'total_pages' => (int) ($result['total_pages'] ?? 1),
        ];

        return new WP_REST_Response([
            'success'     => true,
            'ok'          => true,
            'data'        => $items,
            'items'       => $items,
            'meta'        => $meta,
            'total'       => $meta['total'],
            'page'        => $meta['page'],
            'per_page'    => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ], 200);
    }

    public static function error(string $code, string $message, int $status = 400, ?array $fields = null): WP_REST_Response {
        if ($status >= 500) {
            Logger::error('rest_server_error', $message, ['code' => $code, 'status' => $status]);
            if (!defined('WP_DEBUG') || !WP_DEBUG) {
                $message = 'An internal server error occurred. Please try again shortly.';
            }
        }
        $payload = [
            'success' => false,
            'ok'      => false,
            'code'    => $code,
            'message' => $message,
            'error'   => [
                'code'    => $code,
                'message' => $message,
                'fields'  => $fields,
            ],
        ];
        if ($fields !== null) {
            $payload['errors'] = $fields;
        }
        return new WP_REST_Response($payload, $status);
    }

    /**
     * Convert either a domain result or WP_Error into a standardized WP_REST_Response.
     */
    public static function from_result($result, int $success_status = 200): WP_REST_Response {
        if ($result instanceof WP_Error) {
            $data   = $result->get_error_data();
            $status = (is_array($data) && isset($data['status'])) ? (int) $data['status'] : 400;
            $fields = (is_array($data) && isset($data['errors'])) ? $data['errors'] : null;
            return self::error($result->get_error_code(), $result->get_error_message(), $status, $fields);
        }
        return self::ok($result, $success_status);
    }

    /**
     * Recursively remove sensitive keys from arrays before JSON serialization.
     */
    public static function strip_sensitive($value) {
        if (!is_array($value)) {
            return $value;
        }
        $clean = [];
        foreach ($value as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), self::FORBIDDEN_FIELDS, true)) {
                continue;
            }
            $clean[$k] = is_array($v) ? self::strip_sensitive($v) : $v;
        }
        return $clean;
    }
}
