<?php
define('ABSPATH', '/tmp/');
define('DAY_IN_SECONDS', 86400);
define('ARRAY_A', 'ARRAY_A');
define('OBJECT', 'OBJECT');
function add_action($h,$c){ return true; }
function add_filter($h,$c){ return true; }
function current_time($t='mysql'){ return date('Y-m-d H:i:s'); }
function sanitize_text_field($v){ return trim((string)$v); }
function wp_unslash($v){ return $v; }
function sanitize_key($v){ return preg_replace('/[^a-z0-9_]/','',$v); }
function sanitize_textarea_field($v){ return trim((string)$v); }
function wp_strip_all_tags($v){ return strip_tags((string)$v); }
function absint($v){ return (int)$v; }
function esc_url_raw($v){ return $v; }
function rest_url($p){ return 'http://example.test/wp-json/'.$p; }
function get_transient($k){ return $GLOBALS['transients'][$k] ?? false; }
function set_transient($k,$v,$e){ $GLOBALS['transients'][$k]=$v; return true; }
function get_option($k,$d=null){ return $GLOBALS['options'][$k] ?? $d; }
function update_option($k,$v){ $GLOBALS['options'][$k]=$v; return true; }
function delete_option($k){ unset($GLOBALS['options'][$k]); return true; }
function is_wp_error($v){ return $v instanceof WP_Error; }
class WP_Error { public $code,$msg,$data; function __construct($c,$m,$d=array()){ $this->code=$c; $this->msg=$m; $this->data=$d;} function get_error_code(){return $this->code;} function get_error_message(){return $this->msg;} }
class WP_REST_Request { public $params=array(); public $json=array(); function __construct($j=array()){ $this->json=$j; } function get_json_params(){ return $this->json; } function get_param($k){ return $this->params[$k] ?? null; } function get_method(){ return 'POST'; } }
class FakeWpdb { public $prefix='wp_'; public $store=array(); public function get_var($q){ return 0; } public function prepare($q,...$a){ return $q; } public function query($q){ return 0; } public function get_results($q,$m=null){ return array(); } public function insert($t,$d,$f=null){ return true; } public function update($t,$d,$w,$f=null,$wfo=null){ return true; } public function get_row($q,$m=null){ return null; } }
$GLOBALS['wpdb']=new FakeWpdb();
class WSM_Permissions { public static $device=null; public static function current_device(){ return null; } public static function has_current_permission($p){ return true; } public static function user_permissions($uid){ return array(); } public static function is_wordpress_admin_user($uid){ return true; } public static function current_device_id(){ return 0; } }
$GLOBALS['fake_admin']=true; $GLOBALS['fake_uid']=1;
function get_current_user_id(){ return (int)$GLOBALS['fake_uid']; }
class WSM_Products { public static function list($args=array()){ return array('items'=>array(array('name'=>'کرم مرطوب‌کننده','price'=>'120000','stock_status'=>'instock','description'=>'برای پوست خشک','sku'=>'CR-1'))); } }
$GLOBALS['options']=array();
$GLOBALS['transients']=array();
require '/workspace/chats/4231df14f9d7d9ab76871e54/source68/wp-store-manager/includes/class-ai-assistant.php';

$st = WSM_AI_Assistant::handle_public_status(new WP_REST_Request());
echo "STATUS: ".json_encode($st, JSON_UNESCAPED_UNICODE)."\n";
$chat = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
echo "CHAT: ".json_encode($chat, JSON_UNESCAPED_UNICODE)."\n";
exit(0);
