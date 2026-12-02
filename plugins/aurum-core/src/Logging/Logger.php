<?php
/**
 * Structured Operational Logger stored in wp_jl_audit_logs with automatic secret redaction.
 */

namespace Aurum\Core\Logging;

use Aurum\Core\Database\Migrator;

if (!defined('ABSPATH')) {
    exit;
}

final class Logger {
    private const REDACTED_KEYS = [
        'password', 'user_pass', 'pass', 'token', 'secret', 'api_key',
        'tg_token', 'jl_tg_token', 'authorization', 'cookie', 'session_token',
        'card_number', 'cvv', 'payment_secret', 'webhook_secret',
        'test_secret_key', 'secret_key', 'test_webhook_secret', 'stripe_secret_key',
    ];

    public static function log(string $action, string $message, array $context = [], string $level = 'info', string $entity_type = '', int $entity_id = 0): int {
        global $wpdb;

        $allowed_levels = ['info', 'warning', 'error', 'security'];
        if (!in_array($level, $allowed_levels, true)) {
            $level = 'info';
        }

        $safe_ctx = self::redact($context);
        $table    = Migrator::instance()->table('audit_logs');

        $ok = @$wpdb->insert($table, [
            'level'         => $level,
            'action'        => sanitize_key($action),
            'entity_type'   => sanitize_key($entity_type),
            'entity_id'     => max(0, $entity_id),
            'actor_user_id' => function_exists('get_current_user_id') ? (int) get_current_user_id() : 0,
            'message'       => substr(sanitize_text_field($message), 0, 500),
            'context_json'  => !empty($safe_ctx) ? wp_json_encode($safe_ctx) : '',
            'created_at'    => current_time('mysql'),
        ], ['%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s']);

        if ($level === 'error' || $level === 'security') {
            error_log(sprintf('[AURUM:%s] %s — %s', strtoupper($level), $action, $message));
        }

        return $ok ? (int) $wpdb->insert_id : 0;
    }

    public static function info(string $action, string $message, array $context = [], string $entity_type = '', int $entity_id = 0): int {
        return self::log($action, $message, $context, 'info', $entity_type, $entity_id);
    }

    public static function warning(string $action, string $message, array $context = [], string $entity_type = '', int $entity_id = 0): int {
        return self::log($action, $message, $context, 'warning', $entity_type, $entity_id);
    }

    public static function error(string $action, string $message, array $context = [], string $entity_type = '', int $entity_id = 0): int {
        return self::log($action, $message, $context, 'error', $entity_type, $entity_id);
    }

    public static function security(string $action, string $message, array $context = [], string $entity_type = '', int $entity_id = 0): int {
        return self::log($action, $message, $context, 'security', $entity_type, $entity_id);
    }

    /**
     * Paginated, searchable, filterable operational log query.
     */
    public static function query(array $args = []): array {
        global $wpdb;
        $table    = Migrator::instance()->table('audit_logs');
        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(100, max(1, (int) ($args['per_page'] ?? 25)));
        $offset   = ($page - 1) * $per_page;

        $where  = ['1=1'];
        $params = [];

        if (!empty($args['level'])) {
            $where[]  = 'level = %s';
            $params[] = sanitize_key($args['level']);
        }
        if (!empty($args['action'])) {
            $where[]  = 'action = %s';
            $params[] = sanitize_key($args['action']);
        }
        if (!empty($args['entity_type'])) {
            $where[]  = 'entity_type = %s';
            $params[] = sanitize_key($args['entity_type']);
        }
        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like(sanitize_text_field($args['search'])) . '%';
            $where[] = '(action LIKE %s OR message LIKE %s OR entity_type LIKE %s)';
            array_push($params, $like, $like, $like);
        }

        $where_sql = implode(' AND ', $where);
        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
        $total     = !empty($params) ? (int) $wpdb->get_var($wpdb->prepare($count_sql, $params)) : (int) $wpdb->get_var($count_sql);

        $sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($params, [$per_page, $offset])), ARRAY_A);

        return [
            'items'       => is_array($rows) ? $rows : [],
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => (int) ceil($total / $per_page),
        ];
    }

    public static function redact(array $data): array {
        $out = [];
        foreach ($data as $k => $v) {
            $low = strtolower((string) $k);
            $is_secret = false;
            foreach (self::REDACTED_KEYS as $bad) {
                if (strpos($low, $bad) !== false) {
                    $is_secret = true;
                    break;
                }
            }
            if ($is_secret) {
                $out[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
