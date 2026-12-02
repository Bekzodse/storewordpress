<?php
/**
 * AURUM Jewelry Store — Database Migrations Facade
 * Delegates to \Aurum\Core\Database\Migrator (which uses WordPress dbDelta())
 * while preserving backwards-compatible helper functions.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('JL_DB_SCHEMA_VERSION')) {
    define('JL_DB_SCHEMA_VERSION', class_exists('\Aurum\Core\Database\Migrator') ? \Aurum\Core\Database\Migrator::SCHEMA_VERSION : '3.0.0');
}

function jl_db_table($name) {
    if (class_exists('\Aurum\Core\Database\Migrator')) {
        return \Aurum\Core\Database\Migrator::instance()->table((string) $name);
    }
    global $wpdb;
    return $wpdb->prefix . 'jl_' . $name;
}

function jl_run_database_migrations() {
    if (class_exists('\Aurum\Core\Database\Migrator')) {
        return \Aurum\Core\Database\Migrator::instance()->run();
    }
    return [];
}

function jl_get_migrations_status() {
    if (class_exists('\Aurum\Core\Database\Migrator')) {
        return \Aurum\Core\Database\Migrator::instance()->status();
    }
    global $wpdb;
    $table = jl_db_table('migrations');
    $rows  = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A);
    return is_array($rows) ? $rows : [];
}

