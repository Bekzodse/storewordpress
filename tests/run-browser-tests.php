<?php
/**
 * AURUM Jewelry Store — Runner for Real Headless Chrome Frontend, Admin & Responsive E2E Suite
 * Creates a temporary administrator account for the browser test, executes tests/test-frontend-browser.mjs,
 * and cleans up the temporary user cleanly afterward.
 */

$wp_path = '/Users/macbookprom2pro/Downloads/jewelry-wp-local';
foreach ($argv as $arg) {
    if (strpos($arg, '--wp=') === 0) {
        $wp_path = substr($arg, 5);
    }
}

$_SERVER['HTTP_HOST']   = 'localhost:8080';
$_SERVER['REQUEST_URI'] = '/';
define('WP_USE_THEMES', false);
require_once $wp_path . '/wp-load.php';

$tmp_user = 'aurum_browser_admin_' . time();
$tmp_pass = 'AurumBrowser#' . bin2hex(random_bytes(6));
$tmp_uid  = wp_insert_user([
    'user_login' => $tmp_user,
    'user_email' => $tmp_user . '@example.com',
    'user_pass'  => $tmp_pass,
    'role'       => 'administrator',
]);

if (is_wp_error($tmp_uid)) {
    fwrite(STDERR, 'Failed creating temp admin: ' . $tmp_uid->get_error_message() . "\n");
    exit(2);
}

if (class_exists('\Aurum\Core\Security\SecurityGuard')) {
    \Aurum\Core\Security\SecurityGuard::instance()->ensure_capabilities();
}

$script = __DIR__ . '/test-frontend-browser.mjs';
$env    = array_merge($_ENV, [
    'PATH'             => getenv('PATH') ?: '/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin',
    'HOME'             => getenv('HOME') ?: '/tmp',
    'AURUM_BASE_URL'   => 'http://localhost:8080',
    'AURUM_ADMIN_USER' => $tmp_user,
    'AURUM_ADMIN_PASS' => $tmp_pass,
]);

$exit_code = 1;
try {
    $proc = proc_open(
        ['node', $script],
        [0 => STDIN, 1 => STDOUT, 2 => STDERR],
        $pipes,
        __DIR__ . '/..',
        $env
    );
    if (is_resource($proc)) {
        $exit_code = proc_close($proc);
    }
} finally {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user((int) $tmp_uid);
}

exit((int) $exit_code);
