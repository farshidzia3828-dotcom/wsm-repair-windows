<?php
/** Enforce WSM sales channels on the public WooCommerce storefront, not the WSM APIs. */
if (!defined('ABSPATH')) { exit; }

class WSM_Storefront_Channel {
    private static $store_api_depth = 0;
    private static $store_api_stack = array();

    public static function allowed($product) {
        if (!$product || !($product instanceof WC_Product)) { return false; }
        // The main storefront deliberately skips the full WSM bootstrap. Use the
        // lightweight resolver defined in wp-store-manager.php, with the same legacy default.
        $channel = wsm_athlete_shop_channel($product->get_id());
        if (!in_array($channel, array('both','online','in_person','athlete_portal_only','in_person_and_athlete_portal','all_channels'), true)) { $channel = 'both'; }
        if (!in_array($channel, array('both', 'online', 'all_channels'), true)) { return false; }
        // A child cannot reopen a parent that is unavailable on the public site.
        $parent_id = (int) $product->get_parent_id();
        if ($parent_id) {
            $parent_channel = wsm_athlete_shop_channel($parent_id);
            if (in_array($parent_channel, array('in_person','athlete_portal_only','in_person_and_athlete_portal'), true)) { return false; }
        }
        return true;
    }

    /** Enter a public Store API callback only; do not filter the athlete/admin REST APIs. */
    public static function rest_before($response, $handler, $request) {
        $route = $request->get_route();
        $store = (bool) preg_match('#^/wc/store/(?:v[0-9]+/)?#', $route);
        self::$store_api_stack[] = $store;
        if ($store) { self::$store_api_depth++; }
        if ($response !== null || !$store) { return $response; }
        if ($request->get_method() === 'GET' && preg_match('#^/wc/store/(?:v[0-9]+/)?products/(\d+)/?$#', $route, $m)) {
            $product = wc_get_product((int) $m[1]);
            if ($product && !self::allowed($product)) {
                return new WP_Error('wsm_store_product_unavailable', 'کالا در فروشگاه سایت در دسترس نیست.', array('status' => 404));
            }
        }
        return $response;
    }
    public static function rest_after($response, $handler, $request) {
        $store = array_pop(self::$store_api_stack);
        if ($store) { self::$store_api_depth = max(0, self::$store_api_depth - 1); }
        return $response;
    }
    private static function is_public_catalog_context() {
        if (self::$store_api_depth > 0) { return true; }
        if (defined('REST_REQUEST') && REST_REQUEST) { return false; }
        if (defined('WP_CLI') && WP_CLI) { return false; }
        return !is_admin();
    }

    /** Apply before pagination, including searches, blocks, and mixed post queries. */
    public static function catalog_where($where, $query) {
        if (!self::is_public_catalog_context()) { return $where; }
        $types = $query->get('post_type');
        $types = is_array($types) ? $types : array($types);
        $can_contain_products = array_intersect($types, array('product', 'product_variation', 'any'))
            || ($query->is_main_query() && ($query->is_search() || $query->is_post_type_archive('product') || $query->is_tax(get_object_taxonomies('product')) || $query->is_singular('product')));
        if (!$can_contain_products) { return $where; }
        global $wpdb;
        // Match sales_channel(): a valid variation value wins; otherwise inherit a
        // valid parent value; unknown or missing legacy values default to 'both'.
        $own = "(SELECT pm.meta_value FROM {$wpdb->postmeta} pm WHERE pm.post_id={$wpdb->posts}.ID AND pm.meta_key='_wsm_sales_channel' ORDER BY pm.meta_id ASC LIMIT 1)";
        $parent = "(SELECT pp.meta_value FROM {$wpdb->postmeta} pp WHERE pp.post_id={$wpdb->posts}.post_parent AND pp.meta_key='_wsm_sales_channel' ORDER BY pp.meta_id ASC LIMIT 1)";
        $valid = "'both','online','in_person','athlete_portal_only','in_person_and_athlete_portal','all_channels'";
        $effective = "(CASE WHEN BINARY $own IN ($valid) THEN $own WHEN BINARY $parent IN ($valid) THEN $parent ELSE 'both' END)";
        return $where . " AND ({$wpdb->posts}.post_type NOT IN ('product','product_variation') OR (BINARY $effective IN ('both','online','all_channels') AND ( $parent IS NULL OR BINARY $parent NOT IN ('in_person','athlete_portal_only','in_person_and_athlete_portal'))))";
    }

    public static function visible($visible, $product_id) {
        if (!$visible || !self::is_public_catalog_context()) { return $visible; }
        $product = wc_get_product($product_id);
        return $product ? self::allowed($product) : $visible;
    }
    public static function validate_add($passed, $product_id, $quantity = 1, $variation_id = 0) {
        if (!$passed) { return false; }
        $product = wc_get_product($variation_id ?: $product_id);
        if ($product && !self::allowed($product)) {
            wc_add_notice('این کالا برای فروش از طریق سایت فعال نیست.', 'error');
            return false;
        }
        return $passed;
    }
    /** Stop an old cart from being checked out after its channel was changed. */
    public static function validate_existing_cart() {
        if (!function_exists('WC') || !WC()->cart) { return; }
        foreach (WC()->cart->get_cart() as $item) {
            $product = isset($item['data']) ? $item['data'] : false;
            if ($product && !self::allowed($product)) {
                wc_add_notice('یک کالا دیگر برای فروش در سایت فعال نیست؛ آن را از سبد خرید حذف کنید.', 'error');
                break;
            }
        }
    }
    public static function validate_store_cart($product, $cart_item) {
        if ($product && !self::allowed($product)) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('wsm_store_product_unavailable', 'این کالا برای فروش از طریق سایت فعال نیست.', 409);
        }
    }
}
add_filter('rest_request_before_callbacks', array('WSM_Storefront_Channel','rest_before'), 10, 3);
add_filter('rest_request_after_callbacks', array('WSM_Storefront_Channel','rest_after'), 10, 3);
add_filter('posts_where', array('WSM_Storefront_Channel','catalog_where'), 20, 2);
add_filter('woocommerce_product_is_visible', array('WSM_Storefront_Channel','visible'), 20, 2);
add_filter('woocommerce_add_to_cart_validation', array('WSM_Storefront_Channel','validate_add'), 20, 4);
add_action('woocommerce_check_cart_items', array('WSM_Storefront_Channel','validate_existing_cart'), 20);
add_action('woocommerce_store_api_validate_cart_item', array('WSM_Storefront_Channel','validate_store_cart'), 20, 2);
