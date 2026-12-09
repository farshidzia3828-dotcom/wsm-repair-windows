<?php
if (!defined('ABSPATH')) { exit; }

/** Plugin-owned encrypted provider snapshots. No outbound requests, business writes or theme execution.
 * The owner requested theme-independent integration. OTP is captured once on an administrator visit
 * (or an authorized theme switch while the old theme is still loaded). Other provider sources are
 * pinned only by explicit nonce-protected admin action; no alert/consent toggle is changed.
 */
class WSM_Service_Portability {
    const OPTION = 'wsm_service_profiles_v1';
    const LOCK = 'wsm_service_profiles_write_lock';

    public static function boot() {
        add_action('admin_init', array(__CLASS__, 'admin_init'), 20);
        add_action('switch_theme', array(__CLASS__, 'before_theme_departure'), 10, 3);
        add_action('admin_menu', array(__CLASS__, 'menu'), 80);
    }

    private static function records() {
        $value=get_option(self::OPTION,array());
        return is_array($value)?$value:array('athlete_otp'=>array('invalid'=>true),'sms_text'=>array('invalid'=>true));
    }

    /** null means no selection; invalid selected profiles fail closed, never rediscover another account. */
    private static function read($kind) {
        $records=self::records();
        if(!array_key_exists($kind,$records))return null;
        $r=$records[$kind];
        if(!is_array($r)||($r['version']??0)!==1||!is_string($r['encrypted']??null)||!class_exists('WSM_Crypto'))return array('ready'=>false);
        try{$plain=WSM_Crypto::decrypt($r['encrypted']);}catch(Throwable $ignored){return array('ready'=>false);}
        $data=is_string($plain)?json_decode($plain,true):null;
        if(!is_array($data)||($data['kind']??'')!==$kind)return array('ready'=>false);
        foreach(array('username','password') as $key)if(!is_string($data[$key]??null)||trim($data[$key])==='')return array('ready'=>false);
        if($kind==='athlete_otp') {
            if(!is_string($data['bodyId']??null)||!preg_match('/^[1-9][0-9]{0,14}$/D',$data['bodyId']))return array('ready'=>false);
        } elseif(!is_string($data['from']??null)||!preg_match('/^\+?[0-9]{3,100}$/D',$data['from']))return array('ready'=>false);
        $data['ready']=true;return $data;
    }

    public static function otp_config() { return self::read('athlete_otp'); }

    /** Called only after the existing explicit manual-mode check. Does not change enable/consent flags. */
    public static function text_config($stored) {
        $data=self::read('sms_text');
        if($data===null)return null;
        if(empty($data['ready']))return array('mode'=>'auto','enabled'=>$stored['enabled']??0,'_effective_source'=>'none');
        $stored['username']=$data['username'];$stored['_password_plain']=$data['password'];$stored['from']=$data['from'];
        if(isset($data['admin_mobile']))$stored['admin_mobile']=$data['admin_mobile'];
        $stored['_effective_source']='plugin';$stored['_portable_profile']=true;return $stored;
    }

    public static function status() {
        $records=self::records();$out=array();
        foreach(array('athlete_otp','sms_text') as $kind) {
            $r=$records[$kind]??array();$data=self::read($kind);
            $out[$kind]=array('saved'=>$data!==null,'ready'=>is_array($data)&&!empty($data['ready']),
                'saved_at'=>is_array($r)?(int)($r['saved_at']??0):0);
        }
        return $out;
    }

    /** Encrypt the entire credential tuple, not only password; use no-autoload options and read-back. */
    private static function store($kind,$data,$only_if_absent=false) {
        if(!in_array($kind,array('athlete_otp','sms_text'),true)||!class_exists('WSM_Crypto'))return false;
        $data['kind']=$kind;unset($data['ready']);
        $json=json_encode($data);if(!is_string($json))return false;
        try{$encrypted=WSM_Crypto::encrypt($json);}catch(Throwable $ignored){return false;}
        if(!is_string($encrypted)||$encrypted==='')return false;
        if(!add_option(self::LOCK,time(),'','no')) {
            if(time()-(int)get_option(self::LOCK,0)>30)delete_option(self::LOCK);
            if(!add_option(self::LOCK,time(),'','no'))return false;
        }
        try {
            $records=self::records();
            if($only_if_absent&&array_key_exists($kind,$records))return !empty(self::read($kind)['ready']);
            $records[$kind]=array('version'=>1,'encrypted'=>$encrypted,'saved_at'=>time());
            update_option(self::OPTION,$records,false);
            $saved=get_option(self::OPTION,array());
            return is_array($saved)&&($saved[$kind]['encrypted']??null)===$encrypted&&!empty(self::read($kind)['ready']);
        } catch(Throwable $ignored) {return false;} finally {delete_option(self::LOCK);}
    }

    private static function digits($value) {
        return strtr((string)$value,array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
    }

    private static function theme_candidate($old_theme_confirmed=false) {
        if(!$old_theme_confirmed&&(!function_exists('get_template')||get_template()!=='digikala'||!function_exists('prk_option')))return null;
        $o=get_option('prk_option',array());
        if(!is_array($o)||!in_array($o['chose_panel_sms']??'melipayamak',array('','melipayamak'),true))return null;
        foreach(array('gateway_sms_username','gateway_sms_password','gateway_sms_pattern_code') as $k)if(!is_scalar($o[$k]??null))return null;
        $user=trim((string)$o['gateway_sms_username']);$password=html_entity_decode((string)$o['gateway_sms_password'],ENT_QUOTES,'UTF-8');$id=self::digits(trim((string)$o['gateway_sms_pattern_code']));
        if($user===''||$password===''||strlen($user)>191||strlen($password)>512||!preg_match('/^[1-9][0-9]{0,14}$/D',$id))return null;
        return array('username'=>$user,'password'=>$password,'bodyId'=>$id);
    }

    public static function capture_otp($replace=false,$old_theme_confirmed=false) {
        if(!current_user_can('manage_options'))return false;
        if(!$replace&&self::otp_config()!==null)return !empty(self::otp_config()['ready']);
        $data=self::theme_candidate($old_theme_confirmed);
        return is_array($data)&&self::store('athlete_otp',$data,!$replace);
    }

    public static function before_theme_departure($name,$new_theme,$old_theme) {
        if(!current_user_can('manage_options')||!is_object($old_theme)||!method_exists($old_theme,'get_template')||$old_theme->get_template()!=='digikala')return;
        self::capture_otp(false,true);
    }

    /** The sole mutation entry: admin capability plus CSRF nonce for all posted configuration changes. */
    public static function admin_init() {
        if(!current_user_can('manage_options'))return;
        if(!isset($_POST['wsm_portability_action'])) { self::capture_otp();return; }
        check_admin_referer('wsm_service_portability');
        $action=is_scalar($_POST['wsm_portability_action'])?sanitize_key(wp_unslash($_POST['wsm_portability_action'])):'';
        $ok=false;
        if($action==='import_otp')$ok=self::capture_otp(true);
        elseif($action==='pin_text'&&class_exists('WSM_SMS')) {
            $c=WSM_SMS::effective_config();
            $user=$c['username']??'';$password=$c['_password_plain']??null;
            if($password===null&&!empty($c['password_enc'])&&class_exists('WSM_Crypto'))$password=WSM_Crypto::decrypt($c['password_enc']);
            $from=$c['from']??'';
            if(is_string($user)&&trim($user)!==''&&is_string($password)&&$password!==''&&is_string($from)&&preg_match('/^\+?[0-9]{3,100}$/D',$from)) {
                $ok=self::store('sms_text',array('username'=>$user,'password'=>$password,'from'=>$from,'admin_mobile'=>is_scalar($c['admin_mobile']??'')?(string)($c['admin_mobile']??''):''));
            }
        } elseif($action==='save_otp'||$action==='save_text') {
            $kind=$action==='save_otp'?'athlete_otp':'sms_text';$old=self::read($kind);$data=array();$valid=true;
            foreach(array('username','password',$kind==='athlete_otp'?'bodyId':'from') as $key) {
                $raw=$_POST[$key]??'';
                if(!is_scalar($raw)){$valid=false;break;}
                $value=(string)wp_unslash($raw);
                if($key!=='password')$value=trim($value);
                if($value==='')$value=is_array($old)&&!empty($old['ready'])?($old[$key]??''):'';
                if($key==='bodyId')$value=self::digits($value);
                if($value===''||strlen($value)>($key==='username'?191:512)){$valid=false;break;}
                $data[$key]=$value;
            }
            if($valid&&$kind==='athlete_otp'&&!preg_match('/^[1-9][0-9]{0,14}$/D',$data['bodyId']))$valid=false;
            if($valid&&$kind==='sms_text'&&!preg_match('/^\+?[0-9]{3,100}$/D',$data['from']))$valid=false;
            if($valid&&$kind==='sms_text')$data['admin_mobile']=is_array($old)&&isset($old['admin_mobile'])?$old['admin_mobile']:'';
            if($valid)$ok=self::store($kind,$data);
        }
        $GLOBALS['wsm_portability_notice']=$ok?'saved':'failed';
    }

    public static function menu() {
        add_submenu_page('wsm','استقلال اتصال‌ها از قالب','استقلال از قالب','manage_options','wsm-portability',array(__CLASS__,'page'));
    }

    private static function form_start($action) {
        echo '<form method="post" style="margin:16px 0">';wp_nonce_field('wsm_service_portability');
        echo '<input type="hidden" name="wsm_portability_action" value="'.esc_attr($action).'">';
    }

    public static function page() {
        if(!current_user_can('manage_options')){wp_die('این بخش فقط برای مدیر کل مجاز است.');return;}
        $status=self::status();
        echo '<div class="wrap" dir="rtl"><h1>استقلال اتصال‌ها از قالب</h1><p>اطلاعات این صفحه رمزنگاری‌شده در تنظیمات خود افزونه نگهداری می‌شود؛ تعویض یا حذف فایل‌های قالب آن‌ها را حذف نمی‌کند. این صفحه هیچ پیامکی ارسال نمی‌کند.</p>';
        if(isset($GLOBALS['wsm_portability_notice']))echo '<div class="notice '.($GLOBALS['wsm_portability_notice']==='saved'?'notice-success':'notice-error').'"><p>'.($GLOBALS['wsm_portability_notice']==='saved'?'ذخیره و بازخوانی امن تأیید شد.':'ذخیره تأیید نشد؛ تنظیمات، دسترسی رمزنگاری و قابلیت نوشتن را بررسی کنید.').'</p></div>';
        foreach(array('athlete_otp'=>'کد ثبت‌نام و ورود پیامکی ورزشکار','sms_text'=>'اطلاعات سرویس پیامک‌های متنی عمومی') as $kind=>$label) {
            $st=$status[$kind];echo '<section style="background:#fff;color:#1d2327;padding:18px;margin:18px 0;max-width:850px;border:1px solid #ccd0d4"><h2>'.esc_html($label).'</h2><p role="status">'.($st['ready']?'تنظیمات مستقل ذخیره شده و قابل خواندن است.':($st['saved']?'نسخهٔ ذخیره‌شده قابل خواندن نیست؛ ارسال این مسیر متوقف می‌شود تا اصلاح کنید.':'هنوز نسخهٔ مستقل ذخیره نشده است.')).'</p>';
            if($kind==='athlete_otp')echo '<p>در اولین مراجعهٔ مدیر، پترن معتبر قالب دیجی‌کالا یک بار امن ذخیره می‌شود. بعد از تعویض قالب، کد ورزشکار همچنان با همان پترن کار می‌کند؛ تغییر تنظیمات قالب آن را خودکار بازنویسی نمی‌کند.</p>';
            else echo '<p>این گزینه تنها مشخصات اتصال را مستقل می‌کند؛ مجوز خط، پترنِ هر پیام، رضایت عضو و کلید روشن/خاموش پیام‌ها را تغییر نمی‌دهد. در حالت «دستی» تنظیمات دستی موجود اولویت دارند. حالت «خودکار» از این نسخهٔ مستقل استفاده می‌کند.</p>';
            self::form_start($kind==='athlete_otp'?'import_otp':'pin_text');echo '<button class="button" type="submit">'.($kind==='athlete_otp'?'دریافت مجدد پترن از قالب فعال':'ثبت مستقل مشخصات اتصال فعلی پیامک').'</button></form>';
            self::form_start($kind==='athlete_otp'?'save_otp':'save_text');
            echo '<p>برای تغییر سرویس، فیلدهای زیر را وارد کنید. فیلد خالی، مقدار معتبر قبلی را نگه می‌دارد. اطلاعات ذخیره‌شده در صفحه نمایش داده نمی‌شوند.</p>';
            foreach(array('username'=>'نام کاربری ملی‌پیامک','password'=>'رمز / کلید سرویس',$kind==='athlete_otp'?'bodyId':'from'=>$kind==='athlete_otp'?'شناسهٔ پترن ورودِ یک‌متغیره':'شمارهٔ خط مجاز ارسال متن') as $name=>$title)echo '<p><label>'.esc_html($title).'<br><input style="width:min(100%,420px)" dir="ltr" type="'.($name==='password'?'password':'text').'" name="'.esc_attr($name).'" autocomplete="off" value=""></label></p>';
            echo '<button class="button button-primary" type="submit">ذخیرهٔ امن مستقل از قالب</button></form></section>';
        }
        echo '<p>تغییر کلیدهای امنیتی وردپرس (AUTH salts)، انتقال به سایت دیگر یا حذف تنظیمات افزونه ممکن است نیاز به ورود مجدد اطلاعات داشته باشد. استقلال از قالب به معنی تضمین تحویل پیامک نیست.</p></div>';
    }
}
