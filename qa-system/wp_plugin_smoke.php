<?php
// Executed only inside a disposable WordPress Playground site, never a live site.
$_SERVER['REQUEST_URI'] = '/wp-json/wsm/v1/app-init';
$wordpress_root = getenv('WSM_WORDPRESS_ROOT') ?: '/wordpress';
require $wordpress_root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user(0);
$plugin = 'wp-store-manager/wp-store-manager.php';
$header = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin, false, false);
$tables = $GLOBALS['wpdb']->get_col('SHOW TABLES');
$expected_tables = array('wsm_devices', 'wsm_access_keys', 'wsm_club_members', 'wsm_club_attendance', 'wsm_store_customers');
$schema_ok = true;
foreach ($expected_tables as $name) {
    if (!in_array($GLOBALS['wpdb']->prefix . $name, $tables, true)) { $schema_ok = false; }
}
$checks = array(
    'plugin_activated' => is_plugin_active($plugin),
    'plugin_version' => $header['Version'] === '2.3.0.184',
    'database_schema' => $schema_ok && get_option('wsm_db_version') === '2.2.7',
    'cleanup_scheduled' => (bool) wp_next_scheduled('wsm_daily_cleanup'),
    'guzzle_client_loads' => false,
    'packaged_htaccess' => file_exists(WP_PLUGIN_DIR . '/wp-store-manager/wsm-app/dist/.htaccess'),
);
require_once WP_PLUGIN_DIR . '/wp-store-manager/vendor-push/vendor/autoload.php';
try { $client = new GuzzleHttp\Client(); $checks['guzzle_client_loads'] = $client instanceof GuzzleHttp\Client; } catch (Throwable $e) { }
$with_woo = getenv('WSM_SMOKE_WOOCOMMERCE') === '1';
if ($with_woo) {
    $checks['woocommerce_active'] = is_plugin_active('woocommerce/woocommerce.php') && class_exists('WooCommerce');
}
$statuses = array();
foreach (array('/wsm/v1/app-init', '/wsm/v1/products', '/wsm/v1/club/users', '/wsm/v1/messages/inbox') as $route) {
    $response = rest_do_request(new WP_REST_Request('GET', $route));
    $status = $response->get_status();
    $statuses[$route] = $status;
    // Verify the expected fail-closed reason as well as the status.
    $data = $response->get_data();
    $missing_woo = $status === 500 && is_array($data) && isset($data['code']) && $data['code'] === 'wsm_woo_missing';
    $checks['anonymous_' . basename($route)] = $with_woo ? in_array($status, array(401, 403), true) : $missing_woo;
}
$report = array('wordpress' => get_bloginfo('version'), 'php' => PHP_VERSION, 'woocommerce_tested' => $with_woo, 'checks' => $checks, 'anonymous_statuses' => $statuses);
$report_path = getenv('WSM_SMOKE_REPORT') ?: '/results/smoke.json';
file_put_contents($report_path, json_encode($report));
if (in_array(false, $checks, true)) { throw new Exception('Isolated plugin smoke checks failed; see boolean report.'); }
