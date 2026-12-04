<?php
/**
 * Modular 360° Product Rotation Generator Service.
 *
 * Supports swappable AI image-to-360/video providers via environment variables or WP options:
 *   - ROTATION_API_PROVIDER: demo | replicate | luma | kling | tripo3d
 *   - ROTATION_API_KEY: provider API token
 *
 * Includes a built-in demo/fallback mode when no API key is set so the full
 * pipeline, status transitions (IDLE -> QUEUED -> PROCESSING -> READY / FAILED),
 * storage, and storefront/admin UI work end-to-end without crashing.
 */

namespace Aurum\Core\Media;

use Aurum\Core\Logging\Logger;

if (!defined('ABSPATH')) {
    exit;
}

final class Rotation360Service {
    public const STATUS_IDLE       = 'IDLE';
    public const STATUS_QUEUED     = 'QUEUED';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_READY      = 'READY';
    public const STATUS_FAILED     = 'FAILED';

    public const CRON_HOOK         = 'aurum_process_360_rotation';
    public const LOCK_TTL          = 180; // seconds

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function register_hooks(): void {
        add_action(self::CRON_HOOK, [$this, 'process_job'], 10, 1);
    }

    /**
     * Resolve active provider name from env or WP options.
     */
    public function get_provider(): string {
        $val = class_exists('\Aurum\Core\Security\SecurityGuard')
            ? \Aurum\Core\Security\SecurityGuard::get_secret('ROTATION_API_PROVIDER', 'jl_rotation360_provider', 'demo')
            : (getenv('ROTATION_API_PROVIDER') ?: get_option('jl_rotation360_provider', 'demo'));
        return strtolower(trim((string) $val)) ?: 'demo';
    }

    /**
     * Resolve API key from wp-config constant, env, or WP option.
     */
    public function get_api_key(): string {
        $val = class_exists('\Aurum\Core\Security\SecurityGuard')
            ? \Aurum\Core\Security\SecurityGuard::get_secret('ROTATION_API_KEY', 'jl_rotation360_api_key', '')
            : (getenv('ROTATION_API_KEY') ?: get_option('jl_rotation360_api_key', ''));
        return trim((string) $val);
    }

    public function is_demo_mode(): bool {
        $provider = $this->get_provider();
        $key      = $this->get_api_key();
        return $provider === 'demo' || $key === '';
    }

    /**
     * Read 360° state for a product from wp_jl_product_meta (with postmeta fallback).
     */
    public function get_product_360_data(int $product_id): array {
        global $wpdb;
        $table = function_exists('jl_db_table') ? jl_db_table('product_meta') : ($wpdb->prefix . 'jl_product_meta');
        $row   = $wpdb->get_row($wpdb->prepare(
            "SELECT rotation360_url, rotation360_status, rotation360_error, rotation360_enabled, rotation360_updated_at FROM {$table} WHERE product_id = %d LIMIT 1",
            $product_id
        ), ARRAY_A);

        if (is_array($row)) {
            return [
                'product_id'         => $product_id,
                'rotation360Url'     => (string) ($row['rotation360_url'] ?? ''),
                'rotation360Status'  => (string) ($row['rotation360_status'] ?: self::STATUS_IDLE),
                'rotation360Error'   => $row['rotation360_error'] !== null && $row['rotation360_error'] !== '' ? (string) $row['rotation360_error'] : null,
                'rotation360Enabled' => isset($row['rotation360_enabled']) ? (bool) ((int) $row['rotation360_enabled']) : true,
                'updatedAt'          => $row['rotation360_updated_at'] ?? null,
            ];
        }

        return [
            'product_id'         => $product_id,
            'rotation360Url'     => (string) get_post_meta($product_id, '_jl_rotation360_url', true),
            'rotation360Status'  => (string) (get_post_meta($product_id, '_jl_rotation360_status', true) ?: self::STATUS_IDLE),
            'rotation360Error'   => get_post_meta($product_id, '_jl_rotation360_error', true) ?: null,
            'rotation360Enabled' => get_post_meta($product_id, '_jl_rotation360_enabled', true) !== '0',
            'updatedAt'          => get_post_meta($product_id, '_jl_rotation360_updated_at', true) ?: null,
        ];
    }

    /**
     * Persist 360° fields to both wp_jl_product_meta and postmeta.
     */
    public function update_product_360_fields(int $product_id, array $fields): void {
        global $wpdb;
        $table = function_exists('jl_db_table') ? jl_db_table('product_meta') : ($wpdb->prefix . 'jl_product_meta');
        $now   = current_time('mysql');

        $update  = ['rotation360_updated_at' => $now];
        $formats = ['%s'];

        if (array_key_exists('rotation360_url', $fields)) {
            $update['rotation360_url'] = (string) $fields['rotation360_url'];
            $formats[] = '%s';
            update_post_meta($product_id, '_jl_rotation360_url', $update['rotation360_url']);
        }
        if (array_key_exists('rotation360_status', $fields)) {
            $update['rotation360_status'] = (string) $fields['rotation360_status'];
            $formats[] = '%s';
            update_post_meta($product_id, '_jl_rotation360_status', $update['rotation360_status']);
        }
        if (array_key_exists('rotation360_error', $fields)) {
            $update['rotation360_error'] = $fields['rotation360_error'] !== null ? (string) $fields['rotation360_error'] : '';
            $formats[] = '%s';
            update_post_meta($product_id, '_jl_rotation360_error', $update['rotation360_error']);
        }
        if (array_key_exists('rotation360_enabled', $fields)) {
            $update['rotation360_enabled'] = $fields['rotation360_enabled'] ? 1 : 0;
            $formats[] = '%d';
            update_post_meta($product_id, '_jl_rotation360_enabled', $update['rotation360_enabled'] ? '1' : '0');
        }

        update_post_meta($product_id, '_jl_rotation360_updated_at', $now);

        $wpdb->update(
            $table,
            $update,
            ['product_id' => $product_id],
            $formats,
            ['%d']
        );
    }

    /**
     * Toggle storefront visibility for a product's 360° viewer.
     */
    public function toggle_enabled(int $product_id, bool $enabled): array {
        $this->update_product_360_fields($product_id, [
            'rotation360_enabled' => $enabled,
        ]);
        return $this->get_product_360_data($product_id);
    }

    /**
     * Queue a single product for asynchronous 360° generation (prevents duplicate concurrent jobs).
     */
    public function queue_product(int $product_id, bool $force = false, bool $run_immediately = false): array {
        if ($product_id <= 0 || get_post_type($product_id) !== 'product') {
            return ['ok' => false, 'error' => 'Product not found.', 'status' => 404];
        }

        $current = $this->get_product_360_data($product_id);
        $lock_key = 'aurum_360_lock_' . $product_id;

        if (!$force && (get_transient($lock_key) || in_array($current['rotation360Status'], [self::STATUS_QUEUED, self::STATUS_PROCESSING], true))) {
            return [
                'ok'      => true,
                'skipped' => true,
                'message' => 'A 360° generation job is already queued or processing for this product.',
                'data'    => $current,
            ];
        }

        $this->update_product_360_fields($product_id, [
            'rotation360_status' => self::STATUS_QUEUED,
            'rotation360_error'  => null,
        ]);

        if ($run_immediately) {
            return $this->process_job($product_id);
        }

        if (!wp_next_scheduled(self::CRON_HOOK, [$product_id])) {
            wp_schedule_single_event(time(), self::CRON_HOOK, [$product_id]);
        }
        if (function_exists('spawn_cron')) {
            @spawn_cron();
        }

        return [
            'ok'      => true,
            'queued'  => true,
            'message' => '360° generation queued.',
            'data'    => $this->get_product_360_data($product_id),
        ];
    }

    /**
     * Queue 360° generation for all existing products that do not yet have a READY 360° asset.
     */
    public function queue_all_missing(bool $process_demo_batch = false): array {
        global $wpdb;
        $table = function_exists('jl_db_table') ? jl_db_table('product_meta') : ($wpdb->prefix . 'jl_product_meta');
        $ids   = $wpdb->get_col(
            "SELECT product_id FROM {$table} WHERE rotation360_status IS NULL OR rotation360_status IN ('', 'IDLE', 'FAILED') ORDER BY id ASC"
        );

        $queued_ids = [];
        $ready_ids  = [];
        if (is_array($ids)) {
            foreach ($ids as $idx => $pid) {
                $pid = (int) $pid;
                if ($pid <= 0) {
                    continue;
                }
                if ($process_demo_batch && $this->is_demo_mode()) {
                    $res = $this->queue_product($pid, true, true);
                    if (!empty($res['ok'])) {
                        $ready_ids[] = $pid;
                    }
                } else {
                    $this->update_product_360_fields($pid, [
                        'rotation360_status' => self::STATUS_QUEUED,
                        'rotation360_error'  => null,
                    ]);
                    if (!wp_next_scheduled(self::CRON_HOOK, [$pid])) {
                        wp_schedule_single_event(time() + ($idx * 2), self::CRON_HOOK, [$pid]);
                    }
                    $queued_ids[] = $pid;
                }
            }
        }

        if (!empty($queued_ids) && function_exists('spawn_cron')) {
            @spawn_cron();
        }

        return [
            'ok'         => true,
            'queued'     => count($queued_ids),
            'completed'  => count($ready_ids),
            'queued_ids' => $queued_ids,
            'ready_ids'  => $ready_ids,
            'summary'    => $this->get_status_summary(),
            'mode'       => $this->is_demo_mode() ? 'demo' : $this->get_provider(),
        ];
    }

    /**
     * Execute the 360° generation job for a single product.
     */
    public function process_job(int $product_id): array {
        $lock_key = 'aurum_360_lock_' . $product_id;
        if (get_transient($lock_key)) {
            return ['ok' => false, 'error' => 'Job already running.', 'data' => $this->get_product_360_data($product_id)];
        }
        set_transient($lock_key, 1, self::LOCK_TTL);

        try {
            $this->update_product_360_fields($product_id, [
                'rotation360_status' => self::STATUS_PROCESSING,
                'rotation360_error'  => null,
            ]);

            $img_id  = (int) get_post_thumbnail_id($product_id);
            $img_url = $img_id ? wp_get_attachment_image_url($img_id, 'large') : '';
            if (!$img_url) {
                throw new \RuntimeException('Product has no primary image to generate a 360° rotation from.');
            }

            if ($this->is_demo_mode()) {
                $asset_url = $this->generate_demo_turntable_asset($product_id, $img_url);
            } else {
                $asset_url = $this->generate_via_provider($product_id, $img_url, $this->get_provider(), $this->get_api_key());
            }

            $this->update_product_360_fields($product_id, [
                'rotation360_url'    => $asset_url,
                'rotation360_status' => self::STATUS_READY,
                'rotation360_error'  => null,
            ]);

            if (class_exists(Logger::class)) {
                Logger::info('rotation360_ready', sprintf('360° rotation generated for product #%d', $product_id), [
                    'provider' => $this->is_demo_mode() ? 'demo' : $this->get_provider(),
                    'url'      => $asset_url,
                ], 'product', $product_id);
            }

            return [
                'ok'   => true,
                'data' => $this->get_product_360_data($product_id),
            ];
        } catch (\Throwable $e) {
            $msg = $e->getMessage() ?: 'Unknown 360° generation error.';
            $this->update_product_360_fields($product_id, [
                'rotation360_status' => self::STATUS_FAILED,
                'rotation360_error'  => $msg,
            ]);
            if (class_exists(Logger::class)) {
                Logger::error('rotation360_failed', sprintf('360° generation failed for product #%d: %s', $product_id, $msg), [], 'product', $product_id);
            }
            return [
                'ok'    => false,
                'error' => $msg,
                'data'  => $this->get_product_360_data($product_id),
            ];
        } finally {
            delete_transient($lock_key);
        }
    }

    /**
     * Built-in Demo / Fallback generator:
     * Writes a lightweight studio turntable manifest JSON into wp-content/uploads/aurum-360/
     * so the storefront & admin <Product360Viewer /> can render a smooth, interactive 360° spin
     * with zero external API keys.
     */
    private function generate_demo_turntable_asset(int $product_id, string $source_image_url): string {
        $upload_dir = wp_upload_dir();
        $dir        = trailingslashit($upload_dir['basedir']) . 'aurum-360';
        $base_url   = trailingslashit($upload_dir['baseurl']) . 'aurum-360';

        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }

        $filename = sprintf('product-%d-360.json', $product_id);
        $manifest = [
            'version'      => 1,
            'mode'         => 'studio-turntable-demo',
            'product_id'   => $product_id,
            'source_image' => $source_image_url,
            'generated_at' => gmdate('c'),
            'frames'       => 36,
            'duration_ms'  => 7200,
        ];

        $written = @file_put_contents($dir . '/' . $filename, wp_json_encode($manifest, JSON_PRETTY_PRINT));
        if ($written === false) {
            // Fallback to virtual URI if uploads directory is read-only
            return $source_image_url . '#aurum-360-demo';
        }

        return $base_url . '/' . $filename;
    }

    /**
     * Swappable external AI provider adapter (Replicate / Luma / Kling / Tripo3D).
     * Downloads the resulting MP4/WebM into wp-content/uploads/aurum-360/ for reliable local delivery.
     */
    private function generate_via_provider(int $product_id, string $image_url, string $provider, string $api_key): string {
        $endpoints = [
            'replicate' => 'https://api.replicate.com/v1/predictions',
            'luma'      => 'https://api.lumalabs.ai/dream-machine/v1/generations',
            'kling'     => 'https://api.klingai.com/v1/videos/image2video',
            'tripo3d'   => 'https://api.tripo3d.ai/v2/openapi/task',
        ];

        if (!isset($endpoints[$provider])) {
            throw new \RuntimeException(sprintf('Unsupported ROTATION_API_PROVIDER "%s". Use demo, replicate, luma, kling, or tripo3d.', $provider));
        }

        $payload = match ($provider) {
            'replicate' => [
                'version' => class_exists('\Aurum\Core\Security\SecurityGuard')
                    ? \Aurum\Core\Security\SecurityGuard::get_secret('ROTATION_REPLICATE_VERSION', '', 'latest')
                    : (getenv('ROTATION_REPLICATE_VERSION') ?: 'latest'),
                'input'   => [
                    'image'  => $image_url,
                    'prompt' => 'Smooth continuous 360-degree studio turntable rotation of this luxury jewelry piece on a clean light studio gray background, crisp reflections, no distortion.',
                ],
            ],
            'luma' => [
                'prompt'    => 'Smooth 360-degree studio product rotation on clean studio gray background, continuous loop.',
                'keyframes' => ['frame0' => ['type' => 'image', 'url' => $image_url]],
                'loop'      => true,
            ],
            'kling' => [
                'image'  => $image_url,
                'prompt' => 'Continuous 360 degree turntable rotation, luxury studio lighting.',
                'duration' => '5',
            ],
            'tripo3d' => [
                'type' => 'image_to_model',
                'file' => ['type' => 'url', 'url' => $image_url],
            ],
        };

        $response = wp_remote_post($endpoints[$provider], [
            'timeout' => 45,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => wp_json_encode($payload),
        ]);

        if (is_wp_error($response)) {
            throw new \RuntimeException('Provider request failed: ' . $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($body)) {
            $err = is_array($body) ? ($body['detail'] ?? $body['error'] ?? $body['message'] ?? 'HTTP ' . $code) : ('HTTP ' . $code);
            throw new \RuntimeException(sprintf('%s API error: %s', ucfirst($provider), (string) $err));
        }

        $remote_video_url = $body['output'][0]
            ?? $body['output']
            ?? $body['assets']['video']
            ?? $body['data']['video_url']
            ?? '';

        if (!is_string($remote_video_url) || !filter_var($remote_video_url, FILTER_VALIDATE_URL)) {
            throw new \RuntimeException(sprintf('%s job accepted but did not return a direct video URL yet. Configure webhook or polling for async providers.', ucfirst($provider)));
        }

        return $this->download_asset_to_uploads($product_id, $remote_video_url);
    }

    private function download_asset_to_uploads(int $product_id, string $remote_url): string {
        $upload_dir = wp_upload_dir();
        $dir        = trailingslashit($upload_dir['basedir']) . 'aurum-360';
        $base_url   = trailingslashit($upload_dir['baseurl']) . 'aurum-360';

        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }

        $res = wp_remote_get($remote_url, ['timeout' => 60]);
        if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
            return $remote_url;
        }

        $ext      = str_contains(strtolower($remote_url), '.webm') ? 'webm' : 'mp4';
        $filename = sprintf('product-%d-360.%s', $product_id, $ext);
        $bytes    = wp_remote_retrieve_body($res);

        if ($bytes && @file_put_contents($dir . '/' . $filename, $bytes) !== false) {
            return $base_url . '/' . $filename;
        }

        return $remote_url;
    }

    /**
     * Aggregate KPI counts across all products in wp_jl_product_meta.
     */
    public function get_status_summary(): array {
        global $wpdb;
        $table = function_exists('jl_db_table') ? jl_db_table('product_meta') : ($wpdb->prefix . 'jl_product_meta');
        $rows  = $wpdb->get_results("SELECT COALESCE(NULLIF(rotation360_status, ''), 'IDLE') AS st, COUNT(*) AS cnt FROM {$table} GROUP BY st", ARRAY_A);

        $counts = [
            'total'      => 0,
            'ready'      => 0,
            'processing' => 0,
            'queued'     => 0,
            'failed'     => 0,
            'idle'       => 0,
            'mode'       => $this->is_demo_mode() ? 'demo' : $this->get_provider(),
        ];

        if (is_array($rows)) {
            foreach ($rows as $r) {
                $cnt = (int) ($r['cnt'] ?? 0);
                $st  = strtoupper((string) ($r['st'] ?? 'IDLE'));
                $counts['total'] += $cnt;
                match ($st) {
                    self::STATUS_READY      => $counts['ready'] += $cnt,
                    self::STATUS_PROCESSING => $counts['processing'] += $cnt,
                    self::STATUS_QUEUED     => $counts['queued'] += $cnt,
                    self::STATUS_FAILED     => $counts['failed'] += $cnt,
                    default                 => $counts['idle'] += $cnt,
                };
            }
        }

        return $counts;
    }
}
