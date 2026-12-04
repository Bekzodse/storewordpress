<?php
/**
 * AURUM Store — Redesigned 3-Step Cart → Stripe Elements Checkout → Confirmation Receipt UI
 *
 * Features:
 *  - Visual 3-step progress indicator (1. Cart → 2. Payment → 3. Confirmation) across Cart & Checkout
 *  - Structured 2-column checkout (Billing + Split Stripe Elements on left, sticky Order Summary on right)
 *  - PCI-DSS compliant Stripe.js v3 Elements (CardNumber, CardExpiry, CardCvc) styled with AURUM's theme
 *  - Live automatic card brand detection, inline validation, exact charge CTA ("Pay $XX.XX"), & Test Mode helper
 *  - Animated SVG confirmation receipt view with Order ID, charged amount, masked card info, & timestamp
 */

if (!defined('ABSPATH')) {
    exit;
}

// Allow viewing a verified confirmation receipt at /checkout/?aurum_receipt=<id>&key=<key> even after cart is emptied
add_filter('woocommerce_checkout_redirect_empty_cart', 'jl_allow_checkout_receipt_when_cart_empty', 20);
function jl_allow_checkout_receipt_when_cart_empty($redirect) {
    if (!empty($_GET['aurum_receipt']) && !empty($_GET['key'])) {
        return false;
    }
    return $redirect;
}

// Enqueue Stripe.js v3 & dedicated AURUM Checkout engine strictly on the Checkout page
add_action('wp_enqueue_scripts', 'jl_enqueue_stripe_checkout_assets', 40);
function jl_enqueue_stripe_checkout_assets(): void {
    if (is_admin() || !function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received')) {
        return;
    }

    // Prevent legacy WooCommerce Stripe Blocks / OCE scripts from colliding with our clean Stripe.js v3 Elements flow
    wp_dequeue_script('wc-stripe-blocks-integration');
    wp_dequeue_script('wc-stripe-upe-classic');
    wp_dequeue_script('wc-stripe-express-checkout');
    wp_dequeue_script('wc-stripe-payment-request');
    wp_dequeue_style('wc-stripe-blocks-checkout-style');
    wp_dequeue_style('wc-stripe-express-checkout-style');

    $stripe_svc = class_exists('\Aurum\Core\WooCommerce\StripeSecurityService')
        ? \Aurum\Core\WooCommerce\StripeSecurityService::instance()
        : null;
    $status = $stripe_svc ? $stripe_svc->get_status() : [];

    $testmode = !isset($status['testmode']) || !empty($status['testmode']);
    $pub_key  = $testmode
        ? (string) ($status['test_publishable_key'] ?? '')
        : (string) ($status['publishable_key'] ?? '');
    $stripe_ready = !empty($status['enabled']) && !empty($status['keys_configured']) && $pub_key !== '';

    if ($stripe_ready) {
        wp_enqueue_script('aurum-stripe-v3', 'https://js.stripe.com/v3/', [], null, true);
    }

    $js_path = get_stylesheet_directory() . '/assets/js/stripe-checkout.js';
    $js_ver  = file_exists($js_path) ? (string) filemtime($js_path) : '2.0.0';
    $deps    = $stripe_ready ? ['aurum-stripe-v3'] : [];
    wp_enqueue_script('jl-stripe-checkout-js', get_stylesheet_directory_uri() . '/assets/js/stripe-checkout.js', $deps, $js_ver, true);

    $checkout_svc = class_exists('\Aurum\Core\WooCommerce\StripeCheckoutService')
        ? \Aurum\Core\WooCommerce\StripeCheckoutService::instance()
        : null;
    $initial_cart = $checkout_svc ? $checkout_svc->get_cart_snapshot() : null;
    if (is_wp_error($initial_cart)) {
        $initial_cart = null;
    }

    $initial_receipt = null;
    if ($checkout_svc && !empty($_GET['aurum_receipt']) && !empty($_GET['key'])) {
        $rec = $checkout_svc->get_verified_receipt(
            absint($_GET['aurum_receipt']),
            sanitize_text_field(wp_unslash((string) $_GET['key']))
        );
        if (!is_wp_error($rec)) {
            $initial_receipt = $rec;
        }
    }

    wp_localize_script('jl-stripe-checkout-js', 'jlCheckoutConfig', [
        'restUrl'        => esc_url_raw(rest_url('aurum/v1')),
        'restNonce'      => wp_create_nonce('wp_rest'),
        'publishableKey' => $pub_key,
        'stripeReady'    => $stripe_ready,
        'testmode'       => $testmode,
        'currency'       => (string) ($status['currency'] ?? 'USD'),
        'cartUrl'        => esc_url_raw(function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/')),
        'checkoutUrl'    => esc_url_raw(function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/')),
        'shopUrl'        => esc_url_raw(function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/')),
        'ordersUrl'      => esc_url_raw(function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : home_url('/my-account/orders/')),
        'initialCart'    => $initial_cart,
        'initialReceipt' => $initial_receipt,
    ]);
}

/**
 * Render the 3-step visual progress bar: 1. Cart → 2. Payment → 3. Confirmation.
 */
function jl_render_checkout_stepper_html(int $active_step = 1): string {
    $cart_url     = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
    $checkout_url = function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/');
    $steps        = [
        1 => ['label' => 'Cart', 'sub' => 'Review selection', 'url' => $cart_url],
        2 => ['label' => 'Payment', 'sub' => 'Card & delivery', 'url' => $checkout_url],
        3 => ['label' => 'Confirmation', 'sub' => 'Verified receipt', 'url' => ''],
    ];

    $check_svg = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';

    ob_start();
    ?>
    <nav class="jl-co-stepper" id="jlCheckoutStepper" aria-label="Checkout progress" data-active-step="<?php echo (int) $active_step; ?>">
        <ol class="jl-co-stepper__list">
            <?php foreach ($steps as $num => $meta) :
                $is_done   = $num < $active_step;
                $is_active = $num === $active_step;
                $cls       = 'jl-co-step';
                if ($is_done) {
                    $cls .= ' is-done';
                } elseif ($is_active) {
                    $cls .= ' is-active';
                }
                $is_link = $is_done && $meta['url'] !== '' && $active_step < 3;
            ?>
                <li class="<?php echo esc_attr($cls); ?>" data-step="<?php echo (int) $num; ?>" <?php echo $is_active ? 'aria-current="step"' : ''; ?>>
                    <?php if ($is_link) : ?>
                        <a href="<?php echo esc_url($meta['url']); ?>" class="jl-co-step__inner">
                    <?php else : ?>
                        <div class="jl-co-step__inner">
                    <?php endif; ?>
                            <span class="jl-co-step__circle" aria-hidden="true">
                                <span class="jl-co-step__num"><?php echo (int) $num; ?></span>
                                <span class="jl-co-step__check"><?php echo $check_svg; ?></span>
                            </span>
                            <span class="jl-co-step__text">
                                <span class="jl-co-step__label"><?php echo esc_html($meta['label']); ?></span>
                                <span class="jl-co-step__sub"><?php echo esc_html($meta['sub']); ?></span>
                            </span>
                    <?php if ($is_link) : ?>
                        </a>
                    <?php else : ?>
                        </div>
                    <?php endif; ?>
                </li>
                <?php if ($num < 3) : ?>
                    <li class="jl-co-step__connector <?php echo $num < $active_step ? 'is-filled' : ''; ?>" data-connector="<?php echo (int) $num; ?>" aria-hidden="true"></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ol>
    </nav>
    <?php
    return (string) ob_get_clean();
}

/**
 * Prepend Step 1 Progress Indicator onto the WooCommerce Cart block.
 */
add_filter('render_block', 'jl_enhance_cart_and_checkout_blocks', 12, 2);
function jl_enhance_cart_and_checkout_blocks($block_content, $block) {
    if (is_admin() || !is_array($block)) {
        return $block_content;
    }

    $name = (string) ($block['blockName'] ?? '');

    if ($name === 'woocommerce/cart' && function_exists('is_cart') && is_cart()) {
        static $cart_stepper_rendered = false;
        if ($cart_stepper_rendered) {
            return $block_content;
        }
        $cart_stepper_rendered = true;
        return '<div class="jl-cart-stepper-wrap">' . jl_render_checkout_stepper_html(1) . '</div>' . $block_content;
    }

    if ($name === 'woocommerce/checkout' && function_exists('is_checkout') && is_checkout() && !is_wc_endpoint_url('order-received')) {
        static $checkout_rendered = false;
        if ($checkout_rendered) {
            return $block_content;
        }
        $checkout_rendered = true;
        return jl_render_custom_stripe_checkout_html();
    }

    return $block_content;
}

// Fallback support if a site switches Checkout page to classic [woocommerce_checkout] shortcode
add_action('woocommerce_before_checkout_form', 'jl_render_classic_checkout_stepper_fallback', 5);
function jl_render_classic_checkout_stepper_fallback(): void {
    if (!function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received')) {
        return;
    }
    echo jl_render_checkout_stepper_html(2);
}

/**
 * Render the complete 2-column AURUM Stripe Checkout + Confirmation Receipt experience.
 */
function jl_render_custom_stripe_checkout_html(): string {
    $checkout_svc = class_exists('\Aurum\Core\WooCommerce\StripeCheckoutService')
        ? \Aurum\Core\WooCommerce\StripeCheckoutService::instance()
        : null;
    $stripe_svc = class_exists('\Aurum\Core\WooCommerce\StripeSecurityService')
        ? \Aurum\Core\WooCommerce\StripeSecurityService::instance()
        : null;

    $status       = $stripe_svc ? $stripe_svc->get_status() : [];
    $stripe_ready = !empty($status['enabled']) && !empty($status['keys_configured']);
    $testmode     = !isset($status['testmode']) || !empty($status['testmode']);

    // Check if rendering a verified receipt directly via URL
    $receipt = null;
    if ($checkout_svc && !empty($_GET['aurum_receipt']) && !empty($_GET['key'])) {
        $rec = $checkout_svc->get_verified_receipt(
            absint($_GET['aurum_receipt']),
            sanitize_text_field(wp_unslash((string) $_GET['key']))
        );
        if (!is_wp_error($rec)) {
            $receipt = $rec;
        }
    }

    $cart = (!$receipt && $checkout_svc) ? $checkout_svc->get_cart_snapshot() : null;
    if (is_wp_error($cart)) {
        $cart = null;
    }

    $active_step = $receipt ? 3 : 2;
    $shop_url    = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
    $cart_url    = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
    $orders_url  = function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : home_url('/my-account/orders/');

    // Pre-fill billing defaults cleanly for logged-in customers
    $defaults = [
        'email'      => '',
        'first_name' => '',
        'last_name'  => '',
        'phone'      => '',
        'address_1'  => '',
        'address_2'  => '',
        'city'       => '',
        'state'      => '',
        'postcode'   => '',
        'country'    => 'UZ',
    ];
    if (is_user_logged_in()) {
        $u                      = wp_get_current_user();
        $uid                    = (int) $u->ID;
        $defaults['email']      = (string) ($u->user_email ?: get_user_meta($uid, 'billing_email', true));
        $defaults['first_name'] = (string) (get_user_meta($uid, 'billing_first_name', true) ?: get_user_meta($uid, 'first_name', true));
        $defaults['last_name']  = (string) (get_user_meta($uid, 'billing_last_name', true) ?: get_user_meta($uid, 'last_name', true));
        $defaults['phone']      = (string) get_user_meta($uid, 'billing_phone', true);
        $defaults['address_1']  = (string) get_user_meta($uid, 'billing_address_1', true);
        $defaults['address_2']  = (string) get_user_meta($uid, 'billing_address_2', true);
        $defaults['city']       = (string) get_user_meta($uid, 'billing_city', true);
        $defaults['state']      = (string) get_user_meta($uid, 'billing_state', true);
        $defaults['postcode']   = (string) get_user_meta($uid, 'billing_postcode', true);
        $saved_country          = (string) get_user_meta($uid, 'billing_country', true);
        if ($saved_country !== '') {
            $defaults['country'] = strtoupper($saved_country);
        }
    }

    $countries = [
        'UZ' => 'Uzbekistan',
        'US' => 'United States',
        'GB' => 'United Kingdom',
        'AE' => 'United Arab Emirates',
        'KZ' => 'Kazakhstan',
        'KG' => 'Kyrgyzstan',
        'TJ' => 'Tajikistan',
        'TR' => 'Turkey',
        'DE' => 'Germany',
        'FR' => 'France',
        'IT' => 'Italy',
        'CH' => 'Switzerland',
        'CA' => 'Canada',
        'SG' => 'Singapore',
        'JP' => 'Japan',
        'KR' => 'South Korea',
        'RU' => 'Russia',
    ];

    $total_formatted = ($cart && !empty($cart['total_formatted'])) ? (string) $cart['total_formatted'] : '$0.00';
    $items           = ($cart && !empty($cart['items']) && is_array($cart['items'])) ? $cart['items'] : [];
    $coupons         = ($cart && !empty($cart['coupons']) && is_array($cart['coupons'])) ? $cart['coupons'] : [];
    $subtotal        = $cart ? (float) ($cart['subtotal'] ?? 0) : 0.0;
    $discount_total  = $cart ? (float) ($cart['discount_total'] ?? 0) : 0.0;
    $shipping_total  = $cart ? (float) ($cart['shipping_total'] ?? 0) : 0.0;
    $is_empty_cart   = !$receipt && empty($items);

    ob_start();
    ?>
    <section class="jl-co-shell" id="jlCheckoutShell" data-stage="<?php echo $receipt ? 'receipt' : ($is_empty_cart ? 'empty' : 'checkout'); ?>">
        <?php echo jl_render_checkout_stepper_html($active_step); ?>

        <!-- Empty Cart State (if all items removed on Checkout) -->
        <div class="jl-co-empty <?php echo $is_empty_cart ? 'is-visible' : ''; ?>" id="jlCheckoutEmpty" <?php echo $is_empty_cart ? '' : 'hidden'; ?>>
            <div class="jl-co-empty__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
            </div>
            <h2>Your shopping bag is empty</h2>
            <p>Explore our certified 585 &amp; 750 gold jewellery collection to add pieces to your bag.</p>
            <a href="<?php echo esc_url($shop_url); ?>" class="jl-co-primary-btn jl-co-primary-btn--inline">Explore Collection →</a>
        </div>

        <!-- Step 2: Structured 2-Column Checkout Form & Sticky Order Summary -->
        <div class="jl-co-grid <?php echo (!$receipt && !$is_empty_cart) ? 'is-visible' : ''; ?>" id="jlCheckoutStage" <?php echo ($receipt || $is_empty_cart) ? 'hidden' : ''; ?>>
            <div class="jl-co-main">
                <form id="jlStripeCheckoutForm" class="checkout jl-co-form" method="post" novalidate>
                    <!-- Global Alert Banner for Stripe / Network / Validation Errors -->
                    <div class="jl-co-alert" id="jlCheckoutAlert" role="alert" aria-live="assertive" hidden>
                        <span class="jl-co-alert__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        </span>
                        <div class="jl-co-alert__body">
                            <strong id="jlCheckoutAlertTitle">Payment could not be completed</strong>
                            <p id="jlCheckoutAlertMsg"></p>
                        </div>
                    </div>

                    <!-- Card 1: Contact & Delivery Information -->
                    <div class="jl-co-card">
                        <div class="jl-co-card__head">
                            <div>
                                <span class="jl-co-card__eyebrow">Step 2.1</span>
                                <h2>Contact &amp; Delivery Details</h2>
                            </div>
                            <a href="<?php echo esc_url($cart_url); ?>" class="jl-co-back-cart">← Edit Cart</a>
                        </div>

                        <div class="jl-co-fields-grid">
                            <div class="jl-co-field jl-co-field--full" data-field="email">
                                <label for="jlCoEmail">Email Address <span class="req">*</span></label>
                                <input type="email" id="jlCoEmail" name="email" autocomplete="email" placeholder="you@example.com" value="<?php echo esc_attr($defaults['email']); ?>" required>
                                <span class="jl-co-field__hint">Your order confirmation &amp; verified payment receipt will be sent here.</span>
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>

                            <div class="jl-co-field" data-field="first_name">
                                <label for="jlCoFirstName">First Name <span class="req">*</span></label>
                                <input type="text" id="jlCoFirstName" name="first_name" autocomplete="given-name" placeholder="First name" value="<?php echo esc_attr($defaults['first_name']); ?>" required>
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>

                            <div class="jl-co-field" data-field="last_name">
                                <label for="jlCoLastName">Last Name <span class="req">*</span></label>
                                <input type="text" id="jlCoLastName" name="last_name" autocomplete="family-name" placeholder="Last name" value="<?php echo esc_attr($defaults['last_name']); ?>" required>
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>

                            <div class="jl-co-field" data-field="country">
                                <label for="jlCoCountry">Country / Region <span class="req">*</span></label>
                                <select id="jlCoCountry" name="country" autocomplete="country">
                                    <?php foreach ($countries as $code => $label) : ?>
                                        <option value="<?php echo esc_attr($code); ?>" <?php selected($defaults['country'], $code); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>

                            <div class="jl-co-field" data-field="phone">
                                <label for="jlCoPhone">Phone Number <span class="opt">(optional)</span></label>
                                <input type="tel" id="jlCoPhone" name="phone" autocomplete="tel" placeholder="+998 90 123 45 67" value="<?php echo esc_attr($defaults['phone']); ?>">
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>

                            <div class="jl-co-field jl-co-field--full" data-field="address_1">
                                <label for="jlCoAddress1">Street Address <span class="req">*</span></label>
                                <input type="text" id="jlCoAddress1" name="address_1" autocomplete="address-line1" placeholder="House number and street name" value="<?php echo esc_attr($defaults['address_1']); ?>" required>
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>

                            <div class="jl-co-field" data-field="city">
                                <label for="jlCoCity">City <span class="req">*</span></label>
                                <input type="text" id="jlCoCity" name="city" autocomplete="address-level2" placeholder="Tashkent" value="<?php echo esc_attr($defaults['city']); ?>" required>
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>

                            <div class="jl-co-field" data-field="postcode">
                                <label for="jlCoPostcode">Postal / ZIP Code <span class="opt">(optional)</span></label>
                                <input type="text" id="jlCoPostcode" name="postcode" autocomplete="postal-code" placeholder="100000" value="<?php echo esc_attr($defaults['postcode']); ?>">
                                <span class="jl-co-field__err" role="alert"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Card 2: Payment Method & Stripe Card Entry -->
                    <div class="jl-co-card jl-co-card--payment">
                        <div class="jl-co-card__head">
                            <div>
                                <span class="jl-co-card__eyebrow">Step 2.2</span>
                                <h2>Payment Method</h2>
                            </div>
                            <span class="jl-co-secure-pill">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                Encrypted &amp; Secure
                            </span>
                        </div>

                        <!-- Payment Method Selector -->
                        <div class="jl-co-methods" role="radiogroup" aria-label="Choose payment method">
                            <label class="jl-co-method-opt <?php echo $stripe_ready ? 'is-selected' : ''; ?>">
                                <input type="radio" name="jl_payment_method" value="stripe" <?php checked(true, $stripe_ready); ?> <?php disabled(false, $stripe_ready); ?>>
                                <span class="jl-co-method-opt__radio" aria-hidden="true"></span>
                                <span class="jl-co-method-opt__info">
                                    <strong>
                                        Credit or Debit Card
                                        <?php if ($testmode && $stripe_ready) : ?>
                                            <span class="jl-co-test-tag">Test Mode</span>
                                        <?php endif; ?>
                                    </strong>
                                    <span>Instant Visa, Mastercard &amp; AMEX checkout secured by Stripe</span>
                                </span>
                                <span class="jl-co-method-opt__brands" aria-hidden="true">
                                    <span>VISA</span>
                                    <span>MC</span>
                                    <span>AMEX</span>
                                </span>
                            </label>

                            <label class="jl-co-method-opt <?php echo !$stripe_ready ? 'is-selected' : ''; ?>">
                                <input type="radio" name="jl_payment_method" value="cod" <?php checked(false, $stripe_ready); ?>>
                                <span class="jl-co-method-opt__radio" aria-hidden="true"></span>
                                <span class="jl-co-method-opt__info">
                                    <strong>Cash on Delivery / Boutique Pickup</strong>
                                    <span>Pay upon insured courier handoff or in our Tashkent salon</span>
                                </span>
                            </label>
                        </div>

                        <?php if ($stripe_ready) : ?>
                            <!-- Dedicated Split Stripe Elements Card Form -->
                            <div class="jl-stripe-panel is-open" id="jlStripeCardPanel">
                                <div class="jl-stripe-panel__top">
                                    <span class="jl-stripe-badge">
                                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                                        Secured by Stripe · 256-bit TLS &amp; 3D Secure
                                    </span>
                                    <span class="jl-stripe-intent-status" id="jlStripeIntentStatus" aria-live="polite"></span>
                                </div>

                                <div class="jl-co-fields-grid">
                                    <div class="jl-co-field jl-co-field--full" data-field="cardholder_name">
                                        <label for="jlCardholderName">Cardholder Name <span class="req">*</span></label>
                                        <input
                                            type="text"
                                            id="jlCardholderName"
                                            name="cardholder_name"
                                            autocomplete="cc-name"
                                            placeholder="Name as printed on card"
                                            value="<?php echo esc_attr(trim($defaults['first_name'] . ' ' . $defaults['last_name'])); ?>"
                                            required
                                        >
                                        <span class="jl-co-field__err" role="alert"></span>
                                    </div>

                                    <div class="jl-co-field jl-co-field--full" data-field="card_number">
                                        <label for="jlCardNumberEl">Card Number <span class="req">*</span></label>
                                        <div class="jl-stripe-input-wrap" id="jlCardNumberWrap">
                                            <div id="jlCardNumberEl" class="jl-stripe-el" aria-label="Card number"></div>
                                            <span class="jl-card-brand-pill" id="jlCardBrandBadge" data-brand="unknown" aria-live="polite">
                                                <svg class="jl-card-brand-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                                                <span class="jl-card-brand-text">CARD</span>
                                            </span>
                                        </div>
                                        <span class="jl-co-field__err" id="jlCardNumberErr" role="alert"></span>
                                    </div>

                                    <div class="jl-co-field" data-field="card_expiry">
                                        <label for="jlCardExpiryEl">Expiration Date <span class="req">*</span></label>
                                        <div class="jl-stripe-input-wrap" id="jlCardExpiryWrap">
                                            <div id="jlCardExpiryEl" class="jl-stripe-el" aria-label="Expiration date"></div>
                                        </div>
                                        <span class="jl-co-field__err" id="jlCardExpiryErr" role="alert"></span>
                                    </div>

                                    <div class="jl-co-field" data-field="card_cvc">
                                        <label for="jlCardCvcEl">CVV / CVC <span class="req">*</span></label>
                                        <div class="jl-stripe-input-wrap" id="jlCardCvcWrap">
                                            <div id="jlCardCvcEl" class="jl-stripe-el" aria-label="Security code"></div>
                                            <span class="jl-cvc-hint" aria-hidden="true" title="3 or 4 digit security code">123</span>
                                        </div>
                                        <span class="jl-co-field__err" id="jlCardCvcErr" role="alert"></span>
                                    </div>
                                </div>

                                <?php if ($testmode) : ?>
                                    <div class="jl-test-cards-bar">
                                        <div class="jl-test-cards-bar__head">
                                            <strong>Test Mode Sandbox Cards</strong>
                                            <span>Click any card to copy · Use any future MM/YY &amp; 3-digit CVC</span>
                                        </div>
                                        <div class="jl-test-cards-bar__pills">
                                            <button type="button" class="jl-demo-card-chip" data-copy-card="4242424242424242">
                                                <span class="dot dot--ok"></span> Visa Success: <code>4242 4242 4242 4242</code>
                                            </button>
                                            <button type="button" class="jl-demo-card-chip" data-copy-card="4000002500003155">
                                                <span class="dot dot--3ds"></span> 3D Secure: <code>4000 0025 0000 3155</code>
                                            </button>
                                            <button type="button" class="jl-demo-card-chip" data-copy-card="4000000000000002">
                                                <span class="dot dot--err"></span> Declined: <code>4000 0000 0000 0002</code>
                                            </button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else : ?>
                            <div class="jl-co-stripe-notice">
                                Stripe API keys are not configured yet. Configure keys in WordPress Admin → Store Auth &amp; Discount → Stripe Payments, or complete your order using Cash on Delivery.
                            </div>
                        <?php endif; ?>

                        <!-- Optional Delivery / Gift Note -->
                        <div class="jl-co-note-toggle">
                            <label class="jl-co-checkbox">
                                <input type="checkbox" id="jlCoNoteToggle">
                                <span>Add a gift message or delivery note</span>
                            </label>
                            <div class="jl-co-note-wrap" id="jlCoNoteWrap" hidden>
                                <textarea id="jlCoOrderNote" name="order_note" rows="2" placeholder="Optional gift wrapping instructions, ring size note, or courier time preference..."></textarea>
                            </div>
                        </div>

                        <!-- Primary Submit CTA Button with Live Backend Total -->
                        <div class="jl-co-submit-area">
                            <button type="submit" class="jl-co-primary-btn" id="jlPaySubmitBtn" data-default-cta="Pay">
                                <span class="jl-co-btn-lock" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                </span>
                                <span class="jl-co-btn-spinner" aria-hidden="true"></span>
                                <span class="jl-co-btn-label" id="jlPaySubmitLabel">
                                    <?php echo $stripe_ready ? 'Pay ' . esc_html($total_formatted) : 'Confirm Order · ' . esc_html($total_formatted); ?>
                                </span>
                            </button>
                            <p class="jl-co-submit-trust">
                                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                Encrypted &amp; Secure Payment · Your card details are tokenized directly by Stripe and never stored on our servers.
                            </p>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Right Column: Sticky Order Summary -->
            <aside class="jl-co-sidebar" aria-label="Order Summary">
                <div class="jl-co-summary" id="jlCheckoutSummary">
                    <div class="jl-co-summary__head">
                        <h3>Order Summary</h3>
                        <span class="jl-co-summary__count" id="jlSummaryCount"><?php echo (int) ($cart['item_count'] ?? 0); ?> item(s)</span>
                    </div>

                    <div class="jl-co-summary__items" id="jlSummaryItems">
                        <?php foreach ($items as $it) : ?>
                            <div class="jl-co-item" data-cart-key="<?php echo esc_attr($it['cart_item_key']); ?>">
                                <a href="<?php echo esc_url($it['url']); ?>" class="jl-co-item__thumb">
                                    <img src="<?php echo esc_url($it['image']); ?>" alt="<?php echo esc_attr($it['name']); ?>" loading="lazy">
                                    <span class="jl-co-item__qty-pill"><?php echo (int) $it['quantity']; ?></span>
                                </a>
                                <div class="jl-co-item__body">
                                    <a href="<?php echo esc_url($it['url']); ?>" class="jl-co-item__name"><?php echo esc_html($it['name']); ?></a>
                                    <?php if (!empty($it['proba'])) : ?>
                                        <span class="jl-co-item__meta"><?php echo esc_html($it['proba']); ?> Gold</span>
                                    <?php endif; ?>
                                    <div class="jl-co-item__controls">
                                        <div class="jl-mini-qty" aria-label="Quantity">
                                            <button type="button" class="jl-mini-qty__btn" data-qty-delta="-1" aria-label="Decrease quantity">−</button>
                                            <span class="jl-mini-qty__val"><?php echo (int) $it['quantity']; ?></span>
                                            <button type="button" class="jl-mini-qty__btn" data-qty-delta="1" aria-label="Increase quantity">+</button>
                                        </div>
                                        <button type="button" class="jl-co-item__remove" data-remove-item aria-label="Remove item">Remove</button>
                                    </div>
                                </div>
                                <div class="jl-co-item__price">$<?php echo esc_html(number_format((float) $it['line_total'], 2, '.', ',')); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Promo / Welcome Discount Code Box -->
                    <div class="jl-co-coupon">
                        <div class="jl-co-coupon__row">
                            <input type="text" id="jlCoCouponInput" placeholder="Promo or 10% welcome code" aria-label="Promo code">
                            <button type="button" id="jlCoCouponApplyBtn" class="jl-co-coupon__btn">Apply</button>
                        </div>
                        <div class="jl-co-coupon__msg" id="jlCoCouponMsg" role="status" aria-live="polite"></div>
                        <div class="jl-co-coupon__chips" id="jlCoCouponChips">
                            <?php foreach ($coupons as $cp) : ?>
                                <span class="jl-coupon-chip">
                                    <span><?php echo esc_html($cp['code']); ?> (−$<?php echo esc_html(number_format((float) $cp['discount'], 2, '.', ',')); ?>)</span>
                                    <button type="button" data-remove-coupon="<?php echo esc_attr($cp['code']); ?>" aria-label="Remove coupon">×</button>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Totals Breakdown -->
                    <dl class="jl-co-totals" id="jlSummaryTotals">
                        <div class="jl-co-totals__row">
                            <dt>Subtotal</dt>
                            <dd id="jlSumSubtotal">$<?php echo esc_html(number_format($subtotal, 2, '.', ',')); ?></dd>
                        </div>
                        <div class="jl-co-totals__row jl-co-totals__row--discount" id="jlSumDiscountRow" <?php echo $discount_total > 0 ? '' : 'hidden'; ?>>
                            <dt>Discount</dt>
                            <dd id="jlSumDiscount">−$<?php echo esc_html(number_format($discount_total, 2, '.', ',')); ?></dd>
                        </div>
                        <div class="jl-co-totals__row">
                            <dt>Insured Courier Delivery</dt>
                            <dd id="jlSumShipping"><?php echo $shipping_total > 0 ? '$' . esc_html(number_format($shipping_total, 2, '.', ',')) : '<span class="jl-free-badge">FREE</span>'; ?></dd>
                        </div>
                        <div class="jl-co-totals__row jl-co-totals__row--grand">
                            <dt>Total <span class="jl-co-totals__cur">USD</span></dt>
                            <dd id="jlSumTotal"><?php echo esc_html($total_formatted); ?></dd>
                        </div>
                    </dl>

                    <div class="jl-co-trust-box">
                        <span>
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                            Official 585 &amp; 750 hallmark guarantee
                        </span>
                        <span>
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="2"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                            Complimentary insured express delivery
                        </span>
                    </div>
                </div>
            </aside>
        </div>

        <!-- Step 3: Animated Payment Confirmation & Verified Receipt View -->
        <div class="jl-co-receipt-wrap <?php echo $receipt ? 'is-visible' : ''; ?>" id="jlReceiptStage" <?php echo $receipt ? '' : 'hidden'; ?>>
            <div class="jl-co-receipt-card">
                <div class="jl-co-receipt-hero">
                    <div class="jl-co-checkmark" aria-hidden="true">
                        <svg viewBox="0 0 56 56" width="64" height="64">
                            <circle class="jl-co-checkmark__circle" cx="28" cy="28" r="25" fill="none" stroke-width="2.5"/>
                            <path class="jl-co-checkmark__check" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" d="M16 29l8 8 16-17"/>
                        </svg>
                    </div>
                    <span class="jl-co-receipt-kicker">Payment Confirmed</span>
                    <h2 id="jlRecHeading">Thank you for your AURUM order</h2>
                    <p id="jlRecSub">
                        <?php if ($receipt) : ?>
                            A verified receipt has been prepared for <strong><?php echo esc_html($receipt['billing_email']); ?></strong>.
                        <?php endif; ?>
                    </p>
                </div>

                <div class="jl-co-receipt-meta" id="jlRecMetaGrid">
                    <div class="jl-co-rec-tile">
                        <span>Order ID</span>
                        <strong id="jlRecOrderId"><?php echo $receipt ? '#' . esc_html($receipt['order_number']) : ''; ?></strong>
                    </div>
                    <div class="jl-co-rec-tile">
                        <span>Amount Charged</span>
                        <strong id="jlRecAmount"><?php echo $receipt ? esc_html($receipt['amount_formatted'] . ' ' . $receipt['currency']) : ''; ?></strong>
                    </div>
                    <div class="jl-co-rec-tile">
                        <span>Payment Status</span>
                        <strong class="is-paid" id="jlRecStatus"><?php echo $receipt ? esc_html($receipt['payment_status']) : ''; ?></strong>
                    </div>
                    <div class="jl-co-rec-tile">
                        <span>Payment Method</span>
                        <strong id="jlRecCard">
                            <?php
                            if ($receipt) {
                                if (!empty($receipt['card'])) {
                                    echo esc_html($receipt['card']['brand'] . ' •••• ' . $receipt['card']['last4'] . ($receipt['card']['exp'] ? ' · ' . $receipt['card']['exp'] : ''));
                                } else {
                                    echo esc_html($receipt['payment_method_title']);
                                }
                            }
                            ?>
                        </strong>
                    </div>
                    <div class="jl-co-rec-tile">
                        <span>Timestamp</span>
                        <strong id="jlRecTime"><?php echo $receipt ? esc_html($receipt['timestamp']) : ''; ?></strong>
                    </div>
                    <div class="jl-co-rec-tile">
                        <span>Transaction Ref</span>
                        <strong class="is-mono" id="jlRecTx"><?php echo $receipt ? esc_html($receipt['transaction_id'] ?: '—') : ''; ?></strong>
                    </div>
                </div>

                <div class="jl-co-receipt-items" id="jlRecItems">
                    <?php if ($receipt && !empty($receipt['items'])) : ?>
                        <?php foreach ($receipt['items'] as $ri) : ?>
                            <div class="jl-co-rec-item">
                                <img src="<?php echo esc_url($ri['image']); ?>" alt="">
                                <div class="jl-co-rec-item__name">
                                    <strong><?php echo esc_html($ri['name']); ?></strong>
                                    <span>Qty: <?php echo (int) $ri['quantity']; ?></span>
                                </div>
                                <div class="jl-co-rec-item__price">$<?php echo esc_html(number_format((float) $ri['total'], 2, '.', ',')); ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="jl-co-receipt-address" id="jlRecAddressWrap">
                    <strong>Delivery Destination:</strong>
                    <span id="jlRecAddress"><?php echo $receipt ? esc_html($receipt['billing_name'] . ' — ' . $receipt['shipping_address']) : ''; ?></span>
                </div>

                <div class="jl-co-receipt-actions">
                    <button type="button" class="jl-co-secondary-btn" id="jlRecPrintBtn">Print Receipt</button>
                    <a href="<?php echo esc_url($orders_url); ?>" class="jl-co-secondary-btn" id="jlRecOrdersLink">View My Orders</a>
                    <a href="<?php echo esc_url($shop_url); ?>" class="jl-co-primary-btn jl-co-primary-btn--inline" id="jlRecShopLink">Continue Shopping →</a>
                </div>
            </div>
        </div>
    </section>
    <?php
    return (string) ob_get_clean();
}
