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
function absint($v){ return (int)$v; }
function esc_url_raw($v){ return $v; }
function rest_url($p){ return 'http://example.test/wp-json/'.$p; }
function wp_strip_all_tags($v){ return strip_tags((string)$v); }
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

$GLOBALS['options']=array();
$GLOBALS['transients']=array();
$GLOBALS['test_products']=array(array('name'=>'کرم مرطوب‌کننده','price'=>'120000','stock_status'=>'instock','description'=>'<b>برای پوست خشک</b>','sku'=>'CR-1','stock_quantity'=>5));

class WSM_Products {
    public static function list($args=array()){
        return array('items' => $GLOBALS['test_products']);
    }
}

require '/workspace/chats/4231df14f9d7d9ab76871e54/source68/wp-store-manager/includes/class-ai-assistant.php';

$fails=0; $passes=0;
function ok($cond,$label){ global $fails,$passes; if($cond){$passes++;echo "ok - $label\n";}else{$fails++;echo "FAIL - $label\n";} }

// --- Test 1: status enabled ---
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name','price','stock_status','description','sku'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>2));
$st = WSM_AI_Assistant::handle_public_status(new WP_REST_Request());
ok(is_array($st) && $st['ok']===true && $st['enabled']===true, 'status enabled');
ok($st['welcome']==='hi', 'status welcome');
ok(in_array('price',$st['allowed_fields'],true), 'status allowed_fields');

// --- Test 2: status disabled ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>false,'welcome'=>'bye','allowed_fields'=>array('name'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>2));
$st2 = WSM_AI_Assistant::handle_public_status(new WP_REST_Request());
ok(is_array($st2) && $st2['enabled']===false, 'status disabled');

// --- Test 3: chat disabled returns 403 ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>false,'welcome'=>'bye','allowed_fields'=>array('name'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>2));
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_wp_error($r) && $r->get_error_code()==='wsm_ai_public_disabled', 'chat disabled 403');

// --- Test 4: empty message ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name','price','stock_status','description','sku'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>2));
$GLOBALS['transients']=array();
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'   ')));
ok(is_wp_error($r) && $r->get_error_code()==='wsm_ai_message_required', 'empty message error');

// --- Test 5: XSS sanitization + product found ---
$GLOBALS['transients']=array();
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'<script>alert(1)</script> کرم')));
ok(is_array($r) && $r['ok']===true, 'chat ok after xss sanitize');
ok(strpos($r['reply'],'کرم مرطوب‌کننده')!==false, 'product found');
ok(strpos($r['reply'],'<script>')===false, 'xss stripped from reply');

// --- Test 6: not found ---
$GLOBALS['test_products']=array();
$GLOBALS['transients']=array();
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کالای ناموجود')));
ok(is_array($r) && $r['ok']===true && strpos($r['reply'],'پیدا نشد')!==false, 'not found message');

// restore product
$GLOBALS['test_products']=array(array('name'=>'کرم مرطوب‌کننده','price'=>'120000','stock_status'=>'instock','description'=>'<b>برای پوست خشک</b>','sku'=>'CR-1','stock_quantity'=>5));

// --- Test 7: allowed fields filtering (price hidden) ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name','stock_status','description'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>2));
$GLOBALS['transients']=array();
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_array($r) && !isset($r['product']['price']), 'price hidden when not allowed');
ok(strpos($r['reply'],'قیمت')===false, 'price not in reply');

// --- Test 8: show_stock_quantity ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name','stock_status','stock_quantity'),'show_stock_quantity'=>true,'rate_limit_per_minute'=>2));
$GLOBALS['transients']=array();
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_array($r) && isset($r['product']['stock_quantity']) && $r['product']['stock_quantity']===5, 'stock_quantity shown');

// --- Test 9: rate limit ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>2));
$GLOBALS['transients']=array();
$_SERVER['REMOTE_ADDR']='10.0.0.1';
$r1 = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
$r2 = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
$r3 = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_array($r1) && $r1['ok']===true, 'req1 ok');
ok(is_array($r2) && $r2['ok']===true, 'req2 ok');
ok(is_wp_error($r3) && $r3->get_error_code()==='wsm_ai_rate_limited', 'req3 rate limited');

// --- Test 10: description stripped ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name','description'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>2));
$GLOBALS['transients']=array();
$_SERVER['REMOTE_ADDR']='10.0.0.2';
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_array($r) && strpos($r['product']['description'],'<b>')===false, 'html stripped from description');

// --- Test 11: session_id returned and persisted ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name','image'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>10));
$GLOBALS['transients']=array();
$_SERVER['REMOTE_ADDR']='10.0.0.5';
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم','session_id'=>'sess-abc')));
ok(is_array($r) && $r['session_id']==='sess-abc', 'session_id echoed back');
$hist = get_transient('wsm_ai_pub_hist_'.md5('sess-abc'));
ok(is_array($hist) && count($hist)>=2, 'history persisted for session');

// --- Test 12: session_id auto-generated when missing ---
$GLOBALS['transients']=array();
$_SERVER['REMOTE_ADDR']='10.0.0.6';
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_array($r) && isset($r['session_id']) && $r['session_id']!=='', 'session_id auto-generated');

// --- Test 13: image field in product output ---
$GLOBALS['test_products']=array(array('name'=>'کرم','price'=>'100','stock_status'=>'instock','description'=>'d','sku'=>'S1','image'=>'https://example.com/img.jpg'));
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name','image'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>10));
$GLOBALS['transients']=array();
$_SERVER['REMOTE_ADDR']='10.0.0.7';
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_array($r) && isset($r['product']['image']) && $r['product']['image']==='https://example.com/img.jpg', 'image in product output');

// --- Test 14: image not included when not allowed ---
$GLOBALS['options']['wsm_ai_settings']=array('public_assistant'=>array('enabled'=>true,'welcome'=>'hi','allowed_fields'=>array('name'),'show_stock_quantity'=>false,'rate_limit_per_minute'=>10));
$GLOBALS['transients']=array();
$_SERVER['REMOTE_ADDR']='10.0.0.8';
$r = WSM_AI_Assistant::handle_public_chat(new WP_REST_Request(array('message'=>'کرم')));
ok(is_array($r) && !isset($r['product']['image']), 'image omitted when not allowed');

// restore
$GLOBALS['test_products']=array(array('name'=>'کرم مرطوب‌کننده','price'=>'120000','stock_status'=>'instock','description'=>'<b>برای پوست خشک</b>','sku'=>'CR-1','stock_quantity'=>5));

echo "PASSES=$passes FAILS=$fails\n";
exit($fails?1:0);
