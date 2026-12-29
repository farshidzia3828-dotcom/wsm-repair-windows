<?php
// Disposable CI database only. Never point this script at a real site.
$root = getenv('WSM_WORDPRESS_ROOT');
if (!$root || !is_file($root . '/.wsm-isolated-test-site')) { exit(2); }
$_SERVER['HTTP_HOST'] = 'example.invalid';
$_SERVER['REQUEST_URI'] = '/wp-admin/';
$mode = $argv[1] ?? '';
if ($mode === 'install') { define('WP_INSTALLING', true); }
require $root . '/wp-load.php';
if ($mode === 'install') {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $result = wp_install('Isolated WSM test', 'wsm_test_admin', 'nobody@example.invalid', false, '', bin2hex(random_bytes(24)));
    if (!is_array($result) || empty($result['user_id'])) { exit(3); }
    echo "WordPress database installed\n";
} elseif ($mode === 'activate-woo' || $mode === 'activate-wsm') {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $plugin = $mode === 'activate-woo' ? 'woocommerce/woocommerce.php' : 'wp-store-manager/wp-store-manager.php';
    $result = activate_plugin($plugin, '', false, false);
    if (is_wp_error($result) || !is_plugin_active($plugin)) { exit(4); }
    echo $mode . " succeeded\n";
} else { exit(5); }
