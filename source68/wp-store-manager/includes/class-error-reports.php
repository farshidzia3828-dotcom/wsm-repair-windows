<?php
/** Central, best-effort diagnostics. Never persist request bodies, credentials, OTPs or raw exception text. */
if (!defined('ABSPATH')) { exit; }
class WSM_Error_Reports {
    const VERSION = '1';
    const MAX_ROWS = 5000;
    private static $busy = false;
    private static $ready = false;
    private static $installing = false;
    private static $previous = null;
    private static $reserve = null;
    private static $request_reference = null;
    public static function boot() {
        self::$reserve = str_repeat('x', 32768);
        self::$previous = set_error_handler(array(__CLASS__, 'php_error'));
        register_shutdown_function(array(__CLASS__, 'shutdown'));
        add_action('init', array(__CLASS__, 'install'), 5);
        add_action('rest_api_init', array(__CLASS__, 'routes'));
        add_filter('rest_post_dispatch', array(__CLASS__, 'rest_result'), 999, 3);
        add_action('http_api_debug', array(__CLASS__, 'http_result'), 10, 5);
        add_action('wsm_report_error',array(__CLASS__,'record'),10,4);
        add_action('wp_mail_failed', array(__CLASS__, 'mail_failed'));
        add_action('woocommerce_after_checkout_validation',array(__CLASS__,'checkout_validation'),999,2);
        add_action('woocommerce_order_status_failed', array(__CLASS__, 'order_failed'));
        add_action('wsm_error_reports_cleanup', array(__CLASS__, 'cleanup'));
        add_action('admin_enqueue_scripts',array(__CLASS__,'admin_script'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'storefront_script'));
    }
    private static function table() { global $wpdb; return $wpdb->prefix.'wsm_error_reports'; }
    public static function install($allow_schema = true) {
        if (self::$ready) { return true; }
        if (self::$installing) { return false; }
        self::$installing=true;
        try {
        global $wpdb;
        if (!isset($wpdb) || !method_exists($wpdb, 'insert')) { return false; }
        if (get_option('wsm_error_reports_schema') !== self::VERSION) {
            // Never run DDL from a business/error/fatal callback: MySQL DDL can implicitly commit its transaction.
            if ($allow_schema === false) { return false; }
            require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $table = self::table(); $charset = $wpdb->get_charset_collate();
            dbDelta("CREATE TABLE $table (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                reference varchar(24) NOT NULL,
                fingerprint char(64) NOT NULL,
                module varchar(24) NOT NULL,
                severity varchar(10) NOT NULL,
                code varchar(80) NOT NULL,
                route varchar(200) NOT NULL DEFAULT '',
                details text NOT NULL,
                occurrences int unsigned NOT NULL DEFAULT 1,
                first_at datetime NOT NULL,
                last_at datetime NOT NULL,
                PRIMARY KEY (id),
                KEY last_at (last_at),
                KEY module_severity (module,severity),
                KEY fingerprint (fingerprint)
            ) $charset;");
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) { return false; }
            update_option('wsm_error_reports_schema', self::VERSION, false);
        }
        self::$ready = true;
        if (!wp_next_scheduled('wsm_error_reports_cleanup')) { wp_schedule_event(time()+3600, 'daily', 'wsm_error_reports_cleanup'); }
        return true;
        } finally { self::$installing=false; }
    }
    public static function modules() {
        return array('sms'=>'پیامک','auth'=>'ورود و ثبت‌نام','membership'=>'تعرفه و عضویت','athletes'=>'ورزشکاران','portal'=>'پورتال ورزشکار','shop'=>'فروشگاه و سفارش','finance'=>'پرداخت و امور مالی','attendance'=>'تردد','settings'=>'تنظیمات','sync'=>'همگام‌سازی','browser'=>'مرورگر','server'=>'سرور افزونه');
    }
    public static function route($value) {
        // Route templates only: no query strings, phone numbers, IDs, arbitrary slugs or JWTs.
        $path = explode('?', is_scalar($value)?(string)$value:'')[0];
        $path = preg_replace('~^.*?/wsm/v1/~', '', $path);
        $words = array('access-list','accounts','activate','activity','activity-log','app-init','archive','athlete-portal','athlete-support','athlete-test','attendance','attendance-from-zkteco','audit','auth','avatar','barcode','batch-html','bootstrap','bridge','buffet','bulk','bulk-status','cancel','cards','cash-removal','categories','change-password','charge','checkout','client','club','collections','config','contact','copy','count','coupon','coupons','credit','customers','dashboard','debt','debtors','delete','delivery-callback','devices','diagnostics','draw','error-reports','expenses','expiring','extend','finance','forgot-request','forgot-verify','freeze','gateway-checkout','handshake','history','html','image','import','inbox','invoice','invoices','ip','label','list','log','login','logout','manual','me','members','membership','membership-reservations','memberships','messages','operations','order','orders','otp','otp-request','otp-verify','overview','paid','pair','pair-token','participants','payment','payments','payroll','phonebook','plans','portal','portal-reviews','pos','print','product','products','profile','pull','quick-replies','raffle','raffles','read','recharge','recipients','recovery','refresh','refund','refund-accounts','refund-preview','register','reminders','renew','reports','request','reset','resolve','runtime','sales','save','search-members','security','send','session','settings','shop','sms','sports','staff','state','status','statuses','stock','store-customers','support','sync','sync-membership','tariffs','test','time','training','transactions','unblock','update','update-check','users','validate','verify','void','wallet','wallet-adjustment','wallet-members','wallet-orders');
        $out=array(); foreach (explode('/', trim($path, '/')) as $part) { if ($part==='')continue; $out[]=in_array($part,$words,true)?$part:':item'; if(count($out)>=8)break; }
        return substr('/'.implode('/',$out),0,200);
    }
    public static function module($route) {
        if (preg_match('~sms~',$route))return 'sms';
        if (preg_match('~auth|register|otp|login|password~',$route))return 'auth';
        if (preg_match('~membership|tariff|plans|renew~',$route))return 'membership';
        if (preg_match('~wallet|finance|payment|invoice|checkout|debt|pos~',$route))return 'finance';
        if (preg_match('~attendance~',$route))return 'attendance';
        if (preg_match('~shop|orders|products|buffet|stock|customers~',$route))return 'shop';
        if (preg_match('~members~',$route))return 'athletes';
        if (preg_match('~settings|security|devices~',$route))return 'settings';
        if (preg_match('~sync~',$route))return 'sync';
        return strpos($route,'portal')!==false?'portal':'server';
    }
    public static function safe_code($value) {
        $code=is_scalar($value)?(string)$value:'';
        // Restrict error codes to short machine labels, never arbitrary returned text/identifiers.
        return preg_match('/\A[a-zA-Z][a-zA-Z0-9_]{1,70}\z/D',$code)&&!preg_match('/[0-9]{4,}/',$code)?strtolower($code):'unclassified_error';
    }
    public static function record($module,$severity,$code,$context=array()) {
        if(self::$busy)return false; self::$busy=true;
        try {
            if(!self::install(false))return false;
            global $wpdb;
            $module=array_key_exists($module,self::modules())?$module:'server';
            $severity=in_array($severity,array('info','warning','error','critical'),true)?$severity:'error';
            $code=self::safe_code($code);$route=self::route($context['route']??'');
            $safe=array('origin'=>in_array($context['origin']??'',array('php','rest','browser','sms','http','woo','mail'),true)?$context['origin']:'php');
            if(self::$request_reference===null)self::$request_reference=bin2hex(random_bytes(8));
            $safe['request_reference']=self::$request_reference;
            foreach(array('http_status','provider_code','line','column','php_type') as $k)if(isset($context[$k])&&is_numeric($context[$k]))$safe[$k]=max(-1000,min(10000000,(int)$context[$k]));
            if(isset($context['kind'])&&in_array($context['kind'],array('type_error','reference_error','syntax_error','undefined_property','not_a_function','chunk_load','other','out_of_memory','undefined_variable','undefined_array_key','undefined_function','invalid_argument_type','null_property','file_not_found','division_by_zero'),true))$safe['kind']=$context['kind'];
            foreach(array('operation','outcome','stage','transport','reason','mode','source') as $k)if(isset($context[$k]))$safe[$k]=self::safe_code($context[$k]);
            if(isset($context['reference'])&&preg_match('/\A[a-f0-9]{12,24}\z/D',(string)$context['reference']))$safe['flow_reference']=$context['reference'];
            if(isset($context['file'])) { $f=self::plugin_file($context['file']);if($f!=='')$safe['file']=$f; }
            if(isset($context['client_at'])) { $t=strtotime((string)$context['client_at']);if($t&&abs(time()-$t)<86400)$safe['client_at']=gmdate('c',$t); }
            if($code!=='php_fatal_error'&&($safe['kind']??'')!=='out_of_memory'&&class_exists('WSM_Diagnostic_Engine')){try{$safe=array_merge($safe,WSM_Diagnostic_Engine::capture($safe['origin'],$context));}catch(Throwable $ignored){/* Do not interrupt business or error reporting. */}}
            $details=wp_json_encode($safe);$group=$safe;unset($group['client_at']);$fingerprint=hash('sha256',$module.'|'.$severity.'|'.$code.'|'.$route.'|'.wp_json_encode($group));
            $now=gmdate('Y-m-d H:i:s');$table=self::table();
            $id=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE fingerprint=%s AND last_at >= %s ORDER BY id DESC LIMIT 1",$fingerprint,gmdate('Y-m-d H:i:s',time()-60)));
            if($id){$wpdb->query($wpdb->prepare("UPDATE $table SET occurrences=occurrences+1,last_at=%s WHERE id=%d",$now,$id));return true;}
            try{$reference=bin2hex(random_bytes(8));}catch(Throwable $e){return false;}
            $ok=$wpdb->insert($table,array('reference'=>$reference,'fingerprint'=>$fingerprint,'module'=>$module,'severity'=>$severity,'code'=>$code,'route'=>$route,'details'=>$details,'occurrences'=>1,'first_at'=>$now,'last_at'=>$now));
            if($ok!==false)self::cleanup();
            return $ok!==false;
        } catch(Throwable $e) { return false; } finally {self::$busy=false;}
    }
    private static function plugin_file($file) {
        $file=str_replace('\\','/',(string)$file);$root=str_replace('\\','/',dirname(__DIR__)).'/';
        if(strpos($file,$root)===0)$file=substr($file,strlen($root));
        else { $at=strpos($file,'/wp-store-manager/');if($at!==false)$file=substr($file,$at+18);else return ''; }
        return preg_match('~\A(?:includes/|wsm-app/|templates/)?[a-zA-Z0-9_./-]+\.(?:php|js|html|css|woff2|png|svg|json)\z~D',$file)&&strpos($file,'..')===false?substr($file,0,180):'';
    }
    private static function php_location($file) {
        $route=self::route(isset($_SERVER['REQUEST_URI'])&&is_string($_SERVER['REQUEST_URI'])?$_SERVER['REQUEST_URI']:'');$module=self::module($route);
        if($module==='server'){
            if(strpos($file,'sms')!==false)$module='sms';
            elseif(preg_match('/wallet|finance|invoice|gateway|payment/',$file))$module='finance';
            elseif(strpos($file,'club')!==false)$module='athletes';
            elseif(preg_match('/order|product|customer|storefront/',$file))$module='shop';
            elseif(preg_match('/admin|settings|permission|security/',$file))$module='settings';
        }
        return array($module,$route);
    }
    private static function php_kind($message) {
        $message=strtolower((string)$message);
        $patterns=array('out_of_memory'=>'/allowed memory|out of memory/','undefined_variable'=>'/undefined variable/','undefined_array_key'=>'/undefined (array key|index|offset)/','undefined_function'=>'/undefined function|undefined method/','invalid_argument_type'=>'/typeerror|must be of type|must be an instance/','null_property'=>'/on null|property.*non-object/','file_not_found'=>'/failed to open stream|failed opening required/','division_by_zero'=>'/division by zero/');
        foreach($patterns as $kind=>$pattern)if(preg_match($pattern,$message))return $kind;return 'other';
    }
    public static function php_error($number,$message,$file,$line) {
        list($module,$route)=self::php_location($file);
        if((error_reporting()&$number)!==0&&self::plugin_file($file)!=='')self::record($module,in_array($number,array(E_USER_ERROR,E_RECOVERABLE_ERROR),true)?'critical':'warning','php_runtime_error',array('origin'=>'php','route'=>$route,'file'=>$file,'line'=>$line,'php_type'=>$number,'kind'=>self::php_kind($message)));
        if(is_callable(self::$previous))return call_user_func(self::$previous,$number,$message,$file,$line);
        return false; // Preserve PHP/WordPress error handling and output behavior.
    }
    public static function shutdown() {
        self::$reserve=null;$e=error_get_last();
        if($e)list($module,$route)=self::php_location($e['file']);
        if($e&&in_array($e['type'],array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR),true)&&self::plugin_file($e['file'])!=='')self::record($module,'critical','php_fatal_error',array('origin'=>'php','route'=>$route,'file'=>$e['file'],'line'=>$e['line'],'php_type'=>$e['type'],'kind'=>self::php_kind($e['message'])));
    }
    public static function rest_result($response,$server,$request) {
        $route=(string)$request->get_route();
        if((strpos($route,'/wsm/v1/')!==0&&strpos($route,'/wc/store/')!==0&&strpos($route,'/wc/v3/')!==0)||strpos($route,'/diagnostics/')!==false)return $response;
        $status=method_exists($response,'get_status')?(int)$response->get_status():200;
        $data=method_exists($response,'get_data')?$response->get_data():array();
        if($status>=400||(is_array($data)&&isset($data['ok'])&&$data['ok']===false))self::record(self::module($route),$status>=500?'error':'warning',is_array($data)?($data['code']??'rest_request_failed'):'rest_request_failed',array('origin'=>'rest','route'=>$route,'http_status'=>$status,'operation'=>strtolower($request->get_method())));
        // Batch sync can return HTTP 200 with failed items. Do not copy any payload/item data.
        if(is_array($data)&&isset($data['results'])&&is_array($data['results']))foreach($data['results'] as $item)if(is_array($item)&&(($item['ok']??null)===false||($item['success']??null)===false||($item['status']??'')==='failed')){self::record('sync','warning','sync_item_failed',array('origin'=>'rest','route'=>$route));break;}
        return $response;
    }
    public static function http_result($response,$context,$class,$args,$url) {
        if($context!=='response')return;
        $failed=is_wp_error($response)||wp_remote_retrieve_response_code($response)>=400;if(!$failed)return;
        $own=false;foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,16) as $frame)if(!empty($frame['file'])&&self::plugin_file($frame['file'])!==''&&strpos($frame['file'],'class-error-reports.php')===false){$own=true;break;}
        if($own)self::record('server','error',is_wp_error($response)?'outbound_transport_failed':'outbound_http_failed',array('origin'=>'http','http_status'=>is_wp_error($response)?0:wp_remote_retrieve_response_code($response)));
    }
    public static function mail_failed($error) {self::record('server','warning','email_delivery_failed',array('origin'=>'mail'));}
    public static function checkout_validation($data,$errors) {
        if(is_wp_error($errors)&&method_exists($errors,'get_error_codes'))foreach(array_slice($errors->get_error_codes(),0,10) as $code)self::record('shop','warning',$code,array('origin'=>'woo','route'=>'/shop/checkout','stage'=>'validation'));
    }
    public static function order_failed($order_id) {self::record('shop','error','order_payment_failed',array('origin'=>'woo','operation'=>'payment'));}
    public static function sms($code,$context=array()) {
        $outcome=$context['outcome']??'unknown';
        self::record('sms',$outcome==='accepted'?'info':($outcome==='unknown'?'warning':'error'),$code,array_merge($context,array('origin'=>'sms')));
    }
    public static function registration($stage,$outcome,$reference) {
        self::sms('registration_sms_'.$outcome,array('stage'=>$stage,'outcome'=>$outcome,'operation'=>'registration','reference'=>$reference));
    }
    public static function cleanup() {
        if(!self::install(false))return;global $wpdb;$table=self::table();
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE last_at < %s",gmdate('Y-m-d H:i:s',time()-30*86400)));
        $cutoff=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table ORDER BY id DESC LIMIT 1 OFFSET %d",self::MAX_ROWS-1));
        if($cutoff)$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE id < %d",$cutoff));
    }
    public static function routes() {
        register_rest_route('wsm/v1','/diagnostics/reports',array('methods'=>'GET','callback'=>array(__CLASS__,'reports'),'permission_callback'=>array(__CLASS__,'admin_permission')));
        register_rest_route('wsm/v1','/diagnostics/client',array('methods'=>'POST','callback'=>array(__CLASS__,'client'),'permission_callback'=>'__return_true'));
    }
    public static function admin_permission($request) {
        if(get_current_user_id()>0){return current_user_can('manage_options')&&wp_verify_nonce((string)$request->get_header('x-wp-nonce'),'wp_rest')?true:new WP_Error('wsm_diagnostics_forbidden','فقط مدیر مجاز به مشاهدهٔ گزارش‌ها است.',array('status'=>403));}
        if(!class_exists('WSM_Permissions'))return new WP_Error('wsm_diagnostics_forbidden','نشست مدیر لازم است.',array('status'=>403));
        $checked=WSM_Permissions::check_request($request);if(is_wp_error($checked))return $checked;if($checked!==true)return new WP_Error('wsm_diagnostics_forbidden','دسترسی مجاز نیست.',array('status'=>403));
        $d=WSM_Permissions::current_device();
        return $d&&WSM_Permissions::is_wordpress_admin_user((int)$d->user_id)&&WSM_Devices::device_can($d,'users.super_admin.assign')?true:new WP_Error('wsm_diagnostics_forbidden','فقط مدیر کل می‌تواند گزارش خطاها را ببیند.',array('status'=>403));
    }
    // Anonymous telemetry is deliberately untrusted, tiny, rate-limited and cannot read reports.
    private static function quota($key,$limit) {
        $key='wsm_diag_'.substr(hash_hmac('sha256',$key,wp_salt('auth')),0,32);$lock=$key.'_lock';
        if(!add_option($lock,time(),'','no')){if(time()-(int)get_option($lock,0)>30)delete_option($lock);return false;}
        try{$n=(int)get_transient($key);if($n>=$limit)return false;return set_transient($key,$n+1,3600)!==false;}finally{delete_option($lock);}
    }
    public static function client($request) {
        if(strlen((string)$request->get_body())>4096)return new WP_Error('wsm_diagnostics_size','گزارش بیش از حد بزرگ است.',array('status'=>413));
        $origin=(string)$request->get_header('origin');$home=wp_parse_url(home_url());
        if($origin!==''){$o=wp_parse_url($origin);if(!is_array($o)||strtolower($o['host']??'')!==strtolower($home['host']??'')||($o['scheme']??'')!==($home['scheme']??'')||($o['port']??null)!==($home['port']??null))return new WP_Error('wsm_diagnostics_origin','مبدأ گزارش مجاز نیست.',array('status'=>403));}
        $b=$request->get_json_params();$codes=array('javascript_error','unhandled_rejection','resource_failed','network_failed','browser_http_failed','console_error');
        if(!is_array($b)||!in_array($b['code']??'', $codes,true))return new WP_Error('wsm_diagnostics_fields','ساختار گزارش معتبر نیست.',array('status'=>400));
        $ip=isset($_SERVER['REMOTE_ADDR'])?(string)$_SERVER['REMOTE_ADDR']:'unknown';
        if(!self::quota('global:'.gmdate('YmdH'),300)||!self::quota($ip.':'.gmdate('YmdH'),20))return new WP_Error('wsm_diagnostics_rate','سقف ثبت گزارش مرورگر پر شده است.',array('status'=>429));
        $c=array('origin'=>'browser','route'=>self::route($b['route']??''));
        foreach(array('line','column','http_status') as $k)if(isset($b[$k])&&is_numeric($b[$k]))$c[$k]=(int)$b[$k];
        if(isset($b['file'])&&is_string($b['file']))$c['file']=substr($b['file'],0,250);
        if(isset($b['client_at'])&&is_string($b['client_at']))$c['client_at']=substr($b['client_at'],0,30);
        $surface=in_array($b['surface']??'',array('portal','shop','browser'),true)?$b['surface']:'browser';
        if(in_array($b['method']??'',array('GET','POST','PUT','PATCH','DELETE','HEAD','OPTIONS'),true))$c['operation']=strtolower($b['method']);
        if(isset($b['kind']))$c['kind']=is_string($b['kind'])?$b['kind']:'other';
        $module=$c['route']!=='/'?self::module($c['route']):$surface;if($module==='server')$module=$surface;
        return self::record($module,'warning',$b['code'],$c)?array('ok'=>true):new WP_Error('wsm_diagnostics_unavailable','ثبت گزارش ممکن نشد.',array('status'=>503));
    }
    public static function explanation($code,$context) {
        if(isset($context['provider_code'])&&class_exists('WSM_SMS')&&WSM_SMS::error_text((int)$context['provider_code'])!=='خطای ناشناخته')return 'پاسخ پنل پیامک: '.WSM_SMS::error_text((int)$context['provider_code']).'؛ پذیرش درخواست با تحویل به گوشی یکسان نیست.';
        if(isset($context['kind'])){ $kinds=array('out_of_memory'=>'حافظهٔ مجاز PHP تمام شده است.','undefined_variable'=>'متغیر تعریف‌نشده در کد استفاده شده است.','undefined_array_key'=>'کلید ناموجود آرایه خوانده شده است.','undefined_function'=>'تابع یا متد فراخوانی‌شده در دسترس نیست.','invalid_argument_type'=>'نوع دادهٔ ورودی با نوع مورد انتظار کد سازگار نیست.','null_property'=>'کد تلاش کرده ویژگی مقداری تهی را بخواند.','file_not_found'=>'فایل لازم برای اجرا باز نشده است.','division_by_zero'=>'تقسیم بر صفر در اجرا رخ داده است.','undefined_property'=>'مرورگر تلاش کرده ویژگی مقداری تعریف‌نشده یا تهی را بخواند.','not_a_function'=>'مرورگر مقداری را که تابع نیست فراخوانی کرده است.','chunk_load'=>'بارگذاری بخشی از کد برنامه در مرورگر ناموفق بوده است.','type_error'=>'نوع داده در عملیات مرورگر سازگار نیست.','reference_error'=>'یک نام یا متغیر در مرورگر در دسترس نیست.','syntax_error'=>'مرورگر خطای نحوی در اجرای کد گزارش کرده است.');if(isset($kinds[$context['kind']]))return $kinds[$context['kind']].' محل رخداد و کد فنی را در جزئیات بررسی کنید.'; }
        if(isset($context['reason'])){ $reasons=array('service_disabled'=>'سرویس پیامک خاموش است.','credentials_incomplete'=>'اعتبارنامهٔ سرویس پیامک کامل نیست.','service_disabled_and_incomplete'=>'سرویس خاموش است و اعتبارنامه هم کامل نیست.','invalid_destination'=>'مقصد پیامک معتبر نیست.','password_unavailable'=>'رمز سرویس قابل خواندن نیست.','challenge_persistence_failed'=>'ذخیرهٔ امن کد تأیید انجام نشد.');if(isset($reasons[$context['reason']]))return $reasons[$context['reason']]; }
        $map=array('php_runtime_error'=>'هشدار زمان اجرای PHP در فایل افزونه؛ نام فایل و شمارهٔ خط در جزئیات آمده است. متن خام برای جلوگیری از افشای اطلاعات ذخیره نمی‌شود.','php_fatal_error'=>'خطای بحرانی PHP در فایل افزونه؛ ممکن است اجرای درخواست متوقف شده باشد.','javascript_error'=>'خطای اجرای جاوااسکریپت در مرورگر؛ گزارش کاربر است، نه تأیید مستقل سرور.','unhandled_rejection'=>'یک عملیات ناهمگام مرورگر بدون مدیریت خطا رد شد.','resource_failed'=>'بارگذاری یک فایل در مرورگر ناموفق بود.','network_failed'=>'مرورگر پاسخ HTTP قابل استفاده دریافت نکرد؛ درخواست ممکن است به سرور رسیده باشد. این گزارش به‌تنهایی علت شبکه، CORS یا نتیجهٔ عملیات سرور را مشخص نمی‌کند.','browser_http_failed'=>'مرورگر برای درخواست افزونه پاسخ HTTP ناموفق دریافت کرده است.','console_error'=>'برنامه در کنسول مرورگر خطا ثبت کرده است؛ متن خام کنسول عمداً جمع‌آوری نمی‌شود.','sms_transport_failed'=>'اتصال سرور به پنل پیامک ناموفق بود؛ نتیجهٔ ارسال نامشخص است، نه رد قطعی.','sms_preflight_failed'=>'ارسال پیامک پیش از تماس با سرویس متوقف شد؛ پیکربندی یا مقصد باید بررسی شود.','registration_sms_requested'=>'درخواست پیامک ثبت‌نام دریافت شد؛ نتیجهٔ ارسال در رخدادهای همین درخواست ثبت می‌شود.', 'registration_sms_accepted'=>'درخواست پیامک ثبت‌نام به مرحلهٔ پذیرش سرویس رسیده است؛ تحویل گوشی هنوز تأیید نشده.','registration_sms_unknown'=>'درخواست پیامک ثبت‌نام نتیجهٔ قطعی از سرویس نگرفته است.','registration_sms_rejected'=>'سرویس، پیامک ثبت‌نام را نپذیرفته است.','registration_sms_not_sent'=>'درخواست پیامک ثبت‌نام ارسال نشده است.','sms_provider_accepted'=>'سرویس پیامک درخواست را پذیرفته است؛ این گزارش تحویل به گوشی نیست.','sms_provider_rejected'=>'سرویس پیامک درخواست را رد کرد؛ کد سرویس را در جزئیات بررسی کنید.','sms_provider_unknown'=>'پاسخ سرویس پیامک برای اثبات پذیرش کافی نبود.','order_payment_failed'=>'وضعیت پرداخت یک سفارش فروشگاه به ناموفق تغییر کرد؛ سفارش و درگاه باید توسط مدیر بررسی شود.','sync_item_failed'=>'حداقل یک مورد در پاسخ همگام‌سازی ناموفق گزارش شد.','email_delivery_failed'=>'وردپرس خطای ارسال ایمیل گزارش کرده است.');
        if(isset($map[$code]))return $map[$code];
        $status=(int)($context['http_status']??0);
        return $status>=500?'سرور در اجرای درخواست خطا داد؛ کد خطا و مسیر را برای بررسی فنی ارسال کنید.':($status===403?'دسترسی درخواست رد شده؛ نشست، مجوز یا امضای درخواست باید بررسی شود.':($status===429?'درخواست به محدودیت تعداد مجاز رسیده است.':'عملیات افزونه با نتیجهٔ ناموفق گزارش شد؛ کد و محل خطا در جزئیات آمده است.'));
    }
    public static function categories() {
        return array('sms'=>'ارسال و پاسخ پیامک','limits'=>'محدودیت تعداد درخواست','access'=>'دسترسی و نشست','network'=>'اتصال و بارگذاری','runtime'=>'اجرای کد','operation'=>'عملیات و سایر موارد');
    }
    private static function category_rules() {
        // Same fixed rules build SQL and classify exported reports: no user-controlled SQL fragments.
        return array('limits'=>array('rate_limited','rate_limit','too_many'),'access'=>array('unauthorized','forbidden','nonce','permission','expired','signature'),'network'=>array('transport_failed','network_failed','resource_failed'),'runtime'=>array('php_runtime','php_fatal','javascript_error','unhandled_rejection','console_error'),'sms'=>array('sms_'));
    }
    public static function guidance($code,$context) {
        $category='operation';foreach(self::category_rules() as $key=>$needles){foreach($needles as $needle){if(strpos($code,$needle)!==false){$category=$key;break 2;}}}
        $tips=array(
            'sms'=>array('این رخداد مربوط به مسیر ارسال یا پاسخ سرویس پیامک است.','HTTP 200 به معنی پذیرش یا تحویل پیامک نیست؛ خط یا پنل را بدون مقایسهٔ مسیر موفق، مقصر قطعی نمی‌دانیم.','کد سرویس، حالت ارسال و گزارش‌های هم‌درخواست را مقایسه کنید؛ برای رفع مشکل، ارسال‌های پیاپی و پرهزینه انجام ندهید.'),
            'limits'=>array('درخواست با محدودیت تعداد یا فاصلهٔ تلاش مرتبط است.','این رخداد به‌تنهایی خرابی سرویس پیامک یا اشتباه‌بودن رمز را ثابت نمی‌کند.','تا پایان مهلت صبر کنید؛ زمان و کد پیگیری را برای پشتیبانی بفرستید. محدودیت‌ها را برای تست خاموش نکنید.'),
            'access'=>array('نشست، مجوز یا اعتبار درخواست نیازمند بررسی است.','نبود مجوز به‌تنهایی نشانهٔ نفوذ یا خرابی حساب نیست.','یک بار ورود مجدد انجام دهید؛ در صورت تکرار، مدیر مجوز حساب و دستگاه را بررسی کند.'),
            'network'=>array('ارتباط یا بارگذاری پاسخ قابل استفاده نداشته است.','ممکن است عملیات سمت سرور اجرا شده باشد؛ نتیجهٔ پرداخت یا ارسال از این رخداد معلوم نیست.','پیش از تکرار عملیات مالی یا پیامکی، وضعیت ثبت‌شدهٔ آن را بررسی کنید؛ سپس اتصال و نسخهٔ برنامه بررسی شود.'),
            'runtime'=>array('خطای اجرای کد یا مرورگر ثبت شده است.','گزارش مرورگر قابل جعل است؛ محل پیشنهادی کد الزاماً علت ریشه‌ای نیست.','JSON رخداد و نتیجهٔ بررسی امن را همراه همین نسخهٔ افزونه برای پشتیبانی ارسال کنید.'),
            'operation'=>array('یک رخداد عملیاتی ثبت شده است؛ شرح و شدت آن را با هم بخوانید.','هر رخداد اطلاع‌رسانی، خطا یا شکست عملیات نیست.','کد، مسیر و زمان را همراه گزارش کامل برای پشتیبانی بفرستید؛ بدون شاهد، تنظیمات حساس را تغییر ندهید.')
        );
        $t=$tips[$category];
        if(isset($context['provider_code'])&&(string)$context['provider_code']==='11'&&$category==='sms')$t[2]='کد ۱۱ سرویس ثبت شده؛ معنی آن باید با همان وب‌سرویس و حالت ارسال تطبیق داده شود. مسیر سالم دیگر سایت را با همین مسیر مقایسه کنید؛ ردشدن را فقط به خط نسبت ندهید.';
        return array('category'=>$category,'category_title'=>self::categories()[$category],'observed'=>$t[0],'not_proven'=>$t[1],'action'=>$t[2]);
    }
    private static function category_sql() {
        global $wpdb;$sql='CASE';foreach(self::category_rules() as $key=>$needles){$conditions=array();foreach($needles as $needle)$conditions[]=$wpdb->prepare('code LIKE %s','%'.$wpdb->esc_like($needle).'%');$sql.=' WHEN ('.implode(' OR ',$conditions).") THEN '".$key."'";}return $sql." ELSE 'operation' END";
    }
    public static function reports($request) {
        if(!self::install(false))return new WP_Error('wsm_diagnostics_db','ذخیره‌ساز گزارش‌ها آماده نیست.',array('status'=>503));
        global $wpdb;$table=self::table();$where=array('1=1');$args=array();
        foreach(array('module','severity') as $k){$raw=$request->get_param($k);if($raw!==null&&!is_string($raw))return new WP_Error('wsm_diagnostics_filter','فیلتر نامعتبر است.',array('status'=>400));$v=(string)$raw;$allowed=$k==='module'?array_keys(self::modules()):array('info','warning','error','critical');if($v!==''){if(!in_array($v,$allowed,true))return new WP_Error('wsm_diagnostics_filter','فیلتر نامعتبر است.',array('status'=>400));$where[]="$k=%s";$args[]=$v;}}
        $category=$request->get_param('category');
        if($category!==null&&(!is_string($category)||($category!==''&&!isset(self::categories()[$category]))))return new WP_Error('wsm_diagnostics_filter','دستهٔ مشکل معتبر نیست.',array('status'=>400));
        if($category){$where[]='('.self::category_sql().')=%s';$args[]=$category;}
        $from=$request->get_param('from');$to=$request->get_param('to');
        if(is_string($from)&&is_string($to)&&$from!==''&&$to!==''&&$from>$to)return new WP_Error('wsm_diagnostics_date','تاریخ شروع نباید بعد از تاریخ پایان باشد.',array('status'=>400));
        foreach(array('from','to') as $key){$raw=$request->get_param($key);if($raw!==null&&!is_string($raw))return new WP_Error('wsm_diagnostics_date','تاریخ نامعتبر است.',array('status'=>400));$v=(string)$raw;if($v==='')continue;if(!preg_match('/\A\d{4}-\d{2}-\d{2}\z/D',$v))return new WP_Error('wsm_diagnostics_date','تاریخ باید YYYY-MM-DD باشد.',array('status'=>400));try{$dt=new DateTimeImmutable($v.' 00:00:00',new DateTimeZone('Asia/Tehran'));if($dt->format('Y-m-d')!==$v)throw new Exception();if($key==='to')$dt=$dt->modify('+1 day');$dt=$dt->setTimezone(new DateTimeZone('UTC'));$where[]='last_at'.($key==='from'?'>=%s':'<%s');$args[]=$dt->format('Y-m-d H:i:s');}catch(Throwable $e){return new WP_Error('wsm_diagnostics_date','تاریخ نامعتبر است.',array('status'=>400));}}
        $before=absint($request->get_param('before'));if($before){$where[]='id < %d';$args[]=$before;}
        $sql="SELECT * FROM $table WHERE ".implode(' AND ',$where).' ORDER BY id DESC LIMIT 26';
        $wpdb->last_error='';$rows=$wpdb->get_results($args?$wpdb->prepare($sql,$args):$sql,ARRAY_A);
        if($wpdb->last_error!=='')return new WP_Error('wsm_diagnostics_db','خواندن گزارش‌ها انجام نشد.',array('status'=>503));
        $more=count((array)$rows)>25;$rows=array_slice((array)$rows,0,25);$items=array();
        foreach($rows as $row){$ctx=json_decode($row['details'],true);$ctx=is_array($ctx)?$ctx:array();$items[]=array('id'=>(int)$row['id'],'reference'=>$row['reference'],'module'=>$row['module'],'module_title'=>self::modules()[$row['module']]??$row['module'],'severity'=>$row['severity'],'code'=>$row['code'],'route'=>$row['route'],'occurrences'=>(int)$row['occurrences'],'first_at'=>$row['first_at'].'Z','last_at'=>$row['last_at'].'Z','context'=>$ctx,'diagnosis'=>self::diagnosis($row['code'],$ctx,$row['route']),'guidance'=>self::guidance($row['code'],$ctx),'explanation'=>self::explanation($row['code'],$ctx));}
        return array('items'=>$items,'next_before'=>$more?(int)end($rows)['id']:0,'categories'=>self::categories(),'filters'=>array('from'=>(string)$from,'to'=>(string)$to,'category'=>(string)$category,'date_basis'=>'last_at','calendar'=>'jalali','timezone'=>'Asia/Tehran'),'modules'=>self::modules(),'timezone'=>'Asia/Tehran','retention_days'=>30,'max_rows'=>self::MAX_ROWS,'coverage'=>'گزارش از زمان نصب فعال است؛ خطاهای قبل از نصب، خارج از اجرای افزونه، خطاهای مهارشدهٔ بدون رویداد و گزارش‌های ارسال‌نشدهٔ مرورگر ممکن است موجود نباشند.');
    }
    private static function diagnosis($code,$context,$route) {
        if(!class_exists('WSM_Diagnostic_Engine'))return null;
        try{return WSM_Diagnostic_Engine::analyze($code,$context,$route);}catch(Throwable $ignored){return array('confidence'=>'unknown','finding'=>'تحلیل فنی در این درخواست در دسترس نیست.');}
    }
    public static function read_only_recent() {
        // No install(), DDL, cron scheduling, counters, logging, cleanup or option writes in the scanner.
        if(get_option('wsm_error_reports_schema')!==self::VERSION)return array('status'=>'unavailable','items'=>array());
        global $wpdb;$table=self::table();$wpdb->last_error='';
        $rows=$wpdb->get_results("SELECT * FROM $table ORDER BY id DESC LIMIT 25",ARRAY_A);
        if($wpdb->last_error!=='')return array('status'=>'read_failed','items'=>array());
        $items=array();foreach(array_slice((array)$rows,0,25) as $row){$ctx=json_decode($row['details'],true);$ctx=is_array($ctx)?$ctx:array();$items[]=array('reference'=>$row['reference'],'code'=>$row['code'],'module'=>$row['module'],'severity'=>$row['severity'],'route'=>$row['route'],'first_at'=>$row['first_at'].'Z','last_at'=>$row['last_at'].'Z','occurrences'=>(int)$row['occurrences'],'context'=>$ctx,'guidance'=>self::guidance($row['code'],$ctx),'explanation'=>self::explanation($row['code'],$ctx),'diagnosis'=>self::diagnosis($row['code'],$ctx,$row['route']));}
        foreach($items as $i=>$item){$items[$i]['related_reports']=array();foreach($items as $j=>$other){if($i===$j)continue;foreach(array('flow_reference','request_reference') as $key){$value=$item['context'][$key]??'';if(is_string($value)&&preg_match('/\A[a-f0-9]{12,24}\z/D',$value)&&$value===($other['context'][$key]??null)){$items[$i]['related_reports'][]=array('reference'=>$other['reference'],'code'=>$other['code'],'basis'=>$key,'causality_proven'=>false);break;}}}}
        return array('status'=>'ok','limit'=>25,'items'=>array_slice($items,0,25));
    }
    public static function admin_script($hook) {
        if(strpos((string)$hook,'wsm')===false)return;
        wp_enqueue_script('wsm-error-reporter',plugins_url('wsm-app/diagnostics.js',dirname(__DIR__).'/wp-store-manager.php'),array(),'2.1.0',false);
        wp_add_inline_script('wsm-error-reporter','window.WSM_DiagnosticsConfig='.wp_json_encode(array('api'=>rest_url('wsm/v1/'),'surface'=>'browser','nonce'=>wp_create_nonce('wp_rest'))).';','before');
    }
    public static function storefront_script() {
        if(!(function_exists('is_woocommerce')&&(is_woocommerce()||is_cart()||is_checkout()||is_account_page())))return;
        $url=plugins_url('wsm-app/diagnostics.js',dirname(__DIR__).'/wp-store-manager.php');
        wp_enqueue_script('wsm-error-reporter',$url,array(),'2.1.0',false);
        wp_add_inline_script('wsm-error-reporter','window.WSM_DiagnosticsConfig='.wp_json_encode(array('api'=>rest_url('wsm/v1/'),'surface'=>'shop')).';','before');
    }
}
