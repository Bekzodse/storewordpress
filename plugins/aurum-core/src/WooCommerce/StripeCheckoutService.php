<?php
/**
 * AURUM Core — End-to-End Cart Sync, Stripe PaymentIntent Engine & Verified Order Finalizer
 *
 * Security & Reliability Controls:
 *  - Authoritative backend-only cart total calculation (never trusts client-submitted amounts).
 *  - Idempotent Stripe PaymentIntent creation & live amount synchronization per WooCommerce session.
 *  - Server-side Stripe PaymentIntent verification (status, amount, currency, charge, masked card)
 *    before finalizing any WooCommerce HPOS order or clearing the cart.
 *  - Duplicate-order & double-charge prevention via PaymentIntent lookup + idempotency keys.
 *  - Official Stripe-Signature HMAC-SHA256 webhook verification with replay-window protection.
 */

namespace Aurum\Core\WooCommerce;

use Aurum\Core\Cache\CacheManager;
use Aurum\Core\Logging\Logger;
use WC_Order;
use WC_Order_Item_Shipping;
use WP_Error;

if (!defined('ABSPATH')) {
    exit;
}

final class StripeCheckoutService {
    private const STRIPE_API_BASE = 'https://api.stripe.com/v1';

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Ensure WooCommerce frontend session, customer, and cart are initialized cleanly during REST calls.
     *
     * @return true|WP_Error
     */
    public function ensure_wc_cart(bool $ensure_cookie = false) {
        if (!function_exists('WC')) {
            return new WP_Error('woocommerce_missing', 'WooCommerce is not active.', ['status' => 500]);
        }

        if (null === WC()->cart || null === WC()->session) {
            if (function_exists('wc_load_cart')) {
                wc_load_cart();
            } else {
                WC()->frontend_includes();
                if (null === WC()->session) {
                    WC()->initialize_session();
                }
                if (null === WC()->customer) {
                    WC()->customer = new \WC_Customer(get_current_user_id(), true);
                }
                if (null === WC()->cart) {
                    WC()->initialize_cart();
                }
            }
        }

        if ($ensure_cookie && WC()->session && method_exists(WC()->session, 'has_session') && !WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }

        // In WP REST API calls, wp_loaded already fired before wc_load_cart(),
        // so explicitly hydrate WC()->cart from the WooCommerce session now.
        if (WC()->cart && method_exists(WC()->cart, 'get_cart')) {
            WC()->cart->get_cart();
        }

        return true;
    }

    /**
     * Build authoritative backend cart snapshot (items, quantities, coupons, totals, hash).
     *
     * @return array<string, mixed>|WP_Error
     */
    public function get_cart_snapshot() {
        $ready = $this->ensure_wc_cart(false);
        if (is_wp_error($ready)) {
            return $ready;
        }

        $cart = WC()->cart;
        $cart->calculate_totals();

        $items        = [];
        $hash_pieces  = [];
        $currency     = function_exists('get_woocommerce_currency') ? strtoupper(get_woocommerce_currency()) : 'USD';
        $symbol       = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol($currency), ENT_QUOTES, 'UTF-8') : '$';

        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            $product = $cart_item['data'] ?? null;
            if (!$product instanceof \WC_Product) {
                continue;
            }
            $qty        = max(1, (int) ($cart_item['quantity'] ?? 1));
            $pid        = (int) ($cart_item['product_id'] ?? $product->get_id());
            $vid        = (int) ($cart_item['variation_id'] ?? 0);
            $unit_price = (float) wc_get_price_to_display($product);
            $line_sub   = (float) ($cart_item['line_subtotal'] ?? ($unit_price * $qty));
            $line_tot   = (float) ($cart_item['line_total'] ?? $line_sub);
            $img_id     = $product->get_image_id();
            $img_url    = $img_id ? (string) wp_get_attachment_image_url($img_id, 'woocommerce_thumbnail') : (function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src() : '');
            $proba      = function_exists('jl_get_product_proba') ? jl_get_product_proba($product) : '';
            $max_qty    = $product->get_max_purchase_quantity();

            $items[] = [
                'cart_item_key' => (string) $cart_item_key,
                'product_id'    => $pid,
                'variation_id'  => $vid,
                'name'          => (string) $product->get_name(),
                'sku'           => (string) $product->get_sku(),
                'proba'         => $proba,
                'image'         => $img_url,
                'url'           => (string) $product->get_permalink(),
                'unit_price'    => round($unit_price, 2),
                'quantity'      => $qty,
                'max_qty'       => $max_qty > 0 ? $max_qty : 20,
                'line_subtotal' => round($line_sub, 2),
                'line_total'    => round($line_tot, 2),
            ];

            $hash_pieces[] = $cart_item_key . ':' . $pid . ':' . $vid . ':' . $qty . ':' . number_format($line_tot, 2, '.', '');
        }

        $coupons = [];
        foreach ($cart->get_applied_coupons() as $code) {
            $disc = (float) $cart->get_coupon_discount_amount($code, $cart->display_cart_ex_tax);
            $coupons[] = [
                'code'     => strtoupper((string) $code),
                'discount' => round($disc, 2),
            ];
            $hash_pieces[] = 'coupon:' . strtolower((string) $code) . ':' . number_format($disc, 2, '.', '');
        }

        $subtotal       = round((float) $cart->get_subtotal(), 2);
        $discount_total = round((float) $cart->get_discount_total(), 2);
        $shipping_total = round((float) $cart->get_shipping_total(), 2);
        $fee_total      = round((float) $cart->get_fee_total(), 2);
        $tax_total      = round((float) $cart->get_total_tax(), 2);
        $total          = round((float) $cart->get_total('edit'), 2);
        $amount_cents   = (int) round($total * 100);

        $hash_pieces[] = 'total:' . $amount_cents . ':' . $currency;
        $cart_hash     = substr(hash('sha256', implode('|', $hash_pieces)), 0, 24);

        return [
            'items'            => $items,
            'item_count'       => (int) $cart->get_cart_contents_count(),
            'subtotal'         => $subtotal,
            'discount_total'   => $discount_total,
            'shipping_total'   => $shipping_total,
            'fee_total'        => $fee_total,
            'tax_total'        => $tax_total,
            'total'            => $total,
            'amount_cents'     => $amount_cents,
            'total_formatted'  => $this->format_money($total, $symbol),
            'currency'         => $currency,
            'currency_symbol'  => $symbol,
            'coupons'          => $coupons,
            'cart_hash'        => $cart_hash,
            'needs_shipping'   => (bool) $cart->needs_shipping(),
            'cart_url'         => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/'),
            'checkout_url'     => function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/'),
            'shop_url'         => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/'),
        ];
    }

    /**
     * Add item to native WooCommerce cart cleanly without page reload.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function add_to_cart(array $input) {
        $ready = $this->ensure_wc_cart(true);
        if (is_wp_error($ready)) {
            return $ready;
        }

        $product_id   = absint($input['product_id'] ?? 0);
        $variation_id = absint($input['variation_id'] ?? 0);
        $quantity     = max(1, min(99, (int) ($input['quantity'] ?? 1)));
        $variation    = isset($input['variation']) && is_array($input['variation']) ? $input['variation'] : [];

        if ($product_id <= 0) {
            return new WP_Error('invalid_product', 'Please select a valid product.', ['status' => 422]);
        }

        $product = wc_get_product($variation_id > 0 ? $variation_id : $product_id);
        if (!$product instanceof \WC_Product || !$product->exists() || $product->get_status() !== 'publish') {
            return new WP_Error('product_not_found', 'This piece is currently unavailable.', ['status' => 404]);
        }
        if (!$product->is_purchasable()) {
            return new WP_Error('not_purchasable', 'This product cannot be purchased online.', ['status' => 422]);
        }
        if (!$product->is_in_stock()) {
            return new WP_Error('out_of_stock', 'This item is currently out of stock.', ['status' => 422]);
        }

        if (function_exists('wc_clear_notices')) {
            wc_clear_notices();
        }

        $sanitized_var = [];
        foreach ($variation as $vk => $vv) {
            $sanitized_var[sanitize_text_field((string) $vk)] = sanitize_text_field((string) $vv);
        }

        $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $sanitized_var);
        if (!$cart_item_key) {
            $msg = 'Unable to add this item to your cart.';
            if (function_exists('wc_get_notices')) {
                $errs = wc_get_notices('error');
                if (!empty($errs[0]['notice'])) {
                    $msg = wp_strip_all_tags((string) $errs[0]['notice']);
                }
                wc_clear_notices();
            }
            return new WP_Error('add_to_cart_failed', $msg, ['status' => 422]);
        }

        if (function_exists('wc_clear_notices')) {
            wc_clear_notices();
        }
        WC()->cart->calculate_totals();
        if (WC()->session && method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }

        $snapshot = $this->get_cart_snapshot();
        if (is_wp_error($snapshot)) {
            return $snapshot;
        }
        $snapshot['added_key']  = (string) $cart_item_key;
        $snapshot['added_name'] = (string) $product->get_name();
        return $snapshot;
    }

    /**
     * Update quantity or remove an item from the cart, keeping backend totals authoritative.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function update_cart_item(array $input) {
        $ready = $this->ensure_wc_cart(true);
        if (is_wp_error($ready)) {
            return $ready;
        }

        $key = sanitize_text_field((string) ($input['cart_item_key'] ?? ''));
        $qty = isset($input['quantity']) ? (int) $input['quantity'] : -1;

        if ($key === '' || !isset(WC()->cart->cart_contents[$key])) {
            return new WP_Error('item_not_found', 'Cart item no longer exists.', ['status' => 404]);
        }

        if ($qty <= 0) {
            WC()->cart->remove_cart_item($key);
        } else {
            $qty = min(99, $qty);
            WC()->cart->set_quantity($key, $qty, true);
        }

        WC()->cart->calculate_totals();
        if (WC()->session && method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }

        return $this->get_cart_snapshot();
    }

    /**
     * Apply or remove a coupon code cleanly on the backend.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function manage_coupon(array $input) {
        $ready = $this->ensure_wc_cart(true);
        if (is_wp_error($ready)) {
            return $ready;
        }

        $action = sanitize_key((string) ($input['action'] ?? 'apply'));
        $code   = trim(sanitize_text_field((string) ($input['code'] ?? '')));

        if ($code === '') {
            return new WP_Error('empty_coupon', 'Please enter a promo or welcome discount code.', ['status' => 422]);
        }

        if (function_exists('wc_clear_notices')) {
            wc_clear_notices();
        }

        if ($action === 'remove') {
            WC()->cart->remove_coupon($code);
            WC()->cart->calculate_totals();
            if (WC()->session && method_exists(WC()->session, 'save_data')) {
                WC()->session->save_data();
            }
            $snap            = $this->get_cart_snapshot();
            $snap['message'] = 'Promo code removed.';
            return $snap;
        }

        $ok = WC()->cart->apply_coupon($code);
        if (!$ok) {
            $msg = 'That promo code is not valid for this cart.';
            if (function_exists('wc_get_notices')) {
                $errs = wc_get_notices('error');
                if (!empty($errs[0]['notice'])) {
                    $msg = wp_strip_all_tags((string) $errs[0]['notice']);
                }
                wc_clear_notices();
            }
            return new WP_Error('invalid_coupon', $msg, ['status' => 422]);
        }

        if (function_exists('wc_clear_notices')) {
            wc_clear_notices();
        }
        WC()->cart->calculate_totals();
        if (WC()->session && method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }

        $snap            = $this->get_cart_snapshot();
        $snap['message'] = sprintf('Code %s applied!', strtoupper($code));
        return $snap;
    }

    /**
     * Create or update a Stripe PaymentIntent strictly from backend WooCommerce Cart totals.
     * Never accepts or trusts any client-supplied amount.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function create_or_update_payment_intent(array $input = []) {
        $cart = $this->get_cart_snapshot();
        if (is_wp_error($cart)) {
            return $cart;
        }
        if ((int) $cart['item_count'] <= 0 || (int) $cart['amount_cents'] <= 0) {
            return new WP_Error('empty_cart', 'Your cart is empty. Add an item before proceeding to payment.', ['status' => 422]);
        }
        if ((int) $cart['amount_cents'] < 50) {
            return new WP_Error('amount_too_small', 'Minimum Stripe card payment amount is $0.50 USD.', ['status' => 422]);
        }

        $stripe_cfg = StripeSecurityService::instance()->get_settings();
        $testmode   = ($stripe_cfg['testmode'] ?? 'yes') === 'yes';
        $secret_key = $testmode ? (string) ($stripe_cfg['test_secret_key'] ?? '') : (string) ($stripe_cfg['secret_key'] ?? '');
        $pub_key    = $testmode ? (string) ($stripe_cfg['test_publishable_key'] ?? '') : (string) ($stripe_cfg['publishable_key'] ?? '');

        if ($secret_key === '' || $pub_key === '') {
            return new WP_Error(
                'stripe_unconfigured',
                'Stripe card payments are not configured yet. Please add your Stripe API keys in WordPress Admin → Store Auth & Discount → Stripe Payments.',
                ['status' => 503]
            );
        }

        $currency       = strtolower((string) $cart['currency']);
        $amount_cents   = (int) $cart['amount_cents'];
        $capture_method = ($stripe_cfg['capture'] ?? 'yes') === 'yes' ? 'automatic' : 'manual';
        $email          = isset($input['email']) ? sanitize_email((string) $input['email']) : '';
        $customer_name  = isset($input['customer_name']) ? sanitize_text_field((string) $input['customer_name']) : '';

        $desc_parts = [];
        foreach (array_slice($cart['items'], 0, 3) as $it) {
            $desc_parts[] = $it['name'] . ' ×' . $it['quantity'];
        }
        $description = 'AURUM Fine Jewellery: ' . implode(', ', $desc_parts);
        if (count($cart['items']) > 3) {
            $description .= ' (+' . (count($cart['items']) - 3) . ' more)';
        }

        $metadata = [
            'site'      => home_url('/'),
            'cart_hash' => $cart['cart_hash'],
            'items'     => (string) $cart['item_count'],
            'user_id'   => (string) get_current_user_id(),
            'mode'      => $testmode ? 'test' : 'live',
        ];
        if ($customer_name !== '') {
            $metadata['customer_name'] = substr($customer_name, 0, 120);
        }

        $session_pi_id   = WC()->session ? (string) WC()->session->get('aurum_stripe_pi_id', '') : '';
        $session_pi_mode = WC()->session ? (string) WC()->session->get('aurum_stripe_pi_mode', '') : '';
        $current_mode    = $testmode ? 'test' : 'live';
        $force_new       = !empty($input['force_new']);

        // Try reusing & syncing an active session PaymentIntent so cart/quantity updates never orphan intents
        if (!$force_new && $session_pi_id !== '' && $session_pi_mode === $current_mode && strpos($session_pi_id, 'pi_') === 0) {
            $existing = $this->stripe_request('GET', '/payment_intents/' . rawurlencode($session_pi_id), [], $secret_key);
            if (!is_wp_error($existing) && !empty($existing['id']) && !empty($existing['client_secret'])) {
                $status = (string) ($existing['status'] ?? '');
                if (in_array($status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)) {
                    $needs_update = ((int) ($existing['amount'] ?? 0) !== $amount_cents)
                        || (strtolower((string) ($existing['currency'] ?? '')) !== $currency)
                        || (($existing['metadata']['cart_hash'] ?? '') !== $cart['cart_hash'])
                        || ($email !== '' && ($existing['receipt_email'] ?? '') !== $email);

                    if ($needs_update) {
                        $upd_payload = [
                            'amount'      => $amount_cents,
                            'currency'    => $currency,
                            'description' => substr($description, 0, 350),
                            'metadata'    => $metadata,
                        ];
                        if ($email !== '' && is_email($email)) {
                            $upd_payload['receipt_email'] = $email;
                        }
                        $updated = $this->stripe_request('POST', '/payment_intents/' . rawurlencode($session_pi_id), $upd_payload, $secret_key);
                        if (!is_wp_error($updated) && !empty($updated['client_secret'])) {
                            $existing = $updated;
                        }
                    }

                    if ((int) ($existing['amount'] ?? 0) === $amount_cents) {
                        return [
                            'payment_intent_id' => (string) $existing['id'],
                            'client_secret'     => (string) $existing['client_secret'],
                            'amount_cents'      => $amount_cents,
                            'amount_formatted'  => $cart['total_formatted'],
                            'currency'          => strtoupper($currency),
                            'cart_hash'         => $cart['cart_hash'],
                            'testmode'          => $testmode,
                            'reused'            => true,
                            'cart'              => $cart,
                        ];
                    }
                }
            }
        }

        // Create a fresh PaymentIntent with a deterministic session + cart_hash + epoch idempotency key
        $session_key = WC()->session && method_exists(WC()->session, 'get_customer_id')
            ? (string) WC()->session->get_customer_id()
            : 'guest_' . get_current_user_id();
        $attempt_seq = WC()->session ? (int) WC()->session->get('aurum_stripe_pi_seq', 0) : 0;
        if ($force_new) {
            $attempt_seq++;
            if (WC()->session) {
                WC()->session->set('aurum_stripe_pi_seq', $attempt_seq);
            }
        }
        $idem_key = 'aurum_pi_' . substr(hash('sha256', $session_key . '|' . $cart['cart_hash'] . '|' . $amount_cents . '|' . $current_mode . '|' . $attempt_seq), 0, 36);

        $payload = [
            'amount'                 => $amount_cents,
            'currency'               => $currency,
            'payment_method_types'   => ['card'],
            'capture_method'         => $capture_method,
            'description'            => substr($description, 0, 350),
            'metadata'               => $metadata,
        ];
        if ($email !== '' && is_email($email)) {
            $payload['receipt_email'] = $email;
        }
        if (!empty($stripe_cfg['statement_descriptor'])) {
            $payload['statement_descriptor_suffix'] = substr((string) $stripe_cfg['statement_descriptor'], 0, 22);
        }

        $created = $this->stripe_request('POST', '/payment_intents', $payload, $secret_key, $idem_key);
        if (is_wp_error($created)) {
            Logger::security('stripe_intent_create_failed', 'Stripe PaymentIntent creation failed: ' . $created->get_error_message(), [
                'amount_cents' => $amount_cents,
                'currency'     => $currency,
            ]);
            return $created;
        }

        if (empty($created['id']) || empty($created['client_secret'])) {
            return new WP_Error('stripe_invalid_response', 'Stripe did not return a valid PaymentIntent. Please try again.', ['status' => 502]);
        }

        if (WC()->session) {
            WC()->session->set('aurum_stripe_pi_id', (string) $created['id']);
            WC()->session->set('aurum_stripe_pi_mode', $current_mode);
            WC()->session->set('aurum_stripe_pi_hash', $cart['cart_hash']);
            if (method_exists(WC()->session, 'save_data')) {
                WC()->session->save_data();
            }
        }

        return [
            'payment_intent_id' => (string) $created['id'],
            'client_secret'     => (string) $created['client_secret'],
            'amount_cents'      => $amount_cents,
            'amount_formatted'  => $cart['total_formatted'],
            'currency'          => strtoupper($currency),
            'cart_hash'         => $cart['cart_hash'],
            'testmode'          => $testmode,
            'reused'            => false,
            'cart'              => $cart,
        ];
    }

    /**
     * Finalize WooCommerce HPOS Order ONLY after verified Stripe confirmation (or explicit COD).
     * Guarantees idempotency (never creates duplicate orders for the same PaymentIntent).
     *
     * @return array<string, mixed>|WP_Error
     */
    public function finalize_checkout(array $input) {
        $ready = $this->ensure_wc_cart(true);
        if (is_wp_error($ready)) {
            return $ready;
        }

        $method = sanitize_key((string) ($input['payment_method'] ?? 'stripe'));
        if (!in_array($method, ['stripe', 'cod'], true)) {
            $method = 'stripe';
        }

        $billing = $this->sanitize_billing($input['billing'] ?? $input);
        $field_errors = $this->validate_billing($billing);
        if (!empty($field_errors)) {
            return new WP_Error('validation_failed', 'Please complete all required billing and delivery fields.', [
                'status' => 422,
                'errors' => $field_errors,
            ]);
        }

        $order_note      = sanitize_textarea_field((string) ($input['order_note'] ?? ''));
        $cardholder_name = sanitize_text_field((string) ($input['cardholder_name'] ?? trim($billing['first_name'] . ' ' . $billing['last_name'])));

        if ($method === 'stripe') {
            $pi_id = trim(sanitize_text_field((string) ($input['payment_intent_id'] ?? '')));
            if ($pi_id === '' || strpos($pi_id, 'pi_') !== 0) {
                return new WP_Error('missing_payment_intent', 'Missing Stripe PaymentIntent reference. Please try submitting your payment again.', ['status' => 422]);
            }

            // Idempotency guard: if an order was already finalized for this PaymentIntent, return its receipt immediately
            $existing_order = $this->find_order_by_payment_intent($pi_id);
            if ($existing_order instanceof WC_Order) {
                $this->clear_cart_and_session_pi();
                return [
                    'duplicate' => true,
                    'receipt'   => $this->build_receipt_dto($existing_order),
                ];
            }

            $cart = $this->get_cart_snapshot();
            if (is_wp_error($cart)) {
                return $cart;
            }
            if ((int) $cart['item_count'] <= 0 || (int) $cart['amount_cents'] <= 0) {
                return new WP_Error('empty_cart', 'Your cart is empty.', ['status' => 422]);
            }

            $stripe_cfg = StripeSecurityService::instance()->get_settings();
            $testmode   = ($stripe_cfg['testmode'] ?? 'yes') === 'yes';
            $secret_key = $testmode ? (string) ($stripe_cfg['test_secret_key'] ?? '') : (string) ($stripe_cfg['secret_key'] ?? '');
            if ($secret_key === '') {
                return new WP_Error('stripe_unconfigured', 'Stripe secret key is not configured.', ['status' => 503]);
            }

            // Independently verify PaymentIntent state directly with Stripe's API
            $pi = $this->stripe_request(
                'GET',
                '/payment_intents/' . rawurlencode($pi_id) . '?expand[]=latest_charge&expand[]=payment_method',
                [],
                $secret_key
            );
            if (is_wp_error($pi)) {
                return new WP_Error('stripe_verify_failed', 'Could not verify payment with Stripe: ' . $pi->get_error_message(), ['status' => 502]);
            }

            $pi_status   = (string) ($pi['status'] ?? '');
            $pi_amount   = (int) ($pi['amount'] ?? 0);
            $pi_currency = strtoupper((string) ($pi['currency'] ?? ''));
            $pi_user_id  = (int) ($pi['metadata']['user_id'] ?? 0);
            $cur_user_id = get_current_user_id();

            if ($pi_user_id > 0 && $cur_user_id !== $pi_user_id) {
                Logger::security('stripe_intent_idor_blocked', "Blocked cross-user PaymentIntent {$pi_id} finalization (owner={$pi_user_id}, actor={$cur_user_id}).");
                return new WP_Error('forbidden', 'This payment session belongs to a different account.', ['status' => 403]);
            }

            if (!in_array($pi_status, ['succeeded', 'requires_capture'], true)) {
                $decline_msg = (string) ($pi['last_payment_error']['message'] ?? 'Your card payment has not completed yet. Please check your card details and try again.');
                Logger::security('stripe_finalize_unconfirmed', "Rejected finalizing unconfirmed PI {$pi_id} (status={$pi_status}).");
                return new WP_Error('payment_not_confirmed', $decline_msg, ['status' => 402]);
            }

            if (abs($pi_amount - (int) $cart['amount_cents']) > 1 || $pi_currency !== strtoupper((string) $cart['currency'])) {
                Logger::security('stripe_amount_mismatch', "PaymentIntent {$pi_id} amount ({$pi_amount} {$pi_currency}) != cart ({$cart['amount_cents']} {$cart['currency']}).");
                return new WP_Error(
                    'amount_mismatch',
                    'Your cart changed during checkout. Please review your order total and try again.',
                    ['status' => 409]
                );
            }

            // Extract verified charge & masked card metadata safely
            $charge       = is_array($pi['latest_charge'] ?? null) ? $pi['latest_charge'] : [];
            $charge_id    = (string) ($charge['id'] ?? (is_string($pi['latest_charge'] ?? null) ? $pi['latest_charge'] : ''));
            $pm_card      = $charge['payment_method_details']['card'] ?? ($pi['payment_method']['card'] ?? []);
            $card_brand   = strtolower(sanitize_text_field((string) ($pm_card['brand'] ?? 'card')));
            $card_last4   = preg_replace('/[^0-9]/', '', (string) ($pm_card['last4'] ?? ''));
            $card_exp_m   = (int) ($pm_card['exp_month'] ?? 0);
            $card_exp_y   = (int) ($pm_card['exp_year'] ?? 0);
            $card_exp_str = ($card_exp_m > 0 && $card_exp_y > 0) ? sprintf('%02d/%d', $card_exp_m, $card_exp_y) : '';
            $is_captured  = ($pi_status === 'succeeded');

            // Create native WooCommerce HPOS Order now that payment is verified
            $order = $this->create_wc_order_from_cart($billing, $order_note, 'stripe', 'Credit / Debit Card (Stripe)');
            if (is_wp_error($order)) {
                return $order;
            }

            $tx_ref = $charge_id !== '' ? $charge_id : $pi_id;
            $order->set_transaction_id($tx_ref);
            $order->update_meta_data('_stripe_intent_id', $pi_id);
            if ($charge_id !== '') {
                $order->update_meta_data('_stripe_charge_id', $charge_id);
            }
            $order->update_meta_data('_stripe_charge_captured', $is_captured ? 'yes' : 'no');
            $order->update_meta_data('_stripe_card_brand', $card_brand);
            $order->update_meta_data('_stripe_card_last4', $card_last4);
            $order->update_meta_data('_stripe_card_exp', $card_exp_str);
            $order->update_meta_data('_stripe_cardholder_name', $cardholder_name);
            $order->update_meta_data('_stripe_mode', $testmode ? 'test' : 'live');
            $order->update_meta_data('_jl_payment_verified', '1');
            $order->update_meta_data('_jl_verified_at', current_time('mysql'));
            $order->save();

            if ($is_captured) {
                $order->payment_complete($tx_ref);
                $order->add_order_note(sprintf(
                    'Stripe card payment verified & captured (PI: %s, Charge: %s, Card: %s •••• %s).',
                    $pi_id,
                    $charge_id ?: 'N/A',
                    strtoupper($card_brand),
                    $card_last4 ?: '****'
                ));
            } else {
                $order->update_status('on-hold', sprintf('Stripe card payment authorized awaiting capture (PI: %s).', $pi_id));
            }

            // Stamp WooCommerce Order ID back into Stripe PaymentIntent metadata for dashboard reconciliation
            $this->stripe_request('POST', '/payment_intents/' . rawurlencode($pi_id), [
                'description' => sprintf('AURUM Order #%s', $order->get_order_number()),
                'metadata'    => [
                    'order_id'     => (string) $order->get_id(),
                    'order_number' => (string) $order->get_order_number(),
                ],
            ], $secret_key);

            if (function_exists('jl_sync_payment_from_wc_order')) {
                jl_sync_payment_from_wc_order($order);
            }
            CacheManager::invalidate_finance();
            $this->clear_cart_and_session_pi();

            return [
                'duplicate' => false,
                'receipt'   => $this->build_receipt_dto(wc_get_order($order->get_id()) ?: $order),
            ];
        }

        // Cash on Delivery / Boutique Pickup path (with duplicate-click guard)
        $cart = $this->get_cart_snapshot();
        if (is_wp_error($cart)) {
            return $cart;
        }
        if ((int) $cart['item_count'] <= 0 || (int) $cart['amount_cents'] <= 0) {
            return new WP_Error('empty_cart', 'Your cart is empty.', ['status' => 422]);
        }

        $order = $this->create_wc_order_from_cart($billing, $order_note, 'cod', 'Cash on Delivery / Boutique Pickup');
        if (is_wp_error($order)) {
            return $order;
        }

        $order->update_status('processing', 'Order placed via AURUM Checkout (Cash on Delivery / Boutique Pickup).');
        if (function_exists('jl_sync_payment_from_wc_order')) {
            jl_sync_payment_from_wc_order($order);
        }
        CacheManager::invalidate_finance();
        $this->clear_cart_and_session_pi();

        return [
            'duplicate' => false,
            'receipt'   => $this->build_receipt_dto(wc_get_order($order->get_id()) ?: $order),
        ];
    }

    /**
     * Retrieve a verified receipt DTO by Order ID and WooCommerce Order Key.
     *
     * @return array<string, mixed>|WP_Error
     */
    public function get_verified_receipt(int $order_id, string $order_key) {
        if ($order_id <= 0 || $order_key === '' || !function_exists('wc_get_order')) {
            return new WP_Error('invalid_receipt', 'Receipt link is invalid.', ['status' => 404]);
        }
        $order = wc_get_order($order_id);
        if (!$order instanceof WC_Order) {
            return new WP_Error('not_found', 'Order not found.', ['status' => 404]);
        }
        if (!hash_equals((string) $order->get_order_key(), $order_key)) {
            return new WP_Error('forbidden', 'Invalid receipt authorization key.', ['status' => 403]);
        }
        $order_uid = (int) $order->get_user_id();
        if ($order_uid > 0 && is_user_logged_in() && $order_uid !== get_current_user_id() && !\Aurum\Core\Security\SecurityGuard::can('aurum_manage_orders')) {
            Logger::security('idor_receipt_blocked', sprintf('Blocked user #%d accessing receipt for order #%d owned by #%d.', get_current_user_id(), $order_id, $order_uid));
            return new WP_Error('forbidden', 'You do not have permission to view this receipt.', ['status' => 403]);
        }
        return $this->build_receipt_dto($order);
    }

    /**
     * Official Stripe-Signature HMAC-SHA256 webhook handler (safety net for async confirmations/refunds).
     *
     * @return array<string, mixed>|WP_Error
     */
    public function handle_stripe_webhook(string $raw_body, string $sig_header) {
        $cfg      = StripeSecurityService::instance()->get_settings();
        $testmode = ($cfg['testmode'] ?? 'yes') === 'yes';
        $secret   = $testmode ? (string) ($cfg['test_webhook_secret'] ?? '') : (string) ($cfg['webhook_secret'] ?? '');

        if ($secret === '' || $sig_header === '') {
            Logger::security('stripe_webhook_rejected', 'Rejected Stripe webhook: missing secret or Stripe-Signature header.');
            return new WP_Error('invalid_signature', 'Missing Stripe webhook signature or secret.', ['status' => 403]);
        }

        // Parse Stripe-Signature: t=timestamp,v1=hex_sig
        $ts   = 0;
        $sigs = [];
        foreach (explode(',', $sig_header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) === 2) {
                if ($kv[0] === 't') {
                    $ts = (int) $kv[1];
                } elseif ($kv[0] === 'v1') {
                    $sigs[] = $kv[1];
                }
            }
        }
        if ($ts <= 0 || empty($sigs) || abs(time() - $ts) > 300) {
            Logger::security('stripe_webhook_replay_rejected', 'Rejected Stripe webhook with invalid or expired timestamp.');
            return new WP_Error('invalid_signature', 'Invalid or expired Stripe webhook timestamp.', ['status' => 403]);
        }

        $expected = hash_hmac('sha256', $ts . '.' . $raw_body, $secret);
        $valid    = false;
        foreach ($sigs as $candidate) {
            if (hash_equals($expected, $candidate)) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            Logger::security('stripe_webhook_bad_sig', 'Rejected Stripe webhook with invalid HMAC-SHA256 signature.');
            return new WP_Error('invalid_signature', 'Invalid Stripe webhook signature.', ['status' => 403]);
        }

        $event = json_decode($raw_body, true);
        if (!is_array($event) || empty($event['type']) || empty($event['data']['object'])) {
            return new WP_Error('invalid_payload', 'Malformed Stripe event payload.', ['status' => 400]);
        }

        $type = (string) $event['type'];
        $obj  = (array) $event['data']['object'];
        $pi_id = ($type === 'charge.refunded')
            ? (string) ($obj['payment_intent'] ?? '')
            : (string) ($obj['id'] ?? '');

        $order = $pi_id !== '' ? $this->find_order_by_payment_intent($pi_id) : null;
        if (!$order instanceof WC_Order) {
            return ['received' => true, 'handled' => false, 'event' => $type];
        }

        if ($type === 'payment_intent.succeeded') {
            if (!$order->is_paid()) {
                $charge_id = (string) ($obj['latest_charge'] ?? $pi_id);
                $order->payment_complete($charge_id);
                $order->update_meta_data('_stripe_charge_captured', 'yes');
                $order->update_meta_data('_jl_payment_verified', '1');
                $order->update_meta_data('_jl_verified_at', current_time('mysql'));
                $order->add_order_note("Stripe webhook confirmed payment_intent.succeeded ({$pi_id}).");
                $order->save();
                CacheManager::invalidate_finance();
            }
        } elseif ($type === 'payment_intent.payment_failed') {
            if (!$order->is_paid() && $order->get_status() !== 'failed') {
                $err = (string) ($obj['last_payment_error']['message'] ?? 'Card declined');
                $order->update_status('failed', "Stripe webhook payment_intent.payment_failed: {$err}");
                CacheManager::invalidate_finance();
            }
        } elseif ($type === 'charge.refunded') {
            if ($order->get_status() !== 'refunded') {
                $order->update_status('refunded', 'Stripe webhook confirmed charge.refunded.');
                CacheManager::invalidate_finance();
            }
        }

        return ['received' => true, 'handled' => true, 'event' => $type, 'order_id' => $order->get_id()];
    }

    /**
     * Format clean Payment Confirmation / Receipt DTO for Step 3 UI.
     */
    public function build_receipt_dto(WC_Order $order): array {
        $currency = strtoupper((string) ($order->get_currency() ?: 'USD'));
        $symbol   = function_exists('get_woocommerce_currency_symbol')
            ? html_entity_decode(get_woocommerce_currency_symbol($currency), ENT_QUOTES, 'UTF-8')
            : '$';

        $items = [];
        foreach ($order->get_items() as $item) {
            $product = method_exists($item, 'get_product') ? $item->get_product() : null;
            $img_url = ($product && $product->get_image_id())
                ? (string) wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail')
                : (function_exists('wc_placeholder_img_src') ? wc_placeholder_img_src() : '');
            $items[] = [
                'name'     => (string) $item->get_name(),
                'quantity' => (int) $item->get_quantity(),
                'total'    => round((float) $item->get_total(), 2),
                'image'    => $img_url,
            ];
        }

        $brand = (string) $order->get_meta('_stripe_card_brand');
        $last4 = (string) $order->get_meta('_stripe_card_last4');
        $exp   = (string) $order->get_meta('_stripe_card_exp');
        $pi_id = (string) $order->get_meta('_stripe_intent_id');

        $paid_dt = $order->get_date_paid() ?: $order->get_date_created();
        $ts_iso  = $paid_dt ? $paid_dt->date('c') : current_time('c');
        $ts_disp = $paid_dt ? $paid_dt->date('M j, Y · H:i') : current_time('M j, Y · H:i');

        $addr_parts = array_filter([
            $order->get_billing_address_1(),
            $order->get_billing_address_2(),
            $order->get_billing_city(),
            $order->get_billing_state(),
            $order->get_billing_postcode(),
            $order->get_billing_country(),
        ]);

        $total    = round((float) $order->get_total(), 2);
        $subtotal = round((float) $order->get_subtotal(), 2);
        $discount = round((float) $order->get_discount_total(), 2);
        $shipping = round((float) $order->get_shipping_total(), 2);
        $method   = (string) $order->get_payment_method();
        $is_paid  = $order->is_paid() || (string) $order->get_meta('_jl_payment_verified') === '1';

        return [
            'order_id'             => (int) $order->get_id(),
            'order_number'         => (string) $order->get_order_number(),
            'order_key'            => (string) $order->get_order_key(),
            'status'               => (string) $order->get_status(),
            'payment_status'       => $method === 'stripe' ? ($is_paid ? 'Paid & Verified' : 'Authorized') : 'Confirmed (Pay on Delivery)',
            'is_paid'              => $is_paid,
            'amount_charged'       => $total,
            'amount_formatted'     => $this->format_money($total, $symbol),
            'subtotal_formatted'   => $this->format_money($subtotal, $symbol),
            'discount_total'       => $discount,
            'discount_formatted'   => $this->format_money($discount, $symbol),
            'shipping_total'       => $shipping,
            'shipping_formatted'   => $shipping > 0 ? $this->format_money($shipping, $symbol) : 'FREE',
            'currency'             => $currency,
            'payment_method'       => $method,
            'payment_method_title' => (string) $order->get_payment_method_title(),
            'card'                 => $last4 !== '' ? [
                'brand' => $brand !== '' ? strtoupper($brand) : 'CARD',
                'last4' => $last4,
                'exp'   => $exp,
            ] : null,
            'transaction_id'       => (string) ($order->get_transaction_id() ?: $pi_id),
            'payment_intent_id'    => $pi_id,
            'timestamp'            => $ts_disp,
            'timestamp_iso'        => $ts_iso,
            'billing_name'         => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
            'billing_email'        => (string) $order->get_billing_email(),
            'billing_phone'        => (string) $order->get_billing_phone(),
            'shipping_address'     => implode(', ', $addr_parts),
            'items'                => $items,
            'receipt_url'          => add_query_arg([
                'aurum_receipt' => (int) $order->get_id(),
                'key'           => (string) $order->get_order_key(),
            ], function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/')),
            'orders_url'           => function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : home_url('/my-account/orders/'),
            'shop_url'             => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/'),
        ];
    }

    /**
     * Build a native WooCommerce HPOS order from the active WC()->cart.
     *
     * @return WC_Order|WP_Error
     */
    private function create_wc_order_from_cart(array $billing, string $order_note, string $method_id, string $method_title) {
        $cart  = WC()->cart;
        $order = wc_create_order([
            'customer_id' => get_current_user_id(),
            'created_via' => 'aurum_stripe_checkout',
        ]);
        if (is_wp_error($order) || !$order instanceof WC_Order) {
            return new WP_Error('order_create_failed', 'Could not create order in database. Please contact support.', ['status' => 500]);
        }

        foreach ($cart->get_cart() as $cart_item) {
            $product = $cart_item['data'] ?? null;
            if (!$product instanceof \WC_Product) {
                continue;
            }
            $order->add_product($product, max(1, (int) ($cart_item['quantity'] ?? 1)), [
                'subtotal' => (float) ($cart_item['line_subtotal'] ?? 0),
                'total'    => (float) ($cart_item['line_total'] ?? 0),
            ]);
        }

        foreach ($cart->get_applied_coupons() as $coupon_code) {
            $order->apply_coupon($coupon_code);
        }

        if ($cart->needs_shipping()) {
            $shipping_item = new WC_Order_Item_Shipping();
            $shipping_total = (float) $cart->get_shipping_total();
            $shipping_item->set_method_title($shipping_total > 0 ? 'Insured Courier Delivery' : 'Complimentary Insured Express Delivery');
            $shipping_item->set_method_id($shipping_total > 0 ? 'flat_rate' : 'free_shipping');
            $shipping_item->set_total($shipping_total);
            $order->add_item($shipping_item);
        }

        $order->set_address($billing, 'billing');
        $order->set_address($billing, 'shipping');
        $order->set_currency(function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD');
        $order->set_payment_method($method_id);
        $order->set_payment_method_title($method_title);
        if ($order_note !== '') {
            $order->set_customer_note($order_note);
        }
        $order->calculate_totals();
        $order->save();

        // Sync customer address fields for logged-in users cleanly
        if (is_user_logged_in()) {
            $uid = get_current_user_id();
            foreach (['first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'] as $fk) {
                if (!empty($billing[$fk])) {
                    update_user_meta($uid, 'billing_' . $fk, $billing[$fk]);
                    update_user_meta($uid, 'shipping_' . $fk, $billing[$fk]);
                }
            }
            if (!empty($billing['phone'])) {
                \Aurum\Core\Auth\PhoneNormalizer::sync_user_phone($uid, $billing['phone']);
            }
        }

        return $order;
    }

    private function find_order_by_payment_intent(string $pi_id): ?WC_Order {
        if ($pi_id === '' || !function_exists('wc_get_orders')) {
            return null;
        }
        $orders = wc_get_orders([
            'limit'      => 1,
            'meta_key'   => '_stripe_intent_id',
            'meta_value' => $pi_id,
            'return'     => 'objects',
        ]);
        if (is_array($orders) && !empty($orders[0]) && $orders[0] instanceof WC_Order) {
            return $orders[0];
        }
        return null;
    }

    private function clear_cart_and_session_pi(): void {
        if (function_exists('WC') && WC()->cart) {
            WC()->cart->empty_cart();
        }
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('aurum_stripe_pi_id', '');
            WC()->session->set('aurum_stripe_pi_hash', '');
            WC()->session->set('aurum_stripe_pi_mode', '');
            if (method_exists(WC()->session, 'save_data')) {
                WC()->session->save_data();
            }
        }
    }

    private function sanitize_billing(array $raw): array {
        $phone_raw = trim(sanitize_text_field((string) ($raw['phone'] ?? '')));
        $phone_out = $phone_raw;
        if ($phone_raw !== '') {
            $p_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize($phone_raw);
            if ($p_norm['valid'] && !$p_norm['empty']) {
                $phone_out = $p_norm['display'];
            }
        }
        return [
            'first_name' => trim(sanitize_text_field((string) ($raw['first_name'] ?? ''))),
            'last_name'  => trim(sanitize_text_field((string) ($raw['last_name'] ?? ''))),
            'email'      => strtolower(trim(sanitize_email((string) ($raw['email'] ?? '')))),
            'phone'      => $phone_out,
            'address_1'  => trim(sanitize_text_field((string) ($raw['address_1'] ?? ''))),
            'address_2'  => trim(sanitize_text_field((string) ($raw['address_2'] ?? ''))),
            'city'       => trim(sanitize_text_field((string) ($raw['city'] ?? ''))),
            'state'      => trim(sanitize_text_field((string) ($raw['state'] ?? ''))),
            'postcode'   => trim(sanitize_text_field((string) ($raw['postcode'] ?? ''))),
            'country'    => strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', (string) ($raw['country'] ?? 'UZ')), 0, 2)) ?: 'UZ',
        ];
    }

    private function validate_billing(array $b): array {
        $errors = [];
        if ($b['email'] === '' || !is_email($b['email'])) {
            $errors['email'] = 'Please enter a valid email address for your receipt.';
        }
        if (mb_strlen($b['first_name']) < 2) {
            $errors['first_name'] = 'Please enter your first name.';
        }
        if (mb_strlen($b['last_name']) < 2) {
            $errors['last_name'] = 'Please enter your last name.';
        }
        if ($b['phone'] !== '') {
            $p_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize($b['phone']);
            if (!$p_norm['valid']) {
                $errors['phone'] = $p_norm['error'];
            }
        }
        if (mb_strlen($b['address_1']) < 3) {
            $errors['address_1'] = 'Please enter your street delivery address.';
        }
        if (mb_strlen($b['city']) < 2) {
            $errors['city'] = 'Please enter your city.';
        }
        return $errors;
    }

    /**
     * Execute a server-side Stripe REST API request with friendly error translation.
     *
     * @return array<string, mixed>|WP_Error
     */
    private function stripe_request(string $method, string $path, array $body, string $secret_key, string $idempotency_key = '') {
        $headers = [
            'Authorization'  => 'Bearer ' . $secret_key,
            'Accept'         => 'application/json',
            'Stripe-Version' => '2024-06-20',
        ];
        if ($idempotency_key !== '') {
            $headers['Idempotency-Key'] = $idempotency_key;
        }

        $args = [
            'method'  => strtoupper($method),
            'timeout' => 20,
            'headers' => $headers,
        ];
        if (!empty($body) && strtoupper($method) === 'POST') {
            $args['body'] = http_build_query($body);
            $args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
        }

        $res = wp_remote_request(self::STRIPE_API_BASE . $path, $args);
        if (is_wp_error($res)) {
            return new WP_Error(
                'stripe_network_error',
                'Could not reach Stripe payment servers. Please check your connection and try again.',
                ['status' => 502]
            );
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $data = json_decode((string) wp_remote_retrieve_body($res), true);

        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $err_code = is_array($data) && !empty($data['error']['code']) ? (string) $data['error']['code'] : 'stripe_api_error';
            $err_msg  = is_array($data) && !empty($data['error']['message'])
                ? (string) $data['error']['message']
                : 'Stripe could not process this request. Please try again.';
            return new WP_Error($err_code, $this->friendly_stripe_error($err_code, $err_msg), ['status' => $code >= 400 ? $code : 502]);
        }

        return $data;
    }

    private function friendly_stripe_error(string $code, string $fallback): string {
        $map = [
            'card_declined'        => 'Your card was declined by your bank. Please try another card or contact your card issuer.',
            'insufficient_funds'   => 'Your card has insufficient funds for this purchase. Please try another card.',
            'expired_card'         => 'This card has expired. Please check the expiration date or use a different card.',
            'incorrect_cvc'        => 'The security code (CVC) is incorrect. Please check the 3- or 4-digit code on your card.',
            'incorrect_number'     => 'The card number is incorrect. Please double-check the digits.',
            'processing_error'     => 'A temporary error occurred while processing your card. Please try again in a moment.',
            'api_key_expired'      => 'Stripe API configuration needs attention. Please contact the store administrator.',
        ];
        return $map[$code] ?? $fallback;
    }

    private function format_money(float $amount, string $symbol = '$'): string {
        return $symbol . number_format($amount, 2, '.', ',');
    }
}
