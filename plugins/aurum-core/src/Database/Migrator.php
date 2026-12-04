<?php
/**
 * WordPress Database Migrator using dbDelta() for safe schema creation & evolution.
 * Preserves existing records across schema updates and tracks applied migrations.
 * Compatible with MySQL, MariaDB, and WordPress SQLite Database Integration.
 */

namespace Aurum\Core\Database;

if (!defined('ABSPATH')) {
    exit;
}

final class Migrator {
    public const SCHEMA_VERSION = '3.4.0';

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function table(string $name): string {
        global $wpdb;
        return $wpdb->prefix . 'jl_' . $name;
    }

    /**
     * Execute all custom table definitions safely via dbDelta() and record versioned migrations.
     *
     * @return array Newly executed migration keys.
     */
    public function run(): array {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate  = $wpdb->get_charset_collate();
        $migrations_table = $this->table('migrations');

        // 1. Ensure migrations table via dbDelta
        dbDelta("CREATE TABLE {$migrations_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            migration varchar(191) NOT NULL,
            batch int(10) unsigned NOT NULL DEFAULT 1,
            executed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_migration (migration)
        ) {$charset_collate};");

        $applied     = $wpdb->get_col("SELECT migration FROM {$migrations_table}");
        $applied_map = is_array($applied) ? array_flip($applied) : [];
        $next_batch  = ((int) $wpdb->get_var("SELECT MAX(batch) FROM {$migrations_table}")) + 1;

        $definitions = $this->get_table_schemas($charset_collate);
        $executed    = [];

        foreach ($definitions as $key => $sql) {
            if (isset($applied_map[$key])) {
                continue;
            }

            // dbDelta safely creates new tables or adds missing columns/indexes without dropping data
            dbDelta($sql);

            $wpdb->insert(
                $migrations_table,
                [
                    'migration'   => $key,
                    'batch'       => $next_batch,
                    'executed_at' => current_time('mysql'),
                ],
                ['%s', '%d', '%s']
            );
            $executed[] = $key;
        }

        if (!empty($executed) || get_option('jl_db_schema_version') !== self::SCHEMA_VERSION) {
            $this->ensure_clients_tracking_columns();
            $this->ensure_product_360_columns();
            update_option('jl_db_schema_version', self::SCHEMA_VERSION);
        }

        return $executed;
    }

    /**
     * Non-destructively ensure auth provider, Google OAuth, avatar, and 10% welcome discount
     * tracking columns exist on wp_jl_clients (compatible with both MySQL/MariaDB and SQLite).
     */
    public function ensure_clients_tracking_columns(): void {
        global $wpdb;
        $table = $this->table('clients');

        $existing_cols = [];
        $rows = $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $col = $row['Field'] ?? ($row['name'] ?? '');
                if ($col !== '') {
                    $existing_cols[strtolower((string) $col)] = true;
                }
            }
        }
        if (empty($existing_cols)) {
            return;
        }

        $wanted = [
            'auth_provider'             => "varchar(32) NOT NULL DEFAULT 'email'",
            'google_sub'                => "varchar(128) NOT NULL DEFAULT ''",
            'avatar_url'                => "varchar(500) NOT NULL DEFAULT ''",
            'welcome_coupon_code'       => "varchar(64) NOT NULL DEFAULT ''",
            'welcome_discount_status'   => "varchar(32) NOT NULL DEFAULT 'none'",
            'welcome_discount_order_id' => "bigint(20) unsigned NOT NULL DEFAULT 0",
            'welcome_discount_used_at'  => "datetime NULL",
        ];

        foreach ($wanted as $col => $ddl) {
            if (!isset($existing_cols[$col])) {
                $wpdb->query("ALTER TABLE {$table} ADD COLUMN {$col} {$ddl}");
            }
        }
    }

    /**
     * Non-destructively ensure 360° product rotation columns exist on wp_jl_product_meta
     * (compatible with both MySQL/MariaDB and SQLite).
     */
    public function ensure_product_360_columns(): void {
        global $wpdb;
        $table = $this->table('product_meta');

        $existing_cols = [];
        $rows = $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $col = $row['Field'] ?? ($row['name'] ?? '');
                if ($col !== '') {
                    $existing_cols[strtolower((string) $col)] = true;
                }
            }
        }
        if (empty($existing_cols)) {
            return;
        }

        $wanted = [
            'rotation360_url'        => "varchar(500) NOT NULL DEFAULT ''",
            'rotation360_status'     => "varchar(24) NOT NULL DEFAULT 'IDLE'",
            'rotation360_error'      => "text NULL",
            'rotation360_enabled'    => "tinyint(1) NOT NULL DEFAULT 1",
            'rotation360_updated_at' => "datetime NULL",
        ];

        foreach ($wanted as $col => $ddl) {
            if (!isset($existing_cols[$col])) {
                $wpdb->query("ALTER TABLE {$table} ADD COLUMN {$col} {$ddl}");
            }
        }
    }

    public function status(): array {
        global $wpdb;
        $table = $this->table('migrations');
        $rows  = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /**
     * dbDelta-formatted DDL definitions (strict 2 spaces after PRIMARY KEY, lowercase types).
     */
    private function get_table_schemas(string $charset_collate): array {
        $t_product_meta = $this->table('product_meta');
        $t_sections     = $this->table('sections');
        $t_boutiques    = $this->table('boutiques');
        $t_wishlists    = $this->table('wishlists');
        $t_inquiries    = $this->table('inquiries');
        $t_payments     = $this->table('payments');
        $t_buyback      = $this->table('buyback_rates');
        $t_media        = $this->table('media_assets');
        $t_pay_events   = $this->table('payment_events');
        $t_audit_logs   = $this->table('audit_logs');
        $t_sec_blocks   = $this->table('security_blocks');
        $t_clients      = $this->table('clients');

        return [
            '2026_11_26_0001_create_product_meta_table' => "CREATE TABLE {$t_product_meta} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                product_id bigint(20) unsigned NOT NULL,
                sku varchar(100) NOT NULL,
                category_slug varchar(120) NOT NULL DEFAULT '',
                proba varchar(32) NOT NULL DEFAULT '585',
                metal_key varchar(64) NOT NULL DEFAULT 'yellow-gold',
                material_label varchar(100) NOT NULL DEFAULT '',
                stone_key varchar(64) NOT NULL DEFAULT 'none',
                stone_label varchar(120) NOT NULL DEFAULT '',
                paving_key varchar(64) NOT NULL DEFAULT 'non-paved',
                gender_key varchar(64) NOT NULL DEFAULT 'her',
                style_tag varchar(64) NOT NULL DEFAULT 'elegant',
                weight_grams decimal(10,2) NOT NULL DEFAULT 0.00,
                price_uzs decimal(15,2) NOT NULL DEFAULT 0.00,
                stock_status varchar(32) NOT NULL DEFAULT 'instock',
                manage_stock tinyint(1) NOT NULL DEFAULT 0,
                stock_quantity int(11) NOT NULL DEFAULT 0,
                gallery_ids text NULL,
                name_en varchar(255) NOT NULL DEFAULT '',
                name_uz varchar(255) NOT NULL DEFAULT '',
                name_ru varchar(255) NOT NULL DEFAULT '',
                short_en text NULL,
                short_uz text NULL,
                short_ru text NULL,
                desc_en longtext NULL,
                desc_uz longtext NULL,
                desc_ru longtext NULL,
                image_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
                sort_order int(11) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uniq_product_id (product_id),
                UNIQUE KEY uniq_sku (sku),
                KEY idx_category_slug (category_slug),
                KEY idx_proba (proba),
                KEY idx_metal_key (metal_key),
                KEY idx_stone_key (stone_key),
                KEY idx_paving_key (paving_key),
                KEY idx_gender_key (gender_key),
                KEY idx_style_tag (style_tag),
                KEY idx_price_uzs (price_uzs),
                KEY idx_stock_status (stock_status)
            ) {$charset_collate};",

            '2026_11_26_0002_create_sections_table' => "CREATE TABLE {$t_sections} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                section_key varchar(64) NOT NULL,
                slug varchar(120) NOT NULL,
                category_slug varchar(120) NOT NULL DEFAULT '',
                eyebrow varchar(160) NOT NULL DEFAULT '',
                title varchar(255) NOT NULL DEFAULT '',
                subtitle varchar(255) NOT NULL DEFAULT '',
                description text NULL,
                cta_label varchar(120) NOT NULL DEFAULT '',
                cta_url varchar(500) NOT NULL DEFAULT '',
                image_url varchar(500) NOT NULL DEFAULT '',
                image_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
                image_fit varchar(32) NOT NULL DEFAULT 'cover',
                image_position varchar(64) NOT NULL DEFAULT 'center center',
                linked_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
                sort_order int(11) NOT NULL DEFAULT 0,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uniq_section_slug (section_key, slug),
                KEY idx_section_key (section_key),
                KEY idx_section_cat (category_slug),
                KEY idx_section_active (is_active)
            ) {$charset_collate};",

            '2026_11_26_0003_create_boutiques_table' => "CREATE TABLE {$t_boutiques} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                slug varchar(120) NOT NULL,
                badge varchar(120) NOT NULL DEFAULT '',
                name varchar(200) NOT NULL,
                address varchar(350) NOT NULL,
                city varchar(120) NOT NULL DEFAULT 'Tashkent',
                working_hours varchar(160) NOT NULL DEFAULT 'Daily, 09:00 – 20:00',
                phone varchar(64) NOT NULL DEFAULT '',
                email varchar(160) NOT NULL DEFAULT '',
                map_url varchar(500) NOT NULL DEFAULT '',
                sort_order int(11) NOT NULL DEFAULT 0,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uniq_boutique_slug (slug),
                KEY idx_boutique_active (is_active)
            ) {$charset_collate};",

            '2026_11_26_0004_create_wishlists_table' => "CREATE TABLE {$t_wishlists} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                session_token varchar(64) NOT NULL DEFAULT '',
                product_id bigint(20) unsigned NOT NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uniq_wishlist_owner_product (user_id, session_token, product_id),
                KEY idx_wishlist_user (user_id),
                KEY idx_wishlist_session (session_token),
                KEY idx_wishlist_product (product_id)
            ) {$charset_collate};",

            '2026_11_26_0005_create_inquiries_table' => "CREATE TABLE {$t_inquiries} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                form_type varchar(40) NOT NULL DEFAULT 'contact',
                full_name varchar(160) NOT NULL,
                phone varchar(64) NOT NULL DEFAULT '',
                email varchar(160) NOT NULL DEFAULT '',
                boutique_id bigint(20) unsigned NOT NULL DEFAULT 0,
                product_id bigint(20) unsigned NOT NULL DEFAULT 0,
                proba varchar(32) NOT NULL DEFAULT '',
                weight_grams decimal(10,2) NOT NULL DEFAULT 0.00,
                estimated_uzs decimal(15,2) NOT NULL DEFAULT 0.00,
                subject varchar(255) NOT NULL DEFAULT '',
                message text NULL,
                status varchar(32) NOT NULL DEFAULT 'new',
                admin_notes text NULL,
                dedupe_hash varchar(64) NOT NULL DEFAULT '',
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_inquiry_type (form_type),
                KEY idx_inquiry_status (status),
                KEY idx_inquiry_user (user_id),
                KEY idx_inquiry_boutique (boutique_id),
                KEY idx_inquiry_product (product_id),
                KEY idx_inquiry_dedupe (dedupe_hash),
                KEY idx_inquiry_created (created_at)
            ) {$charset_collate};",

            '2026_11_26_0006_create_payments_table' => "CREATE TABLE {$t_payments} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                order_id bigint(20) unsigned NOT NULL DEFAULT 0,
                user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                transaction_ref varchar(120) NOT NULL,
                idempotency_key varchar(128) NOT NULL DEFAULT '',
                provider varchar(64) NOT NULL DEFAULT 'cod',
                amount_uzs decimal(15,2) NOT NULL DEFAULT 0.00,
                amount_usd decimal(12,2) NOT NULL DEFAULT 0.00,
                currency varchar(16) NOT NULL DEFAULT 'USD',
                status varchar(32) NOT NULL DEFAULT 'pending',
                is_verified tinyint(1) NOT NULL DEFAULT 0,
                verified_by bigint(20) unsigned NOT NULL DEFAULT 0,
                verified_at datetime NULL,
                customer_name varchar(200) NOT NULL DEFAULT '',
                customer_phone varchar(64) NOT NULL DEFAULT '',
                customer_email varchar(160) NOT NULL DEFAULT '',
                telegram_notified tinyint(1) NOT NULL DEFAULT 0,
                notes text NULL,
                paid_at datetime NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uniq_transaction_ref (transaction_ref),
                KEY idx_payment_order (order_id),
                KEY idx_payment_user (user_id),
                KEY idx_payment_status (status),
                KEY idx_payment_provider (provider),
                KEY idx_payment_created (created_at)
            ) {$charset_collate};",

            '2026_11_26_0007_create_buyback_rates_table' => "CREATE TABLE {$t_buyback} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                proba varchar(32) NOT NULL,
                price_per_gram_uzs decimal(15,2) NOT NULL DEFAULT 0.00,
                usd_rate decimal(12,2) NOT NULL DEFAULT 1.00,
                note_en varchar(255) NOT NULL DEFAULT '',
                note_uz varchar(255) NOT NULL DEFAULT '',
                note_ru varchar(255) NOT NULL DEFAULT '',
                is_active tinyint(1) NOT NULL DEFAULT 1,
                updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_buyback_proba_active (proba, is_active),
                KEY idx_buyback_created (created_at)
            ) {$charset_collate};",

            '2026_11_26_0008_create_media_assets_table' => "CREATE TABLE {$t_media} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
                usage_type varchar(40) NOT NULL DEFAULT 'general',
                entity_type varchar(40) NOT NULL DEFAULT '',
                entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
                title varchar(255) NOT NULL DEFAULT '',
                alt_text varchar(255) NOT NULL DEFAULT '',
                file_name varchar(255) NOT NULL DEFAULT '',
                file_url varchar(500) NOT NULL DEFAULT '',
                file_path varchar(500) NOT NULL DEFAULT '',
                mime_type varchar(100) NOT NULL DEFAULT '',
                file_size bigint(20) unsigned NOT NULL DEFAULT 0,
                width int(10) unsigned NOT NULL DEFAULT 0,
                height int(10) unsigned NOT NULL DEFAULT 0,
                uploaded_by bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_media_attachment (attachment_id),
                KEY idx_media_usage (usage_type),
                KEY idx_media_entity (entity_type, entity_id)
            ) {$charset_collate};",

            '2026_11_26_0009_create_payment_events_table' => "CREATE TABLE {$t_pay_events} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                payment_id bigint(20) unsigned NOT NULL,
                event_type varchar(40) NOT NULL DEFAULT 'status_change',
                old_status varchar(32) NOT NULL DEFAULT '',
                new_status varchar(32) NOT NULL DEFAULT '',
                actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                note text NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_pe_payment (payment_id),
                KEY idx_pe_type (event_type),
                KEY idx_pe_created (created_at)
            ) {$charset_collate};",

            '2026_11_26_0012_create_audit_logs_table' => "CREATE TABLE {$t_audit_logs} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                level varchar(20) NOT NULL DEFAULT 'info',
                action varchar(80) NOT NULL,
                entity_type varchar(40) NOT NULL DEFAULT '',
                entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
                actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                message varchar(500) NOT NULL DEFAULT '',
                context_json text NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_audit_level (level),
                KEY idx_audit_action (action),
                KEY idx_audit_entity (entity_type, entity_id),
                KEY idx_audit_created (created_at)
            ) {$charset_collate};",

            '2026_11_26_0013_create_security_blocks_table' => "CREATE TABLE {$t_sec_blocks} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                ip_address varchar(64) NOT NULL,
                reason varchar(191) NOT NULL DEFAULT 'rate_limit_exceeded',
                endpoint varchar(255) NOT NULL DEFAULT '',
                hits int(10) unsigned NOT NULL DEFAULT 1,
                strikes int(10) unsigned NOT NULL DEFAULT 1,
                is_permanent tinyint(1) NOT NULL DEFAULT 0,
                blocked_until datetime NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uniq_sec_ip (ip_address),
                KEY idx_sec_until (blocked_until),
                KEY idx_sec_perm (is_permanent)
            ) {$charset_collate};",

            '2026_11_26_0014_create_clients_table' => "CREATE TABLE {$t_clients} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint(20) unsigned NOT NULL,
                username varchar(60) NOT NULL,
                first_name varchar(120) NOT NULL DEFAULT '',
                last_name varchar(120) NOT NULL DEFAULT '',
                full_name varchar(240) NOT NULL DEFAULT '',
                email varchar(191) NOT NULL DEFAULT '',
                phone varchar(64) NOT NULL DEFAULT '',
                city varchar(120) NOT NULL DEFAULT '',
                address varchar(255) NOT NULL DEFAULT '',
                role varchar(64) NOT NULL DEFAULT 'customer',
                account_status varchar(32) NOT NULL DEFAULT 'active',
                registered_via varchar(64) NOT NULL DEFAULT 'storefront_signup',
                auth_provider varchar(32) NOT NULL DEFAULT 'email',
                google_sub varchar(128) NOT NULL DEFAULT '',
                avatar_url varchar(500) NOT NULL DEFAULT '',
                welcome_coupon_code varchar(64) NOT NULL DEFAULT '',
                welcome_discount_status varchar(32) NOT NULL DEFAULT 'none',
                welcome_discount_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
                welcome_discount_used_at datetime NULL,
                registration_ip varchar(64) NOT NULL DEFAULT '',
                last_ip varchar(64) NOT NULL DEFAULT '',
                login_count int(10) unsigned NOT NULL DEFAULT 0,
                last_login_at datetime NULL,
                registered_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                UNIQUE KEY uniq_client_uid (user_id),
                KEY idx_client_username (username),
                KEY idx_client_email (email),
                KEY idx_client_phone (phone),
                KEY idx_client_status (account_status),
                KEY idx_client_provider (auth_provider),
                KEY idx_client_discount (welcome_discount_status),
                KEY idx_client_registered (registered_at)
            ) {$charset_collate};",
        ];
    }
}
