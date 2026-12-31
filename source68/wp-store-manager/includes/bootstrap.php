<?php
/**
 * Bootstrap for WP Store Manager.
 *
 * @package WP_Store_Manager
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WSM_BOOTSTRAPPED')) {
    define('WSM_BOOTSTRAPPED', true);
}
if (!defined('WSM_PLUGIN_FILE')) {
    define('WSM_PLUGIN_FILE', dirname(__DIR__) . '/wp-store-manager.php');
}
if (!defined('WSM_PATH')) {
    define('WSM_PATH', trailingslashit(plugin_dir_path(WSM_PLUGIN_FILE)));
}
if (!defined('WSM_URL')) {
    define('WSM_URL', plugin_dir_url(WSM_PLUGIN_FILE));
}
if (!defined('WSM_VERSION')) {
    define('WSM_VERSION', '2.3.0.195');
}
if (!defined('WSM_DB_VERSION')) {
    define('WSM_DB_VERSION', '2.2.7');
}

$wsm_classes = array(
    'class-fa-helpers.php',
    'class-persian-normalizer.php',
    'class-crypto.php',
    'class-core.php',
    'class-club.php',
    'class-club-operations.php',
    'class-staff-payroll.php',
    'class-ai-tools.php',
    'class-ai-assistant.php',
    'class-ai-wp-tools.php',
    'class-activity-log.php',
    'class-devices.php',
    'class-permissions.php',
    'class-security.php',
    'class-service-portability.php',
    'class-sms.php',
    'class-supplement-sms.php',
    'class-auth.php',
    'class-two-factor.php',
    'class-products.php',
    'class-pos-stock-guard.php',
    'class-storefront-channel.php',
    'class-orders.php',
    'class-invoices.php',
    'class-customers.php',
    'class-reports.php',
    'class-updater.php',
    'class-rest-api.php',
    'class-reminder-push.php',
    'class-buffet-gateway-bridge.php',
    'class-portal-shop-migration.php',
    'class-portal-product-checkout.php',
    'class-portal-payment-return.php',
    'class-admin-menu.php',
);

foreach ($wsm_classes as $wsm_class_file) {
    require_once __DIR__ . '/' . $wsm_class_file;
}
unset($wsm_classes, $wsm_class_file);

WSM_Core::boot();
WSM_Staff_Payroll::boot();
WSM_AI_Assistant::boot();
WSM_Reminder_Push::boot();
WSM_Supplement_SMS::boot();
