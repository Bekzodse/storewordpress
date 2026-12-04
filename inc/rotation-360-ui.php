<?php
/**
 * AURUM Storefront — Dark-Mode SaaS "Product 360° Rotation" Hero & Reusable <Product360Viewer />
 *
 * Provides:
 *  1. [aurum_360_hero] shortcode & jl_render_360_saas_hero() helper
 *  2. jl_render_product_360_viewer() reusable component (supports MP4/WebM video & demo turntable)
 *  3. WooCommerce single-product 360° viewer injection (with graceful fallback)
 *  4. WooCommerce product listing card 360° hover preview badge
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_enqueue_scripts', 'jl_enqueue_360_saas_assets', 25);
add_action('admin_enqueue_scripts', 'jl_enqueue_360_saas_assets', 25);
function jl_enqueue_360_saas_assets() {
    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();

    $css_path = $theme_dir . '/assets/css/product-360-saas.css';
    $js_path  = $theme_dir . '/assets/js/product-360-viewer.js';

    if (file_exists($css_path)) {
        wp_enqueue_style('aurum-360-saas', $theme_uri . '/assets/css/product-360-saas.css', [], (string) filemtime($css_path));
    }
    if (file_exists($js_path)) {
        wp_enqueue_script('aurum-360-viewer', $theme_uri . '/assets/js/product-360-viewer.js', [], (string) filemtime($js_path), ['in_footer' => true, 'strategy' => 'defer']);
    }
}

/**
 * Reusable <Product360Viewer /> renderer.
 * Gracefully returns empty string if rotation360Status !== 'READY' or rotation360Enabled === false (unless $force_preview is true).
 */
function jl_render_product_360_viewer(array $args = []): string {
    $url       = (string) ($args['rotation360Url'] ?? '');
    $status    = strtoupper((string) ($args['rotation360Status'] ?? 'IDLE'));
    $enabled   = !isset($args['rotation360Enabled']) || !empty($args['rotation360Enabled']);
    $image_url = (string) ($args['imageUrl'] ?? '');
    $title     = (string) ($args['title'] ?? 'Product 360° View');
    $variant   = (string) ($args['variant'] ?? 'detail'); // hero | detail | modal
    $force     = !empty($args['force']);

    if (!$force && ($status !== 'READY' || !$enabled)) {
        return '';
    }

    $is_video = $url !== '' && preg_match('/\.(mp4|webm|mov)(\?.*)?$/i', $url);
    $cls      = 'aurum-p360 aurum-p360--' . sanitize_html_class($variant);

    ob_start();
    ?>
    <div class="<?php echo esc_attr($cls); ?>" data-autoplay="1" aria-label="<?php echo esc_attr($title . ' — Interactive 360° Rotation'); ?>">
        <span class="aurum-p360__badge" aria-hidden="true">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>
            360°
        </span>
        <div class="aurum-p360__stage">
            <?php if ($is_video) : ?>
                <video class="aurum-p360__video" src="<?php echo esc_url($url); ?>" autoplay loop muted playsinline preload="metadata"></video>
            <?php else : ?>
                <img class="aurum-p360__media" src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($title); ?>" loading="eager" decoding="async" />
            <?php endif; ?>
        </div>
        <span class="aurum-p360__hint">Drag to rotate</span>
        <div class="aurum-p360__controls">
            <button type="button" class="aurum-p360__btn" data-p360-toggle aria-pressed="true">Pause</button>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Modern Dark-Mode SaaS Hero Section: "Product 360° Rotation"
 */
function jl_render_360_saas_hero(array $atts = []): string {
    $theme_uri = get_stylesheet_directory_uri();
    $default_img = $theme_uri . '/assets/images/products/ring-solitaire-classic.png';

    $cta_url = !empty($atts['cta_url']) ? $atts['cta_url'] : admin_url('admin.php?page=aurum-products');
    $img_url = !empty($atts['image_url']) ? $atts['image_url'] : $default_img;
    $video_url = !empty($atts['video_url']) ? $atts['video_url'] : '';
    $show_how = !isset($atts['show_how_it_works']) || $atts['show_how_it_works'] !== '0';
    $how_url = !empty($atts['how_url']) ? $atts['how_url'] : ($show_how ? '#how-it-works' : '#aurum-360-table');
    $how_label = !empty($atts['how_label']) ? $atts['how_label'] : ($show_how ? 'See how it works' : 'Manage Catalog Below');

    $avatars = [
        ['initials' => 'AK', 'bg' => '#6366f1'],
        ['initials' => 'MR', 'bg' => '#ec4899'],
        ['initials' => 'SL', 'bg' => '#14b8a6'],
        ['initials' => 'JD', 'bg' => '#f59e0b'],
        ['initials' => 'NT', 'bg' => '#8b5cf6'],
    ];

    ob_start();
    ?>
    <section class="aurum-saas-hero" aria-labelledby="aurum-360-hero-title">
        <div class="aurum-saas-hero__inner">
            <div class="aurum-saas-hero__left">
                <h1 id="aurum-360-hero-title" class="aurum-saas-hero__title">
                    Product 360°<br />Rotation
                </h1>
                <p class="aurum-saas-hero__desc">
                    Generate a smooth 360-degree rotation video from a single product photo. This template produces a clean, continuous spin that showcases every angle of your product — perfect for ecommerce listings, pitch decks, and social proof.
                </p>

                <div class="aurum-saas-hero__ctas">
                    <a href="<?php echo esc_url($cta_url); ?>" class="aurum-saas-btn-primary">
                        <span>Use this template</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                    </a>
                    <a href="<?php echo esc_attr($how_url); ?>" class="aurum-saas-btn-secondary">
                        <span><?php echo esc_html($how_label); ?></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </a>
                </div>

                <div class="aurum-saas-proof" aria-label="Social proof">
                    <div class="aurum-saas-avatars" aria-hidden="true">
                        <?php foreach ($avatars as $av) : ?>
                            <span class="aurum-saas-avatar" style="background: <?php echo esc_attr($av['bg']); ?>;"><?php echo esc_html($av['initials']); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <span class="aurum-saas-proof__text">
                        <strong>3,482,705+</strong> happy users
                    </span>
                    <span class="aurum-saas-stars" aria-label="5 out of 5 stars">
                        <?php for ($i = 0; $i < 5; $i++) : ?>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        <?php endfor; ?>
                    </span>
                </div>
            </div>

            <div class="aurum-saas-hero__right">
                <div class="aurum-saas-media-card">
                    <?php
                    echo jl_render_product_360_viewer([
                        'rotation360Url'     => $video_url,
                        'rotation360Status'  => 'READY',
                        'rotation360Enabled' => true,
                        'imageUrl'           => $img_url,
                        'title'              => 'Product 360° Rotation Showcase',
                        'variant'            => 'hero',
                        'force'              => true,
                    ]);
                    ?>
                </div>
            </div>
        </div>
    </section>
    <?php if ($show_how) : ?>
        <section id="how-it-works" class="aurum-saas-how">
            <div class="aurum-saas-how__inner">
                <h2 style="margin:0;font-size:1.75rem;font-weight:700;letter-spacing:-0.02em;">How automated 360° rotation works</h2>
                <div class="aurum-saas-how__grid">
                    <div class="aurum-saas-how__card">
                        <span class="aurum-saas-how__step">Step 01</span>
                        <h3>Upload a single product photo</h3>
                        <p>Add or update any jewelry item in the Admin Panel. The background pipeline queues automatically without blocking your workflow.</p>
                    </div>
                    <div class="aurum-saas-how__card">
                        <span class="aurum-saas-how__step">Step 02</span>
                        <h3>AI studio spin generation</h3>
                        <p>Our modular Rotation360Service connects to Replicate, Luma, Kling, or Tripo3D — or runs in built-in studio demo mode with zero API keys.</p>
                    </div>
                    <div class="aurum-saas-how__card">
                        <span class="aurum-saas-how__step">Step 03</span>
                        <h3>Instant storefront playback</h3>
                        <p>Ready 360° spins automatically appear on product pages with drag-to-scrub controls and lightweight hover previews on catalog cards.</p>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>
    <?php
    return (string) ob_get_clean();
}
add_shortcode('aurum_360_hero', 'jl_render_360_saas_hero');

/**
 * Storefront Single Product Page: Render <Product360Viewer /> above the gallery when READY & enabled.
 */
add_action('woocommerce_before_single_product_summary', 'jl_inject_single_product_360_viewer', 8);
function jl_inject_single_product_360_viewer() {
    global $product;
    if (!($product instanceof WC_Product) || !class_exists('\Aurum\Core\Media\Rotation360Service')) {
        return;
    }
    $pid  = (int) $product->get_id();
    $data = \Aurum\Core\Media\Rotation360Service::instance()->get_product_360_data($pid);
    if ($data['rotation360Status'] !== 'READY' || empty($data['rotation360Enabled'])) {
        return;
    }
    $img_id  = (int) $product->get_image_id();
    $img_url = $img_id ? (string) wp_get_attachment_image_url($img_id, 'large') : '';
    echo jl_render_product_360_viewer([
        'rotation360Url'     => $data['rotation360Url'],
        'rotation360Status'  => $data['rotation360Status'],
        'rotation360Enabled' => $data['rotation360Enabled'],
        'imageUrl'           => $img_url,
        'title'              => $product->get_name(),
        'variant'            => 'detail',
    ]);
}

/**
 * Storefront Product Listing Cards: Add subtle 360° badge & hover-preview hook when READY & enabled.
 */
add_action('woocommerce_before_shop_loop_item_title', 'jl_inject_loop_card_360_badge', 9);
function jl_inject_loop_card_360_badge() {
    global $product;
    if (!($product instanceof WC_Product) || !class_exists('\Aurum\Core\Media\Rotation360Service')) {
        return;
    }
    $data = \Aurum\Core\Media\Rotation360Service::instance()->get_product_360_data((int) $product->get_id());
    if ($data['rotation360Status'] !== 'READY' || empty($data['rotation360Enabled'])) {
        return;
    }
    echo '<span class="aurum-card-360-badge" data-aurum-card-360="1" title="360° Interactive View Available">360°</span>';
}
