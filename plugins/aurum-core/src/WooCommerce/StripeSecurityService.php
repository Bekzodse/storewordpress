<?php
/**
 * AURUM Core — Hardened WooCommerce Stripe Card Payment & Security Service
 *
 * Security Controls:
 *  - Resolves Stripe Test & Live API/Webhook keys securely via wp-config.php / env vars
 *    before falling back to non-autoloaded WordPress options.
 *  - Validates Stripe key prefixes (pk_test_, sk_test_, pk_live_, sk_live_, whsec_)
 *    and enforces HTTPS/SSL before enabling Live Mode.
 *  - Protects WooCommerce Checkout (Classic & Block Store API) against card-testing
 *    and payment-intent flooding via sliding-window IP rate limiting.
 *  - Marks Stripe-settled orders as backend-verified, invalidates financial caches,
 *    and records security-redacted operational audit logs.
 */

namespace Aurum\Core\WooCommerce;

use Aurum\Core\Cache\CacheManager;
use Aurum\Core\Logging\Logger;
use Aurum\Core\Security\RateLimiterFirewall;
use Aurum\Core\Security\SecurityGuard;
use WC_Order;
use WP_Error;
use WP_REST_Request;

if (!defined('ABSPATH')) {
    exit;
}

final class StripeSecurityService {
    private const OPTION_KEY = 'woocommerce_stripe_settings';

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function register_hooks(): void {
        // Inject env / wp-config constants into official WooCommerce Stripe Gateway settings
        add_filter('option_' . self::OPTION_KEY, [$this, 'filter_stripe_settings'], 20);

        // Card-testing & checkout brute-force rate limiting (Classic & Store API)
        add_action('woocommerce_checkout_process', [$this, 'guard_classic_checkout_rate_limit'], 5);
        add_filter('rest_pre_dispatch', [$this, 'guard_store_api_checkout_rate_limit'], 4, 3);

        // Order settlement verification & financial cache invalidation
        add_action('woocommerce_payment_complete', [$this, 'handle_stripe_payment_complete'], 15, 1);
        add_action('woocommerce_order_status_failed', [$this, 'handle_stripe_payment_failed'], 15, 2);

        // Secure Admin AJAX connection tester
        add_action('wp_ajax_jl_test_stripe_connection', [$this, 'ajax_test_stripe_connection']);
    }

    /**
     * Resolve Stripe settings with wp-config/env overrides and safe Test Mode defaults.
     */
    public function filter_stripe_settings($value): array {
        $cfg = is_array($value) ? $value : [];

        $defaults = [
            'enabled'                                   => 'no',
            'testmode'                                  => 'yes',
            'capture'                                   => 'yes',
            'saved_cards'                               => 'yes',
            'logging'                                   => 'no',
            'upe_checkout_experience_enabled'           => 'yes',
            'upe_checkout_experience_accepted_payments' => ['card'],
        ];
        $cfg = array_merge($defaults, $cfg);

        $env_map = [
            'test_publishable_key' => 'AURUM_STRIPE_TEST_PUBLISHABLE_KEY',
            'test_secret_key'      => 'AURUM_STRIPE_TEST_SECRET_KEY',
            'test_webhook_secret'  => 'AURUM_STRIPE_TEST_WEBHOOK_SECRET',
            'publishable_key'      => 'AURUM_STRIPE_PUBLISHABLE_KEY',
            'secret_key'           => 'AURUM_STRIPE_SECRET_KEY',
            'webhook_secret'       => 'AURUM_STRIPE_WEBHOOK_SECRET',
        ];
        foreach ($env_map as $key => $const_name) {
            $env_val = SecurityGuard::get_secret($const_name, '', '');
            if ($env_val !== '') {
                $cfg[$key] = trim($env_val);
            }
        }

        // Never allow Live Mode to remain active over plain HTTP
        if (($cfg['testmode'] ?? 'yes') !== 'yes' && !is_ssl() && PHP_SAPI !== 'cli') {
            $cfg['testmode'] = 'yes';
        }

        return $cfg;
    }

    public function get_settings(): array {
        $raw = get_option(self::OPTION_KEY, []);
        return is_array($raw) ? $raw : $this->filter_stripe_settings([]);
    }

    public static function mask_secret(string $secret): string {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }
        $len = strlen($secret);
        if ($len <= 12) {
            return str_repeat('•', $len);
        }
        return substr($secret, 0, 8) . str_repeat('•', 12) . substr($secret, -4);
    }

    public static function is_masked_placeholder(string $value): bool {
        return $value !== '' && (strpos($value, '••') !== false || preg_match('/^\*+$/', $value) === 1);
    }

    /**
     * Save Stripe settings securely with strict prefix validation, SSL guard, and non-autoloaded persistence.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function save_settings(array $input): array|WP_Error {
        if (!current_user_can('manage_options') && !current_user_can('manage_woocommerce')) {
            return new WP_Error('forbidden', 'Administrator privileges required.', ['status' => 403]);
        }

        $current  = $this->get_settings();
        $enabled  = !empty($input['enabled']) && $input['enabled'] !== 'no' ? 'yes' : 'no';
        $testmode = (!isset($input['testmode']) || ($input['testmode'] !== 'no' && $input['testmode'] !== '0')) ? 'yes' : 'no';

        if ($testmode === 'no' && !is_ssl() && empty($input['allow_non_ssl_override'])) {
            Logger::security('stripe_live_mode_blocked_no_ssl', 'Blocked switching Stripe to Live Mode without active HTTPS/SSL.');
            return new WP_Error('ssl_required', 'Live Mode requires an active HTTPS/SSL certificate. Use Test Mode on local HTTP development.');
        }

        $fields = [
            'test_publishable_key' => ['prefix' => 'pk_test_', 'label' => 'Test Publishable Key', 'secret' => false],
            'test_secret_key'      => ['prefix' => 'sk_test_', 'label' => 'Test Secret Key', 'secret' => true],
            'test_webhook_secret'  => ['prefix' => 'whsec_', 'label' => 'Test Webhook Secret', 'secret' => true],
            'publishable_key'      => ['prefix' => 'pk_live_', 'label' => 'Live Publishable Key', 'secret' => false],
            'secret_key'           => ['prefix' => 'sk_live_', 'label' => 'Live Secret Key', 'secret' => true],
            'webhook_secret'       => ['prefix' => 'whsec_', 'label' => 'Live Webhook Secret', 'secret' => true],
        ];

        $next = $current;
        foreach ($fields as $key => $meta) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $val = trim(sanitize_text_field((string) $input[$key]));
            if ($meta['secret'] && self::is_masked_placeholder($val)) {
                // Keep existing secret untouched when placeholder wasn't changed
                continue;
            }
            if ($val !== '' && strpos($val, $meta['prefix']) !== 0) {
                return new WP_Error(
                    'invalid_stripe_key',
                    sprintf('%s must start with "%s".', $meta['label'], $meta['prefix'])
                );
            }
            $next[$key] = $val;
        }

        $next['enabled']                         = $enabled;
        $next['testmode']                        = $testmode;
        $next['capture']                         = !isset($input['capture']) || !empty($input['capture']) ? 'yes' : 'no';
        $next['saved_cards']                     = !isset($input['saved_cards']) || !empty($input['saved_cards']) ? 'yes' : 'no';
        $next['upe_checkout_experience_enabled'] = 'yes';
        if (empty($next['upe_checkout_experience_accepted_payments']) || !is_array($next['upe_checkout_experience_accepted_payments'])) {
            $next['upe_checkout_experience_accepted_payments'] = ['card'];
        } elseif (!in_array('card', $next['upe_checkout_experience_accepted_payments'], true)) {
            array_unshift($next['upe_checkout_experience_accepted_payments'], 'card');
        }

        if (isset($input['statement_descriptor'])) {
            $desc = strtoupper(preg_replace('/[^a-zA-Z0-9 \-_]/', '', sanitize_text_field((string) $input['statement_descriptor'])));
            $next['statement_descriptor'] = substr(trim($desc), 0, 22);
        }

        // Persist non-autoloaded so secrets stay out of global autoload cache
        if (get_option(self::OPTION_KEY, null) === null) {
            add_option(self::OPTION_KEY, $next, '', 'no');
        } else {
            update_option(self::OPTION_KEY, $next, false);
        }

        if (class_exists('\WC_Stripe') && method_exists(\WC_Stripe::get_instance(), 'update_settings')) {
            \WC_Stripe::get_instance()->update_settings($next);
        }
        if (function_exists('WC') && WC()->payment_gateways()) {
            WC()->payment_gateways()->payment_gateways = [];
            WC()->payment_gateways()->init();
        }

        Logger::security('stripe_settings_updated', 'Stripe payment gateway settings updated.', [
            'enabled'  => $enabled,
            'testmode' => $testmode,
            'has_keys' => $this->are_active_keys_configured($next),
        ]);

        return $this->get_status();
    }

    public function are_active_keys_configured(?array $cfg = null): bool {
        $cfg = $cfg ?? $this->get_settings();
        if (($cfg['testmode'] ?? 'yes') === 'yes') {
            return !empty($cfg['test_publishable_key']) && !empty($cfg['test_secret_key']);
        }
        return !empty($cfg['publishable_key']) && !empty($cfg['secret_key']);
    }

    public function get_status(): array {
        $cfg      = $this->get_settings();
        $testmode = ($cfg['testmode'] ?? 'yes') === 'yes';
        $enabled  = ($cfg['enabled'] ?? 'no') === 'yes';

        $plugin_active = class_exists('WC_Stripe') || function_exists('woocommerce_gateway_stripe');
        $webhook_url   = add_query_arg('wc-api', 'wc_stripe', home_url('/'));

        return [
            'plugin_active'           => $plugin_active,
            'plugin_version'          => defined('WC_STRIPE_VERSION') ? WC_STRIPE_VERSION : '',
            'enabled'                 => $enabled,
            'testmode'                => $testmode,
            'keys_configured'         => $this->are_active_keys_configured($cfg),
            'test_keys_ready'         => !empty($cfg['test_publishable_key']) && !empty($cfg['test_secret_key']),
            'live_keys_ready'         => !empty($cfg['publishable_key']) && !empty($cfg['secret_key']),
            'webhook_configured'      => $testmode ? !empty($cfg['test_webhook_secret']) : !empty($cfg['webhook_secret']),
            'webhook_url'             => $webhook_url,
            'ssl_ready'               => is_ssl(),
            'currency'                => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
            'test_publishable_key'    => (string) ($cfg['test_publishable_key'] ?? ''),
            'publishable_key'         => (string) ($cfg['publishable_key'] ?? ''),
            'masked_test_secret'      => self::mask_secret((string) ($cfg['test_secret_key'] ?? '')),
            'masked_live_secret'      => self::mask_secret((string) ($cfg['secret_key'] ?? '')),
            'masked_test_webhook'     => self::mask_secret((string) ($cfg['test_webhook_secret'] ?? '')),
            'masked_live_webhook'     => self::mask_secret((string) ($cfg['webhook_secret'] ?? '')),
            'statement_descriptor'    => (string) ($cfg['statement_descriptor'] ?? ''),
            'saved_cards'             => ($cfg['saved_cards'] ?? 'yes') === 'yes',
            'capture'                 => ($cfg['capture'] ?? 'yes') === 'yes',
        ];
    }

    /**
     * Protect Classic Checkout from automated card-testing floods.
     */
    public function guard_classic_checkout_rate_limit(): void {
        if (PHP_SAPI === 'cli' || (is_user_logged_in() && current_user_can('manage_options'))) {
            return;
        }
        $rl = RateLimiterFirewall::instance()->check_auth_rate_limit('checkout_card', 12, 600);
        if (is_wp_error($rl)) {
            Logger::security('checkout_card_rate_limited', 'Blocked excessive classic checkout attempts.');
            if (function_exists('wc_add_notice')) {
                wc_add_notice($rl->get_error_message(), 'error');
            }
        }
    }

    /**
     * Protect WooCommerce Store API Checkout & Stripe Intent endpoints from card-testing floods.
     */
    public function guard_store_api_checkout_rate_limit($result, $server, WP_REST_Request $request) {
        if ($result !== null || PHP_SAPI === 'cli') {
            return $result;
        }
        $method = strtoupper($request->get_method());
        if ($method !== 'POST') {
            return $result;
        }
        $route = $request->get_route();
        $is_checkout_route = strpos($route, '/wc/store/v1/checkout') !== false
            || strpos($route, '/wc-stripe/') !== false
            || strpos($route, '/aurum/v1/checkout/payment-intent') !== false
            || strpos($route, '/aurum/v1/checkout/finalize') !== false;
        if (!$is_checkout_route) {
            return $result;
        }
        if (is_user_logged_in() && current_user_can('manage_options')) {
            return $result;
        }

        $rl = RateLimiterFirewall::instance()->check_auth_rate_limit('checkout_card', 20, 600);
        if (is_wp_error($rl)) {
            Logger::security('store_api_checkout_rate_limited', 'Blocked excessive Store API / Stripe checkout attempts.', ['route' => $route]);
            return $rl;
        }
        return $result;
    }

    public function handle_stripe_payment_complete($order_id): void {
        if (!function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order($order_id);
        if (!$order instanceof WC_Order) {
            return;
        }
        $method = (string) $order->get_payment_method();
        if (strpos($method, 'stripe') === false) {
            return;
        }

        $order->update_meta_data('_jl_payment_verified', '1');
        $order->update_meta_data('_jl_verified_at', current_time('mysql'));
        $order->save();

        CacheManager::invalidate_finance();
        Logger::info(
            'stripe_payment_completed',
            sprintf('Stripe payment completed for Order #%s (%s %s).', $order->get_order_number(), $order->get_total(), $order->get_currency()),
            ['order_id' => (int) $order->get_id(), 'method' => $method, 'tx_id' => $order->get_transaction_id()],
            'order',
            (int) $order->get_id()
        );
    }

    public function handle_stripe_payment_failed($order_id, $order = null): void {
        if (!$order instanceof WC_Order && function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
        }
        if (!$order instanceof WC_Order) {
            return;
        }
        $method = (string) $order->get_payment_method();
        if (strpos($method, 'stripe') === false) {
            return;
        }
        Logger::security(
            'stripe_payment_failed',
            sprintf('Stripe card payment failed for Order #%s.', $order->get_order_number()),
            ['order_id' => (int) $order->get_id(), 'method' => $method],
            'order',
            (int) $order->get_id()
        );
    }

    /**
     * Admin AJAX endpoint: server-side Stripe API verification without exposing secret keys to client JS.
     */
    public function ajax_test_stripe_connection(): void {
        if (!current_user_can('manage_options') && !current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Unauthorized.'], 403);
        }
        check_ajax_referer('jl_stripe_admin_nonce', 'nonce');

        $cfg      = $this->get_settings();
        $testmode = ($cfg['testmode'] ?? 'yes') === 'yes';
        $sec_key  = $testmode ? (string) ($cfg['test_secret_key'] ?? '') : (string) ($cfg['secret_key'] ?? '');
        $pub_key  = $testmode ? (string) ($cfg['test_publishable_key'] ?? '') : (string) ($cfg['publishable_key'] ?? '');

        if ($sec_key === '' || $pub_key === '') {
            wp_send_json_error([
                'message' => sprintf('Please save your %s Publishable & Secret keys first.', $testmode ? 'Test' : 'Live'),
            ], 422);
        }

        $res = wp_remote_get('https://api.stripe.com/v1/account', [
            'timeout' => 12,
            'headers' => [
                'Authorization' => 'Bearer ' . $sec_key,
                'Accept'        => 'application/json',
            ],
        ]);

        if (is_wp_error($res)) {
            wp_send_json_error(['message' => 'Connection error: ' . $res->get_error_message()], 502);
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $body = json_decode((string) wp_remote_retrieve_body($res), true);
        if ($code !== 200 || !is_array($body) || empty($body['id'])) {
            $err_msg = is_array($body) && !empty($body['error']['message'])
                ? (string) $body['error']['message']
                : 'Stripe rejected the secret key.';
            Logger::security('stripe_connection_test_failed', 'Stripe API verification failed: ' . $err_msg);
            wp_send_json_error(['message' => $err_msg], 401);
        }

        Logger::info('stripe_connection_verified', sprintf('Verified Stripe %s account %s.', $testmode ? 'Test' : 'Live', $body['id']));
        wp_send_json_success([
            'mode'             => $testmode ? 'Test Mode' : 'Live Mode',
            'account_id'       => sanitize_text_field((string) $body['id']),
            'country'          => strtoupper(sanitize_text_field((string) ($body['country'] ?? ''))),
            'default_currency' => strtoupper(sanitize_text_field((string) ($body['default_currency'] ?? ''))),
            'charges_enabled'  => !empty($body['charges_enabled']),
            'message'          => sprintf(
                'Connected (%s) — Account %s (%s / %s)',
                $testmode ? 'Test Mode' : 'Live Mode',
                sanitize_text_field((string) $body['id']),
                strtoupper(sanitize_text_field((string) ($body['country'] ?? ''))),
                strtoupper(sanitize_text_field((string) ($body['default_currency'] ?? '')))
            ),
        ]);
    }
}
