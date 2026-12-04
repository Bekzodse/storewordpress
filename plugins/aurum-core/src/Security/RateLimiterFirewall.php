<?php
/**
 * AURUM Core — Application-Layer DoS Shield, Per-IP API Rate Limiter & Auto-Ban Firewall.
 *
 * Capabilities:
 *  - Per-IP sliding-window rate limiting on REST API reads, REST API writes, and storefront HTTP floods
 *  - Standard rate-limit HTTP headers (X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, Retry-After)
 *  - Automatic escalating IP banning persisted in wp_jl_security_blocks
 *  - Login brute-force lockout protection on /wp-login.php and /my-account/
 *  - XML-RPC DDoS amplification blocking, author enumeration blocking, and WAF bad-query probe blocking
 *  - Whitelist support and full Admin Panel / REST API IP ban management
 */

namespace Aurum\Core\Security;

use Aurum\Core\Database\Migrator;
use Aurum\Core\Logging\Logger;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
    exit;
}

final class RateLimiterFirewall {
    private const OPTION_KEY = 'jl_firewall_settings';

    private static ?self $instance = null;

    /** @var array<string, mixed>|null */
    private ?array $last_rate_meta = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function default_settings(): array {
        return [
            'enabled'              => 1,
            'api_read_per_min'     => 60,
            'api_write_per_min'    => 15,
            'page_flood_per_min'   => 180,
            'login_max_attempts'   => 5,
            'login_window_minutes' => 15,
            'ban_strikes'          => 3,
            'ban_duration_minutes' => 30,
            'block_xmlrpc'         => 1,
            'waf_bad_queries'      => 1,
            'whitelist_ips'        => '',
        ];
    }

    public function get_settings(): array {
        $saved = get_option(self::OPTION_KEY, []);
        if (!is_array($saved)) {
            $saved = [];
        }
        return array_merge(self::default_settings(), $saved);
    }

    public function save_settings(array $input): array {
        $cur  = $this->get_settings();
        $next = [
            'enabled'              => !empty($input['enabled']) ? 1 : 0,
            'api_read_per_min'     => max(5, min(2000, (int) ($input['api_read_per_min'] ?? $cur['api_read_per_min']))),
            'api_write_per_min'    => max(3, min(500, (int) ($input['api_write_per_min'] ?? $cur['api_write_per_min']))),
            'page_flood_per_min'   => max(20, min(5000, (int) ($input['page_flood_per_min'] ?? $cur['page_flood_per_min']))),
            'login_max_attempts'   => max(3, min(50, (int) ($input['login_max_attempts'] ?? $cur['login_max_attempts']))),
            'login_window_minutes' => max(1, min(120, (int) ($input['login_window_minutes'] ?? $cur['login_window_minutes']))),
            'ban_strikes'          => max(1, min(20, (int) ($input['ban_strikes'] ?? $cur['ban_strikes']))),
            'ban_duration_minutes' => max(1, min(10080, (int) ($input['ban_duration_minutes'] ?? $cur['ban_duration_minutes']))),
            'block_xmlrpc'         => !empty($input['block_xmlrpc']) ? 1 : 0,
            'waf_bad_queries'      => !empty($input['waf_bad_queries']) ? 1 : 0,
            'whitelist_ips'        => sanitize_textarea_field((string) ($input['whitelist_ips'] ?? $cur['whitelist_ips'])),
        ];
        update_option(self::OPTION_KEY, $next, false);
        Logger::security('firewall_settings_updated', 'Firewall & rate-limit settings updated.', $next);
        return $next;
    }

    public function register_hooks(): void {
        $cfg = $this->get_settings();

        // 1. Disable XML-RPC DDoS amplification vector
        if (!empty($cfg['block_xmlrpc'])) {
            add_filter('xmlrpc_enabled', '__return_false');
            add_filter('wp_headers', function ($headers) {
                unset($headers['X-Pingback']);
                return $headers;
            });
        }

        // 2. Early request guard (Banned IPs, XML-RPC direct hit, WAF bad queries, Author enum, HTTP DoS flood)
        add_action('init', [$this, 'guard_http_request'], 1);

        // 3. Per-IP REST API Rate Limiting + Auto-Ban
        add_filter('rest_pre_dispatch', [$this, 'guard_rest_request'], 5, 3);
        add_filter('rest_post_dispatch', [$this, 'attach_rate_limit_headers'], 20, 3);

        // 4. Login Brute-Force Lockout Protection
        add_filter('authenticate', [$this, 'guard_login_lockout'], 15, 3);
        add_action('wp_login_failed', [$this, 'record_failed_login_attempt'], 5, 2);
        add_action('wp_login', [$this, 'clear_failed_login_attempts'], 10, 2);
    }

    /**
     * Resolve validated client IP address.
     */
    public function get_client_ip(): string {
        $candidates = [];
        $req_host   = strtolower((string) wp_parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
        $is_local   = PHP_SAPI === 'cli'
            || (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && in_array($req_host, ['localhost', '127.0.0.1'], true));
        // Allow test override header strictly in CLI / localhost loopback testing
        if (!empty($_SERVER['HTTP_X_AURUM_TEST_IP']) && $is_local) {
            $candidates[] = trim((string) $_SERVER['HTTP_X_AURUM_TEST_IP']);
        }
        if (defined('AURUM_TRUST_CLOUDFLARE') && AURUM_TRUST_CLOUDFLARE && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $candidates[] = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
        }
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidates[] = trim((string) $_SERVER['REMOTE_ADDR']);
        }
        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return '127.0.0.1';
    }

    public function is_whitelisted(string $ip): bool {
        $raw = (string) ($this->get_settings()['whitelist_ips'] ?? '');
        if (trim($raw) === '') {
            return false;
        }
        $lines = preg_split('/[\r\n,;\s]+/', $raw);
        foreach ((array) $lines as $item) {
            $item = trim((string) $item);
            if ($item !== '' && $item === $ip) {
                return true;
            }
        }
        return false;
    }

    /* ========================================================================
     * 1. PERSISTENT IP BLOCKLIST CRUD (wp_jl_security_blocks)
     * ======================================================================== */

    private function blocks_table(): string {
        return Migrator::instance()->table('security_blocks');
    }

    public function get_active_block(string $ip): ?array {
        global $wpdb;
        if ($ip === '' || $this->is_whitelisted($ip)) {
            return null;
        }
        $table = $this->blocks_table();
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE ip_address = %s LIMIT 1", $ip), ARRAY_A);
        if (!$row) {
            return null;
        }
        if ((int) $row['is_permanent'] === 1) {
            return $row;
        }
        if (!empty($row['blocked_until']) && strtotime((string) $row['blocked_until']) > current_time('timestamp')) {
            return $row;
        }
        // Expired temporary ban — auto-clean
        $wpdb->delete($table, ['id' => (int) $row['id']], ['%d']);
        return null;
    }

    public function block_ip(string $ip, string $reason, int $duration_minutes = 30, string $endpoint = '', bool $permanent = false) {
        global $wpdb;
        $ip = trim($ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return new WP_Error('invalid_ip', 'Invalid IP address.', ['status' => 422]);
        }
        if ($this->is_whitelisted($ip)) {
            return new WP_Error('whitelisted_ip', 'Cannot block a whitelisted IP address.', ['status' => 422]);
        }

        $table = $this->blocks_table();
        $now   = current_time('mysql');
        $until = $permanent ? null : gmdate('Y-m-d H:i:s', current_time('timestamp') + (max(1, $duration_minutes) * 60));

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE ip_address = %s", $ip), ARRAY_A);
        if ($existing) {
            $wpdb->update(
                $table,
                [
                    'reason'        => sanitize_text_field($reason),
                    'endpoint'      => substr(sanitize_text_field($endpoint), 0, 250),
                    'hits'          => ((int) $existing['hits']) + 1,
                    'strikes'       => ((int) $existing['strikes']) + 1,
                    'is_permanent'  => $permanent ? 1 : (int) $existing['is_permanent'],
                    'blocked_until' => $until,
                    'updated_at'    => $now,
                ],
                ['id' => (int) $existing['id']]
            );
            $id = (int) $existing['id'];
        } else {
            $wpdb->insert($table, [
                'ip_address'    => $ip,
                'reason'        => sanitize_text_field($reason),
                'endpoint'      => substr(sanitize_text_field($endpoint), 0, 250),
                'hits'          => 1,
                'strikes'       => 1,
                'is_permanent'  => $permanent ? 1 : 0,
                'blocked_until' => $until,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $id = (int) $wpdb->insert_id;
        }

        Logger::security('ip_blocked', sprintf('IP %s blocked (%s) %s.', $ip, $reason, $permanent ? 'permanently' : "for {$duration_minutes}m"), [
            'ip'       => $ip,
            'reason'   => $reason,
            'endpoint' => $endpoint,
            'until'    => $until ?: 'permanent',
        ], 'security', $id);

        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
    }

    public function unblock_ip(int $block_id) {
        global $wpdb;
        $table = $this->blocks_table();
        $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $block_id), ARRAY_A);
        if (!$row) {
            return new WP_Error('not_found', 'Block entry not found.', ['status' => 404]);
        }
        $wpdb->delete($table, ['id' => $block_id], ['%d']);
        // Also clear transient strike/login counters for that IP
        $ip = (string) $row['ip_address'];
        delete_transient('jl_rl_strikes_' . md5($ip));
        delete_transient('jl_rl_login_' . md5($ip));
        Logger::security('ip_unblocked', sprintf('IP %s unblocked by administrator.', $ip), ['ip' => $ip], 'security', $block_id);
        return ['unblocked' => true, 'id' => $block_id, 'ip_address' => $ip];
    }

    public function list_blocks(): array {
        global $wpdb;
        $table = $this->blocks_table();
        $now   = current_time('mysql');
        // Prune expired temporary bans first
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE is_permanent = 0 AND blocked_until IS NOT NULL AND blocked_until < %s", $now));
        $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY updated_at DESC, id DESC LIMIT 200", ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    public function get_security_stats(): array {
        global $wpdb;
        $blocks  = $this->list_blocks();
        $logs_t  = Migrator::instance()->table('audit_logs');
        $since24 = gmdate('Y-m-d H:i:s', current_time('timestamp') - 86400);

        $rl_24h    = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$logs_t} WHERE action = 'rate_limit_exceeded' AND created_at >= %s", $since24));
        $waf_24h   = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$logs_t} WHERE action IN ('waf_probe_blocked','xmlrpc_blocked','dos_flood_blocked') AND created_at >= %s", $since24));
        $login_24h = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$logs_t} WHERE action IN ('login_failed','login_lockout') AND created_at >= %s", $since24));

        $active_plugins = (array) get_option('active_plugins', []);
        return [
            'enabled'             => (bool) ($this->get_settings()['enabled'] ?? 1),
            'active_blocked_ips'  => count($blocks),
            'rate_limits_24h'     => $rl_24h,
            'waf_blocks_24h'      => $waf_24h,
            'login_threats_24h'   => $login_24h,
            'plugins_active'      => [
                'aurum_firewall'        => true,
                'limit_login_attempts'  => in_array('limit-login-attempts-reloaded/limit-login-attempts-reloaded.php', $active_plugins, true),
                'bbq_firewall'          => in_array('block-bad-queries/block-bad-queries.php', $active_plugins, true),
            ],
            'settings'            => $this->get_settings(),
            'blocked_ips'         => $blocks,
        ];
    }

    /* ========================================================================
     * 2. SLIDING-WINDOW RATE COUNTER & STRIKE ESCALATION
     * ======================================================================== */

    /**
     * Increment per-IP counter for a bucket and return rate status.
     */
    public function consume_rate_bucket(string $ip, string $bucket, int $limit, int $window_seconds = 60): array {
        $key   = 'jl_rl_' . md5($bucket . '|' . $ip);
        $now   = time();
        $state = get_transient($key);
        if (!is_array($state) || !isset($state['reset_at']) || $now >= (int) $state['reset_at']) {
            $state = [
                'count'    => 0,
                'reset_at' => $now + $window_seconds,
            ];
        }

        $state['count'] = ((int) $state['count']) + 1;
        $ttl            = max(1, ((int) $state['reset_at']) - $now);
        set_transient($key, $state, $ttl);

        $remaining = max(0, $limit - (int) $state['count']);
        return [
            'allowed'     => $state['count'] <= $limit,
            'limit'       => $limit,
            'count'       => (int) $state['count'],
            'remaining'   => $remaining,
            'reset_at'    => (int) $state['reset_at'],
            'retry_after' => $ttl,
        ];
    }

    private function record_strike_and_maybe_ban(string $ip, string $reason, string $endpoint): bool {
        $cfg   = $this->get_settings();
        $skey  = 'jl_rl_strikes_' . md5($ip);
        $count = ((int) get_transient($skey)) + 1;
        set_transient($skey, $count, 900); // 15-minute strike window

        if ($count >= (int) $cfg['ban_strikes']) {
            $this->block_ip($ip, $reason . " ({$count} strikes)", (int) $cfg['ban_duration_minutes'], $endpoint, false);
            delete_transient($skey);
            return true;
        }
        return false;
    }

    /* ========================================================================
     * 3. REST API RATE LIMITER & BLOCKLIST GUARD
     * ======================================================================== */

    public function guard_rest_request($result, $server, WP_REST_Request $request) {
        if ($result !== null) {
            return $result;
        }

        $cfg = $this->get_settings();
        if (empty($cfg['enabled'])) {
            return $result;
        }

        $ip    = $this->get_client_ip();
        $route = (string) $request->get_route();

        if ($this->is_whitelisted($ip)) {
            return $result;
        }

        // 1. Check active persistent IP ban first
        $block = $this->get_active_block($ip);
        if ($block) {
            $retry = !empty($block['blocked_until']) ? max(60, strtotime((string) $block['blocked_until']) - current_time('timestamp')) : 3600;
            return new WP_Error(
                'ip_blocked',
                'Your IP address has been temporarily blocked due to excessive requests or security policy violations.',
                ['status' => 429, 'retry_after' => $retry, 'reason' => $block['reason']]
            );
        }

        // Logged-in administrators operating admin REST routes are exempt from normal rate throttling
        // unless explicitly testing via X-Aurum-Test-IP
        if (empty($_SERVER['HTTP_X_AURUM_TEST_IP']) && is_user_logged_in() && current_user_can('manage_options')) {
            return $result;
        }

        $method   = strtoupper((string) $request->get_method());
        $is_write = !in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
        $is_interactive_cart = strpos($route, '/aurum/v1/cart') === 0
            || strpos($route, '/wc/store/v1/batch') === 0
            || strpos($route, '/wc/store/v1/cart') === 0;
        $limit    = $is_interactive_cart
            ? max(90, (int) $cfg['api_read_per_min'])
            : ($is_write ? (int) $cfg['api_write_per_min'] : (int) $cfg['api_read_per_min']);
        $bucket   = ($is_write ? 'rest_w:' : 'rest_r:') . preg_replace('/\/\d+/', '/{id}', $route);

        $rate = $this->consume_rate_bucket($ip, $bucket, $limit, 60);
        $this->last_rate_meta = $rate;

        if (!$rate['allowed']) {
            $banned = $this->record_strike_and_maybe_ban($ip, 'api_rate_limit_abuse', "{$method} {$route}");
            Logger::security('rate_limit_exceeded', sprintf('REST API rate limit exceeded by %s on %s %s (%d/%d).', $ip, $method, $route, $rate['count'], $limit), [
                'ip'         => $ip,
                'method'     => $method,
                'route'      => $route,
                'auto_banned'=> $banned,
            ], 'security', 0);

            return new WP_Error(
                'rate_limit_exceeded',
                $banned
                    ? 'Too many API requests. Your IP has been temporarily blocked for ' . (int) $cfg['ban_duration_minutes'] . ' minutes.'
                    : 'Too many API requests. Please wait before trying again.',
                [
                    'status'      => 429,
                    'retry_after' => $rate['retry_after'],
                    'limit'       => $rate['limit'],
                    'auto_banned' => $banned,
                ]
            );
        }

        return $result;
    }

    public function attach_rate_limit_headers($response, $server, WP_REST_Request $request) {
        if ($response instanceof WP_REST_Response && is_array($this->last_rate_meta)) {
            $response->header('X-RateLimit-Limit', (string) $this->last_rate_meta['limit']);
            $response->header('X-RateLimit-Remaining', (string) $this->last_rate_meta['remaining']);
            $response->header('X-RateLimit-Reset', (string) $this->last_rate_meta['reset_at']);
            if (!$this->last_rate_meta['allowed']) {
                $response->header('Retry-After', (string) $this->last_rate_meta['retry_after']);
            }
        }
        return $response;
    }

    /* ========================================================================
     * 4. HTTP DoS FLOOD GUARD, XML-RPC BLOCK, AUTHOR ENUM & WAF PROBE SHIELD
     * ======================================================================== */

    public function guard_http_request(): void {
        if (PHP_SAPI === 'cli' || (defined('WP_CLI') && WP_CLI)) {
            return;
        }
        $cfg = $this->get_settings();
        if (empty($cfg['enabled'])) {
            return;
        }

        $ip  = $this->get_client_ip();
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $qs  = (string) ($_SERVER['QUERY_STRING'] ?? '');

        if ($this->is_whitelisted($ip)) {
            return;
        }

        // Skip REST requests here (handled with JSON 429 by guard_rest_request)
        $is_rest = strpos($uri, '/wp-json/') !== false;

        // 4.1 Block direct xmlrpc.php DDoS amplification hits
        if (!empty($cfg['block_xmlrpc']) && stripos($uri, 'xmlrpc.php') !== false) {
            Logger::security('xmlrpc_blocked', sprintf('Blocked XML-RPC request from %s.', $ip), ['ip' => $ip, 'uri' => $uri]);
            $this->deny_http(403, 'XML-RPC is disabled for security.');
        }

        // 4.2 Block active banned IPs on non-REST pages (admins already logged into wp-admin can still recover if not banned)
        if (!$is_rest) {
            $block = $this->get_active_block($ip);
            if ($block && !(is_admin() && is_user_logged_in() && current_user_can('manage_options'))) {
                $retry = !empty($block['blocked_until']) ? max(60, strtotime((string) $block['blocked_until']) - current_time('timestamp')) : 3600;
                header('Retry-After: ' . $retry);
                $this->deny_http(429, 'Access temporarily restricted due to excessive requests. Please try again later.');
            }
        }

        // 4.3 Block Author Enumeration scans (?author=1) on frontend
        if (!is_admin() && isset($_GET['author']) && is_numeric($_GET['author'])) {
            Logger::security('author_enum_blocked', sprintf('Blocked author enumeration probe from %s.', $ip), ['ip' => $ip, 'uri' => $uri]);
            $this->deny_http(403, 'Forbidden.');
        }

        // 4.4 WAF Bad-Query Shield (SQLi / LFI / XSS probe detection in URI/query string)
        if (!empty($cfg['waf_bad_queries']) && !is_admin()) {
            $decoded = rawurldecode($uri . ' ' . $qs);
            $patterns = [
                '/\bunion\s+(all\s+)?select\b/i',
                '/\b(sleep|benchmark|load_file|outfile|dumpfile)\s*\(/i',
                '/(\.\.\/|\.\.\\\\){2,}/',
                '/etc\/passwd|wp-config\.php/i',
                '/<script\b[^>]*>|\bjavascript:\s*/i',
                '/base64_decode\s*\(/i',
            ];
            foreach ($patterns as $pat) {
                if (preg_match($pat, $decoded)) {
                    $banned = $this->record_strike_and_maybe_ban($ip, 'waf_malicious_probe', $uri);
                    Logger::security('waf_probe_blocked', sprintf('WAF blocked malicious request probe from %s.', $ip), [
                        'ip'          => $ip,
                        'uri'         => substr($uri, 0, 220),
                        'auto_banned' => $banned,
                    ]);
                    $this->deny_http(403, 'Request blocked by AURUM Security Firewall.');
                }
            }
        }

        // 4.5 Storefront HTTP DoS Flood Protection (non-admin, non-REST)
        if (!$is_rest && !is_admin() && !(is_user_logged_in() && current_user_can('manage_options'))) {
            $flood = $this->consume_rate_bucket($ip, 'http_flood', (int) $cfg['page_flood_per_min'], 60);
            if (!$flood['allowed']) {
                $banned = $this->record_strike_and_maybe_ban($ip, 'http_dos_flood', $uri);
                Logger::security('dos_flood_blocked', sprintf('HTTP flood threshold exceeded by %s (%d/%d/min).', $ip, $flood['count'], $flood['limit']), [
                    'ip'          => $ip,
                    'auto_banned' => $banned,
                ]);
                header('Retry-After: ' . $flood['retry_after']);
                $this->deny_http(429, 'Too many requests. Please slow down.');
            }
        }
    }

    private function deny_http(int $status, string $message): void {
        if (!headers_sent()) {
            status_header($status);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo $message;
        exit;
    }

    /* ========================================================================
     * 5. LOGIN BRUTE-FORCE LOCKOUT PROTECTION
     * ======================================================================== */

    public function guard_login_lockout($user, $username, $password) {
        $cfg = $this->get_settings();
        if (empty($cfg['enabled']) || ($username === '' && $password === '')) {
            return $user;
        }
        $ip = $this->get_client_ip();
        if ($this->is_whitelisted($ip)) {
            return $user;
        }
        $block = $this->get_active_block($ip);
        if ($block) {
            return new WP_Error(
                'ip_login_locked',
                'Too many failed login attempts from your IP address. Access is temporarily locked for security.',
                ['status' => 429]
            );
        }
        return $user;
    }

    public function record_failed_login_attempt($username, $error = null): void {
        $cfg = $this->get_settings();
        if (empty($cfg['enabled'])) {
            return;
        }
        $ip = $this->get_client_ip();
        if ($this->is_whitelisted($ip)) {
            return;
        }

        $window = max(60, ((int) $cfg['login_window_minutes']) * 60);
        $max    = (int) $cfg['login_max_attempts'];
        $key    = 'jl_rl_login_' . md5($ip);
        $fails  = ((int) get_transient($key)) + 1;
        set_transient($key, $fails, $window);

        if ($fails >= $max) {
            $this->block_ip($ip, "login_brute_force ({$fails} failed attempts)", (int) $cfg['ban_duration_minutes'], '/wp-login.php', false);
            delete_transient($key);
            Logger::security('login_lockout', sprintf('IP %s locked out after %d failed login attempts.', $ip, $fails), [
                'ip'       => $ip,
                'username' => sanitize_user((string) $username),
            ]);
        }
    }

    public function clear_failed_login_attempts($user_login, $user): void {
        $ip = $this->get_client_ip();
        delete_transient('jl_rl_login_' . md5($ip));
    }

    /**
     * Sliding-window rate limit for Registration & Google OAuth start attempts (anti-bot / anti-flood).
     */
    public function check_auth_rate_limit(string $action = 'register', int $limit = 8, int $window_seconds = 600, bool $auto_ban_on_abuse = true): ?WP_Error {
        $cfg = $this->get_settings();
        if (empty($cfg['enabled'])) {
            return null;
        }
        $ip = $this->get_client_ip();
        if ($this->is_whitelisted($ip)) {
            return null;
        }
        $block = $this->get_active_block($ip);
        if ($block) {
            return new WP_Error(
                'ip_auth_locked',
                'Too many authentication attempts from your IP address. Please try again later.',
                ['status' => 429]
            );
        }
        $bucket = $this->consume_rate_bucket($ip, 'auth_' . $action, $limit, $window_seconds);
        if (!$bucket['allowed']) {
            if ($auto_ban_on_abuse) {
                $this->record_strike_and_maybe_ban($ip, 'auth_' . $action . '_flood', '/auth/' . $action);
            }
            Logger::security('auth_rate_limit_exceeded', sprintf('Blocked %s rate-limit flood from IP %s (%d/%d).', $action, $ip, $bucket['count'], $bucket['limit']), [
                'ip'     => $ip,
                'action' => $action,
            ]);
            return new WP_Error(
                'auth_rate_limited',
                'Too many attempts in a short time. Please wait a few minutes and try again.',
                ['status' => 429, 'retry_after' => $bucket['retry_after']]
            );
        }
        return null;
    }
}
