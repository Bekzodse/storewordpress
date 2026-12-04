<?php
/**
 * Axborot sahifalari va Database-Backed Dinamik Shortcodelar
 * [aurum_boutiques], [aurum_contact_form], [aurum_buyback_form]
 */

if (!defined('ABSPATH')) {
    exit;
}

add_shortcode('aurum_boutiques', 'jl_shortcode_boutiques');
function jl_shortcode_boutiques() {
    $boutiques = function_exists('jl_get_boutiques') ? jl_get_boutiques(true) : [];
    ob_start(); ?>
    <div class="jl-info-wrap">
        <p class="jl-info-lead">Visit our Tashkent jewellery salons for bespoke styling, private viewings, ring sizing, and certified gold buyback consultations.</p>
        <div class="jl-salon-grid">
            <?php foreach ($boutiques as $b) : ?>
                <div class="jl-salon-card">
                    <?php if (!empty($b['badge'])) : ?><span class="jl-salon-tag"><?php echo esc_html($b['badge']); ?></span><?php endif; ?>
                    <h3><?php echo esc_html($b['name']); ?></h3>
                    <p><strong>Address:</strong> <?php echo esc_html($b['address']); ?></p>
                    <?php if (!empty($b['working_hours'])) : ?><p><strong>Hours:</strong> <?php echo esc_html($b['working_hours']); ?></p><?php endif; ?>
                    <?php if (!empty($b['phone'])) : ?><p><strong>Phone:</strong> <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $b['phone'])); ?>"><?php echo esc_html($b['phone']); ?></a></p><?php endif; ?>
                    <?php if (!empty($b['email'])) : ?><p><strong>Email:</strong> <a href="mailto:<?php echo esc_attr($b['email']); ?>"><?php echo esc_html($b['email']); ?></a></p><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

add_shortcode('aurum_contact_form', 'jl_shortcode_contact_form');
function jl_shortcode_contact_form() {
    $boutiques = function_exists('jl_get_boutiques') ? jl_get_boutiques(true) : [];
    $u         = is_user_logged_in() ? wp_get_current_user() : null;
    $pre_name  = $u ? $u->display_name : '';
    $pre_email = $u ? $u->user_email : '';
    $pre_phone = $u ? (string) get_user_meta($u->ID, 'billing_phone', true) : '';

    ob_start(); ?>
    <section class="jl-db-form-section" id="jlContactFormSection">
        <div class="jl-db-form-card">
            <span class="jl-salon-tag">Private Client Service</span>
            <h3>Book a Boutique Consultation or Send an Inquiry</h3>
            <p class="jl-db-form-sub">All requests are recorded directly in our client care database and assigned to an AURUM specialist.</p>
            <form class="jl-db-inquiry-form jl-form-grid" data-form-type="contact">
                <div class="jl-form-field">
                    <label>Full Name *</label>
                    <input type="text" name="full_name" value="<?php echo esc_attr($pre_name); ?>" required placeholder="e.g. Madina Karimova">
                </div>
                <div class="jl-form-field">
                    <label>Phone Number *</label>
                    <input type="tel" name="phone" value="<?php echo esc_attr($pre_phone); ?>" required placeholder="+998 90 123 45 67">
                </div>
                <div class="jl-form-field">
                    <label>Email</label>
                    <input type="email" name="email" value="<?php echo esc_attr($pre_email); ?>" placeholder="you@example.com">
                </div>
                <div class="jl-form-field">
                    <label>Preferred Boutique</label>
                    <select name="boutique_id">
                        <option value="0">Any Tashkent Boutique</option>
                        <?php foreach ($boutiques as $b) : ?>
                            <option value="<?php echo (int) $b['id']; ?>"><?php echo esc_html($b['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="jl-form-field jl-form-field--full">
                    <label>Subject</label>
                    <input type="text" name="subject" placeholder="Bespoke ring sizing, private viewing, gift advice...">
                </div>
                <div class="jl-form-field jl-form-field--full">
                    <label>Message *</label>
                    <textarea name="message" rows="4" required placeholder="Tell us how we can assist you..."></textarea>
                </div>
                <div class="jl-form-field jl-form-field--full">
                    <button type="submit" class="jl-stores-btn">Submit Inquiry</button>
                    <div class="jl-form-feedback" aria-live="polite"></div>
                </div>
            </form>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

add_shortcode('aurum_buyback_form', 'jl_shortcode_buyback_form');
function jl_shortcode_buyback_form() {
    $rates = function_exists('jl_get_active_buyback_rates') ? jl_get_active_buyback_rates() : [];
    $u     = is_user_logged_in() ? wp_get_current_user() : null;

    ob_start(); ?>
    <section class="jl-db-form-section" id="jlBuybackFormSection">
        <?php echo do_shortcode('[gold_buyback_rates]'); ?>
        <div class="jl-db-form-card" style="margin-top:20px;">
            <span class="jl-salon-tag">Certified Gold Valuation</span>
            <h3>Request a Gold Buyback Assessment</h3>
            <p class="jl-db-form-sub">Enter your hallmark and estimated weight to calculate an instant valuation and reserve an in-salon appraisal.</p>
            <form class="jl-db-inquiry-form jl-form-grid" data-form-type="buyback">
                <div class="jl-form-field">
                    <label>Full Name *</label>
                    <input type="text" name="full_name" value="<?php echo esc_attr($u ? $u->display_name : ''); ?>" required placeholder="Your full name">
                </div>
                <div class="jl-form-field">
                    <label>Phone Number *</label>
                    <input type="tel" name="phone" value="<?php echo esc_attr($u ? (string) get_user_meta($u->ID, 'billing_phone', true) : ''); ?>" required placeholder="+998 90 123 45 67">
                </div>
                <div class="jl-form-field">
                    <label>Gold Hallmark *</label>
                    <select name="proba" required>
                        <?php foreach ($rates as $r) : ?>
                            <option value="<?php echo esc_attr($r['proba']); ?>" data-rate="<?php echo esc_attr((string) ((float) $r['price_per_gram_uzs'])); ?>"><?php echo esc_html($r['proba'] . ' — ' . jl_format_usd_amount((float) $r['price_per_gram_uzs']) . ' / g'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="jl-form-field">
                    <label>Approximate Weight (grams) *</label>
                    <input type="number" name="weight_grams" min="0.5" max="10000" step="0.1" required placeholder="e.g. 12.5">
                </div>
                <div class="jl-form-field jl-form-field--full">
                    <div class="jl-buyback-live-preview" id="jlBuybackLiveEstimate" style="display:none;"></div>
                </div>
                <div class="jl-form-field jl-form-field--full">
                    <label>Notes (optional)</label>
                    <textarea name="message" rows="2" placeholder="Describe the piece or preferred salon visit time..."></textarea>
                </div>
                <div class="jl-form-field jl-form-field--full">
                    <button type="submit" class="jl-stores-btn">Request Buyback Valuation</button>
                    <div class="jl-form-feedback" aria-live="polite"></div>
                </div>
            </form>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

add_action('init', 'jl_create_default_info_pages', 35);
function jl_create_default_info_pages() {
    if (get_option('jl_info_pages_created_v3') === '1') {
        return;
    }

    $kontakt_content = "[aurum_boutiques]\n[aurum_contact_form]\n[aurum_buyback_form]";

    $pages = [
        'contact' => [
            'title'   => 'AURUM Boutiques & Contact',
            'content' => $kontakt_content,
        ],
        'about' => [
            'title'   => 'About AURUM Fine Jewellery',
            'content' => '
<div class="jl-info-wrap">
    <p class="jl-info-lead">AURUM unites heritage goldsmithing with modern European proportions — crafting enduring 585 and 750 hallmark pieces.</p>
    <div class="jl-salon-grid">
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Craftsmanship</span>
            <h3>Certified 585 &amp; 750 Gold</h3>
            <p>Every AURUM ring, earring, bracelet, chain, and pendant carries an official state assay hallmark and individual weight certification.</p>
        </div>
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Gemology</span>
            <h3>Hand-Selected Stones</h3>
            <p>From radiant diamonds and deep royal sapphires to crimson rubies and luminous cubic zirconia, each stone is set by master jewellers.</p>
        </div>
    </div>
</div>',
        ],
        'delivery-payment' => [
            'title'   => 'Delivery & Payment',
            'content' => '
<div class="jl-info-wrap">
    <p class="jl-info-lead">Complimentary insured courier delivery and same-day boutique pickup at our salons.</p>
    <div class="jl-salon-grid">
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Courier Service</span>
            <h3>Insured Delivery</h3>
            <p>City orders arrive within 24 hours; regional deliveries take 1–2 business days with full insurance coverage.</p>
        </div>
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Payment</span>
            <h3>Flexible Options</h3>
            <p>Pay securely in USD via Stripe (Visa, Mastercard, Apple Pay), bank card, or cash upon boutique pickup and courier handover.</p>
        </div>
    </div>
</div>',
        ],
        'terms-conditions' => [
            'title'   => 'Terms & Conditions',
            'content' => '
<div class="jl-info-wrap">
    <p class="jl-info-lead">Transparent quality guarantees, 30-day exchange policy, and official warranty coverage for every AURUM order.</p>
    <div class="jl-salon-grid">
        <div class="jl-salon-card">
            <span class="jl-salon-tag">30-Day Policy</span>
            <h3>Easy Exchange</h3>
            <p>Unworn pieces with intact tags, certificate, and original burgundy velvet packaging may be exchanged within 30 days of purchase.</p>
        </div>
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Warranty</span>
            <h3>Hallmark Guarantee</h3>
            <p>All jewellery includes complimentary ultrasonic cleaning and lifetime hallmark authenticity assurance at AURUM salons.</p>
        </div>
    </div>
</div>',
        ],
    ];

    foreach ($pages as $slug => $data) {
        $existing = get_page_by_path($slug);
        if (!$existing) {
            wp_insert_post([
                'post_title'   => $data['title'],
                'post_name'    => $slug,
                'post_content' => $data['content'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ]);
        } elseif ($slug === 'contact' && strpos($existing->post_content, '[aurum_contact_form]') === false) {
            wp_update_post([
                'ID'           => $existing->ID,
                'post_content' => $kontakt_content,
            ]);
        }
    }

    flush_rewrite_rules();
    update_option('jl_info_pages_created_v3', '1');
}

function jl_get_policy_page_url($slug) {
    $slug    = sanitize_title((string) $slug);
    $opt_map = [
        'refund-policy'       => 'jl_policy_page_refund',
        'privacy-policy'      => 'jl_policy_page_privacy',
        'terms-of-service'    => 'jl_policy_page_terms',
        'shipping-policy'     => 'jl_policy_page_shipping',
        'contact-information' => 'jl_policy_page_contact',
    ];
    if (isset($opt_map[$slug])) {
        $page_id = (int) get_option($opt_map[$slug], 0);
        if ($page_id > 0 && get_post_status($page_id) === 'publish') {
            $opt_url = get_permalink($page_id);
            if ($opt_url) {
                return $opt_url;
            }
        }
    }
    $page = get_page_by_path($slug, OBJECT, 'page');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        $url = get_permalink($page);
        if ($url) {
            return $url;
        }
    }
    return home_url('/' . $slug . '/');
}

add_action('init', 'jl_create_policy_and_legal_pages', 36);
function jl_create_policy_and_legal_pages() {
    if (get_option('jl_policy_pages_created_v3') === '1') {
        return;
    }

    $brand = get_option('jl_brand_name', 'AURUM');
    $email = get_option('jl_store_email', 'info@aurum.uz');
    $phone = get_option('jl_store_phone', '+998 71 205 22 22');

    $policy_pages = [
        'refund-policy' => [
            'title'   => 'Refund Policy',
            'content' => '
<div class="jl-info-wrap">
    <p class="jl-info-lead">At ' . esc_html($brand) . ', every fine jewellery piece is inspected and hallmarked prior to dispatch. If you are not completely satisfied, we offer a transparent 14-day return and 30-day exchange policy.</p>
    <div class="jl-salon-grid">
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Eligibility</span>
            <h3>Returns &amp; Exchanges</h3>
            <p>Unworn pieces in original condition with intact security tags, hallmark certificate, and velvet presentation box may be returned within 14 days or exchanged within 30 days of delivery.</p>
        </div>
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Refund Processing</span>
            <h3>Inspection &amp; Payout</h3>
            <p>Once verified by our gemologists at our flagship salon, refunds are issued within 5–7 business days back to your original payment method (Payme, Click, Uzum, Visa, or Mastercard).</p>
        </div>
    </div>
</div>',
        ],
        'privacy-policy' => [
            'title'   => 'Privacy Policy',
            'content' => '
<div class="jl-info-wrap">
    <p class="jl-info-lead">' . esc_html($brand) . ' respects your privacy and protects your personal account, order, and authentication information under strict security standards.</p>
    <div class="jl-salon-grid">
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Data Protection</span>
            <h3>Information We Collect</h3>
            <p>We collect only the details necessary to process orders, synchronize your wishlist, issue your 10% Welcome Privilege, and support Google OAuth or Email sign-in securely.</p>
        </div>
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Security &amp; Cookies</span>
            <h3>Safe Storage</h3>
            <p>Passwords are never stored in plain text, OAuth tokens are verified server-side, and session cookies use HttpOnly and SameSite protections. Contact ' . esc_html($email) . ' for data requests.</p>
        </div>
    </div>
</div>',
        ],
        'terms-of-service' => [
            'title'   => 'Terms of Service',
            'content' => '
<div class="jl-info-wrap">
    <p class="jl-info-lead">By accessing the ' . esc_html($brand) . ' online boutique and placing an order, you agree to the terms governing product authenticity, pricing, and client privileges.</p>
    <div class="jl-salon-grid">
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Accounts &amp; Discounts</span>
            <h3>One Account Per Email</h3>
            <p>Each client may maintain one account per email address. The 10% Welcome Discount is strictly single-use for new clients on their first qualifying order.</p>
        </div>
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Authenticity</span>
            <h3>Certified Quality</h3>
            <p>All 585 and 750 gold jewellery complies with state assay standards. Prices and stock availability are confirmed at checkout.</p>
        </div>
    </div>
</div>',
        ],
        'shipping-policy' => [
            'title'   => 'Shipping Policy',
            'content' => '
<div class="jl-info-wrap">
    <p class="jl-info-lead">Every ' . esc_html($brand) . ' order travels via insured courier or is prepared for complimentary same-day boutique pickup.</p>
    <div class="jl-salon-grid">
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Tashkent &amp; Nationwide</span>
            <h3>Insured Delivery Timelines</h3>
            <p>Tashkent courier delivery arrives within 24 hours. Regional deliveries across Uzbekistan are dispatched with full transit insurance and arrive in 1–2 business days.</p>
        </div>
        <div class="jl-salon-card">
            <span class="jl-salon-tag">Boutique Pickup</span>
            <h3>Same-Day Collection</h3>
            <p>Reserve online and collect in person at our flagship Tashkent salons with complimentary ring sizing and presentation packaging.</p>
        </div>
    </div>
</div>',
        ],
        'contact-information' => [
            'title'   => 'Contact Information',
            'content' => "<div class=\"jl-info-wrap\"><p class=\"jl-info-lead\">Reach our private client concierge at " . esc_html($phone) . " or " . esc_html($email) . ", or visit one of our Tashkent salons below.</p></div>\n[aurum_boutiques]\n[aurum_contact_form]",
        ],
    ];

    foreach ($policy_pages as $slug => $data) {
        $existing = get_page_by_path($slug, OBJECT, 'page');
        if (!$existing) {
            wp_insert_post([
                'post_title'   => $data['title'],
                'post_name'    => $slug,
                'post_content' => $data['content'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ]);
        } elseif ($existing->post_status !== 'publish') {
            $update = [
                'ID'          => $existing->ID,
                'post_status' => 'publish',
            ];
            if (trim((string) $existing->post_content) === '' || $slug === 'privacy-policy') {
                $update['post_content'] = $data['content'];
            }
            wp_update_post($update);
        }
    }

    flush_rewrite_rules();
    update_option('jl_policy_pages_created_v3', '1');
}
