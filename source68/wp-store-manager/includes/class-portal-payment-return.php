<?php
/** Redirect successfully paid portal orders back to the athlete portal. */
if (!defined('ABSPATH')) { exit; }

class WSM_Portal_Payment_Return {
    private static function flow($order) {
        if (!$order || !is_object($order) || !method_exists($order, 'get_meta')) { return ''; }
        if ($order->get_meta('_wsm_portal_shop_order', true)) { return 'shop'; }
        if ($order->get_meta('_wsm_buffet_order_id', true) || $order->get_meta('_wsm_buffet_uuid', true)) { return 'buffet'; }
        if ($order->get_meta('_wsm_portal_membership_order', true) || $order->get_meta('_wsm_is_portal_order', true) === 'yes' || $order->get_meta('_wsm_athlete_portal_intent_id', true)) { return 'membership'; }
        return '';
    }

    private static function portal_url($order) {
        $flow = self::flow($order);
        if ($flow === '' || !method_exists($order, 'is_paid') || !$order->is_paid()) { return ''; }
        return add_query_arg(array(
            'payment' => 'success',
            'order_id' => absint($order->get_id()),
            'flow' => $flow,
        ), home_url('/athlete-portal/'));
    }

    public static function filter_return_url($return_url, $order) {
        $portal_url = self::portal_url($order);
        return $portal_url !== '' ? $portal_url : $return_url;
    }

    public static function redirect_order_received() {
        if (!function_exists('is_order_received_page') || !is_order_received_page()) { return; }
        $order_id = absint(get_query_var('order-received'));
        if (!$order_id || !function_exists('wc_get_order')) { return; }
        $order = wc_get_order($order_id);
        $portal_url = self::portal_url($order);
        if ($portal_url === '') { return; }
        wp_safe_redirect($portal_url, 302, 'WSM Portal Payment Return');
        exit;
    }
}

add_filter('woocommerce_get_return_url', array('WSM_Portal_Payment_Return', 'filter_return_url'), 100, 2);
add_action('template_redirect', array('WSM_Portal_Payment_Return', 'redirect_order_received'), 1);
