<?php
/** Account wallet integration; no table/schema changes. */
if (!defined('ABSPATH')) exit;
function wsm_unified_declare_topup_order() { if(!class_exists('WSM_Wallet_Topup_Order',false)){class WSM_Wallet_Topup_Order extends WC_Order {public function get_type(){return 'wallet_topup';}}} }
class WSM_Unified_Wallet {
    const META='_wsm_linked_member_id';
    public static function register() {
        add_action('init',array(__CLASS__,'order_type'),8);
        add_action('init',array(__CLASS__,'endpoint'),9);
        foreach(array('woocommerce_payment_complete','woocommerce_order_status_processing','woocommerce_order_status_completed','woocommerce_order_status_failed') as $hook) add_action($hook,array(__CLASS__,'bootstrap_for_wallet_order'),1,1);
        add_filter('woocommerce_account_menu_items',array(__CLASS__,'menu'),20);
        add_action('woocommerce_account_wallet_endpoint',array(__CLASS__,'render'));
        add_action('template_redirect',array(__CLASS__,'post'),5);
        add_filter('woocommerce_get_return_url',array(__CLASS__,'return_url'),200,2);
        add_filter('woocommerce_available_payment_gateways',array(__CLASS__,'topup_gateways'),1200);
    }
    private static function bootstrap() { if(!class_exists('WSM_Club',false))require_once WSM_PATH.'includes/bootstrap.php'; }
    public static function order_type() {
        if(!function_exists('wc_register_order_type')||!class_exists('WC_Order')||wc_get_order_type('wallet_topup')||post_type_exists('wallet_topup'))return;
        wsm_unified_declare_topup_order();
        wc_register_order_type('wallet_topup',array('label'=>'شارژ کیف پول','labels'=>array('name'=>'شارژ کیف پول','singular_name'=>'شارژ کیف پول'),'class_name'=>'WSM_Wallet_Topup_Order','public'=>false,'publicly_queryable'=>false,'exclude_from_search'=>true,'show_ui'=>false,'show_in_menu'=>false,'show_in_rest'=>false,'supports'=>false,'capability_type'=>'shop_order','map_meta_cap'=>true,'add_order_meta_boxes'=>false,'exclude_from_order_count'=>true,'exclude_from_order_views'=>true,'exclude_from_order_webhooks'=>true,'exclude_from_order_reports'=>true,'exclude_from_order_sales_reports'=>true,'is_paid'=>true,'is_created_via_ui'=>false));
    }
    public static function bootstrap_for_wallet_order($id) {
        if(class_exists('WSM_Rest_API',false)||!function_exists('wc_get_order'))return;
        $o=wc_get_order(absint($id));if($o&&$o->get_type()==='wallet_topup'&&$o->get_meta('_wsm_wallet_uuid'))self::bootstrap();
    }
    public static function endpoint() {
        add_rewrite_endpoint('wallet',EP_ROOT|EP_PAGES);
        if(get_option('wsm_wallet_endpoint_2320')!=='1') { flush_rewrite_rules(false); update_option('wsm_wallet_endpoint_2320','1',false); }
    }
    public static function menu($items) {
        $result=array();foreach($items as $k=>$v){if($k==='customer-logout')$result['wallet']='کیف پول';$result[$k]=$v;}if(!isset($result['wallet']))$result['wallet']='کیف پول';return $result;
    }
    public static function has_topup($order=null) {
        if($order&&($order->get_type()==='wallet_topup'||$order->get_meta('_wsm_wallet_uuid')||$order->get_meta('_wsm_wallet_topup_uuid')))return true;
        $items=$order?$order->get_items('line_item'):(function_exists('WC')&&WC()->cart?WC()->cart->get_cart():array());
        foreach($items as $item){
            if($order){$p=$item->get_product();$id=$p?$p->get_id():$item->get_product_id();if($item->meta_exists('_wsm_wallet_topup'))return true;}
            else {$id=(int)($item['variation_id']?:($item['product_id']??0));if(array_key_exists('_wsm_wallet_topup',$item))return true;}
            if($id&&(metadata_exists('post',$id,'_wsm_wallet_topup')||(($parent=(int)wp_get_post_parent_id($id))&&metadata_exists('post',$parent,'_wsm_wallet_topup'))))return true;
        }return false;
    }
    public static function topup_gateways($gateways) {
        if(!is_array($gateways))return array();
        $order=null;if(function_exists('is_wc_endpoint_url')&&is_wc_endpoint_url('order-pay'))$order=wc_get_order(absint(get_query_var('order-pay')));
        if(!self::has_topup($order))return $gateways;
        self::bootstrap();$settings=WSM_Club_Operations::settings();$gid=(string)($settings['portal_default_gateway']??'');
        // Historical top-up order is pinned to its bank even if settings change later.
        if($order&&$order->get_meta('_wsm_wallet_uuid'))$gid=(string)$order->get_meta('_wsm_wallet_gateway_id');
        $offline=array('bacs','cheque','check','cod','cash','cashondelivery','banktransfer','manual','offline','pos','wsm_pos_cash','wsm_pos_card','wsm_pos_transfer','wsm_store_account','wsm_club_wallet','athlete_portal_zarinpal');$normalized=strtolower(preg_replace('/[^a-z0-9]+/i','',$gid));
        if(!$gid||sanitize_key($gid)!==$gid||in_array($gid,$offline,true)||in_array($normalized,$offline,true)||preg_match('/(^|[-_])(cash|cod|cheque|check|bacs|manual|offline|pos)([-_]|$)/',$gid))return array();
        return isset($gateways[$gid])?array($gid=>$gateways[$gid]):array();
    }
    /** Eligible bank gateways used by the Woo My Account wallet top-up form. */
    public static function charge_gateways() {
        if(!function_exists('WC')||!WC()||!WC()->payment_gateways())return array();
        $all=WC()->payment_gateways()->payment_gateways();if(!is_array($all))return array();
        $offline=array('bacs','cheque','check','cod','cash','cashondelivery','banktransfer','manual','offline','pos','wsm_pos_cash','wsm_pos_card','wsm_pos_transfer','wsm_store_account','wsm_club_wallet','athlete_portal_zarinpal');$out=array();
        foreach($all as $id=>$gateway){if(!is_object($gateway))continue;$key=sanitize_key((string)($gateway->id??$id));$normalized=strtolower(preg_replace('/[^a-z0-9]+/i','',$key));if(!$key||($gateway->enabled??'')!=='yes'||in_array($key,$offline,true)||in_array($normalized,$offline,true)||preg_match('/(^|[-_])(cash|cod|cheque|check|bacs|manual|offline|pos)([-_]|$)/',$key))continue;$out[$key]=$gateway;}
        return $out;
    }
    /** Upgrade only plugin-owned wallet tables to a transactional engine, never WooCommerce/core tables. */
    private static function ensure_wallet_tables_transactional() {
        global $wpdb;
        $tables=array(WSM_Club::table('members'),WSM_Club_Operations::table('financial_ledger'),WSM_Club_Operations::table('financial_accounts'),WSM_Activity_Log::table());
        $lock='wsm_wallet_engine_'.substr(hash('sha256',(string)$wpdb->prefix),0,32);
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!=='1')return false;
        try {
            foreach($tables as $table){
                $row=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$table),ARRAY_A);
                if(!$row)return false;
                if(strtoupper((string)($row['Engine']??''))==='INNODB')continue;
                // These are plugin-owned tables; conversion preserves rows and indexes.
                // Do not auto-convert WordPress/WooCommerce tables because they may be large.
                $quoted='`'.str_replace('`','``',$table).'`';
                if($wpdb->query("ALTER TABLE $quoted ENGINE=InnoDB")===false)return false;
                $check=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$table),ARRAY_A);
                if(!$check||strtoupper((string)($check['Engine']??''))!=='INNODB')return false;
            }
            return true;
        } finally {$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    /** add_finance must not run its DDL or its one-time nested transaction inside a top-up transaction. */
    public static function atomic_topup_ready() {
        global $wpdb;
        // POS-account de-duplication is a separate maintenance task. It may be
        // deferred while a cash session is open and must not disable member
        // wallet charging when the financial core and liability account are sound.
        if((string)get_option('wsm_club_financial_core_version')!=='6')return false;
        // Older installs may have created plugin tables using a non-transactional
        // server default. Repair those owned tables before any payment/order transaction.
        if(!self::ensure_wallet_tables_transactional())return false;
        $tables=array($wpdb->prefix.'woocommerce_order_items',$wpdb->prefix.'woocommerce_order_itemmeta');
        $util='Automattic\\WooCommerce\\Utilities\\OrderUtil';
        $hpos=class_exists($util)&&is_callable(array($util,'custom_orders_table_usage_is_enabled'))&&$util::custom_orders_table_usage_is_enabled();
        if($hpos){$tables[]=$wpdb->prefix.'wc_orders';$tables[]=$wpdb->prefix.'wc_orders_meta';}
        else {$tables[]=$wpdb->posts;$tables[]=$wpdb->postmeta;}
        foreach($tables as $table){$row=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$table),ARRAY_A);if(!$row||strtoupper((string)($row['Engine']??''))!=='INNODB')return false;}
        $account=$wpdb->get_row($wpdb->prepare('SELECT id,account_key,account_type,is_active FROM '.WSM_Club_Operations::table('financial_accounts').' WHERE account_key=%s AND is_active=1 LIMIT 1','club_credit_liability'),ARRAY_A);
        return $account&&(int)$account['is_active']===1&&$account['account_key']==='club_credit_liability'&&$account['account_type']==='virtual';
    }
    private static function err($message) { return new WP_Error('wsm_account_wallet',$message); }
    private static function athlete() {
        if(!function_exists('wsm_athlete_shop_session_valid')||!wsm_athlete_shop_session_valid())return null;
        $cookie=isset($_COOKIE['wsm_athlete_session'])&&is_scalar($_COOKIE['wsm_athlete_session'])?sanitize_text_field(wp_unslash((string)$_COOKIE['wsm_athlete_session'])):'';
        if($cookie==='')return null;$pos=strrpos($cookie,'.');if($pos===false)return null;
        $r=new WP_REST_Request('GET');$r->set_header('X-WSM-Athlete-Token',substr($cookie,0,$pos));
        $m=WSM_Club_Operations::portal16_member($r);return is_wp_error($m)?null:$m;
    }
    /** Read-only; never associates an account implicitly while paying. */
    public static function linked_member($uid) {
        if(!$uid)return null;self::bootstrap();global $wpdb;
        $values=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id=%d AND meta_key=%s",$uid,self::META));
        if($wpdb->last_error||count($values)!==1||!preg_match('/^[1-9][0-9]*$/',(string)$values[0]))return null;
        $id=(int)$values[0];$owners=$wpdb->get_col($wpdb->prepare("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value=%s",self::META,(string)$id));
        if($wpdb->last_error||count($owners)!==1||(int)$owners[0]!==$uid)return null;
        $member=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.WSM_Club::table('members').' WHERE id=%d AND status=%s',$id,'active'));
        return $wpdb->last_error?null:$member;
    }
    private static function locksafe_tables() {
        global $wpdb;foreach(array($wpdb->usermeta,WSM_Club::table('members')) as $table){$s=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$table),ARRAY_A);if(!$s||strtoupper((string)$s['Engine'])!=='INNODB')return false;}return true;
    }
    /** Serialize association creation. Existing athlete requires independently authenticated portal session. */
    public static function ensure_member($uid,$link_athlete=false) {
        self::bootstrap();global $wpdb;$uid=(int)$uid;$user=get_userdata($uid);if(!$user)return self::err('حساب کاربری معتبر نیست.');
        $name='wsm_wlink_'.substr(hash('sha256',$wpdb->prefix),0,35);
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$name))!=='1')return self::err('کیف پول در حال آماده‌سازی است؛ دوباره تلاش کنید.');
        $tx=false;
        try {
            $keys=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id=%d AND meta_key=%s",$uid,self::META));
            if($wpdb->last_error)throw new RuntimeException('db');
            if($keys){$m=self::linked_member($uid);return $m?:self::err('اتصال کیف پول ناسازگار است؛ با پشتیبانی تماس بگیرید.');}
            if(!self::locksafe_tables())return self::err('ذخیره‌سازی امن کیف پول در دسترس نیست.');
            $member=null;
            if($link_athlete){$member=self::athlete();if(!$member)return self::err('ابتدا در همین مرورگر وارد پورتال ورزشکار شوید.');}
            else {
                // Candidate matches only signal that proof is required; WP profile fields are editable.
                $email=trim((string)$user->user_email);$phone=preg_replace('/[^0-9]/','',(string)get_user_meta($uid,'billing_phone',true));
                $found=0;$table=WSM_Club::table('members');
                if($email!=='')$found+=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE email=%s",$email));
                if($phone!=='') {
                    $tail=substr($phone,-10);$candidates=$wpdb->get_col($wpdb->prepare("SELECT phone FROM $table WHERE phone LIKE %s",'%'.$wpdb->esc_like(substr($tail,-7))));
                    foreach((array)$candidates as $candidate){$digits=preg_replace('/[^0-9]/','',(string)$candidate);if(strlen($tail)>=7 && substr($digits,-strlen($tail))===$tail){$found++;break;}}
                }
                if($wpdb->last_error)throw new RuntimeException('lookup');
                if($found)return self::err('برای اتصال امن به پروندهٔ احتمالی، ابتدا وارد پورتال ورزشکار شوید و دکمهٔ اتصال را بزنید؛ یا با پشتیبانی تماس بگیرید.');
            }
            if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException('tx');$tx=true;
            if(!$member){
                $now=current_time('mysql');$code='WU'.strtoupper(bin2hex(random_bytes(16)));
                $data=array('member_code'=>$code,'first_name'=>mb_substr(sanitize_text_field((string)get_user_meta($uid,'first_name',true)),0,100),'last_name'=>mb_substr(sanitize_text_field((string)get_user_meta($uid,'last_name',true)),0,100),'email'=>sanitize_email($user->user_email),'phone'=>'','status'=>'active','created_at'=>$now,'updated_at'=>$now);
                if($wpdb->insert(WSM_Club::table('members'),$data)===false)throw new RuntimeException('member_insert');$mid=(int)$wpdb->insert_id;
            }else{$mid=(int)$member->id;}
            $owners=$wpdb->get_col($wpdb->prepare("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value=%s FOR UPDATE",self::META,(string)$mid));
            if($wpdb->last_error||$owners)throw new RuntimeException('owner_conflict');
            if($wpdb->insert($wpdb->usermeta,array('user_id'=>$uid,'meta_key'=>self::META,'meta_value'=>(string)$mid))!==1)throw new RuntimeException('meta_insert');
            if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit');$tx=false;wp_cache_delete($uid,'user_meta');
            return self::linked_member($uid)?:self::err('اعتبارسنجی اتصال انجام نشد.');
        } catch(Throwable $e) { error_log('[WSM account wallet] '.sanitize_key($e->getMessage()));return self::err('ساخت یا اتصال کیف پول انجام نشد؛ با پشتیبانی تماس بگیرید.'); }
        finally {if($tx)$wpdb->query('ROLLBACK');$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));}
    }
    public static function post() {
        if(!is_user_logged_in()||!isset($_POST['wsm_wallet_action']))return;
        self::bootstrap();$action=sanitize_key(wp_unslash($_POST['wsm_wallet_action']));
        if(!isset($_POST['_wsm_wallet_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wsm_wallet_nonce'])),'wsm_account_wallet')){wc_add_notice('درخواست معتبر نیست؛ دوباره تلاش کنید.','error');wp_safe_redirect(wc_get_account_endpoint_url('wallet'));exit;}
        if($action==='link'){$result=self::ensure_member(get_current_user_id(),true);if(is_wp_error($result))wc_add_notice($result->get_error_message(),'error');else wc_add_notice('کیف پول متصل شد.','success');wp_safe_redirect(wc_get_account_endpoint_url('wallet'));exit;}
        if($action==='topup'){
            $member=self::linked_member(get_current_user_id());
            $amount_input=isset($_POST['amount'])&&is_scalar($_POST['amount'])&&preg_match('/\A[0-9]{1,13}(?:\.[0-9]{1,6})?\z/D',(string)wp_unslash($_POST['amount']))?sanitize_text_field((string)wp_unslash($_POST['amount'])):'';
            $raw=$amount_input;
            $result=$member?WSM_Rest_API::account_wallet_checkout($member,get_current_user_id(),$raw,isset($_POST['wsm_wallet_uuid'])?sanitize_text_field(wp_unslash($_POST['wsm_wallet_uuid'])):'',isset($_POST['wsm_wallet_gateway'])?sanitize_key(wp_unslash($_POST['wsm_wallet_gateway'])):''):self::err('اتصال معتبر کیف پول پیدا نشد.');
            if(!is_wp_error($result)&&!empty($result['payment_url'])){wp_safe_redirect($result['payment_url']);exit;}
            wc_add_notice(is_wp_error($result)?$result->get_error_message():'ساخت سفارش شارژ ناموفق بود.','error');wp_safe_redirect(wc_get_account_endpoint_url('wallet'));exit;
        }
    }
    public static function return_url($url,$order){return $order&&$order->get_meta('_wsm_account_wallet_user')?wc_get_account_endpoint_url('wallet'):$url;}
    public static function render() {
        if(!is_user_logged_in()){echo '<p>برای مشاهدهٔ کیف پول وارد شوید.</p>';return;}
        self::bootstrap();nocache_headers();$m=self::ensure_member(get_current_user_id());
        echo '<style>
        .wsm-account-wallet{--wsm-wallet-accent:#2769c8;--wsm-wallet-ink:#202b3c;--wsm-wallet-muted:#687386;direction:rtl;text-align:right;max-width:900px;margin:0 auto;padding:clamp(12px,3vw,24px);box-sizing:border-box;color:var(--wsm-wallet-ink);font:inherit;line-height:1.8}
        .wsm-account-wallet *{box-sizing:border-box}.wsm-account-wallet h2{font-size:clamp(20px,4vw,28px);margin:0 0 16px}.wsm-account-wallet h3{font-size:18px;margin:24px 0 10px}
        .wsm-wallet-balance{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:18px;border-radius:16px;background:linear-gradient(130deg,#eef5ff,#f7faff);border:1px solid #dbe8fb}
        .wsm-wallet-balance strong{font-size:clamp(20px,5vw,30px);color:#1455a5;white-space:nowrap}.wsm-wallet-panel{margin-top:16px;padding:18px;border:1px solid #e4e8ef;border-radius:14px;background:#fff;box-shadow:0 5px 22px rgba(27,44,73,.05)}
        .wsm-wallet-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;align-items:end}.wsm-wallet-form label{display:grid;gap:6px;font-weight:600}.wsm-wallet-form input,.wsm-wallet-form select{width:100%;min-height:46px;border:1px solid #cfd6e1;border-radius:9px;padding:9px 12px;font:inherit;background:#fff;color:inherit}
        .wsm-wallet-form button,.wsm-wallet-link button{min-height:46px;border:0;border-radius:9px;padding:9px 18px;background:var(--wsm-wallet-accent);color:#fff;font:inherit;font-weight:700;cursor:pointer}.wsm-wallet-form button{grid-column:1/-1}.wsm-wallet-hint{color:var(--wsm-wallet-muted);font-size:.92em;margin:8px 0 0}
        .wsm-wallet-table-wrap{overflow-x:auto;border:1px solid #e4e8ef;border-radius:12px}.wsm-wallet-table{width:100%;border-collapse:collapse;min-width:560px}.wsm-wallet-table th,.wsm-wallet-table td{padding:11px 12px;text-align:right;border-bottom:1px solid #edf0f4;vertical-align:top}.wsm-wallet-table th{background:#f6f8fb;font-size:.9em}.wsm-wallet-table tr:last-child td{border-bottom:0}.wsm-wallet-positive{color:#16804a;font-weight:700}.wsm-wallet-negative{color:#b42336;font-weight:700}
        @media(max-width:600px){.wsm-account-wallet{padding:12px}.wsm-wallet-form{grid-template-columns:1fr}.wsm-wallet-form button{grid-column:auto}.wsm-wallet-panel{padding:14px}.wsm-wallet-balance{align-items:flex-start;flex-direction:column}}
        </style><section dir="rtl" class="wsm-account-wallet"><h2>کیف پول باشگاه</h2>';
        if(is_wp_error($m)){
            echo '<div class="wsm-wallet-panel"><p>'.esc_html($m->get_error_message()).'</p><form class="wsm-wallet-link" method="post">';wp_nonce_field('wsm_account_wallet','_wsm_wallet_nonce');echo '<button type="submit" name="wsm_wallet_action" value="link">اتصال کیف پول ورزشکار</button></form></div></section>';return;
        }
        echo '<div class="wsm-wallet-balance"><span>موجودی قابل استفاده</span><strong>'.wp_kses_post(wc_price($m->card_balance)).'</strong></div>';
        $bank_gateways=self::charge_gateways();$settings=WSM_Club_Operations::settings();$wallet_config=class_exists('WSM_Rest_API')?WSM_Rest_API::portal16_config():array();$wallet_config=$wallet_config['modules']['wallet']??array();$preferred=(string)($wallet_config['default_gateway_id']??'');if($preferred==='')$preferred=(string)($settings['portal_default_gateway']??'');$decimals=function_exists('wc_get_price_decimals')?min(6,max(0,(int)wc_get_price_decimals())):2;$minimum=max((float)($wallet_config['min_charge']??0),pow(10,-$decimals));$maximum=(float)($wallet_config['max_charge']??5000000);
        $suggested=isset($_GET['wsm_wallet_shortfall'])&&is_scalar($_GET['wsm_wallet_shortfall'])?sanitize_text_field(wp_unslash((string)$_GET['wsm_wallet_shortfall'])):'';
        if(!preg_match('/\A[0-9]{1,13}(?:\.[0-9]{1,6})?\z/D',$suggested))$suggested='';
        if($suggested!=='')echo '<div class="woocommerce-info" role="status">برای تکمیل سفارش، دست‌کم <strong>'.wp_kses_post(wc_price((float)$suggested)).'</strong> به کیف پول اضافه کنید. مبلغ زیر بر اساس کسری محاسبه‌شده پیشنهاد شده است.</div>';
        echo '<div class="wsm-wallet-panel"><h3 style="margin-top:0">افزایش موجودی</h3>';
        // My Account wallet belongs to the WooCommerce customer account. Do not couple its top-ups to the athlete-portal module toggle.
        if($bank_gateways){echo '<form class="wsm-wallet-form" method="post">';wp_nonce_field('wsm_account_wallet','_wsm_wallet_nonce');echo '<input type="hidden" name="wsm_wallet_uuid" value="'.esc_attr(wp_generate_uuid4()).'"><label for="wsm-wallet-amount">مبلغ شارژ ('.esc_html(wc_format_decimal($minimum,$decimals)).' تا '.esc_html(wc_format_decimal($maximum,$decimals)).' '.esc_html(get_woocommerce_currency()).')<input id="wsm-wallet-amount" type="number" inputmode="decimal" min="'.esc_attr(wc_format_decimal($minimum,$decimals)).'" max="'.esc_attr(wc_format_decimal($maximum,$decimals)).'" step="'.esc_attr(wc_format_decimal(pow(10,-$decimals),$decimals)).'" name="amount" value="'.esc_attr($suggested). '" required></label>';
            if(count($bank_gateways)>1){echo '<label for="wsm-wallet-gateway">درگاه بانکی<select id="wsm-wallet-gateway" name="wsm_wallet_gateway" required><option value="">انتخاب درگاه</option>';foreach($bank_gateways as $id=>$gateway)echo '<option value="'.esc_attr($id).'" '.selected($preferred,$id,false).'>'.esc_html($gateway->get_title()).'</option>';echo '</select></label>';}
            elseif(count($bank_gateways)===1){$id=(string)key($bank_gateways);echo '<input type="hidden" name="wsm_wallet_gateway" value="'.esc_attr($id).'">';}
            echo '<button type="submit" name="wsm_wallet_action" value="topup">ادامه و پرداخت امن شارژ</button></form><p class="wsm-wallet-hint">پس از تأیید درگاه بانکی، مبلغ به موجودی کیف پول افزوده می‌شود.</p>';
        }else echo '<p role="status">برای شارژ کیف پول، درگاه بانکی فعالی در ووکامرس تنظیم نشده است.</p>';
        echo '</div><h3>تراکنش‌های اخیر</h3>';
        global $wpdb;$table=WSM_Club_Operations::table('financial_ledger');$accounts=WSM_Club_Operations::table('financial_accounts');$rows=$wpdb->get_results($wpdb->prepare("SELECT l.title,l.amount,l.account_delta,l.occurred_at,l.source FROM $table l INNER JOIN $accounts a ON a.id=l.account_id WHERE l.member_id=%d AND l.status='posted' AND a.account_key=%s ORDER BY l.id DESC LIMIT 50",(int)$m->id,'club_credit_liability'));
        if(!$rows)echo '<div class="wsm-wallet-panel"><p>تراکنشی ثبت نشده است.</p></div>';else {echo '<div class="wsm-wallet-table-wrap"><table class="wsm-wallet-table"><thead><tr><th scope="col">تاریخ</th><th scope="col">شرح</th><th scope="col">مبلغ تغییر</th><th scope="col">نوع</th></tr></thead><tbody>';foreach($rows as $r){$delta=(float)$r->account_delta;$type=$delta<0?'برداشت':'افزایش';echo '<tr><td>'.esc_html($r->occurred_at).'</td><td>'.esc_html($r->title).'</td><td class="'.($delta<0?'wsm-wallet-negative':'wsm-wallet-positive').'">'.wp_kses_post(wc_price(abs($delta))).'</td><td>'.esc_html($type).'</td></tr>'; }echo '</tbody></table></div>';}
        echo '</section>';
    }

}
