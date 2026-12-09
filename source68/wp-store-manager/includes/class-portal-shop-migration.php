<?php
/** Experimental 2.3.0.17 one-time retirement of the legacy buffet menu. */
if (!defined('ABSPATH')) { exit; }
class WSM_Portal_Shop_Migration {
    const MARKER = 'wsm_2317_buffet_menu_retired';
    /**
     * Defer if old orders have a stock reservation: their cancellation code still
     * needs the original menu to restore stock. Call again after they are resolved.
     */
    public static function run() {
        global $wpdb;
        if (get_option(self::MARKER) === 'done') { return true; }
        if (!class_exists('WSM_Rest_API')) { return false; }
        try {
            $lock_method = new ReflectionMethod('WSM_Rest_API', 'portal16_lock');
            $unlock_method = new ReflectionMethod('WSM_Rest_API', 'portal16_unlock');
            // Reflection methods are invokable without setAccessible() since PHP 8.1;
            // PHP 8.5 deprecates this no-op. Retain the PHP 7.4/8.0 compatibility path.
            if (PHP_VERSION_ID < 80100) {
                $lock_method->setAccessible(true); $unlock_method->setAccessible(true);
            }
            $lock = $lock_method->invoke(null);
        } catch (Throwable $e) { return false; }
        if (is_wp_error($lock) || !$lock) { return false; }
        try {
            if (get_option(self::MARKER) === 'done') { return true; }
            // Read the raw row afresh, then CAS to avoid losing unrelated updates.
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $wpdb->last_error = '';
                $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", 'wsm_settings'));
                if ($wpdb->last_error !== '') { return false; }
                if ($raw === null) { return false; }
                $settings = maybe_unserialize($raw);
                if (!is_array($settings)) { return false; }
                if (!isset($settings['portal']['modules']['buffet']) || !is_array($settings['portal']['modules']['buffet']) || !array_key_exists('items', $settings['portal']['modules']['buffet'])) {
                    return update_option(self::MARKER, 'done', false) || get_option(self::MARKER) === 'done';
                }
                $items = $settings['portal']['modules']['buffet']['items'];
                if (!is_array($items)) { return false; }
                if (!$items) { return update_option(self::MARKER, 'done', false) || get_option(self::MARKER) === 'done'; }
                $ids = get_posts(array('post_type'=>'wsm_buffet_order','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids','suppress_filters'=>true,'meta_query'=>array(array('key'=>'status','value'=>array('pending','preparing','ready','awaiting_payment'),'compare'=>'IN'))));
                if ($wpdb->last_error !== '') { return false; }
                foreach ((array)$ids as $id) {
                    $order = get_post_meta((int)$id, '_wsm_portal_order', true);
                    if (!is_array($order)) { return false; }
                    if (!empty($order['stock_reserved']) && in_array((string)($order['status'] ?? ''), array('pending','preparing','ready','awaiting_payment'), true)) { return false; }
                }
                // Keep a recoverable copy without changing tables or order records.
                $archive = 'wsm_2317_buffet_archive_' . hash('sha256', maybe_serialize($items));
                add_option($archive, $items, '', false);
                if (get_option($archive, null) !== $items) { return false; }
                $settings['portal']['modules']['buffet']['items'] = array();
                $changed = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s", maybe_serialize($settings), 'wsm_settings', $raw));
                if ($changed === false) { return false; }
                if ($changed === 1) {
                    wp_cache_delete('wsm_settings','options'); wp_cache_delete('alloptions','options');
                    return update_option(self::MARKER, 'done', false) || get_option(self::MARKER) === 'done';
                }
                wp_cache_delete('wsm_settings','options'); wp_cache_delete('alloptions','options');
            }
            return false;
        } finally { $unlock_method->invoke(null, $lock); }
    }
}
