<?php
/**
 * لاگ فعالیت: هر عملیات با مقدار «قبل → بعد»، IP، دستگاه و نتیجه
 */

if (!defined('ABSPATH')) {
    exit;
}

class WSM_Activity_Log {

    const ACTIONS = array('create', 'update', 'delete', 'auth', 'device', 'refund', 'status', 'copy', 'sale', 'invoice');

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'wsm_activity_log';
    }

    private static function encode($value) {
        if ($value === '' || $value === null) {
            return '';
        }
        $json = wp_json_encode($value, JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            return '';
        }
        if (strlen($json) > 5000) {
            $json = substr($json, 0, 5000) . '…';
        }
        return $json;
    }

    /** Redact nested current and legacy audit payloads before storage or display. */
    private static function redact_payload($value) {
        $fragments = array('password','passwd','passhash','pwd','token','apikey','secret','signingkey','privatekey','accesskey','authorization','cookie','otp','verificationcode','phone','mobile','telephone','email','address','cardnumber','nationalid','nationalcode','ssn','birthdate','postalcode');
        $walk = null;
        $walk = function ($data) use (&$walk, $fragments) {
            if (is_object($data)) { $data = get_object_vars($data); }
            if (!is_array($data)) { return $data; }
            foreach ($data as $key => $item) {
                $normalized = is_string($key) ? strtolower((string) preg_replace('/[^a-z0-9]/i', '', $key)) : '';
                $sensitive = false;
                foreach ($fragments as $fragment) { if ($normalized !== '' && strpos($normalized, $fragment) !== false) { $sensitive = true; break; } }
                $data[$key] = $sensitive ? '***' : $walk($item);
            }
            return $data;
        };
        return $walk($value);
    }

    /**
     * ثبت یک رکورد لاگ
     * @param int|null $device_id اگر null باشد، دستگاهِ درخواست جاری استفاده می‌شود
     */
    public static function log($action_type, $entity_type, $entity_id, $entity_name, $before, $after, $result = 'success', $device_id = null, $user_id_override = null) {
        global $wpdb;
        $encode_payload = function ($value) {
            if ($value === '' || $value === null) { return ''; }
            $value = self::redact_payload($value);
            $json = wp_json_encode($value, JSON_UNESCAPED_UNICODE);
            if (!is_string($json)) { return ''; }
            if (strlen($json) > 4000) {
                $top_keys = array();
                if (is_array($value)) {
                    foreach (array_slice(array_keys($value), 0, 25) as $key) { $top_keys[] = substr((string) $key, 0, 64); }
                }
                $json = wp_json_encode(array('_truncated' => true, 'original_size' => strlen($json), 'top_keys' => $top_keys), JSON_UNESCAPED_UNICODE);
                if (!is_string($json)) { return '{"_truncated":true,"original_size":0,"top_keys":[]}'; }
            }
            return $json;
        };
        if ($device_id === null) {
            $device_id = WSM_Permissions::current_device_id();
        }
        $device = $device_id ? WSM_Devices::find((int) $device_id) : null;
        $actor_device = WSM_Permissions::current_device();
        $current_user_id = (int) get_current_user_id();
        $actor_user_id = $actor_device ? (int) $actor_device->user_id : ($current_user_id > 0 ? $current_user_id : ($device ? (int) $device->user_id : 0));
        if ($user_id_override !== null) { $actor_user_id = max(0, (int) $user_id_override); }

        $wpdb->insert(self::table(), array(
            'device_id'   => (int) $device_id,
            'user_id'     => $actor_user_id,
            'action_type' => substr((string) $action_type, 0, 20),
            'entity_type' => substr((string) $entity_type, 0, 30),
            'entity_id'   => (int) $entity_id,
            'entity_name' => WSM_Util::clean_text($entity_name, 255),
            'before_data' => $encode_payload($before),
            'after_data'  => $encode_payload($after),
            'result'      => $result === 'failed' ? 'failed' : 'success',
            'ip_address'  => WSM_Util::client_ip(),
            'created_at'  => WSM_Util::now(),
        ));
    }

    /** Build one prepared WHERE clause shared by pages and exact filtered totals. */
    private static function build_where($args) {
        global $wpdb;
        $where = array('1=1');
        $params = array();
        foreach (array('user_id' => 'user_id', 'device_id' => 'device_id', 'entity_id' => 'entity_id') as $key => $column) {
            if (isset($args[$key]) && (int) $args[$key] > 0) { $where[] = 'l.' . $column . ' = %d'; $params[] = (int) $args[$key]; }
        }
        $filter_lengths = array('action' => 20, 'result' => 10, 'entity_type' => 30);
        foreach (array('action' => 'action_type', 'result' => 'result', 'entity_type' => 'entity_type') as $key => $column) {
            if (isset($args[$key]) && is_scalar($args[$key]) && (string) $args[$key] !== '') { $where[] = 'l.' . $column . ' = %s'; $params[] = substr((string) $args[$key], 0, $filter_lengths[$key]); }
        }
        foreach (array('date_from' => '>=', 'date_to' => '<=') as $key => $operator) {
            if (isset($args[$key]) && self::valid_date($args[$key])) {
                $where[] = 'l.created_at ' . $operator . ' %s';
                $params[] = (string) $args[$key] . ($key === 'date_from' ? ' 00:00:00' : ' 23:59:59');
            }
        }
        if (isset($args['ip']) && is_scalar($args['ip']) && trim((string) $args['ip']) !== '') {
            $like = '%' . $wpdb->esc_like(substr(trim((string) $args['ip']), 0, 64)) . '%';
            $where[] = 'l.ip_address LIKE %s'; $params[] = $like;
        }
        if (isset($args['search']) && is_scalar($args['search']) && trim((string) $args['search']) !== '') {
            $like = '%' . $wpdb->esc_like(substr(trim((string) $args['search']), 0, 120)) . '%';
            $where[] = '(l.entity_name LIKE %s OR l.entity_type LIKE %s OR l.action_type LIKE %s OR l.ip_address LIKE %s)';
            array_push($params, $like, $like, $like, $like);
        }
        return array($where, $params);
    }

    /** Filtered activity page; limit and offset are bounded and all values are prepared. */
    public static function query($args = array()) {
        global $wpdb;
        list($where, $params) = self::build_where(is_array($args) ? $args : array());
        $limit = isset($args['limit']) ? max(1, min(1000, (int) $args['limit'])) : 100;
        $offset = isset($args['offset']) ? max(0, min(500000, (int) $args['offset'])) : 0;
        $params[] = $limit; $params[] = $offset;
        $activity_table = '`' . str_replace('`', '``', self::table()) . '`';
        $devices_table = '`' . str_replace('`', '``', $wpdb->prefix . 'wsm_devices') . '`';
        $users_table = '`' . str_replace('`', '``', $wpdb->users) . '`';
        $sql = "SELECT l.*, d.device_name, d.platform, u.display_name AS actor_name, u.user_login AS actor_login FROM {$activity_table} AS l LEFT JOIN {$devices_table} AS d ON d.id = l.device_id LEFT JOIN {$users_table} AS u ON u.ID = l.user_id WHERE " . implode(' AND ', $where) . ' ORDER BY l.id DESC LIMIT %d OFFSET %d';
        $rows = (array) $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        foreach ($rows as &$row) {
            foreach (array('before_data', 'after_data') as $payload_key) {
                if (!isset($row[$payload_key]) || !is_string($row[$payload_key]) || $row[$payload_key] === '') { continue; }
                $decoded = json_decode($row[$payload_key], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $safe = wp_json_encode(self::redact_payload($decoded), JSON_UNESCAPED_UNICODE);
                    if (is_string($safe)) { $row[$payload_key] = $safe; }
                }
            }
            $row['created_at_fa'] = wsm_fa_date($row['created_at']);
        }
        return $rows;
    }

    /** Exact count for the same filters used by query(), for stable server-side pagination. */
    public static function count_filtered($args = array()) {
        global $wpdb;
        list($where, $params) = self::build_where(is_array($args) ? $args : array());
        $table = '`' . str_replace('`', '``', self::table()) . '`';
        $sql = 'SELECT COUNT(*) FROM ' . $table . ' AS l WHERE ' . implode(' AND ', $where);
        $prepared = $params ? $wpdb->prepare($sql, $params) : $sql;
        return (int) $wpdb->get_var($prepared);
    }

    private static function valid_date($value) {
        if (!is_scalar($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) {
            return false;
        }
        $parts = array_map('intval', explode('-', (string) $value));
        return count($parts) === 3 && checkdate($parts[1], $parts[2], $parts[0]);
    }

    public static function count() {
        global $wpdb;
        $table_sql = '`' . str_replace('`', '``', self::table()) . '`';
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_sql} WHERE 1=%d", 1));
    }

    /**
     * حذف رکوردهای قدیمی‌تر از مدت نگهداری
     */
    public static function cleanup() {
        global $wpdb;
        $settings = WSM_Util::settings();
        $days     = max(7, (int) $settings['log_retention_days']);
        $before   = WSM_Util::mysql_from_legacy_timestamp(current_time('timestamp') - $days * DAY_IN_SECONDS);
        $table_sql = '`' . str_replace('`', '``', self::table()) . '`';
        $wpdb->query($wpdb->prepare("DELETE FROM {$table_sql} WHERE created_at < %s", $before));
    }

    /**
     * خروجی CSV (با BOM برای اکسل فارسی)
     */
    /** Prevent spreadsheet formula execution when log content is opened from CSV. */
    public static function csv_safe_cell($value) {
        $value = (string) $value;
        if (preg_match('/^[\x00-\x20]*[=+\-@]/', $value)) {
            return "'" . $value;
        }
        return $value;
    }

    public static function export_csv($args = array()) {
        $args['limit'] = 1000;
        $rows = self::query($args);
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="wsm-activity-' . gmdate('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array('زمان', 'دستگاه', 'پلتفرم', 'عملیات', 'نوع', 'شناسه', 'نام', 'قبل', 'بعد', 'نتیجه', 'IP'));
        foreach ($rows as $r) {
            $cells = array(
                $r['created_at'], $r['device_name'], $r['platform'], $r['action_type'], $r['entity_type'],
                $r['entity_id'], $r['entity_name'], $r['before_data'], $r['after_data'], $r['result'], $r['ip_address'],
            );
            fputcsv($out, array_map(array(__CLASS__, 'csv_safe_cell'), $cells));
        }
        fclose($out);
    }
}

