<?php
/**
 * Plugin Name: AURUM Core — Jewelry Store Backend & Architecture
 * Description: Production OOP business logic, dbDelta migrations, media asset manager, financial analytics, operational logging, caching, and hardened REST API for AURUM Fine Jewellery.
 * Version: 3.0.0
 * Author: AURUM Engineering
 * Requires PHP: 8.0
 * Text Domain: aurum-core
 */

if (!defined('ABSPATH')) {
    exit;
}

define('AURUM_CORE_VERSION', '3.0.0');
define('AURUM_CORE_FILE', __FILE__);
define('AURUM_CORE_DIR', plugin_dir_path(__FILE__));
define('AURUM_CORE_URL', plugin_dir_url(__FILE__));

// PSR-4 style autoloader for Aurum\Core\*
spl_autoload_register(function ($class) {
    $prefix = 'Aurum\\Core\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $rel  = substr($class, strlen($prefix));
    $path = AURUM_CORE_DIR . 'src/' . str_replace('\\', '/', $rel) . '.php';
    if (file_exists($path)) {
        require_once $path;
    }
});

// Activation & Deactivation hooks
register_activation_hook(__FILE__, function () {
    \Aurum\Core\Database\Migrator::instance()->run();
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, function () {
    \Aurum\Core\Cache\CacheManager::flush_all();
    flush_rewrite_rules();
});

// Boot the plugin once plugins are loaded (and before theme functions run)
add_action('plugins_loaded', function () {
    \Aurum\Core\Plugin::instance()->boot();
}, 5);
