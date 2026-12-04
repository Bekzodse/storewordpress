<?php
/**
 * AURUM Store — Modern Authentication Portal, Google OAuth 2.0 UI, 10% Welcome Privilege,
 * Storefront Auth Modal, WordPress/WooCommerce User Meta Sync & Admin User Tracking Columns.
 */

if (!defined('ABSPATH')) {
    exit;
}

// 1. Ensure WooCommerce Registration uses modern Email + Password flow (username auto-generated cleanly)
add_action('init', 'jl_ensure_client_registration_enabled', 15);
function jl_ensure_client_registration_enabled() {
    if (get_option('jl_client_reg_configured_v2') === '1') {
        return;
    }
    update_option('woocommerce_enable_myaccount_registration', 'yes');
    update_option('woocommerce_registration_generate_username', 'yes');
    update_option('woocommerce_registration_generate_password', 'no');
    update_option('users_can_register', '1');
    update_option('jl_client_reg_configured_v2', '1');
}

add_filter('pre_option_woocommerce_enable_myaccount_registration', fn() => 'yes');
add_filter('pre_option_woocommerce_registration_generate_username', fn() => 'yes');
add_filter('pre_option_woocommerce_registration_generate_password', fn() => 'no');

// Allow explicit username if submitted programmatically, otherwise let WooCommerce/OAuth generate cleanly from email
add_filter('woocommerce_new_customer_data', function ($data) {
    if (!empty($_POST['username'])) {
        $cand = sanitize_user(wp_unslash((string) $_POST['username']), true);
        if (strlen($cand) >= 3 && !username_exists($cand)) {
            $data['user_login'] = $cand;
        }
    }
    if (!empty($data['user_email'])) {
        $data['user_email'] = strtolower(trim(sanitize_email((string) $data['user_email'])));
    }
    return $data;
}, 10);

// Helper: Official-style Google "G" SVG icon & Continue with Google button
function jl_google_g_svg() {
    return '<svg class="jl-google-g" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">'
        . '<path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.3h6.44a5.5 5.5 0 0 1-2.39 3.61v3h3.87c2.26-2.08 3.57-5.15 3.57-8.64Z"/>'
        . '<path fill="#34A853" d="M12 24c3.24 0 5.96-1.07 7.95-2.91l-3.87-3c-1.07.72-2.45 1.15-4.08 1.15-3.14 0-5.8-2.12-6.75-4.97H1.25v3.1A12 12 0 0 0 12 24Z"/>'
        . '<path fill="#FBBC05" d="M5.25 14.27A7.22 7.22 0 0 1 4.88 12c0-.79.14-1.56.37-2.27v-3.1H1.25A12 12 0 0 0 0 12c0 1.94.46 3.77 1.25 5.37l4-3.1Z"/>'
        . '<path fill="#EA4335" d="M12 4.75c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.95 1.19 15.23 0 12 0A12 12 0 0 0 1.25 6.63l4 3.1C6.2 6.87 8.86 4.75 12 4.75Z"/>'
        . '</svg>';
}

function jl_get_google_auth_start_url($intent = 'login', $redirect = '') {
    if (class_exists('\Aurum\Core\Auth\GoogleOAuthService')) {
        return \Aurum\Core\Auth\GoogleOAuthService::instance()->get_start_url($intent, $redirect);
    }
    return add_query_arg(['intent' => $intent === 'register' ? 'register' : 'login'], rest_url('aurum/v1/auth/google/start'));
}

function jl_render_google_auth_button($intent = 'login', $divider_text = 'or continue with email') {
    $url   = jl_get_google_auth_start_url($intent);
    $label = 'Continue with Google';
    ?>
    <div class="jl-social-auth-wrap">
        <a href="<?php echo esc_url($url); ?>" class="jl-google-btn" data-google-intent="<?php echo esc_attr($intent); ?>">
            <span class="jl-google-btn__icon"><?php echo jl_google_g_svg(); ?></span>
            <span class="jl-google-btn__label"><?php echo esc_html($label); ?></span>
        </a>
        <div class="jl-auth-divider" role="separator"><span><?php echo esc_html($divider_text); ?></span></div>
    </div>
    <?php
}

function jl_render_auth_status_banner() {
    $msg_key = isset($_GET['jl_auth_msg']) ? sanitize_key(wp_unslash((string) $_GET['jl_auth_msg'])) : '';
    $err_txt = isset($_GET['jl_auth_error']) ? sanitize_text_field(rawurldecode(wp_unslash((string) $_GET['jl_auth_error']))) : '';

    if ($err_txt !== '') {
        echo '<div class="jl-auth-alert jl-auth-alert--error" role="alert">'
            . '<span class="jl-auth-alert__icon" aria-hidden="true">!</span>'
            . '<div><strong>Authentication Notice</strong><p>' . esc_html($err_txt) . '</p></div>'
            . '</div>';
        return;
    }

    if ($msg_key === '') {
        return;
    }

    $map = [
        'google_setup_required' => [
            'type'  => 'info',
            'title' => 'Google Sign-In Setup Pending',
            'body'  => 'Google OAuth 2.0 is ready on this site. Please add your Google Client ID & Secret in WordPress Admin → AURUM Store → Settings → Google OAuth 2.0, or sign in with Email & Password below.',
        ],
        'google_linked_existing' => [
            'type'  => 'success',
            'title' => 'Google Account Safely Linked',
            'body'  => 'Your Google sign-in has been linked to your verified existing AURUM account. In accordance with our One-Account-Per-Email policy, no duplicate account was created.',
        ],
        'google_welcome' => [
            'type'  => 'success',
            'title' => 'Welcome to AURUM — 10% Welcome Privilege Unlocked!',
            'body'  => 'Your Google profile has been synced and your personal one-time 10% Welcome Discount is now active on your first order.',
        ],
        'welcome_registered' => [
            'type'  => 'success',
            'title' => 'Account Created — 10% Welcome Privilege Unlocked!',
            'body'  => 'Welcome to AURUM. Your personal 10% Welcome Discount is ready below and will automatically apply at Checkout.',
        ],
        'google_signed_in' => [
            'type'  => 'success',
            'title' => 'Signed In with Google',
            'body'  => 'Welcome back to your AURUM Private Client Portal.',
        ],
    ];

    if (!isset($map[$msg_key])) {
        return;
    }
    $item = $map[$msg_key];
    echo '<div class="jl-auth-alert jl-auth-alert--' . esc_attr($item['type']) . '" role="status">'
        . '<span class="jl-auth-alert__icon" aria-hidden="true">' . ($item['type'] === 'success' ? '✓' : 'i') . '</span>'
        . '<div><strong>' . esc_html($item['title']) . '</strong><p>' . esc_html($item['body']) . '</p></div>'
        . '</div>';
}

// 2. Modern Private Client Portal Header + Mobile Segmented Tabs (/my-account/)
add_action('woocommerce_before_customer_login_form', 'jl_render_account_portal_hero', 5);
function jl_render_account_portal_hero() {
    $brand   = get_option('jl_brand_name', 'AURUM');
    $percent = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
        ? (int) \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_settings()['percent']
        : 10;
    ?>
    <div class="jl-auth-hero">
        <span class="jl-auth-eyebrow"><?php echo esc_html($brand); ?> PRIVATE CLIENT PORTAL</span>
        <h1 class="jl-auth-title">Welcome to <?php echo esc_html($brand); ?></h1>
        <p class="jl-auth-sub">Sign in to access your orders and synchronized wishlist, or create a client account to unlock your exclusive first-order privilege.</p>
        <div class="jl-auth-welcome-pill">
            <span class="jl-auth-welcome-pill__dot" aria-hidden="true">◆</span>
            <span>New clients receive an automatic <strong><?php echo (int) $percent; ?>% Welcome Discount</strong> on their first order</span>
        </div>
    </div>

    <?php jl_render_auth_status_banner(); ?>

    <div class="jl-auth-mobile-tabs" role="tablist" aria-label="Account Access Mode">
        <button type="button" class="jl-auth-tab is-active" data-auth-tab="login" role="tab" aria-selected="true">Sign In</button>
        <button type="button" class="jl-auth-tab" data-auth-tab="register" role="tab" aria-selected="false">Create Account <span class="jl-auth-tab-badge">-<?php echo (int) $percent; ?>%</span></button>
    </div>
    <?php
}

// Login Card Intro + Continue with Google Button
add_action('woocommerce_login_form_start', 'jl_render_login_card_intro', 5);
function jl_render_login_card_intro() {
    echo '<p class="jl-auth-card-desc">Sign in with Google or your registered email address, phone number, and password.</p>';
    jl_render_google_auth_button('login', 'or sign in with email or phone');
}

// Login Card Privileges Strip
add_action('woocommerce_login_form_end', 'jl_render_login_privileges_strip');
function jl_render_login_privileges_strip() {
    $percent = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
        ? (int) \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_settings()['percent']
        : 10;
    ?>
    <div class="jl-auth-perks">
        <div class="jl-auth-perk">
            <span class="jl-auth-perk-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82Z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
            </span>
            <div>
                <strong><?php echo (int) $percent; ?>% Welcome Privilege</strong>
                <span>Automatic one-time discount on your first fine jewellery order</span>
            </div>
        </div>
        <div class="jl-auth-perk">
            <span class="jl-auth-perk-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
            </span>
            <div>
                <strong>Insured Order &amp; Delivery Tracking</strong>
                <span>Monitor hallmark certification &amp; insured courier delivery live</span>
            </div>
        </div>
        <div class="jl-auth-perk">
            <span class="jl-auth-perk-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
            </span>
            <div>
                <strong>Synchronized Wishlist &amp; Boutique Care</strong>
                <span>Save 585 &amp; 750 gold favourites across devices with private care</span>
            </div>
        </div>
    </div>
    <?php
}

// Registration Card Intro + Continue with Google + First Name & Last Name Fields
add_action('woocommerce_register_form_start', 'jl_render_register_identity_fields', 5);
function jl_render_register_identity_fields() {
    $first = isset($_POST['first_name'])
        ? sanitize_text_field(wp_unslash($_POST['first_name']))
        : (isset($_POST['billing_first_name']) ? sanitize_text_field(wp_unslash($_POST['billing_first_name'])) : '');
    $last  = isset($_POST['last_name'])
        ? sanitize_text_field(wp_unslash($_POST['last_name']))
        : (isset($_POST['billing_last_name']) ? sanitize_text_field(wp_unslash($_POST['billing_last_name'])) : '');
    $percent = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
        ? (int) \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_settings()['percent']
        : 10;
    ?>
    <p class="jl-auth-card-desc">Create your private account in seconds and automatically receive <strong><?php echo (int) $percent; ?>% off</strong> your first order.</p>
    <?php jl_render_google_auth_button('register', 'or register with email'); ?>
    <div class="jl-reg-name-row">
        <p class="woocommerce-form-row woocommerce-form-row--first form-row form-row-first jl-field-group">
            <label for="reg_first_name">First Name&nbsp;<span class="required" aria-hidden="true">*</span></label>
            <input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="first_name" id="reg_first_name" autocomplete="given-name" required minlength="2" placeholder="e.g. Madina" value="<?php echo esc_attr($first); ?>" />
            <span class="jl-field-error" role="alert" aria-live="polite"></span>
        </p>
        <p class="woocommerce-form-row woocommerce-form-row--last form-row form-row-last jl-field-group">
            <label for="reg_last_name">Last Name&nbsp;<span class="required" aria-hidden="true">*</span></label>
            <input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="last_name" id="reg_last_name" autocomplete="family-name" required minlength="2" placeholder="e.g. Karimova" value="<?php echo esc_attr($last); ?>" />
            <span class="jl-field-error" role="alert" aria-live="polite"></span>
        </p>
    </div>
    <?php
}

// Confirm Password + Strength Meter + Unique Email Notice inside Registration Form
add_action('woocommerce_register_form', 'jl_render_register_confirm_password_field', 5);
function jl_render_register_confirm_password_field() {
    ?>
    <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide jl-field-group">
        <label for="reg_billing_phone">Phone Number <span class="optional">(optional — enables phone sign-in)</span></label>
        <input type="tel" class="woocommerce-Input woocommerce-Input--text input-text" name="billing_phone" id="reg_billing_phone" autocomplete="tel" placeholder="+998 90 123 45 67" value="<?php echo isset($_POST['billing_phone']) ? esc_attr(sanitize_text_field(wp_unslash($_POST['billing_phone']))) : ''; ?>" />
        <span class="jl-field-error" role="alert" aria-live="polite"></span>
    </p>
    <div class="jl-pw-strength" id="jlRegPwStrength" aria-live="polite">
        <div class="jl-pw-strength__bars"><span></span><span></span><span></span><span></span></div>
        <span class="jl-pw-strength__text">Use at least 8 characters with uppercase, lowercase, and numbers</span>
        <ul class="jl-pw-reqs" aria-label="Password requirements">
            <li data-req="len">At least 8 characters</li>
            <li data-req="upper">One uppercase (A-Z)</li>
            <li data-req="lower">One lowercase (a-z)</li>
            <li data-req="num">One number (0-9)</li>
        </ul>
    </div>
    <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide jl-field-group">
        <label for="reg_confirm_password">Confirm Password&nbsp;<span class="required" aria-hidden="true">*</span></label>
        <span class="password-input">
            <input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="confirm_password" id="reg_confirm_password" autocomplete="new-password" required minlength="8" placeholder="Re-enter your password" />
        </span>
        <span class="jl-field-error" role="alert" aria-live="polite"></span>
    </p>
    <p class="jl-unique-email-note">
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        <span>One account per email address. Returning clients will be guided to sign in securely.</span>
    </p>
    <?php
}

// Logged-in Client Profile Summary Header + 10% Welcome Privilege Card inside My Account Dashboard
add_action('woocommerce_account_dashboard', 'jl_render_logged_in_client_summary', 5);
function jl_render_logged_in_client_summary() {
    $u = wp_get_current_user();
    if (!$u || !$u->ID) {
        return;
    }
    $uid        = (int) $u->ID;
    $first      = trim((string) get_user_meta($uid, 'first_name', true));
    $last       = trim((string) get_user_meta($uid, 'last_name', true));
    $name       = trim($first . ' ' . $last) ?: $u->display_name;
    $phone      = (string) (get_user_meta($uid, 'billing_phone', true) ?: get_user_meta($uid, '_jl_phone', true));
    $init       = mb_strtoupper(mb_substr($first ?: $name, 0, 1) . mb_substr($last ?: '', 0, 1));
    $avatar_url = (string) get_user_meta($uid, '_jl_google_avatar_url', true);
    $provider   = (string) (get_user_meta($uid, '_jl_auth_provider', true) ?: 'email');
    $has_google = (string) get_user_meta($uid, '_jl_google_sub', true) !== '';
    $orders_cnt = function_exists('wc_get_customer_order_count') ? (int) wc_get_customer_order_count($uid) : 0;
    $wish_cnt   = function_exists('jl_wishlist_get_items') ? count(jl_wishlist_get_items($uid, '')) : 0;
    $shop_url   = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');

    $discount = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
        ? \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_user_discount($uid)
        : ['has_coupon' => false, 'status' => 'none', 'code' => '', 'percent' => 10];

    jl_render_auth_status_banner();
    ?>
    <div class="jl-myacc-profile-card">
        <div class="jl-myacc-avatar <?php echo $avatar_url !== '' ? 'has-photo' : ''; ?>">
            <?php if ($avatar_url !== '') : ?>
                <img src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($name); ?>" referrerpolicy="no-referrer">
            <?php else : ?>
                <?php echo esc_html($init ?: 'A'); ?>
            <?php endif; ?>
        </div>
        <div class="jl-myacc-info">
            <div class="jl-myacc-badges-row">
                <span class="jl-myacc-tag">Private Client Member</span>
                <?php if ($has_google) : ?>
                    <span class="jl-myacc-provider-pill jl-myacc-provider-pill--google">
                        <?php echo jl_google_g_svg(); ?>
                        <span><?php echo $provider === 'both' ? 'Email &amp; Google Linked' : 'Google Connected'; ?></span>
                    </span>
                <?php else : ?>
                    <span class="jl-myacc-provider-pill">Email Account</span>
                <?php endif; ?>
            </div>
            <h3><?php echo esc_html($name); ?></h3>
            <p class="jl-myacc-meta">
                <span><strong>Email:</strong> <?php echo esc_html($u->user_email); ?></span>
                <span>•</span>
                <span><strong>Login:</strong> @<?php echo esc_html($u->user_login); ?></span>
                <?php if ($phone !== '') : ?>
                    <span>•</span>
                    <span><strong>Tel:</strong> <?php echo esc_html($phone); ?></span>
                <?php endif; ?>
            </p>
        </div>
        <a href="<?php echo esc_url(wp_logout_url(home_url('/my-account/'))); ?>" class="jl-myacc-logout-btn jl-logout-trigger">Sign Out</a>
    </div>

    <?php if (!empty($discount['has_coupon'])) : ?>
        <div class="jl-welcome-card jl-welcome-card--<?php echo esc_attr($discount['status']); ?>">
            <div class="jl-welcome-card__left">
                <span class="jl-welcome-card__kicker">
                    ◆ <?php echo (int) $discount['percent']; ?>% WELCOME PRIVILEGE
                    <?php if ($discount['status'] === 'available') : ?>
                        <em class="jl-welcome-status-dot">ACTIVE</em>
                    <?php elseif ($discount['status'] === 'used') : ?>
                        <em class="jl-welcome-status-dot is-used">REDEEMED</em>
                    <?php else : ?>
                        <em class="jl-welcome-status-dot is-expired">EXPIRED</em>
                    <?php endif; ?>
                </span>
                <?php if ($discount['status'] === 'available') : ?>
                    <h4>Your personal <?php echo (int) $discount['percent']; ?>% off first-order code is ready</h4>
                    <p>Valid until <?php echo esc_html(substr((string) $discount['expires_at'], 0, 10)); ?> • Single-use, locked to <strong><?php echo esc_html($u->user_email); ?></strong> • Automatically applied in Cart &amp; Checkout.</p>
                <?php elseif ($discount['status'] === 'used') : ?>
                    <h4>Welcome Privilege Redeemed</h4>
                    <p>Your personal code <strong><?php echo esc_html($discount['code']); ?></strong> was applied<?php echo !empty($discount['order_id']) ? ' on Order #' . (int) $discount['order_id'] : ''; ?>. Thank you for choosing AURUM.</p>
                <?php else : ?>
                    <h4>Welcome Privilege Expired</h4>
                    <p>Your introductory code <strong><?php echo esc_html($discount['code']); ?></strong> expired on <?php echo esc_html(substr((string) $discount['expires_at'], 0, 10)); ?>.</p>
                <?php endif; ?>
            </div>
            <div class="jl-welcome-card__right">
                <div class="jl-welcome-code-box">
                    <code id="jlWelcomeCodeText"><?php echo esc_html($discount['code']); ?></code>
                    <button type="button" class="jl-welcome-copy-btn" data-copy-code="<?php echo esc_attr($discount['code']); ?>">Copy</button>
                </div>
                <?php if ($discount['status'] === 'available') : ?>
                    <a href="<?php echo esc_url($shop_url); ?>" class="jl-welcome-shop-btn">Shop with <?php echo (int) $discount['percent']; ?>% Off →</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="jl-myacc-stats-grid">
        <a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>" class="jl-myacc-stat">
            <span class="jl-myacc-stat-val"><?php echo (int) $orders_cnt; ?></span>
            <span class="jl-myacc-stat-lbl">Orders Placed</span>
        </a>
        <a href="#wishlist" class="jl-myacc-stat" id="jlMyAccWishStat">
            <span class="jl-myacc-stat-val"><?php echo (int) $wish_cnt; ?></span>
            <span class="jl-myacc-stat-lbl">Saved Wishlist</span>
        </a>
        <a href="<?php echo esc_url(wc_get_account_endpoint_url('edit-account')); ?>" class="jl-myacc-stat">
            <span class="jl-myacc-stat-val">Profile</span>
            <span class="jl-myacc-stat-lbl">Edit Name, Phone &amp; Password</span>
        </a>
    </div>
    <?php
}

// 3. Validate Registration Fields (First Name, Last Name, Email, Password & Confirm Password + Unique Email)
add_filter('woocommerce_registration_errors', 'jl_validate_client_registration_fields', 10, 3);
function jl_validate_client_registration_fields($errors, $username, $email) {
    if (class_exists('\Aurum\Core\Security\RateLimiterFirewall')) {
        $rl = \Aurum\Core\Security\RateLimiterFirewall::instance()->check_auth_rate_limit('register', 8, 600);
        if (is_wp_error($rl)) {
            $errors->add($rl->get_error_code(), $rl->get_error_message());
            return $errors;
        }
    }

    $first   = isset($_POST['first_name'])
        ? trim(sanitize_text_field(wp_unslash($_POST['first_name'])))
        : (isset($_POST['billing_first_name']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_first_name']))) : '');
    $last    = isset($_POST['last_name'])
        ? trim(sanitize_text_field(wp_unslash($_POST['last_name'])))
        : (isset($_POST['billing_last_name']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_last_name']))) : '');
    $phone   = isset($_POST['billing_phone']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_phone']))) : '';
    $pass    = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
    $confirm = isset($_POST['confirm_password']) ? (string) wp_unslash($_POST['confirm_password']) : '';

    if (mb_strlen($first) < 2) {
        $errors->add('first_name_error', __('Please enter your first name (at least 2 characters).', 'jewelry-luxury'));
    }
    if (mb_strlen($last) < 2) {
        $errors->add('last_name_error', __('Please enter your last name (at least 2 characters).', 'jewelry-luxury'));
    }
    if ($phone !== '') {
        if (class_exists('\Aurum\Core\Auth\PhoneNormalizer')) {
            $p_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize($phone);
            if (!$p_norm['valid']) {
                $errors->add('billing_phone_error', __($p_norm['error'], 'jewelry-luxury'));
            } elseif (!$p_norm['empty'] && \Aurum\Core\Auth\PhoneNormalizer::find_user_by_phone($p_norm['e164'])) {
                $errors->add('billing_phone_duplicate', __('An account with this phone number already exists. Please sign in instead.', 'jewelry-luxury'));
            }
        } else {
            $digits = preg_replace('/\D+/', '', $phone);
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                $errors->add('billing_phone_error', __('Please enter a valid phone number (e.g. +998 90 123 45 67).', 'jewelry-luxury'));
            }
        }
    }
    if (class_exists('\Aurum\Core\Auth\GoogleOAuthService')) {
        $pw_err = \Aurum\Core\Auth\GoogleOAuthService::validate_strong_password($pass, (string) $email, $first, $last);
        if ($pw_err !== null) {
            $errors->add('password_strength_error', $pw_err);
        }
    } elseif (strlen($pass) < 8) {
        $errors->add('password_length_error', __('Password must be at least 8 characters long.', 'jewelry-luxury'));
    }
    if ($confirm === '' || $pass !== $confirm) {
        $errors->add('password_mismatch_error', __('Passwords do not match. Please confirm your password.', 'jewelry-luxury'));
    }

    return $errors;
}

// 4. Persist Registration Fields to WordPress & WooCommerce DB + Issue 10% Welcome Discount
add_action('woocommerce_created_customer', 'jl_save_client_registration_fields', 10, 3);
function jl_save_client_registration_fields($customer_id, $new_customer_data = [], $password_generated = false) {
    $customer_id = (int) $customer_id;
    if ($customer_id <= 0) {
        return;
    }

    $first = isset($_POST['first_name'])
        ? trim(sanitize_text_field(wp_unslash($_POST['first_name'])))
        : (isset($_POST['billing_first_name']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_first_name']))) : '');
    $last  = isset($_POST['last_name'])
        ? trim(sanitize_text_field(wp_unslash($_POST['last_name'])))
        : (isset($_POST['billing_last_name']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_last_name']))) : '');
    $phone = isset($_POST['billing_phone']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_phone']))) : '';
    $user  = get_userdata($customer_id);
    $email = $user ? strtolower(trim((string) $user->user_email)) : (isset($_POST['email']) ? strtolower(trim(sanitize_email(wp_unslash($_POST['email'])))) : '');

    $full_name   = trim($first . ' ' . $last);
    $update_args = ['ID' => $customer_id];
    if ($first !== '') {
        $update_args['first_name'] = $first;
        update_user_meta($customer_id, 'first_name', $first);
        update_user_meta($customer_id, 'billing_first_name', $first);
        update_user_meta($customer_id, 'shipping_first_name', $first);
    }
    if ($last !== '') {
        $update_args['last_name'] = $last;
        update_user_meta($customer_id, 'last_name', $last);
        update_user_meta($customer_id, 'billing_last_name', $last);
        update_user_meta($customer_id, 'shipping_last_name', $last);
    }
    if ($full_name !== '') {
        $update_args['display_name'] = $full_name;
        $update_args['nickname']     = $full_name;
    }
    if (count($update_args) > 1) {
        wp_update_user($update_args);
    }

    if ($phone !== '') {
        if (class_exists('\Aurum\Core\Auth\PhoneNormalizer')) {
            $phone = \Aurum\Core\Auth\PhoneNormalizer::sync_user_phone($customer_id, $phone);
        } else {
            update_user_meta($customer_id, 'billing_phone', $phone);
            update_user_meta($customer_id, '_jl_phone', $phone);
        }
    }
    if ($email !== '') {
        update_user_meta($customer_id, 'billing_email', $email);
    }
    update_user_meta($customer_id, '_jl_account_status', 'active');
    if (!get_user_meta($customer_id, '_jl_auth_provider', true)) {
        update_user_meta($customer_id, '_jl_auth_provider', 'email');
    }
    update_user_meta($customer_id, '_jl_registered_via', 'storefront_signup');

    // Issue personal single-use 10% Welcome Discount
    if (class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')) {
        \Aurum\Core\Promotions\WelcomeDiscountService::instance()->issue_for_user($customer_id, $email);
    }

    // Persist complete normalized client record into wp_jl_clients table
    jl_sync_client_record($customer_id, [
        'first_name'     => $first,
        'last_name'      => $last,
        'phone'          => $phone,
        'registered_via' => 'storefront_signup',
        'auth_provider'  => 'email',
        'is_new'         => true,
    ]);

    // Merge guest wishlist items into the newly registered client account
    if (function_exists('jl_wishlist_merge_session_to_user') && !empty($_COOKIE['jl_wishlist_sid'])) {
        $sid = sanitize_text_field(wp_unslash($_COOKIE['jl_wishlist_sid']));
        if ($sid !== '') {
            jl_wishlist_merge_session_to_user($sid, $customer_id);
        }
    }

    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::forget('dashboard_stats');
        \Aurum\Core\Cache\CacheManager::invalidate_finance();
    }

    if (class_exists('\Aurum\Core\Logging\Logger')) {
        \Aurum\Core\Logging\Logger::info(
            'customer_registered',
            sprintf('New client #%d (%s) registered via storefront sign-up.', $customer_id, $full_name ?: ($user ? $user->user_login : '')),
            [
                'username' => $user ? $user->user_login : '',
                'email'    => $email,
                'phone'    => $phone,
            ],
            'user',
            $customer_id
        );
    }
}

// Redirect newly registered WooCommerce users to My Account with welcome confirmation banner
add_filter('woocommerce_registration_redirect', function ($redirect) {
    $myacc = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : $redirect;
    return add_query_arg('jl_auth_msg', 'welcome_registered', $myacc ?: $redirect);
}, 20);

// 5. Optional Phone Field inside My Account -> Account Details (editable anytime)
add_action('woocommerce_edit_account_form', 'jl_render_edit_account_phone_field');
function jl_render_edit_account_phone_field() {
    $uid   = get_current_user_id();
    $phone = $uid ? (string) get_user_meta($uid, 'billing_phone', true) : '';
    ?>
    <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
        <label for="account_billing_phone">Phone Number <span class="optional">(optional)</span></label>
        <input type="tel" class="woocommerce-Input woocommerce-Input--text input-text" name="billing_phone" id="account_billing_phone" value="<?php echo esc_attr($phone); ?>" placeholder="+998 90 123 45 67" />
    </p>
    <?php
}

add_action('woocommerce_save_account_details_errors', 'jl_validate_edit_account_phone_field', 10, 1);
function jl_validate_edit_account_phone_field($errors) {
    $uid = get_current_user_id();
    if (isset($_POST['billing_phone'])) {
        $phone = trim(sanitize_text_field(wp_unslash($_POST['billing_phone'])));
        if ($phone !== '') {
            if (class_exists('\Aurum\Core\Auth\PhoneNormalizer')) {
                $p_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize($phone);
                if (!$p_norm['valid']) {
                    $errors->add('billing_phone_error', __($p_norm['error'], 'jewelry-luxury'));
                } elseif (!$p_norm['empty'] && \Aurum\Core\Auth\PhoneNormalizer::find_user_by_phone($p_norm['e164'], $uid)) {
                    $errors->add('billing_phone_duplicate', __('This phone number is already linked to another account.', 'jewelry-luxury'));
                }
            } else {
                $digits = preg_replace('/\D+/', '', $phone);
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    $errors->add('billing_phone_error', __('Please enter a valid phone number.', 'jewelry-luxury'));
                }
            }
        }
    }
    if (!empty($_POST['password_1']) && class_exists('\Aurum\Core\Auth\GoogleOAuthService')) {
        $new_pass = (string) wp_unslash($_POST['password_1']);
        $email    = isset($_POST['account_email']) ? sanitize_email(wp_unslash($_POST['account_email'])) : '';
        $first    = isset($_POST['account_first_name']) ? sanitize_text_field(wp_unslash($_POST['account_first_name'])) : '';
        $last     = isset($_POST['account_last_name']) ? sanitize_text_field(wp_unslash($_POST['account_last_name'])) : '';
        $pw_err   = \Aurum\Core\Auth\GoogleOAuthService::validate_strong_password($new_pass, $email, $first, $last);
        if ($pw_err !== null) {
            $errors->add('password_strength_error', $pw_err);
        }
    }
}

add_action('woocommerce_save_account_details', 'jl_save_edit_account_phone_field', 10, 1);
function jl_save_edit_account_phone_field($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return;
    }
    if (isset($_POST['billing_phone'])) {
        $phone = trim(sanitize_text_field(wp_unslash($_POST['billing_phone'])));
        if (class_exists('\Aurum\Core\Auth\PhoneNormalizer')) {
            \Aurum\Core\Auth\PhoneNormalizer::sync_user_phone($user_id, $phone);
        } else {
            update_user_meta($user_id, 'billing_phone', $phone);
            update_user_meta($user_id, '_jl_phone', $phone);
        }
    }
    if (!empty($_POST['account_first_name'])) {
        $f = sanitize_text_field(wp_unslash($_POST['account_first_name']));
        update_user_meta($user_id, 'billing_first_name', $f);
        update_user_meta($user_id, 'shipping_first_name', $f);
    }
    if (!empty($_POST['account_last_name'])) {
        $l = sanitize_text_field(wp_unslash($_POST['account_last_name']));
        update_user_meta($user_id, 'billing_last_name', $l);
        update_user_meta($user_id, 'shipping_last_name', $l);
    }
    jl_sync_client_record($user_id);
}

// 6. Storefront Quick Auth Modal (Login & Register Tabs + Official Google OAuth + 10% Welcome Badge)
add_action('wp_footer', 'jl_render_storefront_auth_modal', 25);
function jl_render_storefront_auth_modal() {
    if (is_user_logged_in() || is_admin()) {
        return;
    }
    $brand    = get_option('jl_brand_name', 'AURUM');
    $lost_url = function_exists('wc_lostpassword_url') ? wc_lostpassword_url() : wp_lostpassword_url();
    $percent  = class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')
        ? (int) \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_settings()['percent']
        : 10;
    ?>
    <div class="jl-auth-modal-backdrop" id="jlAuthModalBackdrop" aria-hidden="true"></div>
    <div class="jl-auth-modal" id="jlAuthModal" role="dialog" aria-modal="true" aria-labelledby="jlAuthModalTitle" aria-hidden="true">
        <button type="button" class="jl-auth-modal__close" id="jlAuthModalClose" aria-label="Close">×</button>

        <div class="jl-auth-modal__head">
            <span class="jl-auth-modal__eyebrow">◆ <?php echo esc_html($brand); ?> PRIVATE CLIENT</span>
            <h2 id="jlAuthModalTitle">Sign in or Join <?php echo esc_html($brand); ?></h2>
            <p class="jl-auth-modal__sub">Unlock your personal <strong><?php echo (int) $percent; ?>% Welcome Discount</strong> on your first order.</p>
        </div>

        <div class="jl-auth-modal__tabs" role="tablist">
            <button type="button" class="jl-auth-modal__tab is-active" data-modal-tab="login" role="tab" aria-selected="true">Sign In</button>
            <button type="button" class="jl-auth-modal__tab" data-modal-tab="register" role="tab" aria-selected="false">Create Account <span class="jl-auth-tab-badge">-<?php echo (int) $percent; ?>%</span></button>
        </div>

        <!-- Modal Login View -->
        <div class="jl-auth-modal__pane is-active" data-modal-pane="login">
            <?php jl_render_google_auth_button('login', 'or sign in with email or phone'); ?>
            <form class="jl-modal-auth-form" id="jlModalLoginForm" novalidate>
                <div class="jl-modal-alert" role="alert" aria-live="polite"></div>
                <div class="jl-field-group">
                    <label for="jlModalLoginEmail">Email, Phone Number, or Username <span class="required">*</span></label>
                    <input type="text" id="jlModalLoginEmail" name="identifier" autocomplete="username" required placeholder="you@example.com or +998 90 123 45 67">
                    <span class="jl-field-error" role="alert"></span>
                </div>
                <div class="jl-field-group">
                    <label for="jlModalLoginPass">Password <span class="required">*</span></label>
                    <span class="password-input">
                        <input type="password" id="jlModalLoginPass" name="password" autocomplete="current-password" required placeholder="Enter your password">
                    </span>
                    <span class="jl-field-error" role="alert"></span>
                </div>
                <div class="jl-modal-row-between">
                    <label class="jl-modal-check"><input type="checkbox" name="remember" value="1" checked> <span>Remember me</span></label>
                    <a href="<?php echo esc_url($lost_url); ?>" class="jl-modal-link" data-open-forgot-pane="1">Forgot password?</a>
                </div>
                <button type="submit" class="jl-auth-submit-btn" data-default-label="Sign In">
                    <span class="jl-btn-text">Sign In</span>
                    <span class="jl-btn-spinner" aria-hidden="true"></span>
                </button>
            </form>
        </div>

        <!-- Modal Forgot Password View -->
        <div class="jl-auth-modal__pane" data-modal-pane="forgot">
            <form class="jl-modal-auth-form" id="jlModalForgotForm" novalidate>
                <div class="jl-modal-alert" role="alert" aria-live="polite"></div>
                <p class="jl-auth-card-desc">Enter your registered email address or phone number and we will send password reset instructions.</p>
                <div class="jl-field-group">
                    <label for="jlModalForgotId">Email Address or Phone Number <span class="required">*</span></label>
                    <input type="text" id="jlModalForgotId" name="identifier" autocomplete="email" required placeholder="you@example.com or +998 90 123 45 67">
                    <span class="jl-field-error" role="alert"></span>
                </div>
                <button type="submit" class="jl-auth-submit-btn" data-default-label="Send Reset Link">
                    <span class="jl-btn-text">Send Reset Link</span>
                    <span class="jl-btn-spinner" aria-hidden="true"></span>
                </button>
                <div style="text-align:center;margin-top:12px;">
                    <button type="button" class="jl-modal-link" data-modal-tab="login" style="background:none;border:0;cursor:pointer;">← Back to Sign In</button>
                </div>
            </form>
        </div>

        <!-- Modal Registration View -->
        <div class="jl-auth-modal__pane" data-modal-pane="register">
            <?php jl_render_google_auth_button('register', 'or register with email'); ?>
            <form class="jl-modal-auth-form" id="jlModalRegisterForm" novalidate>
                <div class="jl-modal-alert" role="alert" aria-live="polite"></div>
                <div class="jl-reg-name-row">
                    <div class="jl-field-group">
                        <label for="jlModalRegFirst">First Name <span class="required">*</span></label>
                        <input type="text" id="jlModalRegFirst" name="first_name" autocomplete="given-name" required minlength="2" placeholder="e.g. Madina">
                        <span class="jl-field-error" role="alert"></span>
                    </div>
                    <div class="jl-field-group">
                        <label for="jlModalRegLast">Last Name <span class="required">*</span></label>
                        <input type="text" id="jlModalRegLast" name="last_name" autocomplete="family-name" required minlength="2" placeholder="e.g. Karimova">
                        <span class="jl-field-error" role="alert"></span>
                    </div>
                </div>
                <div class="jl-field-group">
                    <label for="jlModalRegEmail">Email Address <span class="required">*</span></label>
                    <input type="email" id="jlModalRegEmail" name="email" autocomplete="email" required placeholder="you@example.com">
                    <span class="jl-field-error" role="alert"></span>
                </div>
                <div class="jl-field-group">
                    <label for="jlModalRegPhone">Phone Number <span class="optional">(optional — enables phone sign-in)</span></label>
                    <input type="tel" id="jlModalRegPhone" name="billing_phone" autocomplete="tel" placeholder="+998 90 123 45 67">
                    <span class="jl-field-error" role="alert"></span>
                </div>
                <div class="jl-field-group">
                    <label for="jlModalRegPass">Password <span class="required">*</span></label>
                    <span class="password-input">
                        <input type="password" id="jlModalRegPass" name="password" autocomplete="new-password" required minlength="8" placeholder="Minimum 8 characters">
                    </span>
                    <span class="jl-field-error" role="alert"></span>
                </div>
                <div class="jl-pw-strength" id="jlModalPwStrength" aria-live="polite">
                    <div class="jl-pw-strength__bars"><span></span><span></span><span></span><span></span></div>
                    <span class="jl-pw-strength__text">Use at least 8 characters with uppercase, lowercase, and numbers</span>
                    <ul class="jl-pw-reqs" aria-label="Password requirements">
                        <li data-req="len">At least 8 characters</li>
                        <li data-req="upper">One uppercase (A-Z)</li>
                        <li data-req="lower">One lowercase (a-z)</li>
                        <li data-req="num">One number (0-9)</li>
                    </ul>
                </div>
                <div class="jl-field-group">
                    <label for="jlModalRegConfirm">Confirm Password <span class="required">*</span></label>
                    <span class="password-input">
                        <input type="password" id="jlModalRegConfirm" name="confirm_password" autocomplete="new-password" required minlength="8" placeholder="Re-enter your password">
                    </span>
                    <span class="jl-field-error" role="alert"></span>
                </div>
                <button type="submit" class="jl-auth-submit-btn" data-default-label="Create Account &amp; Unlock <?php echo (int) $percent; ?>% Off">
                    <span class="jl-btn-text">Create Account &amp; Unlock <?php echo (int) $percent; ?>% Off</span>
                    <span class="jl-btn-spinner" aria-hidden="true"></span>
                </button>
            </form>
        </div>
    </div>
    <?php
}

// 6b. Post-Registration Success Celebration Modal (Email/Password & Google OAuth)
add_action('wp_footer', 'jl_render_registration_success_modal', 26);
function jl_render_registration_success_modal() {
    if (is_admin()) {
        return;
    }
    $msg_key   = isset($_GET['jl_auth_msg']) ? sanitize_key(wp_unslash((string) $_GET['jl_auth_msg'])) : '';
    $auto_open = is_user_logged_in() && in_array($msg_key, ['welcome_registered', 'google_welcome'], true);
    $shop_url  = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
    if (!$shop_url) {
        $shop_url = home_url('/shop/');
    }

    $coupon_code = '';
    $percent     = 10;
    if (is_user_logged_in() && class_exists('\Aurum\Core\Promotions\WelcomeDiscountService')) {
        $disc = \Aurum\Core\Promotions\WelcomeDiscountService::instance()->get_user_discount(get_current_user_id());
        if (!empty($disc['code'])) {
            $coupon_code = (string) $disc['code'];
        }
        if (!empty($disc['percent'])) {
            $percent = (int) $disc['percent'];
        }
    }
    $success_headline = (string) get_option('jl_reg_success_message', "Registration successful! You've unlocked a 10% welcome discount!");
    if (trim($success_headline) === '') {
        $success_headline = "Registration successful! You've unlocked a 10% welcome discount!";
    }
    ?>
    <style>
        .jl-reg-success-backdrop {
            position: fixed; inset: 0; background: rgba(15, 10, 12, 0.68); backdrop-filter: blur(6px);
            z-index: 100040; opacity: 0; pointer-events: none; transition: opacity 0.25s ease;
        }
        .jl-reg-success-backdrop.is-open { opacity: 1; pointer-events: auto; }
        .jl-reg-success-modal {
            position: fixed; top: 50%; left: 50%; transform: translate(-50%, -46%) scale(0.96);
            width: min(460px, calc(100vw - 32px)); max-height: 90dvh; overflow-y: auto;
            background: #FFFFFF; border-radius: 22px;
            border: 1px solid rgba(122, 22, 38, 0.14); border-top: 4px solid #7A1626;
            box-shadow: 0 28px 70px rgba(20, 6, 10, 0.34); padding: 34px 28px 28px;
            text-align: center; z-index: 100041; opacity: 0; pointer-events: none;
            transition: opacity 0.25s ease, transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
            font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
        }
        .jl-reg-success-modal.is-open {
            opacity: 1; pointer-events: auto; transform: translate(-50%, -50%) scale(1);
        }
        .jl-reg-success__close {
            position: absolute; top: 12px; right: 12px; width: 44px; height: 44px; min-width: 44px; min-height: 44px; border-radius: 999px;
            border: 1px solid #E2E8F0; background: #F8FAFC; color: #475569; font-size: 20px; line-height: 1;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
        }
        .jl-reg-success__close:hover { background: #F1F5F9; color: #0F172A; }
        .jl-reg-success__icon {
            width: 68px; height: 68px; margin: 0 auto 18px; border-radius: 999px;
            background: linear-gradient(135deg, #DCFCE7 0%, #BBF7D0 100%);
            color: #15803D; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 10px 24px rgba(21, 128, 61, 0.18);
        }
        .jl-reg-success__eyebrow {
            display: inline-block; font-size: 11px; font-weight: 700; letter-spacing: 0.16em;
            text-transform: uppercase; color: #7A1626; margin-bottom: 8px;
        }
        .jl-reg-success__title {
            margin: 0 0 10px; font-size: 21px; line-height: 1.35; font-weight: 700; color: #0F172A;
        }
        .jl-reg-success__sub {
            margin: 0 0 20px; font-size: 14px; line-height: 1.55; color: #475569;
        }
        .jl-reg-success__coupon {
            background: #FDF8F6; border: 1.5px dashed #C79A6B; border-radius: 14px;
            padding: 14px 16px; margin-bottom: 22px; display: flex; align-items: center;
            justify-content: space-between; gap: 12px;
        }
        .jl-reg-success__coupon.is-hidden { display: none; }
        .jl-reg-success__coupon-meta { text-align: left; }
        .jl-reg-success__coupon-label {
            display: block; font-size: 11px; font-weight: 600; text-transform: uppercase;
            letter-spacing: 0.08em; color: #7A1626; margin-bottom: 3px;
        }
        .jl-reg-success__coupon-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 17px;
            font-weight: 700; color: #0F172A; letter-spacing: 0.06em; background: transparent; padding: 0;
        }
        .jl-reg-success__copy {
            min-height: 44px; display: inline-flex; align-items: center; justify-content: center;
            padding: 8px 14px; border-radius: 10px; border: 1px solid #7A1626; background: #FFFFFF;
            color: #7A1626; font-size: 12.5px; font-weight: 600; cursor: pointer; white-space: nowrap;
        }
        .jl-reg-success__copy:hover { background: #7A1626; color: #FFFFFF; }
        .jl-reg-success__cta {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            width: 100%; min-height: 48px; padding: 12px 24px; border-radius: 999px;
            background: linear-gradient(135deg, #7A1626 0%, #5E0F1D 100%); color: #FFFFFF !important;
            font-size: 14px; font-weight: 700; letter-spacing: 0.06em; text-decoration: none !important;
            box-shadow: 0 12px 26px rgba(122, 22, 38, 0.28); transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .jl-reg-success__cta:hover {
            transform: translateY(-1px); box-shadow: 0 16px 30px rgba(122, 22, 38, 0.36); color: #FFFFFF !important;
        }
        @media (max-width: 460px) {
            .jl-reg-success-modal { padding: 28px 18px 22px; }
            .jl-reg-success__coupon { flex-direction: column; align-items: stretch; text-align: center; }
            .jl-reg-success__coupon-meta { text-align: center; }
            .jl-reg-success__copy { width: 100%; }
        }
    </style>
    <div class="jl-reg-success-backdrop<?php echo $auto_open ? ' is-open' : ''; ?>" id="jlRegSuccessBackdrop" aria-hidden="<?php echo $auto_open ? 'false' : 'true'; ?>"></div>
    <div class="jl-reg-success-modal<?php echo $auto_open ? ' is-open' : ''; ?>" id="jlRegSuccessModal" role="dialog" aria-modal="true" aria-labelledby="jlRegSuccessTitle" aria-hidden="<?php echo $auto_open ? 'false' : 'true'; ?>" data-shop-url="<?php echo esc_url($shop_url); ?>">
        <button type="button" class="jl-reg-success__close" id="jlRegSuccessClose" aria-label="Close">×</button>
        <div class="jl-reg-success__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
        </div>
        <span class="jl-reg-success__eyebrow">◆ <?php echo (int) $percent; ?>% WELCOME PRIVILEGE ACTIVE</span>
        <h2 class="jl-reg-success__title" id="jlRegSuccessTitle"><?php echo esc_html($success_headline); ?></h2>
        <p class="jl-reg-success__sub">Your personal <?php echo (int) $percent; ?>% welcome discount has been automatically activated for your first order.</p>
        <div class="jl-reg-success__coupon<?php echo $coupon_code === '' ? ' is-hidden' : ''; ?>" id="jlRegSuccessCouponBox">
            <div class="jl-reg-success__coupon-meta">
                <span class="jl-reg-success__coupon-label">Your <?php echo (int) $percent; ?>% coupon code</span>
                <code class="jl-reg-success__coupon-code" id="jlRegSuccessCouponCode"><?php echo esc_html($coupon_code); ?></code>
            </div>
            <button type="button" class="jl-reg-success__copy jl-welcome-copy-btn" id="jlRegSuccessCopyBtn" data-copy-code="<?php echo esc_attr($coupon_code); ?>">Copy code</button>
        </div>
        <a href="<?php echo esc_url($shop_url); ?>" class="jl-reg-success__cta" id="jlRegSuccessShopCta">Browse Collection →</a>
    </div>
    <script>
        (function() {
            var modal = document.getElementById('jlRegSuccessModal');
            var backdrop = document.getElementById('jlRegSuccessBackdrop');
            var closeBtn = document.getElementById('jlRegSuccessClose');
            if (!modal || !backdrop) return;

            function closeSuccessModal() {
                modal.classList.remove('is-open');
                backdrop.classList.remove('is-open');
                modal.setAttribute('aria-hidden', 'true');
                backdrop.setAttribute('aria-hidden', 'true');
            }

            window.jlOpenRegistrationSuccessModal = function(code, shopUrl) {
                var box = document.getElementById('jlRegSuccessCouponBox');
                var codeEl = document.getElementById('jlRegSuccessCouponCode');
                var copyBtn = document.getElementById('jlRegSuccessCopyBtn');
                var cta = document.getElementById('jlRegSuccessShopCta');
                if (code && box && codeEl && copyBtn) {
                    codeEl.textContent = code;
                    copyBtn.setAttribute('data-copy-code', code);
                    box.classList.remove('is-hidden');
                }
                if (shopUrl && cta) {
                    cta.setAttribute('href', shopUrl);
                }
                modal.classList.add('is-open');
                backdrop.classList.add('is-open');
                modal.setAttribute('aria-hidden', 'false');
                backdrop.setAttribute('aria-hidden', 'false');
            };

            if (closeBtn) closeBtn.addEventListener('click', closeSuccessModal);
            backdrop.addEventListener('click', closeSuccessModal);
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && modal.classList.contains('is-open')) {
                    closeSuccessModal();
                }
            });
        })();
    </script>
    <?php
}

// 7. Branded Luxury AURUM Styling for WordPress Admin Login (/wp-login.php)
add_filter('login_headerurl', fn() => home_url('/'));
add_filter('login_headertext', fn() => get_option('jl_brand_name', 'AURUM'));
add_action('login_enqueue_scripts', 'jl_render_luxury_wp_login_styles');
function jl_render_luxury_wp_login_styles() {
    ?>
    <style>
        body.login {
            background: radial-gradient(circle at 50% 0%, #5E0F1D 0%, #2A070F 52%, #140307 100%) !important;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
            padding: 24px 16px;
            box-sizing: border-box;
        }
        #login { width: 100% !important; max-width: 420px !important; padding: 0 !important; margin: 0 auto !important; }
        .login h1 { margin-bottom: 22px !important; }
        .login h1 a {
            background-image: none !important; text-indent: 0 !important; width: auto !important; height: auto !important;
            display: inline-flex !important; flex-direction: column; align-items: center; gap: 6px;
            color: #FFFFFF !important; font-family: "Cormorant Garamond", Georgia, serif; font-size: 32px !important;
            font-weight: 700 !important; letter-spacing: 0.24em; text-transform: uppercase; text-decoration: none !important; box-shadow: none !important;
        }
        .login h1 a::before { content: "◆"; font-size: 20px; letter-spacing: 0; color: #E6C7A2; margin-bottom: 2px; }
        .login h1 a::after { content: "FINE JEWELLERY ADMIN"; font-family: -apple-system, BlinkMacSystemFont, "Inter", sans-serif; font-size: 10px; font-weight: 600; letter-spacing: 0.28em; color: rgba(255, 255, 255, 0.72); }
        .login form { background: #FFFFFF !important; border: 1px solid rgba(255, 255, 255, 0.14) !important; border-top: 4px solid #7A1626 !important; border-radius: 18px !important; padding: 32px 30px 28px !important; box-shadow: 0 24px 60px rgba(0, 0, 0, 0.42) !important; margin-top: 0 !important; }
        .login label { font-size: 12.5px !important; font-weight: 600 !important; color: #334155 !important; margin-bottom: 6px !important; display: inline-block; }
        .login form .input, .login input[type="text"], .login input[type="password"] { background: #F8FAFC !important; border: 1px solid #D4DCE6 !important; border-radius: 10px !important; padding: 10px 14px !important; font-size: 15px !important; color: #0F172A !important; box-shadow: none !important; min-height: 44px; margin-bottom: 16px !important; }
        .login form .input:focus { border-color: #7A1626 !important; background: #FFFFFF !important; box-shadow: 0 0 0 3px rgba(122, 22, 38, 0.14) !important; }
        .login .wp-pwd .button.wp-hide-pw { top: 2px !important; right: 4px !important; height: 40px !important; color: #64748B !important; }
        .login .forgetmenot { margin: 4px 0 18px !important; float: none !important; }
        .login .submit { margin: 0 !important; padding: 0 !important; }
        .login .button-primary { width: 100% !important; float: none !important; height: 46px !important; line-height: 44px !important; border-radius: 999px !important; background: linear-gradient(135deg, #7A1626, #5E0F1D) !important; border: none !important; font-size: 13px !important; font-weight: 700 !important; letter-spacing: 0.12em !important; text-transform: uppercase; box-shadow: 0 10px 24px rgba(122, 22, 38, 0.28) !important; }
        .login .button-primary:hover { background: linear-gradient(135deg, #8F1D30, #7A1626) !important; }
        .login #nav, .login #backtoblog { text-align: center !important; margin: 16px 0 0 !important; padding: 0 !important; }
        .login #nav a, .login #backtoblog a { color: rgba(255, 255, 255, 0.78) !important; font-size: 13px; text-decoration: none; }
        .login #nav a:hover, .login #backtoblog a:hover { color: #FFFFFF !important; text-decoration: underline; }
        .login .message, .login .notice, .login #login_error { border-radius: 12px !important; border-left-width: 4px !important; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2) !important; }
        .language-switcher { display: none !important; }
    </style>
    <?php
}

/**
 * 8. Sync WordPress / WooCommerce user + Google OAuth + 10% Welcome Discount into wp_jl_clients.
 */
function jl_sync_client_record($user_id, array $overrides = []) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !function_exists('jl_db_table')) {
        return false;
    }
    $u = get_userdata($user_id);
    if (!$u instanceof WP_User) {
        return false;
    }

    $table = jl_db_table('clients');
    if (class_exists('\Aurum\Core\Database\Migrator')) {
        if (get_option('jl_db_schema_version') !== \Aurum\Core\Database\Migrator::SCHEMA_VERSION) {
            \Aurum\Core\Database\Migrator::instance()->run();
        }
    }

    $first = isset($overrides['first_name']) && $overrides['first_name'] !== ''
        ? trim((string) $overrides['first_name'])
        : trim((string) (get_user_meta($user_id, 'first_name', true) ?: get_user_meta($user_id, 'billing_first_name', true)));
    $last = isset($overrides['last_name']) && $overrides['last_name'] !== ''
        ? trim((string) $overrides['last_name'])
        : trim((string) (get_user_meta($user_id, 'last_name', true) ?: get_user_meta($user_id, 'billing_last_name', true)));
    $full  = trim($first . ' ' . $last) ?: (string) $u->display_name;
    $phone = isset($overrides['phone']) && $overrides['phone'] !== ''
        ? trim((string) $overrides['phone'])
        : trim((string) (get_user_meta($user_id, 'billing_phone', true) ?: get_user_meta($user_id, '_jl_phone', true)));
    $city  = trim((string) get_user_meta($user_id, 'billing_city', true));
    $addr  = trim((string) get_user_meta($user_id, 'billing_address_1', true));
    if ($phone !== '' && class_exists('\Aurum\Core\Auth\PhoneNormalizer')) {
        $p_norm = \Aurum\Core\Auth\PhoneNormalizer::normalize($phone);
        if (!$p_norm['empty'] && $p_norm['valid']) {
            $phone = $p_norm['display'];
        }
    }
    $roles = (array) $u->roles;
    $role  = !empty($roles) ? sanitize_key((string) reset($roles)) : 'customer';
    $acc   = (string) get_user_meta($user_id, '_jl_account_status', true);
    $acc   = $acc === 'deactivated' ? 'deactivated' : 'active';
    $via   = isset($overrides['registered_via'])
        ? sanitize_key((string) $overrides['registered_via'])
        : sanitize_key((string) (get_user_meta($user_id, '_jl_registered_via', true) ?: 'wordpress'));

    $google_sub = (string) get_user_meta($user_id, '_jl_google_sub', true);
    $avatar_url = (string) get_user_meta($user_id, '_jl_google_avatar_url', true);
    $provider   = isset($overrides['auth_provider'])
        ? sanitize_key((string) $overrides['auth_provider'])
        : sanitize_key((string) (get_user_meta($user_id, '_jl_auth_provider', true) ?: ($google_sub !== '' ? 'google' : 'email')));

    $w_code   = (string) get_user_meta($user_id, '_jl_welcome_coupon_code', true);
    $w_status = (string) (get_user_meta($user_id, '_jl_welcome_discount_status', true) ?: ($w_code !== '' ? 'available' : 'none'));
    $w_order  = (int) get_user_meta($user_id, '_jl_welcome_discount_order_id', true);
    $w_used   = (string) get_user_meta($user_id, '_jl_welcome_discount_used_at', true);

    $ip = class_exists('\Aurum\Core\Security\RateLimiterFirewall')
        ? \Aurum\Core\Security\RateLimiterFirewall::instance()->get_client_ip()
        : (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE user_id = %d LIMIT 1", $user_id), ARRAY_A);
    $now      = current_time('mysql');

    $data = [
        'user_id'                   => $user_id,
        'username'                  => (string) $u->user_login,
        'first_name'                => $first,
        'last_name'                 => $last,
        'full_name'                 => $full,
        'email'                     => strtolower(trim((string) $u->user_email)),
        'phone'                     => $phone,
        'city'                      => $city,
        'address'                   => $addr,
        'role'                      => $role,
        'account_status'            => $acc,
        'registered_via'            => $via,
        'auth_provider'             => $provider,
        'google_sub'                => $google_sub,
        'avatar_url'                => $avatar_url,
        'welcome_coupon_code'       => $w_code,
        'welcome_discount_status'   => $w_status,
        'welcome_discount_order_id' => $w_order,
        'welcome_discount_used_at'  => $w_used !== '' ? $w_used : null,
        'registered_at'             => (string) ($u->user_registered ?: $now),
        'updated_at'                => $now,
    ];

    if ($existing) {
        if (!empty($overrides['record_login'])) {
            $data['last_ip']       = $ip;
            $data['login_count']   = ((int) $existing['login_count']) + 1;
            $data['last_login_at'] = $now;
        }
        $wpdb->update($table, $data, ['id' => (int) $existing['id']]);
    } else {
        $data['registration_ip'] = !empty($overrides['is_new']) ? $ip : '';
        $data['last_ip']         = !empty($overrides['record_login']) ? $ip : '';
        $data['login_count']     = !empty($overrides['record_login']) ? 1 : 0;
        $data['last_login_at']   = !empty($overrides['record_login']) ? $now : null;
        $wpdb->insert($table, $data);
    }

    return true;
}

// One-time backfill of existing WordPress users into upgraded wp_jl_clients schema
add_action('init', function () {
    if (get_option('jl_clients_backfilled_v2') === '1') {
        return;
    }
    if (class_exists('\Aurum\Core\Database\Migrator')) {
        \Aurum\Core\Database\Migrator::instance()->run();
    }
    $users = get_users(['fields' => 'ID', 'number' => -1]);
    foreach ((array) $users as $uid) {
        jl_sync_client_record((int) $uid);
    }
    update_option('jl_clients_backfilled_v2', '1', false);
}, 25);

// Native /wp-login.php?action=register First Name & Last Name support
add_action('register_form', function () {
    $first = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash($_POST['first_name'])) : '';
    $last  = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash($_POST['last_name'])) : '';
    ?>
    <p><label for="wp_reg_first">First Name<br><input type="text" name="first_name" id="wp_reg_first" class="input" value="<?php echo esc_attr($first); ?>" required></label></p>
    <p><label for="wp_reg_last">Last Name<br><input type="text" name="last_name" id="wp_reg_last" class="input" value="<?php echo esc_attr($last); ?>" required></label></p>
    <?php
});

// Keep wp_jl_clients & dashboard caches synced on EVERY WordPress user lifecycle event
add_action('user_register', function ($user_id) {
    $first = isset($_POST['first_name'])
        ? trim(sanitize_text_field(wp_unslash($_POST['first_name'])))
        : (isset($_POST['billing_first_name']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_first_name']))) : '');
    $last  = isset($_POST['last_name'])
        ? trim(sanitize_text_field(wp_unslash($_POST['last_name'])))
        : (isset($_POST['billing_last_name']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_last_name']))) : '');
    $phone = isset($_POST['billing_phone']) ? trim(sanitize_text_field(wp_unslash($_POST['billing_phone']))) : '';

    if ($first !== '') {
        update_user_meta($user_id, 'first_name', $first);
        update_user_meta($user_id, 'billing_first_name', $first);
    }
    if ($last !== '') {
        update_user_meta($user_id, 'last_name', $last);
        update_user_meta($user_id, 'billing_last_name', $last);
    }
    if ($phone !== '') {
        if (class_exists('\Aurum\Core\Auth\PhoneNormalizer')) {
            $phone = \Aurum\Core\Auth\PhoneNormalizer::sync_user_phone((int) $user_id, $phone);
        } else {
            update_user_meta($user_id, 'billing_phone', $phone);
            update_user_meta($user_id, '_jl_phone', $phone);
        }
    }
    jl_sync_client_record((int) $user_id, [
        'first_name' => $first,
        'last_name'  => $last,
        'phone'      => $phone,
        'is_new'     => true,
    ]);
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::forget('dashboard_stats');
    }
}, 20);

add_action('profile_update', function ($user_id) {
    jl_sync_client_record((int) $user_id);
}, 20);

add_action('wp_login', function ($user_login, $user) {
    if ($user instanceof WP_User) {
        jl_sync_client_record((int) $user->ID, ['record_login' => true]);
    }
}, 20, 2);

add_action('woocommerce_checkout_update_user_meta', function ($customer_id) {
    if ($customer_id) {
        jl_sync_client_record((int) $customer_id);
    }
}, 20);

add_action('deleted_user', function ($user_id) {
    global $wpdb;
    if (function_exists('jl_db_table')) {
        $wpdb->delete(jl_db_table('clients'), ['user_id' => (int) $user_id], ['%d']);
    }
    if (class_exists('\Aurum\Core\Cache\CacheManager')) {
        \Aurum\Core\Cache\CacheManager::forget('dashboard_stats');
    }
});
