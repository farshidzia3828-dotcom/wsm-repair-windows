<?php
/** Experimental product checkout bridge; not a production release. */
if (!defined('ABSPATH')) exit;
class WSM_Portal_Product_Checkout {
    const CRON='wsm_portal_product_reconcile';
    public static function routes() {
        register_rest_route('wsm/v1','/portal/products/checkout',array('methods'=>'POST','callback'=>array(__CLASS__,'create'),'permission_callback'=>array('WSM_Rest_API','portal16_athlete_permission')));
    }
    public static function schedules($s){$s['wsm_portal_product_five_minutes']=array('interval'=>300,'display'=>'تطبیق سفارش پورتال');return $s;}
    private static function error($message,$status=400){return new WP_Error('wsm_portal_product_checkout',$message,array('status'=>$status));}
    private static function response($o,$replay) {
        if($o->get_payment_method()==='cod'&&$o->get_meta('_wsm_portal_shop_cod')==='1')return array('order_id'=>(int)$o->get_id(),'payment_url'=>'','replayed'=>(bool)$replay,'total'=>(string)$o->get_total(),'status'=>$o->get_status(),'cod'=>true);
        // Use WooCommerce's checkout payment endpoint (including the order ID); a bare checkout query string cannot identify the order.
        $url=add_query_arg(array('pay_for_order'=>'true','key'=>$o->get_order_key()),wc_get_endpoint_url('order-pay',$o->get_id(),wc_get_checkout_url()));$p=wp_parse_url($url);$h=wp_parse_url(home_url('/'));
        $ps=strtolower((string)($p['scheme']??''));$hs=strtolower((string)($h['scheme']??''));
        if(!is_array($p)||!is_array($h)||!in_array($ps,array('http','https'),true)||($hs==='https'&&$ps!=='https')||strtolower((string)($p['host']??''))!==strtolower((string)($h['host']??''))||(int)($p['port']??($ps==='https'?443:80))!==(int)($h['port']??($hs==='https'?443:80))||!empty($p['user'])||!empty($p['pass']))return self::error('نشانی پرداخت معتبر نیست.',500);
        return array('order_id'=>(int)$o->get_id(),'payment_url'=>$url,'replayed'=>(bool)$replay,'total'=>(string)$o->get_total(),'status'=>$o->get_status());
    }
    public static function create($request) {
        global $wpdb;
        $member=WSM_Club_Operations::portal16_member($request);if(is_wp_error($member))return $member;
        $billing_phone=WSM_Club_Operations::portal_product_checkout_normalize_phone($member->phone);
        if(!preg_match('/^09[0-9]{9}$/D',$billing_phone))return self::error('شماره موبایل پرونده معتبر نیست؛ ابتدا شماره را با قالب 09xxxxxxxxx اصلاح کنید.',409);
        $body=$request->get_json_params();
        if(!is_array($body)||array_diff(array_keys($body),array('uuid','items','method','gateway_id','currency','quoted_total','region','address')))return self::error('ساختار درخواست نامعتبر است.');
        $uuid=$body['uuid']??null;$items=$body['items']??null;$method=$body['method']??null;$gid=$body['gateway_id']??'';
        if(!WSM_Rest_API::portal16_uuid($uuid)||!is_array($items)||count($items)<1||count($items)>50||!in_array($method,array('wallet','bank','cod'),true)||!is_string($gid)||sanitize_key($gid)!==$gid||($body['currency']??'')!==get_woocommerce_currency())return self::error('مشخصات سفارش نامعتبر است.');
        $cod_region='';$shipping_cost=0;$shipping_address='';
        if($method==='cod'){$portal=WSM_Rest_API::portal16_config(true);$shop=$portal['modules']['shop']??array();if(empty($shop['cod_enabled']))return self::error('پرداخت درب منزل فعال نیست.',403);if($gid!=='cod')return self::error('درگاه پرداخت درب منزل نامعتبر است.');$requested_region=is_string($body['region']??null)?sanitize_text_field($body['region']):'';$shipping_address=is_string($body['address']??null)?trim(sanitize_textarea_field($body['address'])):'';if(mb_strlen($shipping_address)<8||mb_strlen($shipping_address)>1000)return self::error('نشانی دقیق ۸ تا ۱۰۰۰ نویسه لازم است.');foreach((array)($shop['regions']??array()) as $row){if(is_array($row)&&trim((string)($row['name']??''))!==''&&hash_equals(trim((string)$row['name']),$requested_region)){$cod_region=trim((string)$row['name']);$shipping_cost=(float)($row['cost']??0);break;}}if($cod_region==='')return self::error('منطقهٔ ارسال معتبر نیست.');}
        if($method==='wallet'&&$gid!=='wsm_club_wallet'||$method==='bank'&&$gid==='wsm_club_wallet'||$method==='cod'&&$gid!=='cod')return self::error('درگاه با روش انتخاب‌شده سازگار نیست.');
        // gateway_id identifies an enabled online gateway for validation/idempotency only; checkout lets the buyer choose among active methods.
        $offline=array('bacs','cheque','cod','cash','manual','wsm_pos_cash','wsm_pos_card','wsm_pos_transfer','wsm_store_account','athlete_portal_zarinpal');
        $gateways=WC()->payment_gateways()->payment_gateways();$gateway=$gateways[$gid]??null;
        if(!$gateway||$gateway->enabled!=='yes'||($method==='bank'&&(in_array($gid,$offline,true)||preg_match('/(^|[-_])(cash|cod|cheque|check|bacs|manual|offline|pos)([-_]|$)/',$gid))))return self::error('درگاه انتخابی فعال نیست.',409);
        if($method==='cod'&&($gid!=='cod'||!class_exists('WC_Gateway_COD')))return self::error('روش پرداخت درب منزل در ووکامرس فعال نیست.',409);
        $normalized=array();foreach($items as $item){if(!is_array($item)||array_diff(array_keys($item),array('id','quantity'))||!isset($item['id'],$item['quantity'])||!is_int($item['id'])||!is_int($item['quantity'])||$item['id']<1||$item['quantity']<1||$item['quantity']>100||isset($normalized[$item['id']]))return self::error('کالا یا تعداد نامعتبر است.');$normalized[$item['id']]=$item['quantity'];}ksort($normalized,SORT_NUMERIC);
        $quoted=$body['quoted_total']??null;if(!(is_float($quoted)||is_int($quoted))||!is_finite((float)$quoted)||(float)$quoted<=0)return self::error('مبلغ تأییدشده نامعتبر است.');
        $uuid=strtolower($uuid);$hash=hash('sha256',wp_json_encode(array((int)$member->id,$normalized,$method,$gid,$body['currency'],wc_format_decimal($quoted,6),$cod_region,$shipping_address,wc_format_decimal($shipping_cost,6))));
        // Serialize this adapter's WC order creation, including duplicate UUID checks.
        $lock='wsm_portal_shop_create';
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!=='1')return self::error('ثبت سفارش در حال بررسی است.',503);
        $order=null;$tx=false;
        try {
            $existing=wc_get_orders(array('type'=>'shop_order','status'=>array_merge(array_keys(wc_get_order_statuses()),array('trash')),'limit'=>2,'meta_key'=>'_wsm_portal_shop_uuid','meta_value'=>$uuid,'return'=>'objects'));
            if(count($existing)>1)return self::error('شناسه سفارش تکراری است و نیاز به بررسی دارد.',409);
            if($existing){$order=$existing[0];if((int)$order->get_meta('_wsm_portal_shop_member_id')!==(int)$member->id||!hash_equals((string)$order->get_meta('_wsm_portal_shop_hash'),$hash))return self::error('شناسه سفارش با درخواست دیگری استفاده شده است.',409);return self::response($order,true);}
            $session_gate=WSM_Rest_API::portal16_require_payment_pos_session();if(is_wp_error($session_gate))return $session_gate;
            $products=array();foreach($normalized as $id=>$quantity){$product=wc_get_product($id);if(!$product||$product->get_status()!=='publish'||!$product->is_type('simple')||!in_array(WSM_Products::sales_channel($product),array('athlete_portal_only','in_person_and_athlete_portal','all_channels'),true)||!$product->is_purchasable()||!$product->is_in_stock()||!$product->has_enough_stock($quantity)||($product->is_sold_individually()&&$quantity>1))return self::error('کالا یا موجودی آن تغییر کرده است؛ فروشگاه را بازخوانی کنید.',409);
                if($product->managing_stock()&&!$product->backorders_allowed()&&(!function_exists('wc_reserve_stock_for_order')||!wc_string_to_bool(get_option('woocommerce_manage_stock','yes'))||(int)get_option('woocommerce_hold_stock_minutes',0)<1||!apply_filters('woocommerce_hold_stock_for_checkout',true)))return self::error('رزرو موجودی فروشگاه فعال نیست؛ با مدیریت تماس بگیرید.',409);
                $products[]=array($product,$quantity);}
            // A request may have waited for the creation lock with a stale cron option.
            wp_cache_delete('cron','options');wp_cache_delete('alloptions','options');
            if(!wp_next_scheduled(self::CRON)&&wp_schedule_event(time()+300,'wsm_portal_product_five_minutes',self::CRON,array(),true)!==true)return self::error('تطبیق خودکار پرداخت در دسترس نیست.',503);
            if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException('transaction');$tx=true;
            $create=function(){return wc_create_order(array('status'=>'pending','created_via'=>'wsm-portal-shop'));};$order=class_exists('WSM_SMS')?WSM_SMS::with_new_order_sms_suppressed($create):$create();if(is_wp_error($order)||!$order)throw new RuntimeException('create');
            $order->set_currency($body['currency']);$order->set_billing_first_name($member->first_name);$order->set_billing_last_name($member->last_name);$order->set_billing_phone($billing_phone);if($method!=='bank')$order->set_payment_method($gateway);
            foreach($products as $line){if(!$order->add_product($line[0],$line[1]))throw new RuntimeException('line');}
            if($method==='cod'){$fee=new WC_Order_Item_Fee();$fee->set_name('کرایه ارسال - '.$cod_region);$fee->set_amount($shipping_cost);$fee->set_total($shipping_cost);$fee->set_tax_status('none');$order->add_item($fee);$order->update_meta_data('region',$cod_region);$order->update_meta_data('address',$shipping_address);$order->update_meta_data('shipping_cost',wc_format_decimal($shipping_cost,6));$order->update_meta_data('_wsm_portal_shop_cod','1');}
            $order->calculate_totals();if(wc_format_decimal($order->get_total(),6)!==wc_format_decimal($quoted,6))return new WP_Error('wsm_portal_product_quote_changed','جمع نهایی ووکامرس تغییر کرده است؛ مبلغ تازه را بررسی و دوباره تأیید کنید.',array('status'=>409,'quoted_total'=>(float)$order->get_total(),'currency'=>(string)$order->get_currency()));
            $order->update_meta_data('_wsm_portal_shop_order','1');$order->update_meta_data('_wsm_portal_shop_member_id',(int)$member->id);$order->update_meta_data('_wsm_portal_shop_uuid',$uuid);$order->update_meta_data('_wsm_portal_shop_hash',$hash);$order->update_meta_data('_wsm_portal_shop_status',$method==='cod'?'cod_pending':'unpaid');$order->update_meta_data('_wsm_portal_shop_gateway',$gid);if($method==='bank')$order->update_meta_data('_wsm_portal_shop_checkout_gateways','1');$order->save();
            if(function_exists('wc_reserve_stock_for_order'))wc_reserve_stock_for_order($order);
            $response=self::response($order,false);if(is_wp_error($response))return $response;
            if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit');$tx=false;
            $email_items=array();foreach(array_slice($order->get_items('line_item'),0,20)as$item)$email_items[]=wp_strip_all_tags((string)$item->get_name()).' × '.(int)$item->get_quantity();
            $email_body="شماره سفارش: ".$order->get_order_number()."\nخریدار: ".wp_strip_all_tags($order->get_formatted_billing_full_name())."\nموبایل: ".wp_strip_all_tags((string)$order->get_billing_phone())."\nاقلام: ".implode('، ',$email_items)."\nمبلغ: ".(string)$order->get_total().' '.wp_strip_all_tags((string)$order->get_currency())."\nروش پرداخت: ".wp_strip_all_tags((string)$order->get_payment_method_title())."\nوضعیت: ".wp_strip_all_tags((string)$order->get_status());
            if($method==='cod')$email_body.="\nمنطقه: ".wp_strip_all_tags((string)$order->get_meta('region',true))."\nنشانی: ".wp_strip_all_tags((string)$order->get_meta('address',true));
            WSM_Rest_API::portal16_manager_order_email('shop',(int)$order->get_id(),'سفارش تازهٔ فروشگاه پورتال #'.$order->get_order_number(),$email_body);
            if($method==='cod')self::notify_portal_order((int)$order->get_id(),true);
            return $response;
        }catch(Throwable $e){
            if(is_a($e,'Automattic\\WooCommerce\\Checkout\\Helpers\\ReserveStockException'))return self::error('موجودی کالا کافی نیست؛ فروشگاه را بازخوانی کنید.',409);
            error_log('[WSM portal checkout] '.sanitize_key($e->getMessage()));return self::error('ثبت سفارش انجام نشد؛ با همان شناسه دوباره تلاش کنید.',500);
        }
        finally{if($tx){$wpdb->query('ROLLBACK');if($order&&!is_wp_error($order)){clean_post_cache($order->get_id());wp_cache_delete($order->get_id(),'post_meta');}}$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    private static function notify_portal_order($order_id,$cod_pending=false) {
        $o=wc_get_order(absint($order_id));if(!$o||$o->get_type()!=='shop_order'||(string)$o->get_meta('_wsm_portal_shop_order',true)!=='1')return;
        $member_id=absint($o->get_meta('_wsm_portal_shop_member_id',true));$items=array();
        foreach($o->get_items('line_item') as $line){$items[]=mb_substr(wp_strip_all_tags($line->get_name()),0,35).' × '.(int)$line->get_quantity();if(count($items)>=3)break;}
        $context=array('order_number'=>(string)$o->get_order_number(),'customer_name'=>mb_substr(trim(wp_strip_all_tags($o->get_formatted_billing_full_name())),0,45),'items'=>implode('، ',$items),'amount'=>(string)$o->get_total().' '.$o->get_currency());
        $cfg=WSM_Rest_API::portal16_config();$buffet=$cfg['modules']['buffet']??array();$shop=$cfg['modules']['shop']??array();
        $customer_claim='_wsm_portal_shop_customer_sms_claimed';
        if(!$o->get_meta($customer_claim,true)){
            $customer_enabled=($shop['customer_sms_enabled']??true)===true;
            $customer_once='wsm_portal_shop_customer_sms_once_'.(int)$o->get_id();
            if(add_option($customer_once,array('order_id'=>(int)$o->get_id(),'status'=>'claimed','at'=>time()),'',false)){
                $o->update_meta_data($customer_claim,time());$o->update_meta_data('_wsm_portal_shop_customer_sms_status',$customer_enabled?'claimed':'disabled');$o->save_meta_data();
                if($customer_enabled){
                    $member=WSM_Club_Operations::portal16_member_by_id($member_id);$status='not_sent';
                    if($member&&!is_wp_error($member)){
                        $context['method']=method_exists($o,'get_payment_method_title')?$o->get_payment_method_title():'';$context['reference']=method_exists($o,'get_transaction_id')?$o->get_transaction_id():'';
                        $ctx=$context;$ctx['status']=$cod_pending?'در انتظار پرداخت هنگام تحویل':'پرداخت تأیید شد و سفارش در حال آماده‌سازی است';
                        $sent=WSM_Club_Operations::trigger_sms_event('shop_order_created',$member,$ctx);$status=!empty($sent['ok'])?'sent':'not_sent';
                    }
                    $o->update_meta_data('_wsm_portal_shop_customer_sms_status',$status);$o->save_meta_data();
                    update_option($customer_once,array('order_id'=>(int)$o->get_id(),'status'=>$status,'at'=>time()),false);
                }else{update_option($customer_once,array('order_id'=>(int)$o->get_id(),'status'=>'disabled','at'=>time()),false);}
            }
        }
        if(($shop['staff_sms_enabled']??false)!==true)return;
        $created=$o->get_date_created();if(!$cod_pending&&(!$o->is_paid()||!$o->get_date_paid()))return;
        $event_date=$cod_pending?$created:$o->get_date_paid();$at=$event_date?$event_date->getTimestamp():time();
        if(!class_exists('WSM_SMS')||!WSM_SMS::is_active())return;
        foreach((array)($buffet['staff_sms_recipients']??array()) as $recipient){
            if(!WSM_Rest_API::portal16_buffet_sms_in_shift($recipient,$at))continue;
            $phone=$recipient['phone']??'';if(is_string($phone)&&strpos($phone,WSM_Crypto::VERSION)===0)$phone=WSM_Crypto::decrypt($phone);
            $phone=is_string($phone)?WSM_Rest_API::portal16_buffet_sms_phone($phone):'';
            if($phone===''||WSM_Rest_API::portal16_is_admin_sms_phone($phone))continue;
            $hash=hash('sha256',$phone);$claim='_wsm_portal_shop_staff_sms_'.$hash;
            if($o->get_meta($claim,true))continue;
            $once='wsm_portal_shop_staff_sms_once_'.hash('sha256',(int)$o->get_id().'|'.$hash);
            if(!add_option($once,array('order_id'=>(int)$o->get_id(),'recipient_hash'=>$hash,'status'=>'claimed','at'=>time()),'',false))continue;
            $o->update_meta_data($claim,'claimed');$o->save_meta_data();
            $message='سفارش فروشگاه پورتال #'.$o->get_order_number().' · '.$context['customer_name'].' · '.$context['items'].' · جمع '.$context['amount'];
            try{$sent=WSM_SMS::dispatch_to(mb_substr($message,0,230),$phone,'generic');$status=!empty($sent['ok'])?'sent':((($sent['provider_acceptance']??'')==='unknown')?'unknown':'failed');}catch(Throwable $e){$status='unknown';}
            $o->update_meta_data($claim,$status);$o->save_meta_data();update_option($once,array('order_id'=>(int)$o->get_id(),'recipient_hash'=>$hash,'status'=>$status,'at'=>time()),false);
        }
    }
    public static function paid($id) {
        global $wpdb;
        $o=wc_get_order(absint($id));if(!$o||!$o->get_meta('_wsm_portal_shop_order')||!$o->is_paid()||!$o->get_date_paid())return;
        if($o->get_meta('_wsm_portal_shop_status')==='paid'){self::notify_portal_order((int)$id,false);return;}
        if($o->get_payment_method()==='cod'&&$o->get_meta('_wsm_portal_shop_cod')==='1'){$o->update_meta_data('_wsm_portal_shop_status','cod_collected');$o->save_meta_data();self::notify_portal_order((int)$id,true);return;}
        if($o->get_payment_method()==='wsm_club_wallet'){
            $table=WSM_Club::table('financial_ledger');$accounts=WSM_Club_Operations::table('financial_accounts');
            $rows=$wpdb->get_results($wpdb->prepare("SELECT l.member_id,l.order_id,l.amount,l.kind,l.source,l.status,l.transaction_type,l.account_delta,l.payment_method,a.account_key FROM $table l LEFT JOIN $accounts a ON a.id=l.account_id WHERE l.reference_id=%s",'shop_order_'.(int)$id),ARRAY_A);
            if($wpdb->last_error!==''||count((array)$rows)!==1)return;$r=$rows[0];
            if((int)$r['member_id']!==(int)$o->get_meta('_wsm_portal_shop_member_id')||(int)$r['order_id']!==(int)$id||$r['kind']!=='wallet_topup'||$r['source']!=='shop_wallet_payment'||$r['status']!=='posted'||$r['transaction_type']!=='income'||$r['account_key']!=='club_credit_liability'||$r['payment_method']!=='credit_nasiye'||wc_format_decimal($r['account_delta'],6)!==wc_format_decimal(-((float)$o->get_total()),6)||wc_format_decimal($r['amount'],6)!==wc_format_decimal($o->get_total(),6))return;
        }else{
            $finance=WSM_Club_Operations::record_online_order_finance($id);if(is_wp_error($finance)||!$finance)return;
        }
        $o->update_meta_data('_wsm_portal_shop_status','paid');$o->save_meta_data();self::notify_portal_order((int)$id,false);
    }
    public static function reconcile(){
        if(!function_exists('wc_get_orders'))return;
        $args=array('type'=>'shop_order','status'=>array('processing','completed'),'limit'=>100,'page'=>1,'meta_key'=>'_wsm_portal_shop_status','meta_value'=>'unpaid','return'=>'objects','paginate'=>true);
        $result=wc_get_orders($args);if(!is_object($result)||!isset($result->max_num_pages))return;
        // Work backwards because successful reconciliation removes rows from this query.
        for($page=min(1000,(int)$result->max_num_pages);$page>=1;$page--){$args['page']=$page;$batch=wc_get_orders($args);foreach((array)($batch->orders??array()) as $o)self::paid($o->get_id());}
    }
    // New bank orders intentionally have no selected method: let WooCommerce show its active checkout gateways.
    public static function gateways($gateways){if(!function_exists('is_wc_endpoint_url')||!is_wc_endpoint_url('order-pay'))return $gateways;$o=wc_get_order(absint(get_query_var('order-pay')));if(!$o||!$o->get_meta('_wsm_portal_shop_order'))return $gateways;if($o->get_meta('_wsm_portal_shop_checkout_gateways')==='1'){unset($gateways['wsm_club_wallet']);return $gateways;}$id=(string)$o->get_meta('_wsm_portal_shop_gateway');if($o->get_payment_method()!==''&&$id!==''&&$o->get_payment_method()===$id)return isset($gateways[$id])?array($id=>$gateways[$id]):array();unset($gateways['wsm_club_wallet']);return $gateways;}
    public static function check_stock_before_pay($order){
        if(!$order||!$order->get_meta('_wsm_portal_shop_order'))return;
        try{
            if(!function_exists('wc_reserve_stock_for_order'))throw new RuntimeException('stock_unavailable');
            foreach($order->get_items('line_item') as $line){$p=$line->get_product();if(!$p)throw new RuntimeException('product_missing');if($p->managing_stock()&&!$p->backorders_allowed()&&(!wc_string_to_bool(get_option('woocommerce_manage_stock','yes'))||(int)get_option('woocommerce_hold_stock_minutes',0)<1||!apply_filters('woocommerce_hold_stock_for_checkout',true)))throw new RuntimeException('stock_hold_disabled');}
            wc_reserve_stock_for_order($order);
        }catch(Throwable $e){wc_add_notice('موجودی سفارش برای پرداخت در دسترس نیست؛ فروشگاه را بازخوانی کنید.','error');}
    }
}
add_action('rest_api_init',array('WSM_Portal_Product_Checkout','routes'));
add_filter('cron_schedules',array('WSM_Portal_Product_Checkout','schedules'));
foreach(array('woocommerce_payment_complete','woocommerce_order_status_processing','woocommerce_order_status_completed') as $hook)add_action($hook,array('WSM_Portal_Product_Checkout','paid'),50,1);
add_action(WSM_Portal_Product_Checkout::CRON,array('WSM_Portal_Product_Checkout','reconcile'));
add_action('woocommerce_before_pay_action',array('WSM_Portal_Product_Checkout','check_stock_before_pay'),10,1);
add_action('wsm_club_wallet_recover',function($id){
    if(function_exists('WC'))WC()->payment_gateways();
    if(class_exists('WSM_Club_Wallet_Gateway'))WSM_Club_Wallet_Gateway::recover($id);
},10,1);
add_filter('woocommerce_available_payment_gateways',array('WSM_Portal_Product_Checkout','gateways'),1100);
