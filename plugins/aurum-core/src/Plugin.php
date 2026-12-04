<?php
/**
 * Main AURUM Core Plugin Orchestrator (Singleton).
 * Coordinates Migrations (dbDelta), Caching, Operational Logging, Domain Repositories,
 * Hardened REST API, and Admin Panel without modifying WordPress core.
 */

namespace Aurum\Core;

use Aurum\Core\Database\Migrator;
use Aurum\Core\Rest\RestController;

if (!defined('ABSPATH')) {
    exit;
}

final class Plugin {
    private static ?self $instance = null;
    private bool $booted = false;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function boot(): void {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        // Declare official WooCommerce HPOS (High-Performance Order Storage) compatibility
        add_action('before_woocommerce_init', function () {
            if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class) && defined('AURUM_CORE_FILE')) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', AURUM_CORE_FILE, true);
            }
        });

        // Boot Security Guard (RBAC caps, deactivated-account login block, failed login logging, HTTP headers)
        \Aurum\Core\Security\SecurityGuard::instance()->register_hooks();

        // Boot DoS Shield, Per-IP REST API Rate Limiter & Auto-Ban Firewall
        \Aurum\Core\Security\RateLimiterFirewall::instance()->register_hooks();

        // Boot Google OAuth 2.0 + Strict One-Account-Per-Email & 10% Welcome Discount Services
        \Aurum\Core\Auth\GoogleOAuthService::instance()->register_hooks();
        \Aurum\Core\Promotions\WelcomeDiscountService::instance()->register_hooks();
        \Aurum\Core\WooCommerce\StripeSecurityService::instance()->register_hooks();
        \Aurum\Core\Media\Rotation360Service::instance()->register_hooks();

        // Run schema migrations safely on version bump
        add_action('init', [$this, 'maybe_migrate'], 4);

        // Register hardened OOP REST API controller
        add_action('rest_api_init', [RestController::instance(), 'register_routes'], 10);

        // Automatically invalidate WooCommerce financial analytics cache on any order or refund change (HPOS-safe)
        add_action('woocommerce_order_status_changed', [\Aurum\Core\Cache\CacheManager::class, 'invalidate_finance'], 30);
        add_action('woocommerce_order_refunded', [\Aurum\Core\Cache\CacheManager::class, 'invalidate_finance'], 30);
        add_action('woocommerce_delete_order', [\Aurum\Core\Cache\CacheManager::class, 'invalidate_finance'], 30);
        add_action('woocommerce_trash_order', [\Aurum\Core\Cache\CacheManager::class, 'invalidate_finance'], 30);

        // Load domain business modules from the active theme's modular backend layer
        // (keeps backwards compatibility while separating business bootstrap into plugin)
        add_action('after_setup_theme', [$this, 'load_domain_modules'], 2);
    }

    public function maybe_migrate(): void {
        if (get_option('jl_db_schema_version') !== Migrator::SCHEMA_VERSION) {
            Migrator::instance()->run();
        }
    }

    public function load_domain_modules(): void {
        $theme_inc = get_stylesheet_directory() . '/inc/';
        $modules   = [
            'db-migrations.php',
            'db-repository.php',
            'media-manager.php',
            'financial-analytics.php',
            'db-seeder.php',
            'admin-settings.php',
            'admin-panel.php',
        ];
        foreach ($modules as $mod) {
            $full = $theme_inc . $mod;
            if (file_exists($full)) {
                require_once $full;
            }
        }
    }
}
