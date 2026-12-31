<?php
define('ABSPATH', '/tmp/');
define('DAY_IN_SECONDS', 86400);
define('ARRAY_A', 'ARRAY_A');
define('OBJECT', 'OBJECT');
$GLOBALS['fake_now'] = date('Y-m-d H:i:s');
$GLOBALS['fake_today'] = date('Y-m-d');
$GLOBALS['fake_admin'] = true;
$GLOBALS['fake_uid'] = 5;
$GLOBALS['fake_options'] = array('wsm_ai_db_version' => '1.0.0');
$GLOBALS['blogname_update_count'] = 0;
$GLOBALS['remote_calls'] = array();
$GLOBALS['transients'] = array();

function wp_timezone(){ return new DateTimeZone('Asia/Tehran'); }
function current_time($type='mysql'){
    if ($type === 'timestamp') { return strtotime($GLOBALS['fake_now']); }
    if ($type === 'Y-m-d') { return $GLOBALS['fake_today']; }
    if ($type === 'Y-m') { return substr($GLOBALS['fake_now'], 0, 7); }
    return $GLOBALS['fake_now'];
}
function absint($v){ return abs((int)$v); }
function is_wp_error($v){ return $v instanceof WP_Error; }
function get_option($k, $d=false){ return array_key_exists($k, $GLOBALS['fake_options']) ? $GLOBALS['fake_options'][$k] : $d; }
function update_option($k, $v, $a=null){
    if ($k === 'blogname') { $GLOBALS['blogname_update_count']++; }
    $GLOBALS['fake_options'][$k] = $v;
    return true;
}
function get_current_user_id(){ return (int)$GLOBALS['fake_uid']; }
function current_user_can($c){ return $c === 'manage_options' ? (bool)$GLOBALS['fake_admin'] : true; }
function user_can($uid, $cap){ return $cap === 'manage_options' ? (bool)$GLOBALS['fake_admin'] : false; }
function sanitize_text_field($v){ return trim(strip_tags((string)$v)); }
function sanitize_textarea_field($v){ return trim(strip_tags((string)$v)); }
function sanitize_key($v){ return preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$v)); }
function esc_url_raw($v){ return trim((string)$v); }
function wp_generate_uuid4(){ return 'uuid-'.mt_rand(100000, 999999); }
function wp_json_encode($v, $flags=0){ return json_encode($v, ($flags ? $flags : 0) | JSON_UNESCAPED_UNICODE); }
function get_userdata($id){
    $u = new stdClass(); $u->ID=(int)$id; $u->display_name='کاربر '.$id; $u->user_login='user'.$id;
    $u->roles = !empty($GLOBALS['fake_admin']) && (int)$id === (int)$GLOBALS['fake_uid'] ? array('administrator') : array('editor');
    $u->allcaps = array('manage_options' => !empty($GLOBALS['fake_admin']) && (int)$id === (int)$GLOBALS['fake_uid']);
    return $u;
}
function get_users($args=array()){ $out=array(); foreach(array(5,7,8) as $id){ $out[]=get_userdata($id); } return $out; }
function trailingslashit($s){ return rtrim($s,'/\\').'/'; }
function wp_unslash($v){ return $v; }
function rest_sanitize_boolean($v){ return (bool)$v; }
function wp_salt($type='auth'){ return 'test-salt'; }
function get_bloginfo($show=''){ return 'WP Store Manager'; }
function home_url($path=''){ return 'https://example.test'.$path; }
function wp_get_theme(){ $o=new stdClass(); $o->Name='Theme'; $o->Version='1.0'; return $o; }
function wp_remote_post($url, $args=array()){
    $GLOBALS['remote_calls'][] = $url;
    if (strpos($url, 'api.openai.com') !== false) {
        return new WP_Error('wsm_ai_provider_http', 'Provider HTTP 401: unauthorized', array('status' => 401));
    }
    $body = json_encode(array('choices' => array(array('message' => array('content' => 'fallback ok', 'tool_calls' => array()), 'finish_reason' => 'stop'))), JSON_UNESCAPED_UNICODE);
    return array('code' => 200, 'body' => $body, 'headers' => array());
}
function wp_remote_retrieve_response_code($r){ return is_array($r) ? (int)($r['code'] ?? 0) : 0; }
function wp_remote_retrieve_body($r){ return is_array($r) ? (string)($r['body'] ?? '') : ''; }
function wp_remote_retrieve_headers($r){ return is_array($r) ? ($r['headers'] ?? array()) : array(); }
function get_transient($k){ return array_key_exists($k, $GLOBALS['transients']) ? $GLOBALS['transients'][$k] : false; }
function set_transient($k, $v, $ttl=0){ $GLOBALS['transients'][$k] = $v; return true; }

class WP_Error {
    private $c; private $m; private $d;
    public function __construct($c='', $m='', $d=array()){ $this->c=$c; $this->m=$m; $this->d=is_array($d)?$d:array(); }
    public function get_error_code(){ return $this->c; }
    public function get_error_message(){ return $this->m; }
    public function get_error_data(){ return $this->d; }
}
class WP_REST_Request {
    private $params=array(); private $body=null; private $method='GET'; private $route='';
    public function __construct($method='GET', $route=''){ $this->method=$method; $this->route=$route; }
    public function set_query_params($p){ $this->params=$p; }
    public function set_body($b){ $this->body=$b; }
    public function set_header($k,$v){}
    public function get_json_params(){ return is_string($this->body) ? json_decode($this->body, true) : (is_array($this->body) ? $this->body : array()); }
    public function get_body_params(){ return $this->get_json_params(); }
    public function get_param($k){ $b=$this->get_json_params(); return array_key_exists($k,$b)?$b[$k]:(array_key_exists($k,$this->params)?$this->params[$k]:null); }
    public function get_method(){ return $this->method; }
    public function get_route(){ return $this->route; }
}
class FakeRequest {
    private $body; private $params;
    public function __construct($body=array(), $params=array()){ $this->body=$body; $this->params=$params; }
    public function get_json_params(){ return $this->body; }
    public function get_body_params(){ return $this->body; }
    public function get_param($k){ return array_key_exists($k,$this->params) ? $this->params[$k] : (array_key_exists($k,$this->body) ? $this->body[$k] : null); }
    public function get_method(){ return 'POST'; }
}

class FakeWpdb {
    public $prefix='wp_';
    public $last_error='';
    public $insert_id=0;
    public $store=array();
    public $next=array();
    public function __construct(){
        foreach (array('wsm_ai_audit','wsm_ai_access','wsm_ai_confirm','wsm_ai_history','wsm_ai_snippets') as $short) {
            $this->store[$this->prefix.$short] = array();
            $this->next[$this->prefix.$short] = 1;
        }
    }
    public function get_charset_collate(){ return ''; }
    public function esc_like($s){ return $s; }
    public function prepare($sql, ...$args){
        if (count($args)===1 && is_array($args[0])) $args=$args[0];
        $i=0;
        return preg_replace_callback('/%[sdf]/', function($m) use (&$i,$args){
            $v = $args[$i++] ?? '';
            if ($m[0]==='%d') return (string)(int)$v;
            if ($m[0]==='%f') return (string)(float)$v;
            return "'".str_replace("'", "''", (string)$v)."'";
        }, $sql);
    }
    private function tableFromSql($sql, $keyword='FROM'){
        if (preg_match('/'.$keyword.'\s+([a-zA-Z0-9_]+)/', $sql, $m)) { return $m[1]; }
        if (preg_match('/INTO\s+([a-zA-Z0-9_]+)/', $sql, $m)) { return $m[1]; }
        if (preg_match('/UPDATE\s+([a-zA-Z0-9_]+)/', $sql, $m)) { return $m[1]; }
        if (preg_match('/DELETE FROM\s+([a-zA-Z0-9_]+)/', $sql, $m)) { return $m[1]; }
        return '';
    }
    public function get_var($sql){
        if (stripos($sql, 'SHOW TABLES LIKE') === 0) {
            if (preg_match("/LIKE '([^']+)'/", $sql, $m)) { return $m[1]; }
            return null;
        }
        $table = $this->tableFromSql($sql);
        // access exists check
        if (stripos($sql, 'SELECT user_id FROM') === 0 && strpos($table, 'access') !== false) {
            if (preg_match('/user_id=(\d+)/', $sql, $m)) {
                foreach ($this->store[$table] as $row) {
                    if ((string)($row['user_id'] ?? '') === $m[1]) { return $m[1]; }
                }
            }
            return null;
        }
        // audit idempotency
        if (stripos($sql, 'SELECT id FROM') === 0 && strpos($table, 'audit') !== false && strpos($sql, 'idempotency_key') !== false) {
            if (preg_match("/idempotency_key='([^']*)'/", $sql, $m)) {
                foreach ($this->store[$table] as $row) {
                    if (($row['idempotency_key'] ?? '') === $m[1] && ($row['result'] ?? '') === 'success') {
                        return (string)($row['id'] ?? 1);
                    }
                }
            }
            return null;
        }
        if (stripos($sql, 'SELECT staff_id') === 0) { return null; }
        return null;
    }
    public function get_row($sql, $output=OBJECT){
        $table = $this->tableFromSql($sql);
        if (strpos($table, 'access') !== false) {
            if (preg_match('/user_id=(\d+)/', $sql, $m)) {
                foreach ($this->store[$table] as $row) {
                    if ((string)($row['user_id'] ?? '') === $m[1]) { return $output === ARRAY_A ? $row : (object)$row; }
                }
            }
        }
        if (strpos($table, 'confirm') !== false) {
            if (preg_match("/token='([^']*)'/", $sql, $m)) {
                foreach ($this->store[$table] as $row) {
                    if (($row['token'] ?? '') === $m[1]) { return $output === ARRAY_A ? $row : (object)$row; }
                }
            }
        }
        return null;
    }
    public function get_results($sql, $output=OBJECT){
        $table = $this->tableFromSql($sql);
        $rows = isset($this->store[$table]) ? $this->store[$table] : array();
        // filter user_id
        if (strpos($table, 'audit') !== false) {
            // order desc by id, limit
            $limit = 100;
            if (preg_match('/LIMIT\s+(\d+)/', $sql, $m)) { $limit = (int)$m[1]; }
            $out = array_values($rows);
            usort($out, function($a,$b){ return ((int)($b['id'] ?? 0)) - ((int)($a['id'] ?? 0)); });
            $out = array_slice($out, 0, $limit);
            return $output === ARRAY_A ? $out : array_map(function($r){ return (object)$r; }, $out);
        }
        if (strpos($table, 'history') !== false) {
            $userId = null; $conv = null; $limit = 50;
            if (preg_match('/user_id=(\d+)/', $sql, $m)) { $userId = $m[1]; }
            if (preg_match("/conversation_id='([^']*)'/", $sql, $m)) { $conv = $m[1]; }
            if (preg_match('/LIMIT\s+(\d+)/', $sql, $m)) { $limit = (int)$m[1]; }
            $out = array();
            foreach ($rows as $row) {
                if ($userId !== null && (string)($row['user_id'] ?? '') !== $userId) { continue; }
                if ($conv !== null && (string)($row['conversation_id'] ?? '') !== $conv) { continue; }
                $out[] = $row;
            }
            // order desc by id then slice
            usort($out, function($a,$b){ return ((int)($b['id'] ?? 0)) - ((int)($a['id'] ?? 0)); });
            $out = array_slice($out, 0, $limit);
            // For load_prior we need ASC; but caller reverses? We return desc and caller? Our history_load_prior expects rows desc then reverses. Good.
            return $output === ARRAY_A ? $out : array_map(function($r){ return (object)$r; }, $out);
        }
        if (strpos($table, 'access') !== false && stripos($sql, 'SELECT') === 0 && strpos($sql, 'user_id') === false) {
            return $output === ARRAY_A ? array_values($rows) : array_map(function($r){ return (object)$r; }, $rows);
        }
        return $output === ARRAY_A ? array_values($rows) : array_map(function($r){ return (object)$r; }, $rows);
    }
    public function insert($table, $data){
        if (!isset($this->store[$table])) { $this->store[$table]=array(); $this->next[$table]=1; }
        $data = is_array($data) ? $data : array();
        if (preg_match('/_(audit|confirm|history|snippets)$/', $table) && !isset($data['id'])) {
            $data['id'] = $this->next[$table]++;
        }
        if (isset($data['id'])) { $this->insert_id = (int)$data['id']; }
        else { $this->insert_id = 0; }
        $this->store[$table][] = $data;
        return 1;
    }
    public function update($table, $data, $where){
        if (!isset($this->store[$table])) { return 0; }
        $n=0;
        foreach ($this->store[$table] as $i => $row) {
            $match=true;
            foreach ($where as $k=>$v) {
                if ((string)($row[$k] ?? '') !== (string)$v) { $match=false; break; }
            }
            if ($match) { $this->store[$table][$i] = array_merge($row, $data); $n++; }
        }
        return $n;
    }
    public function delete($table, $where, $formats=null){
        if (!isset($this->store[$table])) { return 0; }
        $n=0;
        foreach ($this->store[$table] as $i => $row) {
            $match=true;
            foreach ($where as $k=>$v) {
                if ((string)($row[$k] ?? '') !== (string)$v) { $match=false; break; }
            }
            if ($match) { unset($this->store[$table][$i]); $n++; }
        }
        $this->store[$table] = array_values($this->store[$table]);
        return $n;
    }
    public function query($sql){ return 0; }
}

$GLOBALS['wpdb'] = new FakeWpdb();

// Mock permission class used by AI assistant.
class WSM_Permissions {
    public static $device = null;
    public static function current_device(){ return self::$device; }
    public static function has_current_permission($p){ return false; }
    public static function user_permissions($uid){ return array(); }
    public static function is_wordpress_admin_user($uid){ return false; }
    public static function current_device_id(){ return 0; }
}

require '/workspace/chats/4231df14f9d7d9ab76871e54/source68/wp-store-manager/includes/class-crypto.php';
require '/workspace/chats/4231df14f9d7d9ab76871e54/source68/wp-store-manager/includes/class-ai-assistant.php';
require '/workspace/chats/4231df14f9d7d9ab76871e54/source68/wp-store-manager/includes/class-ai-tools.php';
require '/workspace/chats/4231df14f9d7d9ab76871e54/source68/wp-store-manager/includes/class-ai-wp-tools.php';

$fails=0; $passes=0;
function ok($cond, $label, $extra=''){ global $fails,$passes; if($cond){ $passes++; echo "ok - $label\n"; } else { $fails++; echo "FAIL - $label $extra\n"; } }
function req($body=array(), $params=array()){ return new FakeRequest($body, $params); }
function errcode($r){ return is_wp_error($r) ? $r->get_error_code() : ''; }

// 1. schema
ok(WSM_AI_Assistant::ensure() === true, 'schema ensured');
ok(isset($GLOBALS['wpdb']->store['wp_wsm_ai_audit']), 'audit table exists');
ok(isset($GLOBALS['wpdb']->store['wp_wsm_ai_access']), 'access table exists');

// 2. permissions
$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
ok(WSM_AI_Assistant::user_allowed(5) === true, 'admin allowed');
ok(WSM_AI_Assistant::user_can_tool(5, 'wp.option.update') === true, 'admin can mutating tool');

$GLOBALS['fake_admin'] = false; $GLOBALS['fake_uid'] = 7;
ok(WSM_AI_Assistant::user_allowed(7) === false, 'non-admin without access denied');

$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
WSM_AI_Assistant::save_access(7, true, true, array(), 5);
$GLOBALS['fake_admin'] = false; $GLOBALS['fake_uid'] = 7;
ok(WSM_AI_Assistant::user_allowed(7) === true, 'enabled access allows user');
ok(WSM_AI_Assistant::user_can_tool(7, 'assistant.tools') === true, 'allowed read tool');
ok(WSM_AI_Assistant::user_can_tool(7, 'wp.option.update') === false, 'admin-only tool denied for non-admin');

$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
WSM_AI_Assistant::save_access(7, false, false, array(), 5);
$GLOBALS['fake_admin'] = false; $GLOBALS['fake_uid'] = 7;
ok(WSM_AI_Assistant::user_allowed(7) === false, 'disabled access denies user');

// 3. schema validation
$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
$ctx = array('user_id' => 5, 'device_id' => 0, 'conversation_id' => 'c1', 'correlation_id' => 'corr1', 'pii_map' => array());
$r = WSM_AI_Assistant::run_tool('wp.option.update', array('name' => 'blogname'), $ctx);
ok(is_wp_error($r) && errcode($r) === 'wsm_ai_args_missing', 'missing required field rejected', errcode($r));
$r = WSM_AI_Assistant::run_tool('wp.option.update', array('name' => 'blogname', 'value' => 'x', 'extra' => 'y'), $ctx);
ok(is_wp_error($r) && errcode($r) === 'wsm_ai_args_unknown', 'unknown field rejected', errcode($r));
$r = WSM_AI_Assistant::run_tool('totally.unknown', array(), $ctx);
ok(is_wp_error($r) && errcode($r) === 'wsm_ai_unknown_tool', 'unknown tool rejected', errcode($r));

// 4. confirmation + idempotency
$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
$conf = WSM_AI_Assistant::create_confirmation(5, 'wp.option.update', array('name' => 'blogname', 'value' => 'hello'), array('title' => 't', 'summary' => 's', 'changes' => array(), 'warnings' => array()), 'mutating', 'idem-1');
ok(is_array($conf) && !empty($conf['token']), 'confirmation created');
$before = $GLOBALS['blogname_update_count'];
$res = WSM_AI_Assistant::handle_confirm(req(array('token' => $conf['token'], 'decision' => 'approve')));
ok(is_array($res) && ($res['status'] ?? '') === 'executed', 'first confirm executes', is_wp_error($res) ? $res->get_error_message() : '');
ok(($GLOBALS['fake_options']['blogname'] ?? '') === 'hello', 'option updated');
ok($GLOBALS['blogname_update_count'] === $before + 1, 'execute counted');

$conf2 = WSM_AI_Assistant::create_confirmation(5, 'wp.option.update', array('name' => 'blogname', 'value' => 'hello'), array('title' => 't', 'summary' => 's', 'changes' => array(), 'warnings' => array()), 'mutating', 'idem-1');
$res2 = WSM_AI_Assistant::handle_confirm(req(array('token' => $conf2['token'], 'decision' => 'approve')));
ok(is_array($res2) && ($res2['status'] ?? '') === 'already_executed', 'second confirm is idempotent', is_wp_error($res2) ? $res2->get_error_message() : '');
ok($GLOBALS['blogname_update_count'] === $before + 1, 'idempotent confirm did not re-execute');

// 5. audit redaction
$GLOBALS['fake_admin'] = false; $GLOBALS['fake_uid'] = 7;
$ctx2 = array('user_id' => 7, 'device_id' => 0, 'conversation_id' => 'c2', 'correlation_id' => 'corr2', 'pii_map' => array());
$r = WSM_AI_Assistant::run_tool('members.search', array('query' => 'x', 'phone' => '0912345678', 'api_key' => 'sk-secret'), $ctx2);
ok(is_wp_error($r) && errcode($r) === 'wsm_ai_tool_forbidden', 'forbidden tool audited', errcode($r));

$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
$audit = WSM_AI_Assistant::handle_audit(req(array()));
ok(is_array($audit) && !empty($audit['items']), 'audit readable');
$found = false;
foreach ($audit['items'] as $item) {
    if (strpos((string)$item['tool'], 'members.search') !== false) { $found = true; $args = json_decode((string)$item['args'], true); break; }
}
ok($found, 'audit row for denied tool exists');
ok(is_array($args) && (!isset($args['api_key']) || $args['api_key'] === '***'), 'secret key redacted');
ok(strpos(json_encode($audit['items']), 'sk-secret') === false, 'secret value absent from audit');
ok(strpos(json_encode($audit['items']), '0912345678') === false, 'phone absent/redacted in audit');

// 6. provider fallback
$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
$saved = WSM_AI_Assistant::save_settings(array(
    'enabled' => true,
    'active_provider' => 'openai',
    'fallback_provider' => 'openrouter',
    'providers' => array(
        'openai' => array('enabled' => true, 'base_url' => 'https://api.openai.com/v1', 'model' => 'gpt-4o-mini', 'keys' => array('sk-openai')),
        'openrouter' => array('enabled' => true, 'base_url' => 'https://openrouter.ai/api/v1', 'model' => 'openai/gpt-4o-mini', 'keys' => array('sk-openrouter')),
    ),
));
ok(!is_wp_error($saved), 'settings saved', is_wp_error($saved) ? $saved->get_error_message() : '');
$GLOBALS['remote_calls'] = array();
$res = WSM_AI_Assistant::handle_chat(req(array('message' => 'سلام')));
ok(is_array($res), 'chat returns result', is_wp_error($res) ? $res->get_error_message() : '');
ok(is_array($res) && ($res['provider'] ?? '') === 'openrouter', 'fallback provider used', is_array($res) ? ($res['provider'] ?? '') : '');
ok(is_array($res) && ($res['reply'] ?? '') === 'fallback ok', 'fallback reply returned');
ok(count($GLOBALS['remote_calls']) >= 2, 'primary and fallback were called');

echo "PASSES=$passes FAILS=$fails\n";
exit($fails ? 1 : 0);
