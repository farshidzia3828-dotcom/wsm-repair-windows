<?php
// Test-only WooCommerce data on an isolated, disposable WordPress installation.
$root = getenv('WSM_WORDPRESS_ROOT');
if (!$root || !is_file($root . '/.wsm-isolated-test-site')) { exit(2); }
$_SERVER['HTTP_HOST'] = 'example.invalid';
$_SERVER['REQUEST_URI'] = '/wp-json/wsm/v1/app-init';
require $root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user(0);
$plugin = 'wp-store-manager/wp-store-manager.php';
$mode = $argv[1] ?? '';
$checks = array();
if ($mode === 'create') {
    if (!class_exists('WC_Product_Simple') || !is_plugin_active($plugin)) { exit(3); }
    $product = new WC_Product_Simple();
    $product->set_name('WSM isolated product');
    $product->set_status('publish');
    $product->set_regular_price('10.00');
    $id = $product->save();
    if (!$id) { exit(4); }
    update_option('wsm_ci_regression_product_id', $id, false);
    $checks['product_saved'] = (bool) wc_get_product($id);
    foreach (array('in_person', 'athlete_portal_only', 'in_person_and_athlete_portal') as $channel) {
        update_post_meta($id, '_wsm_sales_channel', $channel);
        $checks['hidden_' . $channel] = apply_filters('woocommerce_product_is_visible', true, $id) === false;
        $checks['not_purchasable_' . $channel] = apply_filters('woocommerce_is_purchasable', true, wc_get_product($id)) === false;
    }
    update_post_meta($id, '_wsm_sales_channel', 'both');
    $checks['normal_product_visibility_preserved'] = apply_filters('woocommerce_product_is_visible', true, $id) === true;
    $checks['normal_product_purchasable_preserved'] = apply_filters('woocommerce_is_purchasable', true, wc_get_product($id)) === true;
    update_post_meta($id, '_wsm_sales_channel', 'in_person');
} elseif ($mode === 'deactivate') {
    deactivate_plugins($plugin);
    $checks['deactivated'] = !is_plugin_active($plugin);
    $checks['daily_cron_cleared'] = !wp_next_scheduled('wsm_daily_cleanup');
} elseif ($mode === 'reactivate') {
    $result = activate_plugin($plugin, '', false, false);
    $checks['reactivated'] = !is_wp_error($result) && is_plugin_active($plugin);
} elseif ($mode === 'verify') {
    $id = (int) get_option('wsm_ci_regression_product_id', 0);
    $checks['product_survives_reactivation'] = $id > 0 && (bool) wc_get_product($id);
    $checks['channel_survives_reactivation'] = $id > 0 && get_post_meta($id, '_wsm_sales_channel', true) === 'in_person';
    $checks['restriction_survives_reactivation'] = $id > 0 && apply_filters('woocommerce_product_is_visible', true, $id) === false;
    $checks['daily_cron_restored'] = (bool) wp_next_scheduled('wsm_daily_cleanup');
    if ($id) { wp_delete_post($id, true); }
    delete_option('wsm_ci_regression_product_id');
} else { exit(5); }
file_put_contents(getenv('WSM_WOO_REPORT'), json_encode(array('phase' => $mode, 'checks' => $checks)));
if (!$checks || in_array(false, $checks, true)) { exit(6); }
