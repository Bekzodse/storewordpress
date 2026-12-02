<?php
/**
 * WordPress Object Cache + Transients Manager with group-level invalidation.
 */

namespace Aurum\Core\Cache;

if (!defined('ABSPATH')) {
    exit;
}

final class CacheManager {
    private const GROUP = 'aurum_core';

    private const KNOWN_KEYS = [
        'categories_all',
        'categories_all_vis',
        'categories_nonempty',
        'categories_nonempty_vis',
        'dashboard_stats',
        'financial_analytics_all',
        'wc_financial_analytics_v2',
        'sections_all_active',
        'boutiques_active',
        'buyback_rates_active',
        'editorial_showcase_uz',
        'editorial_showcase_ru',
        'editorial_showcase_en',
    ];

    /**
     * Read-through cache backed by WordPress Object Cache + Transients.
     */
    public static function remember(string $key, int $ttl_seconds, callable $resolver) {
        $cache_key = 'jl_cache_' . sanitize_key($key);

        $found = false;
        $val   = wp_cache_get($cache_key, self::GROUP, false, $found);
        if ($found && $val !== false) {
            return $val;
        }

        $transient = get_transient($cache_key);
        if ($transient !== false) {
            wp_cache_set($cache_key, $transient, self::GROUP, $ttl_seconds);
            return $transient;
        }

        $computed = $resolver();
        set_transient($cache_key, $computed, $ttl_seconds);
        wp_cache_set($cache_key, $computed, self::GROUP, $ttl_seconds);

        return $computed;
    }

    public static function forget(string $key): void {
        $cache_key = 'jl_cache_' . sanitize_key($key);
        delete_transient($cache_key);
        wp_cache_delete($cache_key, self::GROUP);
    }

    public static function invalidate_catalog(): void {
        self::forget('categories_all');
        self::forget('categories_all_vis');
        self::forget('categories_nonempty');
        self::forget('categories_nonempty_vis');
        self::forget('dashboard_stats');
        self::forget('editorial_showcase_uz');
        self::forget('editorial_showcase_ru');
        self::forget('editorial_showcase_en');
        delete_transient('jl_editorial_showcase_v1');
        delete_transient('jl_product_en_map_v1');
    }

    public static function invalidate_finance(): void {
        self::forget('dashboard_stats');
        self::forget('financial_analytics_all');
        self::forget('wc_financial_analytics_v2');
    }

    public static function invalidate_sections(): void {
        self::forget('sections_all_active');
        self::forget('categories_all');
        self::forget('categories_all_vis');
        self::forget('categories_nonempty');
        self::forget('categories_nonempty_vis');
        self::forget('dashboard_stats');
        self::forget('editorial_showcase_uz');
        self::forget('editorial_showcase_ru');
        self::forget('editorial_showcase_en');
        delete_transient('jl_editorial_showcase_v1');
    }

    public static function flush_all(): void {
        foreach (self::KNOWN_KEYS as $k) {
            self::forget($k);
        }
        delete_transient('jl_editorial_showcase_v1');
        delete_transient('jl_product_en_map_v1');
    }
}
