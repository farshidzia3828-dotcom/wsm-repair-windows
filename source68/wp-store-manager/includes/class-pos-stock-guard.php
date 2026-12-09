<?php
/** Transactional POS stock coordination with WooCommerce checkout reservations. */
if (!defined('ABSPATH')) { exit; }

class WSM_POS_Stock_Guard {
    /**
     * Start a transaction and reserve managed non-backorder items using the same
     * WooCommerce reservation protocol used by site and athlete checkout.
     * The caller must hold this transaction through stock reduction and commit.
     *
     * @return bool|WP_Error True if a transaction was started, false if neither reservation nor an explicit owner transaction is required.
     */
    public static function begin(WC_Order $order, $force_transaction = false) {
        global $wpdb;
        $required = array();
        $needs_stock_transaction = (bool)$force_transaction;
        $allow_zero_stock = !empty(WSM_Util::runtime_settings()['pos_allow_zero_stock_sale']);
        foreach ($order->get_items('line_item') as $item) {
            $product = $item->get_product();
            if (!$product || !$product->managing_stock()) { continue; }
            $needs_stock_transaction = true;
            // An explicit POS zero-stock policy behaves like a controlled local
            // backorder: keep the owner transaction and verified stock reduction,
            // but do not ask WooCommerce's checkout reservation to reject it first.
            if ($product->backorders_allowed() || $allow_zero_stock) { continue; }
            $stock_id = (int) $product->get_stock_managed_by_id();
            $quantity = apply_filters('woocommerce_order_item_quantity', $item->get_quantity(), $order, $item);
            if (!$stock_id || !is_numeric($quantity) || (float)$quantity <= 0 || floor((float)$quantity) != (float)$quantity) {
                return new WP_Error('wsm_pos_stock_guard_invalid', 'مقدار یا کالای موجودی قابل بررسی نیست؛ فروش ثبت نشد.', array('status'=>409));
            }
            $required[$stock_id] = ($required[$stock_id] ?? 0) + (int)$quantity;
        }
        if (!$required && !$needs_stock_transaction) { return false; }
        if (!function_exists('wc_reduce_stock_levels') || ($required && (!function_exists('wc_reserve_stock_for_order') || !function_exists('wc_get_held_stock_quantity')
            || !class_exists('Automattic\\WooCommerce\\Checkout\\Helpers\\ReserveStock')
            || (int)get_option('woocommerce_schema_version', 0) < 430
            || !wc_string_to_bool(get_option('woocommerce_manage_stock', 'yes'))
            || !apply_filters('woocommerce_hold_stock_for_checkout', true)
            || (int)get_option('woocommerce_hold_stock_minutes', 0) < 1))) {
            return new WP_Error('wsm_pos_stock_guard_unavailable', 'رزرو ایمن موجودی ووکامرس فعال نیست؛ فروش کالای دارای موجودی محدود متوقف شد. تنظیمات مدیریت و نگهداری موجودی را بررسی کنید.', array('status'=>503));
        }
        // WooCommerce's reservation SQL locks the _stock row in its standard CPT
        // data store. A replacement data store needs its own proven integration.
        try { $store = WC_Data_Store::load('product'); }
        catch (Throwable $e) { return new WP_Error('wsm_pos_stock_guard_unavailable', 'دسترسی ایمن به موجودی ووکامرس برقرار نشد.', array('status'=>503)); }
        if (!method_exists($store, 'get_current_class_name') || $store->get_current_class_name() !== 'WC_Product_Data_Store_CPT') {
            return new WP_Error('wsm_pos_stock_guard_unavailable', 'انبار سفارشی ووکامرس با قفل ایمن POS سازگاری تأییدشده ندارد.', array('status'=>503));
        }
        $hpos_class = 'Automattic\\WooCommerce\\Utilities\\OrderUtil';
        $hpos = class_exists($hpos_class) && $hpos_class::custom_orders_table_usage_is_enabled();
        $tables = array($wpdb->posts, $wpdb->postmeta, $wpdb->options,
            $wpdb->prefix.'woocommerce_order_items', $wpdb->prefix.'woocommerce_order_itemmeta', $wpdb->prefix.'wc_product_meta_lookup',
            WSM_Club::table('financial_ledger'), WSM_Club::table('financial_accounts'), WSM_Club::table('members'), WSM_Club::table('cash_sessions'));
        if ($required) { $tables[] = $wpdb->wc_reserved_stock; }
        if ($force_transaction) { $tables = array_merge($tables, array($wpdb->comments, $wpdb->commentmeta, $wpdb->prefix.'wc_product_meta_lookup', WSM_Activity_Log::table(), $wpdb->prefix.'wsm_store_customers', $wpdb->prefix.'wsm_customer_ledger')); }
        if ($hpos) { $tables = array_merge($tables, array($wpdb->prefix.'wc_orders', $wpdb->prefix.'wc_orders_meta', $wpdb->prefix.'wc_order_addresses', $wpdb->prefix.'wc_order_operational_data')); }
        $non_transactional_tables = array();
        foreach (array_unique($tables) as $table) {
            $engine = $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table));
            if (!is_string($engine) || strtoupper($engine) !== 'INNODB') {
                $non_transactional_tables[] = array('table' => (string) $table, 'engine' => is_string($engine) && $engine !== '' ? strtoupper($engine) : 'MISSING');
            }
        }
        if ($non_transactional_tables) {
            // Do not silently bypass the stock/finance transaction: that could
            // record a sale without reducing stock, or reduce stock twice on retry.
            return new WP_Error('wsm_pos_stock_guard_unavailable', 'فروش امن به‌دلیل آماده‌نبودن قفل تراکنشی پایگاه داده متوقف شد. مدیر سایت باید جدول‌های گزارش‌شده را به InnoDB تبدیل یا جدولِ مفقود را تعمیر کند؛ پس از آن هر روش پرداخت POS از همین مسیر ثبت می‌شود.', array('status'=>503, 'tables'=>$non_transactional_tables, 'retryable'=>true));
        }
        // Avoid stale REPEATABLE READ snapshots when unrelated checkout hooks
        // concurrently update WordPress options. Stock itself uses locking reads.
        if ($wpdb->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED') === false || $wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('wsm_pos_stock_guard_unavailable', 'آغاز تراکنش ایمن موجودی انجام نشد.', array('status'=>503));
        }
        if ($wpdb->query('SAVEPOINT wsm_pos_stock_guard') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_pos_stock_guard_unavailable', 'تأیید تراکنش ایمن موجودی انجام نشد.', array('status'=>503));
        }
        try {
            // The product stock and WooCommerce reservation rows are locked by
            // ReserveStock's INSERT ... SELECT ... FOR UPDATE until our COMMIT.
            if ($required) { wc_reserve_stock_for_order($order); }
            foreach ($required as $id => $qty) {
                $held = $wpdb->get_var($wpdb->prepare("SELECT stock_quantity FROM {$wpdb->wc_reserved_stock} WHERE order_id=%d AND product_id=%d AND expires > NOW()", $order->get_id(), $id));
                if ($wpdb->last_error || $held === null || (float)$held < $qty) { throw new RuntimeException('reservation_not_confirmed'); }
            }
            return true;
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            if (is_a($e, 'Automattic\\WooCommerce\\Checkout\\Helpers\\ReserveStockException')) {
                return new WP_Error('wsm_pos_stock_reserved', 'این کالا در پورتال یا فروشگاه رزرو شده است یا موجودی کافی برای فروش حضوری ندارد.', array('status'=>409));
            }
            return new WP_Error('wsm_pos_stock_guard_unavailable', 'رزرو ایمن موجودی تأیید نشد؛ فروش ثبت نشد.', array('status'=>503));
        }
    }

    /** A missing savepoint means the transaction was lost; outcome is uncertain. */
    public static function checkpoint() {
        global $wpdb;
        if ($wpdb->query('RELEASE SAVEPOINT wsm_pos_stock_guard') === false) { return false; }
        return $wpdb->query('SAVEPOINT wsm_pos_stock_guard') !== false;
    }

    /** Detect silent WooCommerce reduction failure before any transaction commit. */
    public static function reduction_confirmed(WC_Order $order) {
        foreach ($order->get_items('line_item') as $item) {
            $p = $item->get_product();
            if (!$p || !$p->managing_stock()) { continue; }
            $reduced = wc_get_order_item_meta($item->get_id(), '_reduced_stock', true);
            $qty = apply_filters('woocommerce_order_item_quantity', $item->get_quantity(), $order, $item);
            if (!is_numeric($reduced) || (float)$reduced !== (float)$qty) { return false; }
        }
        return true;
    }
}
