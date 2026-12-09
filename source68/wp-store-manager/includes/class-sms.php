<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * آداپتر پیامک ملی‌پیامک برای فیلتر wsm_send_sms.
 *
 * حالت دستی در گزینهٔ wsm_sms ذخیره می‌شود و رمز افزونه فقط به‌صورت رمزنگاری‌شده (AES-256-GCM) نگه داشته می‌شود.
 * حالت خودکار فقط منبعی را می‌خواند که درگاه ملی‌پیامکِ انتخاب‌شده یا زیرشاخهٔ صریح melipayamak داشته باشد؛ خط فرستندهٔ خالی هرگز از فهرست خطوط حساب حدس زده نمی‌شود و در نبود منبع کامل به تنظیم دستیِ کامل برمی‌گردد.
 *
 * مستندات رسمی ملی‌پیامک:
 *  - ارسال ساده: POST فرم (form-urlencoded) به https://rest.payamak-panel.com/api/SendSMS/SendSMS
 *  - متن پیامک باید با عبارت «لغو11» تمام شود (الزام سازمان تنظیم مقررات).
 *  - نتیجهٔ ۱ یعنی موفق؛ کدهای ۰ تا ۱۸ و -108 تا -110 خطا هستند؛ عدد بزرگ (شناسهٔ پیامک) هم موفقیت است.
 */
class WSM_SMS {
    const OPTION   = 'wsm_sms';
    const ENDPOINT = 'https://rest.payamak-panel.com/api/SendSMS/SendSMS';
    const CREDIT_ENDPOINT = 'https://rest.payamak-panel.com/api/SendSMS/GetCredit';
    // Retained only for the offline harness preflight; automatic number lookup is intentionally disabled.
    const NUMBERS_ENDPOINT = 'https://rest.payamak-panel.com/api/SendSMS/GetUserNumbers';
    const SUFFIX   = 'لغو11';

    private static $theme_discovery_cache = null;
    private static $plugin_discovery_cache = null;
    private static $new_order_sms_suppression_depth = 0;
    private static $order_sms_scopes = array();
    private static $authentication_dispatch_depth = 0;
    private static $site_order_notification_depth = 0;

    /** Scope WSM's manager-order alert suppression to an internally created portal order. */
    public static function with_new_order_sms_suppressed($callback) {
        if (!is_callable($callback)) { return null; }
        self::$new_order_sms_suppression_depth++;
        self::$order_sms_scopes[]='club';
        try { return call_user_func($callback); }
        finally { array_pop(self::$order_sms_scopes); self::$new_order_sms_suppression_depth--; }
    }

    public static function boot() {
        if(class_exists('WSM_Service_Portability'))WSM_Service_Portability::boot();
        add_filter('wsm_send_sms', array(__CLASS__, 'send'), 10, 2);
        add_action('woocommerce_checkout_order_processed', array(__CLASS__, 'notify_new_order'), 10, 3);
        add_action('woocommerce_store_api_checkout_order_processed', array(__CLASS__, 'notify_store_api_order'), 10, 1);
        add_action('rest_api_init', array(__CLASS__, 'register_app_settings_routes'));
        add_action('rest_api_init', array(__CLASS__, 'register_admin_policy_routes'));
        add_filter('http_request_args', array(__CLASS__, 'filter_order_sms_http_args'), PHP_INT_MAX, 2);
        add_filter('pre_http_request', array(__CLASS__, 'block_order_sms_http'), PHP_INT_MAX, 3);
        foreach (array('woocommerce_new_order','woocommerce_update_order','woocommerce_payment_complete','woocommerce_order_status_changed','woocommerce_order_status_pending','woocommerce_order_status_processing','woocommerce_order_status_completed','woocommerce_order_status_on-hold','woocommerce_order_status_failed','woocommerce_order_status_cancelled') as $hook) {
            add_action($hook, array(__CLASS__, 'begin_order_sms_scope'), -100000, 1);
            add_action($hook, array(__CLASS__, 'end_order_sms_scope'), PHP_INT_MAX, 1);
        }
    }

    /** Optional extra WSM alert for ordinary site checkout only; the site's existing external sender is untouched. */
    public static function notify_new_order($order_id, $posted_data = array(), $order = null) {
        if (!is_object($order)) { $order=function_exists('wc_get_order')?wc_get_order((int)$order_id):null; }
        if (!$order || self::order_is_club($order) || self::club_sms_scope_active()) { return; }
        $settings=WSM_Util::settings();
        // Preserve the existing opt-in to avoid duplicating the site's already working SMS plugin.
        if (empty($settings['notify_new_order']) || !self::is_active()) { return; }
        $config=self::effective_config();$to=isset($config['admin_mobile'])?(string)$config['admin_mobile']:'';
        if ($to==='') { return; }
        $id=method_exists($order,'get_id')?(int)$order->get_id():(int)$order_id;if($id<1)return;
        // Classic checkout and Store API may notify the same order. Reserve once; unknown outcomes are not retried blindly.
        if (!add_option('wsm_site_order_sms_once_'.$id,array('status'=>'reserved','at'=>time()),'',false)) { return; }
        $message='سفارش جدید سایت #' . $order->get_order_number() . ' ثبت شد؛ مبلغ ' . $order->get_total() . ' ' . wsm_currency_symbol();
        self::$site_order_notification_depth++;self::$order_sms_scopes[]='site';
        try {
            $result=self::dispatch_to($message,$to,'site_order_alert');
            update_option('wsm_site_order_sms_once_'.$id,array('status'=>!empty($result['ok'])?'accepted':($result['provider_acceptance']??'unknown'),'at'=>time()),false);
        } finally { array_pop(self::$order_sms_scopes);self::$site_order_notification_depth--; }
    }

    public static function notify_store_api_order($order) {
        if(is_object($order)&&method_exists($order,'get_id'))self::notify_new_order((int)$order->get_id(),array(),$order);
    }

    /** Source is established by persisted order data, never by login role, URL, gateway alone, or recipient phone. */
    public static function order_is_club($order) {
        if(!is_object($order))return false;
        $via=method_exists($order,'get_created_via')?(string)$order->get_created_via():'';
        if($via==='wp-store-manager'||strpos($via,'wsm-')===0)return true;
        if(method_exists($order,'get_type')&&$order->get_type()==='wallet_topup')return true;
        if(method_exists($order,'get_meta')) {
            foreach(array('_wsm_is_portal_order','_wsm_invoice','_wsm_club_pos','_wsm_club_pos_debt','_wsm_wallet_member_id','_wsm_wallet_topup_uuid','_wsm_athlete_portal_member_id','_wsm_buffet_order_id','_wsm_buffet_uuid','_wsm_portal_shop_order','_wsm_athlete_portal_intent_id','_wsm_athlete_portal_intent_type') as $key) {
                $value=$order->get_meta($key,true);
                if($value!==''&&$value!==null&&!in_array($value,array(false,0,'0','no','false'),true))return true;
            }
            if($order->get_meta('_wsm_athlete_portal_gateway_id',true)==='athlete_portal_zarinpal')return true;
        }
        return method_exists($order,'get_payment_method')&&$order->get_payment_method()==='athlete_portal_zarinpal';
    }

    private static function club_sms_scope_active() {
        foreach(array_reverse(self::$order_sms_scopes) as $scope) {
            if($scope==='club')return true;
            if($scope==='site')return false;
        }
        return self::$new_order_sms_suppression_depth>0;
    }

    /** Order destinations only: do not apply this exclusion to login OTP or security alerts. */
    public static function order_recipient_is_admin($phone) {
        $normalize=static function($v){
            if(!is_scalar($v))return '';
            $v=strtr((string)$v,array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
            $v=preg_replace('/[^0-9+]/','',$v);
            if(preg_match('/^(?:\+98|0098|98)(9[0-9]{9})$/D',$v,$m))$v='0'.$m[1];
            if(preg_match('/^9[0-9]{9}$/D',$v))$v='0'.$v;
            return strlen($v)>=7?$v:'';
        };
        $candidate=$normalize($phone);if($candidate==='')return false;
        $config=self::effective_config();$numbers=array_merge(array($config['admin_mobile']??''),self::admin_sms_policy()['admin_numbers']);
        if(function_exists('get_users')&&function_exists('get_user_meta')) {
            $ids=array_merge((array)get_users(array('role'=>'administrator','fields'=>'ID','number'=>-1)),(array)get_users(array('meta_key'=>'wsm_app_role','meta_value'=>'super_admin','fields'=>'ID','number'=>-1)));
            foreach(array_unique(array_map('intval',$ids)) as $id)foreach(array('wsm_app_phone','billing_phone','phone','mobile','digits_phone_no') as $key)$numbers[]=get_user_meta($id,$key,true);
        }
        foreach($numbers as $number){$n=$normalize($number);if($n!==''&&hash_equals($n,$candidate))return true;}
        return false;
    }

    public static function admin_sms_policy() {
        $saved=get_option('wsm_admin_sms_policy',array());if(!is_array($saved))$saved=array();
        return array('enabled'=>isset($saved['enabled']) && in_array($saved['enabled'],array(true,1,'1'),true),
            'staff_otp_channel'=>isset($saved['staff_otp_channel']) && in_array($saved['staff_otp_channel'],array('auto','pattern','text'),true)?$saved['staff_otp_channel']:'auto',
            'admin_numbers'=>isset($saved['admin_numbers']) && is_array($saved['admin_numbers'])?array_values(array_filter($saved['admin_numbers'],'is_string')):array());
    }

    public static function admin_recipient_blocked($phone,$context='generic') {
        if(self::is_authentication_otp_context($context))return false;
        if($context==='site_order_alert' && self::$site_order_notification_depth>0 && !self::club_sms_scope_active())return false;
        return !self::admin_sms_policy()['enabled'] && self::order_recipient_is_admin($phone);
    }

    private static function admin_sms_blocked_result() {
        return array('ok'=>false,'status'=>'skipped','reason'=>'admin_sms_disabled','provider_acceptance'=>'not_sent','detail'=>'پیامک عملیات باشگاه به مدیر خاموش است؛ خرید عادی سایت و کد ورود مستقل‌اند.');
    }

    public static function register_admin_policy_routes() {
        register_rest_route('wsm/v1','/sms/admin-policy',array('methods'=>'GET,PUT','callback'=>array(__CLASS__,'app_admin_policy'),'permission_callback'=>array(__CLASS__,'app_config_permission')));
    }

    public static function app_admin_policy($request) {
        $device=WSM_Permissions::current_device();
        if(!$device || !WSM_Permissions::is_wordpress_admin_user((int)$device->user_id) || !WSM_Devices::device_can($device,'users.super_admin.assign'))return new WP_Error('wsm_admin_sms_forbidden','فقط حساب و دستگاه مدیرکل مجاز است.',array('status'=>403));
        $policy=self::admin_sms_policy();
        if(strtoupper((string)$request->get_method())==='PUT') {
            $body=$request->get_json_params();
            if(!is_array($body)||!$body||array_diff(array_keys($body),array('enabled','staff_otp_channel','admin_numbers')))return new WP_Error('wsm_admin_sms_value','فیلد سیاست پیامک مدیر نامعتبر است.',array('status'=>400));
            if(array_key_exists('enabled',$body)) {if(!is_bool($body['enabled']))return new WP_Error('wsm_admin_sms_value','وضعیت باید روشن/خاموش باشد.',array('status'=>400));$policy['enabled']=$body['enabled'];}
            if(array_key_exists('staff_otp_channel',$body)) {if(!is_string($body['staff_otp_channel'])||!in_array($body['staff_otp_channel'],array('auto','pattern','text'),true))return new WP_Error('wsm_admin_sms_value','مسیر کد ورود معتبر نیست.',array('status'=>400));$policy['staff_otp_channel']=$body['staff_otp_channel'];}
            if(array_key_exists('admin_numbers',$body)) {
                if(!is_array($body['admin_numbers'])||count($body['admin_numbers'])>10)return new WP_Error('wsm_admin_sms_value','حداکثر ده شمارهٔ مدیر مجاز است.',array('status'=>400));
                $numbers=array();foreach($body['admin_numbers'] as $number) {
                    if(!is_string($number))return new WP_Error('wsm_admin_sms_value','شمارهٔ مدیر معتبر نیست.',array('status'=>400));
                    $number=strtr(trim($number),array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
                    $number=preg_replace('/[\s()\-]/','',$number);if(preg_match('/^(?:\+98|0098|98)(9[0-9]{9})$/D',$number,$m))$number='0'.$m[1];
                    if(!preg_match('/^09[0-9]{9}$/D',$number))return new WP_Error('wsm_admin_sms_value','شمارهٔ موبایل مدیر معتبر نیست.',array('status'=>400));$numbers[]=$number;
                }
                $policy['admin_numbers']=array_values(array_unique($numbers));
            }
            update_option('wsm_admin_sms_policy',$policy,false);
            if(get_option('wsm_admin_sms_policy')!==$policy)return new WP_Error('wsm_admin_sms_save','ذخیرهٔ سیاست تأیید نشد.',array('status'=>503));
            WSM_Security::log('admin_sms_policy_changed','warning',(int)$device->id,'سیاست پیامک عملیاتی مدیر و مسیر OTP به‌روزرسانی شد؛ بدون ارسال آزمایشی.');
        }
        $pattern=self::athlete_theme_pattern_config('staff_login_otp');
        return $policy+array('login_channel_effective'=>is_array($pattern)?'pattern':'text','login_channel_ready'=>is_array($pattern)?!empty($pattern['ready']):self::is_configured(),'delivery_verified'=>false);
    }

    /** Catch ordinary WordPress HTTP senders invoked by Woo hooks for a WSM-owned order.
     * No removal of business/payment hooks, no global disabling of another SMS plugin.
     */
    public static function begin_order_sms_scope($order_id) {
        $order=is_object($order_id)?$order_id:(function_exists('wc_get_order')?wc_get_order($order_id):null);
        self::$order_sms_scopes[]=is_object($order)?(self::order_is_club($order)?'club':'site'):'unknown';
    }
    public static function end_order_sms_scope($ignored=null) {
        if(self::$order_sms_scopes)array_pop(self::$order_sms_scopes);
    }
    private static function order_sms_http_body($args,$url) {
        if(!self::club_sms_scope_active() || self::$authentication_dispatch_depth>0 || self::admin_sms_policy()['enabled'])return null;
        $parts=parse_url((string)$url);$host=strtolower($parts['host']??'');$path=$parts['path']??'';
        if(!in_array($host,array('rest.payamak-panel.com','api.payamak-panel.com'),true)||!preg_match('~/(?:api/)?(?:SendSMS|post)/~i',$path))return null;
        $body=$args['body']??null;
        if(is_string($body)) {if(substr(ltrim($body),0,1)==='{'){$body=json_decode($body,true);}else{$parsed=array();parse_str($body,$parsed);$body=$parsed;}}
        if(!is_array($body))return null;
        foreach(array('to','To','receptor','recipients','mobile','numbers') as $key)if(isset($body[$key])) {
            $raw=$body[$key];if(!is_string($raw)&&!is_array($raw))return null;
            $recipients=is_array($raw)?$raw:preg_split('/[,;\s]+/',trim($raw));$keep=array();$blocked=false;
            foreach($recipients as $number) {if(!is_scalar($number))return null;if(self::order_recipient_is_admin($number))$blocked=true;else $keep[]=(string)$number;}
            return $blocked?array('body'=>$body,'key'=>$key,'keep'=>$keep,'array'=>is_array($raw)):null;
        }
        return null;
    }
    public static function filter_order_sms_http_args($args,$url) {
        $parsed=self::order_sms_http_body($args,$url);if(!$parsed||!$parsed['keep'])return $args;
        $body=$parsed['body'];$body[$parsed['key']]=$parsed['array']?$parsed['keep']:implode(',',$parsed['keep']);
        $raw=$args['body'];$args['body']=is_array($raw)?$body:((substr(ltrim((string)$raw),0,1)==='{')?wp_json_encode($body):http_build_query($body,'','&'));
        return $args;
    }
    public static function block_order_sms_http($pre,$args,$url) {
        if($pre!==false)return $pre;
        $parsed=self::order_sms_http_body($args,$url);if(!$parsed||$parsed['keep'])return $pre;
        $origin='unknown';
        foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,18) as $frame) {
            $file=isset($frame['file'])?str_replace('\\','/',(string)$frame['file']):'';
            if(preg_match('~/(plugins|themes)/([A-Za-z0-9_-]+)/~',$file,$match) && $match[2]!=='wp-store-manager') {$origin=$match[1].'/'.$match[2];break;}
        }
        WSM_Security::log('admin_order_sms_blocked','info',0,'اعلان HTTP ملی‌پیامک به مدیر در چرخهٔ سفارش WSM متوقف شد؛ origin='.$origin.'؛ بدون ثبت متن، شماره یا اعتبارنامه.');
        return new WP_Error('wsm_admin_sms_disabled','اعلان سفارش WSM به مدیر طبق تنظیمات خاموش است.');
    }

    /** Raw, encrypted plugin settings. Theme credentials are resolved only for sending. */
    public static function config() {
        $cfg = get_option(self::OPTION, array());
        return is_array($cfg) ? $cfg : array();
    }

    private static function reset_discovery_cache() {
        self::$theme_discovery_cache = null;
        self::$plugin_discovery_cache = null;
    }

    /** Default to automatic provider discovery while preserving prior manual credentials as fallback. */
    private static function source_mode($config = null) {
        if (!is_array($config)) { $config = self::config(); }
        return isset($config['mode']) && $config['mode'] === 'manual' ? 'manual' : 'auto';
    }

    private static function password_value($config) {
        if (!is_array($config)) { return ''; }
        if (array_key_exists('_password_plain', $config) && is_scalar($config['_password_plain'])) {
            return (string) $config['_password_plain'];
        }
        if (!empty($config['password_enc']) && class_exists('WSM_Crypto')) {
            $password = WSM_Crypto::decrypt((string) $config['password_enc']);
            return is_string($password) ? $password : '';
        }
        return '';
    }

    /** Fingerprint the exact provider configuration tested, without storing the secret itself. */
    private static function test_fingerprint($config) {
        $parts = array(
            isset($config['_effective_source']) ? (string) $config['_effective_source'] : '',
            isset($config['username']) && is_scalar($config['username']) ? (string) $config['username'] : '',
            self::password_value($config),
            isset($config['from']) && is_scalar($config['from']) ? (string) $config['from'] : '',
            isset($config['admin_mobile']) && is_scalar($config['admin_mobile']) ? (string) $config['admin_mobile'] : '',
        );
        $payload = function_exists('wp_json_encode') ? wp_json_encode($parts) : json_encode($parts);
        if (!is_string($payload)) { $payload = serialize($parts); }
        return hash_hmac('sha256', $payload, wp_salt('auth'));
    }

    /** Username, password and sender are required for the MeliPayamak API. */
    private static function credentials_ready($config) {
        if (!is_array($config)) { return false; }
        $username = isset($config['username']) && is_scalar($config['username']) ? trim((string) $config['username']) : '';
        $from = isset($config['from']) && is_scalar($config['from']) ? trim((string) $config['from']) : '';
        return $username !== '' && $from !== '' && self::password_value($config) !== '';
    }

    /** Resolve effective SMS credentials without ever returning them from a public API response. */
    private static function resolve_config($stored = null, $theme = null, $log_fallback = true, $plugin = null) {
        if (!is_array($stored)) { $stored = self::config(); }
        $mode = self::source_mode($stored);
        if ($mode === 'manual') {
            $stored['_effective_source'] = 'manual';
            return $stored;
        }
        // Explicitly pinned provider profile survives theme/SMS-plugin changes; manual mode above still wins.
        if(class_exists('WSM_Service_Portability')) {
            $portable=WSM_Service_Portability::text_config($stored);
            if(is_array($portable))return $portable;
        }
        if (!is_array($plugin)) { $plugin = self::discover_plugin_sms_config(); }
        if (!is_array($theme)) {
            // Avoid a full theme-options scan for plugin-only installations unless the named target option exists.
            if (empty($plugin['complete']) || get_option('digit_melipayamak', null) !== null) {
                $theme = self::discover_theme_sms_config();
            }
        }
        $digit_source_selected = self::discovery_uses_digit_melipayamak($theme);
        if ($digit_source_selected && !empty($theme['complete']) && !empty($theme['credentials']) && is_array($theme['credentials'])) {
            $effective = $stored;
            $effective['username'] = (string) $theme['credentials']['username'];
            $effective['from'] = (string) $theme['credentials']['from'];
            $effective['_password_plain'] = (string) $theme['credentials']['password'];
            if ((!isset($effective['admin_mobile']) || !is_scalar($effective['admin_mobile']) || trim((string) $effective['admin_mobile']) === '') && !empty($theme['credentials']['admin_mobile'])) {
                $effective['admin_mobile'] = (string) $theme['credentials']['admin_mobile'];
            }
            $effective['_effective_source'] = 'theme';
            return $effective;
        }
        if ($digit_source_selected && !empty($theme['ambiguous'])) {
            if ($log_fallback) { self::log_discovery_fallback($plugin, $theme, false); }
            $stored['_effective_source'] = 'none';
            return $stored;
        }
        if (!$digit_source_selected && !empty($plugin['complete']) && !empty($plugin['credentials']) && is_array($plugin['credentials'])) {
            $effective = $stored;
            $effective['username'] = (string) $plugin['credentials']['username'];
            $effective['from'] = (string) $plugin['credentials']['from'];
            $effective['_password_plain'] = (string) $plugin['credentials']['password'];
            if ((!isset($effective['admin_mobile']) || !is_scalar($effective['admin_mobile']) || trim((string) $effective['admin_mobile']) === '') && !empty($plugin['credentials']['admin_mobile'])) {
                $effective['admin_mobile'] = (string) $plugin['credentials']['admin_mobile'];
            }
            $effective['_effective_source'] = 'plugin';
            return $effective;
        }
        if (is_array($theme) && !empty($theme['complete']) && !empty($theme['credentials']) && is_array($theme['credentials'])) {
            $effective = $stored;
            $effective['username'] = (string) $theme['credentials']['username'];
            $effective['from'] = (string) $theme['credentials']['from'];
            $effective['_password_plain'] = (string) $theme['credentials']['password'];
            if ((!isset($effective['admin_mobile']) || !is_scalar($effective['admin_mobile']) || trim((string) $effective['admin_mobile']) === '') && !empty($theme['credentials']['admin_mobile'])) {
                $effective['admin_mobile'] = (string) $theme['credentials']['admin_mobile'];
            }
            $effective['_effective_source'] = 'theme';
            return $effective;
        }
        $manual_ready = self::credentials_ready($stored);
        if ($log_fallback) { self::log_discovery_fallback($plugin, $theme, $manual_ready); }
        $stored['_effective_source'] = $manual_ready ? 'manual_fallback' : 'none';
        return $stored;
    }

    public static function effective_config() {
        return self::resolve_config();
    }

    /** Explicit administrator disable wins; otherwise complete discovered credentials enable SMS effectively. */
    private static function enabled_value($value) {
        if (is_bool($value)) { return $value; }
        if (is_int($value) || is_float($value)) { return (int) $value === 1; }
        if (is_string($value)) { return in_array(strtolower(trim($value)), array('1', 'true', 'yes', 'on'), true); }
        return false;
    }

    /** آیا هشدار پیامکی روشن است؟ */
    public static function is_enabled() {
        $c = self::config();
        if (array_key_exists('enabled', $c)) { return self::enabled_value($c['enabled']); }
        return self::credentials_ready(self::resolve_config($c, null, false));
    }

    /** Credentials are considered configured even when the optional manager destination is blank. */
    public static function is_configured() {
        return self::credentials_ready(self::effective_config());
    }

    /** Auth preflight must use the same channel as dispatch, not require a text sender for a pattern. */
    public static function is_configured_for_dispatch($context) {
        $pattern=self::athlete_theme_pattern_config($context);
        return is_array($pattern)?!empty($pattern['ready']):self::is_configured();
    }

    /** Exact integration with the inspected active Digikala parent theme; no broad option scan.
     * Pattern credentials stay server-side and separate from ordinary/manual alert configuration.
     */
    private static function athlete_theme_pattern_config($context) {
        // A complete free-text account does not prove OTP delivery; prefer the known login pattern.
        if(in_array($context,array('staff_login_otp','staff_recovery_otp'),true)) {
            $channel=self::admin_sms_policy()['staff_otp_channel'];if($channel==='text')return null;
            $pattern=self::athlete_theme_pattern_config('athlete_login_otp');
            if(is_array($pattern))return $pattern; // A selected but incomplete pattern fails closed: no blind text retry.
            if($channel==='pattern')return array('ready'=>false);
            return null;
        }
        if($context==='athlete_login_otp'&&class_exists('WSM_Service_Portability')) {
            $saved=WSM_Service_Portability::otp_config();
            if(is_array($saved)){$saved['_portable_profile']=true;return $saved;}
        }
        if ($context !== 'athlete_login_otp' || !function_exists('get_template') || get_template() !== 'digikala' || !function_exists('prk_option')) { return null; }
        $options=get_option('prk_option',array());
        if(!is_array($options)) { return null; }
        $provider=$options['chose_panel_sms']??'melipayamak';
        if($provider!=='' && $provider!=='melipayamak') { return null; }
        $pattern=$options['gateway_sms_pattern_code']??'';
        if(is_scalar($pattern) && trim((string)$pattern)==='') { return null; }
        $pattern=strtr(is_scalar($pattern)?trim((string)$pattern):'',array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
        $username=$options['gateway_sms_username']??'';$password=$options['gateway_sms_password']??'';
        $username=is_scalar($username)?trim((string)$username):'';
        // Match the inspected theme's password decoding; never decode it twice or store a copy.
        $password=is_scalar($password)?html_entity_decode((string)$password,ENT_QUOTES,'UTF-8'):'';
        return array('username'=>$username,'password'=>$password,'bodyId'=>$pattern,
            'ready'=>preg_match('/^[1-9][0-9]{0,14}$/D',$pattern)===1 && $username!=='' && $password!=='');
    }

    /** OTP-only pattern request. Never call the theme sender (it disables TLS verification),
     * never append a marketing footer to positional variables, and never retry via free text.
     */
    private static function dispatch_athlete_theme_pattern($text,$to,$pattern,$context='athlete_login_otp') {
        $context=self::diagnostic_context($context);
        $fields=array('mode'=>'auto','source'=>!empty($pattern['_portable_profile'])?'plugin':'theme','provider_acceptance'=>'not_sent','reason'=>!empty($pattern['_portable_profile'])?'portable_login_pattern':'theme_login_pattern');
        if(empty($pattern['ready'])) {
            $fields['reason']='theme_pattern_incomplete';self::log_dispatch_diagnostic('sms_dispatch_blocked',$context,$fields);
            return array('ok'=>false,'provider_acceptance'=>'not_sent','detail'=>'تنظیمات پترن ورود قالب کامل نیست.');
        }
        $digits=array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9');
        $phone=is_scalar($to)?preg_replace('/[^0-9+]/','',strtr((string)$to,$digits)):'';
        if(strpos($phone,'0098')===0 && strlen($phone)===14)$phone='0'.substr($phone,4);
        elseif(strpos($phone,'+98')===0 && strlen($phone)===13)$phone='0'.substr($phone,3);
        elseif(strpos($phone,'98')===0 && strlen($phone)===12)$phone='0'.substr($phone,2);
        $count=is_scalar($text)?preg_match_all('/(?<![0-9])([0-9]{6})(?![0-9])/',(string)$text,$codes):0;
        if(!preg_match('/^09[0-9]{9}$/D',$phone) || $count!==1) {
            $fields['reason']='theme_pattern_input_invalid';self::log_dispatch_diagnostic('sms_dispatch_invalid',$context,$fields);
            return array('ok'=>false,'provider_acceptance'=>'not_sent','detail'=>'شماره یا کد پترن ورود معتبر نیست.');
        }
        $body=http_build_query(array('username'=>$pattern['username'],'password'=>$pattern['password'],
            'to'=>$phone,'bodyId'=>$pattern['bodyId'],'text'=>$codes[1][0]),'','&');
        try {
            $res=wp_remote_post('https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber',array(
                'timeout'=>15,'redirection'=>0,'limit_response_size'=>8192,'sslverify'=>true,
                'headers'=>array('Content-Type'=>'application/x-www-form-urlencoded'),'body'=>$body));
        } catch(Throwable $ignored) {
            $fields['provider_acceptance']='unknown';$fields['transport_class']='unknown';
            self::log_dispatch_diagnostic('sms_provider_transport',$context,$fields);
            return array('ok'=>false,'provider_acceptance'=>'unknown','detail'=>'نتیجهٔ درخواست پترن مشخص نیست.');
        }
        if(is_wp_error($res)) {
            $fields['provider_acceptance']='unknown';$fields['transport_class']=self::transport_error_class($res);
            self::log_dispatch_diagnostic('sms_provider_transport',$context,$fields);
            return array('ok'=>false,'provider_acceptance'=>'unknown','detail'=>'نتیجهٔ درخواست پترن مشخص نیست.');
        }
        $http=(int)wp_remote_retrieve_response_code($res);$response=(string)wp_remote_retrieve_body($res);
        $parsed=self::parse_response($response);$outcome=$parsed['provider_acceptance']??'unknown';
        if($http!==200 && $outcome==='accepted')$outcome='unknown';
        $summary=self::provider_response_diagnostic_summary($response);
        $fields['provider_acceptance']=$outcome;$fields['http_status']=$http;
        $fields['provider_code']=$summary['provider_code']??null;$fields['response_shape']=$summary['response_shape']??'unknown';
        self::log_dispatch_diagnostic('sms_provider_response',$context,$fields);
        return array('ok'=>$http===200 && !empty($parsed['ok']) && $outcome==='accepted',
            'provider_acceptance'=>$outcome,'detail'=>$parsed['detail']??'پاسخ نامشخص سرویس',
            'provider_ref'=>$parsed['provider_ref']??'');
    }

    /** آیا هشدار هم روشن است و هم پیکربندی کامل؟ */
    public static function is_active() {
        return self::is_enabled() && self::is_configured();
    }

    /** Keep authentication OTP and direct athlete-portal messages available when ordinary alerts are off; credentials remain required. */
    public static function is_active_for_dispatch($context = 'generic') {
        $pattern=self::athlete_theme_pattern_config($context);
        if(is_array($pattern)) { return !empty($pattern['ready']); }
        $alert_independent = self::is_alert_independent_dispatch_context($context);
        return self::is_configured() && (self::is_enabled() || $alert_independent);
    }

    /** Restrict diagnostic labels to known OTP flows; never accept request data as a log label. */
    private static function diagnostic_context($context) {
        $context = is_scalar($context) ? sanitize_key((string) $context) : '';
        $allowed = array('generic', 'site_order_alert', 'otp', 'admin_alert', 'admin_test', 'staff_login_otp', 'staff_recovery_otp', 'athlete_login_otp', 'athlete_recovery_otp', 'athlete_portal_message', 'supplement_reminder');
        return in_array($context, $allowed, true) ? $context : 'generic';
    }

    /** PROTECTED FLOW: OTP dispatch remains independent of ordinary alert toggles when credentials are valid. */
    private static function is_authentication_otp_context($context) {
        return in_array(self::diagnostic_context($context), array('otp', 'staff_login_otp', 'staff_recovery_otp', 'athlete_login_otp', 'athlete_recovery_otp'), true);
    }

    /** PROTECTED FLOW: preserve working staff/athlete authentication SMS delivery semantics. */
    private static function is_alert_independent_dispatch_context($context) {
        $context = self::diagnostic_context($context);
        return self::is_authentication_otp_context($context) || $context === 'athlete_portal_message';
    }

    private static function is_otp_diagnostic_context($context) {
        return self::is_authentication_otp_context($context);
    }

    /** Boolean-only snapshot of effective settings; credential values and destinations are never returned. */
    private static function diagnostic_config_fields($config, $enabled) {
        if (!is_array($config)) { $config = array(); }
        $source = isset($config['_effective_source']) && is_scalar($config['_effective_source']) ? (string) $config['_effective_source'] : 'none';
        if (!in_array($source, array('none', 'manual', 'manual_fallback', 'plugin', 'theme'), true)) { $source = 'none'; }
        $username = isset($config['username']) && is_scalar($config['username']) ? trim((string) $config['username']) : '';
        $sender = isset($config['from']) && is_scalar($config['from']) ? trim((string) $config['from']) : '';
        $password = self::password_value($config);
        $configured = $username !== '' && $sender !== '' && is_string($password) && $password !== '';
        return array(
            'mode' => self::source_mode(),
            'source' => $source,
            'enabled' => (bool) $enabled,
            'enabled_explicit' => array_key_exists('enabled', self::config()),
            'configured' => (bool) $configured,
            'active' => (bool) $enabled && (bool) $configured,
            'username_set' => $username !== '',
            'password_set' => is_string($password) && $password !== '',
            'sender_set' => $sender !== '',
        );
    }

    private static function diagnostic_block_reason($enabled, $configured) {
        $stored = self::config();
        $explicitly_disabled = array_key_exists('enabled', $stored) && !self::enabled_value($stored['enabled']);
        if (!$enabled && $explicitly_disabled && !$configured) { return 'service_disabled_and_incomplete'; }
        if (!$enabled && $explicitly_disabled) { return 'service_disabled'; }
        return 'credentials_incomplete';
    }

    /** Persist only allow-listed, non-sensitive metadata in the existing security log. */
    private static function log_dispatch_diagnostic($event, $context, $fields = array()) {
        $context = self::diagnostic_context($context);
        if (class_exists('WSM_Error_Reports')) {
            $outcome=$fields['provider_acceptance']??'not_sent';
            $code=$event==='sms_provider_response'?'sms_provider_'.$outcome:($event==='sms_provider_transport'?'sms_transport_failed':'sms_preflight_failed');
            WSM_Error_Reports::sms($code,array('outcome'=>$outcome,'operation'=>$context,'http_status'=>$fields['http_status']??0,'provider_code'=>$fields['provider_code']??null,'transport'=>$fields['transport_class']??'unknown','reason'=>$fields['reason']??'unknown','mode'=>$fields['mode']??'unknown','source'=>$fields['source']??'unknown'));
        }
        if (!self::is_otp_diagnostic_context($context) || !class_exists('WSM_Security')) { return; }
        $events = array('sms_dispatch_blocked', 'sms_dispatch_invalid', 'sms_provider_transport', 'sms_provider_response');
        if (!in_array((string) $event, $events, true)) { return; }

        $safe = array('flow' => $context);
        foreach (array('mode' => array('auto', 'manual'), 'source' => array('none', 'manual', 'manual_fallback', 'plugin', 'theme')) as $key => $allowed) {
            if (isset($fields[$key]) && is_scalar($fields[$key]) && in_array((string) $fields[$key], $allowed, true)) { $safe[$key] = (string) $fields[$key]; }
        }
        foreach (array('enabled', 'enabled_explicit', 'configured', 'active', 'username_set', 'password_set', 'sender_set', 'destination_valid') as $key) {
            if (array_key_exists($key, $fields)) { $safe[$key] = (bool) $fields[$key]; }
        }
        $reasons = array('service_disabled', 'credentials_incomplete', 'service_disabled_and_incomplete', 'invalid_destination', 'password_unavailable', 'challenge_persistence_failed');
        if (isset($fields['reason']) && in_array((string) $fields['reason'], $reasons, true)) { $safe['reason'] = (string) $fields['reason']; }
        if (isset($fields['http_status']) && is_numeric($fields['http_status'])) {
            $status = (int) $fields['http_status'];
            if ($status >= 0 && $status <= 599) { $safe['http_status'] = $status; }
        }
        if (isset($fields['provider_acceptance']) && in_array((string) $fields['provider_acceptance'], array('accepted', 'rejected', 'unknown', 'not_sent'), true)) {
            $safe['provider_acceptance'] = (string) $fields['provider_acceptance'];
        }
        if (isset($fields['provider_code']) && is_numeric($fields['provider_code'])) {
            $code = (int) $fields['provider_code'];
            if ($code === 1 || self::error_text($code) !== 'خطای ناشناخته') { $safe['provider_code'] = $code; }
        }
        if (isset($fields['response_shape']) && in_array((string) $fields['response_shape'], array('json_retstatus', 'integer', 'unknown'), true)) {
            $safe['response_shape'] = (string) $fields['response_shape'];
        }
        if (isset($fields['transport_class']) && in_array((string) $fields['transport_class'], array('timeout', 'dns', 'tls', 'connect', 'transport', 'unknown'), true)) {
            $safe['transport_class'] = (string) $fields['transport_class'];
        }
        if (isset($fields['wp_error_code'])) {
            $code = is_scalar($fields['wp_error_code']) ? sanitize_key((string) $fields['wp_error_code']) : '';
            $known_codes = array('http_request_failed', 'http_request_not_executed', 'http_no_url', 'too_many_redirects', 'ssl_verify_failed');
            $safe['wp_error_code'] = in_array($code, $known_codes, true) ? $code : 'other';
        }

        $encoded = function_exists('wp_json_encode') ? wp_json_encode($safe) : json_encode($safe);
        if (!is_string($encoded) || $encoded === '') { $encoded = '{}'; }
        $severity = ($event === 'sms_provider_response' && isset($safe['provider_acceptance']) && $safe['provider_acceptance'] === 'accepted') ? 'info' : 'warning';
        WSM_Security::log((string) $event, $severity, 0, 'SMS diagnostic ' . $encoded);
    }

    /** Log a safe pre-dispatch block, including challenge persistence failures with no request data. */
    public static function log_dispatch_preflight_blocked($context, $stage_reason = '') {
        $context = self::diagnostic_context($context);
        if (!self::is_otp_diagnostic_context($context)) { return false; }
        $pattern=self::athlete_theme_pattern_config($context);
        if(is_array($pattern)) {
            self::log_dispatch_diagnostic('sms_dispatch_blocked',$context,array('mode'=>'auto','source'=>'theme','provider_acceptance'=>'not_sent',
                'reason'=>$stage_reason==='challenge_persistence_failed'?'challenge_persistence_failed':'theme_pattern_incomplete'));
            return true;
        }
        $config = self::effective_config();
        $enabled = self::is_enabled();
        $configured = self::credentials_ready($config);
        $fields = self::diagnostic_config_fields($config, $enabled);
        $fields['reason'] = $stage_reason === 'challenge_persistence_failed'
            ? 'challenge_persistence_failed'
            : self::diagnostic_block_reason($enabled, $configured);
        self::log_dispatch_diagnostic('sms_dispatch_blocked', $context, $fields);
        return true;
    }

    /** Reduce transport failures to a small class; never log the raw WP_Error message or URL. */
    private static function transport_error_class($error) {
        if (!is_wp_error($error)) { return 'unknown'; }
        $message = strtolower((string) $error->get_error_message());
        if (strpos($message, 'timeout') !== false || strpos($message, 'timed out') !== false || strpos($message, 'curl error 28') !== false) { return 'timeout'; }
        if (strpos($message, 'resolve') !== false || strpos($message, 'dns') !== false || strpos($message, 'name resolution') !== false) { return 'dns'; }
        if (strpos($message, 'ssl') !== false || strpos($message, 'tls') !== false || strpos($message, 'certificate') !== false) { return 'tls'; }
        if (strpos($message, 'connect') !== false || strpos($message, 'connection refused') !== false) { return 'connect'; }
        return 'transport';
    }

    private static function safe_wp_error_code($error) {
        if (!is_wp_error($error)) { return 'other'; }
        $code = sanitize_key((string) $error->get_error_code());
        $known_codes = array('http_request_failed', 'http_request_not_executed', 'http_no_url', 'too_many_redirects', 'ssl_verify_failed');
        return in_array($code, $known_codes, true) ? $code : 'other';
    }

    /** Summarize response shape and documented status code without exposing response content or message IDs. */
    private static function provider_response_diagnostic_summary($body) {
        $body = trim((string) $body);
        $data = json_decode($body, true);
        if (is_array($data) && isset($data['RetStatus']) && is_scalar($data['RetStatus']) && is_numeric($data['RetStatus'])) {
            $code = (int) $data['RetStatus'];
            if ($code === 1 && isset($data['Value']) && is_scalar($data['Value']) && is_numeric($data['Value'])) {
                $value_code = (int) $data['Value'];
                if (self::error_text($value_code) !== 'خطای ناشناخته') { $code = $value_code; }
            }
            return array('response_shape' => 'json_retstatus', 'provider_code' => (($code === 1 || self::error_text($code) !== 'خطای ناشناخته') ? $code : null));
        }
        if (preg_match('/^-?\d+$/D', $body)) {
            $code = (int) $body;
            return array('response_shape' => 'integer', 'provider_code' => (($code === 1 || self::error_text($code) !== 'خطای ناشناخته') ? $code : null));
        }
        return array('response_shape' => 'unknown', 'provider_code' => null);
    }

    /** Register a small, permission-checked settings API for the app SMS tab. */
    public static function register_app_settings_routes() {
        if (!function_exists('register_rest_route')) { return; }
        $namespace = class_exists('WSM_Rest_API') ? WSM_Rest_API::NS : 'wsm/v1';
        register_rest_route($namespace, '/sms/config', array(
            array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'app_config_get'),
                'permission_callback' => array(__CLASS__, 'app_config_permission'),
            ),
            array(
                'methods' => 'PUT',
                'callback' => array(__CLASS__, 'app_config_update'),
                'permission_callback' => array(__CLASS__, 'app_config_permission'),
            ),
        ));
        register_rest_route($namespace, '/sms/test', array(
            array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'app_config_test'),
                'permission_callback' => array(__CLASS__, 'app_config_permission'),
            ),
        ));
        register_rest_route($namespace, '/sms/credit', array(
            array(
                'methods' => 'GET',
                'callback' => array(__CLASS__, 'app_credit_get'),
                'permission_callback' => array(__CLASS__, 'app_config_permission'),
            ),
        ));
        register_rest_route($namespace, '/sms/delivery-callback', array(
            array(
                'methods' => array('POST', 'GET'),
                'callback' => array(__CLASS__, 'delivery_callback_handle'),
                'permission_callback' => array(__CLASS__, 'delivery_callback_permission'),
            ),
        ));
    }

    /** Persistent webhook secret stored in existing wsm_sms option (Zero-Migration). */
    public static function callback_secret() {
        $stored = self::config();
        if (isset($stored['callback_secret']) && is_string($stored['callback_secret']) && preg_match('/^[a-f0-9]{32,64}$/', $stored['callback_secret'])) {
            return $stored['callback_secret'];
        }
        try {
            $secret = bin2hex(random_bytes(24));
        } catch (Throwable $e) {
            $secret = substr(hash_hmac('sha256', (string) wp_rand() . '|' . microtime(true), wp_salt('auth')), 0, 48);
        }
        $stored['callback_secret'] = $secret;
        update_option(self::OPTION, $stored, false);
        return $secret;
    }

    /** Authenticate provider delivery callbacks via webhook secret OR manager Bearer+HMAC. */
    public static function delivery_callback_permission($request) {
        if (class_exists('WSM_Security') && WSM_Security::blocked_until()) {
            return new WP_Error('wsm_ip_blocked', 'IP شما موقتاً مسدود است.', array('status' => 429));
        }
        $provided = '';
        if (is_object($request) && method_exists($request, 'get_header')) {
            $provided = trim((string) $request->get_header('X-WSM-Callback-Secret'));
            if ($provided === '') {
                $provided = trim((string) $request->get_header('X-WSM-Callback-Key'));
            }
        }
        if ($provided === '' && is_object($request) && method_exists($request, 'get_param')) {
            $param = $request->get_param('secret');
            if (!is_scalar($param) || trim((string) $param) === '') {
                $param = $request->get_param('key');
            }
            if (is_scalar($param)) {
                $provided = trim((string) $param);
            }
        }
        $expected = self::callback_secret();
        if ($provided !== '' && hash_equals($expected, $provided)) {
            return true;
        }
        // Allow authenticated SMS managers to simulate/replay delivery callbacks safely from the app.
        if (class_exists('WSM_Permissions') && WSM_Permissions::extract_token($request) !== '') {
            $auth = self::app_config_permission($request);
            if ($auth === true) {
                $device = WSM_Permissions::current_device();
                $user = $device ? get_userdata((int) $device->user_id) : false;
                if ($user && (
                    WSM_Permissions::is_wordpress_admin_user($user) ||
                    WSM_Devices::device_can($device, 'club.sms.manage') ||
                    WSM_Devices::device_can($device, 'settings.edit')
                )) {
                    return true;
                }
            }
        }
        return new WP_Error('wsm_sms_callback_unauthorized', 'کلید امنیتی وب‌هوک تحویل پیامک معتبر نیست.', array('status' => 401));
    }

    /** Process SMS delivery receipt updates (Delivered / Failed) without schema migration. */
    public static function delivery_callback_handle($request) {
        if (!class_exists('WSM_Club_Operations') || !method_exists('WSM_Club_Operations', 'handle_sms_delivery_callback')) {
            return new WP_Error('wsm_sms_callback_unavailable', 'ماژول گزارش تحویل پیامک در دسترس نیست.', array('status' => 503));
        }
        $params = array();
        if (is_object($request)) {
            if (method_exists($request, 'get_params')) {
                $p = $request->get_params();
                if (is_array($p)) { $params = $p; }
            }
            if (method_exists($request, 'get_json_params')) {
                $j = $request->get_json_params();
                if (is_array($j)) { $params = array_merge($params, $j); }
            }
        }
        return WSM_Club_Operations::handle_sms_delivery_callback($params);
    }

    /** Query remaining SMS credit from Melipayamak panel (cached briefly unless refresh=1). */
    public static function fetch_credit($force_refresh = false) {
        $config = self::effective_config();
        if (!self::credentials_ready($config)) {
            $msg = 'اعتبارنامهٔ کامل پنل پیامکی تنظیم نشده است.';
            return array(
                'ok' => false,
                'available' => false,
                'configured' => false,
                'credit' => null,
                'credit_formatted' => '—',
                'unit' => 'پیامک',
                'checked_at' => current_time('mysql'),
                'detail' => $msg,
                'message' => $msg,
                'error' => $msg,
            );
        }
        $password = self::password_value($config);
        if (!is_string($password) || $password === '') {
            $msg = 'رمز وب‌سرویس پیامک قابل خواندن نیست.';
            return array(
                'ok' => false,
                'available' => false,
                'configured' => false,
                'credit' => null,
                'credit_formatted' => '—',
                'unit' => 'پیامک',
                'checked_at' => current_time('mysql'),
                'detail' => $msg,
                'message' => $msg,
                'error' => $msg,
            );
        }
        $cache_key = 'wsm_sms_credit_v1_' . substr(self::test_fingerprint($config), 0, 16);
        if (!$force_refresh) {
            $cached = get_transient($cache_key);
            if (is_array($cached) && array_key_exists('credit', $cached)) {
                return $cached;
            }
        }
        $body = http_build_query(array(
            'username' => (string) $config['username'],
            'password' => $password,
        ), '', '&');
        $res = wp_remote_post(self::credit_endpoint(), array(
            'timeout' => 10,
            'redirection' => 0,
            'limit_response_size' => 8192,
            'headers' => array(
                'Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8',
                'Accept' => 'application/json',
            ),
            'body' => $body,
        ));
        if (is_wp_error($res)) {
            $msg = 'خطا در استعلام اعتبار از پنل پیامکی.';
            return array(
                'ok' => false,
                'available' => false,
                'configured' => true,
                'credit' => null,
                'credit_formatted' => '—',
                'unit' => 'پیامک',
                'checked_at' => current_time('mysql'),
                'detail' => $msg,
                'message' => $msg,
                'error' => $msg,
            );
        }
        $http = (int) wp_remote_retrieve_response_code($res);
        $raw = trim((string) wp_remote_retrieve_body($res));
        $credit_val = null;
        $ret_status = null;
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $ret_status = isset($json['RetStatus']) ? (int) $json['RetStatus'] : (isset($json['status']) ? (int) $json['status'] : null);
            $val_raw = $json['Value'] ?? ($json['credit'] ?? null);
            if (is_scalar($val_raw) && is_numeric((string) $val_raw)) {
                $credit_val = (float) $val_raw;
            }
        } elseif ($raw !== '' && is_numeric($raw)) {
            $credit_val = (float) $raw;
            $ret_status = 1;
        }
        if ($http !== 200 || ($ret_status !== null && $ret_status !== 1) || $credit_val === null || $credit_val < 0) {
            $err_msg = $ret_status === 0 ? 'نام کاربری یا رمز پنل پیامکی معتبر نیست.' : 'پاسخ استعلام اعتبار پنل پیامکی نامعتبر بود.';
            return array(
                'ok' => false,
                'available' => false,
                'configured' => true,
                'credit' => null,
                'credit_formatted' => '—',
                'unit' => 'پیامک',
                'checked_at' => current_time('mysql'),
                'detail' => $err_msg,
                'message' => $err_msg,
                'error' => $err_msg,
            );
        }
        $detail_ok = $credit_val <= 0 ? 'شارژ پنل پیامکی به پایان رسیده است (عدم شارژ).' : 'اعتبار پنل پیامکی به‌روز است.';
        $out = array(
            'ok' => true,
            'available' => true,
            'configured' => true,
            'credit' => round($credit_val, 2),
            'credit_formatted' => function_exists('number_format_i18n') ? number_format_i18n((float) $credit_val) : (string) round($credit_val),
            'low_credit' => $credit_val < 50,
            'unit' => 'پیامک',
            'checked_at' => current_time('mysql'),
            'detail' => $detail_ok,
            'message' => $detail_ok,
        );
        set_transient($cache_key, $out, 90);
        return $out;
    }

    public static function app_credit_get($request) {
        $refresh = false;
        if (is_object($request) && method_exists($request, 'get_param')) {
            $r = $request->get_param('refresh');
            $refresh = is_scalar($r) && in_array(strtolower(trim((string) $r)), array('1', 'true', 'yes'), true);
        }
        return self::fetch_credit($refresh);
    }

    /** Bearer + HMAC authentication and settings permission for the custom SMS route. */
    public static function app_config_permission($request) {
        if (!class_exists('WSM_Util') || !WSM_Util::is_woo_active()) {
            return class_exists('WSM_Util') ? WSM_Util::woo_required_error() : new WP_Error('wsm_unavailable', 'افزونه آماده نیست.', array('status' => 503));
        }
        if (class_exists('WSM_Security') && WSM_Security::blocked_until()) {
            return new WP_Error('wsm_ip_blocked', 'IP شما موقتاً مسدود است. بعد از پایان مدت مسدودی دوباره تلاش کنید.', array('status' => 429));
        }
        $token = WSM_Permissions::extract_token($request);
        if ($token === '') { return new WP_Error('wsm_no_token', 'توکن ارسال نشده است.', array('status' => 401)); }
        $device = WSM_Auth::validate_bearer($token);
        if (is_wp_error($device)) { return $device; }
        $signed = WSM_Security::verify_signature($request, $device);
        if (is_wp_error($signed)) { return $signed; }
        $user = get_userdata((int) $device->user_id);
        if (!$user) { return new WP_Error('wsm_forbidden', 'دسترسی به این بخش ندارید.', array('status' => 403)); }
        if (get_user_meta((int) $device->user_id, 'wsm_app_user_status', true) === 'inactive') {
            return new WP_Error('wsm_app_user_inactive', 'حساب کاربری این اپ غیرفعال شده است.', array('status' => 403));
        }
        $permission_record = WSM_Permissions::user_permissions_record((int) $device->user_id);
        $app_role = (string) get_user_meta((int) $device->user_id, 'wsm_app_role', true);
        $roles = is_array($user->roles) ? $user->roles : array();
        $wp_admin = WSM_Permissions::is_wordpress_admin_user($user);
        $legacy_manager = $wp_admin || in_array('administrator', $roles, true) || in_array('shop_manager', $roles, true) ||
            (!empty($user->allcaps['manage_woocommerce']) || !empty($user->allcaps['manage_options']));
        $app_account = get_user_meta((int) $device->user_id, 'wsm_app_user_status', true) === 'active' || $app_role !== '' || $permission_record !== null;
        if (!$legacy_manager && !$app_account) { return new WP_Error('wsm_forbidden', 'دسترسی به این بخش ندارید.', array('status' => 403)); }
        WSM_Permissions::set_device($device);
        $method = strtoupper((string) $request->get_method());
        $route = method_exists($request, 'get_route') ? untrailingslashit((string) $request->get_route()) : '';
        $can_club_sms_view = WSM_Devices::device_can($device, 'club.sms.view') ||
            WSM_Devices::device_can($device, 'club.sms.manage') ||
            WSM_Devices::device_can($device, 'club.sms.send') ||
            WSM_Devices::device_can($device, 'club.sms.bulk_send') ||
            WSM_Devices::device_can($device, 'club.sms.templates.manage') ||
            WSM_Devices::device_can($device, 'club.sms.logs.view') ||
            WSM_Devices::device_can($device, 'club.sms.recipients.export');
        $can_edit = WSM_Devices::device_can($device, 'settings.edit') ||
            WSM_Devices::device_can($device, 'club.sms.manage') ||
            WSM_Devices::device_can($device, 'club.settings.manage');
        $can_view = WSM_Devices::device_can($device, 'settings.view') || $can_edit || $can_club_sms_view;
        $is_test_route = substr($route, -9) === '/sms/test';
        $is_credit_route = substr($route, -11) === '/sms/credit';
        if ($is_credit_route) {
            $credit_allowed = WSM_Devices::device_can($device, 'settings.view') || $can_edit;
            if (!$wp_admin && !$credit_allowed) {
                return new WP_Error('wsm_device_permission_denied', 'برای مشاهدهٔ اعتبار پنل پیامکی، مجوز مدیریت پیامک یا تنظیمات لازم است.', array('status' => 403, 'permission' => array('settings.view', 'settings.edit', 'club.sms.manage')));
            }
            return true;
        }
        $allowed = $method === 'GET' ? $can_view : ($is_test_route ? $can_edit : WSM_Devices::device_can($device, 'settings.edit'));
        if (!$wp_admin && !$allowed) {
            $needed = $method === 'GET' ? array('settings.view', 'settings.edit', 'club.sms.view') : ($is_test_route ? array('settings.edit', 'club.sms.manage') : 'settings.edit');
            return new WP_Error('wsm_device_permission_denied', 'برای تنظیم سرویس پیامک، مجوز ویرایش تنظیمات عمومی لازم است.', array('status' => 403, 'permission' => $needed));
        }
        return true;
    }

    /** Send one explicitly requested test SMS to the configured manager phone. */
    public static function app_config_test($request) {
        $result = self::send_test();
        if (empty($result['ok'])) {
            return new WP_Error(
                'wsm_sms_test_failed',
                isset($result['detail']) && $result['detail'] !== '' ? (string) $result['detail'] : 'ارسال پیامک آزمایشی ناموفق بود.',
                array('status' => 400)
            );
        }
        return array(
            'ok' => true,
            'sent' => true,
            'detail' => isset($result['detail']) ? (string) $result['detail'] : 'پیامک آزمایشی ارسال شد.',
            'message' => isset($result['detail']) ? (string) $result['detail'] : 'پیامک آزمایشی ارسال شد.',
            'provider_ref' => isset($result['provider_ref']) ? (string) $result['provider_ref'] : '',
        );
    }

    /** Return safe status and field paths; never return a password value. */
    public static function app_config_get($request) {
        $stored = self::config();
        $mode = self::source_mode($stored);
        $plugin = self::discover_plugin_sms_config();
        $theme = self::discover_theme_sms_config();
        $effective = self::resolve_config($stored, $theme, true, $plugin);
        $device = WSM_Permissions::current_device();
        $user = $device ? get_userdata((int) $device->user_id) : false;
        $can_edit = $user && (WSM_Permissions::is_wordpress_admin_user($user) || WSM_Devices::device_can($device, 'settings.edit'));

        $manual_username_set = isset($stored['username']) && is_scalar($stored['username']) && trim((string) $stored['username']) !== '';
        $manual_from_set = isset($stored['from']) && is_scalar($stored['from']) && trim((string) $stored['from']) !== '';
        $manual_password_set = self::password_value($stored) !== '';
        $manual_missing_fields = array();
        if (!$manual_username_set) { $manual_missing_fields[] = 'username'; }
        if (!$manual_password_set) { $manual_missing_fields[] = 'password'; }
        if (!$manual_from_set) { $manual_missing_fields[] = 'from'; }

        $configured = self::credentials_ready($effective);
        $enabled = self::is_enabled();
        $active = $enabled && $configured;
        $effective_source = isset($effective['_effective_source']) ? $effective['_effective_source'] : 'none';
        $effective_mobile = isset($effective['admin_mobile']) && is_scalar($effective['admin_mobile']) ? trim((string) $effective['admin_mobile']) : '';
        $test_recipient_configured = $effective_mobile !== '';
        $manual_values_present = $manual_username_set || $manual_password_set || $manual_from_set;

        // Keep provider readiness distinct from the optional recipient used only by the explicit test action.
        $readiness_issues = array();
        if ($mode === 'manual' && $manual_missing_fields) { $readiness_issues['manual_missing_fields'] = $manual_missing_fields; }
        if ($mode === 'auto' && !$configured) { $readiness_issues['auto_source_incomplete'] = true; }
        if (array_key_exists('enabled', $stored) && !$enabled) { $readiness_issues['service_disabled'] = true; }
        $notices = array();
        if ($mode === 'auto' && $effective_source === 'manual_fallback') { $notices[] = 'manual_fallback'; }
        elseif ($mode === 'auto' && !$configured && $manual_values_present) { $notices[] = 'manual_requires_manual_mode'; }
        $test_issues = array();
        if (!$configured) { $test_issues[] = 'sms_not_configured'; }
        if (!$test_recipient_configured) { $test_issues[] = 'recipient_missing'; }

        $manual = array(
            'username' => '',
            'username_set' => $can_edit && $manual_username_set,
            'from' => '',
            'from_set' => $can_edit && $manual_from_set,
            'admin_mobile' => '',
            'admin_mobile_set' => $can_edit && isset($stored['admin_mobile']) && is_scalar($stored['admin_mobile']) && trim((string) $stored['admin_mobile']) !== '',
            'password_set' => $manual_password_set,
            'configured' => self::credentials_ready($stored),
        );
        $can_view_credit = $user && (
            WSM_Permissions::is_wordpress_admin_user($user) ||
            WSM_Devices::device_can($device, 'settings.view') ||
            WSM_Devices::device_can($device, 'settings.edit') ||
            WSM_Devices::device_can($device, 'club.sms.manage') ||
            WSM_Devices::device_can($device, 'club.settings.manage')
        );
        $credit_info = $can_view_credit && $configured ? self::fetch_credit(false) : null;
        return array(
            'mode' => $mode,
            'enabled' => $enabled,
            'enabled_explicit' => array_key_exists('enabled', $stored),
            'manual' => $manual,
            'manual_missing_fields' => $manual_missing_fields,
            'plugin' => self::public_discovery_status($plugin, 'افزونهٔ پیامک'),
            'theme' => self::public_discovery_status($theme, 'قالب'),
            'effective_source' => $effective_source,
            'fallback_used' => $effective_source === 'manual_fallback',
            'configured' => $configured,
            'active' => $active,
            'readiness_issues' => $readiness_issues,
            'notices' => $notices,
            'test_recipient_configured' => $test_recipient_configured,
            'test_available' => $configured && $test_recipient_configured,
            'test_issues' => $test_issues,
            'credit_info' => $credit_info,
            'callback_url' => function_exists('rest_url') ? rest_url('wsm/v1/sms/delivery-callback') : '',
            // Provider acceptance only; never means delivery to the recipient's phone.
            'verified' => $active && get_transient('wsm_sms_provider_test_v1') === self::test_fingerprint($effective),
        );
    }

    /** Save only allow-listed settings; the caller must authenticate before reaching this method. */
    public static function app_config_update($request) {
        $body = method_exists($request, 'get_json_params') ? $request->get_json_params() : array();
        if (!is_array($body)) { $body = method_exists($request, 'get_body_params') ? $request->get_body_params() : array(); }
        return self::save_config($body);
    }

    /** Shared wp-admin/app save path. Callers must perform their own nonce or Bearer/HMAC checks. */
    public static function save_config($body) {
        if (!is_array($body)) { return new WP_Error('wsm_sms_bad_config', 'ساختار تنظیمات پیامک نامعتبر است.', array('status' => 400)); }
        $stored = self::config();
        $old_effective = self::resolve_config($stored, null, false);
        $old_fingerprint = self::test_fingerprint($old_effective);
        $mode = isset($body['mode']) && is_scalar($body['mode']) ? sanitize_key((string) $body['mode']) : self::source_mode($stored);
        if (!in_array($mode, array('auto', 'manual'), true)) { return new WP_Error('wsm_sms_bad_mode', 'حالت پیامک باید خودکار یا دستی باشد.', array('status' => 400)); }
        $stored['mode'] = $mode;
        // Account-number lookup cannot tell whether a line is authorized for Web Service; discard old guesses.
        unset($stored['auto_sender'], $stored['auto_sender_sig']);
        if (array_key_exists('enabled', $body)) {
            $enabled_value = $body['enabled'];
            if (is_bool($enabled_value)) {
                $stored['enabled'] = $enabled_value ? 1 : 0;
            } elseif (is_int($enabled_value) && in_array($enabled_value, array(0, 1), true)) {
                $stored['enabled'] = $enabled_value;
            } elseif (is_string($enabled_value) && in_array(strtolower(trim($enabled_value)), array('0', '1', 'true', 'false', 'yes', 'no', 'on', 'off'), true)) {
                $stored['enabled'] = rest_sanitize_boolean($enabled_value) ? 1 : 0;
            } else {
                return new WP_Error('wsm_sms_bad_enabled', 'وضعیت فعال‌سازی سرویس پیامک نامعتبر است.', array('status' => 400));
            }
        } elseif (!array_key_exists('enabled', $stored)) {
            // The first explicit save must persist a real checkbox state.
            $stored['enabled'] = 1;
        }
        if (array_key_exists('admin_mobile', $body)) {
            if (!is_scalar($body['admin_mobile'])) { return new WP_Error('wsm_sms_bad_mobile', 'شمارهٔ مدیر معتبر نیست.', array('status' => 400)); }
            $admin_mobile = preg_replace('/[^0-9+]/', '', sanitize_text_field((string) $body['admin_mobile']));
            if ($admin_mobile !== '' && (strlen($admin_mobile) < 7 || strlen($admin_mobile) > 20)) {
                return new WP_Error('wsm_sms_bad_mobile', 'شمارهٔ مدیر معتبر نیست.', array('status' => 400));
            }
            $stored['admin_mobile'] = $admin_mobile;
        }
        if ($mode === 'manual') {
            foreach (array('username', 'from') as $key) {
                if (!array_key_exists($key, $body)) { continue; }
                if (!is_scalar($body[$key])) { return new WP_Error('wsm_sms_bad_field', 'یکی از فیلدهای تنظیمات دستی پیامک نامعتبر است.', array('status' => 400)); }
                $value = sanitize_text_field((string) $body[$key]);
                if ($key === 'username' && strlen($value) > 191) { return new WP_Error('wsm_sms_bad_username', 'نام کاربری پیامک بیش از حد طولانی است.', array('status' => 400)); }
                if ($key === 'from') {
                    $value = preg_replace('/[^0-9+]/', '', $value);
                    if (strlen($value) > 100) { return new WP_Error('wsm_sms_bad_sender', 'شمارهٔ ارسال‌کننده بیش از حد طولانی است.', array('status' => 400)); }
                }
                $stored[$key] = $value;
            }
            if (array_key_exists('password', $body)) {
                if (!is_scalar($body['password'])) { return new WP_Error('wsm_sms_bad_password', 'رمز/کلید ملی‌پیامک نامعتبر است.', array('status' => 400)); }
                $password = (string) $body['password'];
                if (strlen($password) > 512) { return new WP_Error('wsm_sms_bad_password', 'رمز/کلید ملی‌پیامک بیش از حد طولانی است.', array('status' => 400)); }
                if (trim($password) !== '') {
                    if (!class_exists('WSM_Crypto')) { return new WP_Error('wsm_sms_crypto_unavailable', 'رمزنگاری امن رمز پیامک در دسترس نیست.', array('status' => 500)); }
                    $encrypted = WSM_Crypto::encrypt($password);
                    if (!is_string($encrypted) || $encrypted === '') { return new WP_Error('wsm_sms_crypto_unavailable', 'رمزنگاری امن رمز پیامک در دسترس نیست.', array('status' => 500)); }
                    $stored['password_enc'] = $encrypted;
                }
            }
            // Persist the chosen manual mode even when incomplete. A blank sender is meaningful and must not
            // silently reuse or auto-select a public/shared line; sending remains blocked until a usable line is entered.
        }
        update_option(self::OPTION, $stored, false);
        $saved = get_option(self::OPTION, array());
        if (!is_array($saved) || self::source_mode($saved) !== $mode) {
            return new WP_Error('wsm_sms_save_failed', 'ذخیرهٔ تنظیمات پیامک انجام نشد.', array('status' => 500));
        }
        if (array_key_exists('enabled', $stored) && (int) (!empty($saved['enabled'])) !== (int) (!empty($stored['enabled']))) {
            return new WP_Error('wsm_sms_save_failed', 'ذخیرهٔ وضعیت فعال‌سازی پیامک تأیید نشد.', array('status' => 500));
        }
        if (array_key_exists('admin_mobile', $body) && (string) ($saved['admin_mobile'] ?? '') !== (string) ($stored['admin_mobile'] ?? '')) {
            return new WP_Error('wsm_sms_save_failed', 'ذخیرهٔ شمارهٔ مدیر تأیید نشد.', array('status' => 500));
        }
        if ($mode === 'manual') {
            foreach (array('username', 'from') as $key) {
                if (array_key_exists($key, $stored) && (!array_key_exists($key, $saved) || (string) $saved[$key] !== (string) $stored[$key])) {
                    return new WP_Error('wsm_sms_save_failed', 'ذخیرهٔ یکی از فیلدهای دستی پیامک تأیید نشد.', array('status' => 500));
                }
            }
            if (isset($body['password']) && is_scalar($body['password']) && trim((string) $body['password']) !== '' && self::password_value($saved) !== (string) $body['password']) {
                return new WP_Error('wsm_sms_save_failed', 'ذخیرهٔ رمز ملی‌پیامک تأیید نشد.', array('status' => 500));
            }
        }
        self::reset_discovery_cache();
        $new_effective = self::resolve_config($saved, null, false);
        if ($old_fingerprint !== self::test_fingerprint($new_effective)) {
            delete_transient('wsm_sms_provider_test_v1');
        }
        return self::app_config_get(null);
    }

    private static function public_discovery_status($discovery, $label) {
        $keys = isset($discovery['keys']) && is_array($discovery['keys']) ? $discovery['keys'] : array();
        $candidates = array();
        foreach ((array) (isset($discovery['candidates']) ? $discovery['candidates'] : array()) as $candidate) {
            if (!is_array($candidate)) { continue; }
            $candidates[] = array(
                'option_name' => isset($candidate['option_name']) ? (string) $candidate['option_name'] : '',
                'keys' => isset($candidate['keys']) && is_array($candidate['keys']) ? $candidate['keys'] : array(),
                'complete' => !empty($candidate['complete']),
            );
        }
        if (!empty($discovery['ambiguous'])) {
            $message = 'چند گزینهٔ ' . $label . ' هم‌زمان اطلاعات پیامک دارند؛ برای جلوگیری از انتخاب اشتباه، هیچ‌کدام خودکار استفاده نمی‌شود.';
        } elseif (!empty($discovery['digit_source_present']) && empty($discovery['keys'])) {
            $message = 'گزینهٔ digit_melipayamak موجود است، اما فیلدهای منبع از روی این نسخه به‌طور امن شناسایی نشدند؛ ساختار واقعی را بررسی کنید.';
        } elseif (!empty($discovery['complete'])) {
            $message = 'اطلاعات کامل پیامک در ' . $label . ' پیدا شد.';
        } elseif (!empty($discovery['option_name'])) {
            $message = 'گزینهٔ ' . $label . ' پیدا شد، اما اطلاعات نام کاربری، رمز و فرستنده کامل نیست.';
        } else {
            $message = 'گزینهٔ پیامک در ' . $label . ' پیدا نشد.';
        }
        return array(
            'provider' => (string) $label,
            'found' => !empty($discovery['option_name']),
            'complete' => !empty($discovery['complete']),
            'ambiguous' => !empty($discovery['ambiguous']),
            'sender_autodetected' => false,
            'sender_signature_invalid' => false,
            'digit_source_present' => !empty($discovery['digit_source_present']),
            'option_name' => isset($discovery['option_name']) ? (string) $discovery['option_name'] : '',
            'keys' => $keys,
            'fields' => array_keys($keys),
            'candidates' => $candidates,
            'message' => $message,
        );
    }

    /** Finalize candidates using a deterministic score and fail closed on tied, different credentials. */
    private static function finalize_discovery_candidates($candidates) {
        $empty = array('complete' => false, 'ambiguous' => false, 'option_name' => '', 'scope' => '', 'keys' => array(), 'credentials' => array(), 'candidates' => array(), 'digit_source_present' => false);
        if (!$candidates) { return $empty; }
        usort($candidates, array(__CLASS__, 'compare_theme_candidates'));
        $digit_candidates = array_values(array_filter($candidates, function ($candidate) { return strtolower((string) ($candidate['option_name'] ?? '')) === 'digit_melipayamak'; }));
        $complete_digit_candidates = array_values(array_filter($digit_candidates, function ($candidate) { return !empty($candidate['complete']); }));
        $complete_candidates = array_values(array_filter($candidates, function ($candidate) { return !empty($candidate['complete']); }));
        $pool = $digit_candidates ? ($complete_digit_candidates ? $complete_digit_candidates : $digit_candidates) : ($complete_candidates ? $complete_candidates : $candidates);
        $top = $pool[0];
        $top_score = isset($top['score']) ? (int) $top['score'] : 0;
        $safe_candidates = array();
        $ambiguous = false;
        foreach ($pool as $candidate) {
            if ((int) ($candidate['score'] ?? 0) !== $top_score) { break; }
            if (self::discovery_credentials_conflict($top['credentials'] ?? array(), $candidate['credentials'] ?? array())) { $ambiguous = true; }
            if (count($safe_candidates) < 5) {
                $safe_candidates[] = array(
                    'option_name' => isset($candidate['option_name']) ? (string) $candidate['option_name'] : '',
                    'keys' => isset($candidate['keys']) && is_array($candidate['keys']) ? $candidate['keys'] : array(),
                    'complete' => !empty($candidate['complete']),
                );
            }
        }
        if ($ambiguous) {
            return array('complete' => false, 'ambiguous' => true, 'option_name' => '', 'keys' => array(), 'credentials' => array(), 'candidates' => $safe_candidates);
        }
        return array(
            'complete' => !empty($top['complete']),
            'ambiguous' => false,
            'option_name' => isset($top['option_name']) ? (string) $top['option_name'] : '',
            'scope' => isset($top['scope']) ? (string) $top['scope'] : '',
            'keys' => isset($top['keys']) && is_array($top['keys']) ? $top['keys'] : array(),
            'credentials' => isset($top['credentials']) && is_array($top['credentials']) ? $top['credentials'] : array(),
            'candidates' => array(array(
                'option_name' => isset($top['option_name']) ? (string) $top['option_name'] : '',
                'keys' => isset($top['keys']) && is_array($top['keys']) ? $top['keys'] : array(),
                'complete' => !empty($top['complete']),
            )),
        );
    }

    private static function discovery_uses_digit_melipayamak($discovery) {
        if (!is_array($discovery)) { return false; }
        if (!empty($discovery['digit_source_present']) || strtolower((string) ($discovery['option_name'] ?? '')) === 'digit_melipayamak') { return true; }
        foreach ((array) ($discovery['candidates'] ?? array()) as $candidate) {
            if (is_array($candidate) && strtolower((string) ($candidate['option_name'] ?? '')) === 'digit_melipayamak') { return true; }
        }
        return false;
    }

    private static function discovery_credentials_conflict($left, $right) {
        foreach (array('username', 'password', 'from', 'admin_mobile') as $field) {
            $a = isset($left[$field]) && is_scalar($left[$field]) ? (string) $left[$field] : '';
            $b = isset($right[$field]) && is_scalar($right[$field]) ? (string) $right[$field] : '';
            if ($a !== $b) { return true; }
        }
        return false;
    }

    private static function is_melipayamak_provider($provider) {
        $key = self::normalized_option_key($provider);
        return strpos($key, 'melipayamak') !== false || strpos($key, 'mellipayamak') !== false;
    }

    /** Read only an explicitly selected provider field; never infer it from the presence of credentials. */
    private static function selected_sms_provider($value) {
        if (is_object($value)) { $value = get_object_vars($value); }
        if (!is_array($value)) { return ''; }
        foreach (array('sms_gateway', 'gateway_name', 'provider', 'gateway') as $key) {
            if (isset($value[$key]) && is_scalar($value[$key])) {
                $provider = trim((string) $value[$key]);
                if ($provider !== '') { return $provider; }
            }
        }
        return '';
    }

    /** Discover only the selected MeliPayamak source inside active-theme options. */
    private static function discover_theme_sms_config() {
        if (is_array(self::$theme_discovery_cache)) { return self::$theme_discovery_cache; }
        $theme_slugs = array();
        $raw_slugs = array(get_option('stylesheet', ''), get_option('template', ''));
        if (function_exists('wp_get_theme')) {
            $theme_object = wp_get_theme();
            if ($theme_object) {
                $raw_slugs[] = $theme_object->get_stylesheet();
                $raw_slugs[] = $theme_object->get_template();
                $raw_slugs[] = $theme_object->get('Name');
            }
        }
        foreach ($raw_slugs as $slug) {
            if (!is_scalar($slug)) { continue; }
            $slug = sanitize_title((string) $slug);
            if ($slug !== '') { $theme_slugs[$slug] = true; }
            foreach (preg_split('/[-_]+/', $slug) as $part) {
                if (strlen($part) >= 5) { $theme_slugs[$part] = true; }
            }
        }
        $generic_names = array('theme_options', 'my_theme_options', 'theme-options', 'theme_settings', 'theme_options_data', 'theme_option', 'digit_melipayamak');
        $option_names = array();
        foreach ($generic_names as $name) { $option_names[$name] = true; }
        foreach (array_keys($theme_slugs) as $slug) {
            $base = str_replace('-', '_', $slug);
            foreach (array($base . '_options', $base . '_theme_options', $base . '_settings', $base . 'options') as $name) { $option_names[$name] = true; }
        }
        $all = function_exists('wp_load_alloptions') ? wp_load_alloptions() : array();
        if (is_array($all)) {
            foreach ($all as $name => $unused) {
                if (self::is_theme_option_candidate_name((string) $name, $theme_slugs, $generic_names)) { $option_names[(string) $name] = true; }
            }
        }
        global $wpdb;
        if (isset($wpdb) && isset($wpdb->options) && method_exists($wpdb, 'get_col') && method_exists($wpdb, 'prepare') && method_exists($wpdb, 'esc_like')) {
            $patterns = array('%theme%');
            foreach (array_keys($theme_slugs) as $slug) { if (strlen($slug) >= 5) { $patterns[] = '%' . $wpdb->esc_like($slug) . '%'; } }
            foreach (array_unique($patterns) as $pattern) {
                $sql = $wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC LIMIT 250", $pattern);
                $found_names = $wpdb->get_col($sql);
                foreach ((array) $found_names as $name) {
                    if (self::is_theme_option_candidate_name((string) $name, $theme_slugs, $generic_names)) { $option_names[(string) $name] = true; }
                }
            }
        }
        $option_names = array_slice(array_keys($option_names), 0, 500);
        $candidates = array();
        $digit_source_present = false;
        foreach ($option_names as $option_name) {
            if ($option_name === self::OPTION || strpos($option_name, 'theme_mods_') === 0 || strpos($option_name, '_transient_') === 0 || strpos($option_name, 'wsm_') === 0) { continue; }
            $value = get_option($option_name, null);
            if ($option_name === 'digit_melipayamak' && $value !== null) { $digit_source_present = true; }
            if (is_string($value)) {
                $trimmed = ltrim($value);
                if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) { $value = $decoded; }
                }
            }
            if (!is_array($value) && !is_object($value)) { continue; }
            $provider = self::selected_sms_provider($value);
            if ($provider !== '' && !self::is_melipayamak_provider($provider)) { continue; }
            $provider_is_meli = self::is_melipayamak_provider($provider);
            $explicit_option = self::is_melipayamak_provider($option_name);
            $groups = array();
            self::walk_theme_sms_fields($value, $option_name, array(), '', self::is_sms_context_key($option_name), $groups, 0);
            foreach ($groups as $scope => $fields) {
                if (!is_array($fields) || !$fields) { continue; }
                $scope_key = self::normalized_option_key($scope);
                $explicit_scope = self::is_melipayamak_provider($scope);
                $allowed_scope = $explicit_scope || ($explicit_option && $scope === 'root') || ($provider_is_meli && in_array($scope_key, array('root', 'sms'), true));
                if (!$allowed_scope) { continue; }
                $keys = array();
                $credentials = array();
                foreach ($fields as $field => $entry) {
                    if (!is_array($entry) || !isset($entry['path'])) { continue; }
                    $keys[$field] = (string) $entry['path'];
                    if (isset($entry['value'])) { $credentials[$field] = (string) $entry['value']; }
                }
                if (!self::sms_discovery_value_usable($credentials['password'] ?? '') && self::sms_discovery_value_usable($credentials['api_key'] ?? '')) {
                    $credentials['password'] = $credentials['api_key'];
                    $keys['password'] = isset($keys['api_key']) ? $keys['api_key'] : '';
                }
                unset($credentials['api_key'], $keys['api_key']);
                $complete = self::sms_discovery_value_usable($credentials['username'] ?? '') && self::sms_discovery_value_usable($credentials['password'] ?? '') && self::sms_discovery_value_usable($credentials['from'] ?? '');
                $score = self::theme_option_name_score($option_name, $theme_slugs) + (count($credentials) * 10) + ($complete ? 60 : 0);
                if ($provider_is_meli) { $score += 35; }
                if ($explicit_option || $explicit_scope) { $score += 35; }
                $candidates[] = array('option_name' => $option_name, 'scope' => $scope, 'keys' => $keys, 'credentials' => $credentials, 'complete' => $complete, 'score' => $score);
            }
        }
        if ($digit_source_present) {
            $candidates = array_values(array_filter($candidates, function ($candidate) { return strtolower((string) ($candidate['option_name'] ?? '')) === 'digit_melipayamak'; }));
        }
        self::$theme_discovery_cache = self::finalize_discovery_candidates($candidates);
        self::$theme_discovery_cache['digit_source_present'] = $digit_source_present;
        if ($digit_source_present && empty(self::$theme_discovery_cache['option_name'])) {
            self::$theme_discovery_cache['option_name'] = 'digit_melipayamak';
        }
        return self::$theme_discovery_cache;
    }

    /** Discover only known SMS schemas after their selected gateway is confirmed as MeliPayamak. */
    private static function discover_plugin_sms_config() {
        if (is_array(self::$plugin_discovery_cache)) { return self::$plugin_discovery_cache; }
        $known_names = array(
            'sms_main_settings', 'wpsms_settings', 'wp_sms_settings', 'wp_sms', 'wpmpsms', 'wpmpsms_options',
            'sms_settings', 'sms_options', 'sms_gateway_settings', 'sms_provider', 'woocommerce_sms',
            'woocommerce_sms_settings', 'woo_sms', 'melipayamak', 'melipayamak_options', 'melipayamak_settings',
            'meli_payamak', 'melli_payamak',
        );
        $option_names = array();
        foreach ($known_names as $name) { $option_names[$name] = true; }
        $all = function_exists('wp_load_alloptions') ? wp_load_alloptions() : array();
        if (is_array($all)) {
            foreach ($all as $name => $unused) {
                if (self::is_sms_plugin_option_candidate_name((string) $name)) { $option_names[(string) $name] = true; }
            }
        }
        global $wpdb;
        if (isset($wpdb) && isset($wpdb->options) && method_exists($wpdb, 'get_col') && method_exists($wpdb, 'prepare') && method_exists($wpdb, 'esc_like')) {
            foreach (array('%melipayamak%', '%mellipayamak%') as $pattern) {
                $sql = $wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC LIMIT 250", $pattern);
                $found_names = $wpdb->get_col($sql);
                foreach ((array) $found_names as $name) {
                    if (self::is_sms_plugin_option_candidate_name((string) $name)) { $option_names[(string) $name] = true; }
                }
            }
        }
        $option_names = array_slice(array_keys($option_names), 0, 500);
        $candidates = array();

        // The legacy plugin stores these as three exact, separate options. Do not combine arbitrary keys.
        $legacy_names = array('username' => 'melipayamak_username', 'password' => 'melipayamak_password', 'from' => 'melipayamak_tel');
        $legacy_credentials = array();
        $legacy_keys = array();
        foreach ($legacy_names as $field => $option_name) {
            $value = get_option($option_name, null);
            if (self::sms_discovery_value_usable($value)) {
                $legacy_credentials[$field] = (string) $value;
                $legacy_keys[$field] = $option_name;
            }
        }
        if ($legacy_credentials) {
            $complete = self::sms_discovery_value_usable($legacy_credentials['username'] ?? '') && self::sms_discovery_value_usable($legacy_credentials['password'] ?? '') && self::sms_discovery_value_usable($legacy_credentials['from'] ?? '');
            $candidates[] = array(
                'option_name' => 'melipayamak_username + melipayamak_password + melipayamak_tel',
                'scope' => 'legacy_scalars', 'keys' => $legacy_keys, 'credentials' => $legacy_credentials,
                'complete' => $complete, 'score' => 180 + (count($legacy_credentials) * 10) + ($complete ? 60 : 0),
            );
        }

        foreach ($option_names as $option_name) {
            if ($option_name === self::OPTION || strpos($option_name, '_transient_') === 0 || strpos($option_name, 'theme_mods_') === 0 || strpos($option_name, 'wsm_') === 0) { continue; }
            $value = get_option($option_name, null);
            if (is_string($value)) {
                $trimmed = ltrim($value);
                if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                    $decoded = json_decode($value, true);
                    if (is_array($decoded)) { $value = $decoded; }
                }
            }
            if (!is_array($value) && !is_object($value)) { continue; }
            $provider = self::selected_sms_provider($value);
            if ($provider !== '' && !self::is_melipayamak_provider($provider)) { continue; }
            $provider_is_meli = self::is_melipayamak_provider($provider);
            $explicit_option = self::is_melipayamak_provider($option_name);
            $groups = array();
            self::walk_theme_sms_fields($value, $option_name, array(), '', self::is_sms_context_key($option_name), $groups, 0);
            foreach ($groups as $scope => $fields) {
                if (!is_array($fields) || !$fields) { continue; }
                $scope_key = self::normalized_option_key($scope);
                $explicit_scope = self::is_melipayamak_provider($scope);
                $allowed_scope = $explicit_scope || ($explicit_option && $scope === 'root') || ($provider_is_meli && in_array($scope_key, array('root', 'sms'), true));
                if (!$allowed_scope) { continue; }
                $keys = array();
                $credentials = array();
                foreach ($fields as $field => $entry) {
                    if (!is_array($entry) || !isset($entry['path'])) { continue; }
                    $keys[$field] = (string) $entry['path'];
                    if (isset($entry['value'])) { $credentials[$field] = (string) $entry['value']; }
                }
                if (!self::sms_discovery_value_usable($credentials['password'] ?? '') && self::sms_discovery_value_usable($credentials['api_key'] ?? '')) {
                    $credentials['password'] = $credentials['api_key'];
                    $keys['password'] = isset($keys['api_key']) ? $keys['api_key'] : '';
                }
                unset($credentials['api_key'], $keys['api_key']);
                $complete = self::sms_discovery_value_usable($credentials['username'] ?? '') && self::sms_discovery_value_usable($credentials['password'] ?? '') && self::sms_discovery_value_usable($credentials['from'] ?? '');
                $score = 100 + (count($credentials) * 10) + ($complete ? 60 : 0);
                if ($provider_is_meli) { $score += 40; }
                if ($explicit_option || $explicit_scope) { $score += 60; }
                $candidates[] = array('option_name' => $option_name, 'scope' => $scope, 'keys' => $keys, 'credentials' => $credentials, 'complete' => $complete, 'score' => $score);
            }
        }
        self::$plugin_discovery_cache = self::finalize_discovery_candidates($candidates);
        return self::$plugin_discovery_cache;
    }

    private static function is_sms_plugin_option_candidate_name($name) {
        $name = strtolower(trim((string) $name));
        if ($name === '' || $name === self::OPTION || $name === 'digit_melipayamak' || strpos($name, '_transient_') === 0 || strpos($name, 'theme_mods_') === 0 || strpos($name, 'wsm_') === 0) { return false; }
        $normalized = self::normalized_option_key($name);
        if (strpos($normalized, 'melipayamak') !== false || strpos($normalized, 'mellipayamak') !== false) { return true; }
        return in_array($name, array(
            'sms_main_settings', 'wpsms_settings', 'wp_sms_settings', 'wp_sms', 'wpmpsms', 'wpmpsms_options',
            'sms_settings', 'sms_options', 'sms_gateway_settings', 'sms_provider', 'woocommerce_sms',
            'woocommerce_sms_settings', 'woo_sms',
        ), true);
    }

    private static function is_theme_option_candidate_name($name, $theme_slugs, $generic_names) {
        $name = strtolower(trim((string) $name));
        if ($name === '' || strpos($name, '_transient_') === 0 || strpos($name, 'theme_mods_') === 0 || strpos($name, 'wsm_') === 0) { return false; }
        if (in_array($name, $generic_names, true)) { return true; }
        if (strpos($name, 'theme') !== false) { return true; }
        $normalized = self::normalized_option_key($name);
        foreach ((array) $theme_slugs as $slug => $enabled) {
            $slug = self::normalized_option_key($slug);
            if (strlen($slug) >= 5 && strpos($normalized, $slug) !== false) { return true; }
        }
        return false;
    }

    private static function theme_option_name_score($name, $theme_slugs) {
        $name = strtolower((string) $name);
        $normalized = self::normalized_option_key($name);
        $score = 0;
        foreach ((array) $theme_slugs as $slug => $enabled) {
            $slug = self::normalized_option_key($slug);
            if (strlen($slug) >= 5 && strpos($normalized, $slug) !== false) { $score = max($score, 120); }
        }
        if (in_array($name, array('theme_options', 'my_theme_options', 'theme-options', 'theme_settings', 'theme_options_data', 'theme_option'), true)) { $score = max($score, 85); }
        elseif (strpos($name, 'theme') !== false) { $score = max($score, 55); }
        if (strpos($normalized, 'sms') !== false) { $score += 5; }
        return $score;
    }

    public static function compare_theme_candidates($a, $b) {
        $score_a = isset($a['score']) ? (int) $a['score'] : 0;
        $score_b = isset($b['score']) ? (int) $b['score'] : 0;
        if ($score_a === $score_b) { return strcmp((string) $a['option_name'] . ':' . (string) $a['scope'], (string) $b['option_name'] . ':' . (string) $b['scope']); }
        return $score_a > $score_b ? -1 : 1;
    }

    private static function normalized_option_key($key) {
        $key = strtolower((string) $key);
        if (function_exists('remove_accents')) { $key = remove_accents($key); }
        $normalized = preg_replace('/[^a-z0-9]+/', '', $key);
        return is_string($normalized) ? $normalized : '';
    }

    private static function sms_discovery_value_usable($value) {
        if (!is_scalar($value)) { return false; }
        $value = trim((string) $value);
        if ($value === '') { return false; }
        $lower = strtolower($value);
        if (in_array($lower, array('null','none','false','hidden','(hidden)','not set','not configured','********','••••'), true)) { return false; }
        $masked = preg_match('/^[*#xX•·]{3,}$/u', $value);
        return $masked === 0;
    }

    private static function is_sms_context_key($key) {
        $key = self::normalized_option_key($key);
        return strpos($key, 'sms') !== false || strpos($key, 'melipayamak') !== false || strpos($key, 'mellipayamak') !== false || strpos($key, 'payamak') !== false || strpos($key, 'meli') === 0 || strpos($key, 'melli') === 0 || (strpos($key, 'national') === 0 && self::theme_field_for_key($key) !== '');
    }

    private static function theme_field_for_key($key) {
        $stripped = self::normalized_option_key($key);
        $prefixes = array('melipayamak', 'mellipayamak', 'smsgateway', 'gateway', 'national', 'payamak', 'melli', 'meli', 'sms');
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($prefixes as $prefix) {
                if (strpos($stripped, $prefix) === 0) {
                    $stripped = substr($stripped, strlen($prefix));
                    $changed = true;
                    break;
                }
            }
        }
        if (in_array($stripped, array('username', 'user', 'login', 'uname', 'userid', 'apiusername', 'apiuser', 'accountusername'), true)) { return 'username'; }
        if (in_array($stripped, array('password', 'pass', 'passwd', 'pwd', 'apipassword', 'apipass'), true)) { return 'password'; }
        if (in_array($stripped, array('key', 'apikey', 'apiapikey'), true)) { return 'api_key'; }
        if (in_array($stripped, array('from', 'sender', 'sendernumber', 'senderid', 'fromnumber', 'line', 'linenumber', 'smsline', 'origin', 'number', 'tel'), true)) { return 'from'; }
        if (in_array($stripped, array('adminmobile', 'adminphone', 'managerphone', 'managermobile', 'adminnumber'), true)) { return 'admin_mobile'; }
        return '';
    }

    private static function walk_theme_sms_fields($value, $option_name, $path, $scope, $context, &$groups, $depth) {
        if ($depth > 10) { return; }
        if (is_object($value)) { $value = get_object_vars($value); }
        if (!is_array($value)) { return; }
        foreach ($value as $key => $child) {
            if (!is_string($key) && !is_int($key)) { continue; }
            $key = (string) $key;
            $next_path = $path;
            $next_path[] = $key;
            $key_context = self::is_sms_context_key($key);
            if (is_array($child) || is_object($child)) {
                $next_scope = $key_context ? implode('.', $next_path) : $scope;
                self::walk_theme_sms_fields($child, $option_name, $next_path, $next_scope, $context || $key_context, $groups, $depth + 1);
                continue;
            }
            $field = self::theme_field_for_key($key);
            if ($field === '' || !($context || $key_context) || !is_scalar($child)) { continue; }
            $value_string = (string) $child;
            if (trim($value_string) === '') { continue; }
            $group = $scope !== '' ? $scope : 'root';
            if (!isset($groups[$group])) { $groups[$group] = array(); }
            $priority = strlen(self::normalized_option_key($key));
            if (!isset($groups[$group][$field]) || $priority > (int) $groups[$group][$field]['priority']) {
                $groups[$group][$field] = array('value' => $value_string, 'path' => implode('.', $next_path), 'priority' => $priority);
            }
        }
    }

    private static function log_theme_fallback($theme, $manual_ready) {
        $transient = 'wsm_sms_theme_config_notice_v1';
        if (get_transient($transient)) { return; }
        $option_name = isset($theme['option_name']) ? sanitize_text_field((string) $theme['option_name']) : '';
        if (!empty($theme['ambiguous'])) {
            $action = 'sms_theme_settings_ambiguous';
            $detail = 'چند گزینهٔ قالب برای پیامک هم‌زمان پیدا شد؛ پیکربندی خودکار به‌دلیل ابهام استفاده نشد.' . ($manual_ready ? ' تنظیمات دستی افزونه به‌عنوان جایگزین استفاده شد.' : ' تنظیمات دستی کامل هم موجود نیست.');
        } elseif ($manual_ready) {
            $action = 'sms_theme_settings_fallback';
            $detail = 'اطلاعات کامل پیامک در تنظیمات قالب پیدا نشد؛ از تنظیمات دستی افزونه به‌عنوان جایگزین استفاده شد.';
        } else {
            $action = 'sms_theme_settings_missing';
            $detail = 'اطلاعات کامل پیامک در تنظیمات قالب یا تنظیمات دستی افزونه موجود نیست؛ ارسال انجام نمی‌شود.';
        }
        if ($option_name !== '') { $detail .= ' Option Name=' . $option_name . '.'; }
        $paths = isset($theme['keys']) && is_array($theme['keys']) ? $theme['keys'] : array();
        if ($paths) {
            $safe_paths = array();
            foreach ($paths as $field => $path) { $safe_paths[] = sanitize_key((string) $field) . '=' . sanitize_text_field((string) $path); }
            $detail .= ' Key paths: ' . implode(', ', $safe_paths) . '.';
        }
        if (class_exists('WSM_Security')) { WSM_Security::log($action, 'warning', 0, $detail); }
        set_transient($transient, 1, 600);
    }

    private static function log_discovery_fallback($plugin, $theme, $manual_ready) {
        $transient = 'wsm_sms_auto_discovery_notice_v2';
        if (get_transient($transient)) { return; }
        $ambiguous = !empty($plugin['ambiguous']) || !empty($theme['ambiguous']);
        if ($ambiguous) {
            $action = 'sms_auto_settings_ambiguous';
            $detail = 'چند گزینهٔ پیامک هم‌زمان پیدا شد؛ به‌دلیل ابهام هیچ اعتبارنامهٔ خودکاری استفاده نشد.';
        } elseif ($manual_ready) {
            $action = 'sms_auto_settings_fallback';
            $detail = 'اعتبارنامهٔ کامل از گزینه‌های پیامک افزونه یا قالب پیدا نشد؛ تنظیمات دستی به‌عنوان جایگزین استفاده شد.';
        } else {
            $action = 'sms_auto_settings_missing';
            $detail = 'اعتبارنامهٔ کامل از گزینه‌های پیامک افزونه، قالب یا تنظیمات دستی پیدا نشد؛ ارسال انجام نمی‌شود.';
        }
        foreach (array('plugin' => $plugin, 'theme' => $theme) as $kind => $discovery) {
            if (!is_array($discovery) || empty($discovery['option_name'])) { continue; }
            $detail .= ' ' . $kind . '_option=' . sanitize_text_field((string) $discovery['option_name']) . '.';
            $paths = isset($discovery['keys']) && is_array($discovery['keys']) ? $discovery['keys'] : array();
            if ($paths) {
                $safe_paths = array();
                foreach ($paths as $field => $path) { $safe_paths[] = sanitize_key((string) $field) . '=' . sanitize_text_field((string) $path); }
                $detail .= ' key_paths=' . implode(', ', $safe_paths) . '.';
            }
        }
        if (class_exists('WSM_Security')) { WSM_Security::log($action, 'warning', 0, $detail); }
        set_transient($transient, 1, 600);
    }

    /** آدرس سرویس؛ فقط برای تست با سرور شبیه‌ساز قابل تغییر است. */
    public static function endpoint() {
        return apply_filters('wsm_sms_endpoint', self::ENDPOINT);
    }

    /** آدرس استعلام اعتبار پنل پیامک ملی‌پیامک. */
    public static function credit_endpoint() {
        return apply_filters('wsm_sms_credit_endpoint', self::CREDIT_ENDPOINT);
    }

    /**
     * @param bool   $sent    اگر یک افزونهٔ دیگر قبلاً ارسال کرده باشد، همان را برمی‌گردانیم.
     * @param string $message متن پیامک
     * @return bool
     */
    public static function send($sent, $message) {
        if ($sent) {
            return true;
        }
        if (!self::is_active()) {
            return false;
        }
        $result = self::dispatch((string) $message);
        if (!$result['ok']) {
            WSM_Security::log('sms_failed', 'warning', 0, $result['detail']);
        }
        return $result['ok'];
    }

    /**
     * پیام آزمایشی از صفحهٔ تنظیمات (حتی وقتی هشدار خاموش است).
     * @return array { ok: bool, detail: string, provider_ref?: string, provider_acceptance?: string }
     */
    public static function send_test() {
        delete_transient('wsm_sms_provider_test_v1');
        $config = self::effective_config();
        if (!self::credentials_ready($config)) {
            return array('ok' => false, 'provider_acceptance' => 'not_sent', 'detail' => 'نام کاربری، رمز و شمارهٔ ارسال‌کنندهٔ ملی‌پیامک کامل نیست.');
        }
        $mobile = isset($config['admin_mobile']) ? (string) $config['admin_mobile'] : '';
        if ($mobile === '') {
            return array('ok' => false, 'provider_acceptance' => 'not_sent', 'detail' => 'شمارهٔ مدیر برای دریافت پیامک آزمایشی ثبت نشده است.');
        }
        $name = get_bloginfo('name');
        $message = 'پیام آزمایشی هشدار امنیتی ' . ($name !== '' ? $name : 'فروشگاه');
        $result = self::dispatch_to_internal($message, $mobile, 'admin_test', $config);
        if (!empty($result['ok'])) {
            set_transient('wsm_sms_provider_test_v1', self::test_fingerprint($config), 30 * DAY_IN_SECONDS);
        } else {
            delete_transient('wsm_sms_provider_test_v1');
        }
        $test_acceptance = (isset($result['provider_acceptance']) && in_array((string) $result['provider_acceptance'], array('accepted', 'rejected', 'unknown', 'not_sent'), true)) ? (string) $result['provider_acceptance'] : 'unknown';
        WSM_Security::log(!empty($result['ok']) ? 'sms_test_ok' : 'sms_test_failed', !empty($result['ok']) ? 'info' : 'warning', 0, 'provider_acceptance=' . $test_acceptance);
        // Do not persist the test recipient in the club SMS log; it is a private admin number.
        return $result;
    }

    /**
     * ارسال واقعی یک پیام و تفسیر پاسخ. هیچ‌وقت رمز یا شماره در نتیجه برنمی‌گردد.
     * @return array { ok: bool, detail: string, provider_ref?: string, provider_acceptance?: string }
     */
    public static function dispatch($text) {
        $c = self::effective_config();
        return self::dispatch_to($text, isset($c['admin_mobile']) ? $c['admin_mobile'] : '');
    }

    // DO NOT ADD LINKS TO OTP MESSAGES (MeliPayamak Error 14)
    /** ارسال به شمارهٔ مشخص؛ برای هشدارهای عضویت فقط پس از رضایت ثبت‌شدهٔ عضو فراخوانی شود.
     * @param string $context Optional allow-listed flow label used only for safe OTP diagnostics.
     * @return array { ok: bool, detail: string, provider_ref?: string, provider_acceptance?: string }
     */
    public static function dispatch_to($text, $to, $context = 'generic') {
        $context = self::diagnostic_context($context);
        if(self::admin_recipient_blocked($to,$context))return self::admin_sms_blocked_result();
        $auth=self::is_authentication_otp_context($context);if($auth)self::$authentication_dispatch_depth++;
        try { return self::dispatch_admitted($text,$to,$context); }
        finally { if($auth)self::$authentication_dispatch_depth--; }
    }

    private static function dispatch_admitted($text,$to,$context) {
        $pattern=self::athlete_theme_pattern_config($context);
        if(is_array($pattern)) { return self::dispatch_athlete_theme_pattern($text,$to,$pattern,$context); }
        $config = self::effective_config();
        $enabled = self::is_enabled();
        $configured = self::credentials_ready($config);
        $alert_independent = self::is_alert_independent_dispatch_context($context);
        if ((!$enabled && !$alert_independent) || !$configured) {
            $fields = self::diagnostic_config_fields($config, $enabled);
            $fields['reason'] = self::diagnostic_block_reason($enabled, $configured);
            self::log_dispatch_diagnostic('sms_dispatch_blocked', $context, $fields);
            return array('ok' => false, 'provider_acceptance' => 'not_sent', 'detail' => 'سرویس پیامک غیرفعال یا ناقص است.');
        }
        return self::dispatch_to_internal($text, $to, $context, $config);
    }

    /** Private path reserved for explicitly confirmed tests and validated SMS dispatches. */
    private static function dispatch_to_internal($text, $to, $context = 'generic', $config = null) {
        $context = self::diagnostic_context($context);
        if(self::admin_recipient_blocked($to,$context))return self::admin_sms_blocked_result();
        $c = is_array($config) ? $config : self::effective_config();
        $to = is_scalar($to) ? trim((string) $to) : '';
        // Normalize Persian/Arabic-Indic digits before the ASCII-only recipient filter.
        if (class_exists('WSM_Persian_Normalizer') && method_exists('WSM_Persian_Normalizer', 'normalize')) {
            $to = WSM_Persian_Normalizer::normalize($to);
        } else {
            $to = strtr($to, array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
        }
        $to = preg_replace('/[^0-9+]/', '', $to);
        if (!is_string($to)) { $to = ''; }
        if ($to === '' || strlen($to) < 7 || strlen($to) > 20) {
            if (self::is_otp_diagnostic_context($context)) {
                $fields = self::diagnostic_config_fields($c, self::is_enabled());
                $fields['reason'] = 'invalid_destination';
                $fields['destination_valid'] = false;
                self::log_dispatch_diagnostic('sms_dispatch_invalid', $context, $fields);
            }
            return array('ok' => false, 'provider_acceptance' => 'not_sent', 'detail' => 'شمارهٔ مقصد معتبر نیست.');
        }
        if (!self::credentials_ready($c)) {
            $enabled = self::is_enabled();
            $fields = self::diagnostic_config_fields($c, $enabled);
            $fields['reason'] = self::diagnostic_block_reason($enabled, false);
            self::log_dispatch_diagnostic('sms_dispatch_blocked', $context, $fields);
            return array('ok' => false, 'provider_acceptance' => 'not_sent', 'detail' => 'نام کاربری، رمز و شمارهٔ ارسال‌کنندهٔ ملی‌پیامک کامل نیست.');
        }
        $password = self::password_value($c);
        if (!is_string($password) || $password === '') {
            $fields = self::diagnostic_config_fields($c, self::is_enabled());
            $fields['reason'] = 'password_unavailable';
            self::log_dispatch_diagnostic('sms_dispatch_blocked', $context, $fields);
            return array('ok' => false, 'provider_acceptance' => 'not_sent', 'detail' => 'رمز ملی‌پیامک قابل خواندن نیست؛ دوباره در حالت دستی ذخیره کنید.');
        }

        $text = trim((string) $text);
        if (self::is_otp_diagnostic_context($context) || strpos((string) $context, 'otp') !== false) {
            // Hard block any URL/link inside OTP dispatches to prevent Melipayamak Error 14.
            $text = preg_replace('~(?:https?://|www\.)[^\s]+~iu', '', $text);
            $text = preg_replace('/^[ \t]*ورود به پورتال ورزشکار:[ \t]*$/mu', '', (string) $text);
            $text = trim((string) preg_replace('/(?:\r?\n){3,}/', "\n\n", (string) $text));
        }
        if (substr($text, -strlen(self::SUFFIX)) !== self::SUFFIX) {
            $text = rtrim($text) . ' ' . self::SUFFIX;
        }

        $body = http_build_query(array(
            'username' => (string) $c['username'],
            'password' => $password,
            'to'       => $to,
            'from'     => (string) $c['from'],
            'text'     => $text,
            'isflash'  => 'false',
        ), '', '&');

        $res = wp_remote_post(self::endpoint(), array(
            'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 8192,
            'headers' => array('Content-Type' => 'application/x-www-form-urlencoded'),
            'body'    => $body,
        ));
        delete_transient('wsm_sms_credit_v1_' . substr(self::test_fingerprint($c), 0, 16));
        if (is_wp_error($res)) {
            // A timeout/connection error does not prove the provider rejected the request;
            // the SMS may still be queued and delivered later. Log only a safe error code and class.
            $enabled = self::is_enabled();
            $fields = self::diagnostic_config_fields($c, $enabled);
            $fields['http_status'] = 0;
            $fields['provider_acceptance'] = 'unknown';
            $fields['wp_error_code'] = self::safe_wp_error_code($res);
            $fields['transport_class'] = self::transport_error_class($res);
            self::log_dispatch_diagnostic('sms_provider_transport', $context, $fields);
            return array('ok' => false, 'provider_acceptance' => 'unknown', 'detail' => 'خطای اتصال به سرویس پیامک.');
        }

        $http = (int) wp_remote_retrieve_response_code($res);
        $response_body = (string) wp_remote_retrieve_body($res);
        $response_summary = self::provider_response_diagnostic_summary($response_body);
        $parsed = self::parse_response($response_body);
        $provider_acceptance = isset($parsed['provider_acceptance']) ? (string) $parsed['provider_acceptance'] : 'unknown';
        if ($http !== 200 && $provider_acceptance === 'accepted') { $provider_acceptance = 'unknown'; }
        $ok = !empty($parsed['ok']) && $http === 200 && $provider_acceptance === 'accepted';
        $enabled = self::is_enabled();
        $fields = self::diagnostic_config_fields($c, $enabled);
        $fields['http_status'] = $http;
        $fields['provider_acceptance'] = $provider_acceptance;
        $fields['provider_code'] = isset($response_summary['provider_code']) ? $response_summary['provider_code'] : null;
        $fields['response_shape'] = isset($response_summary['response_shape']) ? $response_summary['response_shape'] : 'unknown';
        self::log_dispatch_diagnostic('sms_provider_response', $context, $fields);
        $detail = 'پاسخ سرویس پیامک: ' . $parsed['detail'] . ' (HTTP ' . $http . ')';
        return array(
            'ok' => $ok,
            // This describes provider acceptance only, never delivery to a handset.
            'provider_acceptance' => $provider_acceptance,
            'detail' => $detail,
            'provider_ref' => isset($parsed['provider_ref']) ? substr(sanitize_text_field((string) $parsed['provider_ref']), 0, 100) : '',
        );
    }

    /**
     * تفسیر پاسخ ملی‌پیامک؛ provider_acceptance فقط پذیرش/رد درخواست توسط سرویس را می‌گوید، نه تحویل به گوشی.
     * @return array { ok: bool, detail: string, provider_ref?: string, provider_acceptance: string }
     */
    public static function parse_response($body) {
        $body=trim((string)$body);$data=json_decode($body,true);
        if(is_array($data)&&isset($data['RetStatus'])&&is_scalar($data['RetStatus'])&&preg_match('/^-?\d{1,4}$/D',(string)$data['RetStatus'])){
            $status=(int)$data['RetStatus'];
            if($status===1)return self::parse_send_value(isset($data['Value'])&&is_scalar($data['Value'])?(string)$data['Value']:'',false);
            if(self::error_text($status)!=='خطای ناشناخته')return array('ok'=>false,'provider_acceptance'=>'rejected','detail'=>self::provider_error_detail($status),'provider_ref'=>'');
            return array('ok'=>false,'provider_acceptance'=>'unknown','detail'=>'پاسخ نامشخص سرویس','provider_ref'=>'');
        }
        return self::parse_send_value($body,true);
    }

    /** RetStatus=1 only confirms the envelope; Value can still be an error code. */
    private static function parse_send_value($value,$legacy_one=false) {
        $value=trim((string)$value);
        if(!preg_match('/^-?\d{1,22}$/D',$value))return array('ok'=>false,'provider_acceptance'=>'unknown','detail'=>'پاسخ نامشخص','provider_ref'=>'');
        $small=strlen(ltrim($value,'-0'))<=3;$n=$small?(int)$value:0;
        if($small&&$n!==1&&self::error_text($n)!=='خطای ناشناخته')return array('ok'=>false,'provider_acceptance'=>'rejected','detail'=>self::provider_error_detail($n),'provider_ref'=>'');
        if(($legacy_one&&$value==='1')||($value[0]!=='-'&&((strlen(ltrim($value,'0'))>3)||($small&&$n>100))))return array('ok'=>true,'provider_acceptance'=>'accepted','detail'=>'درخواست توسط سرویس پذیرفته شد','provider_ref'=>$value==='1'?'':substr($value,0,100));
        return array('ok'=>false,'provider_acceptance'=>'unknown','detail'=>'شناسهٔ ارسال معتبر دریافت نشد','provider_ref'=>'');
    }

    /** Translate known JSON/service error codes without echoing provider payloads or credentials. */
    private static function provider_error_detail($code) {
        $code = (int) $code;
        $description = self::error_text($code);
        $detail = 'کد خطای سرویس ' . $code;
        if ($description !== 'خطای ناشناخته') { $detail .= ': ' . $description; }
        return $detail;
    }

    /** متن فارسی کدهای خطای مستندات رسمی */
    public static function error_text($code) {
        $map = array(
            0   => 'نام کاربری یا رمز اشتباه است',
            2   => 'اعتبار پنل پیامکی کافی نیست',
            3   => 'محدودیت تعداد ارسال روزانه',
            4   => 'محدودیت حجم هر ارسال',
            5   => 'شمارهٔ ارسال‌کننده معتبر نیست',
            6   => 'سامانه در حال به‌روزرسانی است',
            7   => 'متن شامل کلمات فیلترشده است',
            9   => 'خط عمومی برای ارسال وب‌سرویس مجاز نیست؛ خط اختصاصی/مجاز وب‌سرویس را در فیلد from وارد کنید',
            10  => 'پنل پیامکی فعال نیست',
            11  => 'درخواست در وضعیت ارسال نشده است',
            12  => 'احراز هویت پنل کامل نیست',
            14  => 'متن شامل لینک است',
            15  => 'عبارت «لغو11» در انتهای متن نیست',
            16  => 'شمارهٔ گیرنده‌ای یافت نشد',
            17  => 'متن پیامک خالی است',
            18  => 'شمارهٔ گیرنده نامعتبر است',
            35  => 'شمارهٔ گیرنده در لیست سیاه مخابرات است',
            108 => 'آی‌پی سرور مسدود شده است',
            109 => 'تنظیم آی‌پی مجاز در پنل ملی‌پیامک الزامی است',
            110 => 'استفاده از APIKey به‌جای رمز الزامی است',
            111 => 'IP درخواست‌کننده برای سرویس معتبر نیست',
        );
        $key = abs((int) $code);
        return isset($map[$key]) ? $map[$key] : 'خطای ناشناخته';
    }
}

