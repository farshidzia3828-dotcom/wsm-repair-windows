<?php
/** Read-only support diagnostics. No code execution, repair, external requests or business writes. */
if (!defined('ABSPATH')) { exit; }
class WSM_Diagnostic_Engine {
    const RELEASE = '2.3.0.99-diagnostic-engine-r1';
    private static $map = null;
    private static $map_id = null;
    private static $hashes = array();
    private static function root() { return dirname(__DIR__); }
    private static function map() {
        if (self::$map !== null) return self::$map;
        $p=self::root().'/includes/diagnostics-map.json';
        if(!is_readable($p)||filesize($p)>4000000)return self::$map=array();
        $text=file_get_contents($p);$m=json_decode($text,true);
        if(!is_array($m)||($m['schema']??0)!==1||($m['release']??'')!==self::RELEASE||!is_array($m['files']??null)||!count($m['files'])||count($m['files'])>1000||!is_array($m['codes']??null)||!is_array($m['routes']??null))return self::$map=array();
        foreach($m['files'] as $entry)if(!is_array($entry)||!is_string($entry['sha256']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$entry['sha256'])||!is_array($entry['symbols']??null))return self::$map=array();
        self::$map_id=hash('sha256',$text);return self::$map=$m;
    }
    private static function path($relative) {
        if(!is_string($relative)||!preg_match('~\A[a-zA-Z0-9_@.\-/]+\z~D',$relative)||strpos($relative,'..')!==false||substr($relative,0,1)==='/')return false;
        $real=realpath(self::root().'/'.$relative);$root=realpath(self::root());
        return $real&&$root&&strpos($real,$root.DIRECTORY_SEPARATOR)===0&&is_file($real)?$real:false;
    }
    private static function digest($file) {
        if(array_key_exists($file,self::$hashes))return self::$hashes[$file];
        $p=self::path($file);return self::$hashes[$file]=$p&&is_readable($p)&&filesize($p)<=8000000?hash_file('sha256',$p):null;
    }
    public static function routes() {
        register_rest_route('wsm/v1','/diagnostics/scan',array('methods'=>'GET','callback'=>array(__CLASS__,'scan'),'permission_callback'=>array('WSM_Error_Reports','admin_permission')));
    }
    public static function receipt() {
        self::map();return array('release'=>self::RELEASE,'map_id'=>self::$map_id);
    }
    // Called only from trusted server collectors; never from anonymous browser-supplied context.
    public static function capture($origin,$context) {
        $out=array('artifact'=>self::receipt());$trace=array();
        if($origin!=='browser')foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,20) as $f){
            $file=isset($f['file'])?self::relative($f['file']):'';
            if(!$file||in_array($file,array('includes/class-error-reports.php','includes/class-diagnostic-engine.php'),true))continue;
            $trace[]=array('file'=>$file,'line'=>max(1,(int)($f['line']??1)),'file_sha256'=>self::digest($file));
            if(count($trace)>=8)break;
        }
        if($trace)$out['plugin_trace']=$trace;
        $file=isset($context['file'])?self::relative($context['file']):'';
        if($file&&$origin!=='browser')$out['event_file_sha256']=self::digest($file);
        return $out;
    }
    private static function relative($file) {
        if(!is_string($file))return '';$file=str_replace('\\','/',$file);$root=str_replace('\\','/',self::root()).'/';
        if(strpos($file,$root)===0)$file=substr($file,strlen($root));
        elseif(strpos($file,'/wp-store-manager/')!==false)$file=substr($file,strpos($file,'/wp-store-manager/')+18);
        else return '';
        return self::path($file)?$file:'';
    }
    private static function location($file,$line,$basis,$verified=false) {
        $m=self::map();$line=(int)$line;$entry=$m['files'][$file]??null;if(!$entry||$line<1)return null;
        $symbol=null;foreach(($entry['symbols']??array()) as $s)if($line>=$s['start']&&$line<=$s['end']){if($symbol===null||$s['end']-$s['start']<$symbol['end']-$symbol['start'])$symbol=$s;}
        return array('file'=>$file,'line'=>$line,'symbol'=>$symbol?$symbol['name']:null,'basis'=>$basis,'disk_revision_aligned'=>$verified,'runtime_bytecode_verified'=>false,'symbol_basis'=>$verified?'matching_disk_release_map_not_bytecode_attestation':'current_source_candidate_only','current_file_sha256'=>self::digest($file),'expected_file_sha256'=>$entry['sha256']);
    }
    public static function analyze($code,$context,$route='') {
        $m=self::map();$locations=array();$same=!empty($context['artifact']['map_id'])&&$context['artifact']['map_id']===self::$map_id;
        $origin=$context['origin']??'unknown';$file=$context['file']??'';$line=$context['line']??0;
        if(is_string($file)&&isset($m['files'][$file])&&is_numeric($line)){
            $verified=$origin==='php'&&$same&&!empty($context['event_file_sha256'])&&$context['event_file_sha256']===$m['files'][$file]['sha256']&&self::digest($file)===$m['files'][$file]['sha256'];
            $loc=self::location($file,$line,$origin==='browser'?'untrusted_browser_report':'recorded_runtime_location',$verified);if($loc)$locations[]=$loc;
        }
        // Exact error-code emit sites are search results, never a claim about the original call stack/root cause.
        foreach(array_slice($m['codes'][$code]??array(),0,8) as $candidate){$loc=self::location($candidate['file'],$candidate['line'],'static_error_code_emit_candidate',false);if($loc)$locations[]=$loc;}
        foreach(array_slice($context['plugin_trace']??array(),0,8) as $f){if(!is_array($f)||!isset($m['files'][$f['file']??'']))continue;$verified=$same&&!empty($f['file_sha256'])&&$f['file_sha256']===$m['files'][$f['file']]['sha256']&&self::digest($f['file'])===$f['file_sha256'];$loc=self::location($f['file'],$f['line']??0,'server_collector_call_site_not_root_cause',$verified);if($loc)$locations[]=$loc;}
        $matched_routes=0;foreach(($m['routes']??array()) as $candidate){if($route!==''&&$route===WSM_Error_Reports::route($candidate['route'])){$loc=self::location($candidate['file'],$candidate['line'],'static_route_handler_candidate_not_execution_proof',false);if($loc)$locations[]=$loc;if(++$matched_routes>=4)break;}}
        $finding='علت ریشه‌ای با شواهد موجود مشخص نیست.';$confidence='unknown';$hypotheses=array();$next=array('همین JSON و فایل ZIP همان نسخهٔ افزونه را ارسال کنید؛ رمز، OTP، APIKey یا اطلاعات پرداخت نفرستید.');
        if(preg_match('/rate_limited|otp_locked|login_locked|cooldown/',$code)){
            $finding='یک محافظ سهمیه، فاصلهٔ ارسال یا قفل ورود درخواست را رد کرده است؛ این کد به‌تنهایی خرابی برنامه را ثابت نمی‌کند.';$confidence='code_indicates_guard';$next[]='نوع عملیات، زمان رخداد و وضعیت تست موقت را بررسی کنید؛ قفل کد/رمز اشتباه مستقل از سهمیهٔ تست است.';
        }elseif($code==='network_failed'||$code==='outbound_transport_failed'){
            $finding='پاسخ HTTP قابل استفاده دریافت نشده؛ رسیدن درخواست و اجرای عملیات در سرور نامعلوم است.';$confidence='symptom_only';$hypotheses=array('قطع یا کندی شبکه، timeout، CORS یا پاسخ مسدودشده ممکن است دخیل باشند؛ تأیید نشده‌اند.');$next[]='پیش از تکرار عملیات مالی، وضعیت واقعی آن را بررسی کنید؛ status و زمان همان درخواست در Network و لاگ سرور لازم است.';
        }elseif(isset($context['provider_code'])){
            $finding='کد پاسخ پنل پیامک ثبت شده است؛ علت داخلی پنل یا تحویل به گوشی از این گزارش قابل اثبات نیست.';$confidence='provider_response_only';$next[]='مرجع و زمان رخداد را با گزارش پنل پیامک مقایسه کنید؛ صرف HTTP200 یا پذیرش، تحویل را ثابت نمی‌کند.';
        }elseif($origin==='php'){
            $finding='خطا یا هشدار زمان اجرای PHP ثبت شده؛ محل رخداد با علت بالادستی یکی نیست.';$confidence='runtime_symptom';$hypotheses=array('دادهٔ غیرمنتظره، مسیر اجرای ناقص یا ناسازگاری نسخه‌ها باید با کد و ورودی بی‌خطر بازتولید شوند.');
        }elseif(preg_match('/store_failed|lookup_failed|persistence|db_failed/',$code)){
            $finding='یک مرحلهٔ خواندن یا ذخیره‌سازی ناموفق گزارش شده؛ علت DB/مجوز/قفل هنوز تعیین نشده است.';$confidence='operation_failed';$next[]='لاگ خطای پایگاه داده با حذف داده‌های شخصی و تنظیمات دسترسی لازم است؛ اسکن حاضر نوشتن در DB را آزمایش نمی‌کند.';
        }elseif(in_array((int)($context['http_status']??0),array(401,403),true)){
            $finding='درخواست از نظر نشست، امضا یا دسترسی رد شده است؛ علت دقیق را فقط کد و شاهد همان درخواست مشخص می‌کند.';$confidence='http_status_only';
        }
        return array('engine_version'=>1,'evidence_source'=>$origin==='browser'?'untrusted_client':'server_collector','release_at_event'=>$context['artifact']??null,'current_artifact'=>self::receipt(),'same_release_as_event'=>$same,'finding'=>$finding,'confidence'=>$confidence,'hypotheses'=>$hypotheses,'locations'=>array_slice($locations,0,18),'next_steps'=>$next,'unknowns'=>array('آرگومان‌ها، بدنهٔ درخواست، متن خام خطا و داده‌های شخصی عمداً جمع‌آوری نشده‌اند.','برای رخداد قدیمی بدون شناسهٔ نسخه یا مرورگر بدون شاهد مستقل، تطبیق خط و علت قطعی تأیید نمی‌شود.','محل صدور کد خطا یا فریم جمع‌آوری گزارش الزاماً محل باگ اصلی نیست.'));
    }
    public static function scan($request=null) {
        $start=microtime(true);$map=self::map();$checks=array();$counts=array('matched'=>0,'changed'=>0,'missing'=>0,'unreadable'=>0,'skipped'=>0);$bytes=0;
        foreach(($map['files']??array()) as $file=>$entry){
            if(microtime(true)-$start>5||$bytes>64000000){$counts['skipped']++;continue;}
            $p=self::path($file);
            if(!$p){$counts['missing']++;$checks[]=array('id'=>'file_missing','status'=>'warning','file'=>$file,'evidence'=>'reference_manifest','detail'=>'فایل مبنا موجود نیست یا مسیر آن خارج از افزونه است.');continue;}
            if(!is_readable($p)||filesize($p)>8000000){$counts['unreadable']++;$checks[]=array('id'=>'file_unreadable','status'=>'unknown','file'=>$file);continue;}
            if($bytes+filesize($p)>64000000){$counts['skipped']++;continue;}
            $bytes+=filesize($p);$hash=self::digest($file);
            if($hash!==$entry['sha256']){$counts['changed']++;$checks[]=array('id'=>'file_changed','status'=>'warning','file'=>$file,'expected_sha256'=>$entry['sha256'],'actual_sha256'=>$hash,'detail'=>'با بستهٔ مرجع متفاوت است؛ تغییر مجاز، نصب ناقص یا ادغام نسخه‌ها ممکن است. این شاهدِ بدافزار یا علت قطعی رخداد نیست.');}else $counts['matched']++;
        }
        if(!$map)$checks[]=array('id'=>'manifest_unavailable','status'=>'unknown','detail'=>'نقشهٔ مرجع معتبر در دسترس نیست؛ نتیجهٔ سلامت فایل‌ها نامعلوم است.');
        $checks[]=array('id'=>'php_version','status'=>version_compare(PHP_VERSION,'7.4','>=')?'pass':'warning','value'=>PHP_VERSION,'detail'=>'فقط شرط حداقل نسخه بررسی شد؛ سازگاری تمام مسیرهای اجرا تضمین نیست.');
        foreach(array('json','hash','openssl') as $extension)$checks[]=array('id'=>'extension_'.$extension,'status'=>extension_loaded($extension)?'pass':'warning');
        $checks[]=array('id'=>'woocommerce_loaded','status'=>defined('WC_VERSION')?'pass':'unknown','value'=>defined('WC_VERSION')?WC_VERSION:null,'detail'=>'نبودن ثابت در این درخواست، به‌تنهایی غیرفعال‌بودن ووکامرس را ثابت نمی‌کند.');
        $checks[]=array('id'=>'diagnostics_schema_flag','status'=>get_option('wsm_error_reports_schema')===WSM_Error_Reports::VERSION?'pass':'unknown','detail'=>'فقط پرچم schema خوانده شد؛ نه تعمیر جدول و نه تست نوشتن انجام شد.');
        $reports=class_exists('WSM_Error_Reports')?WSM_Error_Reports::read_only_recent():array('items'=>array());
        return array('report_format'=>'wsm-support-bundle-v1','read_only'=>true,'generated_at'=>gmdate('c'),'artifact'=>self::receipt(),'reference_type'=>'local_release_manifest_not_signed_attestation','environment'=>array('wordpress'=>isset($GLOBALS['wp_version'])?(string)$GLOBALS['wp_version']:null,'php'=>PHP_VERSION,'woocommerce'=>defined('WC_VERSION')?WC_VERSION:null),'integrity'=>array('counts'=>$counts,'bytes_read'=>$bytes,'complete'=>(bool)$map&&$counts['skipped']===0&&$counts['unreadable']===0,'scope'=>'فقط فایل‌های فهرست بستهٔ مرجع؛ فایل اضافه/افزونه‌های دیگر/DB تجاری/شبکه بررسی نمی‌شوند.'),'checks'=>array_slice($checks,0,120),'checks_truncated'=>count($checks)>120,'recent_reports'=>$reports,'limits'=>array('این موتور قواعد و جستجوی محلی است، نه ویرایشگر یا تضمین یافتن همهٔ باگ‌ها.','هیچ کد آزمون یا عملیات واقعی اجرا، پیامک ارسال، فایل ویرایش، صف sync یا تنظیمی ذخیره نمی‌شود.','هش فعلی فایل، وضعیت کد بارگذاری‌شده در OPcache یا نسخهٔ کش‌شده در گوشی را اثبات نمی‌کند.','اسکن محدود به۵ثانیه/۶۴MB و هر فایل۸MB است؛ نتیجهٔ ناقص صریحاً مشخص می‌شود.','ساختار نقشه مرجع محلی است؛ این بررسی امضای دیجیتال امنیتی یا اسکن بدافزار نیست.','هیچ فایل/مسیر دلخواه از ورودی کاربر خوانده نمی‌شود؛ متن کد یا مقادیر تنظیمات حساس صادر نمی‌شوند.'));
    }
}
add_action('rest_api_init',array('WSM_Diagnostic_Engine','routes'));
