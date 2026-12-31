<?php
/**
 * Plugin Name:       مدیر فروشگاه (WP Store Manager)
 * Plugin URI:        https://rointansupplement.ir/wp-store-manager
 * Description:       مدیریت فروشگاه ووکامرس و باشگاه ورزشی با PWA فارسی، شهریه، تردد، مربیان و فروش حضوری/آنلاین.
 * Version:           2.3.0.195
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            WSM Team
 * License:           AGPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain:       wp-store-manager
 * Domain Path:       /languages
 * WC requires at least: 7.0
 *
 * سازگار با PHP ۷.۴ تا ۸.۴ — وردپرس ۵.۸ تا ۷.۰ — ووکامرس ۷ تا ۹ — HPOS
 */

if (!defined('ABSPATH')) {
    exit;
}

// Lightweight check: is the public assistant enabled?
if (!function_exists('wsm_public_assistant_enabled')) {
    function wsm_public_assistant_enabled() {
        if (!function_exists('get_option')) { return false; }
        $raw = get_option('wsm_ai_settings', array());
        if (!is_array($raw)) { return false; }
        // Settings may be stored as serialized array
        if (isset($raw['public_assistant']['enabled'])) {
            return (bool) $raw['public_assistant']['enabled'];
        }
        // Try unserializing if stored as string
        if (is_string($raw)) {
            $dec = @unserialize($raw);
            if (is_array($dec) && isset($dec['public_assistant']['enabled'])) {
                return (bool) $dec['public_assistant']['enabled'];
            }
        }
        return false;
    }
}

// Worker responses must never inherit unrelated plugin/theme output or PHP notices.
// If output was already sent before this plugin loaded, the endpoint fails closed.
if (isset($_GET['wsm_portal_asset']) && is_scalar($_GET['wsm_portal_asset']) && (string) $_GET['wsm_portal_asset'] === 'worker') {
    @ini_set('display_errors', '0');
    if (!headers_sent()) { ob_start(); }
}

define('WSM_PATH', plugin_dir_path(__FILE__));

// Lightweight diagnostics must also run on storefront/callback requests before full bootstrap.
require_once WSM_PATH . 'includes/class-error-reports.php';
require_once WSM_PATH . 'includes/class-diagnostic-engine.php';
WSM_Error_Reports::boot();

// Must load on public callbacks and standard WooCommerce cancellation requests too.
require_once WSM_PATH . 'includes/class-wallet-order-guard.php';
require_once WSM_PATH . 'includes/class-unified-wallet.php';
WSM_Unified_Wallet::register();

register_activation_hook(__FILE__, function () {
    require_once WSM_PATH . 'includes/bootstrap.php';
    WSM_Core::activate();
    WSM_Reminder_Push::activate();
});
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('wsm_error_reports_cleanup');
    require_once WSM_PATH . 'includes/bootstrap.php';
    WSM_Reminder_Push::deactivate();
    WSM_Core::deactivate();
});

// WooCommerce loads payment gateway classes on demand, including public checkout.
add_filter('woocommerce_payment_gateways', function ($gateways) {
    if (class_exists('WC_Payment_Gateway')) {
        require_once WSM_PATH . 'includes/class-wsm-wallet-gateway.php';
        if (class_exists('WSM_Club_Wallet_Gateway')) { $gateways[] = 'WSM_Club_Wallet_Gateway'; }
    }
    return $gateways;
});

// Register the same authenticated gateway with the WooCommerce Checkout block.
add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
    if (!class_exists('\\Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType')) return;
    require_once WSM_PATH . 'includes/class-wallet-blocks.php';
    $registry->register(new WSM_Wallet_Blocks());
});

// HPOS compatibility (no class load)
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

// Athlete shop cookie: preserve the existing signed, expiry-checked athlete token,
// wrapped in a dedicated HMAC. Never grant more than WooCommerce already permits.
if (!function_exists('wsm_athlete_shop_set_cookie')) {
    function wsm_athlete_shop_set_cookie($token) {
        if (!is_string($token) || strlen($token) > 4096 || !class_exists('WSM_Club_Operations')) { return false; }
        $request = new WP_REST_Request('GET');
        $request->set_header('X-WSM-Athlete-Token', $token);
        if (WSM_Club_Operations::athlete_portal_auth_permission($request) !== true) { return false; }
        $secret = get_option('wsm_athlete_cookie_secret', '');
        if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/', $secret)) {
            try { $candidate = bin2hex(random_bytes(32)); } catch (Throwable $e) { return false; }
            add_option('wsm_athlete_cookie_secret', $candidate, '', 'no');
            $secret = get_option('wsm_athlete_cookie_secret', '');
            if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/', $secret)) { return false; }
        }
        if (headers_sent()) { return false; }
        $value = $token . '.' . hash_hmac('sha256', $token, $secret);
        return setcookie('wsm_athlete_session', $value, array('expires'=>time()+7*DAY_IN_SECONDS, 'path'=>'/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Lax'));
    }
    function wsm_athlete_shop_clear_cookie() {
        if (headers_sent()) { return false; }
        return setcookie('wsm_athlete_session', '', array('expires'=>time()-3600, 'path'=>'/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Lax'));
    }
    function wsm_athlete_shop_session_valid() {
        $cookie = isset($_COOKIE['wsm_athlete_session']) && is_string($_COOKIE['wsm_athlete_session']) ? sanitize_text_field(wp_unslash($_COOKIE['wsm_athlete_session'])) : '';
        if ($cookie === '' || strlen($cookie)>4200 || !preg_match('/^(wsma_[A-Za-z0-9_-]+\.[a-f0-9]{64})\.([a-f0-9]{64})$/', $cookie, $m)) { return false; }
        $secret = get_option('wsm_athlete_cookie_secret', '');
        if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/', $secret) || !hash_equals(hash_hmac('sha256', $m[1], $secret), $m[2])) { return false; }
        if (!class_exists('WSM_Club_Operations', false)) { require_once WSM_PATH . 'includes/bootstrap.php'; }
        if (!class_exists('WSM_Club_Operations')) { return false; }
        $request = new WP_REST_Request('GET');
        $request->set_header('X-WSM-Athlete-Token', $m[1]);
        return WSM_Club_Operations::athlete_portal_auth_permission($request) === true;
    }
    function wsm_athlete_shop_channel($product_id) {
        $id = (int) $product_id;
        if (!$id) { return ''; }
        $channel = get_post_meta($id, '_wsm_sales_channel', true);
        $valid = array('both','online','in_person','athlete_portal_only','in_person_and_athlete_portal','all_channels');
        if (!in_array($channel, $valid, true)) {
            $parent = (int) wp_get_post_parent_id($id);
            if ($parent) { $channel = get_post_meta($parent, '_wsm_sales_channel', true); }
        }
        return is_string($channel) ? $channel : '';
    }
    function wsm_athlete_shop_is_restricted($id) {
        return in_array(wsm_athlete_shop_channel($id), array('athlete_portal_only', 'in_person_and_athlete_portal'), true);
    }
}

// Enforce all storefront channel boundaries even on the lightweight public bootstrap.
require_once WSM_PATH . 'includes/class-storefront-channel.php';

// Enforce the in-person-only channel on public WooCommerce pages without loading the full app bundle.
if (function_exists('add_filter')) {
    $wsm_product_channel = function ($product_id) {
        $product_id = (int) $product_id;
        $channel = get_post_meta($product_id, '_wsm_sales_channel', true);
        if (!in_array($channel, array('both', 'online', 'in_person', 'athlete_portal_only', 'in_person_and_athlete_portal', 'all_channels'), true) && function_exists('wp_get_post_parent_id')) {
            $parent_id = (int) wp_get_post_parent_id($product_id);
            if ($parent_id) {
                $channel = get_post_meta($parent_id, '_wsm_sales_channel', true);
            }
        }
        return $channel === 'in_person';
    };
    add_filter('woocommerce_product_is_visible', function ($visible, $product_id) use ($wsm_product_channel) {
        return ($wsm_product_channel($product_id) || wsm_athlete_shop_is_restricted($product_id)) ? false : $visible;
    }, 99, 2);
    add_filter('woocommerce_is_purchasable', function ($purchasable, $product) use ($wsm_product_channel) {
        $id = is_object($product) && method_exists($product, 'get_id') ? $product->get_id() : 0;
        if ($id && ($wsm_product_channel($id) || (wsm_athlete_shop_is_restricted($id) && !wsm_athlete_shop_session_valid()))) { return false; }
        return $purchasable;
    }, 99, 2);
    add_filter('woocommerce_variation_is_purchasable', function ($purchasable, $product) use ($wsm_product_channel) {
        $id = is_object($product) && method_exists($product, 'get_id') ? $product->get_id() : 0;
        if ($id && ($wsm_product_channel($id) || (wsm_athlete_shop_is_restricted($id) && !wsm_athlete_shop_session_valid()))) { return false; }
        return $purchasable;
    }, 99, 2);
    add_filter('woocommerce_add_to_cart_validation', function ($passed, $product_id, $quantity, $variation_id = 0) use ($wsm_product_channel) {
        if ($passed && $wsm_product_channel($product_id)) {
            wc_add_notice('این کالا فقط برای فروش حضوری فعال است و از فروشگاه آنلاین قابل سفارش نیست.', 'error');
            return false;
        }
        if ($passed && (wsm_athlete_shop_is_restricted($product_id) || ($variation_id && wsm_athlete_shop_is_restricted($variation_id))) && !wsm_athlete_shop_session_valid()) {
            wc_add_notice('این محصول فقط برای اعضای باشگاه است. لطفاً از طریق پورتال ورزشکار وارد شوید.', 'error');
            return false;
        }
        return $passed;
    }, 99, 4);
    add_action('woocommerce_check_cart_items', function () use ($wsm_product_channel) {
        if (!function_exists('WC') || !WC()->cart) { return; }
        foreach (WC()->cart->get_cart() as $item) {
            $product_id = !empty($item['variation_id']) ? (int) $item['variation_id'] : (int) ($item['product_id'] ?? 0);
            if ($product_id && wsm_athlete_shop_is_restricted($product_id) && !wsm_athlete_shop_session_valid()) {
                wc_add_notice('برای خرید کالای ویژهٔ پورتال، ابتدا از طریق پورتال ورزشکار وارد شوید.', 'error');
                break;
            }
            if (!empty($item['product_id']) && $wsm_product_channel($item['product_id'])) {
                wc_add_notice('سبد خرید شامل کالایی است که فقط برای فروش حضوری فعال شده است؛ آن را حذف کنید.', 'error');
                break;
            }
        }
    }, 99);
    // Filter catalog queries as well as the legacy visibility filter: block themes
    // and the public Store API do not necessarily call is_visible() per item.
    $wsm_hide_portal_catalog = function ($meta) {
        $meta = is_array($meta) ? $meta : array();
        $exclude = array('relation'=>'OR',
            array('key'=>'_wsm_sales_channel','compare'=>'NOT EXISTS'),
            array('key'=>'_wsm_sales_channel','value'=>array('athlete_portal_only','in_person_and_athlete_portal'),'compare'=>'NOT IN')
        );
        return $meta ? array('relation'=>'AND', $meta, $exclude) : array($exclude);
    };
    add_filter('woocommerce_product_query_meta_query', function ($meta) use ($wsm_hide_portal_catalog) {
        return $wsm_hide_portal_catalog($meta);
    }, 99, 1);
    add_filter('query_loop_block_query_vars', function ($args, $block) use ($wsm_hide_portal_catalog) {
        $type = isset($args['post_type']) ? (array)$args['post_type'] : array();
        if (!is_admin() && in_array('product', $type, true)) {
            $args['meta_query'] = $wsm_hide_portal_catalog($args['meta_query'] ?? array());
        }
        return $args;
    }, 99, 2);
    add_action('pre_get_posts', function ($query) use ($wsm_hide_portal_catalog) {
        $path = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $route = isset($_GET['rest_route']) && is_scalar($_GET['rest_route']) ? sanitize_text_field(wp_unslash((string) $_GET['rest_route'])) : '';
        if (defined('REST_REQUEST') && REST_REQUEST && (preg_match('~(?:/wc/store/(?:v1/)?products)(?:/|\?|$)~', $path) || preg_match('~^/wc/store/(?:v1/)?products(?:/|$)~', $route))) {
            $type = (array) $query->get('post_type');
            if (in_array('product', $type, true) || in_array('product_variation', $type, true)) {
                $query->set('meta_query', $wsm_hide_portal_catalog($query->get('meta_query')));
                $query->set('wsm_hide_portal_parent', true);
            }
        }
    }, 99);
    add_filter('posts_where', function ($where, $query) {
        if (!$query->get('wsm_hide_portal_parent')) { return $where; }
        global $wpdb;
        $where .= $wpdb->prepare(" AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} wsm_portal_parent_meta WHERE wsm_portal_parent_meta.post_id = {$wpdb->posts}.post_parent AND wsm_portal_parent_meta.meta_key = %s AND wsm_portal_parent_meta.meta_value IN (%s,%s))", '_wsm_sales_channel', 'athlete_portal_only', 'in_person_and_athlete_portal');
        return $where;
    }, 99, 2);
    add_action('template_redirect', function () {
        if (function_exists('is_product') && is_product() && wsm_athlete_shop_is_restricted(get_queried_object_id())) { nocache_headers(); }
    }, 2);
    add_action('woocommerce_single_product_summary', function () {
        $id = get_queried_object_id();
        if ($id && wsm_athlete_shop_is_restricted($id) && !wsm_athlete_shop_session_valid()) {
            echo '<p class="woocommerce-info">' . esc_html__('این محصول فقط برای اعضای باشگاه است. لطفاً از طریق پورتال ورزشکار وارد شوید.', 'wp-store-manager') . ' <a href="' . esc_url(home_url('/athlete-portal/')) . '">' . esc_html__('ورود به پورتال', 'wp-store-manager') . '</a></p>';
        }
    }, 29);
}

// Record mail failures on all request types. Load the full bootstrap lazily on public pages.
// Keep a single listener: the bootstrap itself does not register another wp_mail_failed callback.
add_action('wp_mail_failed', function ($error) {
    if (!class_exists('WSM_Security', false)) {
        require_once WSM_PATH . 'includes/bootstrap.php';
    }
    WSM_Security::record_mail_error($error);
}, 10, 1);

// Performance gate: public pages load the full plugin only for its own routes, background work,
// or WooCommerce payment/return callbacks. The connect splash needs only WSM_Util and its template;
// loading every business subsystem there parses over 2 MB of PHP on every page view.
$wsm_uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
$wsm_uri_parts = wp_parse_url($wsm_uri);
$wsm_uri_path = is_array($wsm_uri_parts) ? (string) ($wsm_uri_parts['path'] ?? '') : '';
$wsm_uri_query = array();
if (is_array($wsm_uri_parts) && !empty($wsm_uri_parts['query'])) { parse_str((string) $wsm_uri_parts['query'], $wsm_uri_query); }
$wsm_rest_route = isset($wsm_uri_query['rest_route']) && is_scalar($wsm_uri_query['rest_route']) ? trim((string) $wsm_uri_query['rest_route'], '/') : '';
$wsm_connect_request = preg_match('~(?:^|/)wsm-connect/?$~i', $wsm_uri_path) === 1;
$wsm_connect_request = $wsm_connect_request || (isset($wsm_uri_query['wsm_connect']) && is_scalar($wsm_uri_query['wsm_connect']) && (string) $wsm_uri_query['wsm_connect'] !== '');
$wsm_handshake_request = preg_match('~(?:^|/)wsm/v1/handshake/?$~i', $wsm_uri_path) === 1;
$wsm_handshake_request = $wsm_handshake_request || preg_match('~(?:^|/)wsm/v1/handshake/?$~i', $wsm_rest_route) === 1;
$wsm_profile_route = $wsm_connect_request ? 'wsm-connect' : ($wsm_handshake_request ? 'handshake' : '');
$wsm_profile_enabled = $wsm_profile_route !== '' && defined('WP_DEBUG') && WP_DEBUG;
$wsm_request_profile_started = $wsm_profile_enabled ? microtime(true) : 0.0;
if ($wsm_profile_enabled) {
    register_shutdown_function(function () use ($wsm_profile_route, $wsm_request_profile_started) {
        $elapsed = round((microtime(true) - $wsm_request_profile_started) * 1000, 2);
        error_log('[WSM PERF] route=' . $wsm_profile_route . ' total_php_ms=' . $elapsed);
    });
}

$wsm_wc_payment_request = preg_match('~(?:^|/)(?:checkout|order-pay|order-received|wc-api|wallet|wp-json/wc)(?:/|$)~i', $wsm_uri_path) === 1 || array_key_exists('wallet',$wsm_uri_query);
$wsm_wc_payment_request = $wsm_wc_payment_request || isset($wsm_uri_query['wc-api']) || isset($wsm_uri_query['order-pay']) || isset($wsm_uri_query['order-received']) || !empty($wsm_uri_query['pay_for_order']);
$wsm_wc_payment_request = $wsm_wc_payment_request || (isset($wsm_uri_query['wc-ajax']) && is_scalar($wsm_uri_query['wc-ajax']) && in_array(strtolower((string) $wsm_uri_query['wc-ajax']), array('checkout','checkout_order_review'), true));
$wsm_wc_payment_request = $wsm_wc_payment_request || ($wsm_rest_route !== '' && strpos('/' . $wsm_rest_route . '/', '/wc/') !== false);

if ($wsm_connect_request && !is_admin()) {
    if (!defined('WSM_URL')) { define('WSM_URL', plugin_dir_url(__FILE__)); }
    $wsm_minimal_bootstrap_started = $wsm_profile_enabled ? microtime(true) : 0.0;
    require_once WSM_PATH . 'includes/class-core.php';
    if ($wsm_profile_enabled) {
        $elapsed = round((microtime(true) - $wsm_minimal_bootstrap_started) * 1000, 2);
        error_log('[WSM PERF] route=wsm-connect minimal_bootstrap_ms=' . $elapsed);
    }
    add_action('template_redirect', function () {
        status_header(200);
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        include WSM_PATH . 'templates/connect.php';
        exit;
    }, -999);
} elseif (is_admin() || stripos($wsm_uri, 'wsm') !== false || stripos($wsm_uri, 'athlete-portal') !== false || $wsm_wc_payment_request || defined('DOING_CRON') || defined('WP_CLI') || wsm_public_assistant_enabled()) {
    $wsm_full_bootstrap_started = $wsm_profile_enabled ? microtime(true) : 0.0;
    require_once WSM_PATH . 'includes/bootstrap.php';
    if ($wsm_profile_enabled) {
        $elapsed = round((microtime(true) - $wsm_full_bootstrap_started) * 1000, 2);
        error_log('[WSM PERF] route=' . $wsm_profile_route . ' full_bootstrap_ms=' . $elapsed);
    }
}

