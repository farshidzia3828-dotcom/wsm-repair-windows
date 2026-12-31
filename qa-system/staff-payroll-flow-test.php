<?php
define('ABSPATH', '/tmp/wp/');
define('DAY_IN_SECONDS', 86400);
$GLOBALS['fake_now'] = '2026-12-12 10:00:00';
$GLOBALS['fake_today'] = '2026-12-12';
$GLOBALS['fake_admin'] = true;
$GLOBALS['fake_uid'] = 5;
$GLOBALS['fake_options'] = array('wsm_emp_payroll_db_version' => '1.0.1');
$GLOBALS['fake_revenues'] = array('male' => '6941085', 'female' => '20000000');

function wp_timezone(){ return new DateTimeZone('Asia/Tehran'); }
function current_time($type='mysql'){ if($type==='Y-m-d') return $GLOBALS['fake_today']; if($type==='Y-m') return substr($GLOBALS['fake_now'],0,7); return $GLOBALS['fake_now']; }
function absint($v){ return abs((int)$v); }
function is_wp_error($v){ return $v instanceof WP_Error; }
function get_option($k,$d=false){ return array_key_exists($k,$GLOBALS['fake_options']) ? $GLOBALS['fake_options'][$k] : $d; }
function update_option($k,$v,$a=null){ $GLOBALS['fake_options'][$k]=$v; return true; }
function get_current_user_id(){ return (int)$GLOBALS['fake_uid']; }
function current_user_can($c){ return (bool)$GLOBALS['fake_admin']; }
function sanitize_text_field($v){ return trim(strip_tags((string)$v)); }
function sanitize_key($v){ return preg_replace('/[^a-z0-9_\-]/','', strtolower((string)$v)); }
function sanitize_textarea_field($v){ return trim(strip_tags((string)$v)); }
function wp_generate_uuid4(){ return 'uuid-'.mt_rand(100000,999999); }
function wp_json_encode($v){ return json_encode($v, JSON_UNESCAPED_UNICODE); }
function get_userdata($id){ $u = new stdClass(); $u->ID=(int)$id; $u->display_name='کاربر '.$id; $u->user_login='user'.$id; $u->roles=in_array((int)$id, array(5,7,8), true) ? array('wsm_staff') : array('subscriber'); $u->allcaps=array(); return $u; }
function get_users($args=array()){ $out=array(); foreach(array(5,7,8) as $id){ $out[]=get_userdata($id); } return $out; }
function wc_get_price_decimals(){ return 2; }
function get_user_meta($id,$k='',$single=false){ return ''; }
function user_can($id,$cap){ return false; }
function trailingslashit($s){ return rtrim($s,'/\\').'/'; }
function wp_unslash($v){ return $v; }
function rest_sanitize_boolean($v){ return (bool)$v; }

class WP_Error { private $c; private $m; private $d; public function __construct($c='',$m='',$d=array()){ $this->c=$c; $this->m=$m; $this->d=$d; } public function get_error_code(){ return $this->c; } public function get_error_message(){ return $this->m; } public function get_error_data(){ return $this->d; } }
class WSM_Club { public static function table($n){ return 'wp_wsm_club_'.$n; } public static function invalidate_overview_cache(){} }
class WSM_Activity_Log { public static $logs=array(); public static function log($a,$e,$id,$name,$b='',$af='',$r='success'){ self::$logs[]=array($a,$e,$id,$name); return true; } }
class WSM_Permissions { public static function has_current_permission($p){ return false; } public static function user_permissions_record($id){ return null; } public static function presets(){ return array('super_admin'=>array('label'=>'مدیر کل'),'staff'=>array('label'=>'کارمند')); } }
class FakeRequest {
  private $body; private $params;
  public function __construct($body=array(), $params=array()){ $this->body=$body; $this->params=$params; }
  public function get_json_params(){ return $this->body; }
  public function get_body_params(){ return $this->body; }
  public function get_param($k){ return array_key_exists($k,$this->params) ? $this->params[$k] : (array_key_exists($k,$this->body) ? $this->body[$k] : null); }
  public function get_method(){ return 'POST'; }
}
class FakeWpdb {
  public $prefix='wp_'; public $last_error=''; public $insert_id=0;
  public $staff=array(); public $profiles=array(); public $attendance=array(); public $payroll=array(); public $next=array('staff'=>1,'profiles'=>1,'attendance'=>1,'payroll'=>1);
  public function get_charset_collate(){ return ''; }
  public function esc_like($s){ return $s; }
  private function tableShort($t){ return preg_replace('#^wp_wsm_(club_|emp_)?#','',$t); }
  public function prepare($sql, ...$args){ if(count($args)===1 && is_array($args[0])) $args=$args[0]; $i=0; return preg_replace_callback('/%[sdf]/', function($m) use (&$i,$args){ $v=$args[$i++]; if($m[0]==='%d') return (string)(int)$v; if($m[0]==='%f') return (string)(float)$v; return "'".str_replace("'","''",(string)$v)."'"; }, $sql); }
  public function get_var($sql){
    if(stripos($sql,'SHOW TABLES LIKE')===0){ if(preg_match("/LIKE '([^']+)'/",$sql,$m)) return $m[1]; return null; }
    if(preg_match('#SELECT id FROM wp_wsm_emp_profiles WHERE staff_id=(\d+)#',$sql,$m)){ foreach($this->profiles as $p) if((int)$p['staff_id']===(int)$m[1]) return (string)$p['id']; return null; }
    if(preg_match('#SELECT percent_sections FROM wp_wsm_emp_profiles WHERE staff_id=(\d+)#',$sql,$m)){ foreach($this->profiles as $p) if((int)$p['staff_id']===(int)$m[1]) return isset($p['percent_sections']) ? (string)$p['percent_sections'] : ''; return null; }
    if(preg_match("#SELECT staff_id FROM wp_wsm_emp_profiles WHERE device_user_id='([^']*)'#",$sql,$m)){
      $exclude = preg_match('#staff_id<>(\d+)#',$sql,$mm) ? (int)$mm[1] : 0;
      foreach($this->profiles as $p) if((string)$p['device_user_id']===$m[1] && (int)$p['staff_id']!==$exclude) return (string)$p['staff_id']; return null; }
    if(preg_match("#SELECT id FROM wp_wsm_emp_attendance WHERE event_key='([^']*)'#",$sql,$m)){ foreach($this->attendance as $a) if($a['event_key']===$m[1]) return (string)$a['id']; return null; }
    if(preg_match("#SELECT direction FROM wp_wsm_emp_attendance WHERE staff_id=(\d+) AND occurred_at<='([^']+)'#",$sql,$m)){
      $best=null; foreach($this->attendance as $a) if((int)$a['staff_id']===(int)$m[1] && $a['occurred_at']<=$m[2]) { if($best===null || $a['occurred_at']>$best['occurred_at'] || ($a['occurred_at']===$best['occurred_at'] && $a['id']>$best['id'])) $best=$a; }
      return $best ? $best['direction'] : null; }
    if(stripos($sql,'SELECT staff_id FROM wp_wsm_emp_profiles WHERE device_user_id=')===0){ if(preg_match("/device_user_id='([^']*)'/",$sql,$m)){ foreach($this->profiles as $p) if($p['device_user_id']===$m[1]) return (string)$p['staff_id']; } return null; }
    return null;
  }
  public function get_row($sql){
    if(preg_match('#SELECT .*? FROM wp_wsm_club_staff WHERE id=(\d+)#',$sql,$m)){ foreach($this->staff as $s) if((int)$s['id']===(int)$m[1]) return (object)$s; return null; }
    if(preg_match("#SELECT \* FROM wp_wsm_emp_payroll WHERE period='([^']+)' AND staff_id=(\d+)#",$sql,$m)){ foreach($this->payroll as $p) if($p['period']===$m[1] && (int)$p['staff_id']===(int)$m[2]) return (object)$p; return null; }
    if(preg_match('#SELECT \* FROM wp_wsm_emp_attendance WHERE id=(\d+)#',$sql,$m)){ foreach($this->attendance as $a) if((int)$a['id']===(int)$m[1]) return (object)$a; return null; }
    return null;
  }
  public function get_results($sql){
    $out=array();
    if(strpos($sql,'FROM wp_wsm_club_staff s LEFT JOIN wp_wsm_emp_profiles p')!==false){
      foreach($this->staff as $s){ $row=$s; $row['profile_id']=null; $row['device_user_id']=''; $row['gender']=''; $row['section']=''; $row['use_fixed']=null; $row['fixed_amount']=null; $row['use_hourly']=null; $row['hourly_rate']=null; $row['use_percent']=null; $row['pool_weight']=null;
        $row['percent_sections']='';
        foreach($this->profiles as $p) if((int)$p['staff_id']===(int)$s['id']){ $row=array_merge($row,$p); $row['profile_id']=$p['id']; }
        $out[]=(object)$row; }
      return $out; }
    if(preg_match("#SELECT \* FROM wp_wsm_emp_payroll WHERE period='([^']+)'#",$sql,$m)){ foreach($this->payroll as $p) if($p['period']===$m[1]) $out[]=(object)$p; return $out; }
    if(preg_match("#SELECT id,status FROM wp_wsm_emp_payroll WHERE period='([^']+)' AND status='final'#",$sql,$m)){ foreach($this->payroll as $p) if($p['period']===$m[1] && $p['status']==='final') $out[]=(object)array('id'=>$p['id'],'status'=>$p['status']); return $out; }
    if(preg_match("#SELECT id FROM wp_wsm_emp_payroll WHERE period='([^']+)' AND status='draft'#",$sql,$m)){ foreach($this->payroll as $p) if($p['period']===$m[1] && $p['status']==='draft') $out[]=(object)array('id'=>$p['id']); return $out; }
    if(strpos($sql,'SELECT a.staff_id, a.direction, a.occurred_at FROM wp_wsm_emp_attendance a INNER JOIN')!==false){
      $latest=array(); foreach($this->attendance as $a){ $sid=(int)$a['staff_id']; if(!isset($latest[$sid]) || $a['id']>$latest[$sid]['id']) $latest[$sid]=$a; }
      foreach($latest as $a) $out[]=(object)array('staff_id'=>$a['staff_id'],'direction'=>$a['direction'],'occurred_at'=>$a['occurred_at']); return $out; }
    if(preg_match("#WHERE a.work_date='([^']+)'#",$sql,$m)){ foreach(array_reverse($this->attendance) as $a){ if($a['work_date']===$m[1]){ $name=''; foreach($this->staff as $s) if((int)$s['id']===(int)$a['staff_id']) $name=$s['name']; $out[]=(object)array_merge($a,array('staff_name'=>$name)); } } return $out; }
    if(preg_match("#SELECT direction,occurred_at FROM wp_wsm_emp_attendance WHERE staff_id=(\d+) AND occurred_at>='([^']+)' AND occurred_at<'([^']+)'#",$sql,$m)){
      foreach($this->attendance as $a) if((int)$a['staff_id']===(int)$m[1] && $a['occurred_at']>=$m[2] && $a['occurred_at']<$m[3]) $out[]=(object)array('direction'=>$a['direction'],'occurred_at'=>$a['occurred_at']);
      usort($out, function($x,$y){ return strcmp($x->occurred_at,$y->occurred_at); }); return $out; }
    if(strpos($sql,'FROM wp_wsm_club_payments p INNER JOIN wp_wsm_club_members m')!==false){
      foreach($GLOBALS['fake_revenues'] as $g=>$total) $out[]=(object)array('g'=>$g,'total'=>$total); return $out; }
    return $out;
  }
  public function insert($table,$data){
    $short=$this->tableShort($table); if(!isset($this->$short)) $this->$short=array();
    if($short==='payroll'){ $data += array('note'=>'','paid_at'=>null,'payment_note'=>'','finalized_at'=>null,'finalized_by'=>0,'paid_by'=>0,'calculated_at'=>null,'details_json'=>''); }
    if($short==='staff'){ $data += array('notes'=>'','phone'=>'','role'=>'','compensation_type'=>'monthly','base_amount'=>'0','status'=>'active'); }
    if($short==='profiles'){ $data += array('device_user_id'=>'','gender'=>'','section'=>'general','percent_sections'=>'','use_fixed'=>0,'fixed_amount'=>'0','use_hourly'=>0,'hourly_rate'=>'0','use_percent'=>0,'pool_weight'=>'1'); }
    $id=$this->next[$short]++; $data['id']=$id; $this->$short[]=$data; $this->insert_id=$id; return 1;
  }
  public function update($table,$data,$where){
    $short=$this->tableShort($table); if(!isset($this->$short)) return 0;
    foreach($this->$short as $i=>$row){ $match=true; foreach($where as $k=>$v) if((string)($row[$k]??'')!==(string)$v) $match=false; if($match){ $this->$short[$i]=array_merge($row,$data); return 1; } }
    return 0;
  }
  public function delete($table,$where,$formats=null){
    $short=$this->tableShort($table); $n=0;
    foreach($this->$short as $i=>$row){ $match=true; foreach($where as $k=>$v) if((string)($row[$k]??'')!==(string)$v) $match=false; if($match){ unset($this->$short[$i]); $n++; } }
    $this->$short=array_values($this->$short); return $n;
  }
  public function query($sql){
    if(stripos($sql,'INSERT IGNORE INTO wp_wsm_emp_attendance')===0){
      if(!preg_match('/\((.*?)\)\s*VALUES\s*\((.*)\)/s',$sql,$m)) return false;
      $cols=array_map('trim',explode(',',$m[1]));
      $raw=trim($m[2]); $vals=array(); $len=strlen($raw); $i=0;
      while($i<$len){ while($i<$len && ($raw[$i]===' '||$raw[$i]===',')) $i++; if($i>=$len) break;
        if($raw[$i]==="'"){ $i++; $buf=''; while($i<$len){ if($raw[$i]==="'"){ if($i+1<$len && $raw[$i+1]==="'"){ $buf.="'"; $i+=2; continue; } $i++; break; } $buf.=$raw[$i]; $i++; } $vals[]=$buf; }
        else { $buf=''; while($i<$len && $raw[$i]!==','){ $buf.=$raw[$i]; $i++; } $vals[]=trim($buf); }
      }
      $row=array(); foreach($cols as $i=>$c){ $row[$c]=isset($vals[$i]) ? $vals[$i] : ''; }
      foreach($this->attendance as $a) if($a['event_key']===$row['event_key']) return 0;
      $id=$this->next['attendance']++; $row['id']=$id; $this->attendance[]=$row; $this->insert_id=$id; return 1;
    }
    return 0;
  }
}
$GLOBALS['wpdb'] = new FakeWpdb();
require '/workspace/chats/4231df14f9d7d9ab76871e54/source68/wp-store-manager/includes/class-staff-payroll.php';

$fails=0; $passes=0;
function ok($cond,$label,$extra=''){ global $fails,$passes; if($cond){ $passes++; echo "ok - $label\n"; } else { $fails++; echo "FAIL - $label $extra\n"; } }
function req($body=array(),$params=array()){ return new FakeRequest($body,$params); }
function errcode($r){ return is_wp_error($r) ? $r->get_error_code() : ''; }

// initial overview (empty)
$ov = WSM_Staff_Payroll::overview_rest(req(array(),array('month'=>'2026-12')));
ok(is_array($ov) && $ov['month']==='2026-12', 'overview returns month');
ok($ov['can']['manage_payroll']===true && $ov['can']['edit_managers']===true, 'admin can manage payroll');
ok($ov['sections']['men']['revenue']==='6941085', 'men revenue read from payments', $ov['sections']['men']['revenue']);
ok($ov['sections']['women']['revenue']==='20000000', 'women revenue read from payments');

// 1) create employees
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>'2026-12','name'=>'علی رضایی','role'=>'مربی آقایان','phone'=>'09120000001','section'=>'men','gender'=>'male','device_user_id'=>'101','status'=>'active','use_fixed'=>1,'fixed_amount'=>'5,000,000','use_hourly'=>1,'hourly_rate'=>'100000','use_percent'=>1,'pool_weight'=>'1')));
ok(is_array($r) && !empty($r['saved_id']), 'create employee 1', is_wp_error($r)?$r->get_error_message():'');
$e1 = $r['saved_id'];
ok(count($GLOBALS['wpdb']->staff)===1, 'staff row inserted');
ok($GLOBALS['wpdb']->staff[0]['compensation_type']==='monthly' && $GLOBALS['wpdb']->staff[0]['base_amount']==='5000000', 'legacy staff columns synced');
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>'2026-12','name'=>'رضا کریمی','section'=>'men','gender'=>'male','device_user_id'=>'0102','use_percent'=>1,'pool_weight'=>'1')));
ok(is_array($r) && !empty($r['saved_id']), 'create employee 2');
$e2 = $r['saved_id'];
ok($GLOBALS['wpdb']->profiles[1]['device_user_id']==='102', 'device uid leading zeros normalized');
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>'2026-12','name'=>'سارا احمدی','section'=>'women','gender'=>'female','device_user_id'=>'201','use_hourly'=>1,'hourly_rate'=>'200000','use_percent'=>1,'pool_weight'=>'2')));
$e3 = $r['saved_id']; ok($e3>0, 'create employee 3 (women weight 2)');
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>'2026-12','name'=>'مریم نوری','section'=>'women','gender'=>'female','use_percent'=>1,'pool_weight'=>'1')));
$e4 = $r['saved_id']; ok($e4>0, 'create employee 4 (women weight 1)');
// duplicate uid & invalid data
$r = WSM_Staff_Payroll::employee_save_rest(req(array('name'=>'تکراری','device_user_id'=>'101')));
ok(errcode($r)==='wsm_emp_device_uid_duplicate', 'duplicate fingerprint id rejected', errcode($r));
$r = WSM_Staff_Payroll::employee_save_rest(req(array('name'=>'')));
ok(errcode($r)==='wsm_emp_name_required', 'empty name rejected');
$r = WSM_Staff_Payroll::employee_save_rest(req(array('name'=>'بد','fixed_amount'=>'-5')));
ok(errcode($r)==='wsm_emp_fixed_invalid', 'negative fixed rejected');

// 2) manual punches: employee 1 works 09:00-12:30 and 14:00-18:15 on 2026-12-10 => 7.75h
foreach(array(array('09:00','in'),array('12:30','out'),array('14:00','in'),array('18:15','out')) as $p){
  $res = WSM_Staff_Payroll::punch_rest(req(array('staff_id'=>$e1,'direction'=>$p[1],'occurred_at'=>'2026-12-10 '.$p[0].':00','month'=>'2026-12')));
  ok(is_array($res), 'punch '.$p[1].' '.$p[0], is_wp_error($res)?$res->get_error_message():'');
}
// auto toggle for employee 2: in then out
$res = WSM_Staff_Payroll::punch_rest(req(array('staff_id'=>$e2,'occurred_at'=>'2026-12-10 10:00:00','month'=>'2026-12')));
$last2 = end($GLOBALS['wpdb']->attendance); ok($last2['direction']==='in', 'auto punch first = in');
$res = WSM_Staff_Payroll::punch_rest(req(array('staff_id'=>$e2,'occurred_at'=>'2026-12-10 13:00:00','month'=>'2026-12')));
$last2 = end($GLOBALS['wpdb']->attendance); ok($last2['direction']==='out', 'auto punch second = out');

// 3) fingerprint bridge events (duplicate retry ignored)
$ev = array('events'=>array(
  array('event_id'=>str_repeat('a',64),'device_user_id'=>'101','timestamp'=>'2026-12-11T09:00:00+03:30','direction'=>'in'),
  array('event_id'=>str_repeat('b',64),'device_user_id'=>'101','timestamp'=>'2026-12-11T11:00:00+03:30','direction'=>'out'),
  array('event_id'=>str_repeat('c',64),'device_user_id'=>'999','timestamp'=>'2026-12-11T09:00:00+03:30','direction'=>'in'),
));
$saved = WSM_Staff_Payroll::ingest_bridge_events($ev, 77);
ok($saved===2, 'bridge saved 2 punches for staff 1 and ignored unknown uid', 'saved='.$saved);
$saved = WSM_Staff_Payroll::ingest_bridge_events($ev, 77);
ok($saved===0, 'bridge retry is idempotent');

// 4) rules: men 50% equal ; women 30% weight ; managers = [7]
$GLOBALS['fake_admin'] = true; $GLOBALS['fake_uid'] = 5;
// a real WP user that is not an app employee must not be accepted as payroll manager
$r = WSM_Staff_Payroll::rules_save_rest(req(array('month'=>'2026-12','managers'=>array(9))));
ok(errcode($r)==='wsm_emp_manager_invalid', 'non-employee cannot be selected as payroll manager', errcode($r));
$GLOBALS['fake_options']['wsm_emp_payroll_rules'] = array();
$r = WSM_Staff_Payroll::rules_save_rest(req(array('month'=>'2026-12','sections'=>array('men'=>array('pool_percent'=>'50','split_mode'=>'equal'),'women'=>array('pool_percent'=>'30','split_mode'=>'weight')),'managers'=>array(7))));
ok(is_array($r), 'rules saved', is_wp_error($r)?$r->get_error_code():'');
ok($GLOBALS['fake_options']['wsm_emp_payroll_rules']['sections']['men']['pool_percent']==='50', 'men pool percent stored 50');
ok($r['sections']['men']['pool_amount']==='3470542.5', 'men pool amount = 3,470,542.5', $r['sections']['men']['pool_amount']);
ok($r['sections']['women']['pool_amount']==='6000000', 'women pool amount = 6,000,000', $r['sections']['women']['pool_amount']);
$byId=array(); foreach($r['employees'] as $emp) $byId[$emp['id']]=$emp;
// Employee 1 hours: 7.75 (Dec 10) + 2h (Dec 11 bridge) = 9.75h
ok($byId[$e1]['attendance']['seconds']===35100, 'employee 1 month seconds = 9.75h', $byId[$e1]['attendance']['seconds']);
$sal1=$byId[$e1]['salary'];
// gross = fixed 5,000,000 + hourly 100,000*9.75 (975,000) + pool share 1,735,271.25 = 7,710,271.25
ok($sal1['fixed_amount']==='5000000', 'salary fixed', $sal1['fixed_amount']);
ok($sal1['hourly_amount']==='975000', 'salary hourly 975,000', $sal1['hourly_amount']);
ok($sal1['percent_amount']==='1735271.25', 'salary percent 1,735,271.25', $sal1['percent_amount']);
ok($sal1['gross']==='7710271.25', 'salary gross 7,710,271.25', $sal1['gross']);
ok($byId[$e2]['salary']['percent_amount']==='1735271.25', 'employee 2 equal share');
ok($byId[$e3]['salary']['percent_amount']==='4000000', 'employee 3 weighted share 4,000,000', $byId[$e3]['salary']['percent_amount']);
ok($byId[$e4]['salary']['percent_amount']==='2000000', 'employee 4 weighted share 2,000,000', $byId[$e4]['salary']['percent_amount']);
ok($byId[$e3]['salary']['hourly_amount']==='0', 'employee 3 no punches => hourly 0');
ok($byId[$e1]['salary']['status']==='preview', 'unsaved is preview');

// 5) non-selected manager cannot calculate; selected manager can
$GLOBALS['fake_admin'] = false; $GLOBALS['fake_uid'] = 8;
$r = WSM_Staff_Payroll::calculate_rest(req(array('month'=>'2026-12')));
ok(errcode($r)==='wsm_emp_forbidden', 'non-selected user denied calculate', errcode($r));
$GLOBALS['fake_uid'] = 7;
$r = WSM_Staff_Payroll::calculate_rest(req(array('month'=>'2026-12','deductions'=>array($e1=>'100000'))));
ok(is_array($r), 'selected manager can calculate', is_wp_error($r)?$r->get_error_message():'');
ok(isset($r['notice']) && strpos($r['notice'],'پیش‌نویس')!==false, 'calculate notice');
$byId=array(); foreach($r['employees'] as $emp) $byId[$emp['id']]=$emp;
ok($byId[$e1]['salary']['status']==='draft', 'after calculate status draft');
ok($byId[$e1]['salary']['deductions']==='100000', 'deduction override saved');
ok($byId[$e1]['salary']['net']==='7610271.25', 'net = gross - 100,000 = 7,610,271.25', $byId[$e1]['salary']['net']);
ok(count($GLOBALS['wpdb']->payroll)===4, '4 draft payroll rows stored');

// 6) finalize month
$r = WSM_Staff_Payroll::finalize_rest(req(array('month'=>'2026-12')));
ok(is_array($r), 'finalize ok', is_wp_error($r)?$r->get_error_message():'');
$statuses=array_column($GLOBALS['wpdb']->payroll,'status'); ok($statuses===array('final','final','final','final'), 'all rows final', json_encode($statuses));
// final values stay locked even if rules/revenue change later
$GLOBALS['fake_admin']=true; $GLOBALS['fake_uid']=5;
WSM_Staff_Payroll::rules_save_rest(req(array('month'=>'2026-12','sections'=>array('men'=>array('pool_percent'=>'80','split_mode'=>'equal')))));
$GLOBALS['fake_revenues']['male']='20000000';
$ov = WSM_Staff_Payroll::overview_rest(req(array(),array('month'=>'2026-12')));
$byId=array(); foreach($ov['employees'] as $emp) $byId[$emp['id']]=$emp;
ok($byId[$e1]['salary']['gross']==='7710271.25' && $byId[$e1]['salary']['status']==='final', 'finalized gross locked after rule/revenue change', $byId[$e1]['salary']['gross']);
ok($byId[$e1]['salary']['locked']===true, 'final row locked flag');

// 7) paid + reopen
$GLOBALS['fake_uid']=7; $GLOBALS['fake_admin']=false;
$r = WSM_Staff_Payroll::paid_rest(req(array('month'=>'2026-12','staff_id'=>$e1,'payment_note'=>'کارت به کارت')));
ok(is_array($r), 'paid endpoint ok', is_wp_error($r)?$r->get_error_message():'');
$byId=array(); foreach($r['employees'] as $emp) $byId[$emp['id']]=$emp;
ok($byId[$e1]['salary']['status']==='paid', 'employee 1 paid');
ok($r['totals']['paid_count']===1, 'paid count 1');
$r = WSM_Staff_Payroll::finalize_rest(req(array('month'=>'2026-12','action'=>'reopen')));
$byId=array(); foreach($r['employees'] as $emp) $byId[$emp['id']]=$emp;
ok($byId[$e1]['salary']['status']==='paid', 'reopen keeps paid row paid');
ok($byId[$e2]['salary']['status']==='draft', 'reopen returns final rows to draft');
// cannot pay a draft
$r = WSM_Staff_Payroll::paid_rest(req(array('month'=>'2026-12','staff_id'=>$e2)));
ok(errcode($r)==='wsm_emp_payroll_not_final', 'pay draft rejected', errcode($r));

// 8) delete manual punch vs fingerprint punch permission
$GLOBALS['fake_admin']=false; $GLOBALS['fake_uid']=7;
$manual=null; $fp=null; foreach($GLOBALS['wpdb']->attendance as $a){ if($a['staff_id']==$e1 && $a['source']==='manual' && !$manual) $manual=$a; if($a['source']==='fingerprint' && !$fp) $fp=$a; }
$r = WSM_Staff_Payroll::punch_delete_rest(req(array('month'=>'2026-12'),array('id'=>$fp['id'])));
ok(errcode($r)==='wsm_emp_forbidden', 'non-admin cannot delete fingerprint punch', errcode($r));
$r = WSM_Staff_Payroll::punch_delete_rest(req(array('month'=>'2026-12'),array('id'=>$manual['id'])));
ok(is_array($r), 'manager can delete manual punch', is_wp_error($r)?$r->get_error_message():'');
$GLOBALS['fake_admin']=true; $GLOBALS['fake_uid']=5;
$r = WSM_Staff_Payroll::punch_delete_rest(req(array('month'=>'2026-12'),array('id'=>$fp['id'])));
ok(is_array($r), 'admin can delete fingerprint punch');

// 9) percent pool sections: employee chooses men / women / both
$GLOBALS['fake_admin']=true; $GLOBALS['fake_uid']=5;
$GLOBALS['fake_revenues']=array('male'=>'20000000','female'=>'20000000');
$m='2027-01';
$r = WSM_Staff_Payroll::rules_save_rest(req(array('month'=>$m,'sections'=>array('men'=>array('pool_percent'=>'50','split_mode'=>'equal'),'women'=>array('pool_percent'=>'20','split_mode'=>'equal')))));
ok(is_array($r), 'pool-section test: rules saved');
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>$m,'name'=>'نامعتبر','section'=>'general','use_percent'=>1,'percent_sections'=>'kids')));
ok(errcode($r)==='wsm_emp_percent_sections_invalid', 'invalid percent_sections rejected', errcode($r));
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>$m,'name'=>'عمومی خودکار','section'=>'general','use_percent'=>1,'pool_weight'=>'1')));
$g=$r['saved_id']; ok($g>0, 'general employee (auto sections) created');
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>$m,'name'=>'هر دو بخش','section'=>'general','use_percent'=>1,'pool_weight'=>'1','percent_sections'=>'both')));
$b=$r['saved_id']; ok($b>0, 'both-sections employee created');
$bp=null; foreach($GLOBALS['wpdb']->profiles as $p){ if((int)$p['staff_id']===(int)$b) $bp=$p; }
ok($bp && $bp['percent_sections']==='men,women', 'both stored canonically as men,women', $bp?$bp['percent_sections']:'');
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>$m,'name'=>'آقای سهم بانوان','section'=>'men','use_percent'=>1,'pool_weight'=>'1','percent_sections'=>'women')));
$c=$r['saved_id']; ok($c>0, 'men employee with women-only pool created');
$ov = WSM_Staff_Payroll::overview_rest(req(array(),array('month'=>$m)));
$byId=array(); foreach($ov['employees'] as $emp) $byId[$emp['id']]=$emp;
ok($byId[$g]['salary']['percent_amount']==='0', 'general auto employee gets no pool share', $byId[$g]['salary']['percent_amount']);
ok($byId[$b]['percent_sections']==='men,women' && $byId[$c]['percent_sections']==='women', 'overview returns percent_sections');
ok($ov['sections']['men']['eligible_count']===3, 'men pool eligible = 3 (e1,e2,both)', (string)$ov['sections']['men']['eligible_count']);
ok($ov['sections']['women']['eligible_count']===4, 'women pool eligible = 4 (e3,e4,both,women-only man)', (string)$ov['sections']['women']['eligible_count']);
ok($ov['sections']['men']['pool_amount']==='10000000' && $ov['sections']['women']['pool_amount']==='4000000', 'pools = 10,000,000 men and 4,000,000 women', $ov['sections']['men']['pool_amount'].'/'.$ov['sections']['women']['pool_amount']);
ok($ov['sections']['men']['distributed']===$ov['sections']['men']['pool_amount'] && $ov['sections']['women']['distributed']===$ov['sections']['women']['pool_amount'], 'both pools fully distributed');
ok($byId[$e1]['salary']['percent_amount']==='3333333.33' && $byId[$e2]['salary']['percent_amount']==='3333333.33', 'men-only employees get men equal share 3,333,333.33 each', $byId[$e1]['salary']['percent_amount'].'/'.$byId[$e2]['salary']['percent_amount']);
ok($byId[$e3]['salary']['percent_amount']==='1000000' && $byId[$e4]['salary']['percent_amount']==='1000000', 'women employees get women equal share 1,000,000 each', $byId[$e3]['salary']['percent_amount'].'/'.$byId[$e4]['salary']['percent_amount']);
ok($byId[$b]['salary']['percent_amount']==='4333333.34', 'both-sections employee gets men share + women share', $byId[$b]['salary']['percent_amount']);
ok($byId[$c]['salary']['percent_amount']==='1000000', 'men employee with women-only pool gets women share only', $byId[$c]['salary']['percent_amount']);
// weighted split: both-sections employee weight 2 in men, equal women
$r = WSM_Staff_Payroll::rules_save_rest(req(array('month'=>$m,'sections'=>array('men'=>array('pool_percent'=>'50','split_mode'=>'weight'),'women'=>array('pool_percent'=>'20','split_mode'=>'equal')))));
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>$m,'id'=>$b,'name'=>'هر دو بخش','section'=>'general','use_percent'=>1,'pool_weight'=>'2','percent_sections'=>'men,women')));
$byId=array(); foreach($r['employees'] as $emp) $byId[$emp['id']]=$emp;
ok($byId[$b]['percent_sections']==='men,women' && $byId[$b]['pool_weight']==='2', 'update keeps also both sections after edit');
// men pool 10,000,000 weights: e1=1,e2=1,b=2 -> total 4 -> e1=2,500,000 ; b_men=5,000,000 ; b total = 6,000,000
ok($byId[$e1]['salary']['percent_amount']==='2500000' && $byId[$b]['salary']['percent_amount']==='6000000', 'weighted both-sections: e1=2.5m, both=5m(men)+1m(women)', $byId[$e1]['salary']['percent_amount'].'/'.$byId[$b]['salary']['percent_amount']);
// calculating month keeps pool details for both sections
$r = WSM_Staff_Payroll::calculate_rest(req(array('month'=>$m)));
ok(is_array($r), 'calculate month with pool sections', is_wp_error($r)?$r->get_error_message():'');
$row=null; foreach($GLOBALS['wpdb']->payroll as $p){ if((int)$p['staff_id']===(int)$b && $p['period']===$m) $row=$p; }
$det = $row ? json_decode($row['details_json'], true) : array();
ok($row && $row['percent_amount']==='6000000' && isset($det['pools']) && count($det['pools'])===2 && $det['percent_sections']===array('men','women'), 'payroll draft stores percent from both pools with details', $row?json_encode($det, JSON_UNESCAPED_UNICODE):'no row');
// omit percent_sections on update keeps stored value
$r = WSM_Staff_Payroll::employee_save_rest(req(array('month'=>$m,'id'=>$c,'name'=>'آقای سهم بانوان','section'=>'men','use_percent'=>1,'pool_weight'=>'1')));
$byId=array(); foreach($r['employees'] as $emp) $byId[$emp['id']]=$emp;
ok($byId[$c]['percent_sections']==='women', 'omitted percent_sections keeps stored selection', $byId[$c]['percent_sections']);

// 10) single-section regression: employees without stored sections still use their own section
ok($byId[$e1]['percent_sections']==='' && $byId[$e3]['percent_sections']==='', 'legacy employees stay in auto mode');

echo "PASSES=$passes FAILS=$fails\n";
exit($fails?1:0);
