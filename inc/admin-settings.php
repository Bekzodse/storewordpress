<?php
/**
 * WordPress Admin Panel -> Legacy Store Settings Page
 * Manage daily gold buyback rates, contact information, OAuth, and Telegram notifications.
 */

if (!defined('ABSPATH')) {
    exit;
}

// Settings page is registered as a submenu inside AURUM Store Admin Panel (inc/admin-panel.php)
// Keeping register_setting hooks intact for backwards compatibility.

add_action('admin_init', 'jl_register_settings');
function jl_register_settings() {
    register_setting('jl_settings_group', 'jl_brand_name');
    register_setting('jl_settings_group', 'jl_brand_subtitle');
    register_setting('jl_settings_group', 'jl_store_phone');
    register_setting('jl_settings_group', 'jl_store_email');
    register_setting('jl_settings_group', 'jl_store_address');

    register_setting('jl_settings_group', 'jl_show_buyback_banner');
    register_setting('jl_settings_group', 'jl_usd_rate');
    register_setting('jl_settings_group', 'jl_buyback_999');
    register_setting('jl_settings_group', 'jl_buyback_999_note');
    register_setting('jl_settings_group', 'jl_buyback_585');
    register_setting('jl_settings_group', 'jl_buyback_585_note');

    $preserve_masked_secret = static function ($opt_name) {
        return static function ($val) use ($opt_name) {
            $clean = trim(sanitize_text_field((string) $val));
            if ($clean !== '' && class_exists('\Aurum\Core\WooCommerce\StripeSecurityService') && \Aurum\Core\WooCommerce\StripeSecurityService::is_masked_placeholder($clean)) {
                return (string) get_option($opt_name, '');
            }
            return $clean;
        };
    };

    register_setting('jl_settings_group', 'jl_tg_token', ['sanitize_callback' => $preserve_masked_secret('jl_tg_token')]);
    register_setting('jl_settings_group', 'jl_tg_chat_id', ['sanitize_callback' => 'sanitize_text_field']);

    // Google OAuth 2.0 Credentials
    register_setting('jl_settings_group', 'jl_google_client_id', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('jl_settings_group', 'jl_google_client_secret', ['sanitize_callback' => $preserve_masked_secret('jl_google_client_secret')]);

    // 10% Welcome Discount Controls
    register_setting('jl_settings_group', 'jl_welcome_discount_enabled');
    register_setting('jl_settings_group', 'jl_welcome_discount_percent');
    register_setting('jl_settings_group', 'jl_welcome_discount_days');
    register_setting('jl_settings_group', 'jl_welcome_discount_auto_apply');
}

function jl_render_admin_settings_page() {
    ?>
    <div class="wrap jl-settings-wrap">
        <h1>💎 Fine Jewelry Store Settings</h1>
        <form method="post" action="options.php" class="jl-settings-card">
            <?php settings_fields('jl_settings_group'); ?>
            <?php do_settings_sections('jl_settings_group'); ?>

            <table class="form-table">
                <tr><th colspan="2"><h2>1. Brand &amp; Contact Information</h2></th></tr>
                <tr>
                    <th>Brand Name (Header)</th>
                    <td><input type="text" name="jl_brand_name" value="<?php echo esc_attr(get_option('jl_brand_name', 'AURUM')); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th>Brand Subtitle</th>
                    <td><input type="text" name="jl_brand_subtitle" value="<?php echo esc_attr(get_option('jl_brand_subtitle', 'FINE JEWELLERY BOUTIQUE')); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th>Phone Number</th>
                    <td><input type="text" name="jl_store_phone" value="<?php echo esc_attr(get_option('jl_store_phone', '+998 71 205 22 22')); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th>Email</th>
                    <td><input type="email" name="jl_store_email" value="<?php echo esc_attr(get_option('jl_store_email', 'info@aurum.uz')); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th>Boutique Address</th>
                    <td><input type="text" name="jl_store_address" value="<?php echo esc_attr(get_option('jl_store_address', '100097, Tashkent, Uzbekistan, Chilonzor District, Building 50')); ?>" class="large-text"></td>
                </tr>

                <tr><th colspan="2"><h2>2. Currency &amp; Daily Gold Buyback Rates (USD)</h2></th></tr>
                <tr>
                    <th>Store Currency</th>
                    <td><input type="hidden" name="jl_usd_rate" value="1"><strong>USD ($)</strong> — Native US Dollar pricing active across Storefront, WooCommerce &amp; Stripe.</td>
                </tr>
                <tr>
                    <th>Show Buyback Banner in Catalog</th>
                    <td><input type="checkbox" name="jl_show_buyback_banner" value="1" <?php checked(1, get_option('jl_show_buyback_banner', '1'), true); ?>> Enable</td>
                </tr>
                <tr>
                    <th>999.9 Gold Rate (per 1 g, USD)</th>
                    <td><input type="text" name="jl_buyback_999" value="<?php echo esc_attr(get_option('jl_buyback_999', '$112')); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th>999.9 Gold Note</th>
                    <td><input type="text" name="jl_buyback_999_note" value="<?php echo esc_attr(get_option('jl_buyback_999_note', "Today's official buyback rate")); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th>585 Gold Rate (per 1 g, USD)</th>
                    <td><input type="text" name="jl_buyback_585" value="<?php echo esc_attr(get_option('jl_buyback_585', '$59')); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th>585 Gold Note</th>
                    <td><input type="text" name="jl_buyback_585_note" value="<?php echo esc_attr(get_option('jl_buyback_585_note', 'Current daily valuation')); ?>" class="regular-text"></td>
                </tr>

                <tr><th colspan="2"><h2>3. Telegram &amp; Security Credentials</h2></th></tr>
                <tr>
                    <th>Telegram Bot Token</th>
                    <td>
                        <?php
                        $raw_tg = (string) get_option('jl_tg_token', '');
                        $masked_tg = class_exists('\Aurum\Core\WooCommerce\StripeSecurityService')
                            ? \Aurum\Core\WooCommerce\StripeSecurityService::mask_secret($raw_tg)
                            : ($raw_tg !== '' ? str_repeat('•', 16) : '');
                        ?>
                        <input type="password" name="jl_tg_token" value="<?php echo esc_attr($masked_tg); ?>" class="regular-text" autocomplete="new-password" placeholder="Recommended: set AURUM_TG_TOKEN in server env">
                        <p class="description">Masked on display. For production security, set <code>AURUM_TG_TOKEN</code>, <code>AURUM_TG_CHAT_ID</code>, and <code>AURUM_WEBHOOK_SECRET</code> via environment variables or <code>wp-config.php</code> constants.</p>
                    </td>
                </tr>
                <tr>
                    <th>Admin Chat ID</th>
                    <td><input type="text" name="jl_tg_chat_id" value="<?php echo esc_attr(get_option('jl_tg_chat_id', '')); ?>" class="regular-text" placeholder="-100123456789"></td>
                </tr>

                <?php
                $oauth_svc    = class_exists('\Aurum\Core\Auth\GoogleOAuthService') ? \Aurum\Core\Auth\GoogleOAuthService::instance() : null;
                $oauth_ready  = $oauth_svc ? $oauth_svc->is_configured() : false;
                $redirect_uri = $oauth_svc ? $oauth_svc->get_redirect_uri() : rest_url('aurum/v1/auth/google/callback');
                ?>
                <tr><th colspan="2"><h2>4. Google OAuth 2.0 Authentication (PKCE S256)</h2></th></tr>
                <tr>
                    <th>OAuth Status</th>
                    <td>
                        <?php if ($oauth_ready) : ?>
                            <span style="display:inline-block;padding:4px 10px;border-radius:999px;background:#dcfce7;color:#166534;font-weight:700;font-size:12px;">● Active &amp; Configured</span>
                        <?php else : ?>
                            <span style="display:inline-block;padding:4px 10px;border-radius:999px;background:#fef3c7;color:#92400e;font-weight:700;font-size:12px;">○ Credentials Pending</span>
                        <?php endif; ?>
                        <p class="description">Strict One-Account-Per-Email enforcement is always active across both Email/Password and Google OAuth.</p>
                    </td>
                </tr>
                <tr>
                    <th>Authorized Redirect URI</th>
                    <td>
                        <input type="text" readonly value="<?php echo esc_attr($redirect_uri); ?>" class="large-text" onclick="this.select();" style="background:#f8fafc;font-family:monospace;">
                        <p class="description">Add this exact URL under <strong>Google Cloud Console → APIs &amp; Services → Credentials → OAuth 2.0 Client IDs → Authorized redirect URIs</strong>.</p>
                    </td>
                </tr>
                <tr>
                    <th>Google Client ID</th>
                    <td>
                        <input type="text" name="jl_google_client_id" value="<?php echo esc_attr(get_option('jl_google_client_id', '')); ?>" class="large-text" placeholder="1234567890-xxxx.apps.googleusercontent.com">
                        <p class="description">Recommended for production: define <code>AURUM_GOOGLE_CLIENT_ID</code> and <code>AURUM_GOOGLE_CLIENT_SECRET</code> in <code>wp-config.php</code> or environment variables.</p>
                    </td>
                </tr>
                <tr>
                    <th>Google Client Secret</th>
                    <td>
                        <?php
                        $raw_gs = (string) get_option('jl_google_client_secret', '');
                        $masked_gs = class_exists('\Aurum\Core\WooCommerce\StripeSecurityService')
                            ? \Aurum\Core\WooCommerce\StripeSecurityService::mask_secret($raw_gs)
                            : ($raw_gs !== '' ? str_repeat('•', 16) : '');
                        ?>
                        <input type="password" name="jl_google_client_secret" value="<?php echo esc_attr($masked_gs); ?>" class="regular-text" autocomplete="new-password" placeholder="GOCSPX-...">
                    </td>
                </tr>

                <tr><th colspan="2"><h2>5. New Client 10% Welcome Discount</h2></th></tr>
                <tr>
                    <th>Enable Welcome Discount</th>
                    <td>
                        <input type="hidden" name="jl_welcome_discount_enabled" value="0">
                        <label><input type="checkbox" name="jl_welcome_discount_enabled" value="1" <?php checked('1', get_option('jl_welcome_discount_enabled', '1'), true); ?>> Automatically issue a personal single-use welcome coupon to every new unique email registration</label>
                    </td>
                </tr>
                <tr>
                    <th>Discount Percentage (%)</th>
                    <td><input type="number" name="jl_welcome_discount_percent" value="<?php echo esc_attr(get_option('jl_welcome_discount_percent', '10')); ?>" min="1" max="50" class="small-text"> %</td>
                </tr>
                <tr>
                    <th>Validity Period (Days)</th>
                    <td><input type="number" name="jl_welcome_discount_days" value="<?php echo esc_attr(get_option('jl_welcome_discount_days', '30')); ?>" min="1" max="365" class="small-text"> days from registration</td>
                </tr>
                <tr>
                    <th>Auto-Apply at Cart &amp; Checkout</th>
                    <td>
                        <input type="hidden" name="jl_welcome_discount_auto_apply" value="0">
                        <label><input type="checkbox" name="jl_welcome_discount_auto_apply" value="1" <?php checked('1', get_option('jl_welcome_discount_auto_apply', '1'), true); ?>> Automatically apply eligible client's personal welcome coupon in Cart &amp; Checkout</label>
                    </td>
                </tr>
            </table>

            <?php submit_button('Save Settings'); ?>
        </form>
    </div>
    <?php
}
