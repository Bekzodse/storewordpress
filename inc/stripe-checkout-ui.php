<?php
/**
 * AURUM Store — Checkout Security & Stripe Card Payment UI Enhancements
 *
 * Displays:
 *  - Polished TLS / PCI-DSS Card Payment Security Banner on WooCommerce Checkout
 *    (supports both Block Checkout & Classic Checkout)
 *  - Helpful Stripe Test Mode Demo Card pill when Test Mode is active
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('woocommerce_before_checkout_form', 'jl_render_checkout_stripe_security_banner', 5);
add_filter('render_block', 'jl_prepend_checkout_stripe_security_banner_block', 10, 2);

function jl_get_checkout_stripe_security_banner_html(): string {
    if (!function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received')) {
        return '';
    }

    $stripe_svc = class_exists('\Aurum\Core\WooCommerce\StripeSecurityService')
        ? \Aurum\Core\WooCommerce\StripeSecurityService::instance()
        : null;
    $status = $stripe_svc ? $stripe_svc->get_status() : null;

    $is_test_ready = $status && !empty($status['enabled']) && !empty($status['testmode']) && !empty($status['keys_configured']);
    ob_start();
    ?>
    <div class="jl-checkout-security-bar" role="region" aria-label="Payment Security">
        <div class="jl-checkout-security-bar__main">
            <span class="jl-checkout-security-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <div>
                <strong>Encrypted Card Checkout · Powered by Stripe</strong>
                <span>256-bit TLS &amp; PCI-DSS tokenized card entry. Your card details are never stored on our servers.</span>
            </div>
        </div>
        <div class="jl-checkout-security-badges">
            <span>VISA</span>
            <span>Mastercard</span>
            <span>AMEX</span>
            <span>3D Secure</span>
        </div>
        <?php if ($is_test_ready) : ?>
            <div class="jl-checkout-testmode-pill">
                <strong>Test Mode Active</strong>
                <span>Demo Visa: <code>4242 4242 4242 4242</code> · Exp: <code>12/28</code> · CVC: <code>123</code></span>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function jl_render_checkout_stripe_security_banner(): void {
    static $rendered = false;
    if ($rendered) {
        return;
    }
    $rendered = true;
    echo jl_get_checkout_stripe_security_banner_html();
}

function jl_prepend_checkout_stripe_security_banner_block($block_content, $block) {
    if (!is_array($block) || ($block['blockName'] ?? '') !== 'woocommerce/checkout') {
        return $block_content;
    }
    static $rendered = false;
    if ($rendered) {
        return $block_content;
    }
    $rendered = true;
    return jl_get_checkout_stripe_security_banner_html() . $block_content;
}
