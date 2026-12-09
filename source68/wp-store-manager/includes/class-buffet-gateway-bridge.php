<?php
/** WooCommerce payment bridge for athlete buffet orders. */
if (!defined('ABSPATH')) { exit; }

class WSM_Buffet_Gateway_Bridge {
    const RECONCILE='wsm_buffet_gateway_reconcile';
    const PERIOD='wsm_buffet_five_minutes';
    const PENDING='_wsm_bfg_reconcile';
    private static function internal($method,$args=array()){$m=new ReflectionMethod('WSM_Rest_API',$method);$m->setAccessible(true);return $m->invokeArgs(null,$args);}
    private static function error($key,$message,$code=400){return new WP_Error('wsm_buffet_gateway_'.$key,$message,array('status'=>$code));}
    public static function schedules($s){$s[self::PERIOD]=array('interval'=>300,'display'=>'هر پنج دقیقه - تطبیق بوفه');return $s;}
    public static function routes(){register_rest_route('wsm/v1','/portal/buffet/gateway-checkout',array('methods'=>'POST','callback'=>array(__CLASS__,'create'),'permission_callback'=>array('WSM_Rest_API','portal16_athlete_permission')));}
    private static function ensure_reconcile(){if(wp_next_scheduled(self::RECONCILE))return true;$r=wp_schedule_event(time()+300,self::PERIOD,self::RECONCILE,array(),true);return $r===true;}
    private static function payment_url($order){$url=add_query_arg(array('pay_for_order'=>'true','key'=>$order->get_order_key()),wc_get_endpoint_url('order-pay',$order->get_id(),wc_get_checkout_url()));$p=wp_parse_url($url);$h=wp_parse_url(home_url('/'));$ps=is_array($p)?strtolower((string)($p['scheme']??'')):'';$hs=is_array($h)?strtolower((string)($h['scheme']??'')):'';$pp=is_array($p)?(int)($p['port']??($ps==='https'?443:80)):0;$hp=is_array($h)?(int)($h['port']??($hs==='https'?443:80)):0;if(!is_array($p)||!is_array($h)||!in_array($ps,array('http','https'),true)||($hs==='https'&&$ps!=='https')||empty($p['host'])||strtolower($p['host'])!==strtolower($h['host']??'')||$pp!==$hp||!empty($p['user'])||!empty($p['pass']))return self::error('payment_url','نشانی پرداخت امن ووکامرس ساخته نشد.',500);return $url;}
    private static function response($order,$replay){$url=self::payment_url($order);if(is_wp_error($url))return $url;return array('order_id'=>(int)$order->get_id(),'payment_url'=>$url,'replayed'=>(bool)$replay,'paid'=>$order->is_paid()&&$order->get_date_paid()!==null);}
    public static function create($r){
        global $wpdb;$member=WSM_Club_Operations::portal16_member($r);if(is_wp_error($member))return $member;if(!$member||$member->status!=='active')return self::error('member','حساب ورزشکار فعال لازم است.',403);
        $b=$r->get_json_params();if(!is_array($b)||array_diff(array_keys($b),array('uuid','items','currency','menu_revision','quoted_total','gateway_id')))return self::error('fields','ساختار درخواست معتبر نیست.');
        $uuid=$b['uuid']??null;if(!WSM_Rest_API::portal16_uuid($uuid))return self::error('uuid','شناسه درخواست معتبر نیست.');$uuid=strtolower($uuid);$gid=$b['gateway_id']??null;if(!is_string($gid)||$gid!==sanitize_key($gid))return self::error('gateway','درگاه معتبر نیست.');
        $hash=hash('sha256',wp_json_encode(array((int)$member->id,$b['items']??null,$b['currency']??null,$b['menu_revision']??null,$b['quoted_total']??null,$gid)));
        if(!self::ensure_reconcile())return self::error('cron','ثبت شبکهٔ تطبیق خودکار در دسترس نیست.',503);
        $lock=self::internal('portal16_lock');if(is_wp_error($lock))return $lock;$tx=false;$bid=0;$order=null;
        try{
            $existing=self::internal('portal16_lookup_uuid',array($uuid));if($existing){$d=get_post_meta($existing,'_wsm_portal_order',true);if(!is_array($d)||(int)($d['athlete_id']??0)!==(int)$member->id||!hash_equals((string)($d['request_hash']??''),$hash)||($d['payment_method']??'')!=='gateway')return self::error('conflict','شناسه با درخواست دیگری استفاده شده است.',409);$order=wc_get_order((int)($d['wc_order_id']??0));if(!$order)return self::error('missing','سفارش پرداخت یافت نشد.',409);if(!$order->needs_payment()&&!$order->is_paid())return self::error('expired','سفارش قابل پرداخت نیست.',409);return self::response($order,true);}
            $p=WSM_Rest_API::portal16_config();$menu=$p['modules']['buffet'];if(!$p['general']['portal_enabled']||!$menu['enabled'])return self::error('disabled','بوفه فعال نیست.',403);if(($b['currency']??null)!==get_woocommerce_currency())return self::error('currency','واحد پول تغییر کرده است.',409);
            if(!is_string($b['menu_revision']??null)||!hash_equals(WSM_Rest_API::portal16_menu_revision($p),$b['menu_revision']))return self::error('menu','منو تغییر کرده؛ بازخوانی کنید.',409);$q=self::internal('portal16_quote',array($menu,$b['items']??null));if(is_wp_error($q))return $q;
            $quoted=$b['quoted_total']??null;if(!(is_int($quoted)||is_float($quoted))||!is_finite((float)$quoted)||abs((float)$quoted-(float)$q['total'])>0.000001)return self::error('quote','جمع تغییر کرده است.',409);
            $ref=new ReflectionMethod('WSM_Club_Operations','athlete_portal_registered_online_gateways');$ref->setAccessible(true);$gateway=null;foreach($ref->invoke(null) as $g)if($g['id']===$gid)$gateway=$g['instance'];if(!$gateway)return self::error('gateway_unavailable','درگاه آنلاین فعال نیست.',409);
            if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException('tx_start');$tx=true;
            $bid=wp_insert_post(array('post_type'=>'wsm_buffet_order','post_status'=>'publish','post_title'=>'سفارش بوفه '.$uuid,'meta_input'=>array('order_uuid'=>$uuid,'athlete_id'=>(int)$member->id,'_wsm_buffet_origin'=>'athlete_portal')),true);if(is_wp_error($bid))throw new RuntimeException('post');
            $factory=function(){return wc_create_order(array('status'=>'pending','customer_id'=>0,'created_via'=>'wsm-buffet-gateway'));};$order=class_exists('WSM_SMS')&&method_exists('WSM_SMS','with_new_order_sms_suppressed')?WSM_SMS::with_new_order_sms_suppressed($factory):$factory();if(is_wp_error($order)||!$order)throw new RuntimeException('order');
            $billing_phone=WSM_Club_Operations::portal_product_checkout_normalize_phone($member->phone);if(!preg_match('/^09[0-9]{9}$/D',$billing_phone))return self::error('phone','شماره موبایل پرونده معتبر نیست؛ ابتدا شماره را با قالب 09xxxxxxxxx اصلاح کنید.',409);
            $order->set_currency($b['currency']);$order->set_billing_first_name($member->first_name);$order->set_billing_last_name($member->last_name);$order->set_billing_phone($billing_phone);if(!empty($member->email)&&is_email($member->email))$order->set_billing_email($member->email);
            foreach($q['items'] as $li){$line=new WC_Order_Item_Product();$line->set_product_id(0);$line->set_name($li['name'].' × '.$li['quantity']);$line->set_quantity(1);$line->set_subtotal($li['line_total']);$line->set_total($li['line_total']);$line->set_taxes(array('subtotal'=>array(),'total'=>array()));$line->set_subtotal_tax(0);$line->set_total_tax(0);$order->add_item($line);}
            $order->update_meta_data('_wsm_buffet_order_id',(int)$bid);$order->update_meta_data('_wsm_buffet_uuid',$uuid);$order->update_meta_data('_wsm_buffet_gateway','');$order->update_meta_data('_wsm_buffet_request_hash',$hash);$order->set_total($q['total']);$oid=$order->save();if(!$oid||abs((float)$order->get_total()-(float)$q['total'])>0.000001)throw new RuntimeException('order_save');
            if($menu['require_stock']){foreach($p['modules']['buffet']['items'] as &$i)foreach($q['items'] as $li)if($i['id']===$li['id'])$i['stock']-=$li['consumed_units'];unset($i);if(!self::internal('portal16_store_config',array($p)))throw new RuntimeException('stock');}
            $now=wp_date('c',null,new DateTimeZone('Asia/Tehran'));$d=array('order_uuid'=>$uuid,'athlete_id'=>(int)$member->id,'athlete_name'=>trim($member->first_name.' '.$member->last_name),'avatar'=>'','items'=>$q['items'],'total_price'=>$q['total'],'payment_method'=>'gateway','status'=>'awaiting_payment','payment_status'=>'unpaid','created_at'=>$now,'updated_at'=>$now,'currency'=>$b['currency'],'currency_symbol'=>wsm_currency_symbol(),'request_hash'=>$hash,'wc_order_id'=>$oid,'stock_reserved'=>(bool)$menu['require_stock'],'gateway_stock_required'=>(bool)$menu['require_stock'],'cash_collected'=>false,'events'=>array(array('uuid'=>$uuid,'status'=>'awaiting_payment','at'=>$now)));
            if(!self::internal('portal16_order_save',array($bid,$d)))throw new RuntimeException('buffet_save');
            /* Existing reserved-unit guard indexes status meta; pending endpoint rechecks the stored state. */
            update_post_meta($bid,'status','pending');update_post_meta($bid,self::PENDING,'1');if(get_post_meta($bid,'status',true)!=='pending'||get_post_meta($bid,self::PENDING,true)!=='1')throw new RuntimeException('marker');
            $response=self::response($order,false);if(is_wp_error($response))return $response;if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit');$tx=false;return $response;
        }catch(Throwable $e){return self::error('save','ساخت سفارش انجام نشد؛ با همان شناسه دوباره تلاش کنید.',500);}
        finally{if($tx){$wpdb->query('ROLLBACK');if($bid&&!is_wp_error($bid))clean_post_cache($bid);wp_cache_delete('wsm_settings','options');wp_cache_delete('alloptions','options');}self::internal('portal16_unlock',array($lock));}
    }
    private static function valid($o,$d,$id){
        if(!$o->is_paid()||!$o->get_date_paid()||!is_array($d)||($d['payment_method']??'')!=='gateway'||(int)($d['wc_order_id']??0)!==(int)$id||($d['order_uuid']??'')!==$o->get_meta('_wsm_buffet_uuid')||($d['request_hash']??'')!==$o->get_meta('_wsm_buffet_request_hash')||$o->get_currency()!==($d['currency']??'')||abs((float)$o->get_total()-(float)($d['total_price']??0))>0.000001||($o->get_meta('_wsm_buffet_gateway')!==''&&$o->get_payment_method()!==$o->get_meta('_wsm_buffet_gateway'))||!self::is_enabled_gateway($o->get_payment_method()))return false;
        $lines=array_values($o->get_items('line_item'));$items=$d['items']??array();if(!is_array($items)||count($lines)!==count($items)||count($o->get_items('fee'))||count($o->get_items('shipping'))||count($o->get_items('coupon'))||abs((float)$o->get_total_tax())>0.000001)return false;
        foreach($items as $i=>$li)if($lines[$i]->get_name()!==$li['name'].' × '.$li['quantity']||(int)$lines[$i]->get_quantity()!==1||abs((float)$lines[$i]->get_total()-(float)$li['line_total'])>0.000001)return false;
        return true;
    }
    private static function adjust_stock($d,$direction){
        if(empty($d['gateway_stock_required']))return true;
        $p=WSM_Rest_API::portal16_config();$items=&$p['modules']['buffet']['items'];$map=array();foreach($items as $ix=>$item)$map[$item['id']]=$ix;
        foreach((array)$d['items'] as $li){$key=$li['id']??'';if(!isset($map[$key]))return false;$item=$items[$map[$key]];if(($item['unit_type']??'')!==($li['unit_type']??'')||empty($li['consumed_units']))return false;if($direction<0&&(int)$item['stock']<(int)$li['consumed_units'])return false;}
        foreach($d['items'] as $li)$items[$map[$li['id']]]['stock']+=(int)$direction*(int)$li['consumed_units'];unset($items);return self::internal('portal16_store_config',array($p));
    }
    public static function cancelled($id){
        global $wpdb;$o=wc_get_order(absint($id));if(!$o||!$o->get_meta('_wsm_buffet_order_id'))return;$lock=self::internal('portal16_lock');if(is_wp_error($lock))return;$tx=false;$bid=0;
        try{$o=wc_get_order(absint($id));$bid=absint($o->get_meta('_wsm_buffet_order_id'));$d=get_post_meta($bid,'_wsm_portal_order',true);if(!$o||$o->get_status()!=='cancelled'||$o->get_date_paid()||!is_array($d)||($d['status']??'')!=='awaiting_payment'||(int)($d['wc_order_id']??0)!==(int)$id)return;
            if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException('tx');$tx=true;if(!empty($d['stock_reserved'])&&!self::adjust_stock($d,1))throw new RuntimeException('stock_restore_manual_review');$d['stock_reserved']=false;$d['status']='cancelled';$d['payment_status']='unpaid_cancelled';$d['updated_at']=wp_date('c',null,new DateTimeZone('Asia/Tehran'));$d['events'][]=array('uuid'=>wp_generate_uuid4(),'status'=>'cancelled','at'=>$d['updated_at']);if(!self::internal('portal16_order_save',array($bid,$d)))throw new RuntimeException('save');if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit');$tx=false;
        }catch(Throwable $e){if(class_exists('WSM_Activity_Log'))WSM_Activity_Log::log('error','buffet_gateway',$id,'لغو بوفه نیازمند رسیدگی',array(),array('reason'=>sanitize_key($e->getMessage())),'failed');}
        finally{if($tx){$wpdb->query('ROLLBACK');if($bid)clean_post_cache($bid);wp_cache_delete('wsm_settings','options');wp_cache_delete('alloptions','options');}self::internal('portal16_unlock',array($lock));}
    }
    public static function paid($id){
        global $wpdb;$o=wc_get_order(absint($id));if(!$o||!$o->get_meta('_wsm_buffet_order_id')||!$o->is_paid()||!$o->get_date_paid())return;$lock=self::internal('portal16_lock');if(is_wp_error($lock))return;$tx=false;$bid=0;$notify=false;
        try{$o=wc_get_order(absint($id));$o->read_meta_data(true);$bid=absint($o->get_meta('_wsm_buffet_order_id'));$d=get_post_meta($bid,'_wsm_portal_order',true);if(!self::valid($o,$d,$id))throw new RuntimeException('integrity');if(($d['payment_status']??'')==='paid')return;
            if(!in_array(($d['status']??''),array('awaiting_payment','cancelled'),true))throw new RuntimeException('late_payment_manual_review');
            $finance=WSM_Club_Operations::record_online_order_finance($id);if(is_wp_error($finance)||!$finance)throw new RuntimeException('finance_not_recorded');
            if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException('tx');$tx=true;if(($d['status']??'')==='cancelled'&&!empty($d['gateway_stock_required'])){if(!self::adjust_stock($d,-1))throw new RuntimeException('late_payment_stock_review');$d['stock_reserved']=true;}$now=wp_date('c',null,new DateTimeZone('Asia/Tehran'));$d['status']='preparing';$d['payment_status']='paid';$d['updated_at']=$now;$d['events'][]=array('uuid'=>wp_generate_uuid4(),'status'=>'preparing','at'=>$now);
            if(!self::internal('portal16_order_save',array($bid,$d)))throw new RuntimeException('save');update_post_meta($bid,self::PENDING,'done');if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit');$tx=false;$notify=true;
        }catch(Throwable $e){if(class_exists('WSM_Activity_Log'))WSM_Activity_Log::log('error','buffet_gateway',$id,'پرداخت بوفه نیازمند رسیدگی',array(),array('reason'=>sanitize_key($e->getMessage())),'failed');}
        finally{if($tx){$wpdb->query('ROLLBACK');if($bid)clean_post_cache($bid);wp_cache_delete('wsm_settings','options');wp_cache_delete('alloptions','options');}self::internal('portal16_unlock',array($lock));}
        if($notify)WSM_Club_Operations::portal16_customer_sms((int)$d['athlete_id'],'buffet_purchase',$d['total_price']);
    }
    public static function reconcile(){
        global $wpdb;
        // Keyset pagination avoids a moving-offset skip as successful rows leave the queue.
        // A cursor allows the next cron invocation to resume if this request is interrupted.
        $cursor=absint(get_option('wsm_bfg_cursor',0));
        $query="SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key=%s AND m.meta_value=%s WHERE p.post_type=%s AND p.post_status=%s AND p.ID>%d ORDER BY p.ID ASC LIMIT 100";
        do {
            $ids=$wpdb->get_col($wpdb->prepare($query,self::PENDING,'1','wsm_buffet_order','publish',$cursor));
            if($wpdb->last_error!=='')return; // preserve cursor if the database query failed
            foreach($ids as $bid){$d=get_post_meta((int)$bid,'_wsm_portal_order',true);if(is_array($d)&&!empty($d['wc_order_id'])){self::paid((int)$d['wc_order_id']);self::cancelled((int)$d['wc_order_id']);}$cursor=(int)$bid;update_option('wsm_bfg_cursor',$cursor,false);}
        } while(count($ids)===100);
        update_option('wsm_bfg_cursor',0,false);
    }
    private static function is_enabled_gateway($id){if($id===''||$id==='wsm_club_wallet'||!function_exists('WC'))return false;$all=WC()->payment_gateways()->payment_gateways();return isset($all[$id])&&is_object($all[$id])&&($all[$id]->enabled??'')==='yes';}
    public static function gateways($gateways){if(!function_exists('is_wc_endpoint_url')||!is_wc_endpoint_url('order-pay'))return $gateways;$o=wc_get_order(absint(get_query_var('order-pay')));if(!$o||!$o->get_meta('_wsm_buffet_order_id'))return $gateways;$id=(string)$o->get_meta('_wsm_buffet_gateway');if($id!==''&&$o->get_payment_method()===$id)return isset($gateways[$id])?array($id=>$gateways[$id]):array();unset($gateways['wsm_club_wallet']);return $gateways;}
    public static function block_cancel($response,$handler,$request){if(is_wp_error($response))return $response;if(!preg_match('~^/wsm/v1/portal/buffet/orders/(\d+)$~D',$request->get_route(),$m))return $response;if($request->get_method()!=='DELETE'&&($request->get_method()!=='PATCH'||$request->get_param('status')!=='cancelled'))return $response;$d=get_post_meta((int)$m[1],'_wsm_portal_order',true);if(is_array($d)&&($d['payment_method']??'')==='gateway')return self::error('manual_refund','لغو پرداخت بانکی نیازمند بررسی مدیر در ووکامرس است.',409);return $response;}
}
add_filter('cron_schedules',array('WSM_Buffet_Gateway_Bridge','schedules'));
add_action('rest_api_init',array('WSM_Buffet_Gateway_Bridge','routes'));
add_action('woocommerce_payment_complete',array('WSM_Buffet_Gateway_Bridge','paid'),40,1);
add_action('woocommerce_order_status_processing',array('WSM_Buffet_Gateway_Bridge','paid'),40,1);
add_action('woocommerce_order_status_completed',array('WSM_Buffet_Gateway_Bridge','paid'),40,1);
add_action('woocommerce_order_status_cancelled',array('WSM_Buffet_Gateway_Bridge','cancelled'),40,1);
add_action(WSM_Buffet_Gateway_Bridge::RECONCILE,array('WSM_Buffet_Gateway_Bridge','reconcile'));
add_filter('woocommerce_available_payment_gateways',array('WSM_Buffet_Gateway_Bridge','gateways'),1000);
add_filter('rest_request_before_callbacks',array('WSM_Buffet_Gateway_Bridge','block_cancel'),10,3);
