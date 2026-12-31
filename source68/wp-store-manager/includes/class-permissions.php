<?php
/**
 * بررسی دسترسی درخواست‌های REST: توکن Bearer + سطح دسترسی کاربر ووکامرس
 */

if (!defined('ABSPATH')) {
    exit;
}

class WSM_Permissions {

    /** @var object|null */
    private static $device = null;

    /** @var bool Prevent recursive user_has_cap calls while app grants are resolved. */
    private static $app_caps_filter_active = false;

    /** @var bool */
    private static $schema_ready = false;

    /** @var array Request-local read-through cache for normalized user permission rows. */
    private static $user_permissions_record_cache = array();

    /** @var bool Prevent repeated role-capability synchronization in one request. */
    private static $ticket_capabilities_registered = false;

    public static function user_table() {
        global $wpdb;
        return $wpdb->prefix . 'wsm_user_permissions';
    }

    /** Create one JSON permission row per WordPress user; no parallel user table. */
    public static function ensure_schema() {
        global $wpdb;
        if (self::$schema_ready) { return true; }
        $table = self::user_table();
        if (get_option('wsm_user_permissions_schema') === '1') {
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
            if ($exists === $table) { self::$schema_ready = true; return true; }
        }
        if (!defined('ABSPATH') || !file_exists(ABSPATH . 'wp-admin/includes/upgrade.php')) { return false; }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            user_id bigint(20) unsigned NOT NULL,
            permissions longtext NOT NULL,
            preset varchar(40) NOT NULL DEFAULT 'custom',
            updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (user_id),
            KEY preset (preset)
        ) {$charset};");
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if ($exists !== $table) { return false; }
        update_option('wsm_user_permissions_schema', '1', false);
        self::$schema_ready = true;
        return true;
    }

    public static function presets() {
        $groups = WSM_Devices::permission_groups();
        $catalog = WSM_Devices::permission_catalog();
        $all = array_keys($catalog);
        $keys = function ($group) use ($groups) { return isset($groups[$group]) ? array_keys($groups[$group]) : array(); };
        $pick = function ($group, $wanted) use ($groups) {
            if (!isset($groups[$group])) { return array(); }
            return array_values(array_intersect(array_keys($groups[$group]), (array) $wanted));
        };
        $store_manager = array_merge(
            $keys('داشبورد'), $keys('محصولات و انبار'), $keys('سفارش‌ها'), $keys('فاکتورها'),
            $keys('مشتریان و حساب‌ها'), $pick('گزارش‌ها و تحلیل', array('reports.view','reports.sales','reports.stock','reports.customers','reports.finance','reports.export')),
            $keys('فروش حضوری و POS')
        );
        $registration = array_merge(
            $pick('داشبورد', array('dashboard.view','dashboard.club.summary')),
            $keys('باشگاه: اعضا'), $keys('طرح‌ها و ثبت‌نام'), $keys('حضور و غیاب'),
            $keys('پیامک و ارتباطات'),
            array('club.billing.view','club.payments.view','club.payments.create','club.receipts.print','club.directory.view','club.phonebook.view')
        );
        $finance = array_merge(
            $keys('امور مالی و صندوق'), $keys('شهریه و پرداخت‌های باشگاه'),
            $pick('گزارش‌ها و تحلیل', array('reports.view','reports.sales','reports.finance','reports.export','club.reports.view')),
            array('dashboard.view','dashboard.sales.today','customers.view','customers.account.manage','customers.credit.view','customers.credit.collect','orders.view','orders.history','invoices.view','invoices.print','club.staff.view','club.staff.manage','club.payroll.view','club.payroll.manage','club.payroll.mark_paid')
        );
        $builtins = array(
            'super_admin' => array('label' => 'مدیر کل', 'permissions' => $all),
            'store_manager' => array('label' => 'مدیر فروشگاه', 'permissions' => array_values(array_unique($store_manager))),
            'cashier' => array('label' => 'صندوق‌دار', 'permissions' => array_values(array_unique(array_merge($keys('فروش حضوری و POS'), array('dashboard.view','orders.view','orders.create','invoices.view','invoices.print','customers.view'))))),
            'reception' => array('label' => 'پذیرش', 'permissions' => array_values(array_unique($registration))),
            'registration' => array('label' => 'مسئول ثبت‌نام', 'permissions' => array_values(array_unique($registration))),
            'finance' => array('label' => 'مسئول مالی', 'permissions' => array_values(array_unique($finance))),
            'buffet_seller' => array('label' => 'فروشندهٔ بوفه', 'permissions' => $keys('فروش حضوری و POS')),
            'custom' => array('label' => 'سفارشی', 'permissions' => array()),
        );
        foreach (self::custom_roles() as $key => $role) { $builtins[$key] = $role; }
        return $builtins;
    }

    /** Custom role templates live in an option; employee grants stay in wsm_user_permissions. */
    public static function custom_roles() {
        $stored = get_option('wsm_custom_permission_roles', array());
        if (!is_array($stored)) { return array(); }
        $catalog = WSM_Devices::permission_catalog();
        $roles = array();
        foreach ($stored as $key => $role) {
            $key = sanitize_key((string) $key);
            if (!preg_match('/^role_[a-z0-9_-]{1,32}$/', $key) || !is_array($role) || !isset($role['label'])) { continue; }
            $label = sanitize_text_field(is_scalar($role['label']) ? (string) $role['label'] : '');
            if ($label === '') { continue; }
            $permissions = array();
            foreach ((array) (isset($role['permissions']) ? $role['permissions'] : array()) as $permission) {
                if ($permission === 'users.super_admin.assign') { continue; }
                if (is_string($permission) && isset($catalog[$permission]) && !in_array($permission, $permissions, true)) { $permissions[] = $permission; }
            }
            sort($permissions, SORT_STRING);
            $roles[$key] = array('label' => $label, 'permissions' => $permissions);
        }
        return $roles;
    }

    public static function save_custom_roles($roles) {
        if (!is_array($roles)) { return false; }
        $catalog = WSM_Devices::permission_catalog();
        $safe = array();
        foreach ($roles as $key => $role) {
            $key = sanitize_key((string) $key);
            if (!preg_match('/^role_[a-z0-9_-]{1,32}$/', $key) || !is_array($role)) { continue; }
            $label = sanitize_text_field(isset($role['label']) && is_scalar($role['label']) ? (string) $role['label'] : '');
            if ($label === '') { continue; }
            $permissions = array();
            foreach ((array) (isset($role['permissions']) ? $role['permissions'] : array()) as $permission) {
                if ($permission === 'users.super_admin.assign') { continue; }
                if (is_string($permission) && isset($catalog[$permission]) && !in_array($permission, $permissions, true)) { $permissions[] = $permission; }
            }
            sort($permissions, SORT_STRING);
            $safe[$key] = array('label' => $label, 'permissions' => $permissions);
        }
        update_option('wsm_custom_permission_roles', $safe, false);
        return self::custom_roles() === $safe;
    }

    /** @return array|null Null denotes a legacy account without an explicit row. */
    public static function user_permissions_record($user_id) {
        global $wpdb;
        $user_id = (int) $user_id;
        if ($user_id < 1) { return null; }
        if (array_key_exists($user_id, self::$user_permissions_record_cache)) {
            return self::$user_permissions_record_cache[$user_id];
        }
        if (!self::ensure_schema()) { return null; }
        $row = $wpdb->get_row($wpdb->prepare('SELECT permissions, preset FROM ' . self::user_table() . ' WHERE user_id = %d', $user_id), ARRAY_A);
        if (!is_array($row)) {
            self::$user_permissions_record_cache[$user_id] = null;
            return null;
        }
        $decoded = json_decode((string) $row['permissions'], true);
        $catalog = WSM_Devices::permission_catalog();
        $clean = array();
        foreach ((array) $decoded as $permission) {
            if (is_string($permission) && isset($catalog[$permission]) && !in_array($permission, $clean, true)) { $clean[] = $permission; }
        }
        $preset = (string) $row['preset'];
        if ($preset === 'super_admin') { $clean = array_keys($catalog); }
        else { $clean = array_values(array_diff($clean, array('users.super_admin.assign'))); }
        $record = array('preset' => $preset, 'permissions' => $clean);
        self::$user_permissions_record_cache[$user_id] = $record;
        return $record;
    }

    public static function save_user_permissions($user_id, $permissions, $preset = 'custom', $updated_by = 0) {
        global $wpdb;
        $user_id = (int) $user_id;
        if ($user_id < 1 || !get_userdata($user_id) || !self::ensure_schema()) { return false; }
        $preset = sanitize_key((string) $preset);
        $presets = self::presets();
        if (!isset($presets[$preset])) { $preset = 'custom'; }
        if ($preset === 'super_admin') { $permissions = array_keys(WSM_Devices::permission_catalog()); }
        elseif (!is_array($permissions)) { $permissions = $presets[$preset]['permissions']; }
        else { $permissions = array_values(array_diff($permissions, array('users.super_admin.assign'))); }
        $catalog = WSM_Devices::permission_catalog();
        $clean = array();
        foreach ($permissions as $permission) {
            if (is_string($permission) && isset($catalog[$permission]) && !in_array($permission, $clean, true)) { $clean[] = $permission; }
        }
        sort($clean, SORT_STRING);
        $existing = $wpdb->get_var($wpdb->prepare('SELECT user_id FROM ' . self::user_table() . ' WHERE user_id = %d', $user_id));
        $now = current_time('mysql');
        $data = array('user_id'=>$user_id,'permissions'=>wp_json_encode($clean, JSON_UNESCAPED_UNICODE),'preset'=>$preset,'updated_by'=>max(0,(int)$updated_by),'updated_at'=>$now);
        if (!$existing) { $data['created_at'] = $now; }
        $result = $existing ? $wpdb->update(self::user_table(), $data, array('user_id'=>$user_id)) : $wpdb->insert(self::user_table(), $data);
        if ($result === false) { return false; }
        self::$user_permissions_record_cache[$user_id] = array(
            'preset' => $preset,
            'permissions' => $preset === 'super_admin' ? array_keys($catalog) : $clean,
        );
        if (class_exists('WSM_Devices') && !WSM_Devices::sync_user_permissions($user_id, $clean)) { return false; }
        return true;
    }

    /** Ticket-specific WordPress capabilities; separate from the existing device-permission catalog. */
    public static function ticket_capability_names() {
        return array(
            'wsm_ticket_view',
            'wsm_ticket_reply',
            'wsm_ticket_close',
            'wsm_ticket_internal_note',
            'wsm_ticket_broadcast',
            'wsm_ticket_athlete',
            'wsm_ticket_admin_view',
            'wsm_ticket_audit',
            'wsm_ticket_delete',
        );
    }

    /** Register capabilities without overwriting existing custom role grants. */
    public static function register_ticket_capabilities() {
        if (self::$ticket_capabilities_registered || !function_exists('get_role')) { return; }
        self::$ticket_capabilities_registered = true;
        $capabilities = self::ticket_capability_names();
        $version = function_exists('get_option') ? (string) get_option('wsm_ticket_capabilities_version', '') : '';
        if ($version !== '2') {
            $roles_ready = true;
            $administrator = get_role('administrator');
            if ($administrator && method_exists($administrator, 'add_cap')) {
                foreach ($capabilities as $capability) { $administrator->add_cap($capability, true); }
            } else { $roles_ready = false; }
            // Legacy WooCommerce shop_manager role gets everyday ticket actions. WSM app
            // presets are mapped separately at authorization time; audit remains explicit.
            $shop_manager = get_role('shop_manager');
            if ($shop_manager && method_exists($shop_manager, 'add_cap')) {
                foreach (array('wsm_ticket_view','wsm_ticket_reply','wsm_ticket_close','wsm_ticket_internal_note') as $capability) {
                    $shop_manager->add_cap($capability, true);
                }
            } else { $roles_ready = false; }
            if ($roles_ready && function_exists('update_option')) { update_option('wsm_ticket_capabilities_version', '2', false); }
        }
    }

    public static function ticket_is_admin_user($user_or_id) {
        $user = is_object($user_or_id) ? $user_or_id : get_userdata((int) $user_or_id);
        if (!$user || !isset($user->ID)) { return false; }
        if (in_array('administrator', (array) $user->roles, true) || self::is_wordpress_admin_user($user)) { return true; }
        $record = self::user_permissions_record((int) $user->ID);
        return ($record !== null && $record['preset'] === 'super_admin') || get_user_meta((int) $user->ID, 'wsm_app_role', true) === 'super_admin';
    }

    /** Is the authenticated WordPress user allowed to perform this ticket operation? */
    public static function ticket_can($capability, $user_or_id = 0) {
        if (!in_array((string) $capability, self::ticket_capability_names(), true)) { return false; }
        if (!function_exists('user_can')) { return false; }
        if (!$user_or_id) {
            $device = self::current_device();
            $user_or_id = $device && !empty($device->user_id) ? (int) $device->user_id : (function_exists('get_current_user_id') ? get_current_user_id() : 0);
        }
        $user = is_object($user_or_id) ? $user_or_id : get_userdata((int) $user_or_id);
        if (!$user || !isset($user->ID)) { return false; }
        if (self::ticket_is_admin_user($user)) { return true; }
        $user_id = (int) $user->ID;
        if ((string) get_user_meta($user_id, 'wsm_ticket_permissions_configured', true) === '1') {
            $record = self::user_permissions_record($user_id);
            $permissions = $record && isset($record['permissions']) && is_array($record['permissions']) ? $record['permissions'] : array();
            $map = array(
                'wsm_ticket_view' => 'messages.view',
                'wsm_ticket_reply' => 'messages.reply',
                'wsm_ticket_close' => 'messages.close',
                'wsm_ticket_internal_note' => 'messages.internal_note',
                'wsm_ticket_broadcast' => 'messages.broadcast',
                'wsm_ticket_athlete' => 'messages.athlete',
                'wsm_ticket_admin_view' => 'messages.admin_view',
                'wsm_ticket_audit' => 'messages.audit',
                'wsm_ticket_delete' => 'messages.delete',
            );
            return isset($map[$capability]) && in_array($map[$capability], $permissions, true);
        }
        // Users not yet edited in the new permission screen retain the legacy role grants.
        return user_can($user, (string) $capability);
    }

    /** Return only effective ticket capabilities for the authenticated profile. */
    public static function ticket_capabilities_for_user($user_id) {
        $user = is_object($user_id) ? $user_id : get_userdata((int) $user_id);
        if (!$user || !isset($user->ID)) { return array(); }
        if (self::ticket_is_admin_user($user)) { return self::ticket_capability_names(); }
        $effective = array();
        foreach (self::ticket_capability_names() as $capability) {
            if (self::ticket_can($capability, $user)) { $effective[] = $capability; }
        }
        return $effective;
    }

    /**
     * The WordPress capability is authoritative; a role slug is not a capability.
     * REST callers still perform Bearer/device validation before granting route access.
     */
    public static function is_wordpress_admin_user($user_or_id) {
        $user = is_object($user_or_id) ? $user_or_id : get_userdata((int) $user_or_id);
        if (!$user || !isset($user->ID) || !function_exists('user_can')) { return false; }
        return user_can($user, 'manage_options');
    }

    /** Return explicit per-user grants, a preset fallback, or null for legacy users. */
    public static function user_permissions($user_id) {
        $user_id = (int) $user_id;
        if ($user_id < 1) { return null; }
        $user = get_userdata($user_id);
        $record = self::user_permissions_record($user_id);
        if (self::is_wordpress_admin_user($user) || ($record !== null && $record['preset'] === 'super_admin') || get_user_meta($user_id, 'wsm_app_role', true) === 'super_admin') {
            return array_keys(WSM_Devices::permission_catalog());
        }
        if ($record !== null) {
            $permissions = self::normalize_permissions($record['permissions']);
            if ($user && user_can($user, 'wsm_orders_edit') && !in_array('orders.change_status', $permissions, true)) { $permissions[] = 'orders.change_status'; }
            return $permissions;
        }
        $role = sanitize_key((string) get_user_meta($user_id, 'wsm_app_role', true));
        $presets = self::presets();
        if ($role === '' || !isset($presets[$role])) { return null; }
        $permissions = self::normalize_permissions($presets[$role]['permissions']);
        if ($user && user_can($user, 'wsm_orders_edit') && !in_array('orders.change_status', $permissions, true)) { $permissions[] = 'orders.change_status'; }
        return $permissions;
    }

    private static function normalize_permissions($permissions) {
        $catalog = WSM_Devices::permission_catalog();
        $clean = array();
        foreach ((array) $permissions as $permission) {
            if ($permission === 'users.super_admin.assign') { continue; }
            if (is_string($permission) && isset($catalog[$permission]) && !in_array($permission, $clean, true)) { $clean[] = $permission; }
        }
        if (in_array('users.manage', $clean, true) && isset($catalog['club.users.manage']) && !in_array('club.users.manage', $clean, true)) { $clean[] = 'club.users.manage'; }
        if (in_array('club.users.manage', $clean, true) && isset($catalog['users.manage']) && !in_array('users.manage', $clean, true)) { $clean[] = 'users.manage'; }
        return $clean;
    }

    /** Device grants remain a ceiling over the account-level JSON grants. */
    public static function effective_permissions($device) {
        if (!$device || empty($device->user_id)) { return array(); }
        $user = get_userdata((int) $device->user_id);
        $record = self::user_permissions_record((int) $device->user_id);
        if (self::is_wordpress_admin_user($user) || ($record !== null && $record['preset'] === 'super_admin') || get_user_meta((int) $device->user_id, 'wsm_app_role', true) === 'super_admin') {
            return array_keys(WSM_Devices::permission_catalog());
        }
        $user_permissions = self::user_permissions((int) $device->user_id);
        $device_permissions = WSM_Devices::permissions_for($device);
        if ($user_permissions === null) { return self::normalize_permissions($device_permissions); }
        $user_permissions = self::normalize_permissions($user_permissions);
        if (!property_exists($device, 'permissions') || $device->permissions === null || $device->permissions === '') { return $user_permissions; }
        $device_permissions = self::normalize_permissions($device_permissions);
        return self::normalize_permissions(array_values(array_intersect($user_permissions, $device_permissions)));
    }

    public static function allows($device, $permission) {
        if (!isset(WSM_Devices::permission_catalog()[$permission])) { return false; }
        if ($permission === 'users.super_admin.assign') {
            $user_id = $device ? (int) $device->user_id : 0;
            $user = $user_id ? get_userdata($user_id) : false;
            $record = $user_id ? self::user_permissions_record($user_id) : null;
            return self::is_wordpress_admin_user($user) || ($record !== null && $record['preset'] === 'super_admin') || get_user_meta($user_id, 'wsm_app_role', true) === 'super_admin';
        }
        return in_array($permission, self::effective_permissions($device), true);
    }

    public static function has_current_permission($permission) {
        return self::allows(self::$device, $permission);
    }

    /** Grant only the WooCommerce capabilities expected by already-guarded app callbacks. */
    public static function filter_app_caps($allcaps, $caps, $args, $user) {
        if (self::$app_caps_filter_active || !self::$device || !is_object($user) || (int) $user->ID !== (int) self::$device->user_id) { return $allcaps; }
        // effective_permissions() checks manage_options with user_can(), which invokes
        // this filter again. Ignore only that nested capability-filter evaluation.
        self::$app_caps_filter_active = true;
        try {
            $permissions = self::effective_permissions(self::$device);
        } finally {
            self::$app_caps_filter_active = false;
        }
        $has_any = function ($keys) use ($permissions) {
            foreach ((array) $keys as $key) { if (in_array($key, $permissions, true)) { return true; } }
            return false;
        };
        if ($has_any(array('products.create','products.edit','products.delete','products.stock.edit','products.price.edit','orders.create','orders.edit','orders.change_status','orders.refund','orders.delete','invoices.create','invoices.edit','invoices.change_status','invoices.delete','customers.account.manage','club.members.manage','club.billing.manage','club.attendance.manage','club.staff.manage','club.finance.manage','club.directory.manage','club.sms.manage','club.settings.manage','club.pos.create','club.users.manage','users.manage','settings.edit'))) {
            $allcaps['manage_woocommerce'] = true;
        }
        if ($has_any(array('products.create','products.edit','products.delete','products.stock.edit','products.price.edit'))) {
            foreach (array('edit_products','edit_others_products','publish_products','delete_products','delete_others_products') as $cap) { $allcaps[$cap] = true; }
        }
        if ($has_any(array('orders.create','orders.edit','orders.change_status','orders.refund','orders.delete','invoices.create','invoices.edit','invoices.change_status','invoices.delete','club.pos.create'))) {
            foreach (array('edit_shop_orders','read_private_shop_orders','delete_shop_orders') as $cap) { $allcaps[$cap] = true; }
        }
        if ($has_any(array('users.manage','club.users.manage'))) {
            foreach (array('list_users','create_users','edit_users') as $cap) { $allcaps[$cap] = true; }
        }
        if (!empty($user->allcaps['manage_options']) && in_array('security.manage', $permissions, true)) { $allcaps['manage_options'] = true; }
        $user_id = isset($user->ID) ? (int) $user->ID : 0;
        if ($user_id > 0 && get_user_meta($user_id, 'wsm_app_user_status', true) !== 'inactive' && get_user_meta($user_id, 'wsm_app_deleted_at', true) === '') {
            $record = self::user_permissions_record($user_id);
            $preset = $record !== null ? (string) $record['preset'] : sanitize_key((string) get_user_meta($user_id, 'wsm_app_role', true));
            $ticket_caps = array();
            if ($preset === 'super_admin') {
                $ticket_caps = self::ticket_capability_names();
            } elseif ($record !== null && (!empty($record['permissions']) || in_array($preset, array('store_manager','registration','finance','buffet_seller'), true))) {
                $ticket_caps = array('wsm_ticket_view','wsm_ticket_reply');
                if (in_array($preset, array('store_manager','registration'), true)) {
                    $ticket_caps[] = 'wsm_ticket_close';
                    $ticket_caps[] = 'wsm_ticket_internal_note';
                }
                if ($preset === 'registration' || $has_any(array('club.members.view','club.members.manage'))) {
                    $ticket_caps[] = 'wsm_ticket_athlete';
                }
            }
            foreach ($ticket_caps as $ticket_capability) { $allcaps[$ticket_capability] = true; }
        }
        return $allcaps;
    }

    public static function set_device($device) {
        self::$device = $device;
        if (!has_filter('user_has_cap', array(__CLASS__, 'filter_app_caps'))) {
            add_filter('user_has_cap', array(__CLASS__, 'filter_app_caps'), 10, 4);
        }
        if ($device) {
            wp_set_current_user((int) $device->user_id);
        }
    }

    public static function current_device_id() {
        return self::$device ? (int) self::$device->id : 0;
    }

    public static function current_device() {
        return self::$device;
    }

    public static function extract_token($request) {
        $header = $request->get_header('authorization');
        if (!$header && isset($_SERVER['HTTP_AUTHORIZATION']) && is_scalar($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_AUTHORIZATION']));
        }
        if (!$header && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && is_scalar($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $header = sanitize_text_field(wp_unslash((string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION']));
        }
        if ($header && preg_match('/^\s*Bearer\s+(\S+)/i', $header, $m)) {
            return $m[1];
        }
        // مسیر جایگزین برای هاست‌هایی که Authorization را حذف می‌کنند
        $alt = $request->get_header('x_wsm_token');
        return $alt ? trim($alt) : '';
    }

    /**
     * permission_callback همهٔ مسیرهای محافظت‌شده
     * @return true|WP_Error
     */
    public static function check_request($request) {
        if (!WSM_Util::is_woo_active()) {
            return WSM_Util::woo_required_error();
        }

        $until = WSM_Security::blocked_until();
        if ($until) {
            return new WP_Error('wsm_ip_blocked', 'IP شما موقتاً مسدود است. بعد از پایان مدت مسدودی دوباره تلاش کنید.', array('status' => 429));
        }

        $token = self::extract_token($request);
        if ($token === '') {
            return new WP_Error('wsm_no_token', 'توکن ارسال نشده است.', array('status' => 401));
        }

        $device = WSM_Auth::validate_bearer($token);
        if (is_wp_error($device)) {
            return $device;
        }

        $signed = WSM_Security::verify_signature($request, $device);
        if (is_wp_error($signed)) {
            return $signed;
        }

        $user = get_userdata((int) $device->user_id);
        if (!$user) {
            return new WP_Error('wsm_forbidden', 'دسترسی به این بخش ندارید.', array('status' => 403));
        }
        if (get_user_meta((int) $device->user_id, 'wsm_app_user_status', true) === 'inactive') {
            return new WP_Error('wsm_app_user_inactive', 'حساب کاربری این اپ غیرفعال شده است.', array('status' => 403));
        }
        $permission_record = self::user_permissions_record((int) $device->user_id);
        $app_role = (string) get_user_meta((int) $device->user_id, 'wsm_app_role', true);
        $roles = is_array($user->roles) ? $user->roles : array();
        $wp_admin = self::is_wordpress_admin_user($user);
        $legacy_manager = $wp_admin || in_array('administrator', $roles, true) || in_array('shop_manager', $roles, true) ||
            (!empty($user->allcaps['manage_woocommerce']) || !empty($user->allcaps['manage_options']));
        $app_account = get_user_meta((int) $device->user_id, 'wsm_app_user_status', true) === 'active' ||
            $app_role !== '' || $permission_record !== null;
        if (!$legacy_manager && !$app_account) {
            return new WP_Error('wsm_forbidden', 'دسترسی به این بخش ندارید.', array('status' => 403));
        }

        self::set_device($device);
        // Re-evaluate after installing the authenticated device/user context. A global
        // WordPress administrator bypasses app grants only for a mapped route; the
        // Bearer, HMAC, expiry, account and active-device checks above remain mandatory.
        $wp_admin = self::is_wordpress_admin_user($user);

        $required = self::required_permissions($request);
        if ($required === false) {
            return new WP_Error('wsm_permission_unmapped', 'برای این مسیر مجوز دستگاه تعریف نشده است.', array('status' => 403));
        }
        if ($required === null) {
            return true;
        }
        if ($wp_admin) {
            return true;
        }
        $any = is_array($required) ? $required : array($required);
        foreach ($any as $permission) {
            if (WSM_Devices::device_can($device, $permission)) {
                return true;
            }
        }
        return new WP_Error('wsm_device_permission_denied', 'این دستگاه مجوز انجام این عملیات را ندارد.', array('status' => 403, 'permission' => $any));
    }

    /**
     * Capability required per REST route. Unknown routes fail closed.
     * An array means any one of the listed capabilities is sufficient; handlers
     * still perform field-level checks for mixed settings updates.
     */
    private static function required_permissions($request) {
        $route = (string) $request->get_route();
        $route = preg_replace('#^/wsm/v1#', '', $route);
        // WordPress versions may expose either the concrete URL or the registered regex.
        $route = str_replace('(?P<id>\d+)', '0', $route);
        $method = strtoupper((string) $request->get_method());
        // کارمندان/حضور/حقوق: احراز هویت انجام شده و مجوز دقیق در خود callback بررسی می‌شود
        // (از جمله «چه کسی حقوق را مشخص می‌کند» که در تنظیمات ماژول تعیین می‌شود).
        if (strpos($route, '/staff-payroll/') === 0) { return null; }
        if (strpos($route, '/ai-assistant/') === 0) { return null; }
        if (strpos($route, '/ai-admin/') === 0) { return null; }

        if ($route === '/sync/bulk') {
            return $method === 'POST' ? array('club.pos.create', 'club.members.manage', 'orders.change_status', 'club.sms.send', 'club.sms.bulk_send', 'club.sms.manage', 'settings.edit', 'club.settings.manage') : false;
        }
        if ($route === '/me' || $route === '/logout' || $route === '/profile') {
            return null;
        }
        if ($route === '/settings/runtime') { return $method === 'GET' ? null : false; }
        if ($route === '/settings') {
            return $method === 'GET' ? array('settings.view', 'security.manage') : ($method === 'PUT' ? array('settings.edit', 'security.manage') : false);
        }
        if ($route === '/dashboard') { return 'dashboard.view'; }
        if ($route === '/reports/sales') { return $method === 'GET' ? array('reports.sales', 'reports.finance') : false; }
        if ($route === '/reports/stock') { return $method === 'GET' ? array('reports.stock', 'reports.view') : false; }
        if ($route === '/products/expiring') { return $method === 'GET' ? 'products.view' : false; }
        if ($route === '/categories') { return $method === 'GET' ? array('products.view','club.pos.create') : false; }
        if ($route === '/products') {
            return $method === 'GET' ? array('products.view','club.pos.create') : ($method === 'POST' ? 'products.create' : false);
        }
        if ($route === '/products/variable') { return $method === 'POST' ? 'products.create' : false; }
        if (preg_match('#^/products/\d+/variable$#', $route)) { return $method === 'PUT' ? 'products.edit' : false; }
        if (preg_match('#^/products/\d+$#', $route)) {
            return $method === 'GET' ? 'products.view' : ($method === 'PUT' ? 'products.edit' : ($method === 'DELETE' ? 'products.delete' : false));
        }
        if (preg_match('#^/products/\d+/copy$#', $route)) { return 'products.create'; }
        if (preg_match('#^/products/\d+/image$#', $route)) { return array('products.image.manage','products.edit'); }
        if ($route === '/products/barcode') { return $method === 'POST' ? array('products.barcode','products.create','products.edit') : false; }
        if ($route === '/orders') { return $method === 'GET' ? 'orders.view' : false; }
        if ($route === '/orders/statuses') { return $method === 'GET' ? 'orders.view' : false; }
        if ($route === '/orders/manual') { return 'orders.create'; }
        if ($route === '/orders/bulk-status') { return $method === 'POST' ? 'orders.change_status' : false; }
        if (preg_match('#^/orders/\d+/print$#', $route)) { return $method === 'GET' ? 'invoices.print' : false; }
        if (preg_match('#^/orders/\d+$#', $route)) {
            return $method === 'GET' ? 'orders.view' : ($method === 'PUT' ? 'orders.edit' : ($method === 'DELETE' ? 'orders.delete' : false));
        }
        if (preg_match('#^/orders/\d+/invoice$#', $route)) { return 'invoices.create'; }
        if (preg_match('#^/orders/\d+/status$#', $route)) { return 'orders.change_status'; }
        if (preg_match('#^/orders/\d+/refund-accounts$#', $route)) {
            if ($method !== 'GET') { return false; }
            $settings=class_exists('WSM_Club_Operations')?WSM_Club_Operations::settings():array();
            return !empty($settings['allow_order_cancel_without_finance'])?array('orders.refund','orders.change_status','club.pos.refund'):array('orders.refund','club.pos.refund');
        }
        if (preg_match('#^/orders/\d+/refund$#', $route)) {
            if ($method !== 'POST') { return false; }
            $settings=class_exists('WSM_Club_Operations')?WSM_Club_Operations::settings():array();
            return !empty($settings['allow_order_cancel_without_finance'])?array('orders.refund','orders.change_status','club.pos.refund'):array('orders.refund','club.pos.refund');
        }
        if (preg_match('#^/orders/\d+/history$#', $route)) { return 'orders.history'; }
        if ($route === '/invoices') { return $method === 'GET' ? 'invoices.view' : ($method === 'POST' ? 'invoices.create' : false); }
        if ($route === '/invoices/statuses') { return $method === 'GET' ? 'invoices.view' : false; }
        if ($route === '/invoices/batch-html') { return in_array($method, array('GET', 'POST'), true) ? 'invoices.print' : false; }
        if (preg_match('#^/invoices/\d+$#', $route)) {
            return $method === 'GET' ? 'invoices.view' : ($method === 'PUT' ? 'invoices.edit' : ($method === 'DELETE' ? 'invoices.delete' : false));
        }
        if (preg_match('#^/invoices/\d+/status$#', $route)) { return 'invoices.change_status'; }
        if (preg_match('#^/invoices/\d+/copy$#', $route)) { return 'invoices.create'; }
        if (preg_match('#^/invoices/\d+/(?:html|label)$#', $route)) { return 'invoices.print'; }
        if ($route === '/customers') { return $method === 'GET' ? 'customers.view' : false; }
        if (preg_match('#^/customers/\d+$#', $route)) { return $method === 'GET' ? 'customers.view' : false; }
        if ($route === '/store-customers') {
            return $method === 'GET' ? array('customers.view', 'customers.account.manage') : ($method === 'POST' ? 'customers.account.manage' : false);
        }
        if (preg_match('#^/store-customers/\d+/payments$#', $route)) { return $method === 'POST' ? 'customers.account.manage' : false; }
        if (preg_match('#^/store-customers/\d+$#', $route)) {
            return $method === 'GET' ? array('customers.view', 'customers.account.manage') : ($method === 'PUT' ? 'customers.account.manage' : false);
        }
        if ($route === '/users') { return $method === 'GET' ? array('users.view','users.manage','club.users.manage') : ($method === 'POST' ? array('users.manage','club.users.manage') : false); }
        if (preg_match('#^/(?:club/)?users/\d+/(access-key|force-logout|audit)$#', $route, $matches)) {
            if ($matches[1] === 'access-key') { return in_array($method, array('POST','DELETE'), true) ? 'users.super_admin.assign' : false; }
            if ($matches[1] === 'force-logout') { return $method === 'POST' ? array('users.manage','club.users.manage','security.sessions.manage') : false; }
            return $method === 'GET' ? array('users.manage','club.users.manage','activity.view.all') : false;
        }
        if (preg_match('#^/users/\d+$#', $route)) { return $method === 'PUT' ? array('users.manage','club.users.manage') : ($method === 'DELETE' ? 'users.delete' : false); }
        if ($route === '/devices') { return $method === 'GET' ? 'devices.view' : false; }
        if (preg_match('#^/devices/\d+/status$#', $route)) { return array('devices.manage', 'devices.approve', 'devices.block', 'devices.unlink', 'devices.delete'); }
        if ($route === '/activity') { return 'users.super_admin.assign'; }
        if ($route === '/diagnostics/scan') { return $method === 'GET' ? 'users.super_admin.assign' : false; }
        if ($route === '/diagnostics/reports') { return $method === 'GET' ? 'users.super_admin.assign' : false; }
        if ($route === '/security') { return 'users.super_admin.assign'; }
        if ($route === '/club/overview') { return 'club.members.view'; }
        if ($route === '/club/members') { return $method === 'GET' ? 'club.members.view' : ($method === 'POST' ? 'club.members.manage' : false); }
        // Athlete-profile reservation management has its own callback-level authorization.
        // Map the route here too; otherwise the global permission gate rejects it as unmapped
        // before the callback can authorize club.memberships.manage / club.registration.manage.
        if (preg_match('#^/club/members/\d+/membership-reservations$#', $route)) {
            return in_array($method, array('GET','POST'), true)
                ? array('club.members.manage','club.memberships.manage','club.registration.manage')
                : false;
        }
        if (preg_match('#^/club/members/\d+/archive$#', $route)) { return array('club.members.archive','club.members.manage'); }
        if (preg_match('#^/club/members/\d+/delete$#', $route)) { return $method === 'DELETE' ? 'club.members.manage' : false; }
        if (preg_match('#^/club/members/\d+/avatar$#', $route)) { return in_array($method, array('POST','DELETE'), true) ? 'club.members.manage' : false; }
        if (preg_match('#^/club/members/\d+$#', $route)) { return $method === 'GET' ? 'club.members.view' : ($method === 'PUT' ? 'club.members.manage' : false); }
        if ($route === '/club/plans') { return $method === 'GET' ? array('club.members.view','club.plans.view','club.plans.manage','club.memberships.view','club.memberships.manage','club.registration.manage') : ($method === 'POST' ? array('club.members.manage','club.plans.manage') : false); }
        if (preg_match('#^/club/plans/\d+/archive$#', $route)) { return array('club.members.manage','club.plans.manage'); }
        if (preg_match('#^/club/plans/\d+$#', $route) && $method === 'DELETE') { return array('club.members.manage','club.plans.manage'); }
        if (preg_match('#^/club/plans/\d+$#', $route)) { return $method === 'PUT' ? array('club.members.manage','club.plans.manage') : false; }
        if ($route === '/club/memberships') { return $method === 'GET' ? array('club.members.view','club.memberships.view','club.memberships.manage','club.memberships.freeze','club.memberships.cancel','club.registration.manage') : ($method === 'POST' ? array('club.members.manage','club.memberships.manage','club.registration.manage') : false); }
        if (preg_match('#^/club/memberships/\d+$#', $route)) { return $method === 'PUT' ? array('club.members.manage','club.memberships.manage','club.registration.manage') : false; }
        if (preg_match('#^/club/memberships/\d+/freeze$#', $route)) { return array('club.members.manage','club.memberships.manage','club.memberships.freeze'); }
        if (preg_match('#^/club/memberships/\d+/cancel$#', $route)) { return array('club.members.manage','club.memberships.manage','club.memberships.cancel','club.finance.manage'); }
        if (preg_match('#^/club/memberships/\d+/extend$#', $route)) { return array('club.members.manage','club.memberships.manage'); }
        if (preg_match('#^/club/memberships/\d+/refund-preview$#', $route)) { return array('club.members.manage','club.memberships.manage','club.memberships.cancel','club.finance.manage'); }
        if ($route === '/club/payments') { return $method === 'GET' ? array('club.members.view','club.billing.view','club.payments.view') : ($method === 'POST' ? array('club.billing.manage','club.payments.create') : false); }
        if ($route === '/club/phonebook/sms/send') { return $method === 'POST' ? array('club.sms.manage','club.sms.bulk_send') : false; }
        if ($route === '/club/phonebook/bulk' || $route === '/club/phonebook/import') {
            return $method === 'POST' ? array('club.directory.manage','club.phonebook.manage') : false;
        }
        if (in_array($route, array('/club/collections','/club/sports','/club/phonebook'), true)) {
            $kind = substr($route, strlen('/club/'));
            $view_permissions = array(
                'collections' => array('club.members.view','club.members.manage','club.plans.view','club.plans.manage','club.directory.view','club.directory.manage','club.collections.manage'),
                'sports' => array('club.members.view','club.members.manage','club.plans.view','club.plans.manage','club.directory.view','club.directory.manage','club.sports.manage'),
                'phonebook' => array('club.directory.view','club.directory.manage','club.phonebook.view','club.phonebook.manage'),
            );
            $manage_permissions = array(
                'collections' => array('club.directory.manage','club.collections.manage'),
                'sports' => array('club.directory.manage','club.sports.manage'),
                'phonebook' => array('club.directory.manage','club.phonebook.manage'),
            );
            return $method === 'GET' ? $view_permissions[$kind] : ($method === 'POST' ? $manage_permissions[$kind] : false);
        }
        if (preg_match('#^/club/(collections|sports|phonebook)/\d+$#', $route, $match)) {
            $manage_permissions = array(
                'collections' => array('club.directory.manage','club.collections.manage'),
                'sports' => array('club.directory.manage','club.sports.manage'),
                'phonebook' => array('club.directory.manage','club.phonebook.manage'),
            );
            return in_array($method, array('PUT', 'DELETE'), true) ? $manage_permissions[$match[1]] : false;
        }
        if ($route === '/club/lockers' || $route === '/club/lockers/events') {
            if ($method === 'GET') { return array('club.members.view','club.attendance.view','club.bridge','bridge.devices.manage'); }
            return $route === '/club/lockers' && $method === 'POST' ? array('club.members.manage','bridge.devices.manage') : false;
        }
        if (preg_match('#^/club/lockers/\d+$#', $route)) { return in_array($method,array('PUT','DELETE'),true) ? array('club.members.manage','bridge.devices.manage') : false; }
        if (preg_match('#^/club/lockers/\d+/assign$#', $route)) { return $method === 'POST' ? array('club.members.manage','club.attendance.manage') : false; }
        if (preg_match('#^/club/lockers/\d+/command$#', $route)) { return $method === 'POST' ? array('club.bridge','bridge.devices.manage','club.members.manage') : false; }
        if ($route === '/club/finance') { return array('club.finance.view','club.finance.manage','club.billing.manage'); }
        if ($route === '/club/finance/wallet-members' || $route === '/club/finance/wallet-orders') { return 'club.finance.manage'; }
        if ($route === '/club/finance/wallet-adjustment') { return $method === 'POST' ? 'club.finance.manage' : false; }
        if (preg_match('#^/club/finance/wallet-orders/\d+/refund$#', $route)) {
            if ($method !== 'POST') { return false; }
            $settings = class_exists('WSM_Club_Operations') ? WSM_Club_Operations::settings() : array();
            return (!empty($settings['allow_order_cancel_without_finance'])||!empty($settings['cancel_session_portal_shop'])) ? array('club.finance.manage','orders.change_status','orders.refund','club.pos.refund') : 'club.finance.manage';
        }
        if ($route === '/club/expenses') { return $method==='GET'?array('club.expenses.view','club.finance.view','club.finance.manage'):array('club.expenses.create','club.finance.manage'); }
        if ($route === '/club/finance/cash-removal') { return array('club.cash_removal.create','club.finance.manage'); }
        if (preg_match('#^/club/finance/\d+/void$#', $route)) { return array('club.finance.void','club.finance.manage'); }
        if ($route === '/club/cards/recharge') { return array('club.card_balance.recharge','club.billing.manage'); }
        if ($route === '/club/pos') { return $method==='GET'?array('club.pos.view','club.pos.create','club.pos.quick_access.manage','club.settings.manage'):array('club.pos.create','club.pos.debt'); }
        if ($route === '/club/reports') { return 'club.reports.view'; }
        if ($route === '/club/settings') {
            if ($method === 'GET') {
                return array('club.settings.manage','club.pos.quick_access.manage','orders.create','club.sms.templates.manage','club.sms.manage','club.sms.view','club.sms.send','club.sms.bulk_send');
            }
            if ($method === 'PUT') {
                return array('club.settings.manage','club.pos.quick_access.manage','club.sms.templates.manage','club.sms.manage');
            }
            return false;
        }
        if ($route === '/club/sms/recipients') { return $method === 'GET' ? 'club.sms.recipients.export' : false; }
        if ($route === '/club/sms/log') {
            return $method === 'GET' ? array('club.sms.view','club.sms.manage','club.sms.logs.view','club.sms.send','club.sms.bulk_send') : false;
        }
        if ($route === '/club/sms/send') {
            return $method === 'POST' ? array('club.sms.manage','club.sms.send','club.sms.bulk_send') : false;
        }
        if ($route === '/club/users') { return $method === 'GET' ? array('club.users.manage','users.view','users.manage') : ($method === 'POST' ? array('club.users.manage','users.manage') : false); }
        if (preg_match('#^/club/users/\d+$#', $route)) { return $method === 'PUT' ? array('club.users.manage','users.manage') : ($method === 'DELETE' ? 'users.delete' : false); }
        if ($route === '/club/attendance/member-search') { return $method === 'GET' ? array('club.attendance.view','club.attendance.manage','club.attendance.checkin','club.attendance.checkout') : false; }
        if ($route === '/club/attendance') { return $method === 'GET' ? 'club.attendance.view' : ($method === 'POST' ? array('club.attendance.manage','club.attendance.checkin','club.attendance.checkout') : false); }
        if ($route === '/club/staff') { return $method === 'GET' ? array('club.staff.view','club.staff.manage','club.payroll.manage') : ($method === 'POST' ? 'club.staff.manage' : false); }
        if (preg_match('#^/club/staff/\d+$#', $route)) { return $method === 'PUT' ? 'club.staff.manage' : false; }
        if ($route === '/club/payroll/accounts') { return array('club.payroll.mark_paid','club.payroll.manage','club.staff.manage'); }
        if ($route === '/club/payroll') { return $method === 'GET' ? array('club.payroll.view','club.payroll.manage','club.payroll.mark_paid','club.staff.manage') : ($method === 'POST' ? array('club.payroll.manage','club.staff.manage') : false); }
        if (preg_match('#^/club/payroll/\d+/paid$#', $route)) { return array('club.payroll.mark_paid','club.payroll.manage','club.staff.manage'); }
        // Pairing-token minting is manager-only at the account layer; the one-use token grants only club.bridge to the new local bridge.
        if ($route === '/bridge/pair-token') { return null; }
        if ($route === '/bridge/time') { return 'club.bridge'; }
        if ($route === '/bridge/access-list' || $route === '/bridge/attendance') { return 'club.bridge'; }
        if ($route === '/bridge/attendance-from-zkteco') { return $method === 'POST' ? 'club.bridge' : false; }
        if ($route === '/update-check') { return 'settings.view'; }
        return false;
    }
}

if (function_exists('add_action')) {
    add_action('init', array('WSM_Permissions', 'register_ticket_capabilities'), 5);
}
