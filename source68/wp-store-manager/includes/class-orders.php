<?php
/**
 * سفارش‌ها (HPOS-safe): فهرست، جزئیات، ویرایش، تغییر وضعیت، بازپرداخت، فروش دستی، تاریخچه
 * فاکتورها و سفارش‌های خارج از محدوده پیش از محاسبهٔ صفحه و تعداد کل حذف می‌شوند.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WSM_Orders {

    const BILLING_FIELDS = array('first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone');

    public static function statuses() {
        $out = array();
        foreach (wc_get_order_statuses() as $key => $label) {
            $out[] = array('key' => substr($key, 3), 'label' => $label);
        }
        return $out;
    }

    /**
     * Fetch a bounded recent page without querying WooCommerce's unsupported CPT meta_query argument.
     * The classic posts datastore uses core WP_Query for the invoice exclusion; HPOS uses the Woo order API.
     * @return WC_Order[]|WP_Error
     */
    public static function recent_non_invoice_orders($limit = 50) {
        $limit = min(100, max(1, absint($limit)));
        $statuses = array_keys(wc_get_order_statuses());
        $meta_query = array(array('key' => '_wsm_invoice', 'compare' => 'NOT EXISTS'));
        $hpos = class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil')
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if ($hpos) {
            $orders = wc_get_orders(array(
                'type' => 'shop_order',
                'status' => $statuses,
                'limit' => $limit,
                'page' => 1,
                'orderby' => 'date',
                'order' => 'DESC',
                'return' => 'objects',
                'meta_query' => $meta_query,
            ));
            return is_wp_error($orders) ? $orders : (array) $orders;
        }

        $ids = get_posts(array(
            'post_type' => 'shop_order',
            'post_status' => $statuses,
            'posts_per_page' => $limit,
            'numberposts' => $limit,
            'fields' => 'ids',
            'orderby' => 'date',
            'order' => 'DESC',
            'meta_query' => $meta_query,
            'suppress_filters' => false,
            'no_found_rows' => true,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
        ));
        $orders = array();
        foreach ((array) $ids as $id) {
            $order = wc_get_order(absint($id));
            if ($order instanceof WC_Order && !$order->get_meta('_wsm_invoice')) {
                $orders[] = $order;
            }
        }
        return $orders;
    }

    /** Only store orders belong to the site dashboard; Woo CRUD supports both stores. */
    public static function is_site_dashboard_order(WC_Order $o) {
        if ($o->get_meta('_wsm_invoice') || $o->get_meta('_wsm_is_portal_order') === 'yes'
            || (string)$o->get_meta('_wsm_portal_shop_order', true) === '1'
            || $o->get_meta('_wsm_athlete_portal_intent_id') || $o->get_meta('_wsm_buffet_uuid')
            || $o->get_meta('_wsm_buffet_order_id') || $o->get_meta('_wsm_wallet_uuid')
            || $o->get_meta('_wsm_wallet_topup_uuid')) { return false; }
        return !(class_exists('WSM_Unified_Wallet') && WSM_Unified_Wallet::has_topup($o));
    }

    public static function format(WC_Order $o) {
        $items = array();
        foreach ($o->get_items() as $item_id => $item) {
            $pid     = (int) $item->get_product_id();
            $img_id  = $pid ? (int) get_post_thumbnail_id($pid) : 0;
            $items[] = array(
                'id'         => (int) $item_id,
                'product_id' => $pid,
                'name'       => $item->get_name(),
                'qty'        => (int) $item->get_quantity(),
                'subtotal'   => (string) $item->get_subtotal(),
                'total'      => (string) $item->get_total(),
                'image_url'  => $img_id ? (string) wp_get_attachment_image_url($img_id, 'thumbnail') : '',
            );
        }
        $created = $o->get_date_created();
        $status  = $o->get_status();
        $account_balance_due = '0';
        if ($o->get_meta('_wsm_credit_sale') && class_exists('WSM_Customers')) {
            $account_balance_due = WSM_Customers::order_balance($o->get_id());
            if (is_wp_error($account_balance_due)) { return $account_balance_due; }
            $account_balance_due = (string) $account_balance_due;
        }

        return array(
            'id'                    => (int) $o->get_id(),
            'number'                => (string) $o->get_order_number(),
            'status'                => $status,
            'status_label'          => wc_get_order_status_name($status),
            'date'                  => wsm_fa_date($created ? $created->date('Y-m-d H:i:s') : ''),
            'date_iso'              => $created ? $created->date('Y-m-d') : '',
            'customer_name'         => trim($o->get_billing_first_name() . ' ' . $o->get_billing_last_name()),
            'billing'               => self::billing_array($o),
            'shipping'              => array(
                'first_name' => $o->get_shipping_first_name(),
                'last_name'  => $o->get_shipping_last_name(),
                'address_1'  => $o->get_shipping_address_1(),
                'address_2'  => $o->get_shipping_address_2(),
                'city'       => $o->get_shipping_city(),
                'postcode'   => $o->get_shipping_postcode(),
            ),
            'customer_note'         => $o->get_customer_note(),
            'payment_method_title'  => $o->get_payment_method_title(),
            'currency'              => $o->get_currency(),
            'subtotal'              => (string) $o->get_subtotal(),
            'discount_total'        => (string) $o->get_discount_total(),
            'shipping_total'        => (string) $o->get_shipping_total(),
            'total'                 => (string) $o->get_total(),
            'total_refunded'        => (string) $o->get_total_refunded(),
            'total_display'         => wsm_fa_money($o->get_total()),
            'items'                 => $items,
            'is_invoice'            => (bool) $o->get_meta('_wsm_invoice'),
            'invoice_id'            => absint($o->get_meta('_wsm_linked_invoice_id')),
            'invoice_voided'        => (function () use ($o) {
                $lid = absint($o->get_meta('_wsm_linked_invoice_id'));
                if ($lid <= 0 || !class_exists('WSM_Invoices')) { return false; }
                $inv = wc_get_order($lid);
                return ($inv && $inv->get_meta('_wsm_invoice') && WSM_Invoices::effective_status($inv) === 'cancelled');
            })(),
            'is_manual_sale'        => (bool) $o->get_meta('_wsm_manual_sale'),
            'is_credit_sale'        => (bool) $o->get_meta('_wsm_credit_sale'),
            'is_pos_sale'            => (bool) $o->get_meta('_wsm_club_pos') || (bool) $o->get_meta('_wsm_club_pos_debt'),
            'is_paid'                => (method_exists($o, 'is_paid') && $o->is_paid()) || in_array($o->get_status(), array('processing', 'completed', 'refunded', 'partially-refunded'), true),
            'store_customer_id'     => absint($o->get_meta('_wsm_store_customer_id')),
            'account_balance_due'   => $account_balance_due,
            'club_member_id'        => absint($o->get_meta('_wsm_club_member_id')),
            'club_member_code'      => (string) $o->get_meta('_wsm_club_member_code'),
            'club_card_number'      => (string) $o->get_meta('_wsm_club_card_number'),
            'custom_fields'         => WSM_Util::custom_field_values($o, 'orders'),
        );
    }

    private static function billing_array(WC_Order $o) {
        return array(
            'first_name' => $o->get_billing_first_name(),
            'last_name'  => $o->get_billing_last_name(),
            'company'    => $o->get_billing_company(),
            'address_1'  => $o->get_billing_address_1(),
            'address_2'  => $o->get_billing_address_2(),
            'city'       => $o->get_billing_city(),
            'state'      => $o->get_billing_state(),
            'postcode'   => $o->get_billing_postcode(),
            'country'    => $o->get_billing_country(),
            'email'      => $o->get_billing_email(),
            'phone'      => $o->get_billing_phone(),
        );
    }

    /**
     * تبدیل تاریخ فیلتر به میلادی: ورودی شمسی اپ یا میلادی API.
     * @return string|WP_Error
     */
    private static function normalize_filter_date($value) {
        if (!is_scalar($value)) {
            return new WP_Error('wsm_bad_order_date', 'تاریخ سفارش نامعتبر است؛ تاریخ را به‌شکل شمسی مانند ۱۴۰۵/۰۷/۱۷ وارد کنید.', array('status' => 400));
        }
        $value = trim(sanitize_text_field((string) $value));
        if ($value === '') {
            return '';
        }
        $digits = strtr($value, array(
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ));
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $digits, $compact)) {
            $digits = $compact[1] . '/' . $compact[2] . '/' . $compact[3];
        }
        if (preg_match('/^(\d{4})\s*[\/.\-]\s*(\d{1,2})\s*[\/.\-]\s*(\d{1,2})$/', $digits, $parts)) {
            $year = (int) $parts[1];
            $month = (int) $parts[2];
            $day = (int) $parts[3];
            if ($year > 1600) {
                if (checkdate($month, $day, $year)) {
                    return sprintf('%04d-%02d-%02d', $year, $month, $day);
                }
            } else {
                $jalali = WSM_Expiry::normalize_input($digits);
                if ($jalali !== false && $jalali !== '') {
                    return $jalali;
                }
            }
        }
        return new WP_Error('wsm_bad_order_date', 'تاریخ سفارش نامعتبر است؛ تاریخ را به‌شکل شمسی مانند ۱۴۰۵/۰۷/۱۷ وارد کنید.', array('status' => 400));
    }

    private static function latinize_digits($value) {
        return strtr((string) $value, array(
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ));
    }

    /** HPOS-safe search: resolve matching IDs from order/address tables, then use post__in for pagination. */
    private static function search_order_ids($search) {
        global $wpdb;
        $search = trim((string) $search);
        if ($search === '') { return array(); }
        $clean = preg_replace('/^#\\s*/u', '', $search);
        $tokens = preg_split('/\\s+/u', trim((string) $clean), -1, PREG_SPLIT_NO_EMPTY);
        $tokens = is_array($tokens) ? array_values(array_unique($tokens)) : array($clean);
        $is_hpos = class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil') &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if ($is_hpos) {
            $orders_table = '`' . str_replace('`', '``', $wpdb->prefix . 'wc_orders') . '`';
            $addresses_table = '`' . str_replace('`', '``', $wpdb->prefix . 'wc_order_addresses') . '`';
            $phone_expr = "COALESCE(a.phone, '')";
            foreach (array(' '=>'', '-'=>'', '+'=>'', '('=>'', ')'=>'', '.'=>'') as $from => $to) {
                $phone_expr = "REPLACE({$phone_expr}, '" . str_replace("'", "''", $from) . "', '{$to}')";
            }
            foreach (array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
                '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9') as $from => $to) {
                $phone_expr = "REPLACE({$phone_expr}, '{$from}', '{$to}')";
            }
            $match_clauses = array();
            $match_params = array();
            $numeric = preg_replace('/\\D+/u', '', self::latinize_digits($clean));
            if ($numeric !== '' && preg_match('/^\\s*#?\\s*[0-9٠-٩۰-۹]+\\s*$/u', $search)) {
                $match_clauses[] = 'o.id = %d';
                $match_params[] = (int) $numeric;
            }
            $token_clauses = array();
            foreach ($tokens as $token) {
                $token = self::latinize_digits($token);
                $like = '%' . $wpdb->esc_like($token) . '%';
                $alternatives = array(
                    'a.first_name LIKE %s', 'a.last_name LIKE %s', 'a.email LIKE %s',
                    'o.billing_email LIKE %s', 'o.customer_note LIKE %s', 'a.phone LIKE %s',
                );
                $token_params = array($like, $like, $like, $like, $like, $like);
                // Only treat a token as phone digits when it consists entirely of
                // phone punctuation and digits. Extracting digits from a mixed
                // alphanumeric term (e.g. "no-match-phase9") makes the trailing
                // 9 match unrelated customers' phone numbers.
                $digits = preg_replace('/\\D+/u', '', $token);
                $is_phone_token = preg_match('/^[0-9\\s+().-]+$/u', $token) === 1;
                if ($digits !== '' && $is_phone_token) {
                    $alternatives[] = $phone_expr . ' LIKE %s';
                    $token_params[] = '%' . $wpdb->esc_like($digits) . '%';
                }
                $token_clauses[] = '(' . implode(' OR ', $alternatives) . ')';
                $match_params = array_merge($match_params, $token_params);
            }
            if ($token_clauses) { $match_clauses[] = '(' . implode(' AND ', $token_clauses) . ')'; }
            if (!$match_clauses) { return array(); }
            $sql = 'SELECT DISTINCT o.id FROM ' . $orders_table . ' o LEFT JOIN ' . $addresses_table .
                " a ON a.order_id = o.id AND a.address_type = %s WHERE o.type = %s AND o.status NOT IN ('trash', 'auto-draft') AND (" .
                implode(' OR ', $match_clauses) . ')';
            $params = array_merge(array('billing', 'shop_order'), $match_params);
            // Keyset batches avoid a fixed match ceiling and offset drift when newer orders arrive.
            $found = array(); $before_id = null; $batch_size = 500;
            do {
                $page_sql = $sql; $page_params = $params;
                if ($before_id !== null) { $page_sql .= ' AND o.id < %d'; $page_params[] = $before_id; }
                $page_sql .= ' ORDER BY o.id DESC LIMIT %d'; $page_params[] = $batch_size;
                $wpdb->last_error = '';
                $rows = $wpdb->get_col($wpdb->prepare($page_sql, $page_params));
                if (!empty($wpdb->last_error)) {
                    return new WP_Error('wsm_order_search_failed', 'جستجوی سفارش در پایگاه‌داده انجام نشد.', array('status' => 500));
                }
                $ids = array_values(array_filter(array_map('absint', (array) $rows)));
                foreach ($ids as $id) { $found[$id] = $id; }
                if (!$ids || count($rows) < $batch_size) { break; }
                $next_before = min($ids);
                if ($before_id !== null && $next_before >= $before_id) {
                    return new WP_Error('wsm_order_search_failed', 'صفحه‌بندی جستجوی سفارش پیش نرفت؛ نتیجهٔ ناقص نمایش داده نشد.', array('status' => 500));
                }
                $before_id = $next_before;
            } while (true);
            return array_values($found);
        }

        $found = array();
        $needle = function_exists('mb_strtolower') ? mb_strtolower($clean, 'UTF-8') : strtolower($clean);
        $needle = self::latinize_digits($needle);
        $needle_digits = preg_replace('/\\D+/u', '', self::latinize_digits($clean));
        $is_phone_search = preg_match('/^[0-9\\s+().-]+$/u', self::latinize_digits($clean)) === 1;
        // Scan bounded pages rather than silently dropping every order older than a fixed cutoff.
        $page = 1; $max_pages = null;
        do {
            $wpdb->last_error = '';
            try {
                $result = wc_get_orders(array('type'=>'shop_order','limit'=>200,'page'=>$page,'paginate'=>true,'return'=>'objects','orderby'=>'ID','order'=>'ASC'));
            } catch (Throwable $error) {
                return new WP_Error('wsm_order_search_failed', 'جستجوی سفارش در پایگاه‌داده انجام نشد.', array('status'=>500));
            }
            if (is_wp_error($result)) { return $result; }
            if (!empty($wpdb->last_error) || !is_object($result) || !isset($result->orders, $result->max_num_pages)) {
                return new WP_Error('wsm_order_search_failed', 'دریافت صفحهٔ جستجوی سفارش تأیید نشد؛ نتیجهٔ ناقص نمایش داده نشد.', array('status'=>500));
            }
            if ($max_pages === null) { $max_pages = max(0, (int)$result->max_num_pages); }
            $orders = (array)$result->orders;
            if (!$orders && $page <= $max_pages) {
                return new WP_Error('wsm_order_search_failed', 'صفحهٔ جستجوی سفارش ناقص دریافت شد؛ دوباره تلاش کنید.', array('status'=>500));
            }
            foreach ($orders as $order) {
                if (!$order instanceof WC_Order || $order->get_meta('_wsm_invoice')) { continue; }
                $haystack = array($order->get_order_number(), $order->get_billing_first_name(), $order->get_billing_last_name(),
                    $order->get_billing_email(), $order->get_billing_phone(), $order->get_customer_note(),
                    trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()));
                $matched = false;
                foreach ($haystack as $value) {
                    $value = self::latinize_digits((string)$value);
                    $value_lower = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
                    if ($needle !== '' && strpos($value_lower, $needle) !== false) { $matched = true; break; }
                }
                // Never extract a trailing digit from a mixed name/code and match unrelated phones.
                if (!$matched && $is_phone_search && $needle_digits !== '' && strpos(preg_replace('/\\D+/u', '', self::latinize_digits($order->get_billing_phone())), $needle_digits) !== false) {
                    $matched = true;
                }
                if ($matched) { $found[(int)$order->get_id()] = (int)$order->get_id(); }
            }
            $page++;
        } while ($page <= $max_pages);
        return array_values($found);
    }

    /**
     * فهرست سفارش‌ها (با تاریخ شمسی در ورودی رابط؛ خروجی تاریخ نیز شمسی است)
     */
    public static function list($args = array()) {
        $page     = max(1, (int) (isset($args['page']) ? $args['page'] : 1));
        $per_page = max(1, min(50, (int) (isset($args['per_page']) ? $args['per_page'] : 20)));
        $site_scope = isset($args['scope']) && is_string($args['scope']) && $args['scope'] === 'site_dashboard';
        $query = array(
            'type'       => 'shop_order',
            'limit'      => $per_page,
            'page'       => $page,
            'paginate'   => true,
            'orderby'    => 'date',
            'order'      => 'DESC',
        );
        if ($site_scope) { $query['order'] = 'ASC'; $query['orderby'] = 'date ID'; }
        $statuses = array_column(self::statuses(), 'key');
        if (isset($args['status']) && $args['status'] !== '') {
            if (!is_string($args['status']) || !in_array($args['status'], $statuses, true)) {
                return new WP_Error('wsm_bad_order_status_filter', 'وضعیت فیلتر سفارش معتبر نیست.', array('status'=>400));
            }
            $query['status'] = $args['status'];
        }
        // Use WooCommerce's supported order-query filters (HPOS-compatible).
        if (isset($args['billing_phone']) && is_scalar($args['billing_phone'])) {
            $phone = WSM_Util::clean_text((string) $args['billing_phone'], 40);
            if ($phone !== '') { $query['billing_phone'] = $phone; }
        }
        if (isset($args['billing_email']) && is_scalar($args['billing_email'])) {
            $email = sanitize_email((string) $args['billing_email']);
            if ($email !== '') { $query['billing_email'] = $email; }
        }
        if (isset($args['customer_id']) && is_scalar($args['customer_id'])) {
            $customer_id = absint($args['customer_id']);
            if ($customer_id > 0) { $query['customer_id'] = $customer_id; }
        }
        if (isset($args['search']) && is_scalar($args['search'])) {
            $search = WSM_Util::clean_text((string) $args['search'], 100);
            if ($search !== '') {
                $search_ids = self::search_order_ids($search);
                if (is_wp_error($search_ids)) { return $search_ids; }
                if (!$search_ids) { return array('items'=>array(),'total'=>0,'total_pages'=>0,'page'=>$page); }
                // WC_Order_Query ignores `include` under HPOS; post__in is honored by both data stores.
                $query['post__in'] = $search_ids;
            }
        }
        if (isset($args['payment_method']) && is_scalar($args['payment_method'])) {
            $payment_method = sanitize_key((string) $args['payment_method']);
            if ($payment_method !== '' && strlen($payment_method) <= 64) { $query['payment_method'] = $payment_method; }
        }
        $date_from = self::normalize_filter_date(isset($args['date_from']) ? $args['date_from'] : '');
        if (is_wp_error($date_from)) {
            return $date_from;
        }
        $date_to = self::normalize_filter_date(isset($args['date_to']) ? $args['date_to'] : '');
        if (is_wp_error($date_to)) {
            return $date_to;
        }
        if ($date_from !== '' && $date_to !== '' && $date_from > $date_to) {
            return new WP_Error('wsm_bad_order_date_range', 'تاریخ شروع نباید بعد از تاریخ پایان باشد.', array('status' => 400));
        }
        if ($date_from !== '' && $date_to !== '') {
            $query['date_created'] = $date_from . '...' . $date_to;
        } elseif ($date_from !== '') {
            $query['date_created'] = '>=' . $date_from;
        } elseif ($date_to !== '') {
            $query['date_created'] = '<=' . $date_to;
        }
        // Cache read-only order pages briefly across requests; Woo write hooks rotate the epoch.
        $cache_epoch = get_transient('wsm_orders_list_epoch_v1');
        if (!is_string($cache_epoch) || $cache_epoch === '') {
            $cache_epoch = wp_generate_uuid4();
            set_transient('wsm_orders_list_epoch_v1', $cache_epoch, 900);
        }
        $cache_key = 'wsm_orders_list_v4_' . md5($cache_epoch . '|' . ($site_scope ? 'site-dashboard' : 'normal') . '|' . wp_json_encode($query));
        $cached = wp_cache_get($cache_key, 'wsm');
        if (!is_array($cached)) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                wp_cache_set($cache_key, $cached, 'wsm', 900);
            }
        }
        if (is_array($cached)) {
            return $cached;
        }
        // Apply the same eligibility predicate BEFORE pagination and totals. Meta values
        // and wallet classification have legacy representations, so a NOT EXISTS-only
        // query is not equivalent to the existing Woo CRUD predicate.
        $scan_query = $query;
        $scan_query['page'] = 1; $scan_query['limit'] = 200;
        $scan_page = 1; $scan_pages = null; $total = 0; $items = array();
        $start_index = ($page - 1) * $per_page;
        do {
            global $wpdb;
            $wpdb->last_error = '';
            try { $result = wc_get_orders($scan_query); }
            catch (Throwable $error) {
                return new WP_Error('wsm_order_list_failed', 'خواندن فهرست سفارش انجام نشد.', array('status'=>500));
            }
            if (is_wp_error($result)) { return $result; }
            if (!empty($wpdb->last_error) || !is_object($result) || !isset($result->orders, $result->max_num_pages)) {
                return new WP_Error('wsm_order_list_failed', 'خواندن فهرست سفارش کامل نشد؛ نتیجهٔ ناقص نمایش داده نشد.', array('status'=>500));
            }
            if ($scan_pages === null) { $scan_pages = max(0, (int)$result->max_num_pages); }
            $order_items = (array)$result->orders;
            if (!$order_items && $scan_page <= $scan_pages) {
                return new WP_Error('wsm_order_list_failed', 'صفحهٔ سفارش ناقص دریافت شد؛ دوباره تلاش کنید.', array('status'=>500));
            }
            foreach ($order_items as $o) {
                if (!$o instanceof WC_Order || $o->get_meta('_wsm_invoice') || ($site_scope && !self::is_site_dashboard_order($o))) { continue; }
                if ($total >= $start_index && count($items) < $per_page) {
                    $formatted = self::format($o);
                    if (is_wp_error($formatted)) { return $formatted; }
                    $items[] = $formatted;
                }
                $total++;
            }
            $scan_page++; $scan_query['page'] = $scan_page;
        } while ($scan_page <= $scan_pages);
        $total_pages = (int)ceil($total / $per_page);
        $response = array(
            'items'       => $items,
            'total'       => $total,
            'total_pages' => $total_pages,
            'page'        => $page,
        );
        wp_cache_set($cache_key, $response, 'wsm', 900);
        set_transient($cache_key, $response, 900);
        return $response;
    }

    public static function get($id) {
        $o = wc_get_order((int) $id);
        if (!$o || $o->get_meta('_wsm_invoice')) {
            return new WP_Error('wsm_not_found', 'سفارش پیدا نشد.', array('status' => 404));
        }
        return self::format($o);
    }

    private static function apply_billing(WC_Order $o, $data) {
        if (isset($data['billing']) && is_array($data['billing'])) {
            foreach (self::BILLING_FIELDS as $f) {
                if (array_key_exists($f, $data['billing']) && is_scalar($data['billing'][$f])) {
                    $method = 'set_billing_' . $f;
                    $o->$method(sanitize_text_field((string) $data['billing'][$f]));
                }
            }
        }
        if (isset($data['shipping']) && is_array($data['shipping'])) {
            foreach (array('first_name', 'last_name', 'address_1', 'address_2', 'city', 'postcode') as $f) {
                if (array_key_exists($f, $data['shipping']) && is_scalar($data['shipping'][$f])) {
                    $method = 'set_shipping_' . $f;
                    $o->$method(sanitize_text_field((string) $data['shipping'][$f]));
                }
            }
        }
        if (isset($data['customer_note']) && is_scalar($data['customer_note'])) {
            $o->set_customer_note(sanitize_textarea_field((string) $data['customer_note']));
        }
    }

    /**
     * جایگزینی اقلام سفارش با لیست جدید: [{product_id, qty, price?}]
     * @return true|WP_Error
     */
    public static function set_items(WC_Order $o, $items, $pos_sale = false) {
        if (!is_array($items)) {
            return new WP_Error('wsm_items_invalid', 'فهرست اقلام نامعتبر است.', array('status' => 400));
        }
        if (count($items) > 500) {
            return new WP_Error('wsm_items_limit', 'هر سفارش حداکثر می‌تواند ۵۰۰ قلم داشته باشد.', array('status' => 400));
        }
        $prepared = array();
        $pos_stock_requested = array();
        $allow_zero_stock = $pos_sale && !empty(WSM_Util::runtime_settings()['pos_allow_zero_stock_sale']);
        foreach ($items as $it) {
            if (!is_array($it)) {
                return new WP_Error('wsm_items_invalid', 'یکی از اقلام سفارش نامعتبر است.', array('status' => 400));
            }
            $pid_raw = isset($it['product_id']) ? $it['product_id'] : 0;
            if (!is_scalar($pid_raw)) {
                return new WP_Error('wsm_items_invalid', 'شناسهٔ کالا نامعتبر است.', array('status' => 400));
            }
            $pid = (int) $pid_raw;
            $qty_raw = isset($it['qty']) ? $it['qty'] : 1;
            $qty = is_scalar($qty_raw) && filter_var((string) $qty_raw, FILTER_VALIDATE_INT) !== false ? (int) $qty_raw : 0;
            if ($qty < 1 || $qty > 100000) {
                return new WP_Error('wsm_items_invalid', 'تعداد هر قلم باید بین ۱ تا ۱۰۰٬۰۰۰ باشد.', array('status' => 400));
            }
            $p = wc_get_product($pid);
            if (!$p) {
                return new WP_Error('wsm_product_missing', 'محصول #' . $pid . ' پیدا نشد.', array('status' => 400));
            }
            if ($pos_sale) {
                $channel = WSM_Products::sales_channel($p);
                if (in_array($channel, array('online', 'athlete_portal_only'), true)) {
                    return new WP_Error('wsm_pos_online_only', 'این کالا برای فروش حضوری فعال نیست.', array('status' => 409));
                }
                if ($p->get_status() !== 'publish') {
                    return new WP_Error('wsm_pos_product_unpublished', 'فقط کالاهای منتشرشده در فروش حضوری قابل ثبت هستند.', array('status' => 409));
                }
                if (!$allow_zero_stock && $p->get_stock_status() === 'outofstock' && (!method_exists($p, 'backorders_allowed') || !$p->backorders_allowed())) {
                    return new WP_Error('wsm_pos_out_of_stock', 'کالای ناموجود در فروش حضوری قابل ثبت نیست.', array('status' => 409));
                }
                $stock_id = method_exists($p, 'get_stock_managed_by_id') ? (int) $p->get_stock_managed_by_id() : (int) $p->get_id();
                $stock_product = wc_get_product($stock_id);
                if (!$allow_zero_stock && $stock_product && $stock_product->get_manage_stock() && !$stock_product->backorders_allowed()) {
                    $available = $stock_product->get_stock_quantity();
                    $pos_stock_requested[$stock_id] = (isset($pos_stock_requested[$stock_id]) ? $pos_stock_requested[$stock_id] : 0) + $qty;
                    if ($available !== null && (float) $available < (float) $pos_stock_requested[$stock_id]) {
                        return new WP_Error('wsm_pos_stock_shortage', 'موجودی برای تعداد درخواستی کافی نیست؛ موجودی فعلی: ' . max(0, (int) $available), array('status' => 409));
                    }
                }
            }
            $price = null;
            if (array_key_exists('price', $it) && $it['price'] !== '') {
                if (!is_scalar($it['price'])) {
                    return new WP_Error('wsm_price_invalid', 'قیمت قلم نامعتبر است.', array('status' => 400));
                }
                $raw_price = trim((string) $it['price']);
                $raw_price = str_replace(array('٫', '٬'), array('.', ''), strtr($raw_price, array(
                    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                    '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                    '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                )));
                $price = wc_format_decimal($raw_price);
                if (!is_numeric($price) || !is_finite((float) $price) || (float) $price < 0 || (float) $price > 1000000000000) {
                    return new WP_Error('wsm_price_invalid', 'قیمت قلم باید عددی و نامنفی باشد.', array('status' => 400));
                }
                $price = (float) $price;
            }
            $prepared[] = array($p, $qty, $price);
        }
        foreach (array_keys($o->get_items()) as $item_id) {
            $o->remove_item($item_id);
        }
        foreach ($prepared as $row) {
            list($p, $qty, $price) = $row;
            $item_id = $price !== null
                ? $o->add_product($p, $qty, array('subtotal' => $price * $qty, 'total' => $price * $qty))
                : $o->add_product($p, $qty);
            if (is_wp_error($item_id) || !$item_id) {
                return new WP_Error('wsm_order_item_add_failed', 'ذخیرهٔ یکی از اقلام سفارش انجام نشد.', array('status' => 500));
            }
        }
        return true;
    }

    public static function update($id, $data) {
        if (!is_array($data)) {
            return new WP_Error('wsm_order_data_invalid', 'اطلاعات سفارش نامعتبر است.', array('status' => 400));
        }
        if (array_key_exists('status', $data) && !is_scalar($data['status'])) {
            return new WP_Error('wsm_bad_status', 'وضعیت سفارش نامعتبر است.', array('status' => 400));
        }
        $o = wc_get_order((int) $id);
        if (!$o || $o->get_meta('_wsm_invoice')) {
            return new WP_Error('wsm_not_found', 'سفارش پیدا نشد.', array('status' => 404));
        }
        if (isset($data['status']) && self::clean_status($data['status']) === 'refunded' && $o->get_status() !== 'refunded') {
            return new WP_Error('wsm_refund_status_requires_workflow', 'وضعیت «بازپرداخت‌شده» فقط پس از ثبت بازپرداخت دارای تأیید مدیر مجاز است؛ از عملیات بازپرداخت استفاده کنید.', array('status' => 409));
        }
        if ($o->get_meta('_wsm_credit_sale') && isset($data['items'])) {
            return new WP_Error('wsm_credit_order_locked', 'اقلام فروش اعتباری را پس از ثبت نمی‌توان از ویرایش سفارش تغییر داد؛ برای برگشت کالا از مسیر لغو/بازپرداخت استفاده کنید.', array('status' => 409));
        }
        $paid_statuses = array('processing', 'completed', 'refunded', 'partially-refunded');
        $requested_status = isset($data['status']) ? self::clean_status($data['status']) : '';
        $stock_reduced = function_exists('wc_string_to_bool')
            ? wc_string_to_bool((string) $o->get_meta('_order_stock_reduced', true))
            : in_array((string) $o->get_meta('_order_stock_reduced', true), array('1', 'yes', 'true'), true);
        if (isset($data['items']) && (
            (method_exists($o, 'is_paid') && $o->is_paid()) ||
            in_array($o->get_status(), $paid_statuses, true) ||
            in_array($requested_status, $paid_statuses, true) ||
            $stock_reduced || $o->get_meta('_wsm_manual_sale') ||
            $o->get_meta('_wsm_club_pos') || $o->get_meta('_wsm_club_pos_debt') ||
            $o->get_meta('_wsm_credit_sale') || $o->get_meta('_wsm_wallet_credited')
        )) {
            return new WP_Error('wsm_order_items_financially_locked', 'اقلام سفارش دارای اثر مالی یا موجودی ثبت‌شده قابل تغییر نیستند؛ از مسیر اصلاح/ابطال مالی استفاده کنید.', array('status' => 409));
        }
        if ($o->get_meta('_wsm_credit_sale') && isset($data['status'])
            && self::clean_status($data['status']) !== $o->get_status()
            && !WSM_Devices::device_can(WSM_Permissions::current_device(), 'customers.account.manage')) {
            return new WP_Error('wsm_device_permission_denied', 'تغییر وضعیت فروش اعتباری به مجوز customers.account.manage نیاز دارد.', array('status' => 403));
        }
        $before = array('status' => $o->get_status(), 'total' => $o->get_total(), 'items' => count($o->get_items()));

        self::apply_billing($o, $data);
        if (isset($data['custom_fields']) && is_array($data['custom_fields'])) {
            WSM_Util::save_custom_field_values($o, 'orders', $data['custom_fields']);
        }
        if (isset($data['items'])) {
            $ok = self::set_items($o, $data['items']);
            if (is_wp_error($ok)) {
                return $ok;
            }
        }
        if (!empty($data['status'])) {
            $next_status = self::clean_status($data['status']);
            if (!in_array($next_status, array_column(self::statuses(), 'key'), true)) {
                return new WP_Error('wsm_bad_status', 'وضعیت سفارش نامعتبر است.', array('status' => 400));
            }
            $o->set_status($next_status);
        }
        $o->calculate_totals();
        $saved_order_id = $o->save();
        if (!$saved_order_id) {
            return new WP_Error('wsm_order_update_failed', 'ذخیرهٔ تغییرات سفارش تأیید نشد.', array('status' => 500));
        }
        $persisted_order = wc_get_order((int) $saved_order_id);
        if (!$persisted_order || (isset($data['status']) && self::clean_status($persisted_order->get_status()) !== self::clean_status($data['status']))) {
            return new WP_Error('wsm_order_update_failed', 'بازخوانی سفارش، تغییرات ذخیره‌شده را تأیید نکرد.', array('status' => 500));
        }
        $o = $persisted_order;

        WSM_Activity_Log::log('update', 'order', $o->get_id(), '#' . $o->get_order_number(), $before,
            array('status' => $o->get_status(), 'total' => $o->get_total(), 'items' => count($o->get_items())), 'success');
        $invoice_error = '';
        $after_update_order = wc_get_order($o->get_id());
        if (!empty($data['status']) && $after_update_order && $after_update_order->get_status() !== $before['status'] && !absint($after_update_order->get_meta('_wsm_linked_invoice_id')) && WSM_Devices::device_can(WSM_Permissions::current_device(), 'invoices.create')) {
            $invoice = WSM_Invoices::create_from_order($o->get_id());
            if (is_wp_error($invoice)) {
                $invoice_error = $invoice->get_error_message();
            }
        }
        $response = self::format(wc_get_order($o->get_id()));
        if ($invoice_error !== '') {
            $response['invoice_error'] = $invoice_error;
        }
        return $response;
    }

    private static function clean_status($status) {
        if (!is_scalar($status)) {
            return '';
        }
        $status = sanitize_key((string) $status);
        return strpos($status, 'wc-') === 0 ? substr($status, 3) : $status;
    }

    public static function set_status($id, $status, $note = '') {
        $o = wc_get_order((int) $id);
        if (!$o || $o->get_meta('_wsm_invoice')) {
            return new WP_Error('wsm_not_found', 'سفارش پیدا نشد.', array('status' => 404));
        }
        $status = self::clean_status($status);
        if (!in_array($status, array_column(self::statuses(), 'key'), true)) {
            return new WP_Error('wsm_bad_status', 'وضعیت نامعتبر است.', array('status' => 400));
        }
        $before = $o->get_status();
        if ($status === 'refunded' && $before !== 'refunded') {
            return new WP_Error('wsm_refund_status_requires_workflow', 'وضعیت «بازپرداخت‌شده» فقط پس از ثبت بازپرداخت دارای تأیید مدیر مجاز است؛ از عملیات بازپرداخت استفاده کنید.', array('status' => 409));
        }
        if ($o->get_meta('_wsm_credit_sale') && $before !== $status
            && !WSM_Devices::device_can(WSM_Permissions::current_device(), 'customers.account.manage')) {
            return new WP_Error('wsm_device_permission_denied', 'تغییر وضعیت فروش اعتباری به مجوز customers.account.manage نیاز دارد.', array('status' => 403));
        }
        $clean_note = is_scalar($note) ? (sanitize_text_field((string) $note) ?: '') : '';
        if ($before === $status && $clean_note === '') {
            $unchanged = self::format($o);
            $unchanged['unchanged'] = true;
            return $unchanged;
        }
        $o->update_status($status, $clean_note);
        $after_status_order = wc_get_order($o->get_id());
        if (!$after_status_order || self::clean_status($after_status_order->get_status()) !== (string) $status) {
            return new WP_Error('wsm_order_status_update_failed', 'ذخیرهٔ وضعیت سفارش تأیید نشد.', array('status' => 500));
        }
        if ($before !== $status) {
            WSM_Activity_Log::log('update', 'order', $o->get_id(), '#' . $o->get_order_number(), $before, $status, 'success');
        }

        $invoice_error = ''; 
        if ($before !== $status && $after_status_order && !absint($after_status_order->get_meta('_wsm_linked_invoice_id'))
            && WSM_Devices::device_can(WSM_Permissions::current_device(), 'invoices.create')) {
            $invoice = WSM_Invoices::create_from_order($o->get_id());
            if (is_wp_error($invoice)) {
                $invoice_error = $invoice->get_error_message();
            }
        }
        $updated = wc_get_order($o->get_id());
        $response = self::format($updated);
        if ($invoice_error !== '') {
            $response['invoice_error'] = $invoice_error;
        }
        return $response;
    }

    public static function delete($id) {
        $o = wc_get_order((int) $id);
        if (!$o || $o->get_meta('_wsm_invoice')) {
            return new WP_Error('wsm_not_found', 'سفارش پیدا نشد.', array('status' => 404));
        }
        if ($o->get_meta('_wsm_credit_sale')) {
            return new WP_Error('wsm_credit_order_delete_blocked', 'سفارش اعتباری حذف دائمی نمی‌شود تا سابقهٔ بدهی/وصول حفظ شود؛ وضعیت آن را لغو کنید.', array('status' => 409));
        }
        $paid_status = in_array($o->get_status(), array('processing', 'completed', 'refunded', 'partially-refunded'), true);
        if ($o->get_meta('_wsm_club_pos') || $o->get_meta('_wsm_club_pos_debt') || $paid_status || (method_exists($o, 'is_paid') && $o->is_paid())) {
            return new WP_Error('wsm_financial_order_delete_blocked', 'حذف فیزیکی فروش ثبت‌شده ممنوع است؛ از ابطال/اصلاح یا بازپرداخت ثبت‌شده استفاده کنید.', array('status' => 409));
        }
        $name = '#' . $o->get_order_number();
        $deleted = $o->delete(true);
        if (!$deleted || wc_get_order((int) $id)) {
            return new WP_Error('wsm_order_delete_failed', 'حذف سفارش تأیید نشد.', array('status' => 500));
        }
        WSM_Activity_Log::log('delete', 'order', (int) $id, $name, 'exists', 'deleted', 'success');
        return array('deleted' => true, 'id' => (int) $id);
    }

    public static function refund($id, $amount, $reason = '') {
        if (!is_scalar($amount) || !is_numeric((string) $amount) || !is_finite((float) $amount) || (float) $amount <= 0) {
            return new WP_Error('wsm_refund_amount', 'مبلغ بازپرداخت نامعتبر است.', array('status' => 400));
        }
        $o = wc_get_order((int) $id);
        if (!$o || $o->get_meta('_wsm_invoice')) {
            return new WP_Error('wsm_not_found', 'سفارش پیدا نشد.', array('status' => 404));
        }
        if ($o->get_meta('_wsm_credit_sale')) {
            return new WP_Error('wsm_credit_refund_blocked', 'بازپرداخت فروش اعتباری باید با عملیات حساب مشتری هماهنگ شود؛ ابتدا گردش حساب را بررسی کنید.', array('status' => 409));
        }
        $amount = (float) wc_format_decimal($amount);
        if ($amount <= 0 || $amount > (float) $o->get_remaining_refund_amount()) {
            return new WP_Error('wsm_refund_amount', 'مبلغ بازپرداخت نامعتبر است.', array('status' => 400));
        }
        $refund = wc_create_refund(array(
            'amount'         => $amount,
            'reason'         => WSM_Util::clean_text($reason, 200),
            'order_id'       => $o->get_id(),
            'refund_payment' => false,
        ));
        if (is_wp_error($refund) || !$refund) {
            return new WP_Error('wsm_refund_failed', 'بازپرداخت انجام نشد.', array('status' => 500));
        }
        WSM_Activity_Log::log('refund', 'order', $o->get_id(), '#' . $o->get_order_number(), '', $amount, 'success');
        return self::format(wc_get_order($o->get_id()));
    }

    /**
     * Canonicalize associative payload keys while preserving list order for stable idempotency hashes.
     */
    private static function normalize_manual_sale_payload($value) {
        if (!is_array($value)) { return $value; }
        $keys = array_keys($value);
        if ($keys === array_keys($keys)) {
            $normalized = array();
            foreach ($value as $item) { $normalized[] = self::normalize_manual_sale_payload($item); }
            return $normalized;
        }
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) { $value[$key] = self::normalize_manual_sale_payload($item); }
        return $value;
    }

    private static function manual_sale_request_hash($data) {
        $payload = $data;
        unset($payload['sale_uuid']);
        $canonical = array(
            'user_id' => (int) get_current_user_id(),
            'device_id' => class_exists('WSM_Permissions') ? (int) WSM_Permissions::current_device_id() : 0,
            'payload' => self::normalize_manual_sale_payload($payload),
        );
        $json = function_exists('wp_json_encode')
            ? wp_json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return new WP_Error('wsm_sale_payload_invalid', 'ساخت اثرانگشت امن درخواست فروش ممکن نشد.', array('status' => 400));
        }
        return hash('sha256', $json);
    }

    private static function find_manual_sale_by_uuid($sale_uuid) {
        global $wpdb;
        $hpos_class = 'Automattic\\WooCommerce\\Utilities\\OrderUtil';
        $hpos = class_exists($hpos_class) && $hpos_class::custom_orders_table_usage_is_enabled();
        // CPT WC_Order_Query ignores arbitrary meta_query. Resolve this durable
        // identity in the authoritative store, then load orders with Woo CRUD.
        // Include trashed/unfinished orders: neither makes a financial UUID reusable.
        $orders_table = $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts;
        $meta_table = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
        $orders_table = '`' . str_replace('`', '``', $orders_table) . '`';
        $meta_table = '`' . str_replace('`', '``', $meta_table) . '`';
        $id_column = $hpos ? 'id' : 'ID';
        $type_column = $hpos ? 'type' : 'post_type';
        $meta_fk = $hpos ? 'order_id' : 'post_id';
        $wpdb->last_error = '';
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT o.{$id_column} FROM {$orders_table} o INNER JOIN {$meta_table} m ON m.{$meta_fk}=o.{$id_column} WHERE o.{$type_column}=%s AND m.meta_key=%s AND m.meta_value=%s ORDER BY o.{$id_column} ASC LIMIT 2",
            'shop_order', '_wsm_manual_sale_uuid', (string)$sale_uuid
        ));
        if (!empty($wpdb->last_error) || !is_array($ids)) {
            return new WP_Error('wsm_sale_idempotency_lookup_failed', 'بررسی شناسهٔ قبلی فروش کامل نشد؛ ثبت جدید متوقف شد.', array('status'=>503));
        }
        if (count($ids) > 1) {
            return new WP_Error('wsm_sale_idempotency_ambiguous', 'برای این شناسهٔ فروش بیش از یک سفارش پیدا شد؛ ثبت جدید متوقف شد.', array('status'=>409));
        }
        if (!$ids) { return null; }
        try { $order = wc_get_order(absint($ids[0])); }
        catch (Throwable $error) { $order = false; }
        if (!$order instanceof WC_Order || !$order->get_meta('_wsm_manual_sale')
            || (string)$order->get_meta('_wsm_manual_sale_uuid') !== (string)$sale_uuid) {
            return new WP_Error('wsm_sale_idempotency_lookup_failed', 'شناسهٔ قبلی فروش وجود دارد اما اطلاعات سفارش قابل تأیید نیست؛ ثبت دوباره متوقف شد.', array('status'=>503));
        }
        return $order;
    }

    private static function replay_manual_sale(WC_Order $order, $request_hash) {
        if ((string) $order->get_meta('_wsm_manual_sale_state') !== 'complete') {
            return new WP_Error('wsm_sale_in_progress', 'این فروش قبلاً آغاز شده اما نتیجهٔ نهایی آن هنوز تأیید نشده است؛ از ثبت دوباره خودداری شد.', array('status' => 409));
        }
        $saved_hash = (string) $order->get_meta('_wsm_manual_sale_request_hash');
        if ($saved_hash === '' || !hash_equals($saved_hash, (string) $request_hash)) {
            return new WP_Error('wsm_sale_uuid_conflict', 'این شناسه قبلاً برای درخواست فروش دیگری استفاده شده است؛ برای فروش تازه شناسهٔ جدید بسازید.', array('status' => 409));
        }
        return self::format($order);
    }

    /** Invalidate only the option caches affected by our conditional SQL writes. */
    private static function clear_manual_sale_claim_cache($claim_key) {
        wp_cache_delete($claim_key, 'options');
        wp_cache_delete('notoptions', 'options');
        // Current leases are non-autoloaded. Also clear legacy autoloaded copies.
        wp_cache_delete('alloptions', 'options');
    }

    private static function acquire_manual_sale_claim($claim_key, $token) {
        global $wpdb;
        $lease = array('token'=>(string)$token, 'expires'=>time()+1800);
        $wpdb->last_error = '';
        if (add_option($claim_key, $lease, '', 'no')) { return true; }
        if (!empty($wpdb->last_error)) {
            return new WP_Error('wsm_sale_lock_failed', 'بررسی قفل ثبت فروش انجام نشد؛ ثبت جدید متوقف شد.', array('status'=>503));
        }
        $table = '`' . str_replace('`', '``', $wpdb->options) . '`';
        // Database state, not a possibly stale persistent option cache, owns the lease.
        $wpdb->last_error = '';
        $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$table} WHERE option_name=%s", $claim_key));
        if (!empty($wpdb->last_error)) {
            return new WP_Error('wsm_sale_lock_failed', 'خواندن قفل ثبت فروش انجام نشد.', array('status'=>503));
        }
        if ($raw === null) { self::clear_manual_sale_claim_cache($claim_key); return false; }
        $current = maybe_unserialize($raw);
        if (!is_array($current) || !isset($current['token'], $current['expires'])
            || !is_string($current['token']) || $current['token'] === '' || !is_int($current['expires'])) {
            return new WP_Error('wsm_sale_lock_invalid', 'اطلاعات قفل قبلی فروش قابل تأیید نیست؛ ثبت جدید متوقف شد.', array('status'=>503));
        }
        if ($current['expires'] > time()) { return false; }
        // Compare-and-swap: another request may have replaced the expired owner
        // after our SELECT. Never delete/recreate a lease by option name alone.
        $wpdb->last_error = '';
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",
            maybe_serialize($lease), $claim_key, $raw
        ));
        self::clear_manual_sale_claim_cache($claim_key);
        if ($changed === false || !empty($wpdb->last_error)) {
            return new WP_Error('wsm_sale_lock_failed', 'تمدید امن قفل فروش انجام نشد؛ ثبت جدید متوقف شد.', array('status'=>503));
        }
        return $changed === 1;
    }

    private static function release_manual_sale_claim($claim_key, $token) {
        global $wpdb;
        $table = '`' . str_replace('`', '``', $wpdb->options) . '`';
        $wpdb->last_error = '';
        $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$table} WHERE option_name=%s", $claim_key));
        if (!empty($wpdb->last_error) || $raw === null) { return false; }
        $current = maybe_unserialize($raw);
        if (!is_array($current) || !isset($current['token']) || !is_string($current['token'])
            || !hash_equals($current['token'], (string)$token)) { return false; }
        // Exact-value deletion also protects against a takeover between SELECT and DELETE.
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE option_name=%s AND BINARY option_value=BINARY %s", $claim_key, $raw
        ));
        self::clear_manual_sale_claim_cache($claim_key);
        return $deleted === 1;
    }

    /**
     * Idempotent wrapper for store POS retries. The order meta is the durable record;
     * the option claim serializes concurrent requests without a schema migration.
     */
    public static function create_manual($data) {
        if (!is_array($data)) {
            return new WP_Error('wsm_order_data_invalid', 'اطلاعات فروش دستی نامعتبر است.', array('status' => 400));
        }
        if (!array_key_exists('sale_uuid', $data)) {
            return self::create_manual_order($data);
        }
        if (!is_scalar($data['sale_uuid'])) {
            return new WP_Error('wsm_sale_uuid_invalid', 'شناسهٔ تکرارناپذیر فروش معتبر نیست.', array('status' => 400));
        }
        $sale_uuid = strtolower(trim((string) $data['sale_uuid']));
        if ($sale_uuid === '') { return self::create_manual_order($data); }
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $sale_uuid)) {
            return new WP_Error('wsm_sale_uuid_invalid', 'شناسهٔ تکرارناپذیر فروش معتبر نیست.', array('status' => 400));
        }
        $request_hash = self::manual_sale_request_hash($data);
        if (is_wp_error($request_hash)) { return $request_hash; }

        $existing = self::find_manual_sale_by_uuid($sale_uuid);
        if (is_wp_error($existing)) { return $existing; }
        if ($existing) { return self::replay_manual_sale($existing, $request_hash); }

        try {
            $token = bin2hex(random_bytes(16));
        } catch (Exception $exception) {
            return new WP_Error('wsm_sale_lock_random_failed', 'ساخت قفل امن ثبت فروش انجام نشد.', array('status' => 500));
        }
        $claim_key = 'wsm_manual_sale_claim_' . md5($sale_uuid);
        $claim = self::acquire_manual_sale_claim($claim_key, $token);
        if (is_wp_error($claim)) { return $claim; }
        if (!$claim) {
            $existing = self::find_manual_sale_by_uuid($sale_uuid);
            if (is_wp_error($existing)) { return $existing; }
            if ($existing) { return self::replay_manual_sale($existing, $request_hash); }
            return new WP_Error('wsm_sale_in_progress', 'این فروش در حال ثبت است؛ چند لحظه بعد دوباره تلاش کنید.', array('status' => 409));
        }

        try {
            $existing = self::find_manual_sale_by_uuid($sale_uuid);
            if (is_wp_error($existing)) { return $existing; }
            if ($existing) { return self::replay_manual_sale($existing, $request_hash); }
            return self::create_manual_order($data, $sale_uuid, $request_hash);
        } finally {
            self::release_manual_sale_claim($claim_key, $token);
        }
    }

    /** Read the canonical datastore, never an object cache, before committing a sale. */
    private static function manual_sale_persisted(WC_Order $order, $state, $status) {
        global $wpdb;
        $id = (int) $order->get_id();
        $hpos_class = 'Automattic\\WooCommerce\\Utilities\\OrderUtil';
        $hpos = class_exists($hpos_class) && $hpos_class::custom_orders_table_usage_is_enabled();
        $wpdb->last_error = '';
        $row = $hpos
            ? $wpdb->get_row($wpdb->prepare("SELECT status,total_amount AS total FROM {$wpdb->prefix}wc_orders WHERE id=%d", $id), ARRAY_A)
            : $wpdb->get_row($wpdb->prepare("SELECT p.post_status AS status,m.meta_value AS total FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_order_total' WHERE p.ID=%d", $id), ARRAY_A);
        if ($wpdb->last_error || !$row || $row['status'] !== 'wc-' . $status
            || wc_format_decimal((string)$row['total'], wc_get_price_decimals()) !== wc_format_decimal((string)$order->get_total(), wc_get_price_decimals())) { return false; }
        $table = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
        $column = $hpos ? 'order_id' : 'post_id';
        $required = array('_wsm_manual_sale' => '1');
        if ((string)$order->get_meta('_wsm_manual_sale_uuid') !== '') {
            $required['_wsm_manual_sale_uuid'] = (string)$order->get_meta('_wsm_manual_sale_uuid');
            $required['_wsm_manual_sale_request_hash'] = (string)$order->get_meta('_wsm_manual_sale_request_hash');
            $required['_wsm_manual_sale_state'] = $state;
        }
        foreach ($required as $key => $value) {
            $values = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM `{$table}` WHERE {$column}=%d AND meta_key=%s", $id, $key));
            if ($wpdb->last_error || count($values) !== 1 || (string)$values[0] !== $value) { return false; }
        }
        $saved_items = $wpdb->get_col($wpdb->prepare("SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_id=%d AND order_item_type='line_item'", $id));
        $items = $order->get_items('line_item');
        if ($wpdb->last_error || count($saved_items) !== count($items)) { return false; }
        foreach ($items as $item) {
            if (!in_array((string)$item->get_id(), array_map('strval', $saved_items), true)) { return false; }
            foreach (array('_qty' => $item->get_quantity(), '_product_id' => $item->get_product_id(), '_variation_id' => $item->get_variation_id(), '_line_total' => $item->get_total()) as $key => $expected) {
                $values = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE order_item_id=%d AND meta_key=%s", $item->get_id(), $key));
                if ($wpdb->last_error || count($values) !== 1 || !is_numeric($values[0]) || (float)$values[0] !== (float)$expected) { return false; }
            }
        }
        return true;
    }

    /** SQL rollback does not roll back Woo/WordPress object caches. */
    private static function clear_manual_sale_runtime_cache(WC_Order $order) {
        $id = (int)$order->get_id();
        clean_post_cache($id);
        if (is_callable(array('WC_Order', 'generate_meta_cache_key'))) {
            wp_cache_delete(WC_Order::generate_meta_cache_key($id, 'orders'), 'orders');
        }
        $cache = 'Automattic\\WooCommerce\\Caches\\OrderCache';
        if (class_exists($cache) && function_exists('wc_get_container')) {
            wc_get_container()->get($cache)->remove($id);
        }
        $store = $order->get_data_store();
        if (method_exists($store->get_current_class_name(), 'clear_cached_data')) { $store->clear_cached_data(array($id)); }
        foreach ($order->get_items('line_item') as $item) {
            wp_cache_delete($item->get_id(), 'order_item_meta');
            $product = $item->get_product();
            if (!$product) { continue; }
            foreach (array_unique(array($product->get_id(), $product->get_stock_managed_by_id())) as $pid) {
                clean_post_cache($pid);
                wc_delete_product_transients($pid);
                if (class_exists('WC_Cache_Helper')) { WC_Cache_Helper::invalidate_cache_group('product_' . $pid); }
            }
        }
    }

    /**
     * ثبت فروش دستی برای مشتری حضوری
     */
    private static function create_manual_order($data, $sale_uuid = '', $request_hash = '') {
        global $wpdb;
        if (!is_array($data)) {
            return new WP_Error('wsm_order_data_invalid', 'اطلاعات فروش دستی نامعتبر است.', array('status' => 400));
        }
        $payment_type = isset($data['payment_type']) && is_scalar($data['payment_type']) ? sanitize_key((string) $data['payment_type']) : 'cash';
        $payment_types = array(
            'cash' => array('wsm_pos_cash', 'نقدی'),
            'card' => array('wsm_pos_card', 'کارتخوان'),
            'transfer' => array('wsm_pos_transfer', 'انتقال بانکی'),
            'credit' => array('wsm_store_account', 'حساب مشتری (نسیه)'),
        );
        if (!isset($payment_types[$payment_type])) {
            return new WP_Error('wsm_payment_method_invalid', 'روش پرداخت فروش حضوری نامعتبر است.', array('status' => 400));
        }

        $account = null;
        $account_id = 0;
        if ($payment_type === 'credit') {
            $account_id = isset($data['account_id']) && is_scalar($data['account_id']) ? absint($data['account_id']) : 0;
            if (!WSM_Devices::device_can(WSM_Permissions::current_device(), 'customers.account.manage')) {
                return new WP_Error('wsm_device_permission_denied', 'برای ثبت فروش نسیه، مجوز customers.account.manage لازم است.', array('status' => 403));
            }
            if (!$account_id) {
                return new WP_Error('wsm_credit_customer_required', 'برای فروش نسیه ابتدا حساب مشتری را انتخاب کنید.', array('status' => 400));
            }
            $account = WSM_Customers::account_identity($account_id);
            if (is_wp_error($account)) { return $account; }
        }

        // A nested START could commit a transaction owned by an extension.
        // Reject an existing scope before order creation or schema preparation.
        if ($wpdb->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED') === false) {
            return new WP_Error('wsm_manual_sale_outer_transaction', 'فروش مستقل داخل تراکنش عملیات دیگری اجرا نمی‌شود؛ مالک تراکنش باید مشخص باشد.', array('status'=>409));
        }
        // Persist an identity-only pending order before opening the coordinated scope.
        // Neither a paid status nor a completion marker may escape before stock/ledger.
        $o = wc_create_order(array('status' => 'pending'));
        if (is_wp_error($o)) {
            return $o;
        }
        if ($sale_uuid !== '') {
            $o->update_meta_data('_wsm_manual_sale', 1);
            $o->update_meta_data('_wsm_manual_sale_uuid', (string) $sale_uuid);
            $o->update_meta_data('_wsm_manual_sale_request_hash', (string) $request_hash);
            $o->update_meta_data('_wsm_manual_sale_state', 'processing');
            $o->save_meta_data();
            $claimed_order = wc_get_order($o->get_id());
            if (!$claimed_order || (string) $claimed_order->get_meta('_wsm_manual_sale_uuid') !== (string) $sale_uuid
                || (string) $claimed_order->get_meta('_wsm_manual_sale_request_hash') !== (string) $request_hash) {
                $o->delete(true);
                return new WP_Error('wsm_manual_sale_claim_persist_failed', 'ذخیرهٔ شناسهٔ تکرارناپذیر فروش انجام نشد؛ سفارش ثبت نشد.', array('status' => 500));
            }
            $o = $claimed_order;
        }
        self::apply_billing($o, $data);
        if ($account) {
            if (!$o->get_billing_first_name()) { $o->set_billing_first_name($account['name']); }
            if (!$o->get_billing_phone()) { $o->set_billing_phone($account['phone']); }
            if (!$o->get_billing_email() && $account['email']) { $o->set_billing_email($account['email']); }
            $o->update_meta_data('_wsm_store_customer_id', $account_id);
            $o->update_meta_data('_wsm_credit_sale', 1);
        }
        $o->set_payment_method($payment_types[$payment_type][0]);
        $o->set_payment_method_title($payment_types[$payment_type][1]);

        $ok = self::set_items($o, isset($data['items']) ? $data['items'] : array(), true);
        if (is_wp_error($ok)) {
            $o->delete(true);
            return $ok;
        }
        if (!count($o->get_items())) {
            $o->delete(true);
            return new WP_Error('wsm_items_empty', 'حداقل یک قلم کالا لازم است.', array('status' => 400));
        }
        $o->update_meta_data('_wsm_manual_sale', 1);
        if (isset($data['custom_fields']) && is_array($data['custom_fields'])) {
            WSM_Util::save_custom_field_values($o, 'orders', $data['custom_fields']);
        }
        $o->set_created_via('wp-store-manager');
        $o->calculate_totals();
        if ((float) $o->get_total() <= 0) {
            $o->delete(true);
            if ($payment_type === 'credit') {
                return new WP_Error('wsm_credit_amount_invalid', 'فروش نسیه باید مبلغی بزرگ‌تر از صفر داشته باشد.', array('status' => 400));
            }
            return new WP_Error('wsm_sale_amount_invalid', 'مبلغ فروش باید بزرگ‌تر از صفر باشد؛ فروش با مبلغ صفر ثبت نمی‌شود.', array('status' => 400));
        }
        $saved_order_id = $o->save();
        if (!$saved_order_id || !self::manual_sale_persisted($o, 'processing', 'pending')) {
            $o->delete(true);
            return new WP_Error('wsm_manual_sale_order_save_failed', 'ذخیرهٔ سفارش و اقلام فروش تأیید نشد؛ گردش مالی ثبت نشد.', array('status'=>500));
        }

        $discard_created_order = static function ($error) use ($o) {
            $details = is_wp_error($error) ? $error->get_error_data() : null;
            if (is_array($details) && !empty($details['outcome_unknown'])) {
                // A failed acknowledgement does not prove that COMMIT failed.
                // Never delete the durable UUID or compensate stock in this branch:
                // either action could orphan a committed ledger or duplicate a sale.
                return new WP_Error('wsm_manual_sale_outcome_unknown', 'نتیجهٔ ثبت فروش نامشخص است؛ سفارش و گردش مالی را پیش از هر تلاش تازه بررسی کنید. ثبت خودکار دوباره متوقف شد.', array(
                    'status' => 503, 'order_id' => (int) $o->get_id(),
                    'sale_uuid' => (string) $o->get_meta('_wsm_manual_sale_uuid'),
                    'outcome_unknown' => true, 'retryable' => false,
                    'cause' => (string) $error->get_error_code(),
                ));
            }
            if (function_exists('wc_increase_stock_levels')) {
                wc_increase_stock_levels((int) $o->get_id());
            }
            $o->delete(true);
            return $error;
        };

        if (!function_exists('wc_reduce_stock_levels') || !class_exists('WSM_POS_Stock_Guard')) {
            return $discard_created_order(new WP_Error('wsm_manual_sale_stock_service_unavailable', 'سرویس کاهش و تأیید موجودی در دسترس نیست؛ فروش ثبت نشد.', array('status'=>503)));
        }
        if (!class_exists('WSM_Club_Operations') || !is_callable(array('WSM_Club_Operations', 'ensure_financial_core')) || !is_callable(array('WSM_Club_Operations', 'add_finance'))) {
            return $discard_created_order(new WP_Error('wsm_finance_service_unavailable', 'سرویس دفتر مالی در دسترس نیست؛ فروش ثبت نشد.', array('status'=>503)));
        }
        // Schema/account preparation MUST precede BEGIN, including credit sales.
        $core = WSM_Club_Operations::ensure_financial_core(false);
        if (is_wp_error($core) || !$core) {
            return $discard_created_order(is_wp_error($core) ? $core : new WP_Error('wsm_finance_core_unavailable', 'دفتر مالی آماده نیست.', array('status'=>503)));
        }
        // Forced mode owns every manual sale, even virtual/unmanaged/backorder ones.
        $stock_guard_started = WSM_POS_Stock_Guard::begin($o, true);
        if (is_wp_error($stock_guard_started)) { return $discard_created_order($stock_guard_started); }
        if ($stock_guard_started !== true) {
            return $discard_created_order(new WP_Error('wsm_manual_sale_transaction_required', 'مالک تراکنش فروش تأیید نشد.', array('status'=>503)));
        }
        $transaction_open = true;
        $connection_id = (string)$wpdb->get_var('SELECT CONNECTION_ID()');
        $uncertain_sale = static function ($cause) use (&$o, &$transaction_open, $discard_created_order) {
            global $wpdb;
            // Release a still-active transaction, but never treat this as proof that
            // a prior implicit COMMIT/reconnect or lost acknowledgement did not commit.
            $wpdb->query('ROLLBACK');
            $transaction_open = false;
            try {
                self::clear_manual_sale_runtime_cache($o);
                // Best-effort explicit review hold. If the connection is unavailable,
                // retain the original durable evidence rather than deleting anything.
                if ((string)$o->get_meta('_wsm_manual_sale_uuid') !== '') {
                    $o->read_meta_data(true);
                    $o->update_meta_data('_wsm_manual_sale_state', 'uncertain');
                    $o->save_meta_data();
                }
            } catch (Throwable $ignored) { /* Original durable UUID must survive. */ }
            return $discard_created_order(new WP_Error('wsm_manual_sale_transaction_uncertain', 'نتیجهٔ تراکنش نیازمند بررسی است.', array('outcome_unknown'=>true, 'retryable'=>false, 'cause'=>$cause)));
        };
        $abort_sale = static function ($error) use (&$o, &$transaction_open, $uncertain_sale) {
            global $wpdb;
            $details = is_wp_error($error) ? $error->get_error_data() : null;
            if ((is_array($details) && !empty($details['outcome_unknown'])) || !WSM_POS_Stock_Guard::checkpoint()) {
                return $uncertain_sale(is_wp_error($error) ? $error->get_error_code() : 'lost_owner');
            }
            if ($wpdb->query('ROLLBACK') === false) { return $uncertain_sale('rollback_failed'); }
            $transaction_open = false;
            try {
                self::clear_manual_sale_runtime_cache($o);
                $fresh = wc_get_order($o->get_id());
                // Stock reduction was in the rolled-back transaction. Calling
                // wc_increase_stock_levels here would double-compensate it.
                if ($fresh && !$fresh->delete(true)) { return $uncertain_sale('cleanup_failed'); }
            } catch (Throwable $ignored) { return $uncertain_sale('cleanup_failed'); }
            return $error;
        };
        try {
            if ($connection_id === '' || !WSM_POS_Stock_Guard::checkpoint()) { return $uncertain_sale('owner_start'); }
            wc_reduce_stock_levels($o->get_id());
            if (!WSM_POS_Stock_Guard::checkpoint()) { return $uncertain_sale('stock_owner_lost'); }
            if (!WSM_POS_Stock_Guard::reduction_confirmed($o)) {
                return $abort_sale(new WP_Error('wsm_manual_sale_stock_unconfirmed', 'کاهش موجودی تأیید نشد؛ فروش و گردش مالی برگشت داده شد.', array('status'=>503)));
            }
            if ($payment_type === 'credit') {
                $ledger = WSM_Customers::record_credit_sale($account_id, $o->get_id(), $o->get_total(), $stock_guard_started);
                if (is_wp_error($ledger)) { return $abort_sale($ledger); }
            } else {
                $manual_total = wc_format_decimal((string)$o->get_total());
                $finance_methods = array('cash'=>'cash', 'card'=>'card', 'transfer'=>'bank_transfer');
                $created_at = $o->get_date_created();
                $finance_id = WSM_Club_Operations::add_finance('pos_sale', $manual_total, 'فروش دستی فروشگاه #' . $o->get_order_number(), array(
                    'order_id'=>(int)$o->get_id(), 'method'=>$finance_methods[$payment_type], 'source'=>'pos_sale',
                    'reference'=>(string)$o->get_order_number(), 'reference_id'=>'store-manual-sale:' . (int)$o->get_id(), 'transaction_type'=>'income',
                    'occurred_at'=>$created_at ? $created_at->date('Y-m-d H:i:s') : current_time('mysql'),
                    'description'=>'ثبت فروش دستی فروشگاه؛ روش پرداخت: ' . $payment_types[$payment_type][1],
                ));
                if (is_wp_error($finance_id)) { return $abort_sale($finance_id); }
                if (absint($finance_id) < 1) {
                    return $abort_sale(new WP_Error('wsm_manual_sale_finance_save', 'ثبت گردش مالی انجام نشد؛ فروش برگشت داده شد.', array('status'=>500)));
                }
            }
            if (!WSM_POS_Stock_Guard::checkpoint()) { return $uncertain_sale('ledger_owner_lost'); }
            // Save final status and UUID completion in the SAME transaction as
            // stock/ledger. No complete marker is written after a successful COMMIT.
            $final_status = $payment_type === 'credit' ? 'on-hold' : 'completed';
            $o->set_status($final_status);
            if ($sale_uuid !== '') { $o->update_meta_data('_wsm_manual_sale_state', 'complete'); }
            $saved = $o->save();
            if (!WSM_POS_Stock_Guard::checkpoint()) { return $uncertain_sale('order_owner_lost'); }
            if (!$saved || !self::manual_sale_persisted($o, 'complete', $final_status)) {
                return $abort_sale(new WP_Error('wsm_manual_sale_order_save_failed', 'ذخیرهٔ نهایی سفارش یا علامت تکمیل تأیید نشد؛ فروش برگشت داده شد.', array('status'=>500)));
            }
            if (!WSM_POS_Stock_Guard::checkpoint()) { return $uncertain_sale('before_commit_owner_lost'); }
            if ($wpdb->query('COMMIT') === false) { return $uncertain_sale('commit_acknowledgement'); }
            $transaction_open = false;
            if ((string)$wpdb->get_var('SELECT CONNECTION_ID()') !== $connection_id) { return $uncertain_sale('connection_changed'); }
        } catch (Throwable $error) {
            return $transaction_open
                ? $abort_sale(new WP_Error('wsm_manual_sale_write_exception', 'ثبت فروش به‌دلیل خطای اجرایی کامل نشد.', array('status'=>500)))
                : $uncertain_sale('after_commit_exception');
        }
        // Non-authoritative UI caches/audit/note work cannot undo a committed sale.
        $post_commit_warning = false;
        try {
            self::clear_manual_sale_runtime_cache($o);
            if (function_exists('wc_release_stock_for_order')) { wc_release_stock_for_order($o); }
            if (class_exists('WSM_Reports') && is_callable(array('WSM_Reports', 'flush_sale_caches'))) { WSM_Reports::flush_sale_caches(); }
            if (!empty($data['note']) && is_scalar($data['note'])) { $o->add_order_note(sanitize_text_field((string)$data['note'])); }
            $wpdb->last_error = '';
            $wpdb->insert_id = 0;
            WSM_Activity_Log::log('sale', 'order', $o->get_id(), '#' . $o->get_order_number(), '', $o->get_total(), 'success');
            if ($wpdb->last_error || !$wpdb->insert_id) { $post_commit_warning = true; }
        } catch (Throwable $ignored) { $post_commit_warning = true; }
        $response = self::format($o);
        if ($post_commit_warning) { $response['post_commit_warning'] = 'فروش ثبت شد؛ بخشی از یادداشت یا گزارش جانبی تأیید نشد. سفارش را دوباره ثبت نکنید.'; }
        return $response;

    }

    /**
     * یادداشت‌های سفارش + لاگ اپ برای این سفارش
     */
    public static function history($id) {
        $order = wc_get_order((int) $id);
        if (!$order || $order->get_meta('_wsm_invoice')) {
            return new WP_Error('wsm_not_found', 'سفارش پیدا نشد.', array('status' => 404));
        }
        $notes = array();
        foreach ((array) wc_get_order_notes(array('order_id' => (int) $id, 'limit' => 100)) as $n) {
            $notes[] = array(
                'content' => wp_strip_all_tags($n->content),
                'date'    => wsm_fa_date($n->date_created->date('Y-m-d H:i:s')),
                'author'  => $n->added_by,
                'system'  => $n->added_by === 'system',
            );
        }
        $logs = WSM_Activity_Log::query(array('entity_type' => 'order', 'entity_id' => (int) $id, 'limit' => 100));
        return array('notes' => $notes, 'activity' => $logs);
    }
}

