<?php
// Exercise local ZIP replacement on a disposable site only; never use a real store.
$root = getenv('WSM_WORDPRESS_ROOT');
if (!$root || !is_file($root . '/.wsm-isolated-test-site')) { exit(2); }
$_SERVER['HTTP_HOST'] = 'example.invalid';
$_SERVER['REQUEST_URI'] = '/wp-json/wsm/v1/app-init';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user(1);
$mode = $argv[1] ?? '';
register_shutdown_function(function () use ($mode) {
    $error = error_get_last();
    if ($error && in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        file_put_contents(getenv('WSM_UPGRADE_REPORT'), json_encode(array('phase' => $mode, 'fatal_file' => basename($error['file']), 'fatal_line' => $error['line'], 'fatal_type' => $error['type'])));
    }
});
$plugin = 'wp-store-manager/wp-store-manager.php';
$checks = array();
if ($mode === 'before') {
    $product = new WC_Product_Simple();
    $product->set_name('Upgrade test product');
    $product->set_status('publish');
    $product->set_regular_price('15.00');
    $product_id = $product->save();
    update_post_meta($product_id, '_wsm_sales_channel', 'in_person');
    global $wpdb;
    $table = $wpdb->prefix . 'wsm_club_members';
    $created = current_time('mysql');
    $inserted = $wpdb->insert($table, array('member_code' => 'CI-UPGRADE-MEMBER', 'first_name' => 'Test', 'last_name' => 'Member', 'status' => 'active', 'sms_consent' => 0, 'created_at' => $created, 'updated_at' => $created));
    $member_id = (int) $wpdb->insert_id;
    update_option('wsm_ci_upgrade_state', array('product_id' => (int) $product_id, 'member_id' => $member_id, 'db_version' => get_option('wsm_db_version')), false);
    $checks['original_plugin_active'] = is_plugin_active($plugin);
    $checks['product_created'] = (bool) $product_id;
    $checks['member_created'] = $inserted === 1 && $member_id > 0;
} elseif ($mode === 'replace') {
    require_once ABSPATH . 'wp-admin/includes/admin.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/class-automatic-upgrader-skin.php';
    $upgrader = new Plugin_Upgrader(new Automatic_Upgrader_Skin());
    ob_start();
    $result = $upgrader->install(getenv('WSM_CANDIDATE_ZIP'), array('overwrite_package' => true, 'clear_update_cache' => false));
    ob_end_clean();
    $checks['zip_replacement_succeeded'] = $result === true;
    $checks['plugin_still_active'] = is_plugin_active($plugin);
} elseif ($mode === 'after') {
    global $wpdb;
    $state = get_option('wsm_ci_upgrade_state', array());
    $product_id = (int) ($state['product_id'] ?? 0);
    $member_id = (int) ($state['member_id'] ?? 0);
    $member = $wpdb->get_row($wpdb->prepare('SELECT member_code,status,sms_consent FROM ' . $wpdb->prefix . 'wsm_club_members WHERE id=%d', $member_id));
    $checks['plugin_active_after_replacement'] = is_plugin_active($plugin);
    $checks['product_preserved'] = $product_id > 0 && (bool) wc_get_product($product_id);
    $checks['product_channel_preserved'] = get_post_meta($product_id, '_wsm_sales_channel', true) === 'in_person';
    $checks['product_channel_enforced'] = apply_filters('woocommerce_product_is_visible', true, $product_id) === false;
    $checks['member_preserved'] = $member && $member->member_code === 'CI-UPGRADE-MEMBER' && $member->status === 'active' && (int) $member->sms_consent === 0;
    $checks['schema_version_preserved'] = get_option('wsm_db_version') === ($state['db_version'] ?? null);
    $checks['restored_dependency_exists'] = is_file(WP_PLUGIN_DIR . '/wp-store-manager/vendor-push/vendor/guzzlehttp/guzzle/src/HandlerStack.php');
    $checks['notifications_source_exists'] = is_file(WP_PLUGIN_DIR . '/wp-store-manager/bridge/windows_notifications.py');
} else { exit(3); }
file_put_contents(getenv('WSM_UPGRADE_REPORT'), json_encode(array('phase' => $mode, 'checks' => $checks)));
if (!$checks || in_array(false, $checks, true)) { exit(4); }
