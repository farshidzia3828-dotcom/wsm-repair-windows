<?php
/**
 * کارمندان، حضور و غیاب (اثر انگشت/دستی) و محاسبهٔ خودکار حقوق ماهانه.
 *
 * این ماژول کاملاً افزودنی است: به جریان‌های محافظت‌شدهٔ ورود پیامکی، تردد ورزشکاران
 * و تنظیمات پیامک دست نمی‌زند. داده‌ها در سه جدول اختصاصی نگهداری می‌شود و
 * ورودی‌های اثر انگشت از همان پل محلی ZKTeco خوانده می‌شوند.
 */
if (!defined('ABSPATH')) {
    exit;
}

class WSM_Staff_Payroll {

    const DB_OPTION = 'wsm_emp_payroll_db_version';
    const DB_VERSION = '1.0.1';
    const RULES_OPTION = 'wsm_emp_payroll_rules';
    const MICRO = 1000000;

    public static function boot() {
        add_action('init', array(__CLASS__, 'maybe_install'), 6);
    }

    /** اطمینان از آماده‌بودن جدول‌ها پیش از هر عملیات REST. */
    private static function ensure() {
        return self::maybe_install();
    }

    /* ---------------------------------------------------------------------
     * نصب جدول‌ها
     * ------------------------------------------------------------------- */

    public static function profiles_table() {
        global $wpdb;
        return $wpdb->prefix . 'wsm_emp_profiles';
    }

    public static function attendance_table() {
        global $wpdb;
        return $wpdb->prefix . 'wsm_emp_attendance';
    }

    public static function payroll_table() {
        global $wpdb;
        return $wpdb->prefix . 'wsm_emp_payroll';
    }

    public static function maybe_install() {
        global $wpdb;
        $tables = array(self::profiles_table(), self::attendance_table(), self::payroll_table());
        $missing = (string) get_option(self::DB_OPTION, '') !== self::DB_VERSION;
        if (!$missing) {
            foreach ($tables as $table) {
                $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
                if ($found !== $table) { $missing = true; break; }
            }
        }
        if (!$missing) { return true; }
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }
        $charset = $wpdb->get_charset_collate();
        $profiles = self::profiles_table();
        $attendance = self::attendance_table();
        $payroll = self::payroll_table();

        dbDelta("CREATE TABLE {$profiles} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            staff_id bigint(20) unsigned NOT NULL,
            device_user_id varchar(32) NOT NULL DEFAULT '',
            gender varchar(10) NOT NULL DEFAULT '',
            section varchar(20) NOT NULL DEFAULT 'general',
            percent_sections varchar(40) NOT NULL DEFAULT '',
            use_fixed tinyint(1) NOT NULL DEFAULT 0,
            fixed_amount decimal(20,6) NOT NULL DEFAULT 0,
            use_hourly tinyint(1) NOT NULL DEFAULT 0,
            hourly_rate decimal(20,6) NOT NULL DEFAULT 0,
            use_percent tinyint(1) NOT NULL DEFAULT 0,
            pool_weight decimal(12,4) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY staff_id (staff_id),
            KEY device_user_id (device_user_id),
            KEY section (section)
        ) {$charset};");

        dbDelta("CREATE TABLE {$attendance} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            staff_id bigint(20) unsigned NOT NULL,
            device_user_id varchar(32) NOT NULL DEFAULT '',
            direction varchar(8) NOT NULL DEFAULT 'in',
            event_key varchar(110) NOT NULL,
            event_id varchar(64) NOT NULL DEFAULT '',
            source varchar(20) NOT NULL DEFAULT 'manual',
            source_device_id bigint(20) unsigned NOT NULL DEFAULT 0,
            occurred_at datetime NOT NULL,
            work_date date NOT NULL,
            note varchar(190) NOT NULL DEFAULT '',
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_key (event_key),
            KEY staff_time (staff_id,occurred_at),
            KEY work_date (work_date)
        ) {$charset};");

        dbDelta("CREATE TABLE {$payroll} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            staff_id bigint(20) unsigned NOT NULL,
            section varchar(20) NOT NULL DEFAULT 'general',
            period char(7) NOT NULL,
            period_start date NOT NULL,
            period_end date NOT NULL,
            work_seconds bigint(20) unsigned NOT NULL DEFAULT 0,
            work_days int(10) unsigned NOT NULL DEFAULT 0,
            fixed_amount decimal(20,6) NOT NULL DEFAULT 0,
            hourly_rate decimal(20,6) NOT NULL DEFAULT 0,
            hourly_amount decimal(20,6) NOT NULL DEFAULT 0,
            percent_amount decimal(20,6) NOT NULL DEFAULT 0,
            revenue_base decimal(20,6) NOT NULL DEFAULT 0,
            pool_percent decimal(10,4) NOT NULL DEFAULT 0,
            pool_amount decimal(20,6) NOT NULL DEFAULT 0,
            pool_weight decimal(12,4) NOT NULL DEFAULT 1,
            pool_weight_total decimal(12,4) NOT NULL DEFAULT 0,
            gross decimal(20,6) NOT NULL DEFAULT 0,
            deductions decimal(20,6) NOT NULL DEFAULT 0,
            net decimal(20,6) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'draft',
            note varchar(255) NOT NULL DEFAULT '',
            details_json longtext NULL,
            calculated_by bigint(20) unsigned NOT NULL DEFAULT 0,
            calculated_at datetime NULL DEFAULT NULL,
            finalized_by bigint(20) unsigned NOT NULL DEFAULT 0,
            finalized_at datetime NULL DEFAULT NULL,
            paid_by bigint(20) unsigned NOT NULL DEFAULT 0,
            paid_at datetime NULL DEFAULT NULL,
            payment_note varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY staff_period (staff_id,period),
            KEY period (period),
            KEY status (status)
        ) {$charset};");

        update_option(self::DB_OPTION, self::DB_VERSION, false);
        return true;
    }

    /* ---------------------------------------------------------------------
     * ابزارهای عددی و تاریخ (بدون شناور برای پول)
     * ------------------------------------------------------------------- */

    private static function normalize_digits($value) {
        if (class_exists('WSM_Persian_Normalizer')) {
            $value = WSM_Persian_Normalizer::normalize((string) $value);
        } else {
            $value = strtr((string) $value, array(
                '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
                '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
            ));
        }
        return str_replace(array(',', '٬', ' ', '٫'), array('', '', '', '.'), (string) $value);
    }

    /** مبلغ غیرمنفی → واحد خرد (×۱٬۰۰۰٬۰۰۰) یا null. */
    private static function units($value, $max_whole = 1000000000000) {
        if (is_int($value)) { $value = (string) $value; }
        elseif (is_float($value)) { $value = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.'); }
        elseif (!is_scalar($value)) { return null; }
        $raw = trim(self::normalize_digits((string) $value));
        if ($raw === '') { return null; }
        if ($raw[0] === '-') { return null; }
        if (!preg_match('/^(\d+)(?:\.(\d{1,6}))?$/D', $raw, $parts)) { return null; }
        $whole = ltrim($parts[1], '0');
        if ($whole === '') { $whole = '0'; }
        if (strlen($whole) > 13 || (strlen($whole) === 13 && strcmp($whole, (string) $max_whole) > 0)) { return null; }
        $fraction = isset($parts[2]) ? str_pad($parts[2], 6, '0') : '000000';
        return ((int) $whole * self::MICRO) + (int) $fraction;
    }

    /** درصد ۰ تا ۱۰۰ با حداکثر ۴ رقم اعشار → واحد ۱e-4 درصد یا null. */
    private static function rate_units($value) {
        if (is_int($value) || is_float($value)) { $value = (string) $value; }
        if (!is_scalar($value)) { return null; }
        $raw = trim(self::normalize_digits((string) $value));
        if ($raw === '') { return null; }
        if (!preg_match('/^(\d+)(?:\.(\d{1,4}))?$/D', $raw, $parts)) { return null; }
        $whole = ltrim($parts[1], '0');
        if ($whole === '') { $whole = '0'; }
        if (strlen($whole) > 3 || (int) $whole > 100) { return null; }
        $fraction = isset($parts[2]) ? str_pad($parts[2], 4, '0') : '0000';
        $units = ((int) $whole * 10000) + (int) $fraction;
        return $units > 1000000 ? null : $units;
    }

    private static function rate_decimal($units) {
        $units = (int) $units;
        $whole = intdiv($units, 10000);
        $fraction = rtrim(str_pad((string) ($units % 10000), 4, '0', STR_PAD_LEFT), '0');
        return (string) $whole . ($fraction !== '' ? '.' . $fraction : '');
    }

    private static function weight_units($value) {
        if (is_int($value) || is_float($value)) { $value = (string) $value; }
        if (!is_scalar($value)) { return null; }
        $raw = trim(self::normalize_digits((string) $value));
        if ($raw === '') { return null; }
        if (!preg_match('/^(\d+)(?:\.(\d{1,4}))?$/D', $raw, $parts)) { return null; }
        $whole = ltrim($parts[1], '0');
        if ($whole === '') { $whole = '0'; }
        if (strlen($whole) > 4 || (int) $whole > 1000) { return null; }
        $fraction = isset($parts[2]) ? str_pad($parts[2], 4, '0') : '0000';
        return ((int) $whole * 10000) + (int) $fraction;
    }

    private static function weight_decimal($units) {
        return self::rate_decimal($units);
    }

    private static function dec($units) {
        $units = (int) $units;
        $negative = $units < 0;
        $absolute = abs($units);
        $whole = intdiv($absolute, self::MICRO);
        $fraction = rtrim(str_pad((string) ($absolute % self::MICRO), 6, '0', STR_PAD_LEFT), '0');
        return ($negative ? '-' : '') . $whole . ($fraction !== '' ? '.' . $fraction : '');
    }

    private static function currency_decimals() {
        if (function_exists('wc_get_price_decimals')) {
            return min(6, max(0, (int) wc_get_price_decimals()));
        }
        return 2;
    }

    /** گرد کردن واحد خرد به دقت پول سایت (نیم به بالا). */
    private static function round_units($units) {
        $units = (int) $units;
        $decimals = self::currency_decimals();
        $quantum = (int) pow(10, 6 - $decimals);
        if ($quantum <= 1) { return $units; }
        $negative = $units < 0;
        $absolute = abs($units);
        $rounded = intdiv($absolute + intdiv($quantum, 2), $quantum) * $quantum;
        return $negative ? -$rounded : $rounded;
    }

    /** مبلغ × درصد / ۱۰۰ با حساب صحیح. */
    private static function percent_units($amount_units, $rate_units) {
        $amount_units = (int) $amount_units;
        $rate_units = (int) $rate_units;
        $negative = $amount_units < 0;
        $absolute = abs($amount_units);
        $quotient = intdiv($absolute, self::MICRO);
        $remainder = $absolute % self::MICRO;
        $result = ($quotient * $rate_units) + intdiv(($remainder * $rate_units) + intdiv(self::MICRO, 2), self::MICRO);
        return $negative ? -$result : $result;
    }

    /** نرخ ساعتی × ثانیه‌ها / ۳۶۰۰ با گرد کردن نیم به بالا. */
    private static function hourly_amount_units($rate_units, $seconds) {
        $rate_units = max(0, (int) $rate_units);
        $seconds = max(0, (int) $seconds);
        if ($seconds === 0 || $rate_units === 0) { return 0; }
        $quotient = intdiv($rate_units, 3600);
        $remainder = $rate_units % 3600;
        if ($quotient <= intdiv(PHP_INT_MAX, $seconds)) {
            $total = ($quotient * $seconds) + intdiv(($remainder * $seconds) + 1800, 3600);
            return self::round_units($total);
        }
        return self::round_units((int) round($rate_units * ($seconds / 3600)));
    }

    private static function site_tz() {
        return function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
    }

    private static function now() {
        return current_time('mysql');
    }

    private static function today() {
        return current_time('Y-m-d');
    }

    private static function month_meta($month) {
        $month = is_scalar($month) ? trim((string) $month) : '';
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $month)) {
            return new WP_Error('wsm_emp_month_invalid', 'ماه انتخاب‌شده معتبر نیست (نمونه: 2026-12).', array('status' => 400));
        }
        try {
            $zone = self::site_tz();
            $start = new DateTimeImmutable($month . '-01 00:00:00', $zone);
            $end = $start->modify('last day of this month');
            $next = $start->modify('first day of next month');
        } catch (Exception $e) {
            return new WP_Error('wsm_emp_month_invalid', 'ماه انتخاب‌شده معتبر نیست.', array('status' => 400));
        }
        return array(
            'month' => $month,
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'next' => $next->format('Y-m-d'),
            'from' => $start->format('Y-m-d H:i:s'),
            'to' => $next->format('Y-m-d H:i:s'),
        );
    }

    private static function error($code, $message, $status = 400) {
        return new WP_Error($code, $message, array('status' => $status));
    }

    private static function body($request) {
        $json = $request->get_json_params();
        if (is_array($json)) { return $json; }
        $params = $request->get_body_params();
        return is_array($params) ? $params : array();
    }

    private static function canonical_device_uid($value) {
        if (!is_scalar($value)) { return ''; }
        $raw = trim(self::normalize_digits((string) $value));
        $raw = str_replace(' ', '', $raw);
        if ($raw === '') { return ''; }
        if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/D', $raw)) { return false; }
        if (ctype_digit($raw)) {
            $trimmed = ltrim($raw, '0');
            if ($trimmed === '') { return false; }
            $raw = $trimmed;
        }
        return $raw;
    }

    /* ---------------------------------------------------------------------
     * دسترسی‌ها
     * ------------------------------------------------------------------- */

    private static function is_admin() {
        return function_exists('current_user_can') && current_user_can('manage_options');
    }

    private static function has_perm($permission) {
        return class_exists('WSM_Permissions') && WSM_Permissions::has_current_permission($permission);
    }

    private static function manager_ids($rules) {
        if (!is_array($rules) || empty($rules['managers']) || !is_array($rules['managers'])) { return array(); }
        $ids = array();
        foreach ($rules['managers'] as $id) {
            $id = absint($id);
            if ($id > 0) { $ids[] = $id; }
        }
        return array_values(array_unique($ids));
    }

    private static function is_selected_manager($rules) {
        $uid = (int) get_current_user_id();
        return $uid > 0 && in_array($uid, self::manager_ids($rules), true);
    }

    private static function can_view($rules) {
        if (self::is_admin()) { return true; }
        foreach (array('club.staff.view','club.staff.manage','club.payroll.view','club.payroll.manage','club.payroll.mark_paid') as $permission) {
            if (self::has_perm($permission)) { return true; }
        }
        return self::is_selected_manager($rules);
    }

    private static function can_manage_employees($rules) {
        return self::is_admin() || self::has_perm('club.staff.manage') || self::is_selected_manager($rules);
    }

    private static function can_punch($rules) {
        if (self::is_admin()) { return true; }
        foreach (array('club.staff.manage','club.attendance.manage','club.attendance.checkin','club.attendance.checkout') as $permission) {
            if (self::has_perm($permission)) { return true; }
        }
        return self::is_selected_manager($rules);
    }

    /** چه کسی «مشخص می‌کند»: اگر فهرست مدیران تعیین شده باشد فقط آن‌ها (و مدیر کل). */
    private static function can_manage_payroll($rules) {
        if (self::is_admin()) { return true; }
        $ids = self::manager_ids($rules);
        if (!empty($ids)) { return self::is_selected_manager($rules); }
        return self::has_perm('club.payroll.manage') || self::has_perm('club.staff.manage');
    }

    private static function can_edit_rules($rules) {
        return self::is_admin() || self::has_perm('club.payroll.manage') || self::has_perm('club.staff.manage') || self::is_selected_manager($rules);
    }

    private static function forbidden($message = 'دسترسی به این بخش را ندارید.') {
        return self::error('wsm_emp_forbidden', $message, 403);
    }

    /* ---------------------------------------------------------------------
     * قوانین
     * ------------------------------------------------------------------- */

    private static function default_rules() {
        return array(
            'sections' => array(
                'men' => array('label' => 'آقایان', 'pool_percent' => '0', 'split_mode' => 'equal'),
                'women' => array('label' => 'بانوان', 'pool_percent' => '0', 'split_mode' => 'equal'),
            ),
            'managers' => array(),
        );
    }

    public static function rules() {
        $rules = self::default_rules();
        $stored = get_option(self::RULES_OPTION, array());
        if (is_array($stored)) {
            if (!empty($stored['sections']) && is_array($stored['sections'])) {
                foreach (array('men', 'women') as $key) {
                    if (!isset($stored['sections'][$key]) || !is_array($stored['sections'][$key])) { continue; }
                    $section = $stored['sections'][$key];
                    if (array_key_exists('pool_percent', $section)) {
                        $rate = self::rate_units($section['pool_percent']);
                        if ($rate !== null) { $rules['sections'][$key]['pool_percent'] = self::rate_decimal($rate); }
                    }
                    if (isset($section['split_mode']) && in_array($section['split_mode'], array('equal', 'weight'), true)) {
                        $rules['sections'][$key]['split_mode'] = $section['split_mode'];
                    }
                }
            }
            if (!empty($stored['managers']) && is_array($stored['managers'])) {
                foreach ($stored['managers'] as $id) {
                    $id = absint($id);
                    if ($id > 0 && get_userdata($id)) { $rules['managers'][] = $id; }
                }
                $rules['managers'] = array_values(array_unique($rules['managers']));
            }
        }
        return $rules;
    }

    /** فقط کاربران کارمند این افزونه (نه اعضا/مشتریان سایت) واجد انتخاب به‌عنوان مدیر حقوق هستند. */
    private static function is_app_employee($user) {
        if (!is_object($user) || empty($user->ID)) { return false; }
        $id = (int) $user->ID;
        if ((string) get_user_meta($id, 'wsm_app_deleted_at', true) !== '') { return false; }
        if ((string) get_user_meta($id, 'wsm_app_user_status', true) !== '' || (string) get_user_meta($id, 'wsm_app_role', true) !== '') { return true; }
        if (class_exists('WSM_Permissions') && WSM_Permissions::user_permissions_record($id) !== null) { return true; }
        $roles = is_array($user->roles) ? $user->roles : array();
        if (array_intersect($roles, array('administrator','shop_manager','wsm_cashier','wsm_reception','wsm_finance','wsm_staff','buffet_staff'))) { return true; }
        if (!empty($user->allcaps['manage_options']) || !empty($user->allcaps['manage_woocommerce'])) { return true; }
        return false;
    }

    private static function app_employee_role_label($user) {
        $id = (int) $user->ID;
        $presets = class_exists('WSM_Permissions') ? WSM_Permissions::presets() : array();
        $record = class_exists('WSM_Permissions') ? WSM_Permissions::user_permissions_record($id) : null;
        $preset = '';
        if (function_exists('user_can') && user_can($user, 'manage_options')) { $preset = 'super_admin'; }
        elseif (is_array($record) && !empty($record['preset'])) { $preset = (string) $record['preset']; }
        else {
            $preset = sanitize_key((string) get_user_meta($id, 'wsm_app_role', true));
            if ($preset === '') {
                $roles = is_array($user->roles) ? $user->roles : array();
                if (in_array('administrator', $roles, true) || !empty($user->allcaps['manage_options'])) { $preset = 'super_admin'; }
                elseif (in_array('shop_manager', $roles, true) || !empty($user->allcaps['manage_woocommerce'])) { $preset = 'store_manager'; }
            }
        }
        if (isset($presets[$preset]['label']) && is_scalar($presets[$preset]['label'])) { return (string) $presets[$preset]['label']; }
        return 'کارمند';
    }

    private static function users_payload() {
        $out = array();
        if (!function_exists('get_users')) { return $out; }
        $offset = 0;
        $batch_size = 200;
        do {
            $batch = (array) get_users(array('number' => $batch_size, 'offset' => $offset, 'orderby' => 'display_name', 'order' => 'ASC'));
            foreach ($batch as $user) {
                if (!self::is_app_employee($user)) { continue; }
                $id = (int) $user->ID;
                $out[] = array(
                    'id' => $id,
                    'name' => (string) (trim((string) ($user->display_name ?? '')) !== '' ? $user->display_name : $user->user_login),
                    'login' => (string) ($user->user_login ?? ''),
                    'roles' => array(self::app_employee_role_label($user)),
                    'role_label' => self::app_employee_role_label($user),
                    'status' => get_user_meta($id, 'wsm_app_user_status', true) === 'inactive' ? 'inactive' : 'active',
                );
            }
            $offset += count($batch);
        } while (count($batch) === $batch_size);
        return $out;
    }

    public static function rules_save_rest($request) {
        self::ensure();
        $rules = self::rules();
        if (!self::can_edit_rules($rules)) { return self::forbidden(); }
        $body = self::body($request);
        $next = $rules;
        if (isset($body['sections']) && is_array($body['sections'])) {
            foreach (array('men', 'women') as $key) {
                if (!isset($body['sections'][$key]) || !is_array($body['sections'][$key])) { continue; }
                $input = $body['sections'][$key];
                if (array_key_exists('pool_percent', $input)) {
                    $rate = self::rate_units($input['pool_percent']);
                    if ($rate === null) { return self::error('wsm_emp_rate_invalid', 'درصد سهم کارمندان باید عددی بین ۰ تا ۱۰۰ باشد.', 400); }
                    $next['sections'][$key]['pool_percent'] = self::rate_decimal($rate);
                }
                if (array_key_exists('split_mode', $input)) {
                    if (!in_array($input['split_mode'], array('equal', 'weight'), true)) {
                        return self::error('wsm_emp_split_invalid', 'روش تقسیم سهم کارمندان معتبر نیست.', 400);
                    }
                    $next['sections'][$key]['split_mode'] = $input['split_mode'];
                }
            }
        }
        if (array_key_exists('managers', $body)) {
            if (!self::is_admin()) {
                return self::forbidden('فقط مدیر کل می‌تواند تعیین کند چه کسی حقوق را مشخص می‌کند.');
            }
            if (!is_array($body['managers'])) { return self::error('wsm_emp_managers_invalid', 'فهرست مدیران حقوق معتبر نیست.', 400); }
            $managers = array();
            foreach ($body['managers'] as $id) {
                $id = absint($id);
                if ($id < 1) { continue; }
                $manager_user = get_userdata($id);
                if (!$manager_user || !self::is_app_employee($manager_user)) {
                    return self::error('wsm_emp_manager_invalid', 'فقط کاربران کارمند افزونه را می‌توان به‌عنوان مدیر حقوق انتخاب کرد.', 400);
                }
                if (!in_array($id, $managers, true)) { $managers[] = $id; }
            }
            $next['managers'] = $managers;
        }
        update_option(self::RULES_OPTION, $next, false);
        $readback = self::rules();
        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log('update', 'staff_payroll_rules', 0, 'قوانین حقوق کارمندان', $rules, $readback, 'success');
        }
        $month = self::month_meta(isset($body['month']) ? $body['month'] : $request->get_param('month'));
        if (is_wp_error($month)) { $month = self::month_meta(current_time('Y-m')); }
        $payload = self::build_overview($month, $readback);
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = 'قوانین حقوق ذخیره شد.';
        return $payload;
    }

    /* ---------------------------------------------------------------------
     * بخش‌های سهم درصدی کارمند
     * ------------------------------------------------------------------- */

    /**
     * ورودی: '' یا 'auto' (همان بخش خود کارمند)، 'men'، 'women'، 'both' یا 'men,women' (یا آرایه).
     * خروجی: '' (خودکار) یا 'men' / 'women' / 'men,women'؛ برای مقدار نامعتبر false.
     */
    private static function canonical_pool_sections($value) {
        if (is_array($value)) {
            $parts = array();
            foreach ($value as $item) { $parts[] = is_scalar($item) ? (string) $item : ''; }
            $value = implode(',', $parts);
        }
        if (!is_scalar($value)) { return false; }
        $raw = strtolower(trim((string) $value));
        if ($raw === '' || $raw === 'auto' || $raw === 'default' || $raw === 'same') { return ''; }
        if ($raw === 'both' || $raw === 'all') { return 'men,women'; }
        $tokens = preg_split('/[\s,،+]+/u', $raw);
        $has_men = false;
        $has_women = false;
        foreach ((array) $tokens as $token) {
            $token = trim((string) $token);
            if ($token === '') { continue; }
            if ($token === 'men' || $token === 'male') { $has_men = true; }
            elseif ($token === 'women' || $token === 'female') { $has_women = true; }
            elseif ($token === 'both' || $token === 'all') { $has_men = true; $has_women = true; }
            else { return false; }
        }
        $out = array();
        if ($has_men) { $out[] = 'men'; }
        if ($has_women) { $out[] = 'women'; }
        return implode(',', $out);
    }

    /** فهرست بخش‌هایی که کارمند از استخر درصدی آن‌ها سهم می‌گیرد؛ خالی یعنی هیچ‌کدام. */
    private static function effective_pool_sections($employee) {
        $raw = isset($employee['percent_sections']) ? $employee['percent_sections'] : '';
        $canon = self::canonical_pool_sections($raw);
        if ($canon === false || $canon === '') {
            $section = isset($employee['section']) ? (string) $employee['section'] : '';
            $canon = in_array($section, array('men', 'women'), true) ? $section : '';
        }
        return $canon === '' ? array() : explode(',', $canon);
    }

    /* ---------------------------------------------------------------------
     * کارمندان
     * ------------------------------------------------------------------- */

    public static function employees() {
        global $wpdb;
        $staff = WSM_Club::table('staff');
        $profiles = self::profiles_table();
        $rows = $wpdb->get_results("SELECT s.*, p.id AS profile_id, p.device_user_id, p.gender, p.section, p.percent_sections, p.use_fixed, p.fixed_amount, p.use_hourly, p.hourly_rate, p.use_percent, p.pool_weight FROM {$staff} s LEFT JOIN {$profiles} p ON p.staff_id = s.id ORDER BY s.status ASC, s.name ASC, s.id ASC");
        if (!empty($wpdb->last_error)) { return array(); }
        $out = array();
        foreach ((array) $rows as $row) {
            $base = self::units(isset($row->base_amount) ? $row->base_amount : '0');
            if ($base === null) { $base = 0; }
            $has_profile = !empty($row->profile_id);
            $gender = $has_profile ? (string) $row->gender : '';
            $section = $has_profile ? (string) $row->section : '';
            if (!in_array($section, array('men','women','general'), true) || $section === '') {
                $section = $gender === 'male' ? 'men' : ($gender === 'female' ? 'women' : 'general');
            }
            if ($has_profile) {
                $use_fixed = !empty($row->use_fixed) ? 1 : 0;
                $fixed_amount = (string) $row->fixed_amount;
                $use_hourly = !empty($row->use_hourly) ? 1 : 0;
                $hourly_rate = (string) $row->hourly_rate;
                $use_percent = !empty($row->use_percent) ? 1 : 0;
                $pool_weight = (string) $row->pool_weight;
                $device_user_id = (string) $row->device_user_id;
                $percent_sections = self::canonical_pool_sections(isset($row->percent_sections) ? (string) $row->percent_sections : '');
                if ($percent_sections === false) { $percent_sections = ''; }
            } else {
                $type = isset($row->compensation_type) ? (string) $row->compensation_type : 'monthly';
                $use_fixed = ($type !== 'hourly' && $base > 0) ? 1 : 0;
                $use_hourly = ($type === 'hourly' && $base > 0) ? 1 : 0;
                $fixed_amount = $use_fixed ? self::dec($base) : '0';
                $hourly_rate = $use_hourly ? self::dec($base) : '0';
                $use_percent = 0;
                $pool_weight = '1';
                $device_user_id = '';
                $percent_sections = '';
            }
            $out[] = array(
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'phone' => (string) $row->phone,
                'role' => (string) $row->role,
                'status' => (string) $row->status,
                'notes' => (string) $row->notes,
                'compensation_type' => (string) $row->compensation_type,
                'section' => $section,
                'gender' => in_array($gender, array('male','female',''), true) ? $gender : '',
                'device_user_id' => $device_user_id,
                'use_fixed' => $use_fixed,
                'fixed_amount' => $use_fixed ? $fixed_amount : '0',
                'use_hourly' => $use_hourly,
                'hourly_rate' => $use_hourly ? $hourly_rate : '0',
                'use_percent' => $use_percent,
                'pool_weight' => $pool_weight,
                'percent_sections' => $percent_sections,
                'has_profile' => $has_profile,
            );
        }
        return $out;
    }

    public static function employee_save_rest($request) {
        global $wpdb;
        self::ensure();
        $rules = self::rules();
        if (!self::can_manage_employees($rules)) { return self::forbidden(); }
        $body = self::body($request);
        if (!is_array($body)) { return self::error('wsm_emp_invalid', 'اطلاعات کارمند معتبر نیست.', 400); }

        $id = isset($body['id']) ? absint($body['id']) : 0;
        $staff_table = WSM_Club::table('staff');
        $before = null;
        if ($id > 0) {
            $before = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$staff_table} WHERE id=%d", $id));
            if (!$before) { return self::error('wsm_emp_missing', 'کارمند پیدا نشد.', 404); }
        }

        $name = isset($body['name']) && is_scalar($body['name']) ? sanitize_text_field((string) $body['name']) : ($before ? (string) $before->name : '');
        $name = function_exists('mb_substr') ? mb_substr($name, 0, 160, 'UTF-8') : substr($name, 0, 160);
        if ($name === '') { return self::error('wsm_emp_name_required', 'نام کارمند الزامی است.', 400); }
        $phone = isset($body['phone']) && is_scalar($body['phone']) ? sanitize_text_field((string) $body['phone']) : ($before ? (string) $before->phone : '');
        $phone = function_exists('mb_substr') ? mb_substr($phone, 0, 40, 'UTF-8') : substr($phone, 0, 40);
        $role = isset($body['role']) && is_scalar($body['role']) ? sanitize_text_field((string) $body['role']) : ($before ? (string) $before->role : '');
        $role = function_exists('mb_substr') ? mb_substr($role, 0, 100, 'UTF-8') : substr($role, 0, 100);
        $status = isset($body['status']) && in_array($body['status'], array('active','inactive'), true) ? $body['status'] : ($before ? (string) $before->status : 'active');
        $notes = isset($body['notes']) && is_scalar($body['notes']) ? sanitize_textarea_field((string) $body['notes']) : ($before ? (string) $before->notes : '');

        $section = isset($body['section']) && in_array($body['section'], array('men','women','general'), true) ? $body['section'] : 'general';
        $gender = isset($body['gender']) && in_array($body['gender'], array('male','female',''), true) ? $body['gender'] : '';
        $device_user_id = self::canonical_device_uid(isset($body['device_user_id']) ? $body['device_user_id'] : '');
        if ($device_user_id === false) {
            return self::error('wsm_emp_device_uid_invalid', 'شناسهٔ اثر انگشت باید فقط رقم یا حروف انگلیسی (حداکثر ۳۲ نویسه) باشد.', 400);
        }
        if ($device_user_id !== '') {
            $profiles = self::profiles_table();
            $duplicate = $wpdb->get_var($wpdb->prepare("SELECT staff_id FROM {$profiles} WHERE device_user_id=%s AND staff_id<>%d LIMIT 1", $device_user_id, $id));
            if ($duplicate) { return self::error('wsm_emp_device_uid_duplicate', 'این شناسهٔ اثر انگشت قبلاً برای کارمند دیگری ثبت شده است.', 409); }
        }

        $use_fixed = !empty($body['use_fixed']) ? 1 : 0;
        $fixed_units = self::units(isset($body['fixed_amount']) ? $body['fixed_amount'] : '0');
        if ($fixed_units === null) { return self::error('wsm_emp_fixed_invalid', 'حقوق ثابت باید مبلغ نامنفی باشد.', 400); }
        $use_hourly = !empty($body['use_hourly']) ? 1 : 0;
        $hourly_units = self::units(isset($body['hourly_rate']) ? $body['hourly_rate'] : '0');
        if ($hourly_units === null) { return self::error('wsm_emp_hourly_invalid', 'حقوق ساعتی باید مبلغ نامنفی باشد.', 400); }
        $use_percent = !empty($body['use_percent']) ? 1 : 0;
        $weight_units = self::weight_units(isset($body['pool_weight']) && $body['pool_weight'] !== '' ? $body['pool_weight'] : '1');
        if ($weight_units === null || $weight_units < 0) { return self::error('wsm_emp_weight_invalid', 'ضریب سهم از استخر باید عددی بین ۰ تا ۱۰۰۰ باشد.', 400); }

        // بخش‌هایی که سهم درصدی از استخر آن‌ها گرفته می‌شود: '' یعنی همان بخش خود کارمند.
        $profiles = self::profiles_table();
        $existing_profile = $id > 0 ? $wpdb->get_var($wpdb->prepare("SELECT id FROM {$profiles} WHERE staff_id=%d", $id)) : null;
        if (array_key_exists('percent_sections', $body)) {
            $percent_sections = self::canonical_pool_sections($body['percent_sections']);
            if ($percent_sections === false) {
                return self::error('wsm_emp_percent_sections_invalid', 'بخش سهم درصدی باید فقط آقایان، بانوان یا هر دو باشد.', 400);
            }
        } elseif ($existing_profile) {
            $stored_ps = $wpdb->get_var($wpdb->prepare("SELECT percent_sections FROM {$profiles} WHERE staff_id=%d", $id));
            $percent_sections = self::canonical_pool_sections((string) $stored_ps);
            if ($percent_sections === false) { $percent_sections = ''; }
        } else {
            $percent_sections = '';
        }

        // هم‌خوانی با فیلدهای قدیمی جدول کارکنان (تب قبلی) تا داده تکراری/گمراه نشود.
        $base_units = $use_fixed ? $fixed_units : ($use_hourly ? $hourly_units : 0);
        $comp_type = ($use_hourly && !$use_fixed) ? 'hourly' : 'monthly';
        $now = self::now();
        $row = array(
            'name' => $name,
            'phone' => $phone,
            'role' => $role,
            'compensation_type' => $comp_type,
            'base_amount' => self::dec($base_units),
            'status' => $status,
            'notes' => $notes,
            'updated_at' => $now,
        );
        if ($id > 0) {
            $ok = $wpdb->update($staff_table, $row, array('id' => $id));
            if ($ok === false) { return self::error('wsm_emp_save_failed', 'ذخیرهٔ کارمند انجام نشد.', 500); }
        } else {
            $row['created_at'] = $now;
            if ($wpdb->insert($staff_table, $row) === false) { return self::error('wsm_emp_save_failed', 'ثبت کارمند انجام نشد.', 500); }
            $id = (int) $wpdb->insert_id;
            if ($id < 1) { return self::error('wsm_emp_save_failed', 'ثبت کارمند انجام نشد.', 500); }
        }

        $prep = array(
            'device_user_id' => $device_user_id,
            'gender' => $gender,
            'section' => $section,
            'percent_sections' => $percent_sections,
            'use_fixed' => $use_fixed,
            'fixed_amount' => self::dec($fixed_units),
            'use_hourly' => $use_hourly,
            'hourly_rate' => self::dec($hourly_units),
            'use_percent' => $use_percent,
            'pool_weight' => self::weight_decimal($weight_units),
            'updated_at' => $now,
        );
        if ($existing_profile) {
            $ok = $wpdb->update($profiles, $prep, array('staff_id' => $id));
            if ($ok === false) { return self::error('wsm_emp_save_failed', 'ذخیرهٔ تنظیمات حقوق کارمند انجام نشد.', 500); }
        } else {
            $prep['staff_id'] = $id;
            $prep['created_at'] = $now;
            if ($wpdb->insert($profiles, $prep) === false) { return self::error('wsm_emp_save_failed', 'ذخیرهٔ تنظیمات حقوق کارمند انجام نشد.', 500); }
        }

        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log($before ? 'update' : 'create', 'staff_payroll_employee', $id, $name, $before ? array('status' => $before->status) : '', array('status' => $status, 'section' => $section, 'fixed' => $prep['fixed_amount'], 'hourly' => $prep['hourly_rate'], 'percent' => $use_percent), 'success');
        }
        if (class_exists('WSM_Club') && method_exists('WSM_Club', 'invalidate_overview_cache')) {
            WSM_Club::invalidate_overview_cache();
        }

        $month = self::month_meta(isset($body['month']) ? $body['month'] : $request->get_param('month'));
        if (is_wp_error($month)) { $month = self::month_meta(current_time('Y-m')); }
        $payload = self::build_overview($month, self::rules());
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = 'اطلاعات کارمند ذخیره شد.';
        $payload['saved_id'] = $id;
        return $payload;
    }

    /** حذف کامل کارمند: پروفایل حقوق، ترددها، فیش‌های حقوق و ردیف کارمند. */
    public static function employee_delete_rest($request) {
        global $wpdb;
        self::ensure();
        $rules = self::rules();
        if (!self::can_manage_employees($rules)) { return self::forbidden(); }
        $id = absint($request->get_param('id'));
        $staff_table = WSM_Club::table('staff');
        $staff = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$staff_table} WHERE id=%d", $id)) : null;
        if (!$staff) { return self::error('wsm_emp_missing', 'کارمند پیدا نشد.', 404); }
        $payroll = self::payroll_table();
        $paid = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$payroll} WHERE staff_id=%d AND status='paid'", $id));
        $force = !empty($request->get_param('force')) && (self::is_admin() || self::is_selected_manager($rules));
        if ($paid > 0 && !$force) {
            return self::error('wsm_emp_delete_paid', 'این کارمند فیش پرداخت‌شده دارد. برای حذف کامل، تأیید مدیر لازم است.', 409);
        }
        $wpdb->delete(self::profiles_table(), array('staff_id' => $id), array('%d'));
        $wpdb->delete(self::attendance_table(), array('staff_id' => $id), array('%d'));
        $wpdb->delete($payroll, array('staff_id' => $id), array('%d'));
        $ok = $wpdb->delete($staff_table, array('id' => $id), array('%d'));
        if ($ok === false) { return self::error('wsm_emp_delete_failed', 'حذف کارمند انجام نشد.', 500); }
        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log('delete', 'staff_payroll_employee', $id, (string) $staff->name, $staff, '', 'success');
        }
        if (class_exists('WSM_Club') && method_exists('WSM_Club', 'invalidate_overview_cache')) {
            WSM_Club::invalidate_overview_cache();
        }
        $month = self::month_meta($request->get_param('month') !== null && $request->get_param('month') !== '' ? $request->get_param('month') : current_time('Y-m'));
        if (is_wp_error($month)) { $month = self::month_meta(current_time('Y-m')); }
        $payload = self::build_overview($month, self::rules());
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = 'کارمند و همهٔ سوابق او حذف شد.';
        return $payload;
    }

    /* ---------------------------------------------------------------------
     * حضور و غیاب
     * ------------------------------------------------------------------- */

    private static function parse_site_datetime($value, $future_grace = 3600) {
        if (!is_scalar($value)) { return null; }
        $raw = trim(self::normalize_digits((string) $value));
        if ($raw === '') { return null; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $raw)) { $raw .= ' 00:00:00'; }
        $raw = str_replace('T', ' ', $raw);
        try {
            $zone = self::site_tz();
            $instant = new DateTimeImmutable($raw, $zone);
            $errors = DateTimeImmutable::getLastErrors();
            if (is_array($errors) && (!empty($errors['warning_count']) || !empty($errors['error_count']))) { return null; }
            if ($instant->getTimestamp() > time() + $future_grace) { return null; }
            return $instant->setTimezone($zone)->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }

    private static function insert_punch($staff_id, $direction, $occurred_at, $source, $event_key, $event_id, $device_user_id, $device_id, $note, $created_by) {
        global $wpdb;
        $table = self::attendance_table();
        $now = self::now();
        $wpdb->last_error = '';
        $sql = $wpdb->prepare(
            "INSERT IGNORE INTO {$table} (staff_id,device_user_id,direction,event_key,event_id,source,source_device_id,occurred_at,work_date,note,created_by,created_at) VALUES (%d,%s,%s,%s,%s,%s,%d,%s,%s,%s,%d,%s)",
            $staff_id, $device_user_id, $direction, $event_key, $event_id, $source, $device_id, $occurred_at, substr($occurred_at, 0, 10), $note, $created_by, $now
        );
        $inserted = $wpdb->query($sql);
        if ($inserted === false) { return new WP_Error('wsm_emp_punch_failed', 'ثبت تردد کارمند انجام نشد.', array('status' => 500)); }
        return array('inserted' => (int) $inserted, 'id' => $inserted ? (int) $wpdb->insert_id : 0);
    }

    /** ورود/خروج دستی یا خودکار (اگر جهت خالی باشد، بر اساس آخرین تردد تعیین می‌شود). */
    public static function punch_rest($request) {
        global $wpdb;
        self::ensure();
        $rules = self::rules();
        if (!self::can_punch($rules)) { return self::forbidden(); }
        $body = self::body($request);
        $staff_id = absint(isset($body['staff_id']) ? $body['staff_id'] : 0);
        $staff = $staff_id ? $wpdb->get_row($wpdb->prepare('SELECT id,name,status FROM ' . WSM_Club::table('staff') . ' WHERE id=%d', $staff_id)) : null;
        if (!$staff) { return self::error('wsm_emp_missing', 'کارمند پیدا نشد.', 404); }
        $direction = isset($body['direction']) ? strtolower(trim((string) $body['direction'])) : '';
        if (!in_array($direction, array('', 'in', 'out'), true)) { return self::error('wsm_emp_direction_invalid', 'جهت تردد باید ورود یا خروج باشد.', 400); }
        $occurred_at = array_key_exists('occurred_at', $body) && $body['occurred_at'] !== '' ? self::parse_site_datetime($body['occurred_at']) : self::now();
        if ($occurred_at === null) { return self::error('wsm_emp_time_invalid', 'زمان تردد معتبر نیست یا در آینده است.', 400); }
        $table = self::attendance_table();
        if ($direction === '') {
            $last = $wpdb->get_var($wpdb->prepare("SELECT direction FROM {$table} WHERE staff_id=%d AND occurred_at<=%s ORDER BY occurred_at DESC,id DESC LIMIT 1", $staff_id, $occurred_at));
            $direction = (string) $last === 'in' ? 'out' : 'in';
        }
        $note = isset($body['note']) && is_scalar($body['note']) ? sanitize_text_field((string) $body['note']) : '';
        $note = function_exists('mb_substr') ? mb_substr($note, 0, 190, 'UTF-8') : substr($note, 0, 190);
        $event_key = 'manual:' . wp_generate_uuid4();
        $result = self::insert_punch($staff_id, $direction, $occurred_at, 'manual', $event_key, '', '', 0, $note, get_current_user_id());
        if (is_wp_error($result)) { return $result; }
        if (!$result['inserted']) { return self::error('wsm_emp_punch_failed', 'ثبت تردد کارمند انجام نشد.', 500); }
        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log('create', 'staff_attendance', $result['id'], (string) $staff->name, '', array('direction' => $direction, 'occurred_at' => $occurred_at, 'source' => 'manual'), 'success');
        }
        $month = self::month_meta(substr($occurred_at, 0, 7));
        if (is_wp_error($month)) { $month = self::month_meta(current_time('Y-m')); }
        $payload = self::build_overview($month, $rules);
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = ($direction === 'in' ? 'ورود ' : 'خروج ') . $staff->name . ' ثبت شد.';
        return $payload;
    }

    public static function punch_delete_rest($request) {
        global $wpdb;
        self::ensure();
        $rules = self::rules();
        if (!self::can_punch($rules)) { return self::forbidden(); }
        $id = absint($request->get_param('id'));
        $table = self::attendance_table();
        $row = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", $id)) : null;
        if (!$row) { return self::error('wsm_emp_punch_missing', 'تردد پیدا نشد.', 404); }
        if ((string) $row->source !== 'manual' && !self::is_admin()) {
            return self::forbidden('حذف تردد دستگاهی فقط توسط مدیر کل مجاز است.');
        }
        $deleted = $wpdb->delete($table, array('id' => $id), array('%d'));
        if ($deleted === false) { return self::error('wsm_emp_punch_delete_failed', 'حذف تردد انجام نشد.', 500); }
        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log('delete', 'staff_attendance', $id, 'تردد کارمند #' . $id, $row, '', 'success');
        }
        $payload = self::build_overview(self::month_meta(substr((string) $row->occurred_at, 0, 7)), $rules);
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = 'تردد حذف شد.';
        return $payload;
    }

    /**
     * ثبت رخدادهای اثر انگشت که از پل محلی ZKTeco آمده‌اند.
     * فقط کارمندانی که شناسهٔ دستگاه برایشان ثبت شده ثبت می‌شوند؛ ورزشکاران دست‌نخورده می‌مانند.
     */
    public static function ingest_bridge_events($data, $device_id = 0) {
        global $wpdb;
        if (!isset($data['events']) || !is_array($data['events'])) { return 0; }
        self::maybe_install();
        $device_id = absint($device_id);
        $profiles = self::profiles_table();
        $table = self::attendance_table();
        $saved = 0;
        $events = array_slice(array_values($data['events']), 0, 100);
        foreach ($events as $event) {
            if (!is_array($event)) { continue; }
            $uid = self::canonical_device_uid(isset($event['device_user_id']) ? $event['device_user_id'] : '');
            if ($uid === '' || $uid === false) { continue; }
            $event_id = isset($event['event_id']) && is_scalar($event['event_id']) ? strtolower(trim((string) $event['event_id'])) : '';
            if (!preg_match('/^[a-f0-9]{64}$/D', $event_id)) { continue; }
            $direction = isset($event['direction']) ? strtolower(trim((string) $event['direction'])) : 'in';
            if (!in_array($direction, array('in','out'), true)) { continue; }
            $occurred_at = self::parse_site_datetime(isset($event['timestamp']) ? $event['timestamp'] : '', DAY_IN_SECONDS);
            if ($occurred_at === null) { continue; }
            $staff_id = (int) $wpdb->get_var($wpdb->prepare("SELECT staff_id FROM {$profiles} WHERE device_user_id=%s LIMIT 1", $uid));
            if ($staff_id < 1) { continue; }
            $event_key = 'zk:' . $device_id . ':' . $event_id;
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE event_key=%s LIMIT 1", $event_key));
            if ($exists) { continue; }
            $result = self::insert_punch($staff_id, $direction, $occurred_at, 'fingerprint', $event_key, $event_id, $uid, $device_id, '', 0);
            if (!is_wp_error($result) && !empty($result['inserted'])) { $saved++; }
        }
        return $saved;
    }

    /** خلاصهٔ سشن‌های حضور یک کارمند در یک ماه (جفت‌کردن ورود/خروج). */
    private static function attendance_stats($staff_id, $meta, $punches = null) {
        global $wpdb;
        $zone = self::site_tz();
        $month_start = new DateTimeImmutable($meta['start'] . ' 00:00:00', $zone);
        $month_end = new DateTimeImmutable($meta['next'] . ' 00:00:00', $zone);
        if ($punches === null) {
            $table = self::attendance_table();
            $from = $month_start->modify('-1 day')->format('Y-m-d H:i:s');
            $to = $month_end->modify('+1 day')->format('Y-m-d H:i:s');
            $punches = $wpdb->get_results($wpdb->prepare("SELECT direction,occurred_at FROM {$table} WHERE staff_id=%d AND occurred_at>=%s AND occurred_at<%s ORDER BY occurred_at ASC,id ASC", $staff_id, $from, $to));
        }
        $sessions = array();
        $open = null;
        foreach ((array) $punches as $punch) {
            try { $at = new DateTimeImmutable((string) $punch->occurred_at, $zone); } catch (Exception $e) { continue; }
            $direction = (string) $punch->direction;
            if ($direction === 'in') {
                if ($open === null) { $open = $at; }
            } elseif ($direction === 'out' && $open !== null) {
                $seconds = $at->getTimestamp() - $open->getTimestamp();
                if ($seconds < 0) { $open = null; continue; }
                if ($seconds > 24 * 3600) { $seconds = 24 * 3600; $at = DateTimeImmutable::createFromFormat('U', $open->getTimestamp() + $seconds); $at = $at->setTimezone($zone); }
                $sessions[] = array($open, $at);
                $open = null;
            }
        }
        // سشن باز: تا «اکنون» فقط برای ماه جاری و حداکثر ۱۶ ساعت محاسبه می‌شود تا حضور در حال انجام دیده شود.
        if ($open !== null) {
            $now = new DateTimeImmutable('now', $zone);
            $end = $now->getTimestamp() < $open->getTimestamp() ? $open : $now;
            $seconds = $end->getTimestamp() - $open->getTimestamp();
            if ($seconds > 16 * 3600) { $seconds = 16 * 3600; }
            $sessions[] = array($open, $open->modify('+' . $seconds . ' seconds'), true);
        }
        $items = array();
        $total = 0;
        $days = array();
        foreach ($sessions as $session) {
            $start = $session[0]; $end = $session[1];
            if ($end <= $month_start || $start >= $month_end) { continue; }
            $clip_start = $start < $month_start ? $month_start : $start;
            $clip_end = $end > $month_end ? $month_end : $end;
            $seconds = max(0, $clip_end->getTimestamp() - $clip_start->getTimestamp());
            if ($seconds <= 0) { continue; }
            $total += $seconds;
            $items[] = array(
                'in' => $start->format('Y-m-d H:i:s'),
                'out' => !empty($session[2]) ? '' : $end->format('Y-m-d H:i:s'),
                'seconds' => $seconds,
                'ongoing' => !empty($session[2]),
            );
            $cursor = new DateTimeImmutable($clip_start->format('Y-m-d') . ' 00:00:00', $zone);
            $last_day = $clip_end->format('Y-m-d');
            $guard = 0;
            while ($cursor->format('Y-m-d') <= $last_day && $guard < 40) {
                $days[$cursor->format('Y-m-d')] = true;
                $cursor = $cursor->modify('+1 day');
                $guard++;
            }
        }
        return array('seconds' => $total, 'hours' => round($total / 3600, 2), 'days' => count($days), 'sessions' => $items);
    }

    private static function staff_states() {
        global $wpdb;
        $table = self::attendance_table();
        $rows = $wpdb->get_results("SELECT a.staff_id, a.direction, a.occurred_at FROM {$table} a INNER JOIN (SELECT staff_id, MAX(id) AS mid FROM {$table} GROUP BY staff_id) x ON x.mid = a.id");
        $states = array();
        foreach ((array) $rows as $row) {
            $states[(int) $row->staff_id] = array('direction' => (string) $row->direction, 'occurred_at' => (string) $row->occurred_at);
        }
        return $states;
    }

    /* ---------------------------------------------------------------------
     * محاسبهٔ حقوق
     * ------------------------------------------------------------------- */

    private static function section_revenues($meta) {
        global $wpdb;
        $payments = WSM_Club::table('payments');
        $members = WSM_Club::table('members');
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT LOWER(TRIM(COALESCE(m.gender,''))) AS g, COALESCE(SUM(p.amount),0) AS total FROM {$payments} p INNER JOIN {$members} m ON m.id = p.member_id WHERE p.status=%s AND p.paid_at>=%s AND p.paid_at<%s GROUP BY LOWER(TRIM(COALESCE(m.gender,'')))",
            'paid', $meta['from'], $meta['to']
        ));
        $revenue = array('men' => 0, 'women' => 0);
        if (empty($wpdb->last_error)) {
            foreach ((array) $rows as $row) {
                $units = self::units((string) $row->total);
                if ($units === null) { $units = 0; }
                if ((string) $row->g === 'male') { $revenue['men'] += $units; }
                elseif ((string) $row->g === 'female') { $revenue['women'] += $units; }
            }
        }
        return $revenue;
    }

    /**
     * محاسبهٔ زندهٔ حقوق برای همهٔ کارمندان فعال.
     * خروجی: map staff_id => اجزای حقوق (واحد خرد) + خلاصهٔ بخش‌ها.
     */
    private static function compute_salary($employees, $rules, $revenues) {
        $active = array();
        foreach ($employees as $employee) {
            if ((string) $employee['status'] === 'active') { $active[] = $employee; }
        }
        $shares = array(); // staff_id => percent amount units
        $section_stats = array();
        foreach (array('men','women') as $section) {
            $section_rules = $rules['sections'][$section];
            $percent_units = self::rate_units($section_rules['pool_percent']);
            if ($percent_units === null) { $percent_units = 0; }
            $revenue_units = isset($revenues[$section]) ? (int) $revenues[$section] : 0;
            $pool_units = self::round_units(self::percent_units($revenue_units, $percent_units));
            $eligible = array();
            foreach ($active as $employee) {
                if (empty($employee['use_percent'])) { continue; }
                $pool_sections = self::effective_pool_sections($employee);
                if (in_array($section, $pool_sections, true)) { $eligible[] = $employee; }
            }
            $use_weight = $section_rules['split_mode'] === 'weight';
            $weights = array();
            $total_weight = 0;
            foreach ($eligible as $employee) {
                $weight = $use_weight ? self::weight_units($employee['pool_weight']) : 10000;
                if ($weight === null) { $weight = 10000; }
                if ($use_weight && $weight <= 0) { $weight = 0; }
                $weights[(int) $employee['id']] = $weight;
                $total_weight += $weight;
            }
            $distributed = 0;
            $count = count($eligible);
            $last_positive = null;
            foreach ($eligible as $employee) {
                $employee_id = (int) $employee['id'];
                $weight = $weights[$employee_id];
                $share = 0;
                if ($total_weight > 0 && $weight > 0) {
                    $q = intdiv($pool_units, $total_weight);
                    $r = $pool_units % $total_weight;
                    // تقسیم مرحله‌ای برای جلوگیری از سرریز عدد صحیح.
                    $raw = ($q * $weight) + intdiv(($r * $weight) + intdiv($total_weight, 2), $total_weight);
                    $share = self::round_units($raw);
                    $last_positive = $employee_id;
                }
                $shares[$employee_id] = (isset($shares[$employee_id]) ? $shares[$employee_id] : 0) + $share;
                $distributed += $share;
            }
            // باقی‌ماندهٔ گرد کردن به آخرین کارمند دارای ضریب مثبت داده می‌شود تا جمع دقیقاً برابر استخر باشد.
            if ($last_positive !== null) {
                $diff = $pool_units - $distributed;
                if ($diff !== 0) {
                    $shares[$last_positive] = max(0, $shares[$last_positive] + $diff);
                    $distributed += $diff;
                }
            }
            $section_stats[$section] = array(
                'revenue_units' => $revenue_units,
                'pool_percent' => self::rate_decimal($percent_units),
                'pool_units' => $pool_units,
                'eligible_count' => $count,
                'weight_total' => $total_weight,
                'distributed_units' => $distributed,
                'split_mode' => $section_rules['split_mode'],
                'employee_count' => 0,
            );
        }
        $result = array();
        foreach ($active as $employee) {
            $id = (int) $employee['id'];
            $fixed_units = !empty($employee['use_fixed']) ? self::round_units((int) self::units($employee['fixed_amount'])) : 0;
            $hourly_rate_units = !empty($employee['use_hourly']) ? (int) self::units($employee['hourly_rate']) : 0;
            $percent_amount = isset($shares[$id]) ? (int) $shares[$id] : 0;
            $result[$id] = array(
                'fixed_units' => $fixed_units,
                'hourly_rate_units' => $hourly_rate_units,
                'hourly_units' => 0, // بعد از محاسبهٔ ثانیه‌ها پر می‌شود
                'percent_units' => $percent_amount,
                'section' => $employee['section'],
            );
            if (isset($section_stats[$employee['section']])) { $section_stats[$employee['section']]['employee_count']++; }
        }
        return array('rows' => $result, 'sections' => $section_stats, 'active' => $active);
    }

    private static function payroll_rows_for_month($month) {
        global $wpdb;
        $table = self::payroll_table();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE period=%s", $month));
        $map = array();
        foreach ((array) $rows as $row) { $map[(int) $row->staff_id] = $row; }
        return $map;
    }

    private static function build_overview($meta, $rules) {
        global $wpdb;
        self::ensure();
        if (is_wp_error($meta)) { return $meta; }
        $employees = self::employees();
        $revenues = self::section_revenues($meta);
        $states = self::staff_states();
        $saved = self::payroll_rows_for_month($meta['month']);
        $computed = self::compute_salary($employees, $rules, $revenues);
        $attendance_table = self::attendance_table();
        $today = self::today();
        $today_rows = $wpdb->get_results($wpdb->prepare("SELECT a.id,a.staff_id,a.direction,a.occurred_at,a.source,a.note,s.name AS staff_name FROM {$attendance_table} a LEFT JOIN " . WSM_Club::table('staff') . " s ON s.id=a.staff_id WHERE a.work_date=%s ORDER BY a.occurred_at DESC,a.id DESC LIMIT 200", $today));

        $out_employees = array();
        $totals = array('active_employees' => 0, 'inside_now' => 0, 'month_seconds' => 0, 'month_hours' => 0, 'gross_units' => 0, 'net_units' => 0, 'paid_units' => 0, 'final_units' => 0, 'draft_units' => 0, 'paid_count' => 0, 'final_count' => 0);
        foreach ($employees as $employee) {
            $id = (int) $employee['id'];
            $stats = self::attendance_stats($id, $meta);
            $state = isset($states[$id]) ? $states[$id] : null;
            $inside = $state && $state['direction'] === 'in';
            $is_active = $employee['status'] === 'active';
            $saved_row = isset($saved[$id]) ? $saved[$id] : null;
            $salary = array(
                'fixed_amount' => '0', 'hourly_amount' => '0', 'percent_amount' => '0',
                'gross' => '0', 'deductions' => '0', 'net' => '0',
                'work_seconds' => $stats['seconds'], 'work_hours' => $stats['hours'], 'work_days' => $stats['days'],
                'status' => $is_active ? 'preview' : 'excluded',
                'payroll_id' => 0, 'finalized_at' => '', 'paid_at' => '', 'note' => '',
                'locked' => false, 'deductions_editable' => true,
            );
            if ($is_active && isset($computed['rows'][$id])) {
                $row = $computed['rows'][$id];
                $hourly_units = self::hourly_amount_units($row['hourly_rate_units'], $stats['seconds']);
                $gross_units = $row['fixed_units'] + $hourly_units + $row['percent_units'];
                $deduction_units = 0;
                $stored = $saved_row;
                $use_stored = $stored && in_array((string) $stored->status, array('final','paid'), true);
                if ($use_stored) {
                    $salary = array(
                        'fixed_amount' => (string) $stored->fixed_amount,
                        'hourly_amount' => (string) $stored->hourly_amount,
                        'percent_amount' => (string) $stored->percent_amount,
                        'gross' => (string) $stored->gross,
                        'deductions' => (string) $stored->deductions,
                        'net' => (string) $stored->net,
                        'work_seconds' => (int) $stored->work_seconds,
                        'work_hours' => round(((int) $stored->work_seconds) / 3600, 2),
                        'work_days' => (int) $stored->work_days,
                        'status' => (string) $stored->status,
                        'payroll_id' => (int) $stored->id,
                        'finalized_at' => (string) $stored->finalized_at,
                        'paid_at' => (string) $stored->paid_at,
                        'note' => (string) $stored->note,
                        'payment_note' => (string) $stored->payment_note,
                        'locked' => true,
                        'deductions_editable' => false,
                    );
                    $totals['gross_units'] += (int) self::units((string) $stored->gross);
                    $totals['net_units'] += (int) self::units((string) $stored->net);
                    if ((string) $stored->status === 'paid') { $totals['paid_units'] += (int) self::units((string) $stored->net); $totals['paid_count']++; }
                    else { $totals['final_units'] += (int) self::units((string) $stored->net); $totals['final_count']++; }
                } else {
                    if ($stored) {
                        $dec_units = self::units((string) $stored->deductions);
                        if ($dec_units !== null) { $deduction_units = min($dec_units, $gross_units); }
                    }
                    $net_units = max(0, $gross_units - $deduction_units);
                    $salary = array(
                        'fixed_amount' => self::dec($row['fixed_units']),
                        'hourly_amount' => self::dec($hourly_units),
                        'percent_amount' => self::dec($row['percent_units']),
                        'gross' => self::dec($gross_units),
                        'deductions' => self::dec($deduction_units),
                        'net' => self::dec($net_units),
                        'work_seconds' => $stats['seconds'],
                        'work_hours' => $stats['hours'],
                        'work_days' => $stats['days'],
                        'status' => $stored ? 'draft' : 'preview',
                        'payroll_id' => $stored ? (int) $stored->id : 0,
                        'finalized_at' => '',
                        'paid_at' => '',
                        'note' => $stored ? (string) $stored->note : '',
                        'locked' => false,
                        'deductions_editable' => true,
                    );
                    $totals['gross_units'] += $gross_units;
                    $totals['net_units'] += $net_units;
                    if ($stored) { $totals['draft_units'] += $net_units; }
                }
            } elseif ($is_active) {
                $salary['status'] = 'preview';
            }
            if ($is_active) {
                $totals['active_employees']++;
                $totals['month_seconds'] += $stats['seconds'];
                if ($inside) { $totals['inside_now']++; }
            }
            $out_employees[] = array_merge($employee, array(
                'section_label' => $employee['section'] === 'men' ? 'آقایان' : ($employee['section'] === 'women' ? 'بانوان' : 'عمومی'),
                'attendance' => array(
                    'seconds' => $stats['seconds'],
                    'hours' => $stats['hours'],
                    'days' => $stats['days'],
                    'sessions' => $stats['sessions'],
                    'state' => $inside ? 'inside' : 'outside',
                    'last_punch_at' => $state ? $state['occurred_at'] : '',
                    'last_direction' => $state ? $state['direction'] : '',
                ),
                'salary' => $salary,
            ));
        }
        $sections = array();
        foreach (array('men','women') as $section) {
            $stat = isset($computed['sections'][$section]) ? $computed['sections'][$section] : array();
            $sections[$section] = array(
                'key' => $section,
                'label' => $rules['sections'][$section]['label'],
                'pool_percent' => $rules['sections'][$section]['pool_percent'],
                'split_mode' => $rules['sections'][$section]['split_mode'],
                'revenue' => self::dec(isset($stat['revenue_units']) ? $stat['revenue_units'] : 0),
                'pool_amount' => self::dec(isset($stat['pool_units']) ? $stat['pool_units'] : 0),
                'eligible_count' => isset($stat['eligible_count']) ? (int) $stat['eligible_count'] : 0,
                'employee_count' => isset($stat['employee_count']) ? (int) $stat['employee_count'] : 0,
                'weight_total' => self::weight_decimal(isset($stat['weight_total']) ? $stat['weight_total'] : 0),
                'distributed' => self::dec(isset($stat['distributed_units']) ? $stat['distributed_units'] : 0),
            );
        }
        $today_items = array();
        foreach ((array) $today_rows as $row) {
            $today_items[] = array(
                'id' => (int) $row->id,
                'staff_id' => (int) $row->staff_id,
                'staff_name' => (string) $row->staff_name,
                'direction' => (string) $row->direction,
                'occurred_at' => (string) $row->occurred_at,
                'source' => (string) $row->source,
                'note' => (string) $row->note,
                'manual' => (string) $row->source === 'manual',
            );
        }
        $can_view = self::can_view($rules);
        return array(
            'month' => $meta['month'],
            'month_start' => $meta['start'],
            'month_end' => $meta['end'],
            'today' => $today,
            'server_now' => self::now(),
            'rules' => $rules,
            'users' => self::is_admin() ? self::users_payload() : array(),
            'can' => array(
                'view' => $can_view,
                'manage_employees' => self::can_manage_employees($rules),
                'punch' => self::can_punch($rules),
                'manage_payroll' => self::can_manage_payroll($rules),
                'edit_rules' => self::can_edit_rules($rules),
                'edit_managers' => self::is_admin(),
            ),
            'sections' => $sections,
            'employees' => $out_employees,
            'attendance_today' => array('items' => $today_items),
            'totals' => array(
                'active_employees' => $totals['active_employees'],
                'inside_now' => $totals['inside_now'],
                'month_seconds' => $totals['month_seconds'],
                'month_hours' => round($totals['month_seconds'] / 3600, 2),
                'gross' => self::dec($totals['gross_units']),
                'net' => self::dec($totals['net_units']),
                'paid' => self::dec($totals['paid_units']),
                'final' => self::dec($totals['final_units']),
                'draft' => self::dec($totals['draft_units']),
                'paid_count' => $totals['paid_count'],
                'final_count' => $totals['final_count'],
            ),
        );
    }

    public static function overview_rest($request) {
        self::ensure();
        $rules = self::rules();
        if (!self::can_view($rules)) { return self::forbidden(); }
        $month = self::month_meta($request->get_param('month') !== null && $request->get_param('month') !== '' ? $request->get_param('month') : current_time('Y-m'));
        return self::build_overview($month, $rules);
    }

    /** ذخیرهٔ پیش‌نویس محاسبهٔ حقوق ماه (به‌روزرسانی ردیف‌های نهایی‌شده/پرداخت‌شده ممنوع است). */
    private static function calculate_month($meta, $rules, $deduction_overrides = array(), $force = false) {
        global $wpdb;
        $employees = self::employees();
        $revenues = self::section_revenues($meta);
        $computed = self::compute_salary($employees, $rules, $revenues);
        $saved = self::payroll_rows_for_month($meta['month']);
        $table = self::payroll_table();
        $now = self::now();
        $user_id = get_current_user_id();
        $count = 0;
        foreach ($computed['active'] as $employee) {
            $id = (int) $employee['id'];
            if (!isset($computed['rows'][$id])) { continue; }
            $row = $computed['rows'][$id];
            $stored = isset($saved[$id]) ? $saved[$id] : null;
            if ($stored && (string) $stored->status === 'paid') { continue; }
            if ($stored && (string) $stored->status === 'final' && !$force) { continue; }
            $stats = self::attendance_stats($id, $meta);
            $hourly_units = self::hourly_amount_units($row['hourly_rate_units'], $stats['seconds']);
            $gross_units = $row['fixed_units'] + $hourly_units + $row['percent_units'];
            $deduction_units = $stored ? (int) self::units((string) $stored->deductions) : 0;
            if (array_key_exists($id, $deduction_overrides)) {
                $override = self::units($deduction_overrides[$id]);
                if ($override !== null) { $deduction_units = $override; }
            }
            $deduction_units = max(0, min($deduction_units, $gross_units));
            $net_units = $gross_units - $deduction_units;
            $section = $row['section'] === 'men' ? 'men' : ($row['section'] === 'women' ? 'women' : 'general');
            $stat = isset($computed['sections'][$section]) ? $computed['sections'][$section] : array();
            $pool_sections = !empty($employee['use_percent']) ? self::effective_pool_sections($employee) : array();
            $row_pools = array();
            $primary_pool = null;
            foreach ($pool_sections as $pool_section) {
                $pool_stat = isset($computed['sections'][$pool_section]) ? $computed['sections'][$pool_section] : array();
                $entry = array(
                    'section' => $pool_section,
                    'revenue_base' => self::dec(isset($pool_stat['revenue_units']) ? $pool_stat['revenue_units'] : 0),
                    'pool_percent' => isset($pool_stat['pool_percent']) ? $pool_stat['pool_percent'] : '0',
                    'pool_amount' => self::dec(isset($pool_stat['pool_units']) ? $pool_stat['pool_units'] : 0),
                    'pool_weight' => (string) $employee['pool_weight'],
                    'pool_weight_total' => self::weight_decimal(isset($pool_stat['weight_total']) ? $pool_stat['weight_total'] : 0),
                );
                $row_pools[] = $entry;
                if ($primary_pool === null || $pool_section === $section) { $primary_pool = $entry; }
            }
            $details = array(
                'formula' => 'fixed=' . $row['fixed_units'] . ';hourly_rate=' . $row['hourly_rate_units'] . ';seconds=' . $stats['seconds'] . ';hourly=' . $hourly_units . ';percent=' . $row['percent_units'],
                'sessions' => count($stats['sessions']),
                'percent_sections' => $pool_sections,
                'pools' => $row_pools,
                'pool_percent' => $primary_pool ? $primary_pool['pool_percent'] : (isset($stat['pool_percent']) ? $stat['pool_percent'] : '0'),
                'pool_amount' => $primary_pool ? $primary_pool['pool_amount'] : self::dec(isset($stat['pool_units']) ? $stat['pool_units'] : 0),
                'pool_weight' => (string) $employee['pool_weight'],
                'pool_weight_total' => $primary_pool ? $primary_pool['pool_weight_total'] : self::weight_decimal(isset($stat['weight_total']) ? $stat['weight_total'] : 0),
                'calculated_at' => $now,
            );
            $data = array(
                'staff_id' => $id,
                'section' => $section,
                'period' => $meta['month'],
                'period_start' => $meta['start'],
                'period_end' => $meta['end'],
                'work_seconds' => $stats['seconds'],
                'work_days' => $stats['days'],
                'fixed_amount' => self::dec($row['fixed_units']),
                'hourly_rate' => self::dec($row['hourly_rate_units']),
                'hourly_amount' => self::dec($hourly_units),
                'percent_amount' => self::dec($row['percent_units']),
                'revenue_base' => $primary_pool ? $primary_pool['revenue_base'] : self::dec(isset($computed['sections'][$section]['revenue_units']) ? $computed['sections'][$section]['revenue_units'] : 0),
                'pool_percent' => $primary_pool ? $primary_pool['pool_percent'] : (isset($stat['pool_percent']) ? $stat['pool_percent'] : '0'),
                'pool_amount' => $primary_pool ? $primary_pool['pool_amount'] : self::dec(isset($stat['pool_units']) ? $stat['pool_units'] : 0),
                'pool_weight' => (string) $employee['pool_weight'],
                'pool_weight_total' => $primary_pool ? $primary_pool['pool_weight_total'] : self::weight_decimal(isset($stat['weight_total']) ? $stat['weight_total'] : 0),
                'gross' => self::dec($gross_units),
                'deductions' => self::dec($deduction_units),
                'net' => self::dec($net_units),
                'details_json' => wp_json_encode($details),
                'updated_at' => $now,
            );
            if ($stored) {
                $data['status'] = 'draft';
                $data['calculated_by'] = $user_id;
                $data['calculated_at'] = $now;
                $data['finalized_by'] = 0;
                $data['finalized_at'] = null;
                $ok = $wpdb->update($table, $data, array('id' => (int) $stored->id));
                if ($ok === false) { return self::error('wsm_emp_payroll_save_failed', 'ذخیرهٔ پیش‌نویس حقوق انجام نشد.', 500); }
            } else {
                $data['status'] = 'draft';
                $data['calculated_by'] = $user_id;
                $data['calculated_at'] = $now;
                $data['created_at'] = $now;
                $ok = $wpdb->insert($table, $data);
                if ($ok === false) { return self::error('wsm_emp_payroll_save_failed', 'ذخیرهٔ پیش‌نویس حقوق انجام نشد.', 500); }
            }
            $count++;
        }
        return $count;
    }

    public static function calculate_rest($request) {
        self::ensure();
        $rules = self::rules();
        if (!self::can_manage_payroll($rules)) { return self::forbidden(); }
        $body = self::body($request);
        $month_value = isset($body['month']) ? $body['month'] : $request->get_param('month');
        $meta = self::month_meta($month_value !== '' && $month_value !== null ? $month_value : current_time('Y-m'));
        if (is_wp_error($meta)) { return $meta; }
        $overrides = array();
        if (isset($body['deductions']) && is_array($body['deductions'])) {
            foreach ($body['deductions'] as $staff_id => $value) {
                $staff_id = absint($staff_id);
                if ($staff_id > 0) { $overrides[$staff_id] = $value; }
            }
        }
        $force = !empty($body['force']);
        $count = self::calculate_month($meta, $rules, $overrides, $force);
        if (is_wp_error($count)) { return $count; }
        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log('update', 'staff_payroll', 0, 'محاسبهٔ حقوق ' . $meta['month'], '', array('rows' => $count), 'success');
        }
        $payload = self::build_overview($meta, $rules);
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = 'حقوق ماه محاسبه و به‌صورت پیش‌نویس ذخیره شد (' . $count . ' کارمند).';
        return $payload;
    }

    public static function finalize_rest($request) {
        global $wpdb;
        self::ensure();
        $rules = self::rules();
        if (!self::can_manage_payroll($rules)) { return self::forbidden(); }
        $body = self::body($request);
        $month_value = isset($body['month']) ? $body['month'] : $request->get_param('month');
        $meta = self::month_meta($month_value !== '' && $month_value !== null ? $month_value : current_time('Y-m'));
        if (is_wp_error($meta)) { return $meta; }
        $action = isset($body['action']) && $body['action'] === 'reopen' ? 'reopen' : 'finalize';
        $table = self::payroll_table();
        $now = self::now();
        $user_id = get_current_user_id();
        if ($action === 'reopen') {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT id,status FROM {$table} WHERE period=%s AND status='final'", $meta['month']));
            $count = 0;
            foreach ((array) $rows as $row) {
                $ok = $wpdb->update($table, array('status' => 'draft', 'finalized_by' => 0, 'finalized_at' => null, 'updated_at' => $now), array('id' => (int) $row->id));
                if ($ok !== false) { $count++; }
            }
            $notice = 'نهایی‌سازی ماه بازگشایی شد (' . $count . ' ردیف به پیش‌نویس برگشت).';
        } else {
            $count = self::calculate_month($meta, $rules, array(), false);
            if (is_wp_error($count)) { return $count; }
            $rows = $wpdb->get_results($wpdb->prepare("SELECT id FROM {$table} WHERE period=%s AND status='draft'", $meta['month']));
            $finalized = 0;
            foreach ((array) $rows as $row) {
                $ok = $wpdb->update($table, array('status' => 'final', 'finalized_by' => $user_id, 'finalized_at' => $now, 'updated_at' => $now), array('id' => (int) $row->id));
                if ($ok !== false) { $finalized++; }
            }
            $notice = 'حقوق ماه نهایی شد (' . $finalized . ' فیش). مبالغ نهایی‌شده دیگر با تغییر حضور عوض نمی‌شوند.';
        }
        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log('status', 'staff_payroll', 0, ($action === 'reopen' ? 'بازگشایی' : 'نهایی‌سازی') . ' حقوق ' . $meta['month'], '', array('action' => $action, 'month' => $meta['month']), 'success');
        }
        $payload = self::build_overview($meta, self::rules());
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = $notice;
        return $payload;
    }

    public static function paid_rest($request) {
        global $wpdb;
        self::ensure();
        $rules = self::rules();
        if (!self::can_manage_payroll($rules)) { return self::forbidden(); }
        $body = self::body($request);
        $month_value = isset($body['month']) ? $body['month'] : $request->get_param('month');
        $meta = self::month_meta($month_value !== '' && $month_value !== null ? $month_value : current_time('Y-m'));
        if (is_wp_error($meta)) { return $meta; }
        $staff_id = absint(isset($body['staff_id']) ? $body['staff_id'] : 0);
        $table = self::payroll_table();
        $row = $staff_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE period=%s AND staff_id=%d", $meta['month'], $staff_id)) : null;
        if (!$row) { return self::error('wsm_emp_payroll_missing', 'فیش حقوق این کارمند برای این ماه پیدا نشد؛ ابتدا ماه را محاسبه و نهایی کنید.', 404); }
        if ((string) $row->status === 'paid') {
            $payload = self::build_overview($meta, $rules);
            if (is_wp_error($payload)) { return $payload; }
            $payload['notice'] = 'این فیش قبلاً پرداخت‌شده ثبت شده است.';
            return $payload;
        }
        if ((string) $row->status !== 'final') { return self::error('wsm_emp_payroll_not_final', 'فیش باید ابتدا نهایی شود، سپس پرداخت ثبت شود.', 409); }
        $note = isset($body['payment_note']) && is_scalar($body['payment_note']) ? sanitize_text_field((string) $body['payment_note']) : '';
        $note = function_exists('mb_substr') ? mb_substr($note, 0, 255, 'UTF-8') : substr($note, 0, 255);
        $now = self::now();
        $ok = $wpdb->update($table, array('status' => 'paid', 'paid_by' => get_current_user_id(), 'paid_at' => $now, 'payment_note' => $note, 'updated_at' => $now), array('id' => (int) $row->id));
        if ($ok === false) { return self::error('wsm_emp_payroll_save_failed', 'ثبت پرداخت حقوق انجام نشد.', 500); }
        if (class_exists('WSM_Activity_Log')) {
            WSM_Activity_Log::log('status', 'staff_payroll', (int) $row->id, 'پرداخت حقوق ' . $meta['month'], array('status' => 'final'), array('status' => 'paid', 'net' => (string) $row->net, 'payment_note' => $note), 'success');
        }
        $payload = self::build_overview($meta, $rules);
        if (is_wp_error($payload)) { return $payload; }
        $payload['notice'] = 'پرداخت حقوق ثبت شد.';
        return $payload;
    }
}
