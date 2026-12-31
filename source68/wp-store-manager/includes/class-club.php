<?php
/**
 * باشگاه: اعضا، طرح‌ها، عضویت‌ها، دریافت‌ها، تردد و حقوق مربیان.
 * داده‌ها در جداول اختصاصی افزونه نگهداری می‌شوند تا با HPOS و چرخهٔ سفارش‌های ووکامرس تداخل نداشته باشند.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__.'/class-athlete-profile-fields.php';

class WSM_Club {

    private static $sms_event_suppression_depth = 0;

    /** Run a portal mutation without emitting generic member SMS events; the caller sends its tailored receipt. */
    public static function with_sms_events_suppressed($callback) {
        if (!is_callable($callback)) { return null; }
        self::$sms_event_suppression_depth++;
        try { return call_user_func($callback); }
        finally { self::$sms_event_suppression_depth--; }
    }

    /** Store a member avatar as a WordPress attachment; the member table schema stays unchanged. */
    public static function store_athlete_avatar($member_id, $bytes, $mime) {
        $member_id = absint($member_id);
        $bytes = is_string($bytes) ? $bytes : '';
        $mime = is_string($mime) ? strtolower(trim($mime)) : '';
        $extensions = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp');
        if (!$member_id || strlen($bytes) < 1 || strlen($bytes) > 2097152 || !isset($extensions[$mime])) {
            return new WP_Error('wsm_avatar_invalid', 'تصویر ورزشکار معتبر نیست.');
        }
        $image = function_exists('getimagesizefromstring') ? @getimagesizefromstring($bytes) : false;
        if (!is_array($image) || empty($image['mime']) || strtolower((string) $image['mime']) !== $mime || empty($image[0]) || empty($image[1]) || $image[0] > 4096 || $image[1] > 4096) {
            return new WP_Error('wsm_avatar_decode_failed', 'محتوای فایل با نوع تصویر هم‌خوان نیست یا ابعاد آن بیش از حد است.');
        }
        $member = self::get_member($member_id);
        if (is_wp_error($member) || !$member) { return is_wp_error($member) ? $member : new WP_Error('wsm_avatar_member_missing', 'ورزشکار پیدا نشد.'); }
        $upload = wp_upload_dir();
        if (!empty($upload['error']) || empty($upload['basedir'])) { return new WP_Error('wsm_avatar_upload_dir', 'پوشهٔ بارگذاری وردپرس در دسترس نیست.'); }
        $directory = trailingslashit($upload['basedir']) . 'wsm-member-avatars';
        if (!wp_mkdir_p($directory) || !is_dir($directory) || !is_writable($directory)) { return new WP_Error('wsm_avatar_storage_unavailable', 'فضای امن ذخیرهٔ تصویر در دسترس نیست.'); }
        $filename = wp_unique_filename($directory, 'member-' . $member_id . '-' . gmdate('YmdHis') . '-' . wp_generate_password(8, false, false) . '.' . $extensions[$mime]);
        $path = trailingslashit($directory) . $filename;
        $written = @file_put_contents($path, $bytes, LOCK_EX);
        if ($written !== strlen($bytes)) { if (is_file($path)) { wp_delete_file($path); } return new WP_Error('wsm_avatar_write_failed', 'ذخیرهٔ فایل تصویر تأیید نشد.'); }
        @chmod($path, 0644);
        $title = trim(sanitize_text_field((string) ($member->first_name ?? '') . ' ' . (string) ($member->last_name ?? '')));
        $attachment_id = wp_insert_attachment(array('post_mime_type' => $mime, 'post_title' => $title !== '' ? $title . ' · تصویر ورزشکار' : 'تصویر ورزشکار ' . $member_id, 'post_content' => '', 'post_status' => 'inherit'), $path, 0, true);
        if (is_wp_error($attachment_id) || !$attachment_id) { wp_delete_file($path); return is_wp_error($attachment_id) ? $attachment_id : new WP_Error('wsm_avatar_attachment_failed', 'ثبت تصویر در کتابخانهٔ رسانه تأیید نشد.'); }
        $attachment_id = absint($attachment_id);
        update_post_meta($attachment_id, '_wsm_club_member_avatar_owner', $member_id);
        $option = 'wsm_club_member_avatar_' . $member_id;
        $previous_id = absint(get_option($option, 0));
        update_option($option, $attachment_id, false);
        if (absint(get_option($option, 0)) !== $attachment_id) { wp_delete_attachment($attachment_id, true); return new WP_Error('wsm_avatar_link_failed', 'پیوند تصویر به پروندهٔ ورزشکار تأیید نشد.'); }
        if ($previous_id && $previous_id !== $attachment_id && get_post_meta($previous_id, '_wsm_club_member_avatar_owner', true) == $member_id) { wp_delete_attachment($previous_id, true); }
        return array('url' => (string) wp_get_attachment_url($attachment_id), 'attachment_id' => $attachment_id);
    }

    public static function athlete_avatar_url($member_id) {
        $member_id = absint($member_id);
        if (!$member_id) { return ''; }
        $attachment_id = absint(get_option('wsm_club_member_avatar_' . $member_id, 0));
        if (!$attachment_id || get_post_type($attachment_id) !== 'attachment' || absint(get_post_meta($attachment_id, '_wsm_club_member_avatar_owner', true)) !== $member_id) { return ''; }
        return (string) wp_get_attachment_url($attachment_id);
    }

    public static function remove_athlete_avatar($member_id) {
        $member_id = absint($member_id);
        if (!$member_id) { return false; }
        $option = 'wsm_club_member_avatar_' . $member_id;
        $attachment_id = absint(get_option($option, 0));
        if (!$attachment_id) { return true; }
        $removed = delete_option($option);
        if (get_post_type($attachment_id) === 'attachment' && absint(get_post_meta($attachment_id, '_wsm_club_member_avatar_owner', true)) === $member_id) {
            $deleted = wp_delete_attachment($attachment_id, true);
            if (!$deleted) { return false; }
        }
        return $removed || !get_option($option, 0);
    }

    public static function table($name) {
        global $wpdb;
        $allowed = array('members', 'plans', 'memberships', 'membership_sessions', 'payments', 'attendance', 'staff', 'payroll', 'cash_sessions', 'financial_accounts', 'financial_ledger', 'lockers', 'locker_events', 'locker_commands', 'legacy_import_runs', 'legacy_import_map', 'hardware_compatibility', 'legacy_sales', 'legacy_sale_lines', 'legacy_records', 'phonebook');
        if (!is_string($name) || !in_array($name, $allowed, true)) { return ''; }
        return $wpdb->prefix . 'wsm_club_' . $name;
    }

    public static function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE " . self::table('members') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            member_code varchar(40) NOT NULL DEFAULT '',
            card_number varchar(80) NOT NULL DEFAULT '',
            card_balance decimal(20,6) NOT NULL DEFAULT 0,
            first_name varchar(100) NOT NULL DEFAULT '',
            last_name varchar(100) NOT NULL DEFAULT '',
            phone varchar(40) NOT NULL DEFAULT '',
            email varchar(190) NOT NULL DEFAULT '',
            device_user_id varchar(32) NOT NULL DEFAULT '',
            join_date date NULL DEFAULT NULL,
            birth_date date NULL DEFAULT NULL,
            gender varchar(20) NOT NULL DEFAULT '',
            marital_status varchar(20) NOT NULL DEFAULT '',
            insurance_number varchar(80) NOT NULL DEFAULT '',
            insurance_expiry date NULL DEFAULT NULL,
            address text NULL,
            collection_id bigint(20) unsigned NOT NULL DEFAULT 0,
            sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
            coach_id bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'active',
            sms_consent tinyint(1) NOT NULL DEFAULT 0,
            notes text NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY member_code (member_code),
            KEY phone (phone),
            KEY card_number (card_number),
            KEY last_name (last_name),
            KEY device_user_id (device_user_id),
            KEY join_date (join_date),
            KEY birth_date (birth_date),
            KEY insurance_expiry (insurance_expiry),
            KEY collection_id (collection_id),
            KEY sport_id (sport_id),
            KEY status (status),
            KEY updated_at (updated_at)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('plans') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(120) NOT NULL DEFAULT '',
            duration_days int(10) unsigned NOT NULL DEFAULT 30,
            price decimal(20,6) NOT NULL DEFAULT 0,
            max_visits int(10) unsigned NOT NULL DEFAULT 0,
            collection_id bigint(20) unsigned NOT NULL DEFAULT 0,
            sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
            start_time time NOT NULL DEFAULT '00:00:00',
            end_time time NOT NULL DEFAULT '23:59:59',
            pool_access tinyint(1) NOT NULL DEFAULT 0,
            sessions_per_week int(10) unsigned NOT NULL DEFAULT 0,
            description text NULL,
            active tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY active (active),
            KEY name (name),
            KEY collection_id (collection_id),
            KEY sport_id (sport_id)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('memberships') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            client_uuid varchar(36) NULL DEFAULT NULL,
            member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
            plan_name varchar(120) NOT NULL DEFAULT '',
            start_date date NOT NULL,
            end_date date NOT NULL,
            price decimal(20,6) NOT NULL DEFAULT 0,
            discount_amount decimal(20,6) NOT NULL DEFAULT 0,
            discount_note varchar(255) NOT NULL DEFAULT '',
            max_visits int(10) unsigned NOT NULL DEFAULT 0,
            sessions_per_week int(10) unsigned NULL DEFAULT NULL,
            pool_access tinyint(1) NULL DEFAULT NULL,
            sessions_used_before int(10) unsigned NOT NULL DEFAULT 0,
            freeze_days_total int(10) unsigned NOT NULL DEFAULT 0,
            frozen_at datetime NULL DEFAULT NULL,
            freeze_until date NULL DEFAULT NULL,
            resume_status varchar(20) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'active',
            expiry_reminder_sent tinyint(1) NOT NULL DEFAULT 0,
            debt_reminder_sent tinyint(1) NOT NULL DEFAULT 0,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY client_uuid (client_uuid),
            KEY member_id (member_id),
            KEY plan_id (plan_id),
            KEY period (start_date,end_date),
            KEY status (status)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('payments') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            client_uuid varchar(36) NULL DEFAULT NULL,
            member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            membership_id bigint(20) unsigned NOT NULL DEFAULT 0,
            amount decimal(20,6) NOT NULL DEFAULT 0,
            method varchar(24) NOT NULL DEFAULT 'cash',
            reference varchar(120) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'paid',
            note varchar(255) NOT NULL DEFAULT '',
            paid_at datetime NOT NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY client_uuid (client_uuid),
            KEY member_id (member_id),
            KEY membership_id (membership_id),
            KEY status (status),
            KEY paid_at (paid_at)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('attendance') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            membership_id bigint(20) unsigned NOT NULL DEFAULT 0,
            source_device_id bigint(20) unsigned NOT NULL DEFAULT 0,
            event_id varchar(64) NOT NULL DEFAULT '',
            member_code varchar(40) NOT NULL DEFAULT '',
            device_user_id varchar(32) NOT NULL DEFAULT '',
            scan_value varchar(80) NOT NULL DEFAULT '',
            direction varchar(8) NOT NULL DEFAULT 'in',
            event_type varchar(16) NOT NULL DEFAULT 'entry',
            source varchar(20) NOT NULL DEFAULT 'manual',
            access_area varchar(12) NULL DEFAULT NULL,
            decision varchar(12) NOT NULL DEFAULT 'denied',
            reason varchar(190) NOT NULL DEFAULT '',
            occurred_at datetime NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY device_event (source_device_id,event_id),
            KEY member_id (member_id),
            KEY membership_quota (membership_id,direction,decision,occurred_at),
            KEY occurred_at (occurred_at),
            KEY decision (decision),
            KEY event_type (event_type)
        ) $charset;");
        $attendance_table = self::table('attendance');
        $wpdb->query("UPDATE $attendance_table SET event_type='unknown' WHERE member_id=0 AND event_type='entry'");
        $wpdb->query("UPDATE $attendance_table SET event_type='exit' WHERE member_id>0 AND direction='out' AND event_type='entry'");

        dbDelta("CREATE TABLE " . self::table('staff') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(160) NOT NULL DEFAULT '',
            phone varchar(40) NOT NULL DEFAULT '',
            role varchar(100) NOT NULL DEFAULT '',
            compensation_type varchar(20) NOT NULL DEFAULT 'monthly',
            base_amount decimal(20,6) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'active',
            notes text NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY name (name)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('membership_sessions') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            membership_id bigint(20) unsigned NOT NULL DEFAULT 0,
            member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            legacy_session_id varchar(120) NOT NULL DEFAULT '',
            session_number int(10) unsigned NOT NULL DEFAULT 0,
            session_date date NULL DEFAULT NULL,
            start_time time NULL DEFAULT NULL,
            end_time time NULL DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'imported',
            source_reference varchar(190) NOT NULL DEFAULT '',
            source_payload longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_reference (source_reference),
            KEY membership_id (membership_id),
            KEY member_id (member_id),
            KEY session_date (session_date)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('legacy_import_runs') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            run_uuid varchar(36) NOT NULL,
            source_database varchar(120) NOT NULL DEFAULT '',
            backup_sha256 char(64) NOT NULL,
            manifest_sha256 char(64) NOT NULL DEFAULT '',
            mode varchar(24) NOT NULL DEFAULT 'dry_run',
            status varchar(24) NOT NULL DEFAULT 'created',
            started_at datetime NOT NULL,
            completed_at datetime NULL DEFAULT NULL,
            counts_json longtext NULL,
            reconciliation_json longtext NULL,
            error_message text NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY run_uuid (run_uuid),
            KEY backup_sha256 (backup_sha256),
            KEY status (status)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('legacy_import_map') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            run_id bigint(20) unsigned NOT NULL DEFAULT 0,
            source_table varchar(120) NOT NULL,
            source_key varchar(190) NOT NULL,
            target_type varchar(80) NOT NULL,
            target_id bigint(20) unsigned NOT NULL DEFAULT 0,
            source_sha256 char(64) NOT NULL DEFAULT '',
            decision varchar(24) NOT NULL DEFAULT 'imported',
            review_note varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_identity (source_table,source_key),
            KEY run_id (run_id),
            KEY target (target_type,target_id),
            KEY decision (decision)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('hardware_compatibility') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source_table varchar(120) NOT NULL DEFAULT '',
            legacy_device_id bigint(20) unsigned NOT NULL DEFAULT 0,
            machine_number int(10) unsigned NOT NULL DEFAULT 0,
            sdk_family varchar(40) NOT NULL DEFAULT 'zkemkeeper',
            device_kind varchar(32) NOT NULL DEFAULT 'unknown',
            serial_number varchar(120) NOT NULL DEFAULT '',
            ip_address varchar(45) NOT NULL DEFAULT '',
            port int(10) unsigned NOT NULL DEFAULT 0,
            protocol varchar(40) NOT NULL DEFAULT '',
            write_enabled tinyint(1) NOT NULL DEFAULT 0,
            reviewed tinyint(1) NOT NULL DEFAULT 0,
            source_payload longtext NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY legacy_device (source_table,legacy_device_id),
            KEY serial_number (serial_number),
            KEY endpoint (ip_address,port),
            KEY reviewed (reviewed)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('legacy_sales') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            run_id bigint(20) unsigned NOT NULL DEFAULT 0,
            legacy_factor_id varchar(120) NOT NULL,
            member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            legacy_athlete_id varchar(120) NOT NULL DEFAULT '',
            total_amount decimal(20,6) NOT NULL DEFAULT 0,
            paid_amount decimal(20,6) NOT NULL DEFAULT 0,
            debt_amount decimal(20,6) NOT NULL DEFAULT 0,
            occurred_at datetime NULL DEFAULT NULL,
            source_payload longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY legacy_factor_id (legacy_factor_id),
            KEY member_id (member_id),
            KEY occurred_at (occurred_at)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('legacy_sale_lines') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            legacy_line_id varchar(120) NOT NULL,
            legacy_factor_id varchar(120) NOT NULL,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            legacy_goods_id varchar(120) NOT NULL DEFAULT '',
            title varchar(190) NOT NULL DEFAULT '',
            quantity decimal(20,6) NOT NULL DEFAULT 0,
            unit_price decimal(20,6) NOT NULL DEFAULT 0,
            line_total decimal(20,6) NOT NULL DEFAULT 0,
            source_payload longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY legacy_line_id (legacy_line_id),
            KEY factor_id (legacy_factor_id),
            KEY product_id (product_id)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('legacy_records') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            run_id bigint(20) unsigned NOT NULL DEFAULT 0,
            source_table varchar(120) NOT NULL,
            source_key varchar(190) NOT NULL,
            record_kind varchar(80) NOT NULL DEFAULT 'unmapped',
            member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            source_sha256 char(64) NOT NULL,
            payload_json longtext NOT NULL,
            review_status varchar(24) NOT NULL DEFAULT 'pending',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_record (source_table,source_key),
            KEY run_id (run_id),
            KEY member_id (member_id),
            KEY review_status (review_status)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('lockers') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            locker_number int(10) unsigned NOT NULL,
            controller_key varchar(120) NOT NULL DEFAULT '',
            channel_number int(10) unsigned NOT NULL DEFAULT 0,
            assigned_member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            assigned_card_number varchar(80) NOT NULL DEFAULT '',
            legacy_locker_id bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'available',
            door_state varchar(16) NOT NULL DEFAULT 'unknown',
            lock_state varchar(16) NOT NULL DEFAULT 'unknown',
            controller_online tinyint(1) NOT NULL DEFAULT 0,
            last_seen_at datetime NULL DEFAULT NULL,
            open_timeout_seconds int(10) unsigned NOT NULL DEFAULT 30,
            unlock_pulse_ms int(10) unsigned NOT NULL DEFAULT 3000,
            fingerprint_enabled tinyint(1) NOT NULL DEFAULT 0,
            manual_open_enabled tinyint(1) NOT NULL DEFAULT 0,
            notes varchar(255) NOT NULL DEFAULT '',
            assigned_at datetime NULL DEFAULT NULL,
            released_at datetime NULL DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY locker_number (locker_number),
            KEY assigned_member_id (assigned_member_id),
            KEY assigned_card_number (assigned_card_number),
            KEY controller_channel (controller_key,channel_number),
            KEY legacy_locker_id (legacy_locker_id),
            KEY status (status)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('locker_events') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            client_uuid varchar(36) NULL DEFAULT NULL,
            locker_id bigint(20) unsigned NOT NULL DEFAULT 0,
            member_id bigint(20) unsigned NOT NULL DEFAULT 0,
            card_number varchar(80) NOT NULL DEFAULT '',
            action varchar(24) NOT NULL DEFAULT 'import',
            result varchar(16) NOT NULL DEFAULT 'recorded',
            source varchar(24) NOT NULL DEFAULT 'legacy_import',
            source_reference varchar(120) NOT NULL DEFAULT '',
            event_at datetime NOT NULL,
            details longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY client_uuid (client_uuid),
            UNIQUE KEY source_event (source,source_reference),
            KEY locker_id (locker_id),
            KEY member_id (member_id),
            KEY event_at (event_at),
            KEY action_result (action,result)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('locker_commands') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            command_uuid varchar(36) NOT NULL,
            locker_id bigint(20) unsigned NOT NULL,
            controller_key varchar(120) NOT NULL DEFAULT '',
            command varchar(24) NOT NULL,
            requested_by bigint(20) unsigned NOT NULL DEFAULT 0,
            reason varchar(255) NOT NULL DEFAULT '',
            status varchar(16) NOT NULL DEFAULT 'queued',
            expires_at datetime NOT NULL,
            claimed_at datetime NULL DEFAULT NULL,
            completed_at datetime NULL DEFAULT NULL,
            result_message varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY command_uuid (command_uuid),
            KEY controller_queue (controller_key,status,expires_at),
            KEY locker_id (locker_id),
            KEY created_at (created_at)
        ) $charset;");

        dbDelta("CREATE TABLE " . self::table('payroll') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
            period_start date NOT NULL,
            period_end date NOT NULL,
            gross decimal(20,6) NOT NULL DEFAULT 0,
            deductions decimal(20,6) NOT NULL DEFAULT 0,
            net decimal(20,6) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'draft',
            paid_at datetime NULL DEFAULT NULL,
            note varchar(255) NOT NULL DEFAULT '',
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY staff_id (staff_id),
            KEY period (period_start,period_end),
            KEY status (status)
        ) $charset;");
    }

    public static function list_lockers($args = array()) {
        global $wpdb;
        $table = self::table('lockers'); $events = self::table('locker_events');
        $search = sanitize_text_field(isset($args['search']) ? $args['search'] : '');
        $where = '1=1'; $bind = array();
        if ($search !== '') { $where .= ' AND (CAST(l.locker_number AS CHAR) LIKE %s OR l.controller_key LIKE %s OR l.assigned_card_number LIKE %s)'; $like='%'.$wpdb->esc_like($search).'%'; $bind=array($like,$like,$like); }
        $sql = "SELECT l.*,m.first_name,m.last_name,m.member_code,m.device_user_id,(SELECT MAX(e.event_at) FROM $events e WHERE e.locker_id=l.id) last_event_at FROM $table l LEFT JOIN ".self::table('members')." m ON m.id=l.assigned_member_id WHERE $where ORDER BY l.locker_number";
        $items = $bind ? $wpdb->get_results($wpdb->prepare($sql, $bind), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
        return array('items'=>$items ?: array(),'total'=>count($items ?: array()),'server_time'=>self::now());
    }

    public static function save_locker($data, $id = 0) {
        global $wpdb; $table=self::table('lockers'); $id=absint($id); $number=absint(isset($data['locker_number'])?$data['locker_number']:0);
        if ($number < 1 || $number > 100000) return new WP_Error('wsm_locker_number','شماره کمد معتبر نیست.',array('status'=>400));
        $controller=preg_replace('/[^A-Za-z0-9_.:-]/','',substr((string)($data['controller_key']??''),0,120));
        $channel=absint($data['channel_number']??0); if ($channel>4096) return new WP_Error('wsm_locker_channel','کانال کنترلر معتبر نیست.',array('status'=>400));
        $row=array('locker_number'=>$number,'controller_key'=>$controller,'channel_number'=>$channel,'open_timeout_seconds'=>min(600,max(5,absint($data['open_timeout_seconds']??30))),'unlock_pulse_ms'=>min(15000,max(250,absint($data['unlock_pulse_ms']??3000))),'fingerprint_enabled'=>empty($data['fingerprint_enabled'])?0:1,'manual_open_enabled'=>empty($data['manual_open_enabled'])?0:1,'status'=>in_array(($data['status']??''),array('available','assigned','maintenance','disabled'),true)?$data['status']:'available','notes'=>sanitize_text_field($data['notes']??''),'updated_at'=>self::now());
        if ($id) { $ok=$wpdb->update($table,$row,array('id'=>$id)); } else { $row['created_at']=self::now(); $ok=$wpdb->insert($table,$row); $id=(int)$wpdb->insert_id; }
        if ($ok===false) return new WP_Error('wsm_locker_save','ذخیره کمد انجام نشد.',array('status'=>409));
        return array('id'=>$id,'saved'=>true);
    }

    public static function delete_locker($id) {
        global $wpdb; $id=absint($id); $table=self::table('lockers');
        $locker=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",$id),ARRAY_A);
        if(!$locker)return new WP_Error('wsm_locker_missing','کمد پیدا نشد.',array('status'=>404));
        if(!empty($locker['assigned_member_id'])||$locker['status']==='assigned')return new WP_Error('wsm_locker_delete_assigned','کمد تخصیص‌یافته قابل حذف نیست؛ ابتدا آن را آزاد کنید.',array('status'=>409));
        $pending=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".self::table('locker_commands')." WHERE locker_id=%d AND status IN ('queued','processing')",$id));
        if($pending>0)return new WP_Error('wsm_locker_delete_pending','کمد فرمان در انتظار دارد و فعلاً قابل حذف نیست.',array('status'=>409));
        $ok=$wpdb->delete($table,array('id'=>$id),array('%d'));
        if($ok===false)return new WP_Error('wsm_locker_delete','حذف کمد انجام نشد.',array('status'=>500));
        return array('deleted'=>true,'id'=>$id);
    }

    public static function assign_locker($id, $data) {
        global $wpdb; $id=absint($id); $table=self::table('lockers'); $member_id=absint($data['member_id']??0);
        $locker=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d",$id),ARRAY_A); if(!$locker)return new WP_Error('wsm_locker_missing','کمد پیدا نشد.',array('status'=>404));
        if (!$member_id) { $ok=$wpdb->update($table,array('assigned_member_id'=>0,'assigned_card_number'=>'','status'=>'available','released_at'=>self::now(),'updated_at'=>self::now()),array('id'=>$id)); $action='release'; }
        else { $member=$wpdb->get_row($wpdb->prepare("SELECT id,card_number FROM ".self::table('members')." WHERE id=%d AND status='active'",$member_id),ARRAY_A); if(!$member)return new WP_Error('wsm_locker_member','ورزشکار فعال پیدا نشد.',array('status'=>404)); $busy=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE assigned_member_id=%d AND id<>%d AND status='assigned'",$member_id,$id)); if($busy)return new WP_Error('wsm_locker_member_busy','این ورزشکار کمد فعال دیگری دارد.',array('status'=>409)); $ok=$wpdb->update($table,array('assigned_member_id'=>$member_id,'assigned_card_number'=>(string)$member['card_number'],'status'=>'assigned','assigned_at'=>self::now(),'released_at'=>null,'updated_at'=>self::now()),array('id'=>$id)); $action='assign'; }
        if($ok===false)return new WP_Error('wsm_locker_assign','تخصیص کمد انجام نشد.',array('status'=>409));
        self::record_locker_event($id,$member_id,$action,'recorded','manual','assignment:'.wp_generate_uuid4(),array()); return array('assigned'=>!!$member_id,'member_id'=>$member_id);
    }

    private static function record_locker_event($locker_id,$member_id,$action,$result,$source,$reference,$details) {
        global $wpdb; return $wpdb->insert(self::table('locker_events'),array('client_uuid'=>wp_generate_uuid4(),'locker_id'=>absint($locker_id),'member_id'=>absint($member_id),'action'=>sanitize_key($action),'result'=>sanitize_key($result),'source'=>sanitize_key($source),'source_reference'=>substr(sanitize_text_field($reference),0,120),'event_at'=>self::now(),'details'=>wp_json_encode($details),'created_at'=>self::now()));
    }

    public static function request_locker_command($id,$data) {
        global $wpdb; $id=absint($id); $lockers=self::table('lockers'); $commands=self::table('locker_commands');
        $locker=$wpdb->get_row($wpdb->prepare("SELECT * FROM $lockers WHERE id=%d",$id),ARRAY_A); if(!$locker)return new WP_Error('wsm_locker_missing','کمد پیدا نشد.',array('status'=>404));
        $command=sanitize_key($data['command']??''); if(!in_array($command,array('unlock','lock','status'),true))return new WP_Error('wsm_locker_command','فرمان معتبر نیست.',array('status'=>400));
        $reason=sanitize_text_field($data['reason']??''); if($command==='unlock'&&(!$locker['manual_open_enabled']||mb_strlen($reason)<3))return new WP_Error('wsm_locker_manual_denied','بازکردن دستی غیرفعال است یا علت ثبت نشده.',array('status'=>403));
        if(!$locker['controller_key'])return new WP_Error('wsm_locker_controller','کنترلر کمد تنظیم نشده است.',array('status'=>409));
        if($command==='unlock' && (empty($locker['controller_online']) || empty($locker['last_seen_at']) || strtotime($locker['last_seen_at']) < time()-90)) return new WP_Error('wsm_locker_offline','کنترلر آنلاین و تازه نیست؛ فرمان بازکردن ارسال نشد.',array('status'=>409));
        $uuid=sanitize_text_field($data['command_uuid']??''); if(!preg_match('/^[a-f0-9-]{36}$/i',$uuid))$uuid=wp_generate_uuid4();
        $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $commands WHERE command_uuid=%s",$uuid),ARRAY_A); if($existing)return $existing;
        $expires=gmdate('Y-m-d H:i:s',time()+60); $ok=$wpdb->insert($commands,array('command_uuid'=>$uuid,'locker_id'=>$id,'controller_key'=>$locker['controller_key'],'command'=>$command,'requested_by'=>get_current_user_id(),'reason'=>$reason,'status'=>'queued','expires_at'=>$expires,'created_at'=>self::now()));
        if(!$ok)return new WP_Error('wsm_locker_queue','فرمان در صف ثبت نشد.',array('status'=>500)); self::record_locker_event($id,$locker['assigned_member_id'],$command,'queued','manual',$uuid,array('reason'=>$reason)); return array('command_uuid'=>$uuid,'status'=>'queued','expires_at'=>$expires);
    }

    public static function athlete_locker_status($member_id) {
        global $wpdb; $member_id=absint($member_id); $lockers=self::table('lockers'); $attendance=self::table('attendance');
        $locker=$wpdb->get_row($wpdb->prepare("SELECT id,locker_number,status,door_state,lock_state,controller_online,last_seen_at,manual_open_enabled,fingerprint_enabled,open_timeout_seconds FROM $lockers WHERE assigned_member_id=%d AND status='assigned' ORDER BY id DESC LIMIT 1",$member_id),ARRAY_A);
        $last=$wpdb->get_row($wpdb->prepare("SELECT direction,event_type,decision,occurred_at FROM $attendance WHERE member_id=%d AND decision='granted' ORDER BY occurred_at DESC,id DESC LIMIT 1",$member_id),ARRAY_A);
        $inside=$last && (($last['direction']??'')==='in' || ($last['event_type']??'')==='entry');
        $online=$locker && !empty($locker['controller_online']) && !empty($locker['last_seen_at']) && strtotime($locker['last_seen_at'])>=time()-90;
        return array('has_locker'=>!!$locker,'inside'=>(bool)$inside,'can_control'=>(bool)($locker&&$inside&&$online&&!empty($locker['manual_open_enabled'])),'locker'=>$locker,'last_attendance_at'=>$last['occurred_at']??null,'reason'=>!$locker?'no_locker':(!$inside?'outside':(!$online?'offline':(empty($locker['manual_open_enabled'])?'disabled':'ready'))));
    }

    public static function athlete_locker_unlock($member_id,$data=array()) {
        global $wpdb; $member_id=absint($member_id); $member_lock=self::acquire_attendance_member_lock($member_id,5); if(is_wp_error($member_lock))return $member_lock;
        try { $status=self::athlete_locker_status($member_id);
        if(empty($status['has_locker']))return new WP_Error('wsm_athlete_locker_missing','کمد فعالی برای شما ثبت نشده است.',array('status'=>404));
        if(empty($status['inside']))return new WP_Error('wsm_athlete_locker_outside','کنترل کمد فقط از زمان ورود تا ثبت خروج فعال است.',array('status'=>403));
        if(empty($status['can_control']))return new WP_Error('wsm_athlete_locker_unavailable','کنترلر کمد آنلاین یا مجاز نیست.',array('status'=>409));
        $uuid=sanitize_text_field($data['command_uuid']??''); if(!preg_match('/^[a-f0-9-]{36}$/i',$uuid))return new WP_Error('wsm_athlete_locker_uuid','شناسه درخواست معتبر نیست.',array('status'=>400));
        $commands=self::table('locker_commands'); $existing=$wpdb->get_row($wpdb->prepare("SELECT command_uuid,locker_id,reason,status,expires_at,completed_at,result_message FROM $commands WHERE command_uuid=%s",$uuid),ARRAY_A); if($existing){ if((int)$existing['locker_id']!==(int)$status['locker']['id'] || !hash_equals('athlete_self_service:'.$member_id,(string)$existing['reason']))return new WP_Error('wsm_athlete_locker_uuid_conflict','شناسه درخواست قبلاً برای عملیات دیگری استفاده شده است.',array('status'=>409)); unset($existing['locker_id'],$existing['reason']); return $existing; }
        $recent=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $commands WHERE locker_id=%d AND command='unlock' AND created_at>%s",$status['locker']['id'],gmdate('Y-m-d H:i:s',time()-3))); if($recent)return new WP_Error('wsm_athlete_locker_rate','چند لحظه تا درخواست بعدی صبر کنید.',array('status'=>429));
        $expires=gmdate('Y-m-d H:i:s',time()+30); $ok=$wpdb->insert($commands,array('command_uuid'=>$uuid,'locker_id'=>$status['locker']['id'],'controller_key'=>$wpdb->get_var($wpdb->prepare("SELECT controller_key FROM ".self::table('lockers')." WHERE id=%d",$status['locker']['id'])),'command'=>'unlock','requested_by'=>0,'reason'=>'athlete_self_service:'.$member_id,'status'=>'queued','expires_at'=>$expires,'created_at'=>self::now()));
        if(!$ok)return new WP_Error('wsm_athlete_locker_queue','درخواست بازکردن ثبت نشد.',array('status'=>500));
        self::record_locker_event($status['locker']['id'],$member_id,'unlock','queued','athlete_portal',$uuid,array('self_service'=>true));
        return array('command_uuid'=>$uuid,'status'=>'queued','expires_at'=>$expires,'locker_number'=>$status['locker']['locker_number']);
        } finally { self::release_attendance_member_lock($member_lock); }
    }

    public static function locker_events($args=array()) { global $wpdb; $limit=min(200,max(1,absint($args['per_page']??50))); $rows=$wpdb->get_results($wpdb->prepare("SELECT e.*,l.locker_number,m.first_name,m.last_name FROM ".self::table('locker_events')." e LEFT JOIN ".self::table('lockers')." l ON l.id=e.locker_id LEFT JOIN ".self::table('members')." m ON m.id=e.member_id ORDER BY e.id DESC LIMIT %d",$limit),ARRAY_A); return array('items'=>$rows?:array()); }

    private static function now() {
        return function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
    }

    private static function today() {
        return function_exists('current_time') ? current_time('Y-m-d') : gmdate('Y-m-d');
    }

    private static function text($value, $max = 190) {
        return WSM_Util::clean_text(is_scalar($value) ? $value : '', $max);
    }

    /** Keep database diagnostics useful without writing personal numbers, UUIDs, emails, or URLs to logs. */
    private static function safe_database_error_for_log($value) {
        $message=is_scalar($value)?sanitize_text_field((string)$value):'';
        if ($message==='') { return 'no_database_error_detail'; }
        $message=preg_replace('/https?:\\/\\/\\S+/i','[redacted-url]',$message);
        $message=preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\\.[A-Z]{2,}/i','[redacted-email]',$message);
        $message=preg_replace('/[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}/i','[redacted-uuid]',$message);
        $message=preg_replace('/(?<!\\p{N})\\+?\\p{N}[\\p{N}\\s().-]{5,}\\p{N}(?!\\p{N})/u','[redacted-number]',$message);
        $message=preg_replace('/\\b(?:token|password|secret|api[_-]?key)\\b\\s*[:=]\\s*\\S+/i','[redacted-secret]',$message);
        if (!is_string($message)) { return 'database_error_redacted'; }
        return function_exists('mb_substr')?mb_substr($message,0,300,'UTF-8'):substr($message,0,300);
    }

    /** Describe insert payload shape without logging UUIDs, names, notes, phone numbers, or full monetary values. */
    private static function membership_insert_diagnostic_summary($data) {
        $summary=array('field_count'=>is_array($data)?count($data):0,'fields'=>array());
        if (!is_array($data)) { return $summary; }
        foreach ($data as $key=>$value) {
            $key=sanitize_key((string)$key);
            if (in_array($key,array('client_uuid','plan_name','discount_note'),true)) {
                $text=is_scalar($value)?(string)$value:'';
                $length=function_exists('mb_strlen')?mb_strlen($text,'UTF-8'):strlen($text);
                $summary['fields'][$key]=array('type'=>gettype($value),'length'=>(int)$length,'redacted'=>true);
            } elseif (in_array($key,array('member_id','plan_id','max_visits','sessions_used_before','created_by'),true)) {
                $summary['fields'][$key]=is_numeric($value)?(int)$value:'invalid_numeric';
            } elseif (in_array($key,array('start_date','end_date'),true)) {
                $summary['fields'][$key]=is_scalar($value)&&self::valid_date((string)$value)?(string)$value:'invalid_date';
            } elseif (in_array($key,array('price','discount_amount'),true)) {
                $summary['fields'][$key]=is_numeric($value)?'numeric':'invalid_numeric';
            } elseif (in_array($key,array('status'),true)) {
                $summary['fields'][$key]=is_scalar($value)?sanitize_key((string)$value):'invalid';
            } elseif (in_array($key,array('sessions_per_week','pool_access'),true)) {
                $summary['fields'][$key]=$value===null?null:(is_numeric($value)?(int)$value:'invalid_numeric');
            } elseif (in_array($key,array('created_at','updated_at'),true)) {
                $summary['fields'][$key]=is_scalar($value)&&preg_match('/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}$/',(string)$value)?'valid_datetime':'invalid_datetime';
            } else {
                $summary['fields'][$key]=array('type'=>gettype($value),'redacted'=>true);
            }
        }
        return $summary;
    }

    private static function log_database_error($operation, $value, $context = array()) {
        $operation=sanitize_key(str_replace('.','_',is_scalar($operation)?(string)$operation:'database_operation'));
        $context_parts=array();
        foreach (array('member_id','plan_id','membership_id') as $key) {
            if (isset($context[$key]) && is_scalar($context[$key])) { $context_parts[]=$key.'='.absint($context[$key]); }
        }
        $message=self::safe_database_error_for_log($value);
        error_log('[WSM DB] '.$operation.' failed'.($context_parts?' ('.implode(', ',$context_parts).')':'').': '.$message);
        return $message;
    }

    private static function phone($value) {
        $value = WSM_Persian_Normalizer::normalize(self::text($value, 40));
        return preg_replace('/[^0-9+()\- .]/u', '', $value);
    }

    private static function valid_date($value) {
        if (!is_scalar($value)) {
            return false;
        }
        $value = (string) $value;
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function optional_date($value) {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }
        $value = trim((string) $value);
        return self::valid_date($value) ? $value : false;
    }

    private static function amount($value, $label, $allow_zero = false) {
        if (!is_scalar($value)) {
            return new WP_Error('wsm_club_amount_invalid', $label . ' نامعتبر است.', array('status' => 400));
        }
        $input = trim((string) $value);
        // Validate the caller's value first: wc_format_decimal() can turn arbitrary text into zero.
        if ($input === '' || !is_numeric($input)) {
            return new WP_Error('wsm_club_amount_invalid', $label . ' باید عددی ' . ($allow_zero ? 'نامنفی' : 'مثبت') . ' باشد.', array('status' => 400));
        }
        $raw = wc_format_decimal($input, min(6, max(0, (int) wc_get_price_decimals())));
        if ($raw === '' || !is_numeric($raw) || !is_finite((float) $raw) || (float) $raw < 0 || (float) $raw > 1000000000000 || (!$allow_zero && (float) $raw <= 0)) {
            return new WP_Error('wsm_club_amount_invalid', $label . ' باید عددی ' . ($allow_zero ? 'نامنفی' : 'مثبت') . ' باشد.', array('status' => 400));
        }
        return $raw;
    }

    /** Convert a validated currency amount to exact micro-units (1e-6), avoiding float arithmetic. */
    private static function payroll_amount_data($value, $label) {
        $normalized = self::amount($value, $label, true);
        if (is_wp_error($normalized)) { return $normalized; }
        $raw = WSM_Persian_Normalizer::normalize((string) $normalized);
        $raw = str_replace(array(',', '٬', ' '), '', $raw);
        $raw = str_replace('٫', '.', $raw);
        if (!preg_match('/^(\d+)(?:\.(\d{1,6}))?$/D', $raw, $parts)) {
            return new WP_Error('wsm_club_amount_invalid', $label . ' باید مبلغ نامنفی و حداکثر با ۶ رقم اعشار باشد.', array('status' => 400));
        }
        $whole_text = ltrim($parts[1], '0');
        if ($whole_text === '') { $whole_text = '0'; }
        if (strlen($whole_text) > 13 || (strlen($whole_text) === 13 && strcmp($whole_text, '1000000000000') > 0)) {
            return new WP_Error('wsm_club_amount_invalid', $label . ' از سقف مجاز بیشتر است.', array('status' => 400));
        }
        $fraction = isset($parts[2]) ? str_pad($parts[2], 6, '0') : '000000';
        $units = ((int) $whole_text * 1000000) + (int) $fraction;
        return array('value' => self::payroll_units_to_decimal($units), 'units' => $units);
    }

    /** Percentage with up to four decimal places; 100 percent is represented as 1,000,000 units. */
    private static function payroll_rate_data($value) {
        if (!is_scalar($value)) { return new WP_Error('wsm_club_payroll_rate_invalid', 'درصد پورسانت باید عددی بین صفر تا ۱۰۰ باشد.', array('status' => 400)); }
        $raw = WSM_Persian_Normalizer::normalize(trim((string) $value));
        $raw = str_replace(array(',', '٬', ' '), '', $raw);
        $raw = str_replace('٫', '.', $raw);
        if (!preg_match('/^(\d+)(?:\.(\d{1,4}))?$/D', $raw, $parts)) {
            return new WP_Error('wsm_club_payroll_rate_invalid', 'درصد پورسانت باید عددی بین صفر تا ۱۰۰ و حداکثر با ۴ رقم اعشار باشد.', array('status' => 400));
        }
        $whole_text = ltrim($parts[1], '0');
        if ($whole_text === '') { $whole_text = '0'; }
        if (strlen($whole_text) > 3 || (int) $whole_text > 100) {
            return new WP_Error('wsm_club_payroll_rate_invalid', 'درصد پورسانت باید بین صفر تا ۱۰۰ باشد.', array('status' => 400));
        }
        $fraction = isset($parts[2]) ? str_pad($parts[2], 4, '0') : '0000';
        $units = ((int) $whole_text * 10000) + (int) $fraction;
        if ($units > 1000000) {
            return new WP_Error('wsm_club_payroll_rate_invalid', 'درصد پورسانت باید بین صفر تا ۱۰۰ باشد.', array('status' => 400));
        }
        $rate_value = (string) (int) $whole_text;
        $fraction = rtrim($fraction, '0');
        if ($fraction !== '') { $rate_value .= '.' . $fraction; }
        return array('value' => $rate_value, 'units' => $units);
    }

    /** Round positive micro-units to WooCommerce currency precision using half-up rounding. */
    private static function payroll_round_units($units) {
        $units = (int) $units;
        $decimals = min(6, max(0, (int) wc_get_price_decimals()));
        $quantum = (int) (10 ** (6 - $decimals));
        if ($quantum <= 1) { return $units; }
        return intdiv($units + intdiv($quantum, 2), $quantum) * $quantum;
    }

    private static function payroll_units_to_decimal($units) {
        $units = (int) $units;
        $negative = $units < 0;
        $absolute = abs($units);
        $whole = intdiv($absolute, 1000000);
        $fraction = rtrim(str_pad((string) ($absolute % 1000000), 6, '0', STR_PAD_LEFT), '0');
        return ($negative ? '-' : '') . (string) $whole . ($fraction !== '' ? '.' . $fraction : '');
    }

    /** Calculate percentage commission without multiplying large monetary values as floats. */
    private static function payroll_commission_units($sales_units, $rate_units) {
        $denominator = 1000000; // percent is in 1e-4 units, then divided by 100.
        $quotient = intdiv((int) $sales_units, $denominator);
        $remainder = (int) $sales_units % $denominator;
        return ($quotient * (int) $rate_units) + intdiv(($remainder * (int) $rate_units) + intdiv($denominator, 2), $denominator);
    }

    /** Strict non-negative integer parser for bounded numeric fields; unlike id(), never abs() a negative value. */
    private static function strict_non_negative_integer($value) {
        if (!is_scalar($value)) { return false; }
        $raw = trim((string) $value);
        if (!preg_match('/^\\d+$/', $raw)) { return false; }
        $normalized = ltrim($raw, '0');
        if ($normalized === '') { return 0; }
        $max = (string) PHP_INT_MAX;
        if (strlen($normalized) > strlen($max) || (strlen($normalized) === strlen($max) && strcmp($normalized, $max) > 0)) {
            return false;
        }
        return (int) $normalized;
    }

    private static function id($value) {
        return is_scalar($value) && filter_var((string) $value, FILTER_VALIDATE_INT) !== false ? absint($value) : 0;
    }

    /** Normalize a terminal user ID to ASCII decimal, keeping it within the ZKTeco-safe uint32 range. */
    private static function normalize_device_user_id($value) {
        if ($value === null) { return ''; }
        if (!is_scalar($value) || is_bool($value)) { return false; }
        $value = trim(strtr((string) $value, array(
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        )));
        if ($value === '') { return ''; }
        if (!preg_match('/^[0-9]{1,10}$/', $value)) { return false; }
        $value = ltrim($value, '0');
        if ($value === '') { return false; }
        if (strlen($value) > 10 || (strlen($value) === 10 && strcmp($value, '4294967295') > 0)) { return false; }
        return $value;
    }

    /** Application-level uniqueness check; returns WP_Error if the lookup itself fails. */
    private static function device_user_id_exists($device_user_id, $exclude_id = 0) {
        global $wpdb;
        if ((string) $device_user_id === '') { return false; }
        $normalized = self::normalize_device_user_id($device_user_id);
        if ($normalized !== false && $normalized !== '') {
            // Also catch legacy values such as "00042" that represent the same numeric device ID.
            $condition = '(device_user_id = %s OR (device_user_id REGEXP %s AND CAST(device_user_id AS UNSIGNED) = CAST(%s AS UNSIGNED)))';
            $params = array($normalized, '^[0-9]+$', $normalized);
        } else {
            $condition = 'device_user_id = %s';
            $params = array((string) $device_user_id);
        }
        $sql = 'SELECT id FROM ' . self::table('members') . ' WHERE ' . $condition . ((int) $exclude_id > 0 ? ' AND id <> %d' : '') . ' LIMIT 1';
        if ((int) $exclude_id > 0) { $params[] = (int) $exclude_id; }
        $wpdb->last_error = '';
        $existing_id = $wpdb->get_var($wpdb->prepare($sql, $params));
        if (!empty($wpdb->last_error)) {
            return new WP_Error('wsm_club_device_uid_lookup_failed', 'بررسی یکتایی شناسهٔ دستگاه انجام نشد.', array('status' => 500));
        }
        return !empty($existing_id);
    }

    /** Remove the just-inserted placeholder row if its automatic device ID cannot be claimed. */
    private static function discard_pending_member($member_id) {
        global $wpdb;
        return $wpdb->delete(self::table('members'), array('id' => (int) $member_id), array('%d')) === 1;
    }

    private static function fetch_member($id) {
        global $wpdb;
        $members_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$members_sql} WHERE id = %d", (int) $id));
    }

    private static function fetch_plan($id) {
        global $wpdb;
        $plans_sql = '`' . str_replace('`', '``', self::table('plans')) . '`';
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$plans_sql} WHERE id = %d", (int) $id));
    }

    private static function fetch_staff($id) {
        global $wpdb;
        $staff_sql = '`' . str_replace('`', '``', self::table('staff')) . '`';
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$staff_sql} WHERE id = %d", (int) $id));
    }

    public static function balance_due($member_id) {
        global $wpdb;
        $memberships_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        $payments_sql = '`' . str_replace('`', '``', self::table('payments')) . '`';
        $sql = "SELECT COALESCE(SUM(GREATEST(0, m.price - COALESCE(p.paid,0))),0)
                FROM {$memberships_sql} AS m
                LEFT JOIN (SELECT membership_id, SUM(amount) AS paid FROM {$payments_sql} WHERE status = %s GROUP BY membership_id) AS p ON p.membership_id = m.id
                WHERE m.member_id = %d AND m.status <> %s";
        $value = $wpdb->get_var($wpdb->prepare($sql, 'paid', (int) $member_id, 'cancelled'));
        return max(0, (float) $value);
    }

    private static function membership_balance($membership_id) {
        global $wpdb;
        $payments_sql = '`' . str_replace('`', '``', self::table('payments')) . '`';
        $memberships_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        $sql = "SELECT GREATEST(0, m.price - COALESCE((SELECT SUM(p.amount) FROM {$payments_sql} AS p WHERE p.membership_id = m.id AND p.status = %s),0)) FROM {$memberships_sql} AS m WHERE m.id = %d";
        $value=$wpdb->get_var($wpdb->prepare($sql, 'paid', (int) $membership_id));
        if (!empty($wpdb->last_error)) { self::log_database_error('membership_balance_lookup', $wpdb->last_error, array('membership_id'=>$membership_id)); }
        return max(0, (float) $value);
    }

    private static function current_membership($member_id, $on_date = null) {
        global $wpdb;
        $today = is_scalar($on_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$on_date) ? (string)$on_date : self::today();
        $memberships_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$memberships_sql} WHERE member_id = %d AND status IN (%s,%s) AND start_date <= %s AND end_date >= %s ORDER BY end_date DESC, id DESC LIMIT 1",
            (int) $member_id, 'active', 'scheduled', $today, $today
        ));
    }

    private static function eligibility($member, $pos_debt_due = 0.0, $occurred_at = null, $access_area = 'general') {
        global $wpdb;
        if (!$member) {
            return array('eligible' => false, 'reason' => 'پروندهٔ عضو فعال نیست.', 'membership' => null, 'balance_due' => 0.0, 'pos_debt_due' => 0.0, 'total_debt_due' => 0.0);
        }
        $wpdb->last_error = '';
        $membership_balance = self::balance_due((int) $member->id);
        $pos_debt_due = max(0.0, (float) $pos_debt_due);
        if (!empty($wpdb->last_error)) {
            return new WP_Error('wsm_club_membership_balance_lookup','محاسبهٔ بدهی عضویت انجام نشد؛ وضعیت دسترسی قابل تعیین نیست.',array('status'=>500));
        }
        $total_debt_due = $membership_balance + $pos_debt_due;
        $debt = array('balance_due' => $membership_balance, 'pos_debt_due' => $pos_debt_due, 'total_debt_due' => $total_debt_due);
        if ($member->status !== 'active') {
            return array_merge(array('eligible' => false, 'reason' => 'پروندهٔ عضو فعال نیست.', 'membership' => null), $debt);
        }
        try {
            $quota_timezone=function_exists('wp_timezone')?wp_timezone():new DateTimeZone(date_default_timezone_get()?:'UTC');
            $quota_event_time = new DateTimeImmutable(is_scalar($occurred_at) && trim((string) $occurred_at) !== '' ? (string) $occurred_at : self::now(), $quota_timezone);
            $quota_event_date = $quota_event_time->format('Y-m-d');
        } catch (Exception $e) {
            return new WP_Error('wsm_club_quota_event_time_invalid','زمان تردد برای محاسبهٔ سهمیه معتبر نیست.',array('status'=>400));
        }
        $wpdb->last_error = '';
        $membership = self::current_membership((int) $member->id, $quota_event_date);
        if (!empty($wpdb->last_error)) {
            return new WP_Error('wsm_club_membership_lookup','خواندن عضویت معتبر ورزشکار انجام نشد؛ وضعیت دسترسی قابل تعیین نیست.',array('status'=>500));
        }
        if (!$membership) {
            $wpdb->last_error = '';
            $memberships_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
            $frozen = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$memberships_sql} WHERE member_id=%d AND status=%s ORDER BY id DESC LIMIT 1", (int) $member->id, 'frozen'));
            if (!empty($wpdb->last_error)) {
                return new WP_Error('wsm_club_membership_freeze_lookup','بررسی وضعیت Freeze ورزشکار انجام نشد؛ وضعیت دسترسی قابل تعیین نیست.',array('status'=>500));
            }
            if ($frozen) { return array_merge(array('eligible' => false, 'reason' => 'عضویت این ورزشکار موقتاً فریز شده است.', 'membership' => $frozen), $debt); }
            return array_merge(array('eligible' => false, 'reason' => 'عضویت معتبر امروز ندارد.', 'membership' => null), $debt);
        }
        if ($access_area === 'pool' && isset($membership->pool_access) && (int) $membership->pool_access !== 1) {
            return array_merge(array('eligible' => false, 'reason' => 'این تعرفه اجازهٔ دسترسی به دستگاه هوازی را ندارد.', 'membership' => $membership), $debt);
        }
        $attendance_sql = '`' . str_replace('`', '``', self::table('attendance')) . '`';
        if ((int) $membership->max_visits > 0) {
            $wpdb->last_error = '';
            $used = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT DATE(occurred_at)) FROM {$attendance_sql} WHERE membership_id = %d AND direction = %s AND decision = %s",
                (int) $membership->id, 'in', 'allowed'
            ));
            if (!empty($wpdb->last_error) || $used === null) {
                return new WP_Error('wsm_club_membership_sessions_lookup','شمارش سهمیهٔ جلسات انجام نشد؛ وضعیت دسترسی قابل تعیین نیست.',array('status'=>500));
            }
            $used=(int)$used;
            $membership->_wsm_used_attendance_days=$used;
            if ($used + (int) $membership->sessions_used_before >= (int) $membership->max_visits) {
                $wpdb->last_error='';
                $same_day_used=$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$attendance_sql} WHERE membership_id=%d AND direction=%s AND decision=%s AND DATE(occurred_at)=%s LIMIT 1",(int)$membership->id,'in','allowed',$quota_event_date));
                if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_membership_same_day_lookup','بررسی استفادهٔ سهمیه در روز جاری انجام نشد؛ وضعیت دسترسی قابل تعیین نیست.',array('status'=>500)); }
                if (!$same_day_used) { return array_merge(array('eligible' => false, 'reason' => 'سهمیهٔ جلسات این طرح تمام شده است.', 'membership' => $membership), $debt); }
            }
        }
        $weekly_limit = isset($membership->sessions_per_week) ? max(0, (int) $membership->sessions_per_week) : null;
        if ($weekly_limit !== null && $weekly_limit > 0) {
            try {
                $event_time = new DateTimeImmutable(is_scalar($occurred_at) && trim((string) $occurred_at) !== '' ? (string) $occurred_at : self::now(), $quota_timezone);
                $event_time_sql = $event_time->format('Y-m-d H:i:s');
                // Seven calendar days means the event day plus the six preceding local dates.
                // Avoid an eighth partial date and avoid DST errors from subtracting 7*86400 seconds.
                $window_start_sql = $event_time->setTime(0,0,0)->modify('-6 days')->format('Y-m-d H:i:s');
            } catch (Exception $e) {
                return new WP_Error('wsm_club_weekly_window_invalid','بازهٔ هفتگی تردد قابل محاسبه نیست؛ وضعیت دسترسی تعیین نشد.',array('status'=>500));
            }
            $wpdb->last_error = '';
            $weekly_used = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT DATE(occurred_at)) FROM {$attendance_sql} WHERE membership_id=%d AND direction=%s AND decision=%s AND occurred_at >= %s AND occurred_at <= %s",
                (int) $membership->id, 'in', 'allowed', $window_start_sql, $event_time_sql
            ));
            if (!empty($wpdb->last_error) || $weekly_used === null) {
                return new WP_Error('wsm_club_membership_weekly_sessions_lookup','شمارش سهمیهٔ هفتگی جلسات انجام نشد؛ وضعیت دسترسی قابل تعیین نیست.',array('status'=>500));
            }
            if ((int) $weekly_used >= $weekly_limit) {
                $wpdb->last_error='';
                $weekly_same_day=$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$attendance_sql} WHERE membership_id=%d AND direction=%s AND decision=%s AND DATE(occurred_at)=%s LIMIT 1",(int)$membership->id,'in','allowed',$quota_event_date));
                if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_membership_weekly_same_day_lookup','بررسی سهمیهٔ هفتگی روز جاری انجام نشد؛ وضعیت دسترسی قابل تعیین نیست.',array('status'=>500)); }
                if (!$weekly_same_day) { return array_merge(array('eligible' => false, 'reason' => 'سهمیهٔ هفتگی جلسات این تعرفه تمام شده است.', 'membership' => $membership), $debt); }
            }
        }
        $club_settings = class_exists('WSM_Club_Operations') ? WSM_Club_Operations::settings() : array('max_debt' => '0');
        $max_debt = isset($club_settings['max_debt']) ? max(0.0, (float) $club_settings['max_debt']) : 0.0;
        if ($total_debt_due > $max_debt + 0.000001) {
            return array_merge(array('eligible' => false, 'reason' => 'مجموع بدهی عضویت و خرید از سقف مجاز عبور کرده است؛ ورود مسدود شد.', 'membership' => $membership), $debt);
        }
        $reason = $total_debt_due > 0.000001
            ? 'عضویت معتبر است و مجموع بدهی در سقف مجاز قرار دارد.'
            : 'عضویت معتبر و تسویه‌شده است.';
        return array_merge(array('eligible' => true, 'reason' => $reason, 'membership' => $membership), $debt);
    }

    private static function format_member($row, $pos_debt_due = null, $latest_membership = null) {
        global $wpdb;
        if ($pos_debt_due === null) {
            if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations', 'pos_debt_by_member')) {
                return new WP_Error('wsm_club_pos_debt_unavailable','محاسبهٔ بدهی فروش حضوری برای پروندهٔ ورزشکار در دسترس نیست.',array('status'=>503));
            }
            $debt_map = WSM_Club_Operations::pos_debt_by_member(array((int) $row->id));
            if (is_wp_error($debt_map)) { return $debt_map; }
            $pos_debt_due = isset($debt_map[(int) $row->id]) ? (float) $debt_map[(int) $row->id] : 0.0;
        }
        $eligibility = self::eligibility($row, $pos_debt_due);
        if (is_wp_error($eligibility)) { return $eligibility; }
        $membership = $eligibility['membership'];
        $membership_is_current=$membership&&in_array((string)($membership->status??''),array('active','scheduled'),true)&&(string)($membership->start_date??'')<=self::today()&&(string)($membership->end_date??'')>=self::today();
        $current = null;
        if ($membership_is_current) {
            $wpdb->last_error = '';
            $current_membership_balance = self::membership_balance((int) $membership->id);
            if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_membership_balance_lookup','محاسبهٔ ماندهٔ عضویت جاری انجام نشد.',array('status'=>500)); }
            if(isset($membership->_wsm_used_attendance_days)){$used_attendance_days=max(0,(int)$membership->_wsm_used_attendance_days);}else{$attendance_sql='`'.str_replace('`','``',self::table('attendance')).'`';$wpdb->last_error='';$used_attendance_raw=$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT DATE(occurred_at)) FROM {$attendance_sql} WHERE membership_id=%d AND direction=%s AND decision=%s",(int)$membership->id,'in','allowed'));if($wpdb->last_error!==''||$used_attendance_raw===null)return new WP_Error('wsm_club_membership_usage_lookup','شمارش روزهای مصرف‌شدهٔ تعرفه انجام نشد.',array('status'=>500));$used_attendance_days=(int)$used_attendance_raw;}$sessions_used_before=max(0,(int)($membership->sessions_used_before??0));$sessions_used=$sessions_used_before+$used_attendance_days;$max_visits=max(0,(int)$membership->max_visits);
            $current = array(
                'id' => (int) $membership->id,
                'plan_name' => $membership->plan_name,
                'start_date' => $membership->start_date,
                'end_date' => $membership->end_date,
                'price' => (string) $membership->price,
                'balance_due' => $current_membership_balance,
                'max_visits' => $max_visits,
                'sessions_used_before' => $sessions_used_before,
                'attendance_days_used' => $used_attendance_days,
                'sessions_used' => $sessions_used,
                'sessions_remaining' => $max_visits > 0 ? max(0, $max_visits - $sessions_used) : null,
                'quota_limited' => $max_visits > 0,
                'status' => (string) $membership->status,
            );
        }
        if ($latest_membership === null) {
            $memberships_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
            $latest_membership = $membership ?: $wpdb->get_row($wpdb->prepare(
                "SELECT id,plan_name,start_date,end_date,status FROM {$memberships_sql} WHERE member_id=%d AND status<>%s ORDER BY start_date DESC,end_date DESC,id DESC LIMIT 1",
                (int) $row->id, 'cancelled'
            ));
            if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_latest_membership_lookup','خواندن آخرین وضعیت عضویت ورزشکار انجام نشد.',array('status'=>500)); }
        }
        $latest = null;
        if ($latest_membership) {
            $latest = array(
                'id' => (int) $latest_membership->id,
                'plan_name' => (string) $latest_membership->plan_name,
                'start_date' => (string) $latest_membership->start_date,
                'end_date' => (string) $latest_membership->end_date,
                'status' => (string) $latest_membership->status,
            );
        }
        $membership_status = 'none';
        if ($membership_is_current) {
            $membership_status = 'active';
        } elseif ($latest) {
            if ((string) $latest['end_date'] < self::today()) { $membership_status = 'expired'; }
            elseif ((string) $latest['status'] === 'frozen') { $membership_status = 'frozen'; }
            elseif ((string) $latest['status'] === 'scheduled') { $membership_status = 'scheduled'; }
            else { $membership_status = 'inactive'; }
        }
        $collection_id = isset($row->collection_id) ? (int) $row->collection_id : 0;
        $sport_id = isset($row->sport_id) ? (int) $row->sport_id : 0;
        $coach_id = isset($row->coach_id) ? (int) $row->coach_id : 0;
        $resolved_names = self::resolve_member_reference_names($collection_id, $sport_id, $coach_id);
        $item = array(
            'id' => (int) $row->id,
            'member_code' => (string) $row->member_code,
            'first_name' => (string) $row->first_name,
            'last_name' => (string) $row->last_name,
            'name' => trim($row->first_name . ' ' . $row->last_name),
            'avatar_url' => self::athlete_avatar_url((int) $row->id),
            'national_id' => WSM_Athlete_Profile_Fields::national_id((int)$row->id),
            'card_number' => isset($row->card_number) ? (string) $row->card_number : '',
            'card_balance' => isset($row->card_balance) ? (string) $row->card_balance : '0',
            'phone' => (string) $row->phone,
            'email' => (string) $row->email,
            'device_user_id' => (string) $row->device_user_id,
            'join_date' => isset($row->join_date) ? (string) $row->join_date : '',
            'birth_date' => isset($row->birth_date) ? (string) $row->birth_date : '',
            'gender' => isset($row->gender) ? (string) $row->gender : '',
            'marital_status' => isset($row->marital_status) ? (string) $row->marital_status : '',
            'insurance_number' => isset($row->insurance_number) ? (string) $row->insurance_number : '',
            'insurance_expiry' => isset($row->insurance_expiry) ? (string) $row->insurance_expiry : '',
            'address' => isset($row->address) ? (string) $row->address : '',
            'collection_id' => $collection_id,
            'collection_name' => $resolved_names['collection_name'],
            'sport_id' => $sport_id,
            'sport_name' => $resolved_names['sport_name'],
            'coach_id' => $coach_id,
            'coach_name' => $resolved_names['coach_name'],
            'status' => (string) $row->status,
            'sms_consent' => (bool) $row->sms_consent,
            'notes' => (string) $row->notes,
            'balance_due' => $eligibility['balance_due'],
            'eligible' => (bool) $eligibility['eligible'],
            'eligibility_reason' => $eligibility['reason'],
            'membership' => $current,
            'latest_membership' => $latest,
            'membership_status' => $membership_status,
            'created_at' => (string) $row->created_at,
            'updated_at' => (string) $row->updated_at,
        );
        $can_view_debt = class_exists('WSM_Permissions') && (
            WSM_Permissions::has_current_permission('club.reports.view') ||
            WSM_Permissions::has_current_permission('club.finance.manage') ||
            WSM_Permissions::has_current_permission('club.billing.manage')
        );
        if ($can_view_debt) {
            $item['pos_debt_due'] = (float) $eligibility['pos_debt_due'];
            $item['total_debt_due'] = (float) $eligibility['total_debt_due'];
        }
        return $item;
    }

    private static function format_plan($row) {
        return array(
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'duration_days' => (int) $row->duration_days,
            'price' => (string) $row->price,
            'max_visits' => (int) $row->max_visits,
            'collection_id' => isset($row->collection_id) ? (int) $row->collection_id : 0,
            'sport_id' => isset($row->sport_id) ? (int) $row->sport_id : 0,
            'start_time' => isset($row->start_time) ? (string) $row->start_time : '00:00:00',
            'end_time' => isset($row->end_time) ? (string) $row->end_time : '23:59:59',
            'pool_access' => isset($row->pool_access) ? (bool) $row->pool_access : false,
            'sessions_per_week' => isset($row->sessions_per_week) ? (int) $row->sessions_per_week : 0,
            'description' => (string) $row->description,
            'active' => (bool) $row->active,
        );
    }

    public static function overview() {
        global $wpdb;
        $cache_key = 'wsm_club_overview_v3';
        $cached = wp_cache_get($cache_key, 'wsm');
        if (!is_array($cached)) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                wp_cache_set($cache_key, $cached, 'wsm', 900);
            }
        }
        if (is_array($cached) && isset($cached['counts'], $cached['month_revenue'], $cached['today'])) {
            $cached['counts']['portal_pending_reviews'] = class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'count_pending_portal_renewal_reviews')
                ? (int) WSM_Club_Operations::count_pending_portal_renewal_reviews()
                : 0;
            return $cached;
        }

        $today = self::today();
        $tomorrow = (new DateTimeImmutable($today, wp_timezone()))->modify('+1 day')->format('Y-m-d');
        $month_start = current_time('Y-m-01');
        $week_end = (new DateTimeImmutable($today, wp_timezone()))->modify('+7 days')->format('Y-m-d');
        $members = self::table('members');
        $memberships = self::table('memberships');
        $payments = self::table('payments');
        $attendance = self::table('attendance');
        $staff = self::table('staff');
        $members_sql = '`' . str_replace('`', '``', $members) . '`';
        $memberships_sql = '`' . str_replace('`', '``', $memberships) . '`';
        $payments_sql = '`' . str_replace('`', '``', $payments) . '`';
        $attendance_sql = '`' . str_replace('`', '``', $attendance) . '`';
        $staff_sql = '`' . str_replace('`', '``', $staff) . '`';
        $active_members = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$members_sql} WHERE status = %s", 'active'));
        $current_memberships = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT member_id) FROM {$memberships_sql} WHERE status IN (%s,%s) AND start_date <= %s AND end_date >= %s", 'active', 'scheduled', $today, $today));
        $today_entries = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$attendance_sql} WHERE direction = %s AND decision = %s AND occurred_at >= %s AND occurred_at < %s", 'in', 'allowed', $today . ' 00:00:00', $tomorrow . ' 00:00:00'));
        $due_soon = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$memberships_sql} WHERE status IN (%s,%s,%s) AND end_date >= %s AND end_date <= %s", 'active', 'scheduled', 'frozen', $today, $week_end));
        $month_revenue = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$payments_sql} WHERE status = %s AND paid_at >= %s", 'paid', $month_start . ' 00:00:00'));
        $active_staff = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$staff_sql} WHERE status = %s", 'active'));
        $debtors = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT m.member_id) FROM {$memberships_sql} AS m
             LEFT JOIN (SELECT membership_id,SUM(amount) AS paid FROM {$payments_sql} WHERE status=%s GROUP BY membership_id) AS p ON p.membership_id=m.id
             JOIN {$members_sql} AS u ON u.id=m.member_id
             WHERE u.status=%s AND m.price > COALESCE(p.paid,%d)",
            'paid', 'active', 0
        ));
        $portal_pending_reviews = class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'count_pending_portal_renewal_reviews')
            ? (int) WSM_Club_Operations::count_pending_portal_renewal_reviews()
            : 0;
        $response = array(
            'currency' => get_woocommerce_currency(),
            'currency_symbol' => wsm_currency_symbol(),
            'counts' => array(
                'members' => $active_members,
                'current_memberships' => $current_memberships,
                'debtors' => $debtors,
                'today_entries' => $today_entries,
                'expiring_7_days' => $due_soon,
                'active_staff' => $active_staff,
                'portal_pending_reviews' => $portal_pending_reviews,
            ),
            'month_revenue' => $month_revenue,
            'month_revenue_display' => wsm_fa_money($month_revenue),
            'today' => $today,
        );
        wp_cache_set($cache_key, $response, 'wsm', 900);
        set_transient($cache_key, $response, 900);
        return $response;
    }

    private static $reference_name_cache = array('collections' => null, 'sports' => null, 'staff' => null);

    public static function flush_directory_cache() {
        self::$reference_name_cache = array('collections' => null, 'sports' => null, 'staff' => null);
    }

    private static function resolve_member_reference_names($collection_id, $sport_id, $coach_id) {
        global $wpdb;
        if (self::$reference_name_cache['collections'] === null && class_exists('WSM_Club_Operations')) {
            self::$reference_name_cache['collections'] = array();
            $collections_sql = '`' . str_replace('`', '``', WSM_Club_Operations::table('collections')) . '`';
            $c_rows = $wpdb->get_results($wpdb->prepare("SELECT id, name FROM {$collections_sql} WHERE 1=%d", 1));
            foreach ((array) $c_rows as $r) {
                self::$reference_name_cache['collections'][(int) $r->id] = (string) $r->name;
            }
        }
        if (self::$reference_name_cache['sports'] === null && class_exists('WSM_Club_Operations')) {
            self::$reference_name_cache['sports'] = array();
            $sports_sql = '`' . str_replace('`', '``', WSM_Club_Operations::table('sports')) . '`';
            $s_rows = $wpdb->get_results($wpdb->prepare("SELECT id, name FROM {$sports_sql} WHERE 1=%d", 1));
            foreach ((array) $s_rows as $r) {
                self::$reference_name_cache['sports'][(int) $r->id] = (string) $r->name;
            }
        }
        if (self::$reference_name_cache['staff'] === null) {
            self::$reference_name_cache['staff'] = array();
            $staff_sql = '`' . str_replace('`', '``', self::table('staff')) . '`';
            $t_rows = $wpdb->get_results($wpdb->prepare("SELECT id, name FROM {$staff_sql} WHERE 1=%d", 1));
            foreach ((array) $t_rows as $r) {
                self::$reference_name_cache['staff'][(int) $r->id] = (string) $r->name;
            }
        }
        return array(
            'collection_name' => ($collection_id > 0 && isset(self::$reference_name_cache['collections'][$collection_id])) ? self::$reference_name_cache['collections'][$collection_id] : '',
            'sport_name' => ($sport_id > 0 && isset(self::$reference_name_cache['sports'][$sport_id])) ? self::$reference_name_cache['sports'][$sport_id] : '',
            'coach_name' => ($coach_id > 0 && isset(self::$reference_name_cache['staff'][$coach_id])) ? self::$reference_name_cache['staff'][$coach_id] : '',
        );
    }

    public static function invalidate_overview_cache() {
        foreach (array('wsm_club_overview_v3', 'wsm_club_overview_v2', 'wsm_api_club_overview_v2') as $cache_key) {
            // WordPress always provides the object-cache API, while isolated CLI/unit
            // harnesses may deliberately bootstrap only the transient layer.
            if (function_exists('wp_cache_delete')) {
                wp_cache_delete($cache_key, 'wsm');
            }
            if (function_exists('delete_transient')) {
                delete_transient($cache_key);
            }
        }
    }

    public static function list_members($args = array()) {
        global $wpdb;
        $page = max(1, (int) (isset($args['page']) ? $args['page'] : 1));
        $per_page = max(1, min(100, (int) (isset($args['per_page']) ? $args['per_page'] : 30)));
        $search = self::text(isset($args['search']) ? $args['search'] : '', 100);
        $search_normalized = class_exists('WSM_Persian_Normalizer') ? WSM_Persian_Normalizer::normalize($search) : $search;
        $status = isset($args['status']) && in_array($args['status'], array('active','paused','archived'), true) ? $args['status'] : '';
        $membership_status = isset($args['membership_status']) && in_array($args['membership_status'], array('active','expired','debtor'), true) ? $args['membership_status'] : '';
        $members_table = self::table('members');
        $memberships_table = self::table('memberships');
        $payments_table = self::table('payments');
        $today = self::today();
        $where = array('1=%d');
        $params = array(1);
        if ($status !== '') {
            $where[] = 'status = %s';
            $params[] = $status;
        }
        if ($membership_status === 'active') {
            // Match format_member(): a paused/archived member has no active membership status in the UI.
            $where[] = "{$members_table}.status = %s AND EXISTS (SELECT 1 FROM {$memberships_table} ms WHERE ms.member_id = {$members_table}.id AND ms.status IN (%s,%s) AND ms.start_date <= %s AND ms.end_date >= %s)";
            array_push($params, 'active', 'active', 'scheduled', $today, $today);
        } elseif ($membership_status === 'expired') {
            $where[] = "EXISTS (SELECT 1 FROM {$memberships_table} old_ms WHERE old_ms.member_id = {$members_table}.id AND old_ms.status IN (%s,%s,%s) AND old_ms.end_date < %s)";
            array_push($params, 'active', 'scheduled', 'frozen', $today);
            $where[] = "NOT EXISTS (SELECT 1 FROM {$memberships_table} current_ms WHERE current_ms.member_id = {$members_table}.id AND current_ms.status IN (%s,%s) AND current_ms.start_date <= %s AND current_ms.end_date >= %s)";
            array_push($params, 'active', 'scheduled', $today, $today);
            $where[] = "NOT EXISTS (SELECT 1 FROM {$memberships_table} future_ms WHERE future_ms.member_id = {$members_table}.id AND future_ms.status IN (%s,%s) AND future_ms.start_date > %s)";
            array_push($params, 'active', 'scheduled', $today);
        } elseif ($membership_status === 'debtor') {
            $where[] = "EXISTS (SELECT 1 FROM {$memberships_table} debt_ms WHERE debt_ms.member_id = {$members_table}.id AND debt_ms.status <> %s AND debt_ms.price > COALESCE((SELECT SUM(paid.amount) FROM {$payments_table} paid WHERE paid.membership_id = debt_ms.id AND paid.status = %s),0))";
            array_push($params, 'cancelled', 'paid');
        }
        if ($search !== '') {
            $variants=array($search,$search_normalized);
            $variants[]=strtr($search_normalized,array('ی'=>'ي','ک'=>'ك'));
            $variants[]=strtr($search_normalized,array('0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'));
            $variants[]=strtr($search_normalized,array('0'=>'٠','1'=>'١','2'=>'٢','3'=>'٣','4'=>'٤','5'=>'٥','6'=>'٦','7'=>'٧','8'=>'٨','9'=>'٩'));
            $variants=array_values(array_unique(array_filter($variants,'strlen')));
            $search_groups=array();
            foreach($variants as $variant){
                $like='%'.$wpdb->esc_like($variant).'%';
                $search_groups[]='(member_code LIKE %s OR card_number LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR phone LIKE %s OR device_user_id LIKE %s)';
                array_push($params,$like,$like,$like,$like,$like,$like);
            }
            $search_alternatives=array('('.implode(' OR ',$search_groups).')');
            $search_digits=preg_replace('/\D+/u','',$search_normalized);
            if(is_string($search_digits)&&$search_digits!==''&&(string)(int)$search_digits===(string)ltrim($search_digits,'0')){$search_alternatives[]="{$members_table}.id=%d";$params[]=(int)$search_digits;}
            if(is_string($search_digits)&&strlen($search_digits)>=6){
                $search_alternatives[]="REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+',''),'(',''),')',''),'.','') LIKE %s";
                $params[]='%'.$wpdb->esc_like($search_digits).'%';
            }
            $search_tokens=preg_split('/\s+/u',trim($search_normalized),-1,PREG_SPLIT_NO_EMPTY);
            if(is_array($search_tokens)&&count($search_tokens)>1){
                $token_groups=array();
                foreach($search_tokens as $token){
                    $like='%'.$wpdb->esc_like($token).'%';
                    $token_groups[]='(member_code LIKE %s OR card_number LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR phone LIKE %s OR device_user_id LIKE %s)';
                    array_push($params,$like,$like,$like,$like,$like,$like);
                }
                $search_alternatives[]='('.implode(' AND ',$token_groups).')';
            }
            $where[]='('.implode(' OR ',$search_alternatives).')';
        }
        $where_sql = implode(' AND ', $where);
        $members_table_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        $count_sql = "SELECT COUNT(*) FROM {$members_table_sql} WHERE {$where_sql}";
        $wpdb->last_error = '';
        $total_raw = $wpdb->get_var($wpdb->prepare($count_sql, $params));
        if (!empty($wpdb->last_error) || $total_raw === null) { return new WP_Error('wsm_club_member_search_failed','جست‌وجو و شمارش اعضای باشگاه انجام نشد.',array('status'=>500)); }
        $total = (int) $total_raw;
        $offset = ($page - 1) * $per_page;
        $order_sql = 'last_name ASC, first_name ASC, id DESC';
        $order_params = array();
        if ($search !== '' && !empty($args['relevance'])) {
            $needle = $search_normalized !== '' ? $search_normalized : $search;
            $exact = $needle;
            $prefix = $wpdb->esc_like($needle) . '%';
            $contains = '%' . $wpdb->esc_like($needle) . '%';
            $order_sql = "CASE
                WHEN member_code=%s OR card_number=%s OR phone=%s OR device_user_id=%s THEN 0
                WHEN CONCAT_WS(' ',first_name,last_name)=%s THEN 1
                WHEN member_code LIKE %s OR card_number LIKE %s OR phone LIKE %s OR device_user_id LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR CONCAT_WS(' ',first_name,last_name) LIKE %s THEN 2
                WHEN member_code LIKE %s OR card_number LIKE %s OR phone LIKE %s OR device_user_id LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR CONCAT_WS(' ',first_name,last_name) LIKE %s THEN 3
                ELSE 4 END ASC, CHAR_LENGTH(CONCAT_WS(' ',first_name,last_name)) ASC, last_name ASC, first_name ASC, id DESC";
            $order_params = array($exact,$exact,$exact,$exact,$exact,$prefix,$prefix,$prefix,$prefix,$prefix,$prefix,$prefix,$contains,$contains,$contains,$contains,$contains,$contains,$contains);
        }
        $query = "SELECT * FROM {$members_table_sql} WHERE {$where_sql} ORDER BY {$order_sql} LIMIT %d OFFSET %d";
        $query_params = array_merge($params, $order_params, array($per_page, $offset));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($query, $query_params));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_member_search_failed','خواندن نتایج اعضای باشگاه انجام نشد.',array('status'=>500)); }
        $rows = (array) $rows;
        $member_ids = array_map(function ($row) { return (int) $row->id; }, $rows);
        $latest_memberships = array();
        if ($member_ids) {
            $member_ids_sql = implode(',', array_map('absint', $member_ids));
            $latest_rows = $wpdb->get_results(
                "SELECT recent.* FROM {$memberships_table} recent INNER JOIN (SELECT member_id,MAX(id) AS latest_id FROM {$memberships_table} WHERE status<>'cancelled' AND member_id IN ({$member_ids_sql}) GROUP BY member_id) latest ON latest.latest_id=recent.id",
                ARRAY_A
            );
            if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_latest_membership_lookup','خواندن آخرین عضویت‌های ورزشکاران انجام نشد.',array('status'=>500)); }
            foreach ((array) $latest_rows as $latest_row) { $latest_memberships[(int) $latest_row['member_id']] = (object) $latest_row; }
        }
        if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations','pos_debt_by_member')) { return new WP_Error('wsm_club_pos_debt_unavailable','محاسبهٔ بدهی فروش حضوری برای فهرست اعضا در دسترس نیست.',array('status'=>503)); }
        $presence = array();
        if ($member_ids && !empty($args['include_presence'])) {
            $attendance_table_sql = '`' . str_replace('`', '``', self::table('attendance')) . '`';
            $member_ids_sql = implode(',', array_map('absint', $member_ids));
            $presence_rows = $wpdb->get_results("SELECT a.member_id,a.direction,a.occurred_at FROM {$attendance_table_sql} a LEFT JOIN {$attendance_table_sql} newer ON newer.member_id=a.member_id AND newer.decision='allowed' AND (newer.occurred_at>a.occurred_at OR (newer.occurred_at=a.occurred_at AND newer.id>a.id)) WHERE a.decision='allowed' AND a.member_id IN ({$member_ids_sql}) AND newer.id IS NULL", ARRAY_A);
            if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_member_presence_lookup_failed','خواندن وضعیت ورود و خروج ورزشکاران انجام نشد.',array('status'=>500)); }
            foreach ((array) $presence_rows as $presence_row) { $presence[(int)$presence_row['member_id']]=$presence_row; }
        }
        $pos_debts = WSM_Club_Operations::pos_debt_by_member($member_ids);
        if (is_wp_error($pos_debts)) { return $pos_debts; }
        $items = array();
        foreach ($rows as $row) {
            $latest = isset($latest_memberships[(int) $row->id]) ? $latest_memberships[(int) $row->id] : false;
            $item = self::format_member($row, isset($pos_debts[(int) $row->id]) ? $pos_debts[(int) $row->id] : 0.0, $latest);
            if (is_wp_error($item)) { return $item; }
            if (!empty($args['include_presence'])) { $last=$presence[(int)$row->id]??null;$item['presence_state']=$last&&($last['direction']??'')==='in'?'inside':'outside';$item['last_attendance_at']=$last?(string)$last['occurred_at']:''; }
            $items[] = $item;
        }
        return array(
            'items' => $items,
            'total' => $total,
            'total_pages' => (int) ceil($total / $per_page),
            'page' => $page,
        );
    }

    public static function get_member($id) {
        global $wpdb;$wpdb->last_error='';$row = self::fetch_member($id);
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_member_lookup_failed','خواندن پروندهٔ عضو انجام نشد.',array('status'=>500));
        if (!$row) {
            return new WP_Error('wsm_club_member_missing', 'عضو باشگاه پیدا نشد.', array('status' => 404));
        }
        if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations','pos_debt_by_member')) { return new WP_Error('wsm_club_pos_debt_unavailable','محاسبهٔ بدهی فروش حضوری برای پروندهٔ عضو در دسترس نیست.',array('status'=>503)); }
        $pos_debts = WSM_Club_Operations::pos_debt_by_member(array((int) $row->id));
        if (is_wp_error($pos_debts)) { return $pos_debts; }
        $item = self::format_member($row, isset($pos_debts[(int) $row->id]) ? $pos_debts[(int) $row->id] : 0.0);
        $memberships = self::list_memberships(array('member_id' => (int) $id, 'per_page' => 100));
        if (is_wp_error($memberships)) { return $memberships; }
        $payments = self::list_payments(array('member_id' => (int) $id, 'per_page' => 100));
        if (is_wp_error($payments)) { return $payments; }
        $item['memberships'] = $memberships['items'];
        $item['payments'] = $payments['items'];
        return $item;
    }

    public static function save_member($data, $id = 0, $leave_device_user_id_unassigned = false) {
        global $wpdb;
        if (!is_array($data)) {
            return new WP_Error('wsm_club_member_invalid', 'اطلاعات عضو نامعتبر است.', array('status' => 400));
        }
        if(array_key_exists('national_id',$data)){
            $identity=WSM_Athlete_Profile_Fields::normalize(array('national_id'=>$data['national_id']));
            if(is_wp_error($identity))return $identity;
            $data['national_id']=$identity['national_id'];
        }
        $first = array_key_exists('first_name', $data) ? self::text($data['first_name'], 100) : '';
        $last = array_key_exists('last_name', $data) ? self::text($data['last_name'], 100) : '';
        if ($id) {
            $wpdb->last_error='';$before = self::fetch_member($id);
            if(!empty($wpdb->last_error))return new WP_Error('wsm_club_member_edit_lookup_failed','خواندن پروندهٔ عضو برای ویرایش انجام نشد.',array('status'=>500));
            if (!$before) {
                return new WP_Error('wsm_club_member_missing', 'عضو باشگاه پیدا نشد.', array('status' => 404));
            }
            if ((string) $before->status === 'archived' && trim((string) $before->phone) === '' && trim((string) $before->email) === '') {
                return new WP_Error('wsm_club_member_anonymized', 'این پرونده حذف و ناشناس شده و قابل ویرایش یا بازیابی نیست.', array('status' => 410));
            }
            $first = array_key_exists('first_name', $data) ? $first : $before->first_name;
            $last = array_key_exists('last_name', $data) ? $last : $before->last_name;
        }
        if (trim($first) === '' || trim($last) === '') {
            return new WP_Error('wsm_club_name_required', 'نام و نام خانوادگی عضو الزامی است.', array('status' => 400));
        }
        $status = isset($data['status']) && in_array($data['status'], array('active','paused','archived'), true) ? $data['status'] : ($id ? $before->status : 'active');
        $phone = array_key_exists('phone', $data) ? self::phone($data['phone']) : ($id ? $before->phone : '');
        if ($phone === '' && (!$id || array_key_exists('phone', $data))) {
            return new WP_Error('wsm_club_phone_required', 'شمارهٔ تماس عضو را وارد کنید.', array('status' => 400));
        }
        $email_value = array_key_exists('email', $data) ? $data['email'] : ($id ? $before->email : '');
        if ($email_value !== null && !is_scalar($email_value)) {
            return new WP_Error('wsm_club_email_invalid', 'ایمیل عضو معتبر نیست.', array('status' => 400));
        }
        $email_input = is_scalar($email_value) ? trim((string) $email_value) : '';
        if ($email_input !== '' && !is_email($email_input)) {
            return new WP_Error('wsm_club_email_invalid', 'ایمیل عضو معتبر نیست.', array('status' => 400));
        }
        $email = $email_input === '' ? '' : sanitize_email($email_input);
        if ($email !== '' && !is_email($email)) {
            return new WP_Error('wsm_club_email_invalid', 'ایمیل عضو معتبر نیست.', array('status' => 400));
        }
        $device_user_id = '';
        if (array_key_exists('device_user_id', $data)) {
            $device_user_id = self::normalize_device_user_id($data['device_user_id']);
            if ($device_user_id === false) {
                return new WP_Error('wsm_club_device_uid_invalid', 'شناسهٔ دستگاه باید عددی بین ۱ تا ۴۲۹۴۹۶۷۲۹۵ باشد.', array('status' => 400));
            }
            // The form says empty means automatic. On edit, that automatic value is this member's ID.
            if ($device_user_id === '' && $id) {
                $device_user_id = self::normalize_device_user_id((string) $id);
                if ($device_user_id === false) {
                    return new WP_Error('wsm_club_device_uid_invalid', 'شناسهٔ خودکار عضو خارج از محدودهٔ قابل‌پشتیبانی دستگاه است.', array('status' => 400));
                }
            }
        } elseif ($id) {
            // Partial updates that omit this field must preserve the existing value.
            $device_user_id = (string) $before->device_user_id;
        }
        if ($device_user_id !== '') {
            $uid_exists = self::device_user_id_exists($device_user_id, $id);
            if (is_wp_error($uid_exists)) { return $uid_exists; }
            if ($uid_exists) {
                return new WP_Error('wsm_club_device_uid_exists', 'این شناسهٔ دستگاه برای عضو دیگری ثبت شده است.', array('status' => 409));
            }
        }
        $card = array_key_exists('card_number', $data) ? trim(self::text($data['card_number'], 80)) : ($id ? (string) $before->card_number : '');
        $card = WSM_Persian_Normalizer::normalize($card);
        if ($card !== '' && !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $card)) {
            return new WP_Error('wsm_club_card_invalid', 'شمارهٔ کارت باید شامل حروف لاتین، عدد، خط تیره یا زیرخط باشد.', array('status' => 400));
        }
        if ($card !== '') {
            $card_sql = 'SELECT id FROM ' . self::table('members') . ' WHERE card_number = %s' . ($id ? ' AND id <> %d' : '') . ' LIMIT 1';
            $card_args = $id ? array($card, (int) $id) : array($card);
            if ($wpdb->get_var($wpdb->prepare($card_sql, $card_args))) {
                return new WP_Error('wsm_club_card_exists', 'این شمارهٔ کارت برای عضو دیگری ثبت شده است.', array('status' => 409));
            }
        }
        $date_fields = array();
        foreach (array('join_date', 'birth_date', 'insurance_expiry') as $date_key) {
            if (array_key_exists($date_key, $data)) {
                $date_value = self::optional_date($data[$date_key]);
            } elseif ($id) {
                $date_value = isset($before->{$date_key}) && $before->{$date_key} !== '0000-00-00' ? $before->{$date_key} : null;
            } else {
                $date_value = $date_key === 'join_date' ? self::today() : null;
            }
            if ($date_value === false) {
                return new WP_Error('wsm_club_date_invalid', 'یکی از تاریخ‌های عضویت، تولد یا بیمه معتبر نیست.', array('status' => 400));
            }
            $date_fields[$date_key] = $date_value;
        }
        $gender_allowed = array('', 'female', 'male', 'other', 'unspecified');
        $marital_allowed = array('', 'single', 'married', 'divorced', 'widowed', 'unspecified');
        $gender = array_key_exists('gender', $data) ? sanitize_key(self::text($data['gender'], 20)) : ($id ? (string) $before->gender : '');
        $marital = array_key_exists('marital_status', $data) ? sanitize_key(self::text($data['marital_status'], 20)) : ($id ? (string) $before->marital_status : '');
        if (!in_array($gender, $gender_allowed, true) || !in_array($marital, $marital_allowed, true)) {
            return new WP_Error('wsm_club_profile_invalid', 'جنسیت یا وضعیت تأهل معتبر نیست.', array('status' => 400));
        }
        $insurance = array_key_exists('insurance_number', $data) ? self::text($data['insurance_number'], 80) : ($id ? (string) $before->insurance_number : '');
        $address = array_key_exists('address', $data) ? sanitize_textarea_field(is_scalar($data['address']) ? (string) $data['address'] : '') : ($id ? (string) $before->address : '');
        $relations = array();
        foreach (array('collection_id' => 'collections', 'sport_id' => 'sports') as $key => $table_name) {
            $value = array_key_exists($key, $data) ? self::id($data[$key]) : ($id ? (int) $before->{$key} : 0);
            $unchanged_existing = $id && $before && $value === (int) $before->{$key};
            if ($value) {
                $exists = $unchanged_existing
                    ? WSM_Club_Operations::entity_exists($table_name, $value, true)
                    : WSM_Club_Operations::entity_exists($table_name, $value, false);
                if (!$exists) {
                    return new WP_Error('wsm_club_reference_invalid', 'مجموعه یا رشتهٔ انتخاب‌شده پیدا نشد.', array('status' => 400));
                }
            }
            $relations[$key] = $value;
        }
        $coach_id = array_key_exists('coach_id', $data) ? self::id($data['coach_id']) : ($id ? (int) $before->coach_id : 0);
        if ($coach_id && !self::fetch_staff($coach_id)) {
            return new WP_Error('wsm_club_coach_invalid', 'مربی انتخاب‌شده پیدا نشد.', array('status' => 400));
        }
        $consent = array_key_exists('sms_consent', $data) ? (rest_sanitize_boolean($data['sms_consent']) ? 1 : 0) : ($id ? (int) $before->sms_consent : 0);
        $notes = array_key_exists('notes', $data) ? sanitize_textarea_field(is_scalar($data['notes']) ? (string) $data['notes'] : '') : ($id ? $before->notes : '');
        $now = self::now();
        if ($id) {
            $old = array('name' => trim($before->first_name . ' ' . $before->last_name), 'status' => $before->status, 'sms_consent' => (int) $before->sms_consent);
            $updated = $wpdb->update(self::table('members'), array(
                'first_name' => $first,
                'last_name' => $last,
                'phone' => $phone,
                'email' => $email,
                'device_user_id' => $device_user_id,
                'card_number' => $card,
                'join_date' => $date_fields['join_date'],
                'birth_date' => $date_fields['birth_date'],
                'gender' => $gender,
                'marital_status' => $marital,
                'insurance_number' => $insurance,
                'insurance_expiry' => $date_fields['insurance_expiry'],
                'address' => $address,
                'collection_id' => $relations['collection_id'],
                'sport_id' => $relations['sport_id'],
                'coach_id' => $coach_id,
                'status' => $status,
                'sms_consent' => $consent,
                'notes' => $notes,
                'updated_at' => $now,
            ), array('id' => (int) $id));
            if ($updated === false) {
                return new WP_Error('wsm_club_save_failed', 'ذخیرهٔ عضو انجام نشد.', array('status' => 500));
            }
            $member_id = (int) $id;
            WSM_Activity_Log::log('update', 'club_member', $member_id, $old['name'], $old, array('name' => trim($first . ' ' . $last), 'status' => $status, 'sms_consent' => $consent), 'success');
        } else {
            $pending_code = 'PENDING-' . str_replace('-', '', wp_generate_uuid4());
            $inserted = $wpdb->insert(self::table('members'), array(
                'member_code' => $pending_code,
                'first_name' => $first,
                'last_name' => $last,
                'phone' => $phone,
                'email' => $email,
                'device_user_id' => '',
                'card_number' => $card,
                'join_date' => $date_fields['join_date'],
                'birth_date' => $date_fields['birth_date'],
                'gender' => $gender,
                'marital_status' => $marital,
                'insurance_number' => $insurance,
                'insurance_expiry' => $date_fields['insurance_expiry'],
                'address' => $address,
                'collection_id' => $relations['collection_id'],
                'sport_id' => $relations['sport_id'],
                'coach_id' => $coach_id,
                'status' => $status,
                'sms_consent' => $consent,
                'notes' => $notes,
                'created_at' => $now,
                'updated_at' => $now,
            ));
            $member_id = (int) $wpdb->insert_id;
            if ($inserted === false || $member_id < 1) {
                return new WP_Error('wsm_club_save_failed', 'ثبت عضو انجام نشد.', array('status' => 500));
            }
            $code = 'GYM' . str_pad((string) $member_id, 7, '0', STR_PAD_LEFT);
            $uid = $leave_device_user_id_unassigned ? '' : ($device_user_id !== '' ? $device_user_id : self::normalize_device_user_id((string) $member_id));
            if (!$leave_device_user_id_unassigned && ($uid === false || $uid === '')) {
                $deleted = self::discard_pending_member($member_id);
                if (!$deleted) { return new WP_Error('wsm_club_save_failed', 'شناسهٔ خودکار خارج از محدوده است و پاک‌سازی پروندهٔ ناقص انجام نشد.', array('status' => 500)); }
                return new WP_Error('wsm_club_device_uid_invalid', 'شناسهٔ خودکار عضو خارج از محدودهٔ قابل‌پشتیبانی دستگاه است.', array('status' => 400));
            }
            // Re-check after INSERT: an explicit ID can collide with this newly allocated member ID.
            $uid_exists = self::device_user_id_exists($uid, $member_id);
            if (is_wp_error($uid_exists) || $uid_exists) {
                $deleted = self::discard_pending_member($member_id);
                if (!$deleted) { return new WP_Error('wsm_club_save_failed', 'شناسهٔ دستگاه تکراری/بررسی‌ناپذیر بود و پاک‌سازی پروندهٔ ناقص انجام نشد.', array('status' => 500)); }
                if (is_wp_error($uid_exists)) { return $uid_exists; }
                return new WP_Error('wsm_club_device_uid_exists', 'این شناسهٔ دستگاه برای عضو دیگری ثبت شده است.', array('status' => 409));
            }
            $assigned = $wpdb->update(self::table('members'), array('member_code' => $code, 'device_user_id' => $uid), array('id' => $member_id));
            if ($assigned !== 1) {
                $deleted = self::discard_pending_member($member_id);
                if (!$deleted) { return new WP_Error('wsm_club_save_failed', 'ذخیرهٔ شناسهٔ دستگاه و پاک‌سازی پروندهٔ ناقص انجام نشد.', array('status' => 500)); }
                return new WP_Error('wsm_club_save_failed', 'ذخیرهٔ عضو انجام نشد.', array('status' => 500));
            }
        }
        if(array_key_exists('national_id',$data)&&!WSM_Athlete_Profile_Fields::store_national_id($member_id,$data['national_id'])){
            if(!$id&&!self::discard_pending_member($member_id))return new WP_Error('wsm_athlete_profile_cleanup_failed','ذخیرهٔ اطلاعات کامل نشد؛ برای بررسی پروندهٔ ناقص با پذیرش تماس بگیرید.',array('status'=>503));
            return new WP_Error('wsm_athlete_national_id_save_failed','ذخیرهٔ کد ملی تأیید نشد؛ پرونده را بررسی و دوباره تلاش کنید.',array('status'=>503));
        }
        if(!$id){
            WSM_Activity_Log::log('create', 'club_member', $member_id, trim($first . ' ' . $last), '', array('member_code' => $code, 'status' => $status, 'sms_consent' => $consent), 'success');
        }
        $wpdb->last_error='';$member = self::fetch_member($member_id);$member_read_error=(string)$wpdb->last_error;
        if ($member && class_exists('WSM_Club_Operations')) {
            $phonebook_sync = WSM_Club_Operations::sync_member_to_phonebook($member);
            if (is_wp_error($phonebook_sync) && function_exists('error_log')) {
                error_log('WSM phonebook sync failed for club member #' . (int) $member_id . ': ' . $phonebook_sync->get_error_code());
            }
        }
        if (!$id && $member && !empty($member->sms_consent) && class_exists('WSM_Club_Operations')) {
            WSM_Club_Operations::trigger_sms_event('welcome', $member);
        }
        self::invalidate_overview_cache();
        if(!$member){if($member_read_error!=='')error_log('[WSM Club] Member saved; response read-back and optional phonebook/SMS side effects were deferred.');return array('id'=>$member_id,'member_code'=>$id?(string)$before->member_code:(string)$code,'first_name'=>$first,'last_name'=>$last,'status'=>$status,'phone'=>$phone,'response_compact'=>true,'side_effects_deferred'=>true);}
        return self::format_member($member);
    }

    public static function delete_member($id) {
        global $wpdb;
        $id = absint($id);
        $members_table = self::table('members');
        // Serialize deletes of the same member so two concurrent requests cannot race the
        // post-commit privacy cleanup; the waiting request then sees the anonymized row and
        // returns the idempotent success result instead of a misleading 503.
        $delete_lock = 'wsm_member_delete_' . $id;
        $wpdb->last_error = '';
        $lock_state = (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)', $delete_lock));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_member_delete_lock_failed', 'دریافت قفل حذف عضو انجام نشد؛ دوباره تلاش کنید.', array('status' => 500)); }
        if ($lock_state !== '1') { return new WP_Error('wsm_club_member_delete_busy', 'حذف این ورزشکار هم‌اکنون در حال انجام است؛ چند لحظه بعد نتیجه را بررسی کنید.', array('status' => 409)); }
        try {
            $wpdb->last_error='';$row = self::fetch_member($id);
            if(!empty($wpdb->last_error))return new WP_Error('wsm_club_member_delete_lookup_failed','خواندن پروندهٔ عضو برای حذف انجام نشد.',array('status'=>500));
            if (!$row) {
                return new WP_Error('wsm_club_member_missing', 'عضو باشگاه پیدا نشد.', array('status' => 404));
            }
            if ((string) $row->status === 'archived' && trim((string) $row->phone) === '' && trim((string) $row->email) === '') {
                if (class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'anonymize_athlete_order_personal_data')) {
                    $retry = WSM_Club_Operations::anonymize_athlete_order_personal_data((int) $id);
                    if (is_wp_error($retry)) { return $retry; }
                }
                if (class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'anonymize_athlete_portal_data')) { WSM_Club_Operations::anonymize_athlete_portal_data((int) $id); }
                if(!WSM_Athlete_Profile_Fields::store_national_id((int)$id,''))return new WP_Error('wsm_athlete_privacy_cleanup_failed','پاک‌سازی کد ملی تأیید نشد؛ حذف را دوباره اجرا کنید.',array('status'=>503));
                return array('ok' => true, 'id' => (int) $id, 'name' => trim((string) $row->first_name . ' ' . (string) $row->last_name), 'history_retained' => true, 'already_anonymized' => true);
            }
            $member_id = (int) $id;
            $display_name = trim((string) $row->first_name . ' ' . (string) $row->last_name);
            if ($display_name === '') { $display_name = (string) $row->member_code; }
            $display_name = function_exists('mb_substr') ? mb_substr($display_name, 0, 100, 'UTF-8') : substr($display_name, 0, 100);
            $changes = array(
                'first_name' => $display_name,
                'last_name' => '',
                'phone' => '',
                'email' => '',
                'card_number' => '',
                'device_user_id' => '',
                'birth_date' => null,
                'gender' => '',
                'marital_status' => '',
                'insurance_number' => '',
                'insurance_expiry' => null,
                'address' => '',
                'collection_id' => 0,
                'sport_id' => 0,
                'coach_id' => 0,
                'sms_consent' => 0,
                'notes' => '',
                'status' => 'archived',
                'updated_at' => self::now(),
            );
            if ($wpdb->query('START TRANSACTION') === false) {
                return new WP_Error('wsm_club_member_delete_transaction_failed', 'آغاز پاک‌سازی پرونده انجام نشد؛ هیچ داده‌ای تغییر نکرد.', array('status' => 500));
            }
            $wpdb->last_error = '';
            $ok = $wpdb->update($members_table, $changes, array('id' => $member_id));
            if ($ok === false || !empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('wsm_club_member_delete_failed', 'پاک‌سازی اطلاعات شخصی عضو انجام نشد؛ سوابق تغییری نکردند.', array('status' => 500));
            }
            // Remove the reusable contact row so the old mobile number is not retained or reserved.
            $phonebook = $wpdb->prefix . 'wsm_club_phonebook';
            $wpdb->last_error = '';
            $wpdb->delete($phonebook, array('member_id' => $member_id), array('%d'));
            if (!empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('wsm_club_member_phonebook_cleanup_failed', 'پاک‌سازی پیوند دفتر تلفن انجام نشد؛ تراکنش بازگردانده شد.', array('status' => 500));
            }
            $attendance_table = self::table('attendance');
            $wpdb->last_error = '';
            $attendance_clean = $wpdb->update($attendance_table, array('device_user_id' => '', 'scan_value' => ''), array('member_id' => $member_id));
            if ($attendance_clean === false || !empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('wsm_club_member_attendance_cleanup_failed', 'پاک‌سازی شناسه‌های شخصی از سابقهٔ تردد انجام نشد؛ تراکنش بازگردانده شد.', array('status' => 500));
            }
            if (class_exists('WSM_Club_Operations')) {
                $sms_table = WSM_Club_Operations::table('sms_log');
                $wpdb->last_error = '';
                $wpdb->update($sms_table, array('phone' => '', 'detail' => '', 'provider_ref' => ''), array('member_id' => $member_id));
                if (!empty($wpdb->last_error)) {
                    $wpdb->query('ROLLBACK');
                    return new WP_Error('wsm_club_member_sms_cleanup_failed', 'پاک‌سازی اطلاعات تماس از گزارش پیامک انجام نشد؛ تراکنش بازگردانده شد.', array('status' => 500));
                }
            }
            if ($wpdb->query('COMMIT') === false) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('wsm_club_member_delete_commit_failed', 'ثبت نهایی پاک‌سازی انجام نشد؛ تراکنش بازگردانده شد.', array('status' => 500));
            }
            if(!WSM_Athlete_Profile_Fields::store_national_id($member_id,''))return new WP_Error('wsm_athlete_privacy_cleanup_failed','پاک‌سازی کد ملی تأیید نشد؛ حذف را دوباره اجرا کنید.',array('status'=>503));
            if (method_exists(__CLASS__, 'remove_athlete_avatar')) { self::remove_athlete_avatar($member_id); }
            if (class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'anonymize_athlete_order_personal_data')) {
                $order_privacy = WSM_Club_Operations::anonymize_athlete_order_personal_data($member_id);
                if (is_wp_error($order_privacy)) { return $order_privacy; }
            }
            if (class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'anonymize_athlete_portal_data')) { WSM_Club_Operations::anonymize_athlete_portal_data($member_id); }
            if (class_exists('WSM_Activity_Log')) {
                WSM_Activity_Log::log('delete', 'club_member', $member_id, $display_name, array('status' => (string) $row->status), array('status' => 'anonymized', 'history_retained' => true), 'success');
            }
            self::invalidate_overview_cache();
            return array('ok' => true, 'id' => $member_id, 'name' => $display_name, 'history_retained' => true);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $delete_lock));
        }
    }

    public static function archive_member($id) {
        global $wpdb;$id=self::id($id);$wpdb->last_error='';$row=self::fetch_member($id);
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_member_archive_lookup_failed','خواندن پروندهٔ عضو برای بایگانی انجام نشد.',array('status'=>500));
        if(!$row)return new WP_Error('wsm_club_member_missing','عضو باشگاه پیدا نشد.',array('status'=>404));
        if((string)$row->status==='archived'){$result=self::format_member($row);$result['idempotent_replay']=true;return $result;}
        $updated_at=self::now();$ok=$wpdb->update(self::table('members'),array('status'=>'archived','updated_at'=>$updated_at),array('id'=>$id,'status'=>(string)$row->status),array('%s','%s'),array('%d','%s'));
        if($ok===false)return new WP_Error('wsm_club_member_archive_failed','بایگانی عضو به‌علت خطای دیتابیس انجام نشد.',array('status'=>500));
        if($ok!==1)return new WP_Error('wsm_club_member_archive_conflict','وضعیت عضو هم‌زمان تغییر کرده است؛ فهرست را تازه کنید.',array('status'=>409));
        WSM_Activity_Log::log('update','club_member',$id,trim($row->first_name.' '.$row->last_name),array('status'=>$row->status),array('status'=>'archived'),'success');
        $archived_member=clone $row;$archived_member->status='archived';$archived_member->updated_at=$updated_at;
        if(class_exists('WSM_Club_Operations')){$phonebook_sync=WSM_Club_Operations::sync_member_to_phonebook($archived_member);if(is_wp_error($phonebook_sync)&&function_exists('error_log'))error_log('WSM phonebook archive sync failed for club member #'.$id.': '.$phonebook_sync->get_error_code());}
        self::invalidate_overview_cache();return self::format_member($archived_member);
    }

    public static function list_plans($include_inactive = false, $page = 1, $per_page = 200) {
        global $wpdb;
        $where = $include_inactive ? '1=%d' : 'active=%d';
        $page = max(1, (int) $page);
        $per_page = min(500, max(1, (int) $per_page));
        $offset = ($page - 1) * $per_page;
        $plans_sql = '`' . str_replace('`', '``', self::table('plans')) . '`';
        $filter_value = 1;
        $wpdb->last_error = '';
        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$plans_sql} WHERE {$where}", $filter_value));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_plan_lookup_failed', 'شمارش تعرفه‌های باشگاه انجام نشد.', array('status' => 500)); }
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$plans_sql} WHERE {$where} ORDER BY active DESC, name ASC, id DESC LIMIT %d OFFSET %d", $filter_value, $per_page, $offset));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_plan_lookup_failed', 'خواندن تعرفه‌های باشگاه انجام نشد.', array('status' => 500)); }
        return array('items' => array_map(array(__CLASS__, 'format_plan'), (array) $rows), 'total' => $total, 'page' => $page, 'per_page' => $per_page, 'total_pages' => (int) ceil($total / $per_page));
    }

    public static function save_plan($data, $id = 0) {
        global $wpdb;
        if (!is_array($data)) {
            return new WP_Error('wsm_club_plan_invalid', 'اطلاعات طرح نامعتبر است.', array('status' => 400));
        }
        $before = $id ? self::fetch_plan($id) : null;
        if ($id && !$before) {
            return new WP_Error('wsm_club_plan_missing', 'طرح عضویت پیدا نشد.', array('status' => 404));
        }
        $before_fingerprint=$before?hash('sha256',wp_json_encode(array((int)$before->id,(string)$before->name,(int)$before->duration_days,(string)$before->price,(int)$before->max_visits,(int)($before->collection_id??0),(int)($before->sport_id??0),(string)($before->start_time??''),(string)($before->end_time??''),(int)($before->pool_access??0),$before->sessions_per_week===null?null:(int)$before->sessions_per_week,(string)($before->description??''),(int)$before->active,(string)($before->updated_at??'')))):'';
        $name = array_key_exists('name', $data) ? self::text($data['name'], 120) : ($before ? $before->name : '');
        if ($name === '') {
            return new WP_Error('wsm_club_plan_name_required', 'نام طرح الزامی است.', array('status' => 400));
        }
        $duration = array_key_exists('duration_days', $data) ? self::strict_non_negative_integer($data['duration_days']) : ($before ? (int) $before->duration_days : 0);
        if ($duration === false || $duration < 1 || $duration > 3650) {
            return new WP_Error('wsm_club_plan_duration_invalid', 'مدت طرح باید بین ۱ تا ۳۶۵۰ روز باشد.', array('status' => 400));
        }
        $price = self::amount(array_key_exists('price', $data) ? $data['price'] : ($before ? $before->price : null), 'شهریهٔ طرح', true);
        if (is_wp_error($price)) { return $price; }
        $visits = array_key_exists('max_visits', $data) ? self::strict_non_negative_integer($data['max_visits']) : ($before ? (int) $before->max_visits : 0);
        if ($visits === false || $visits < 0 || $visits > 100000) {
            return new WP_Error('wsm_club_plan_visits_invalid', 'تعداد جلسات خارج از محدوده است.', array('status' => 400));
        }
        $description = array_key_exists('description', $data) ? sanitize_textarea_field(is_scalar($data['description']) ? (string) $data['description'] : '') : ($before ? $before->description : '');
        $active = array_key_exists('active', $data) ? (rest_sanitize_boolean($data['active']) ? 1 : 0) : ($before ? (int) $before->active : 1);
        $relations = array();
        foreach (array('collection_id' => 'collections', 'sport_id' => 'sports') as $key => $table_name) {
            $value = array_key_exists($key, $data) ? self::id($data[$key]) : ($before && isset($before->{$key}) ? (int) $before->{$key} : 0);
            if ($value && !WSM_Club_Operations::entity_exists($table_name, $value)) {
                return new WP_Error('wsm_club_reference_invalid', 'مجموعه یا رشتهٔ تعرفه پیدا نشد.', array('status' => 400));
            }
            $relations[$key] = $value;
        }
        $time_values = array();
        foreach (array('start_time' => '00:00', 'end_time' => '23:59') as $key => $fallback) {
            $value = array_key_exists($key, $data) ? self::text($data[$key], 8) : ($before && isset($before->{$key}) ? substr((string) $before->{$key}, 0, 5) : $fallback);
            if (!preg_match('/^(?:[01]?[0-9]|2[0-3]):[0-5][0-9]$/', $value)) {
                return new WP_Error('wsm_club_plan_time_invalid', 'ساعت شروع/پایان تعرفه معتبر نیست.', array('status' => 400));
            }
            $time_values[$key] = strlen($value) === 4 ? '0' . $value . ':00' : $value . ':00';
        }
        $start_minutes = ((int) substr($time_values['start_time'], 0, 2) * 60) + (int) substr($time_values['start_time'], 3, 2);
        $end_minutes = ((int) substr($time_values['end_time'], 0, 2) * 60) + (int) substr($time_values['end_time'], 3, 2);
        if ($start_minutes >= $end_minutes) {
            return new WP_Error('wsm_club_plan_time_invalid', 'ساعت پایان تعرفه باید بعد از ساعت شروع باشد.', array('status' => 400));
        }
        $pool = array_key_exists('pool_access', $data) ? (rest_sanitize_boolean($data['pool_access']) ? 1 : 0) : ($before && isset($before->pool_access) ? (int) $before->pool_access : 0);
        $sessions_week = array_key_exists('sessions_per_week', $data) ? self::strict_non_negative_integer($data['sessions_per_week']) : ($before && isset($before->sessions_per_week) ? (int) $before->sessions_per_week : 0);
        if ($sessions_week === false || $sessions_week < 0 || $sessions_week > 21) { return new WP_Error('wsm_club_plan_sessions_invalid', 'تعداد جلسات هفتگی باید حداکثر ۲۱ باشد.', array('status' => 400)); }
        $values = array('name' => $name, 'duration_days' => $duration, 'price' => $price, 'max_visits' => $visits, 'collection_id' => $relations['collection_id'], 'sport_id' => $relations['sport_id'], 'start_time' => $time_values['start_time'], 'end_time' => $time_values['end_time'], 'pool_access' => $pool, 'sessions_per_week' => $sessions_week, 'description' => $description, 'active' => $active, 'updated_at' => self::now());
        if ($id) {
            $wpdb->last_error='';if($wpdb->query('START TRANSACTION')===false)return new WP_Error('wsm_club_plan_transaction','آغاز تراکنش ویرایش تعرفه انجام نشد.',array('status'=>500));
            $plans_sql='`'.str_replace('`','``',self::table('plans')).'`';$wpdb->last_error='';$locked_before=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$plans_sql} WHERE id=%d FOR UPDATE",(int)$id));
            if(!empty($wpdb->last_error)){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_plan_lock_failed','قفل‌کردن تعرفه برای ویرایش انجام نشد.',array('status'=>500));}
            if(!$locked_before){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_plan_missing','تعرفه هنگام ویرایش دیگر وجود ندارد.',array('status'=>404));}
            $locked_fingerprint=hash('sha256',wp_json_encode(array((int)$locked_before->id,(string)$locked_before->name,(int)$locked_before->duration_days,(string)$locked_before->price,(int)$locked_before->max_visits,(int)($locked_before->collection_id??0),(int)($locked_before->sport_id??0),(string)($locked_before->start_time??''),(string)($locked_before->end_time??''),(int)($locked_before->pool_access??0),$locked_before->sessions_per_week===null?null:(int)$locked_before->sessions_per_week,(string)($locked_before->description??''),(int)$locked_before->active,(string)($locked_before->updated_at??''))));
            if(!hash_equals($before_fingerprint,$locked_fingerprint)){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_plan_edit_conflict','تعرفه هم‌زمان توسط مدیر دیگری تغییر کرده است؛ اطلاعات تازه را دریافت و تغییر را دوباره اعمال کنید.',array('status'=>409));}
            $wpdb->last_error='';$ok = $wpdb->update(self::table('plans'), $values, array('id' => (int) $id));
            if ($ok === false||!empty($wpdb->last_error)) { $wpdb->query('ROLLBACK');return new WP_Error('wsm_club_save_failed', 'ذخیرهٔ طرح انجام نشد.', array('status' => 500)); }
            if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_plan_commit_failed','ثبت نهایی تغییر تعرفه انجام نشد.',array('status'=>500));}
            $plan_id = (int) $id;
            WSM_Activity_Log::log('update', 'club_plan', $plan_id, $name, array('price' => $before->price, 'active' => (int) $before->active), array('price' => $price, 'active' => $active), 'success');
        } else {
            $values['created_at'] = self::now();
            if ($wpdb->insert(self::table('plans'), $values) === false) { return new WP_Error('wsm_club_save_failed', 'ثبت طرح انجام نشد.', array('status' => 500)); }
            $plan_id = (int) $wpdb->insert_id;
            WSM_Activity_Log::log('create', 'club_plan', $plan_id, $name, '', array('price' => $price, 'duration_days' => $duration), 'success');
        }
        // Build the committed response deterministically; a fallible post-commit read must not
        // turn a successful plan save into an ambiguous retry that can overwrite newer edits.
        $result_plan=(object)array_merge($values,array('id'=>$plan_id));
        return self::format_plan($result_plan);
    }

    public static function archive_plan($id) {
        global $wpdb;$id=self::id($id);if(!$id)return new WP_Error('wsm_club_plan_missing','طرح عضویت پیدا نشد.',array('status'=>404));
        $plan_lifecycle_lock='wsm_plan_lifecycle_'.$id;$wpdb->last_error='';$locked=(string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)',$plan_lifecycle_lock));
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_plan_archive_lock_failed','قفل هماهنگی بایگانی تعرفه دریافت نشد.',array('status'=>500));
        if($locked!=='1')return new WP_Error('wsm_club_plan_archive_busy','خرید یا تغییر دیگری برای این تعرفه در حال اجراست؛ دوباره تلاش کنید.',array('status'=>409));
        try {
            $wpdb->last_error='';$row=self::fetch_plan($id);
            if(!empty($wpdb->last_error))return new WP_Error('wsm_club_plan_archive_lookup_failed','خواندن تعرفه برای بایگانی انجام نشد.',array('status'=>500));
            if(!$row)return new WP_Error('wsm_club_plan_missing','طرح عضویت پیدا نشد.',array('status'=>404));
            if((int)$row->active===0){$result=self::format_plan($row);$result['idempotent_replay']=true;return $result;}
            $updated_at=self::now();$updated=$wpdb->update(self::table('plans'),array('active'=>0,'updated_at'=>$updated_at),array('id'=>$id,'active'=>(int)$row->active),array('%d','%s'),array('%d','%d'));
            if($updated===false)return new WP_Error('wsm_club_plan_archive_failed','بایگانی تعرفه انجام نشد.',array('status'=>500));
            if($updated!==1&&((int)$row->active!==0))return new WP_Error('wsm_club_plan_archive_conflict','تعرفه هم‌زمان تغییر کرده است؛ فهرست را تازه کنید.',array('status'=>409));
            WSM_Activity_Log::log('update','club_plan',$id,$row->name,array('active'=>(int)$row->active),array('active'=>0),'success');
            $row=clone $row;$row->active=0;$row->updated_at=$updated_at;return self::format_plan($row);
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$plan_lifecycle_lock)); }
    }

    /** Permanently remove only an archived, genuinely unused plan; preserve all linked history. */
    public static function delete_plan($id) {
        global $wpdb;$id=self::id($id);
        if(!$id)return new WP_Error('wsm_club_plan_missing','تعرفه پیدا نشد.',array('status'=>404));
        $plan_lifecycle_lock='wsm_plan_lifecycle_'.$id;$wpdb->last_error='';$plan_lifecycle_locked=(string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,10)',$plan_lifecycle_lock));
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_plan_delete_advisory_lock_failed','قفل هماهنگی حذف تعرفه دریافت نشد.',array('status'=>500));
        if($plan_lifecycle_locked!=='1')return new WP_Error('wsm_club_plan_delete_busy','درخواست خرید یا تغییر دیگری برای این تعرفه در حال اجراست؛ دوباره تلاش کنید.',array('status'=>409));
        if($wpdb->query('START TRANSACTION')===false){$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$plan_lifecycle_lock));return new WP_Error('wsm_club_plan_delete_transaction','آغاز تراکنش حذف تعرفه انجام نشد.',array('status'=>500));}
        $fail=function($error)use($wpdb,$plan_lifecycle_lock){$wpdb->query('ROLLBACK');$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$plan_lifecycle_lock));return $error;};
        $wpdb->last_error='';$row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table('plans').' WHERE id=%d FOR UPDATE',$id));
        if(!empty($wpdb->last_error))return $fail(new WP_Error('wsm_club_plan_delete_lock_failed','قفل‌کردن تعرفه برای حذف انجام نشد.',array('status'=>500)));
        if(!$row)return $fail(new WP_Error('wsm_club_plan_missing','تعرفه پیدا نشد.',array('status'=>404)));
        if((int)$row->active===1)return $fail(new WP_Error('wsm_club_plan_delete_active','ابتدا تعرفه را بایگانی کنید؛ تعرفهٔ فعال حذف کامل نمی‌شود.',array('status'=>409)));
        $wpdb->last_error='';$membership_count=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.self::table('memberships').' WHERE plan_id=%d',$id));
        if(!empty($wpdb->last_error))return $fail(new WP_Error('wsm_club_plan_delete_check_failed','بررسی سابقهٔ عضویت‌های تعرفه انجام نشد؛ حذف متوقف شد.',array('status'=>500)));
        if($membership_count>0)return $fail(new WP_Error('wsm_club_plan_in_use','این تعرفه سابقهٔ عضویت دارد؛ برای حفظ سوابق مالی و عضویت فقط آن را بایگانی کنید.',array('status'=>409,'memberships'=>$membership_count)));
        $intents=get_option('wsm_athlete_portal_intents',array());foreach(is_array($intents)?$intents:array() as $intent){if(is_array($intent)&&(string)($intent['intent_type']??'')==='membership'&&absint($intent['plan_id']??0)===$id&&in_array((string)($intent['status']??''),array('requesting','pending','processing','needs_manual_review'),true))return $fail(new WP_Error('wsm_club_plan_pending_portal_order','برای این تعرفه درخواست پورتال یا سفارش پرداختِ در انتظار وجود دارد؛ پس از تعیین‌تکلیف حذف کنید.',array('status'=>409)));}
        if(function_exists('wc_get_orders')){$statuses=function_exists('wc_get_order_statuses')?array_keys((array)wc_get_order_statuses()):array('pending','processing','on-hold','completed','cancelled','refunded','failed');$statuses[]='trash';foreach(array('_wsm_athlete_portal_plan_id','_wsm_plan_id') as $meta_key){$wpdb->last_error='';$orders=wc_get_orders(array('type'=>'shop_order','status'=>array_values(array_unique($statuses)),'limit'=>1,'return'=>'ids','meta_key'=>$meta_key,'meta_value'=>(string)$id));if(is_wp_error($orders)||!empty($wpdb->last_error))return $fail(new WP_Error('wsm_club_plan_delete_woo_check_failed','بررسی سفارش‌های ووکامرس انجام نشد؛ برای جلوگیری از قطع پیوند حذف متوقف شد.',array('status'=>503)));if(!empty($orders))return $fail(new WP_Error('wsm_club_plan_woo_history','این تعرفه به سفارش ووکامرس پیوند دارد؛ برای حفظ تاریخچه فقط بایگانی مجاز است.',array('status'=>409)));}}
        $deleted=$wpdb->delete(self::table('plans'),array('id'=>$id,'active'=>0),array('%d','%d'));if($deleted===false)return $fail(new WP_Error('wsm_club_plan_delete_failed','حذف کامل تعرفه انجام نشد.',array('status'=>500)));if((int)$deleted!==1)return $fail(new WP_Error('wsm_club_plan_delete_conflict','وضعیت تعرفه هم‌زمان تغییر کرد؛ فهرست را تازه کنید.',array('status'=>409)));
        if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$plan_lifecycle_lock));return new WP_Error('wsm_club_plan_delete_commit_failed','ثبت نهایی حذف تعرفه تأیید نشد.',array('status'=>500));}
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$plan_lifecycle_lock));WSM_Activity_Log::log('delete','club_plan',$id,(string)$row->name,array('active'=>0),'','success');return array('ok'=>true,'deleted_id'=>$id,'history_preserved'=>true);
    }

    private static function format_membership($row) {
        $today = self::today();
        $status = (string) $row->status;
        if ($status === 'active' && $row->end_date < $today) { $status = 'expired'; }
        if ($status === 'scheduled' && $row->start_date <= $today && $row->end_date >= $today) { $status = 'active'; }
        return array(
            'id' => (int) $row->id,
            'membership_uuid' => isset($row->client_uuid) ? (string) $row->client_uuid : '',
            'member_id' => (int) $row->member_id,
            'member_code' => isset($row->member_code) ? (string) $row->member_code : '',
            'member_name' => isset($row->member_name) ? (string) $row->member_name : '',
            'plan_id' => (int) $row->plan_id,
            'plan_name' => (string) $row->plan_name,
            'start_date' => (string) $row->start_date,
            'end_date' => (string) $row->end_date,
            'price' => (string) $row->price,
            'discount_amount' => isset($row->discount_amount) ? (string) $row->discount_amount : '0',
            'discount_note' => isset($row->discount_note) ? (string) $row->discount_note : '',
            'paid' => isset($row->paid) ? (float) $row->paid : 0,
            'balance_due' => max(0, (float) $row->price - (isset($row->paid) ? (float) $row->paid : 0)),
            'max_visits' => (int) $row->max_visits,
            'sessions_per_week' => isset($row->sessions_per_week) ? (int) $row->sessions_per_week : null,
            'pool_access' => isset($row->pool_access) ? ((int) $row->pool_access === 1) : null,
            'sessions_used_before' => isset($row->sessions_used_before) ? (int) $row->sessions_used_before : 0,
            'sessions_used' => (isset($row->used_visits) ? (int) $row->used_visits : 0) + (isset($row->sessions_used_before) ? (int) $row->sessions_used_before : 0),
            'freeze_days_total' => isset($row->freeze_days_total) ? (int) $row->freeze_days_total : 0,
            'freeze_until' => isset($row->freeze_until) ? (string) $row->freeze_until : '',
            'status' => $status,
        );
    }

    public static function list_memberships($args = array()) {
        global $wpdb;
        $page = max(1, min(100000, (int) (isset($args['page']) ? $args['page'] : 1)));
        $limit = max(1, min(100, (int) (isset($args['per_page']) ? $args['per_page'] : 50)));
        $member_id = isset($args['member_id']) ? self::id($args['member_id']) : 0;
        $status = isset($args['status']) && in_array($args['status'], array('active','scheduled','expired','frozen','cancelled'), true) ? $args['status'] : '';
        $where = array('1=%d');
        $params = array(1);
        if ($member_id) { $where[] = 'm.member_id = %d'; $params[] = $member_id; }
        if ($status === 'active') {
            $today = self::today();
            $where[] = "((m.status='active' AND m.end_date >= %s) OR (m.status='scheduled' AND m.start_date <= %s AND m.end_date >= %s))";
            array_push($params, $today, $today, $today);
        } elseif ($status === 'expired') {
            $where[] = "(m.status='expired' OR (m.status='active' AND m.end_date < %s))";
            $params[] = self::today();
        } elseif ($status === 'scheduled') {
            $today = self::today();
            $where[] = "m.status='scheduled' AND (m.start_date > %s OR m.end_date < %s)";
            array_push($params, $today, $today);
        } elseif ($status !== '') {
            $where[] = 'm.status = %s';
            $params[] = $status;
        }
        $memberships_table_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        $count_sql = "SELECT COUNT(*) FROM {$memberships_table_sql} AS m WHERE " . implode(' AND ', $where);
        $wpdb->last_error = '';
        $total_raw = $wpdb->get_var($wpdb->prepare($count_sql, $params));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('membership_count_lookup',$wpdb->last_error,array('member_id'=>$member_id));
            return new WP_Error('wsm_club_membership_lookup_failed', 'شمارش ثبت‌نام‌های باشگاه انجام نشد.', array('status' => 500,'stage'=>'membership_count_lookup','db_error'=>$db_error));
        }
        $total = (int) $total_raw;
        $total_pages = (int) ceil($total / $limit);
        $page = min($page, max(1, $total_pages));
        $offset = ($page - 1) * $limit;
        $memberships_table_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        $members_table_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        $payments_table_sql = '`' . str_replace('`', '``', self::table('payments')) . '`';
        $attendance_table_sql = '`' . str_replace('`', '``', self::table('attendance')) . '`';
        $sql = "SELECT m.*, u.member_code, CONCAT(u.first_name,' ',u.last_name) AS member_name, COALESCE(p.paid,0) AS paid, COALESCE(a.used,0) AS used_visits
                FROM {$memberships_table_sql} AS m
                LEFT JOIN {$members_table_sql} AS u ON u.id=m.member_id
                LEFT JOIN (SELECT membership_id,SUM(amount) AS paid FROM {$payments_table_sql} WHERE status=%s GROUP BY membership_id) AS p ON p.membership_id=m.id
                LEFT JOIN (SELECT membership_id,COUNT(*) AS used FROM {$attendance_table_sql} WHERE direction=%s AND decision=%s GROUP BY membership_id) AS a ON a.membership_id=m.id
                WHERE " . implode(' AND ', $where) . ' ORDER BY CASE WHEN ((m.status=%s AND m.end_date>=%s) OR (m.status=%s AND m.start_date<=%s AND m.end_date>=%s)) THEN 0 ELSE 1 END ASC,m.start_date DESC,m.id DESC LIMIT %d OFFSET %d';
        $today_for_order = self::today();
        // Placeholder order must follow SQL order: SELECT subqueries, WHERE predicates, ORDER BY, LIMIT/OFFSET.
        $query_params = array_merge(array('paid', 'in', 'allowed'), $params, array('active', $today_for_order, 'scheduled', $today_for_order, $today_for_order), array($limit, $offset));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($sql, $query_params));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('membership_list_lookup',$wpdb->last_error,array('member_id'=>$member_id));
            return new WP_Error('wsm_club_membership_lookup_failed', 'خواندن ثبت‌نام‌های باشگاه انجام نشد.', array('status' => 500,'stage'=>'membership_list_lookup','db_error'=>$db_error));
        }
        return array('items' => array_map(array(__CLASS__, 'format_membership'), (array) $rows), 'total' => $total, 'page' => $page, 'per_page' => $limit, 'total_pages' => $total_pages);
    }

    private static function projected_membership_end($membership) {
        if (!$membership || empty($membership->end_date) || !self::valid_date($membership->end_date)) { return ''; }
        $end = new DateTimeImmutable((string) $membership->end_date, wp_timezone());
        if ((string) $membership->status !== 'frozen') { return $end->format('Y-m-d'); }
        $freeze_start = !empty($membership->frozen_at) ? substr((string) $membership->frozen_at, 0, 10) : '';
        $freeze_until = !empty($membership->freeze_until) ? (string) $membership->freeze_until : '';
        if (!self::valid_date($freeze_start) || !self::valid_date($freeze_until) || $freeze_until <= $freeze_start) {
            $days = 1;
        } else {
            $from = new DateTimeImmutable($freeze_start, wp_timezone());
            $until = new DateTimeImmutable($freeze_until, wp_timezone());
            $days = max(1, (int) $from->diff($until)->days);
        }
        return $end->modify('+' . $days . ' days')->format('Y-m-d');
    }

    private static function next_start_date($member_id) {
        global $wpdb;
        $today = self::today();
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT status,start_date,end_date,frozen_at,freeze_until FROM " . self::table('memberships') . " WHERE member_id = %d AND status IN ('active','scheduled','frozen')",
            (int) $member_id
        ));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('membership_schedule_lookup',$wpdb->last_error,array('member_id'=>$member_id));
            return new WP_Error('wsm_club_membership_schedule_lookup','خواندن پایان عضویت‌های قبلی برای زمان‌بندی عضویت جدید انجام نشد.',array('status'=>500,'stage'=>'membership_schedule_lookup','db_error'=>$db_error));
        }
        $last_end = ''; 
        foreach ((array) $rows as $row) {
            $projected_end = self::projected_membership_end($row);
            if ($projected_end !== '' && $projected_end >= $today && ($last_end === '' || $projected_end > $last_end)) { $last_end = $projected_end; }
        }
        if ($last_end !== '') {
            return (new DateTimeImmutable($last_end, wp_timezone()))->modify('+1 day')->format('Y-m-d');
        }
        return $today;
    }

    private static function find_membership_overlap($member_id, $start, $end) {
        global $wpdb;
        $wpdb->last_error = '';
        $memberships_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,status,start_date,end_date,frozen_at,freeze_until FROM {$memberships_sql} WHERE member_id=%d AND status IN (%s,%s,%s) AND start_date<=%s AND (end_date>=%s OR status=%s) ORDER BY start_date ASC,id ASC",
            (int) $member_id, 'active', 'scheduled', 'frozen', (string) $end, (string) $start, 'frozen'
        ));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('membership_overlap_lookup',$wpdb->last_error,array('member_id'=>$member_id));
            return new WP_Error('wsm_club_membership_overlap_lookup','بررسی هم‌پوشانی عضویت‌های قبلی انجام نشد.',array('status'=>500,'stage'=>'membership_overlap_lookup','db_error'=>$db_error));
        }
        foreach ((array) $rows as $row) {
            $existing_end = self::projected_membership_end($row);
            if ($existing_end !== '' && (string) $row->start_date <= (string) $end && $existing_end >= (string) $start) { return $row; }
        }
        return null;
    }

    private static function valid_client_uuid($value) {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /** Full row used to return an idempotent membership replay in the same shape as the list API. */
    private static function membership_row_by_client_uuid($client_uuid) {
        global $wpdb;
        $table = self::table('memberships');
        $member_table = self::table('members');
        $payment_table = self::table('payments');
        $attendance_table = self::table('attendance');
        $sql = "SELECT m.*,u.member_code,CONCAT(u.first_name,' ',u.last_name) AS member_name,
                    COALESCE(p.paid,0) AS paid,COALESCE(a.used,0) AS used_visits
                FROM $table m
                LEFT JOIN $member_table u ON u.id=m.member_id
                LEFT JOIN (SELECT membership_id,SUM(amount) AS paid FROM $payment_table WHERE status='paid' GROUP BY membership_id) p ON p.membership_id=m.id
                LEFT JOIN (SELECT membership_id,COUNT(*) AS used FROM $attendance_table WHERE direction='in' AND decision='allowed' GROUP BY membership_id) a ON a.membership_id=m.id
                WHERE m.client_uuid=%s LIMIT 1";
        $wpdb->last_error = '';
        $row = $wpdb->get_row($wpdb->prepare($sql, strtolower($client_uuid)));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('membership_uuid_lookup',$wpdb->last_error);
            return new WP_Error('wsm_club_membership_lookup_failed', 'بررسی عضویت قبلی انجام نشد.', array('status' => 500,'stage'=>'membership_uuid_lookup','db_error'=>$db_error));
        }
        return $row;
    }

    /** Return the original membership for an exact UUID replay, or null if it is new. */
    private static function membership_uuid_replay($membership_uuid, $member_id, $plan_id, $data) {
        if ($membership_uuid === '') { return null; }
        $existing = self::membership_row_by_client_uuid($membership_uuid);
        if (is_wp_error($existing)) { return $existing; }
        if (!$existing) { return null; }
        if ((int) $existing->member_id !== (int) $member_id || (int) $existing->plan_id !== (int) $plan_id) {
            return new WP_Error('wsm_club_membership_uuid_conflict', 'این شناسهٔ عضویت قبلاً برای عضو یا تعرفهٔ دیگری ثبت شده است.', array('status' => 409));
        }
        if (array_key_exists('start_date', $data) && $data['start_date'] !== null) {
            if (!is_scalar($data['start_date'])) {
                return new WP_Error('wsm_club_membership_uuid_conflict', 'تاریخ شروع با عضویت ثبت‌شده برای این شناسه یکسان نیست.', array('status' => 409));
            }
            $requested_start = trim((string) $data['start_date']);
            if ($requested_start !== '' && (string) $existing->start_date !== $requested_start) {
                return new WP_Error('wsm_club_membership_uuid_conflict', 'تاریخ شروع با عضویت ثبت‌شده برای این شناسه یکسان نیست.', array('status' => 409));
            }
        }
        if (array_key_exists('discount_amount', $data)) {
            $retry_discount = self::amount($data['discount_amount'], 'تخفیف عضویت', true);
            if (is_wp_error($retry_discount)) { return $retry_discount; }
            if (abs((float) $existing->discount_amount - (float) $retry_discount) > 0.000001) {
                return new WP_Error('wsm_club_membership_uuid_conflict', 'مبلغ تخفیف با عضویت ثبت‌شده برای این شناسه یکسان نیست.', array('status' => 409));
            }
        }
        if (array_key_exists('sessions_used_before', $data) && (int) $existing->sessions_used_before !== self::id($data['sessions_used_before'])) {
            return new WP_Error('wsm_club_membership_uuid_conflict', 'تعداد جلسات قبلی با عضویت ثبت‌شده برای این شناسه یکسان نیست.', array('status' => 409));
        }
        $result=self::format_membership($existing);$result['idempotent_replay']=true;return $result;
    }

    public static function create_membership($data,$portal_intent_id='') {
        global $wpdb;
        if (!is_array($data)) { return new WP_Error('wsm_club_membership_invalid', 'اطلاعات عضویت نامعتبر است.', array('status' => 400)); }
        $member_id = self::id(isset($data['member_id']) ? $data['member_id'] : 0);
        $plan_id = self::id(isset($data['plan_id']) ? $data['plan_id'] : 0);
        $membership_uuid = '';
        if (array_key_exists('membership_uuid', $data)) {
            if (!is_scalar($data['membership_uuid'])) {
                return new WP_Error('wsm_club_membership_uuid_invalid', 'شناسهٔ یکتای عضویت معتبر نیست.', array('status' => 400));
            }
            $membership_uuid = strtolower(trim((string) $data['membership_uuid']));
            if ($membership_uuid !== '' && !self::valid_client_uuid($membership_uuid)) {
                return new WP_Error('wsm_club_membership_uuid_invalid', 'شناسهٔ یکتای عضویت معتبر نیست.', array('status' => 400));
            }
        }
        $replayed_membership = self::membership_uuid_replay($membership_uuid, $member_id, $plan_id, $data);
        if (is_wp_error($replayed_membership)) { return $replayed_membership; }
        if ($replayed_membership !== null) { return $replayed_membership; }
        $wpdb->last_error='';
        $member = self::fetch_member($member_id);
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('create_membership_member_lookup',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));
            return new WP_Error('wsm_club_member_lookup_failed','خواندن پروندهٔ ورزشکار برای ثبت عضویت انجام نشد.',array('status'=>500,'stage'=>'membership_member_lookup','db_error'=>$db_error));
        }
        $wpdb->last_error='';
        $plan = self::fetch_plan($plan_id);
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('create_membership_plan_lookup',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));
            return new WP_Error('wsm_club_plan_lookup_failed','خواندن تعرفه برای ثبت عضویت انجام نشد.',array('status'=>500,'stage'=>'membership_plan_lookup','db_error'=>$db_error));
        }
        if (!$member || $member->status !== 'active') { return new WP_Error('wsm_club_member_missing', 'عضو فعال پیدا نشد.', array('status' => 404)); }
        $portal_intent_id=is_scalar($portal_intent_id)?strtolower(trim((string)$portal_intent_id)):'';$portal_intent=null;
        if($portal_intent_id!==''){
            if(!class_exists('WSM_Club_Operations')||!method_exists('WSM_Club_Operations','athlete_portal_verified_membership_intent'))return new WP_Error('wsm_club_portal_intent_unavailable','اعتبارسنجی پرداخت پورتال در دسترس نیست.',array('status'=>503));
            $portal_intent=WSM_Club_Operations::athlete_portal_verified_membership_intent($portal_intent_id,$member_id,$plan_id);
            if(is_wp_error($portal_intent))return $portal_intent;
        }
        if (!$plan || (!(int) $plan->active && !$portal_intent)) { return new WP_Error('wsm_club_plan_missing', 'طرح فعال پیدا نشد.', array('status' => 404)); }
        $plan_db_fingerprint=hash('sha256',wp_json_encode(array((int)$plan->id,(string)$plan->name,(string)$plan->price,(int)$plan->duration_days,(int)$plan->max_visits,$plan->sessions_per_week===null?null:(int)$plan->sessions_per_week,$plan->pool_access===null?null:(int)$plan->pool_access,(int)$plan->active)));
        if($portal_intent){
            $snapshot=is_array($portal_intent['plan_snapshot']??null)?$portal_intent['plan_snapshot']:array();
            $snapshot_price=is_numeric($snapshot['price']??null)?(float)$snapshot['price']:(float)($portal_intent['base_price']??-1);
            $snapshot_duration=(int)($snapshot['duration_days']??($portal_intent['duration_days']??0));
            if($snapshot_price<0||$snapshot_duration<1||(!isset($snapshot['price'])&&abs((float)$plan->price-$snapshot_price)>0.000001)||
                (!isset($snapshot['duration_days'])&&(int)$plan->duration_days!==$snapshot_duration))return new WP_Error('wsm_club_portal_plan_changed','تعرفه پس از شروع پرداخت تغییر کرده است؛ پرداخت تأییدشده برای بررسی دستی نگه داشته شد.',array('status'=>409));
            $plan=clone $plan;$plan->name=(string)($snapshot['name']??$portal_intent['plan_name']??$plan->name);$plan->price=(string)$snapshot_price;$plan->duration_days=$snapshot_duration;
            if(array_key_exists('max_visits',$snapshot))$plan->max_visits=(int)$snapshot['max_visits'];
            if(array_key_exists('sessions_per_week',$snapshot))$plan->sessions_per_week=$snapshot['sessions_per_week']===null?null:(int)$snapshot['sessions_per_week'];
            if(array_key_exists('pool_access',$snapshot))$plan->pool_access=$snapshot['pool_access']===null?null:(int)$snapshot['pool_access'];
        }
        $base_price = (float) $plan->price;
        $discount = self::amount(isset($data['discount_amount']) ? $data['discount_amount'] : 0, 'تخفیف عضویت', true);
        if (is_wp_error($discount)) { return $discount; }
        if ((float) $discount > $base_price) { return new WP_Error('wsm_club_discount_invalid', 'تخفیف نمی‌تواند از مبلغ تعرفه بیشتر باشد.', array('status' => 400)); }
        $final_price = wc_format_decimal($base_price - (float) $discount, min(6, max(0, (int) wc_get_price_decimals())));
        $sessions_raw = array_key_exists('sessions_used_before', $data) ? $data['sessions_used_before'] : 0;
        if (!is_scalar($sessions_raw) || !preg_match('/^\d+$/D', trim((string) $sessions_raw))) {
            return new WP_Error('wsm_club_sessions_invalid', 'تعداد جلسات استفاده‌شدهٔ قبلی باید یک عدد صحیحِ نامنفی باشد.', array('status' => 400));
        }
        $sessions_before = (int) $sessions_raw;
        if ($sessions_before > 100000 || ((int) $plan->max_visits > 0 && $sessions_before > (int) $plan->max_visits)) { return new WP_Error('wsm_club_sessions_invalid', 'تعداد جلسات استفاده‌شدهٔ قبلی از سهمیهٔ تعرفه بیشتر است.', array('status' => 400)); }
        $discount_note = self::text(isset($data['discount_note']) ? $data['discount_note'] : '', 255);
        $now = self::now();
        $wpdb->last_error='';
        $transaction_started=$wpdb->query('START TRANSACTION');
        if ($transaction_started === false) {
            $db_error=self::log_database_error('create_membership_start_transaction',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));
            return new WP_Error('wsm_club_membership_transaction', 'آغاز تراکنش ثبت عضویت انجام نشد.', array('status' => 500,'stage'=>'membership_start_transaction','db_error'=>$db_error));
        }
        $wpdb->last_error = '';
        $members_table_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        $locked_member = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$members_table_sql} WHERE id=%d FOR UPDATE", $member_id));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('create_membership_member_lock',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_membership_member_lock', 'قفل‌کردن پروندهٔ ورزشکار برای ثبت عضویت انجام نشد.', array('status' => 500,'stage'=>'membership_member_lock','db_error'=>$db_error));
        }
        if (!$locked_member || $locked_member->status !== 'active') {
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_member_missing', 'عضو فعال پیدا نشد.', array('status' => 404));
        }
        if(!$portal_intent){$plans_table_sql='`'.str_replace('`','``',self::table('plans')).'`';$wpdb->last_error='';$locked_plan=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$plans_table_sql} WHERE id=%d FOR UPDATE",$plan_id));if(!empty($wpdb->last_error)){$db_error=self::log_database_error('create_membership_plan_lock',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_membership_plan_lock','قفل‌کردن تعرفه برای ثبت عضویت انجام نشد.',array('status'=>500,'stage'=>'membership_plan_lock','db_error'=>$db_error));}if(!$locked_plan){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_plan_missing','تعرفه برای ثبت عضویت پیدا نشد.',array('status'=>404));}$locked_fingerprint=hash('sha256',wp_json_encode(array((int)$locked_plan->id,(string)$locked_plan->name,(string)$locked_plan->price,(int)$locked_plan->duration_days,(int)$locked_plan->max_visits,$locked_plan->sessions_per_week===null?null:(int)$locked_plan->sessions_per_week,$locked_plan->pool_access===null?null:(int)$locked_plan->pool_access,(int)$locked_plan->active)));if(!(int)$locked_plan->active||!hash_equals($plan_db_fingerprint,$locked_fingerprint)){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_plan_changed','تعرفه هم‌زمان تغییر کرد؛ اطلاعات تازه را دریافت و ثبت‌نام را دوباره بررسی کنید.',array('status'=>409));}$plan=$locked_plan;}
        // Recheck after taking the member lock so two concurrent offline retries
        // with the same UUID return the single committed membership, not an overlap error.
        $replayed_membership = self::membership_uuid_replay($membership_uuid, $member_id, $plan_id, $data);
        if (is_wp_error($replayed_membership)) { $wpdb->query('ROLLBACK'); return $replayed_membership; }
        if ($replayed_membership !== null) { $wpdb->query('ROLLBACK'); return $replayed_membership; }
        $member = $locked_member;
        $requested_start = '';
        if (array_key_exists('start_date', $data) && is_scalar($data['start_date'])) { $requested_start = trim((string) $data['start_date']); }
        elseif (array_key_exists('start_date', $data) && $data['start_date'] !== null) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_date_invalid', 'تاریخ شروع عضویت نامعتبر است.', array('status' => 400));
        }
        $start = $requested_start !== '' ? $requested_start : self::next_start_date($member_id);
        if (is_wp_error($start)) { $wpdb->query('ROLLBACK'); return $start; }
        if (!self::valid_date($start)) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_date_invalid', 'تاریخ شروع عضویت نامعتبر است.', array('status' => 400));
        }
        $start_dt = new DateTimeImmutable($start, wp_timezone());
        $end = $start_dt->modify('+' . max(0, (int) $plan->duration_days - 1) . ' days')->format('Y-m-d');
        $overlap = self::find_membership_overlap($member_id, $start, $end);
        if (is_wp_error($overlap)) { $wpdb->query('ROLLBACK'); return $overlap; }
        if ($overlap) {
            $overlap_end = self::projected_membership_end($overlap);
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_membership_overlap', 'بازهٔ این عضویت با عضویت فعال، زمان‌بندی‌شده یا فریز‌شدهٔ دیگری هم‌پوشانی دارد؛ تاریخ شروع را پس از پایان مؤثر آن انتخاب کنید.', array('status' => 409, 'membership_id' => (int) $overlap->id, 'overlap_end_date' => $overlap_end));
        }
        if(class_exists('WSM_Club_Operations')&&method_exists('WSM_Club_Operations','athlete_portal_check_pending_membership_reservations')){
            $reservation_check=WSM_Club_Operations::athlete_portal_check_pending_membership_reservations($member_id,$start,$end,'',$portal_intent_id);
            if(is_wp_error($reservation_check)){$wpdb->query('ROLLBACK');return $reservation_check;}
        }
        $wpdb->last_error='';
        $previous_membership = self::current_membership($member_id);
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('create_membership_previous_membership_lookup',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_membership_lookup_failed','خواندن عضویت قبلی برای ثبت عضویت انجام نشد.',array('status'=>500,'stage'=>'membership_previous_lookup','db_error'=>$db_error));
        }
        $status = $start > self::today() ? 'scheduled' : 'active';
        $membership_data=array(
            'client_uuid' => $membership_uuid !== '' ? $membership_uuid : null,
            'member_id' => $member_id,
            'plan_id' => $plan_id,
            'plan_name' => $plan->name,
            'start_date' => $start,
            'end_date' => $end,
            'price' => $final_price,
            'discount_amount' => $discount,
            'discount_note' => $discount_note,
            'max_visits' => (int) $plan->max_visits,
            'sessions_per_week' => isset($plan->sessions_per_week) ? (int) $plan->sessions_per_week : null,
            'pool_access' => isset($plan->pool_access) ? (int) $plan->pool_access : null,
            'sessions_used_before' => $sessions_before,
            'status' => $status,
            'created_by' => get_current_user_id(),
            'created_at' => $now,
            'updated_at' => $now,
        );
        $membership_insert_diagnostics=self::membership_insert_diagnostic_summary($membership_data);
        $wpdb->last_error='';
        $inserted = $wpdb->insert(self::table('memberships'), $membership_data);
        $membership_insert_error=(string)$wpdb->last_error;
        if ($inserted === false || (int) $wpdb->insert_id < 1) {
            $db_error=self::log_database_error('create_membership_insert',$membership_insert_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));
            $diagnostics_json=wp_json_encode($membership_insert_diagnostics,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT);
            if (!is_string($diagnostics_json)) { $diagnostics_json='{}'; }
            error_log('[WSM DB] create_membership_insert_data: '.$diagnostics_json);
            $wpdb->last_error='';
            $rollback_result=$wpdb->query('ROLLBACK');
            if ($rollback_result===false) { self::log_database_error('create_membership_rollback',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id)); }
            $replayed_membership = self::membership_uuid_replay($membership_uuid, $member_id, $plan_id, $data);
            if (is_wp_error($replayed_membership)) { return $replayed_membership; }
            if ($replayed_membership !== null) { return $replayed_membership; }
            return new WP_Error('wsm_club_save_failed', 'ثبت عضویت انجام نشد.', array('status' => 500,'stage'=>'membership_insert','db_error'=>$db_error));
        }
        $id = (int) $wpdb->insert_id;
        if ((float) $discount > 0) {
            $discount_ledger=WSM_Club_Operations::add_finance('discount', $discount, 'تخفیف عضویت ' . $member->member_code, array('member_id' => $member_id, 'membership_id' => $id, 'description' => $discount_note));
            if (is_wp_error($discount_ledger)) { $wpdb->query('ROLLBACK'); return $discount_ledger; }
        }
        $wpdb->last_error='';
        $membership_commit=$wpdb->query('COMMIT');
        if ($membership_commit===false) {
            $db_error=self::log_database_error('create_membership_commit',$wpdb->last_error,array('member_id'=>$member_id,'plan_id'=>$plan_id));
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_membership_commit_failed','پایان تراکنش ثبت عضویت انجام نشد؛ همگام‌سازی را با همان شناسهٔ عضویت دوباره تلاش کنید.',array('status'=>500,'stage'=>'membership_commit','db_error'=>$db_error));
        }
        // Membership counts, active-plan summaries and receivables must not remain stale.
        self::invalidate_overview_cache();
        // Raffle enrollment is deferred until a payment is confirmed (or the final membership price is zero).
        if (class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'refresh_receivables_projection')) {
            $projection = WSM_Club_Operations::refresh_receivables_projection();
            if (is_wp_error($projection)) { error_log('[WSM Club] Membership was saved, but the receivables projection refresh was deferred.'); }
        }
        WSM_Activity_Log::log('create', 'club_membership', $id, $member->member_code . ' / ' . $plan->name, '', array('start_date' => $start, 'end_date' => $end, 'price' => $final_price, 'discount_amount' => $discount, 'sessions_used_before' => $sessions_before), 'success');
        if ($status === 'active' && self::$sms_event_suppression_depth === 0 && class_exists('WSM_Club_Operations')) {
            $level_changed = $previous_membership && (string)$previous_membership->plan_name !== (string)$plan->name;
            $event_key = $level_changed ? 'membership_level_change' : 'membership_activation';
            WSM_Club_Operations::trigger_sms_event($event_key, $member, array(
                'plan_name' => (string)$plan->name,
                'old_plan_name' => $level_changed ? (string)$previous_membership->plan_name : '',
                'start_date' => $start,
                'end_date' => $end,
                'membership_id' => $id,
            ));
        }
        // Build the response from the committed insert snapshot. A read-back after COMMIT can
        // fail even though the membership is durable, which would strand wallet enrollment
        // between membership creation and payment and invite an unnecessary retry.
        $member_name=trim((string)$member->first_name.' '.(string)$member->last_name);if($member_name==='')$member_name=(string)$member->member_code;
        $result_row=(object)array_merge($membership_data,array('id'=>$id,'member_code'=>(string)$member->member_code,'member_name'=>$member_name,'paid'=>0,'used_visits'=>0));
        return self::format_membership($result_row);
    }

    /** Create a membership and its optional receipt as one idempotent offline-sync operation. */
    public static function create_membership_from_sync($data) {
        global $wpdb;
        if (!is_array($data)) { return new WP_Error('wsm_sync_membership_invalid', 'اطلاعات عضویت آفلاین معتبر نیست.', array('status' => 400)); }
        $member_uuid = isset($data['member_uuid']) && is_scalar($data['member_uuid']) ? strtolower(trim((string) $data['member_uuid'])) : '';
        $membership_uuid = isset($data['membership_uuid']) && is_scalar($data['membership_uuid']) ? strtolower(trim((string) $data['membership_uuid'])) : '';
        if (!self::valid_client_uuid($member_uuid)) {
            return new WP_Error('wsm_sync_membership_member_uuid_invalid', 'شناسهٔ عضو آفلاین برای ثبت تعرفه معتبر نیست.', array('status' => 400));
        }
        if (!self::valid_client_uuid($membership_uuid)) {
            return new WP_Error('wsm_sync_membership_uuid_invalid', 'شناسهٔ یکتای عضویت آفلاین معتبر نیست.', array('status' => 400));
        }
        if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations', 'find_sync_member_id')) {
            return new WP_Error('wsm_sync_membership_map_unavailable', 'پیوند عضو آفلاین برای ثبت عضویت در دسترس نیست.', array('status' => 500));
        }
        $mapped_member_id = WSM_Club_Operations::find_sync_member_id($member_uuid);
        if (is_wp_error($mapped_member_id)) { return $mapped_member_id; }
        $mapped_member_id = (int) $mapped_member_id;
        $payload_member_id = self::id(isset($data['member_id']) ? $data['member_id'] : 0);
        // Cached remote members have a local UUID too, but no offline-map alias.
        // Accept their positive server id only when no UUID mapping exists; a
        // mapped local-only UUID remains authoritative and conflicting ids fail closed.
        if ($mapped_member_id > 0 && $payload_member_id > 0 && $payload_member_id !== $mapped_member_id) {
            return new WP_Error('wsm_sync_membership_member_conflict', 'شناسهٔ سروری عضو با پیوند UUID آن یکسان نیست.', array('status' => 409));
        }
        $member_id = $mapped_member_id > 0 ? $mapped_member_id : $payload_member_id;
        if ($member_id < 1) {
            return new WP_Error('wsm_sync_membership_member_unlinked', 'عضو هنوز روی سرور پیوند نشده است؛ ابتدا همگام‌سازی ثبت ورزشکار باید موفق شود.', array('status' => 409));
        }
        $data['member_id'] = $member_id;
        $data['membership_uuid'] = $membership_uuid;

        $received_raw = isset($data['received_amount']) && is_scalar($data['received_amount']) ? trim((string) $data['received_amount']) : '0';
        if ($received_raw === '') { $received_raw = '0'; }
        $received = self::amount($received_raw, 'مبلغ دریافتی', true);
        if (is_wp_error($received)) { return $received; }
        $payment_method = isset($data['payment_method']) && is_scalar($data['payment_method']) ? sanitize_key((string) $data['payment_method']) : 'debt';
        $payment_uuid = isset($data['payment_uuid']) && is_scalar($data['payment_uuid']) ? strtolower(trim((string) $data['payment_uuid'])) : '';
        if ((float) $received > 0) {
            if (!in_array($payment_method, array('cash', 'card', 'bank_transfer', 'online', 'other'), true)) {
                return new WP_Error('wsm_sync_membership_payment_method_invalid', 'روش دریافت عضویت معتبر نیست.', array('status' => 400));
            }
            if (!self::valid_client_uuid($payment_uuid)) {
                return new WP_Error('wsm_sync_membership_payment_uuid_invalid', 'شناسهٔ یکتای دریافت آفلاین معتبر نیست.', array('status' => 400));
            }
        } elseif ($payment_method !== 'debt') {
            return new WP_Error('wsm_sync_membership_payment_required', 'برای روش نقدی/کارتی/انتقالی باید مبلغ مثبت ثبت شود یا روش نسیه انتخاب شود.', array('status' => 400));
        }
        $existing_membership = null;
        if ((float)$received > 0) {
            $existing_membership = self::membership_row_by_client_uuid($membership_uuid);
            if (is_wp_error($existing_membership)) { return $existing_membership; }
            // A retry after membership creation must not depend on the plan still being active or unchanged.
            // create_membership() below validates the UUID against the original member, plan, dates and discount.
            if (!$existing_membership) {
                $sync_plan = self::fetch_plan(self::id(isset($data['plan_id']) ? $data['plan_id'] : 0));
                if (!$sync_plan || !(int) $sync_plan->active) { return new WP_Error('wsm_sync_membership_plan_invalid', 'تعرفهٔ فعال برای ثبت دریافت عضویت پیدا نشد.', array('status' => 404)); }
                $sync_discount = self::amount(isset($data['discount_amount']) ? $data['discount_amount'] : 0, 'تخفیف عضویت', true);
                if (is_wp_error($sync_discount)) { return $sync_discount; }
                $sync_net_price = max(0.0, (float) $sync_plan->price - (float) $sync_discount);
                if ((float) $received > $sync_net_price + 0.000001) { return new WP_Error('wsm_sync_membership_overpay', 'مبلغ دریافتی نمی‌تواند از مبلغ نهایی تعرفه بیشتر باشد.', array('status' => 409, 'maximum_receivable' => $sync_net_price)); }
            }
        }

        // Fail before creating a new membership when a card-terminal receipt cannot be accepted.
        // Cash receipts remain valid without an open POS session; an available session is attached
        // and revalidated transactionally when the receipt is recorded. Retried UUIDs with an
        // existing membership bypass this preflight and can safely finish their pending payment later.
        if ((float)$received > 0 && !$existing_membership && in_array($payment_method,array('cash','card'),true) && class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations','membership_payment_finance_context')) {
            $preflight=WSM_Club_Operations::membership_payment_finance_context($payment_method,'',isset($data['account_id'])?$data['account_id']:0);
            if(is_wp_error($preflight))return $preflight;
        }

        $membership = self::create_membership($data);
        if (is_wp_error($membership)) { return $membership; }
        $membership_id = isset($membership['id']) ? (int) $membership['id'] : 0;
        if ($membership_id < 1) {
            return new WP_Error('wsm_sync_membership_result_invalid', 'شناسهٔ عضویت ثبت‌شده معتبر نیست.', array('status' => 500));
        }
        $payment = null;
        if ((float) $received > 0) {
            $payment_note = isset($data['payment_note']) && is_scalar($data['payment_note']) ? trim((string) $data['payment_note']) : '';
            if ($payment_method === 'other' && strpos($payment_note, 'روش انتخابی: اعتباری') === false) {
                $payment_note = trim('روش انتخابی: اعتباری' . ($payment_note !== '' ? ' | ' . $payment_note : ''));
            }
            $payment = self::record_payment(array(
                'member_id' => $member_id,
                'membership_id' => $membership_id,
                'payment_uuid' => $payment_uuid,
                'amount' => $received,
                'method' => $payment_method,
                'gateway_id' => isset($data['gateway_id']) ? $data['gateway_id'] : '',
                'account_id' => isset($data['account_id']) ? $data['account_id'] : 0,
                'reference' => isset($data['payment_reference']) ? $data['payment_reference'] : '',
                'note' => $payment_note,
            ));
            if (is_wp_error($payment)) { return $payment; }
        }
        $raffle_sync = null;
        $free_membership = isset($membership['price']) && is_numeric($membership['price']) && (float)$membership['price'] <= 0.000001;
        if ((float)$received > 0.000001 || $free_membership) {
            if (class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'sync_paid_membership_raffle')) {
                $raffle_sync = WSM_Club_Operations::sync_paid_membership_raffle($membership_id, 'staff_panel');
                if (is_wp_error($raffle_sync)) {
                    return new WP_Error('wsm_sync_membership_raffle_sync_failed', 'عضویت/دریافت ثبت شد اما همگام‌سازی شرکت در قرعه‌کشی ناموفق بود؛ همگام‌سازی را دوباره تلاش کنید.', array('status' => 500, 'cause' => $raffle_sync->get_error_code(), 'membership_id' => $membership_id, 'payment_id' => is_array($payment) ? (int)($payment['id'] ?? 0) : 0));
                }
            }
        }
        $result = array(
            'id' => $membership_id,
            'membership_id' => $membership_id,
            'membership_uuid' => $membership_uuid,
            'member_id' => $member_id,
            'member_uuid' => $member_uuid,
            'membership' => $membership,
            'payment_id' => is_array($payment) && isset($payment['id']) ? (int) $payment['id'] : 0,
            'payment' => $payment,
            'raffle_sync' => $raffle_sync,
        );
        $wpdb->last_error = '';
        $result['member_balance_due'] = self::balance_due($member_id);
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_sync_membership_balance_failed','عضویت/دریافت پردازش شد اما بازخوانی ماندهٔ بدهی انجام نشد؛ همگام‌سازی را دوباره تلاش کنید.',array('status'=>500)); }
        if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations', 'pos_debt_by_member')) {
            return new WP_Error('wsm_sync_membership_pos_debt_unavailable','عضویت/دریافت پردازش شد اما محاسبهٔ بدهی خرید در دسترس نیست؛ همگام‌سازی را دوباره تلاش کنید.',array('status'=>500));
        }
        $pos_debts = WSM_Club_Operations::pos_debt_by_member(array($member_id));
        if (is_wp_error($pos_debts)) { return new WP_Error('wsm_sync_membership_pos_debt_failed','عضویت/دریافت پردازش شد اما بازخوانی بدهی خرید انجام نشد؛ همگام‌سازی را دوباره تلاش کنید.',array('status'=>500,'cause'=>$pos_debts->get_error_code())); }
        $result['member_pos_debt_due'] = isset($pos_debts[$member_id]) ? (float) $pos_debts[$member_id] : 0.0;
        $result['member_total_debt_due'] = (float) $result['member_balance_due'] + (float) $result['member_pos_debt_due'];
        return $result;
    }

    /** Return an existing payment for an exact idempotency UUID, or an error/null. */
    private static function payment_uuid_replay($payment_uuid,$member_id,$membership_id,$amount,$method) {
        if ($payment_uuid==='') { return null; }
        global $wpdb;
        $wpdb->last_error='';
        $payments_table_sql='`'.str_replace('`','``',self::table('payments')).'`';
        $existing_payment=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$payments_table_sql} WHERE client_uuid = %s LIMIT 1",(string)$payment_uuid));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('payment_uuid_lookup',$wpdb->last_error,array('member_id'=>$member_id,'membership_id'=>$membership_id));
            return new WP_Error('wsm_club_payment_lookup_failed','بررسی دریافت قبلی انجام نشد.',array('status'=>500,'stage'=>'payment_uuid_lookup','db_error'=>$db_error));
        }
        if (!$existing_payment) { return null; }
        if ((string)$existing_payment->status!=='paid') {
            return new WP_Error('wsm_club_payment_uuid_void','این شناسهٔ یکتا به دریافت باطل‌شده تعلق دارد؛ برای ثبت دریافت تازه شناسهٔ تازه بسازید.',array('status'=>409));
        }
        if ((int)$existing_payment->member_id!==(int)$member_id || (int)$existing_payment->membership_id!==(int)$membership_id ||
            abs((float)$existing_payment->amount-(float)$amount)>0.000001 || (string)$existing_payment->method!==(string)$method) {
            return new WP_Error('wsm_club_payment_uuid_conflict','این شناسهٔ دریافت قبلاً برای تراکنش دیگری استفاده شده است.',array('status'=>409));
        }
        $wpdb->last_error='';
        $balance_due=self::membership_balance((int)$membership_id);
        if (!empty($wpdb->last_error)) {
            $db_error=self::safe_database_error_for_log($wpdb->last_error);
            return new WP_Error('wsm_club_payment_balance_lookup_failed','دریافت قبلی شناسایی شد اما ماندهٔ عضویت خوانده نشد؛ همگام‌سازی باید دوباره تلاش شود.',array('status'=>500,'stage'=>'payment_balance_lookup','db_error'=>$db_error));
        }
        return array(
            'id'=>(int)$existing_payment->id,
            'payment_uuid'=>(string)$payment_uuid,
            'member_id'=>(int)$member_id,
            'membership_id'=>(int)$membership_id,
            'amount'=>(string)$existing_payment->amount,
            'method'=>(string)$existing_payment->method,
            'reference'=>(string)$existing_payment->reference,
            'paid_at'=>(string)$existing_payment->paid_at,
            'balance_due'=>$balance_due,
            'idempotent_replay'=>true,
        );
    }

    public static function record_payment($data) {
        global $wpdb;
        if (!is_array($data)) { return new WP_Error('wsm_club_payment_invalid', 'اطلاعات پرداخت نامعتبر است.', array('status' => 400)); }
        $member_id = self::id(isset($data['member_id']) ? $data['member_id'] : 0);
        $membership_id = self::id(isset($data['membership_id']) ? $data['membership_id'] : 0);
        $wpdb->last_error='';
        $member = self::fetch_member($member_id);
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('record_payment_member_lookup',$wpdb->last_error,array('member_id'=>$member_id,'membership_id'=>$membership_id));
            return new WP_Error('wsm_club_payment_reference_lookup_failed','خواندن پروندهٔ عضو برای ثبت دریافت انجام نشد.',array('status'=>500,'stage'=>'payment_member_lookup','db_error'=>$db_error));
        }
        if (!$member || !$membership_id) { return new WP_Error('wsm_club_payment_reference_invalid', 'عضو و عضویت مربوط به پرداخت را انتخاب کنید.', array('status' => 400)); }
        $amount = self::amount(isset($data['amount']) ? $data['amount'] : null, 'مبلغ پرداخت', false);
        if (is_wp_error($amount)) { return $amount; }
        if (array_key_exists('method', $data)) {
            if (!is_string($data['method']) || !in_array($data['method'], array('cash','card','bank_transfer','online','other'), true)) {
                return new WP_Error('wsm_club_payment_method_invalid', 'روش دریافت شهریه معتبر نیست.', array('status' => 400));
            }
            $method = $data['method'];
        } else {
            $method = 'cash';
        }
        $gateway_id = isset($data['gateway_id']) && is_scalar($data['gateway_id']) ? sanitize_key((string)$data['gateway_id']) : '';
        $requested_account_id = isset($data['account_id']) ? self::id($data['account_id']) : 0;
        $reference = self::text(isset($data['reference']) ? $data['reference'] : '', 120);
        $note = self::text(isset($data['note']) ? $data['note'] : '', 255);
        $payment_uuid = '';
        if (array_key_exists('payment_uuid', $data)) {
            if (!is_scalar($data['payment_uuid'])) {
                return new WP_Error('wsm_club_payment_uuid_invalid', 'شناسهٔ یکتای دریافت معتبر نیست.', array('status' => 400));
            }
            $payment_uuid = strtolower(trim((string) $data['payment_uuid']));
            if ($payment_uuid !== '' && !self::valid_client_uuid($payment_uuid)) {
                return new WP_Error('wsm_club_payment_uuid_invalid', 'شناسهٔ یکتای دریافت معتبر نیست.', array('status' => 400));
            }
        }
        $payment_replay=self::payment_uuid_replay($payment_uuid,$member_id,$membership_id,$amount,$method);
        if (is_wp_error($payment_replay)) { return $payment_replay; }
        if ($payment_replay!==null) { return $payment_replay; }
        if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations', 'membership_payment_finance_context')) {
            return new WP_Error('wsm_club_payment_finance_unavailable', 'نگاشت حساب مالی برای دریافت شهریه در دسترس نیست.', array('status' => 503));
        }
        $finance_context = WSM_Club_Operations::membership_payment_finance_context($method, $gateway_id, $requested_account_id);
        if (is_wp_error($finance_context)) { return $finance_context; }
        $wpdb->last_error='';
        $transaction_started=$wpdb->query('START TRANSACTION');
        if ($transaction_started === false) {
            $db_error=self::log_database_error('record_payment_start_transaction',$wpdb->last_error,array('member_id'=>$member_id,'membership_id'=>$membership_id));
            return new WP_Error('wsm_club_payment_transaction', 'آغاز تراکنش دریافت شهریه انجام نشد.', array('status' => 500,'stage'=>'payment_start_transaction','db_error'=>$db_error));
        }
        $wpdb->last_error='';
        $memberships_table_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        $membership = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$memberships_table_sql} WHERE id = %d AND member_id = %d FOR UPDATE", $membership_id, $member_id));
        if (!empty($wpdb->last_error)) {
            $db_error=self::log_database_error('record_payment_membership_lock',$wpdb->last_error,array('member_id'=>$member_id,'membership_id'=>$membership_id));
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_payment_membership_lookup_failed','خواندن عضویت برای ثبت دریافت انجام نشد.',array('status'=>500,'stage'=>'payment_membership_lookup','db_error'=>$db_error));
        }
        if (!$membership) { $wpdb->query('ROLLBACK'); return new WP_Error('wsm_club_payment_reference_invalid', 'عضویت مربوط به پرداخت پیدا نشد.', array('status' => 404)); }
        if ($membership->status==='cancelled') { $wpdb->query('ROLLBACK'); return new WP_Error('wsm_club_payment_cancelled','برای عضویت لغوشده نمی‌توان دریافت تازه ثبت کرد.',array('status'=>409)); }
        // Recheck after locking the membership so concurrent exact retries replay the committed payment.
        $payment_replay=self::payment_uuid_replay($payment_uuid,$member_id,$membership_id,$amount,$method);
        if (is_wp_error($payment_replay)) { $wpdb->query('ROLLBACK'); return $payment_replay; }
        if ($payment_replay!==null) { $wpdb->query('ROLLBACK'); return $payment_replay; }
        if ($method === 'card' || ($method === 'cash' && (int)$finance_context['cash_session_id'] > 0)) {
            $locked_session=WSM_Club_Operations::lock_open_cash_session((int)$finance_context['cash_session_id'],(int)$finance_context['cash_account_id'],(int)$finance_context['device_id']);
            if (is_wp_error($locked_session)) { $wpdb->query('ROLLBACK'); return $locked_session; }
        }
        $wpdb->last_error = '';
        $balance = self::membership_balance($membership_id);
        if (!empty($wpdb->last_error)) {
            $db_error=self::safe_database_error_for_log($wpdb->last_error);
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_payment_balance_lookup_failed','محاسبهٔ ماندهٔ عضویت برای ثبت دریافت انجام نشد.',array('status'=>500,'stage'=>'payment_balance_lookup','db_error'=>$db_error));
        }
        if ((float) $amount > $balance + 0.000001) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_payment_overpay', 'مبلغ از ماندهٔ این عضویت بیشتر است.', array('status' => 409, 'balance_due' => $balance));
        }
        if(class_exists('WSM_Rest_API')&&method_exists('WSM_Rest_API','portal16_config')){$membership_policy=WSM_Rest_API::portal16_config()['modules']['membership']??array();if(array_key_exists('allow_partial_payments',$membership_policy)&&$membership_policy['allow_partial_payments']!==true&&abs((float)$amount-(float)$balance)>0.000001){$wpdb->query('ROLLBACK');return new WP_Error('wsm_membership_partial_payment_disabled','پرداخت جزئی شهریه در تنظیمات غیرفعال است؛ مبلغ باید دقیقاً برابر مانده باشد.',array('status'=>409,'balance_due'=>$balance));}}
        $now = self::now();
        $wpdb->last_error='';
        $payment_inserted=$wpdb->insert(self::table('payments'), array(
            'client_uuid' => $payment_uuid !== '' ? $payment_uuid : null,
            'member_id' => $member_id,
            'membership_id' => $membership_id,
            'amount' => $amount,
            'method' => $method,
            'reference' => $reference,
            'status' => 'paid',
            'note' => $note,
            'paid_at' => $now,
            'created_by' => get_current_user_id(),
            'created_at' => $now,
        ));
        $payment_insert_error=(string)$wpdb->last_error;
        if ($payment_inserted === false) {
            $db_error=self::log_database_error('record_payment_insert',$payment_insert_error,array('member_id'=>$member_id,'membership_id'=>$membership_id));
            $wpdb->query('ROLLBACK');
            // The unique UUID index may have been won by a concurrent request on another membership.
            $payment_replay=self::payment_uuid_replay($payment_uuid,$member_id,$membership_id,$amount,$method);
            if (is_wp_error($payment_replay)) { return $payment_replay; }
            if ($payment_replay!==null) { return $payment_replay; }
            return new WP_Error('wsm_club_save_failed', 'ثبت دریافت انجام نشد.', array('status' => 500,'stage'=>'payment_insert','db_error'=>$db_error));
        }
        $id = (int) $wpdb->insert_id;
        $member_name=trim((string)$member->first_name.' '.(string)$member->last_name);
        if ($member_name==='') { $member_name=(string)$member->member_code; }
        $plan_name=self::text((string)($membership->plan_name ?? ''),120);
        if ($plan_name==='') { $plan_name='تعرفهٔ عضویت'; }
        $receipt_title=self::text('پرداخت شهریه: '.$plan_name.' - '.$member_name,190);
        $ledger=WSM_Club_Operations::add_finance('member_payment', $amount, $receipt_title, array('member_id' => $member_id, 'membership_id' => $membership_id, 'payment_id' => $id, 'account_id' => (int)$finance_context['account_id'], 'cash_session_id' => (int)$finance_context['cash_session_id'], 'method' => $method, 'reference' => $reference, 'occurred_at' => $now, 'description' => $note));
        if (is_wp_error($ledger)) { $wpdb->query('ROLLBACK'); return $ledger; }
        $wpdb->last_error='';
        $payment_commit=$wpdb->query('COMMIT');
        if ($payment_commit===false) {
            $db_error=self::log_database_error('record_payment_commit',$wpdb->last_error,array('member_id'=>$member_id,'membership_id'=>$membership_id));
            $wpdb->query('ROLLBACK');
            return new WP_Error('wsm_club_payment_commit_failed','پایان تراکنش ثبت دریافت انجام نشد؛ همگام‌سازی را با همان شناسهٔ پرداخت دوباره تلاش کنید.',array('status'=>500,'stage'=>'payment_commit','db_error'=>$db_error));
        }
        if (class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'refresh_receivables_projection')) {
            $projection = WSM_Club_Operations::refresh_receivables_projection();
            if (is_wp_error($projection)) { error_log('[WSM Club] Payment was saved, but the receivables projection refresh was deferred.'); }
        }
        WSM_Activity_Log::log('sale', 'club_payment', $id, $member->member_code, '', array('amount' => $amount, 'method' => $method), 'success');
        // The locked pre-payment balance and committed delta are authoritative. Avoid a
        // fallible post-commit read that could report failure after money was recorded.
        $balance_due=max(0,(float)$balance-(float)$amount);
        self::invalidate_overview_cache();
        if (self::$sms_event_suppression_depth === 0 && class_exists('WSM_Club_Operations')) {
            WSM_Club_Operations::trigger_sms_event('payment_receipt', $member, array(
                'amount' => (string)$amount,
                'balance' => (string)$balance_due,
                'method' => (string)$method,
                'reference' => (string)$reference,
                'paid_at' => (string)$now,
                'plan_name' => (string)$membership->plan_name,
                'payment_id' => $id,
            ));
        }
        return array('id' => $id, 'payment_uuid' => $payment_uuid, 'member_id' => $member_id, 'membership_id' => $membership_id, 'amount' => (string) $amount, 'method' => $method, 'account_id' => (int)$finance_context['account_id'], 'gateway_id' => (string)$finance_context['gateway_id'], 'cash_session_id' => (int)$finance_context['cash_session_id'], 'reference' => $reference, 'paid_at' => $now, 'balance_due' => $balance_due);
    }

    public static function list_payments($args = array()) {
        global $wpdb;
        $page = max(1, min(100000, (int) (isset($args['page']) ? $args['page'] : 1)));
        $limit = max(1, min(100, (int) (isset($args['per_page']) ? $args['per_page'] : 50)));
        $member_id = isset($args['member_id']) ? self::id($args['member_id']) : 0;
        $where = array('p.status = %s');
        $params = array('paid');
        if ($member_id) { $where[] = 'p.member_id = %d'; $params[] = $member_id; }
        $where_sql = implode(' AND ', $where);
        $payments_table_sql = '`' . str_replace('`', '``', self::table('payments')) . '`';
        $count_sql = "SELECT COUNT(*) FROM {$payments_table_sql} AS p WHERE {$where_sql}";
        $wpdb->last_error = '';
        $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_payment_lookup_failed', 'شمارش دریافت‌های باشگاه انجام نشد.', array('status' => 500)); }
        $total_pages = (int) ceil($total / $limit);
        $page = min($page, max(1, $total_pages));
        $offset = ($page - 1) * $limit;
        $members_table_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        $memberships_table_sql = '`' . str_replace('`', '``', self::table('memberships')) . '`';
        $sql = "SELECT p.*, u.member_code, CONCAT(u.first_name,' ',u.last_name) AS member_name, m.plan_name
                FROM {$payments_table_sql} AS p
                LEFT JOIN {$members_table_sql} AS u ON u.id=p.member_id
                LEFT JOIN {$memberships_table_sql} AS m ON m.id=p.membership_id
                WHERE {$where_sql} ORDER BY p.paid_at DESC,p.id DESC LIMIT %d OFFSET %d";
        $query_params = array_merge($params, array($limit, $offset));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($sql, $query_params));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_payment_lookup_failed', 'خواندن دریافت‌های باشگاه انجام نشد.', array('status' => 500)); }
        $items = array();
        foreach ((array) $rows as $row) {
            $items[] = array('id' => (int) $row->id, 'member_id' => (int) $row->member_id, 'member_code' => (string) $row->member_code, 'member_name' => trim((string) $row->member_name), 'membership_id' => (int) $row->membership_id, 'plan_name' => (string) $row->plan_name, 'amount' => (string) $row->amount, 'method' => (string) $row->method, 'reference' => (string) $row->reference, 'note' => (string) $row->note, 'paid_at' => (string) $row->paid_at);
        }
        return array('items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $limit, 'total_pages' => $total_pages);
    }

    private static function to_site_datetime($value) {
        if (is_numeric($value)) {
            $stamp = (int) $value;
            if ($stamp < 1 || $stamp > time() + DAY_IN_SECONDS) { return false; }
            return wp_date('Y-m-d H:i:s', $stamp, wp_timezone());
        }
        if (!is_scalar($value) || trim((string) $value) === '') { return false; }
        try {
            $date = new DateTimeImmutable((string) $value, wp_timezone());
        } catch (Exception $e) {
            return false;
        }
        if ($date->getTimestamp() > time() + DAY_IN_SECONDS) { return false; }
        return $date->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
    }

    private static function attendance_event_type($member, $direction, $decision, $occurred_at) {
        if (!$member) { return 'unknown'; }
        if ($direction === 'out') { return 'exit'; }
        if ($direction !== 'in' || $decision !== 'allowed' || !class_exists('WSM_Club_Operations')) { return 'entry'; }
        $settings = WSM_Club_Operations::settings();
        $start = isset($settings['attendance_start_time']) ? trim((string) $settings['attendance_start_time']) : '';
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start)) { return 'entry'; }
        try {
            $stamp = new DateTimeImmutable((string) $occurred_at, wp_timezone());
        } catch (Exception $e) {
            return 'entry';
        }
        $parts = array_map('intval', explode(':', $start));
        $grace = isset($settings['late_grace_minutes']) ? max(0, min(240, (int) $settings['late_grace_minutes'])) : 0;
        $threshold = $parts[0] * 3600 + $parts[1] * 60 + $grace * 60;
        $actual = ((int) $stamp->format('H')) * 3600 + ((int) $stamp->format('i')) * 60 + ((int) $stamp->format('s'));
        return $actual > $threshold ? 'late' : 'entry';
    }

    private static function attendance_member_lock_name($member_id) {
        global $wpdb;
        return 'wsm_attendance_' . substr(hash('sha256', (string) $wpdb->prefix . ':' . (int) $member_id), 0, 48);
    }

    private static function attendance_option_lock_name($member_id) {
        return 'wsm_attendance_lock_' . (int) $member_id;
    }

    /** Atomic option lock used by SQLite and databases without MySQL named locks. */
    private static function acquire_attendance_option_lock($member_id) {
        $name = self::attendance_option_lock_name($member_id);
        $now = time();
        $current = get_option($name, false);
        if (is_array($current) && isset($current['expires_at']) && (int) $current['expires_at'] <= $now) {
            delete_option($name);
        }
        try {
            $token = bin2hex(random_bytes(16));
        } catch (Exception $e) {
            $token = wp_generate_password(32, false, false);
        }
        $value = array('token' => $token, 'expires_at' => $now + 30);
        if (add_option($name, $value, '', 'no')) {
            return array('type' => 'option', 'name' => $name, 'token' => $token);
        }
        // Retry once if another request left behind an expired lock.
        $current = get_option($name, false);
        if (is_array($current) && isset($current['expires_at']) && (int) $current['expires_at'] <= time()) {
            delete_option($name);
            if (add_option($name, $value, '', 'no')) {
                return array('type' => 'option', 'name' => $name, 'token' => $token);
            }
        }
        return new WP_Error('wsm_club_attendance_lock_busy', 'ثبت ورود هم‌زمان است؛ چند لحظه بعد دوباره تلاش کنید.', array('status' => 409));
    }

    private static function acquire_attendance_member_lock($member_id, $wait_seconds = 5) {
        global $wpdb;
        $wait_seconds = max(0, min(5, (int) $wait_seconds));
        if (defined('WSM_TEST_SKIP_GET_LOCK') && WSM_TEST_SKIP_GET_LOCK) { return ''; }
        // SQLite Integration does not implement MySQL named locks; do not mistake its 0 result for contention.
        if (isset($wpdb->dbh) && is_object($wpdb->dbh) && method_exists($wpdb->dbh, 'execute_sqlite_query')) {
            return self::acquire_attendance_option_lock($member_id);
        }
        $lock_name = self::attendance_member_lock_name($member_id);
        $wpdb->last_error = '';
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock_name, $wait_seconds));
        if ($wpdb->last_error !== '' || $locked === null) {
            // Atomic option locks provide a portable fallback when named locks are unsupported.
            $wpdb->last_error = '';
            return self::acquire_attendance_option_lock($member_id);
        }
        if ((string) $locked !== '1') {
            return new WP_Error('wsm_club_attendance_lock_busy', 'ثبت ورود هم‌زمان است؛ چند لحظه بعد دوباره تلاش کنید.', array('status' => 409));
        }
        return array('type' => 'mysql', 'name' => $lock_name);
    }

    private static function release_attendance_member_lock($lock) {
        global $wpdb;
        if ($lock === '' || (defined('WSM_TEST_SKIP_GET_LOCK') && WSM_TEST_SKIP_GET_LOCK)) { return; }
        if (is_array($lock) && isset($lock['type'], $lock['name'])) {
            if ($lock['type'] === 'option') {
                $current = get_option($lock['name'], false);
                if (is_array($current) && isset($current['token'], $lock['token']) && hash_equals((string) $current['token'], (string) $lock['token'])) {
                    delete_option($lock['name']);
                }
                return;
            }
            if ($lock['type'] === 'mysql') {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', (string) $lock['name']));
            }
        }
    }

    private static function last_allowed_presence_event($member_id, $occurred_at, $before_id = PHP_INT_MAX) {
        global $wpdb;
        $member_id = (int) $member_id;
        if ($member_id <= 0) { return null; }
        $wpdb->last_error = '';
        $attendance_table_sql = '`' . str_replace('`', '``', self::table('attendance')) . '`';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id,direction,occurred_at FROM {$attendance_table_sql}
             WHERE member_id=%d AND decision=%s AND direction IN (%s,%s)
               AND (occurred_at < %s OR (occurred_at = %s AND id < %d))
             ORDER BY occurred_at DESC,id DESC LIMIT 1",
            $member_id, 'allowed', 'in', 'out', (string) $occurred_at, (string) $occurred_at, max(1, (int) $before_id)
        ));
        if (!empty($wpdb->last_error)) {
            return new WP_Error('wsm_club_attendance_presence_lookup_failed', 'بررسی وضعیت حضور قبلی انجام نشد.', array('status' => 500));
        }
        return $row;
    }

    private static function attendance_duration_seconds($entry_at, $exit_at) {
        try {
            $entry = new DateTimeImmutable((string) $entry_at, wp_timezone());
            $exit = new DateTimeImmutable((string) $exit_at, wp_timezone());
        } catch (Exception $e) {
            return null;
        }
        $seconds = $exit->getTimestamp() - $entry->getTimestamp();
        return $seconds >= 0 ? (int) $seconds : null;
    }

    private static function create_attendance($member, $scan_value, $direction, $source, $source_device_id, $event_id, $occurred_at, $access_area = 'general') {
        global $wpdb;
        if (!is_scalar($direction)) {
            return new WP_Error('wsm_club_direction_invalid', 'جهت تردد باید in یا out باشد.', array('status' => 400));
        }
        $direction = strtolower(trim((string) $direction));
        if (!in_array($direction, array('in', 'out'), true)) {
            return new WP_Error('wsm_club_direction_invalid', 'جهت تردد باید in یا out باشد.', array('status' => 400));
        }
        if ($access_area === null) { $access_area = 'general'; }
        if (!is_scalar($access_area)) {
            return new WP_Error('wsm_club_access_area_invalid', 'ناحیهٔ دسترسی باید عمومی یا دستگاه هوازی باشد.', array('status' => 400));
        }
        $access_area = strtolower(trim((string) $access_area));
        if (!in_array($access_area, array('general', 'pool'), true)) {
            return new WP_Error('wsm_club_access_area_invalid', 'ناحیهٔ دسترسی باید عمومی یا دستگاه هوازی باشد.', array('status' => 400));
        }
        $attendance_lock = '';
        if ($member) {
            // Serialize both entry and exit for the same athlete. Different athletes keep independent locks.
            // Exits fail open immediately on contention; entries may wait briefly to serialize quota checks.
            $lock_result = self::acquire_attendance_member_lock((int) $member->id, $direction === 'out' ? 0 : 5);
            if (is_wp_error($lock_result)) {
                // Entry must fail closed; egress must never be blocked by a busy coordination lock.
                if ($direction === 'in') { return $lock_result; }
            } else { $attendance_lock = $lock_result; }
        }
        try {
        $source = in_array($source, array('manual','bridge'), true) ? $source : 'manual';
        $membership = null;
        $decision = 'denied';
        $reason = 'عضو شناسایی نشد.';
        $duration_seconds = null;
        $pos_debt_due = 0.0;
        if ($direction === 'out') {
            // Egress is never blocked, including when the scanned user is unknown.
            $decision = 'allowed';
            $reason = 'خروج همیشه مجاز است.';
            if ($member) {
                $attendance_date=preg_match('/^\d{4}-\d{2}-\d{2}/',(string)$occurred_at,$attendance_date_match)?$attendance_date_match[0]:self::today();
                $membership = self::current_membership((int) $member->id,$attendance_date);
                $previous_presence = self::last_allowed_presence_event((int) $member->id, $occurred_at);
                if (!is_wp_error($previous_presence) && $previous_presence && (string) $previous_presence->direction === 'in') {
                    $duration_seconds = self::attendance_duration_seconds($previous_presence->occurred_at, $occurred_at);
                }
            }
        } elseif ($member) {
            $pos_debts = class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations','pos_debt_by_member')
                ? WSM_Club_Operations::pos_debt_by_member(array((int) $member->id))
                : new WP_Error('wsm_club_pos_debt_unavailable','محاسبهٔ بدهی فروش حضوری در دسترس نیست.');
            if (is_wp_error($pos_debts)) {
                $decision = 'denied';
                $reason = 'بررسی بدهی خرید انجام نشد؛ ورود برای حفظ کنترل مالی موقتاً مسدود شد.';
                $denied_date=preg_match('/^\d{4}-\d{2}-\d{2}/',(string)$occurred_at,$denied_date_match)?$denied_date_match[0]:self::today();
                $membership = self::current_membership((int) $member->id,$denied_date);
            } else {
                $pos_debt_due = isset($pos_debts[(int) $member->id]) ? (float) $pos_debts[(int) $member->id] : 0.0;
                $eligibility = self::eligibility($member, $pos_debt_due, $occurred_at, $access_area);
                if (is_wp_error($eligibility)) {
                    $decision = 'denied';
                    $reason = 'محاسبهٔ بدهی یا اعتبار عضویت انجام نشد؛ ورود برای حفظ کنترل مالی موقتاً مسدود شد.';
                    $membership = null;
                } else {
                    $decision = $eligibility['eligible'] ? 'allowed' : 'denied';
                    $reason = $eligibility['reason'];
                    $membership = $eligibility['membership'];
                }
            }
        }
        $code = $member ? (string) $member->member_code : '';
        $uid = $member ? (string) $member->device_user_id : ($source === 'bridge' ? (string) $scan_value : '');
        $event_type = self::attendance_event_type($member, $direction, $decision, $occurred_at);
        $event_id = preg_match('/^[a-f0-9]{64}$/', (string) $event_id) ? strtolower((string) $event_id) : hash('sha256', $source_device_id . '|' . $scan_value . '|' . $occurred_at . '|' . wp_generate_uuid4());
        $data = array(
            'member_id' => $member ? (int) $member->id : 0,
            'membership_id' => $membership ? (int) $membership->id : 0,
            'source_device_id' => (int) $source_device_id,
            'event_id' => $event_id,
            'member_code' => $code,
            'device_user_id' => $uid,
            'scan_value' => self::text($scan_value, 80),
            'direction' => $direction,
            'event_type' => $event_type,
            'source' => $source,
            'access_area' => $access_area,
            'decision' => $decision,
            'reason' => self::text($reason, 190),
            'occurred_at' => $occurred_at,
            'created_at' => self::now(),
        );
        $wpdb->last_error = '';
        $attendance_table_sql = '`' . str_replace('`', '``', self::table('attendance')) . '`';
        $members_table_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT a.id,a.event_id,a.event_type,a.decision,a.reason,a.member_code,a.member_id,a.membership_id,a.device_user_id,a.direction,a.source,a.access_area,a.occurred_at,u.first_name,u.last_name,u.card_number,ms.plan_name AS original_membership_plan,ms.status AS original_membership_status,ms.end_date AS original_membership_end_date
             FROM {$attendance_table_sql} AS a LEFT JOIN {$members_table_sql} AS u ON u.id=a.member_id LEFT JOIN `".str_replace('`','``',self::table('memberships'))."` AS ms ON ms.id=a.membership_id
             WHERE a.source_device_id = %d AND a.event_id = %s",
            (int) $source_device_id, $event_id
        ));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_attendance_lookup_failed', 'بررسی رویداد تکراری تردد انجام نشد.', array('status' => 500)); }
        if ($existing) {
            $existing_member = (int) $existing->member_id > 0;
            $existing_debt_due = 0.0;
            if ($existing_member && class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'pos_debt_by_member')) {
                $existing_debts = WSM_Club_Operations::pos_debt_by_member(array((int) $existing->member_id));
                if (is_array($existing_debts)) { $existing_debt_due = (float) ($existing_debts[(int) $existing->member_id] ?? 0); }
            }
            return array(
                'id' => (int) $existing->id,
                'event_id' => (string) $existing->event_id,
                'accepted' => true,
                'duplicate' => true,
                'member_id' => (int) $existing->member_id,
                'device_user_id' => (string) $existing->device_user_id,
                'direction' => (string) $existing->direction,
                'source' => (string) $existing->source,
                'access_area' => isset($existing->access_area) ? (string) $existing->access_area : null,
                'decision' => (string) $existing->decision,
                'event_type' => (string) $existing->event_type,
                'reason' => (string) $existing->reason,
                'member_code' => (string) $existing->member_code,
                'member_name' => $existing_member ? trim((string) $existing->first_name . ' ' . (string) $existing->last_name) : 'ناشناس',
                'card_number' => $existing_member ? (string) $existing->card_number : '',
                'avatar_url' => $existing_member ? self::athlete_avatar_url((int) $existing->member_id) : '',
                'membership_plan' => isset($existing->original_membership_plan) ? (string)$existing->original_membership_plan : '',
                'membership_status' => isset($existing->original_membership_status) ? (string)$existing->original_membership_status : '',
                'membership_end_date' => isset($existing->original_membership_end_date) ? (string)$existing->original_membership_end_date : '',
                'pos_debt_due' => $existing_member ? (float) ($existing_debt_due ?? 0) : 0.0,
                'membership_balance_due' => $existing_member ? self::balance_due((int) $existing->member_id) : 0.0,
                'occurred_at' => (string) $existing->occurred_at,
                'duration_seconds' => $duration_seconds,
            );
        }
        if ($direction === 'in' && $member) {
            $previous_presence = self::last_allowed_presence_event((int) $member->id, $occurred_at);
            if (is_wp_error($previous_presence)) { return $previous_presence; }
            if ($previous_presence && (string) $previous_presence->direction === 'in') {
                return new WP_Error('wsm_club_member_already_inside', 'این عضو در حال حاضر داخل مجموعه است؛ ورود دوباره ثبت نشد.', array('status' => 409));
            }
        }
        if ($wpdb->insert(self::table('attendance'), $data) === false) {
            return new WP_Error('wsm_club_attendance_save_failed', 'ثبت رویداد تردد انجام نشد.', array('status' => 500));
        }
        $first_allowed_entry_of_day=false;
        if($direction==='in'&&$decision==='allowed'&&$membership){
            $wpdb->last_error='';
            $event_day_entries=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$attendance_table_sql} WHERE membership_id=%d AND direction=%s AND decision=%s AND DATE(occurred_at)=DATE(%s)",(int)$membership->id,'in','allowed',$occurred_at));
            $first_allowed_entry_of_day=empty($wpdb->last_error)&&$event_day_entries!==null&&(int)$event_day_entries===1;
        }
        self::invalidate_overview_cache();
        if ($attendance_lock !== '') {
            self::release_attendance_member_lock($attendance_lock);
            $attendance_lock = '';
        }
        $id = (int) $wpdb->insert_id;
        if ($member) {
            WSM_Activity_Log::log('create', 'club_attendance', $id, $code, '', array('direction' => $direction, 'decision' => $decision, 'source' => $source), 'success');
            if (self::$sms_event_suppression_depth === 0 && class_exists('WSM_Club_Operations')) {
                $attendance_label = $direction === 'out' ? 'خروج' : ($decision === 'allowed' ? 'حضور' : 'حضور ردشده');
                WSM_Club_Operations::trigger_sms_event('attendance_update', $member, array(
                    'attendance' => $attendance_label,
                    'direction' => $direction,
                    'decision' => $decision,
                    'event_type' => $event_type,
                    'reason' => $reason,
                    'occurred_at' => $occurred_at,
                    'class_name' => 'باشگاه',
                    'attendance_id' => $id,
                ));
                if ($direction === 'in' && $decision === 'allowed' && $membership && (int)$membership->max_visits > 0) {
                    $wpdb->last_error='';
                    $used_raw=$wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(DISTINCT DATE(occurred_at)) FROM {$attendance_table_sql} WHERE membership_id=%d AND direction=%s AND decision=%s",
                        (int)$membership->id, 'in', 'allowed'
                    ));
                    $quota_notice_query_ok=empty($wpdb->last_error)&&$used_raw!==null;
                    $used=(int)$used_raw;
                    $remaining = max(0, (int)$membership->max_visits - (int)$membership->sessions_used_before - $used);
                    if ($quota_notice_query_ok && $remaining === 1 && $first_allowed_entry_of_day) {
                        WSM_Club_Operations::trigger_sms_event('last_session', $member, array(
                            'plan_name' => (string)$membership->plan_name,
                            'session_number' => (int)$membership->sessions_used_before + $used,
                            'total_sessions' => (int)$membership->max_visits,
                            'remaining_sessions' => $remaining,
                            'membership_id' => (int)$membership->id,
                        ));
                    }
                }
            }
        }
        return array(
            'id' => $id,
            'event_id' => $event_id,
            'accepted' => true,
            'duplicate' => false,
            'member_id' => $member ? (int) $member->id : 0,
            'device_user_id' => $uid,
            'direction' => $direction,
            'source' => $source,
            'access_area' => $access_area,
            'decision' => $decision,
            'event_type' => $event_type,
            'reason' => $reason,
            'member_code' => $code,
            'member_name' => $member ? trim($member->first_name . ' ' . $member->last_name) : 'ناشناس',
            'card_number' => $member ? (string) $member->card_number : '',
            'avatar_url' => $member ? self::athlete_avatar_url((int) $member->id) : '',
            'membership_plan' => $membership ? (string) $membership->plan_name : '',
            'membership_status' => $membership ? (string) $membership->status : '',
            'membership_end_date' => $membership ? (string) $membership->end_date : '',
            'pos_debt_due' => $member ? (float) $pos_debt_due : 0.0,
            'membership_balance_due' => $member ? self::balance_due((int) $member->id) : 0.0,
            'occurred_at' => $occurred_at,
            'duration_seconds' => $duration_seconds,
        );
        } finally {
            if ($attendance_lock !== '') { self::release_attendance_member_lock($attendance_lock); }
        }
    }

    private static function check_attendance_direction_permission($direction) {
        if (!class_exists('WSM_Permissions') || !class_exists('WSM_Devices')) { return true; }
        $device = WSM_Permissions::current_device();
        if (!$device) { return true; }
        $direction_permission = $direction === 'out' ? 'club.attendance.checkout' : 'club.attendance.checkin';
        if (WSM_Devices::device_can($device, 'club.attendance.manage') || WSM_Devices::device_can($device, $direction_permission)) {
            return true;
        }
        return new WP_Error('wsm_device_permission_denied', 'این دستگاه مجوز ثبت این جهت تردد را ندارد.', array(
            'status' => 403,
            'permission' => array('club.attendance.manage', $direction_permission),
        ));
    }

    /** PROTECTED FLOW: established member check-in/out (in/out) behavior and its current SMS trigger. */
    public static function checkin($data) {
        if (!is_array($data)) { return new WP_Error('wsm_club_attendance_invalid', 'اطلاعات تردد نامعتبر است.', array('status' => 400)); }
        if (array_key_exists('direction', $data)) {
            if (!is_scalar($data['direction'])) { return new WP_Error('wsm_club_direction_invalid', 'جهت تردد باید in یا out باشد.', array('status' => 400)); }
            $direction = strtolower(trim((string) $data['direction']));
            if ($direction === '') { $direction = 'in'; }
        } else {
            $direction = 'in';
        }
        if (!in_array($direction, array('in', 'out'), true)) {
            return new WP_Error('wsm_club_direction_invalid', 'جهت تردد باید in یا out باشد.', array('status' => 400));
        }
        $permission = self::check_attendance_direction_permission($direction);
        if (is_wp_error($permission)) { return $permission; }
        $selected_member_id=isset($data['selected_member_id'])?self::id($data['selected_member_id']):0;
        $scan_raw = isset($data['identifier']) ? $data['identifier'] : (isset($data['member_code']) ? $data['member_code'] : '');
        if (!is_string($scan_raw) && !is_int($scan_raw)) { return new WP_Error('wsm_club_identifier_invalid', 'نوع شناسهٔ عضو معتبر نیست.', array('status' => 400)); }
        $scan = self::text($scan_raw, 80);
        if($selected_member_id){
            global $wpdb;$members_sql='`'.str_replace('`','``',self::table('members')).'`';$wpdb->last_error='';
            $member=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$members_sql} WHERE id=%d LIMIT 1",$selected_member_id));
            if(!empty($wpdb->last_error))return new WP_Error('wsm_club_member_lookup_failed','بررسی ورزشکار انتخاب‌شده انجام نشد.',array('status'=>503));
            if(!$member)return new WP_Error('wsm_club_member_not_found','ورزشکار انتخاب‌شده دیگر در سامانه موجود نیست.',array('status'=>404));
            // The selected database ID is authoritative. Keep a human-readable audit scan value without re-resolving it through another identity class.
            $scan=(string)($member->member_code?:($member->card_number?:($member->phone?:('member:'.$selected_member_id))));
        }else{
            if ($scan === '') { return new WP_Error('wsm_club_scan_required', 'کد عضو، بارکد یا شمارهٔ تماس را اسکن/وارد کنید.', array('status' => 400)); }
            $member = self::find_member_by_identifier($scan);
            if (is_wp_error($member)) { return $member; }
        }
        $access_area = array_key_exists('access_area', $data) ? $data['access_area'] : 'general';
        $result = self::create_attendance($member, $scan, $direction, 'manual', WSM_Permissions::current_device_id(), '', self::now(), $access_area);
        if (is_wp_error($result)) { return $result; }
        // Keep an unknown scan in the audit history, but report an invalid barcode as HTTP 404 to the caller.
        if (!$member && $direction === 'in') {
            return new WP_Error('wsm_club_member_not_found', 'بارکد نامعتبر است؛ عضو در سامانه پیدا نشد.', array('status' => 404));
        }
        return $result;
    }

    private static function find_member_by_device_user_id($device_user_id) {
        global $wpdb;
        // Validate the raw value before text sanitization: sanitizers can strip zero-width characters and turn a hostile ID into a valid different ID.
        if (!is_scalar($device_user_id) || is_bool($device_user_id)) { return new WP_Error('wsm_club_device_uid_invalid', 'شناسهٔ دستگاه معتبر نیست؛ تردد ثبت نشد.', array('status' => 400)); }
        $normalized = self::normalize_device_user_id($device_user_id);
        if ($normalized === false) { return new WP_Error('wsm_club_device_uid_invalid', 'شناسهٔ دستگاه معتبر نیست؛ تردد ثبت نشد.', array('status' => 400)); }
        $device_user_id = $normalized;
        $members_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        if ($device_user_id === '') { return null; }
        if ($normalized !== false && $normalized !== '') {
            $sql = "SELECT * FROM {$members_sql} WHERE (device_user_id = %s OR (device_user_id REGEXP %s AND CAST(device_user_id AS UNSIGNED) = CAST(%s AS UNSIGNED))) ORDER BY id ASC LIMIT %d";
            $params = array($normalized, '^[0-9]+$', $normalized, 2);
        } else {
            $sql = "SELECT * FROM {$members_sql} WHERE device_user_id = %s ORDER BY id ASC LIMIT %d";
            $params = array($device_user_id, 2);
        }
        $wpdb->last_error = '';
        $matches = $wpdb->get_results($wpdb->prepare($sql, $params));
        if (!empty($wpdb->last_error)) {
            return new WP_Error('wsm_club_device_uid_lookup_failed', 'بررسی شناسهٔ دستگاه انجام نشد؛ تردد ثبت نشد.', array('status' => 503));
        }
        if (count((array) $matches) > 1) {
            return new WP_Error('wsm_club_device_uid_ambiguous', 'شناسهٔ دستگاه به بیش از یک ورزشکار می‌رسد؛ تردد ثبت نشد تا شناسه‌ها اصلاح شوند.', array('status' => 409));
        }
        return isset($matches[0]) ? $matches[0] : null;
    }

    private static function find_member_by_identifier($identifier) {
        global $wpdb;
        if (is_scalar($identifier) && preg_match('/[\\x{200B}-\\x{200F}\\x{FEFF}]/u', (string) $identifier)) {
            return new WP_Error('wsm_club_device_uid_invalid', 'شناسهٔ دستگاه معتبر نیست؛ تردد ثبت نشد.', array('status' => 400));
        }
        $identifier = self::text($identifier, 80);
        if ($identifier === '') { return null; }

        // Resolve one identity class at a time. A lower-priority match must never mask
        // an ambiguity in the class that actually matched the submitted identifier.
        $members_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        $wpdb->last_error = '';
        $matches = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$members_sql} WHERE member_code = %s ORDER BY id ASC LIMIT %d",
            array($identifier, 2)
        ));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_member_lookup_failed', 'بررسی کد عضو انجام نشد.', array('status' => 503)); }
        if (count((array) $matches) > 1) { return new WP_Error('wsm_club_identifier_ambiguous', 'شناسه به بیش از یک عضو می‌رسد؛ تردد ثبت نشد.', array('status' => 409)); }
        if (isset($matches[0])) { return $matches[0]; }

        $normalized_uid = self::normalize_device_user_id($identifier);
        if ($normalized_uid !== false && $normalized_uid !== '') {
            $member = self::find_member_by_device_user_id($normalized_uid);
            if (is_wp_error($member) || $member) { return $member; }
        } elseif (preg_match('/^[0-9۰-۹٠-٩]+$/u', $identifier)) {
            // Exact numeric scans are device-ID candidates. Formatted phones and alphanumeric cards continue to their own resolvers.
            $member = self::find_member_by_device_user_id($identifier);
            if (is_wp_error($member) || $member) { return $member; }
        }

        $wpdb->last_error = '';
        $matches = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$members_sql} WHERE card_number = %s ORDER BY id ASC LIMIT %d",
            array($identifier, 2)
        ));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_card_lookup_failed', 'بررسی کارت عضو انجام نشد.', array('status' => 503)); }
        if (count((array) $matches) > 1) { return new WP_Error('wsm_club_card_ambiguous', 'شمارهٔ کارت به چند عضو می‌رسد؛ تردد ثبت نشد.', array('status' => 409)); }
        if (isset($matches[0])) { return $matches[0]; }

        $digits = preg_replace('/\\D/u', '', self::phone($identifier));
        if ($digits === '') { return null; }
        $wpdb->last_error = '';
        $matches = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$members_sql} WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+',''),'(',''),')',''),'.','') = %s ORDER BY id ASC LIMIT %d",
            array($digits, 2)
        ));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_phone_lookup_failed', 'بررسی شمارهٔ تماس عضو انجام نشد.', array('status' => 503)); }
        if (count((array) $matches) > 1) { return new WP_Error('wsm_club_phone_ambiguous', 'شمارهٔ تماس به چند عضو می‌رسد؛ تردد ثبت نشد.', array('status' => 409)); }
        return isset($matches[0]) ? $matches[0] : null;
    }

    /** Public, fail-closed identity resolver for trusted internal workflows such as POS. */
    public static function resolve_member_by_identifier($identifier) {
        return self::find_member_by_identifier($identifier);
    }

    public static function list_attendance($args = array()) {
        global $wpdb;
        $page = max(1, min(100000, (int) (isset($args['page']) ? $args['page'] : 1)));
        $limit = max(1, min(100, (int) (isset($args['per_page']) ? $args['per_page'] : 50)));
        $member_id = isset($args['member_id']) ? self::id($args['member_id']) : 0;
        $where = array('1=1');
        $params = array();
        if ($member_id) { $where[] = 'a.member_id = %d'; $params[] = $member_id; }
        // Current-presence mode returns the latest allowed event for every athlete only when that event is an entry.
        // It avoids deriving the live roster from an arbitrary first page of recent history.
        $current_inside = !empty($args['current_inside']);
        if ($current_inside) {
            $attendance_presence_sql = '`' . str_replace('`', '``', self::table('attendance')) . '`';
            $where[] = "a.member_id > 0 AND a.decision = 'allowed' AND a.direction = 'in' AND NOT EXISTS (SELECT 1 FROM {$attendance_presence_sql} newer WHERE newer.member_id=a.member_id AND newer.decision='allowed' AND newer.direction IN ('in','out') AND (newer.occurred_at>a.occurred_at OR (newer.occurred_at=a.occurred_at AND newer.id>a.id)))";
        }
        $source_device_id = isset($args['source_device_id']) ? self::id($args['source_device_id']) : 0;
        if ($source_device_id) { $where[] = 'a.source_device_id = %d'; $params[] = $source_device_id; }
        if (isset($args['decision']) && in_array($args['decision'], array('allowed','denied'), true)) { $where[] = 'a.decision = %s'; $params[] = $args['decision']; }
        if (isset($args['event_type']) && in_array($args['event_type'], array('entry','exit','late','unknown'), true)) { $where[] = 'a.event_type = %s'; $params[] = $args['event_type']; }
        if (isset($args['direction']) && in_array($args['direction'], array('in','out'), true)) { $where[] = 'a.direction = %s'; $params[] = $args['direction']; }
        if (isset($args['source']) && in_array($args['source'], array('bridge','manual'), true)) { $where[] = 'a.source = %s'; $params[] = $args['source']; }
        if (isset($args['date_from']) && self::valid_date($args['date_from'])) { $where[] = 'a.occurred_at >= %s'; $params[] = $args['date_from'] . ' 00:00:00'; }
        if (isset($args['date_to']) && self::valid_date($args['date_to'])) { $where[] = 'a.occurred_at <= %s'; $params[] = $args['date_to'] . ' 23:59:59'; }
        $query = self::text(isset($args['q']) ? $args['q'] : '', 80);
        if ($query !== '') {
            $like = '%' . $wpdb->esc_like($query) . '%';
            $where[] = '(a.member_code LIKE %s OR a.device_user_id LIKE %s OR a.scan_value LIKE %s OR u.first_name LIKE %s OR u.last_name LIKE %s)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $where_sql = implode(' AND ', $where);
        $join = ' FROM ' . self::table('attendance') . ' a LEFT JOIN ' . self::table('members') . ' u ON u.id=a.member_id WHERE ' . $where_sql;
        $wpdb->last_error = '';
        $count_sql = 'SELECT COUNT(*)' . $join;
        // WordPress emits an incorrect-usage notice when prepare() is called without placeholders.
        // Filters such as current_inside can legitimately build a fully static WHERE clause.
        $total = (int) $wpdb->get_var($params ? $wpdb->prepare($count_sql, $params) : $count_sql);
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_attendance_lookup_failed', 'شمارش سوابق تردد انجام نشد.', array('status' => 500)); }
        $total_pages = (int) ceil($total / $limit);
        $page = min($page, max(1, $total_pages));
        $offset = ($page - 1) * $limit;
        $sql = 'SELECT a.*, u.first_name,u.last_name' . $join . ' ORDER BY a.occurred_at DESC,a.id DESC LIMIT %d OFFSET %d';
        $query_params = array_merge($params, array($limit, $offset));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($sql, $query_params));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_attendance_lookup_failed', 'خواندن سوابق تردد انجام نشد.', array('status' => 500)); }
        $page_member_ids = array_values(array_unique(array_filter(array_map(function ($row) { return (int) $row->member_id; }, (array) $rows))));
        $page_debts = array();
        if ($page_member_ids && class_exists('WSM_Club_Operations') && method_exists('WSM_Club_Operations', 'pos_debt_by_member')) {
            $page_debts = WSM_Club_Operations::pos_debt_by_member($page_member_ids);
            // Preserve the underlying WP_Error (for example, consumers may map it to wsm_club_attendance_debt_lookup_failed); never render a query failure as a zero balance.
            if (is_wp_error($page_debts)) { return $page_debts; }
        }
        // Aggregate membership receivables in one query for this page (avoid per-row SQL).
        $page_membership_debts = array();
        if ($page_member_ids) {
            $membership_table = '`' . str_replace('`', '``', self::table('memberships')) . '`';
            $payment_table = '`' . str_replace('`', '``', self::table('payments')) . '`';
            $id_marks = implode(',', array_fill(0, count($page_member_ids), '%d'));
            $debt_sql = "SELECT m.member_id,SUM(GREATEST(0,m.price-COALESCE(p.paid,0))) AS balance_due FROM {$membership_table} m LEFT JOIN (SELECT membership_id,SUM(amount) AS paid FROM {$payment_table} WHERE status=%s GROUP BY membership_id) p ON p.membership_id=m.id WHERE m.member_id IN ({$id_marks}) AND m.status<>%s GROUP BY m.member_id";
            $debt_params = array_merge(array('paid'), $page_member_ids, array('cancelled'));
            $debt_rows = $wpdb->get_results($wpdb->prepare($debt_sql, $debt_params), ARRAY_A);
            if (empty($wpdb->last_error)) { foreach ((array) $debt_rows as $debt_row) { $page_membership_debts[(int) $debt_row['member_id']] = max(0, (float) $debt_row['balance_due']); } }
        }
        $items = array();
        foreach ((array) $rows as $row) {
            $duration_seconds = null;
            if ((string) $row->direction === 'out' && (string) $row->decision === 'allowed' && (int) $row->member_id > 0) {
                $previous_presence = self::last_allowed_presence_event((int) $row->member_id, (string) $row->occurred_at, (int) $row->id);
                if (!is_wp_error($previous_presence) && $previous_presence && (string) $previous_presence->direction === 'in') {
                    $duration_seconds = self::attendance_duration_seconds($previous_presence->occurred_at, $row->occurred_at);
                }
            }
            $items[] = array(
                'id' => (int) $row->id,
                'member_id' => (int) $row->member_id,
                'member_code' => (string) $row->member_code,
                'member_name' => trim((string) $row->first_name . ' ' . (string) $row->last_name) ?: 'ناشناس',
                'avatar_url' => (int) $row->member_id > 0 ? self::athlete_avatar_url((int) $row->member_id) : '',
                'pos_debt_due' => (int) $row->member_id > 0 ? (float) ($page_debts[(int) $row->member_id] ?? 0) : 0.0,
                'membership_balance_due' => (int) $row->member_id > 0 ? (float) ($page_membership_debts[(int) $row->member_id] ?? 0) : 0.0,
                'device_user_id' => (string) $row->device_user_id,
                'scan_value' => (string) $row->scan_value,
                'direction' => (string) $row->direction,
                'event_type' => (string) ($row->event_type ?: ($row->member_id ? ($row->direction === 'out' ? 'exit' : 'entry') : 'unknown')),
                'source' => (string) $row->source,
                'access_area' => isset($row->access_area) && $row->access_area !== '' ? (string) $row->access_area : null,
                'decision' => (string) $row->decision,
                'reason' => (string) $row->reason,
                'occurred_at' => (string) $row->occurred_at,
                'duration_seconds' => $duration_seconds,
            );
        }
        return array('items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $limit,
                     'total_pages' => $total_pages);
    }

    public static function access_list($args = array()) {
        global $wpdb;
        $page = max(1, (int) (isset($args['page']) ? $args['page'] : 1));
        $limit = max(1, min(200, (int) (isset($args['per_page']) ? $args['per_page'] : 100)));
        $offset = ($page - 1) * $limit;
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM " . self::table('members') . " WHERE status <> 'archived' AND device_user_id <> '' ORDER BY id ASC LIMIT %d OFFSET %d", $limit, $offset));
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_club_access_list_lookup','خواندن اعضای متصل به دستگاه انجام نشد.',array('status'=>500)); }
        $rows = (array) $rows;
        $member_ids = array_map(function ($row) { return (int) $row->id; }, $rows);
        if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations','pos_debt_by_member')) { return new WP_Error('wsm_club_pos_debt_unavailable','محاسبهٔ بدهی فروش حضوری برای فهرست اعضا در دسترس نیست.',array('status'=>503)); }
        $pos_debts = WSM_Club_Operations::pos_debt_by_member($member_ids);
        if (is_wp_error($pos_debts)) { return $pos_debts; }
        $items = array();
        foreach ($rows as $row) {
            $eligibility = self::eligibility($row, isset($pos_debts[(int) $row->id]) ? $pos_debts[(int) $row->id] : 0.0);
            if (is_wp_error($eligibility)) { return $eligibility; }
            $items[] = array(
                'member_id' => (int) $row->id,
                'member_code' => (string) $row->member_code,
                'device_user_id' => (string) $row->device_user_id,
                'name' => trim((string) $row->first_name . ' ' . (string) $row->last_name),
                'eligible' => (bool) $eligibility['eligible'],
                'reason' => (string) $eligibility['reason'],
                'valid_until' => $eligibility['membership'] ? (string) $eligibility['membership']->end_date : '',
            );
        }
        return array('items' => $items, 'page' => $page, 'per_page' => $limit, 'has_more' => count($items) === $limit);
    }

    /** Attendance history scoped to the authenticated bridge device. */
    public static function bridge_attendance_list($args = array()) {
        $device_id = WSM_Permissions::current_device_id();
        if (!$device_id) { return new WP_Error('wsm_club_bridge_device_missing', 'شناسهٔ پل احراز نشده است.', array('status' => 403)); }
        $args['source'] = 'bridge';
        $args['source_device_id'] = $device_id;
        return self::list_attendance($args);
    }

    /** Restrict new ZKTeco entries without changing the existing manual/Bridge paths. */
    public static function zkteco_entry_preflight($uid, $direction, $event_date = null) {
        if ($direction !== 'in') { return true; } // Egress must remain available.
        global $wpdb;
        $wpdb->last_error = '';
        $member = self::find_member_by_device_user_id($uid);
        if (is_wp_error($member)) { return $member; }
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_zk_member_lookup', 'بررسی عضو انجام نشد.', array('status'=>503)); }
        if (!$member) { return true; } // Ordinary ingestion handles unknown scans.
        if ((string)$member->status !== 'active') { return new WP_Error('wsm_zk_member_inactive', 'عضو فعال نیست.', array('status'=>403)); }
        $wpdb->last_error = '';
        $membership = self::current_membership((int)$member->id,$event_date);
        if (!empty($wpdb->last_error)) { return new WP_Error('wsm_zk_membership_lookup', 'بررسی عضویت انجام نشد.', array('status'=>503)); }
        if (!$membership) { return new WP_Error('wsm_zk_membership_missing', 'عضویت معتبر وجود ندارد.', array('status'=>403)); }
        return true;
    }

    public static function ingest_events($data) {
        if (!is_array($data) || empty($data['events']) || !is_array($data['events'])) {
            return new WP_Error('wsm_club_bridge_events_invalid', 'فهرست رویدادهای دستگاه نامعتبر یا خالی است.', array('status' => 400));
        }
        if (count($data['events']) > 100) { return new WP_Error('wsm_club_bridge_limit', 'در هر درخواست حداکثر ۱۰۰ رویداد بفرستید.', array('status' => 400)); }
        $results = array();
        $received = 0;
        $rejected = 0;
        $reject = function ($index, $event_id, $code, $message) use (&$results, &$rejected) {
            $results[] = array(
                'index' => is_numeric($index) ? (int) $index : 0,
                'event_id' => (string) $event_id,
                'accepted' => false,
                'duplicate' => false,
                'error_code' => (string) $code,
                'message' => (string) $message,
            );
            $rejected++;
        };
        foreach ($data['events'] as $index => $event) {
            if (!is_array($event)) {
                $reject($index, '', 'event_invalid', 'ساختار رویداد تردد نامعتبر است.');
                continue;
            }
            $event_id = isset($event['event_id']) && is_scalar($event['event_id']) ? strtolower(trim((string) $event['event_id'])) : '';
            if (!preg_match('/^[a-f0-9]{64}$/', $event_id)) {
                $reject($index, $event_id, 'event_id_invalid', 'شناسهٔ پایدار رویداد باید SHA-256 با ۶۴ رقم hex باشد.');
                continue;
            }
            $uid_raw = $event['device_user_id'] ?? null;
            $uid = (is_string($uid_raw) || is_int($uid_raw)) ? self::text($uid_raw, 32) : '';
            if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $uid)) {
                $reject($index, $event_id, 'device_user_id_invalid', 'شناسهٔ کاربر دستگاه خالی یا نامعتبر است.');
                continue;
            }
            $timestamp = self::to_site_datetime(isset($event['timestamp']) ? $event['timestamp'] : '');
            if (!$timestamp) {
                $reject($index, $event_id, 'timestamp_invalid', 'زمان رویداد نامعتبر یا بیش از حد در آینده است.');
                continue;
            }
            $access_area = 'general';
            if (array_key_exists('access_area', $event)) {
                if (!is_scalar($event['access_area'])) {
                    $reject($index, $event_id, 'access_area_invalid', 'ناحیهٔ دسترسی باید عمومی یا دستگاه هوازی باشد.');
                    continue;
                }
                $access_area = strtolower(trim((string) $event['access_area']));
                if (!in_array($access_area, array('general', 'pool'), true)) {
                    $reject($index, $event_id, 'access_area_invalid', 'ناحیهٔ دسترسی باید عمومی یا دستگاه هوازی باشد.');
                    continue;
                }
            }
            $direction = 'in';
            if (array_key_exists('direction', $event)) {
                if (!is_scalar($event['direction']) || !in_array(strtolower(trim((string) $event['direction'])), array('in', 'out'), true)) {
                    $reject($index, $event_id, 'direction_invalid', 'جهت تردد باید in یا out باشد.');
                    continue;
                }
                $direction = strtolower(trim((string) $event['direction']));
            }
            $member = self::find_member_by_device_user_id($uid);
            if (is_wp_error($member)) {
                $reject($index, $event_id, $member->get_error_code(), $member->get_error_message());
                continue;
            }
            $scan = $member ? (string) $member->member_code : $uid;
            $result = self::create_attendance($member, $scan, $direction, 'bridge', WSM_Permissions::current_device_id(), $event_id, $timestamp, $access_area);
            if (is_wp_error($result)) {
                $reject($index, $event_id, $result->get_error_code(), $result->get_error_message());
                continue;
            }
            if (!$member && $direction === 'in') {
                $result['event_id'] = $event_id;
                $result['accepted'] = false;
                $result['index'] = is_numeric($index) ? (int) $index : 0;
                $result['error_code'] = 'member_not_found';
                $result['message'] = 'بارکد/شناسهٔ اسکن‌شده به ورزشکار ثبت‌شده‌ای تعلق ندارد.';
                $results[] = $result;
                $rejected++;
                continue;
            }
            $result['event_id'] = $event_id;
            $result['accepted'] = true;
            $result['index'] = is_numeric($index) ? (int) $index : 0;
            $results[] = $result;
            $received++;
        }
        return array('received' => $received, 'rejected' => $rejected, 'items' => $results);
    }

    public static function list_staff($args = array()) {
        global $wpdb;
        $limit = max(1, min(100, (int) (isset($args['per_page']) ? $args['per_page'] : 50)));
        $wpdb->last_error='';$rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table('staff') . ' ORDER BY status ASC,name ASC,id DESC LIMIT %d', $limit));
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_staff_lookup_failed','خواندن فهرست مربیان و کارکنان انجام نشد.',array('status'=>500));
        $can_view_compensation = function_exists('current_user_can') && current_user_can('manage_options');
        if (!$can_view_compensation && class_exists('WSM_Permissions')) {
            foreach (array('club.staff.manage', 'club.payroll.view', 'club.payroll.manage', 'club.payroll.mark_paid') as $permission) {
                if (WSM_Permissions::has_current_permission($permission)) { $can_view_compensation = true; break; }
            }
        }
        $items = array();
        foreach ((array) $rows as $row) {
            $items[] = array('id' => (int) $row->id, 'name' => (string) $row->name, 'phone' => (string) $row->phone, 'role' => (string) $row->role, 'compensation_type' => (string) $row->compensation_type, 'base_amount' => $can_view_compensation ? (string) $row->base_amount : null, 'compensation_hidden' => !$can_view_compensation, 'status' => (string) $row->status, 'notes' => (string) $row->notes);
        }
        return array('items' => $items);
    }

    public static function save_staff($data, $id = 0) {
        global $wpdb;
        if (!is_array($data)) { return new WP_Error('wsm_club_staff_invalid', 'اطلاعات مربی نامعتبر است.', array('status' => 400)); }
        $wpdb->last_error='';$before = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table('staff') . ' WHERE id=%d', (int) $id)) : null;
        if($id&&!empty($wpdb->last_error))return new WP_Error('wsm_club_staff_edit_lookup_failed','خواندن پروندهٔ مربی/کارمند برای ویرایش انجام نشد.',array('status'=>500));
        if ($id && !$before) { return new WP_Error('wsm_club_staff_missing', 'مربی/کارمند پیدا نشد.', array('status' => 404)); }
        $name = array_key_exists('name', $data) ? self::text($data['name'], 160) : ($before ? $before->name : '');
        if ($name === '') { return new WP_Error('wsm_club_staff_name_required', 'نام مربی/کارمند الزامی است.', array('status' => 400)); }
        $phone = array_key_exists('phone', $data) ? self::phone($data['phone']) : ($before ? $before->phone : '');
        $role = array_key_exists('role', $data) ? self::text($data['role'], 100) : ($before ? $before->role : 'مربی');
        $type = isset($data['compensation_type']) && in_array($data['compensation_type'], array('monthly','per_session','hourly'), true) ? $data['compensation_type'] : ($before ? $before->compensation_type : 'monthly');
        $amount = self::amount(array_key_exists('base_amount', $data) ? $data['base_amount'] : ($before ? $before->base_amount : '0'), 'مبلغ پایه', true);
        if (is_wp_error($amount)) { return $amount; }
        $status = isset($data['status']) && in_array($data['status'], array('active','inactive'), true) ? $data['status'] : ($before ? $before->status : 'active');
        $notes = array_key_exists('notes', $data) ? sanitize_textarea_field(is_scalar($data['notes']) ? (string) $data['notes'] : '') : ($before ? $before->notes : '');
        $values = array('name' => $name, 'phone' => $phone, 'role' => $role, 'compensation_type' => $type, 'base_amount' => $amount, 'status' => $status, 'notes' => $notes, 'updated_at' => self::now());
        if ($id) {
            $ok = $wpdb->update(self::table('staff'), $values, array('id' => (int) $id));
            if ($ok === false) { return new WP_Error('wsm_club_save_failed', 'ذخیرهٔ مربی انجام نشد.', array('status' => 500)); }
            $staff_id = (int) $id;
            WSM_Activity_Log::log('update', 'club_staff', $staff_id, $name, array('status' => $before->status), array('status' => $status, 'base_amount' => $amount), 'success');
        } else {
            $values['created_at'] = self::now();
            if ($wpdb->insert(self::table('staff'), $values) === false) { return new WP_Error('wsm_club_save_failed', 'ثبت مربی انجام نشد.', array('status' => 500)); }
            $staff_id = (int) $wpdb->insert_id;
            WSM_Activity_Log::log('create', 'club_staff', $staff_id, $name, '', array('role' => $role, 'base_amount' => $amount), 'success');
        }
        self::invalidate_overview_cache();
        $listed=self::list_staff(array('per_page'=>100));if(!is_wp_error($listed))return $listed['items'];
        // The mutation is durable; keep the historical response shape (an item list) without
        // converting a failed enrichment read into an ambiguous save failure.
        return array(array('id'=>$staff_id,'name'=>$name,'phone'=>$phone,'role'=>$role,'compensation_type'=>$type,'base_amount'=>null,'compensation_hidden'=>true,'status'=>$status,'notes'=>$notes,'response_compact'=>true));
    }

    public static function list_payroll($args = array()) {
        global $wpdb;
        $limit = max(1, min(100, (int) (isset($args['per_page']) ? $args['per_page'] : 50)));
        $sql = 'SELECT p.*,s.name AS staff_name,s.role AS staff_role FROM ' . self::table('payroll') . ' p LEFT JOIN ' . self::table('staff') . ' s ON s.id=p.staff_id ORDER BY p.period_start DESC,p.id DESC LIMIT %d';
        $wpdb->last_error='';$rows = $wpdb->get_results($wpdb->prepare($sql, $limit));
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_payroll_list_lookup_failed','خواندن فهرست فیش‌های حقوق انجام نشد.',array('status'=>500));
        $items = array();
        foreach ((array) $rows as $row) {
            $items[] = array('id' => (int) $row->id, 'staff_id' => (int) $row->staff_id, 'staff_name' => (string) $row->staff_name, 'staff_role' => (string) $row->staff_role, 'period_start' => (string) $row->period_start, 'period_end' => (string) $row->period_end, 'gross' => (string) $row->gross, 'deductions' => (string) $row->deductions, 'net' => (string) $row->net, 'status' => (string) $row->status, 'paid_at' => (string) $row->paid_at, 'note' => (string) $row->note);
        }
        return array('items' => $items);
    }

    public static function create_payroll($data) {
        global $wpdb;
        if (!is_array($data)) { return new WP_Error('wsm_club_payroll_invalid', 'اطلاعات حقوق نامعتبر است.', array('status' => 400)); }
        $staff_id = self::id(isset($data['staff_id']) ? $data['staff_id'] : 0);
        $wpdb->last_error='';$staff = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table('staff') . " WHERE id=%d AND status='active'", $staff_id));
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_payroll_staff_lookup_failed','خواندن پروندهٔ کارمند برای صدور فیش انجام نشد.',array('status'=>500));
        if (!$staff) { return new WP_Error('wsm_club_staff_missing', 'مربی/کارمند فعال پیدا نشد.', array('status' => 404)); }
        $from = isset($data['period_start']) ? (string) $data['period_start'] : '';
        $to = isset($data['period_end']) ? (string) $data['period_end'] : '';
        if (!self::valid_date($from) || !self::valid_date($to) || $from > $to) { return new WP_Error('wsm_club_period_invalid', 'بازهٔ حقوق نامعتبر است.', array('status' => 400)); }
        $formula_requested = array_key_exists('sales_amount', $data) || array_key_exists('commission_rate', $data) || array_key_exists('advance', $data) || array_key_exists('other_deductions', $data);
        if ($formula_requested) {
            $base = self::payroll_amount_data($staff->base_amount, 'حقوق پایه');
            $sales = self::payroll_amount_data(array_key_exists('sales_amount', $data) ? $data['sales_amount'] : '0', 'فروش مشمول پورسانت');
            $advance = self::payroll_amount_data(array_key_exists('advance', $data) ? $data['advance'] : '0', 'مساعده');
            $other_deductions = self::payroll_amount_data(array_key_exists('other_deductions', $data) ? $data['other_deductions'] : '0', 'سایر کسورات');
            $rate = self::payroll_rate_data(array_key_exists('commission_rate', $data) ? $data['commission_rate'] : '0');
            foreach (array($base, $sales, $advance, $other_deductions, $rate) as $value) { if (is_wp_error($value)) { return $value; } }
            $commission_units = self::payroll_round_units(self::payroll_commission_units($sales['units'], $rate['units']));
            $gross_units = self::payroll_round_units($base['units'] + $commission_units);
            $deductions_units = self::payroll_round_units($advance['units'] + $other_deductions['units']);
            if ($gross_units > 1000000000000000000 || $deductions_units > 1000000000000000000) {
                return new WP_Error('wsm_club_amount_invalid', 'مجموع مبالغ فیش از سقف مجاز بیشتر است.', array('status' => 400));
            }
            $gross = self::payroll_units_to_decimal($gross_units);
            $deductions = self::payroll_units_to_decimal($deductions_units);
            $calculation_note = 'payroll-v1 base=' . $base['value'] . '; sales=' . $sales['value'] . '; rate=' . $rate['value'] . '; commission=' . self::payroll_units_to_decimal($commission_units) . '; advance=' . $advance['value'] . '; other=' . $other_deductions['value'];
        } else {
            $gross_data = self::payroll_amount_data(array_key_exists('gross', $data) ? $data['gross'] : $staff->base_amount, 'حقوق ناخالص');
            $deductions_data = self::payroll_amount_data(array_key_exists('deductions', $data) ? $data['deductions'] : '0', 'کسورات');
            if (is_wp_error($gross_data)) { return $gross_data; }
            if (is_wp_error($deductions_data)) { return $deductions_data; }
            $gross_units = $gross_data['units'];
            $deductions_units = $deductions_data['units'];
            $gross = self::payroll_units_to_decimal($gross_units);
            $deductions = self::payroll_units_to_decimal($deductions_units);
            $calculation_note = '';
        }
        if ($deductions_units > $gross_units) { return new WP_Error('wsm_club_payroll_invalid', 'کسورات نمی‌تواند از حقوق ناخالص بیشتر باشد.', array('status' => 400)); }
        $net_units = $gross_units - $deductions_units;
        $net = self::payroll_units_to_decimal($net_units);
        $note = self::text(isset($data['note']) ? $data['note'] : '', $formula_requested ? 160 : 255);
        if ($formula_requested) { $note = self::text($calculation_note . ($note !== '' ? ' | ' . $note : ''), 255); }
        $now = self::now();
        if ($wpdb->insert(self::table('payroll'), array('staff_id' => $staff_id, 'period_start' => $from, 'period_end' => $to, 'gross' => $gross, 'deductions' => $deductions, 'net' => $net, 'status' => 'draft', 'paid_at' => null, 'note' => $note, 'created_by' => get_current_user_id(), 'created_at' => $now, 'updated_at' => $now)) === false) {
            return new WP_Error('wsm_club_save_failed', 'ثبت فیش حقوق انجام نشد.', array('status' => 500));
        }
        $id = (int) $wpdb->insert_id;
        WSM_Activity_Log::log('create', 'club_payroll', $id, $staff->name, '', array('period_start' => $from, 'period_end' => $to, 'net' => $net), 'success');
        self::invalidate_overview_cache();
        $listed=self::list_payroll(array('per_page'=>100));$items=is_array($listed)&&isset($listed['items'])&&is_array($listed['items'])?$listed['items']:array();
        foreach($items as $item){if((int)$item['id']===$id)return $item;}
        // The insert is already durable; never invite a duplicate payroll row because a
        // response-enrichment read failed or the new row fell outside the first page.
        return array('id'=>$id,'staff_id'=>$staff_id,'staff_name'=>(string)$staff->name,'period_start'=>$from,'period_end'=>$to,'gross'=>$gross,'deductions'=>$deductions,'net'=>$net,'status'=>'draft','paid_at'=>null,'note'=>$note,'response_compact'=>true);
    }

    public static function mark_payroll_paid($id, $data = array()) {
        global $wpdb;
        $data = is_array($data) ? $data : array();
        $approved = WSM_Club_Operations::verify_finance_manager($data, 'payroll_paid');
        if (is_wp_error($approved)) { return $approved; }
        if (!rest_sanitize_boolean($data['payment_confirmed'] ?? false)) { return new WP_Error('wsm_club_payroll_payment_unconfirmed', 'پیش از ثبت فیش به‌عنوان پرداخت‌شده، انتقال واقعی حقوق را تأیید کنید.', array('status' => 400)); }
        $account_id = absint(isset($data['account_id']) ? $data['account_id'] : 0);
        if (!$account_id) { return new WP_Error('wsm_club_payroll_account_required', 'حساب نقدی یا بانکی برای پرداخت حقوق انتخاب شود.', array('status' => 400)); }
        $wpdb->last_error='';$account_type = $wpdb->get_var($wpdb->prepare('SELECT account_type FROM ' . WSM_Club_Operations::table('financial_accounts') . ' WHERE id=%d AND is_active=1', $account_id));
        if(!empty($wpdb->last_error))return new WP_Error('wsm_club_payroll_account_lookup_failed','خواندن حساب پرداخت حقوق انجام نشد.',array('status'=>500));
        if (!in_array((string) $account_type, array('bank', 'cash'), true)) { return new WP_Error('wsm_club_payroll_account_invalid', 'برای پرداخت حقوق فقط حساب نقدی یا بانکی فعال مجاز است.', array('status' => 400)); }
        $payment_method = $account_type === 'bank' ? 'bank_transfer' : 'cash';
        if ($wpdb->query('START TRANSACTION') === false) { return new WP_Error('wsm_club_payroll_transaction', 'آغاز ثبت پرداخت حقوق انجام نشد.', array('status' => 500)); }
        $wpdb->last_error='';$row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table('payroll') . ' WHERE id=%d FOR UPDATE', (int) $id));
        if(!empty($wpdb->last_error)){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_payroll_lookup_failed','قفل‌کردن فیش حقوق برای پرداخت انجام نشد.',array('status'=>500));}
        if (!$row) { $wpdb->query('ROLLBACK'); return new WP_Error('wsm_club_payroll_missing', 'فیش حقوق پیدا نشد.', array('status' => 404)); }
        if($row->status==='paid'){if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_payroll_replay_commit_failed','تأیید نهایی بازپخش پرداخت حقوق انجام نشد.',array('status'=>500));}return array('id'=>(int)$row->id,'status'=>'paid','paid_at'=>$row->paid_at,'idempotent_replay'=>true);}
        $staff_row = self::fetch_staff((int) $row->staff_id);
        $now = self::now();
        $net = (string) $row->net;
        $ledger = WSM_Club_Operations::add_finance('payroll', $net, 'پرداخت حقوق ' . ($staff_row ? $staff_row->name : 'کارمند'), array('account_id' => $account_id, 'category' => 'حقوق', 'occurred_at' => $now, 'description' => $row->note, 'method' => $payment_method, 'source' => 'payroll', 'transaction_type' => 'expense', 'account_delta' => '-' . ltrim($net, '+'), 'reference_id' => 'payroll:' . (int) $id));
        if (is_wp_error($ledger)) { $wpdb->query('ROLLBACK'); return $ledger; }
        $updated = $wpdb->update(self::table('payroll'), array('status' => 'paid', 'paid_at' => $now, 'updated_at' => $now), array('id' => (int) $id, 'status' => 'draft'));
        if ($updated !== 1) { $wpdb->query('ROLLBACK'); return new WP_Error('wsm_club_save_failed', 'ثبت وضعیت پرداخت حقوق انجام نشد؛ تغییر مالی بازگردانده شد.', array('status' => 500)); }
        if($wpdb->query('COMMIT')===false){$wpdb->query('ROLLBACK');return new WP_Error('wsm_club_payroll_commit_failed','ثبت نهایی پرداخت حقوق تأیید نشد.',array('status'=>500));}
        WSM_Activity_Log::log('update', 'club_payroll', (int) $id, 'فیش حقوق #' . (int) $id, array('status' => $row->status, 'net' => $net), array('status' => 'paid', 'paid_at' => $now, 'account_id' => $account_id, 'ledger_entry_id' => (int) $ledger, 'approved_by' => $approved['user_id']), 'success');
        self::invalidate_overview_cache();
        $listed=self::list_payroll(array('per_page'=>100));$items=is_array($listed)&&isset($listed['items'])&&is_array($listed['items'])?$listed['items']:array();
        foreach ($items as $item) { if ((int) $item['id'] === (int) $id) { return $item; } }
        return array('id' => (int) $id, 'status' => 'paid', 'paid_at' => $now, 'ledger_entry_id' => (int) $ledger,'response_refresh_deferred'=>true);
    }

    public static function daily_tasks() {
        global $wpdb;
        if (class_exists('WSM_Club_Operations')) { WSM_Club_Operations::daily_tasks(); }
        $club_settings = class_exists('WSM_Club_Operations') ? WSM_Club_Operations::settings() : array('sms_events'=>array(),'debt_reminder_after_days'=>0,'sms_expiry_days_before'=>3);
        $today = self::today();
        $now = self::now();
        $membership_table = self::table('memberships');
        $membership_table_sql = '`' . str_replace('`', '``', $membership_table) . '`';
        $members_table_sql = '`' . str_replace('`', '``', self::table('members')) . '`';
        $phonebook_table_sql = '`' . str_replace('`', '``', self::table('phonebook')) . '`';
        $payments_table_sql = '`' . str_replace('`', '``', self::table('payments')) . '`';

        // Process state transitions in bounded batches so each event is emitted exactly once.
        $expired_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,member_id,plan_name,start_date,end_date,status FROM {$membership_table_sql} WHERE status IN (%s,%s) AND end_date < %s ORDER BY end_date ASC,id ASC LIMIT %d",
            array('active','scheduled',$today,250)
        ));
        foreach ((array)$expired_rows as $row) {
            $changed = $wpdb->update($membership_table, array('status'=>'expired','updated_at'=>$now), array('id'=>(int)$row->id,'status'=>(string)$row->status));
            if ($changed !== false && $changed > 0 && class_exists('WSM_Club_Operations')) {
                $member = self::fetch_member((int)$row->member_id);
                if ($member) { WSM_Club_Operations::trigger_sms_event('membership_expired',$member,array('plan_name'=>(string)$row->plan_name,'start_date'=>(string)$row->start_date,'end_date'=>(string)$row->end_date,'membership_id'=>(int)$row->id)); }
            }
        }

        $activating_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id,member_id,plan_name,start_date,end_date FROM {$membership_table_sql} WHERE status=%s AND start_date <= %s AND end_date >= %s ORDER BY start_date ASC,id ASC LIMIT %d",
            array('scheduled',$today,$today,250)
        ));
        foreach ((array)$activating_rows as $row) {
            $previous = $wpdb->get_row($wpdb->prepare(
                "SELECT plan_name,end_date FROM {$membership_table_sql} WHERE member_id=%d AND id<>%d AND start_date <= %s ORDER BY start_date DESC,id DESC LIMIT %d",
                array((int)$row->member_id,(int)$row->id,(string)$row->start_date,1)
            ));
            $changed = $wpdb->update($membership_table, array('status'=>'active','updated_at'=>$now), array('id'=>(int)$row->id,'status'=>'scheduled'));
            if ($changed !== false && $changed > 0 && class_exists('WSM_Club_Operations')) {
                $member = self::fetch_member((int)$row->member_id);
                if ($member) {
                    $previous_contiguous = $previous && (string)$previous->end_date >= (new DateTimeImmutable((string)$row->start_date, wp_timezone()))->modify('-1 day')->format('Y-m-d');
                    $level_changed = $previous_contiguous && (string)$previous->plan_name !== (string)$row->plan_name;
                    $event_key = $level_changed ? 'membership_level_change' : 'membership_activation';
                    WSM_Club_Operations::trigger_sms_event($event_key,$member,array(
                        'plan_name'=>(string)$row->plan_name,
                        'old_plan_name'=>$level_changed?(string)$previous->plan_name:'',
                        'start_date'=>(string)$row->start_date,
                        'end_date'=>(string)$row->end_date,
                        'membership_id'=>(int)$row->id,
                    ));
                }
            }
        }

        if (!class_exists('WSM_SMS') || !WSM_SMS::is_active()) { return; }
        $reminder_days = isset($club_settings['sms_expiry_days_before']) ? max(1,min(365,(int)$club_settings['sms_expiry_days_before'])) : 3;
        $until = (new DateTimeImmutable($today, wp_timezone()))->modify('+' . $reminder_days . ' days')->format('Y-m-d');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.*,u.first_name,u.last_name,u.card_number,u.phone,u.sms_consent,u.member_code FROM {$membership_table_sql} AS m INNER JOIN {$members_table_sql} AS u ON u.id=m.member_id WHERE m.status IN (%s,%s) AND m.start_date<=%s AND u.status=%s AND u.sms_consent=%d AND (u.phone<>%s OR EXISTS (SELECT 1 FROM {$phonebook_table_sql} AS pb WHERE pb.member_id=u.id AND pb.phone<>%s AND pb.sms_consent=%d)) AND ((m.end_date >= %s AND m.end_date <= %s AND m.expiry_reminder_sent=%d) OR (m.debt_reminder_sent=%d AND m.price > COALESCE((SELECT SUM(p.amount) FROM {$payments_table_sql} AS p WHERE p.membership_id=m.id AND p.status=%s),0))) ORDER BY m.id ASC LIMIT %d",
            array('active','scheduled',$today,'active',1,'','',1,$today,$until,0,0,'paid',200)
        ));
        foreach ((array)$rows as $row) {
            $member = self::fetch_member((int)$row->member_id);
            if (!$member) { continue; }
            $balance = self::membership_balance((int)$row->id);
            if ($balance > 0.000001 && !(int)$row->debt_reminder_sent && !empty($club_settings['sms_events']['payment_reminder'])) {
                $age = isset($row->created_at) ? (int)floor((current_time('timestamp') - strtotime($row->created_at)) / DAY_IN_SECONDS) : 0;
                if ($age >= (int)$club_settings['debt_reminder_after_days']) {
                    $sent = WSM_Club_Operations::trigger_sms_event('payment_reminder',$member,array('balance'=>$balance,'plan_name'=>(string)$row->plan_name,'end_date'=>(string)$row->end_date,'membership_id'=>(int)$row->id));
                    if (!empty($sent['ok'])) { $wpdb->update($membership_table,array('debt_reminder_sent'=>1,'updated_at'=>$now),array('id'=>(int)$row->id)); }
                }
            }
            if (!empty($club_settings['sms_events']['membership_expiry_reminder']) && $row->end_date >= $today && $row->end_date <= $until && !(int)$row->expiry_reminder_sent) {
                $days_left = max(0,(int)floor((strtotime((string)$row->end_date)-strtotime($today))/DAY_IN_SECONDS));
                $sent = WSM_Club_Operations::trigger_sms_event('membership_expiry_reminder',$member,array('plan_name'=>(string)$row->plan_name,'end_date'=>(string)$row->end_date,'days'=>$days_left,'balance'=>$balance,'membership_id'=>(int)$row->id));
                if (!empty($sent['ok'])) { $wpdb->update($membership_table,array('expiry_reminder_sent'=>1,'updated_at'=>$now),array('id'=>(int)$row->id)); }
            }
        }
    }
}
