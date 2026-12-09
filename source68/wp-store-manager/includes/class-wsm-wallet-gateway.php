<?php
/** Experimental WSM athlete wallet gateway. Not a production release. */
if (!defined('ABSPATH')) { exit; }
if (!class_exists('WC_Payment_Gateway')) { return; }
class WSM_Club_Wallet_Gateway extends WC_Payment_Gateway {
    /** Quote only a plain identifier returned by plugin table helpers or WordPress core. */
    private static function quote_table_identifier($identifier) {
        if (!is_string($identifier) || !preg_match('/^[A-Za-z0-9_]+$/D', $identifier)) { return false; }
        return '`' . $identifier . '`';
    }
    public function __construct() {
        $this->id = 'wsm_club_wallet';
        $this->method_title = 'کیف پول باشگاه';
        $this->method_description = 'پرداخت با موجودی ورزشکار احراز هویت‌شده.';
        $this->has_fields = false;
        $this->supports = array('products');
        $this->init_form_fields(); $this->init_settings();
        // Enabled by default for eligible authenticated member accounts. Existing
        // merchant opt-outs stored as "no" remain respected.
        $this->enabled = $this->get_option('enabled', 'yes');
        $this->title = $this->get_option('title', 'کیف پول باشگاه');
        $this->description = 'پرداخت با اعتبار کیف پول ورزشکار.';
        add_action('woocommerce_update_options_payment_gateways_'.$this->id, array($this,'process_admin_options'));
    }
    public function init_form_fields() {
        $this->form_fields = array(
            'enabled'=>array('title'=>'فعال','type'=>'checkbox','label'=>'فعال‌سازی کیف پول باشگاه','default'=>'yes'),
            'title'=>array('title'=>'عنوان','type'=>'text','default'=>'کیف پول باشگاه'),
        );
    }
    private function athlete_member() {
        if (!function_exists('wsm_athlete_shop_session_valid') || !wsm_athlete_shop_session_valid()) return null;
        $cookie=isset($_COOKIE['wsm_athlete_session'])&&is_string($_COOKIE['wsm_athlete_session'])?sanitize_text_field(wp_unslash($_COOKIE['wsm_athlete_session'])):'';if($cookie==='')return null;$pos=strrpos($cookie,'.');if($pos===false)return null;
        $request=new WP_REST_Request('GET');$request->set_header('X-WSM-Athlete-Token',substr($cookie,0,$pos));
        $member=WSM_Club_Operations::portal16_member($request);return is_wp_error($member)?null:$member;
    }
    private function member() {
        $athlete=$this->athlete_member();
        if(function_exists('is_wc_endpoint_url')&&is_wc_endpoint_url('order-pay')) {
            $o=wc_get_order(absint(get_query_var('order-pay')));
            if($o&&($o->get_meta('_wsm_portal_shop_order')||in_array((string)$o->get_meta('_wsm_athlete_portal_intent_type'),array('debt','membership'),true)))return $athlete;
        }
        if(is_user_logged_in()&&class_exists('WSM_Unified_Wallet')) {
            $member=WSM_Unified_Wallet::linked_member(get_current_user_id());if($member)return $member;
        }
        return $athlete;
    }
    public function is_available() {
        if (!parent::is_available()) return false;
        $order=null;if(function_exists('is_wc_endpoint_url')&&is_wc_endpoint_url('order-pay'))$order=wc_get_order(absint(get_query_var('order-pay')));
        if(WSM_Unified_Wallet::has_topup($order))return false;
        $member=$this->member();if(!$member)return false;
        $intent_type=$order?(string)$order->get_meta('_wsm_athlete_portal_intent_type'):'';
        if($intent_type==='membership')return class_exists('WSM_Club_Operations')&&WSM_Club_Operations::athlete_portal_wallet_membership_order_valid($order,(int)$member->id);
        if($intent_type==='debt')return class_exists('WSM_Club_Operations')&&WSM_Club_Operations::athlete_portal_wallet_debt_order_valid($order,(int)$member->id);
        if(is_user_logged_in())return true;
        return (bool)($order && $order->get_meta('_wsm_portal_shop_order') && (int)$order->get_meta('_wsm_portal_shop_member_id')===(int)$member->id && $order->get_payment_method()===$this->id);
    }
    private function failure($message) { wc_add_notice($message,'error'); return array('result'=>'failure'); }
    private static function clear_order_cache($id) {
        $id=(int)$id;clean_post_cache($id);wp_cache_delete($id,'post_meta');
        $util='Automattic\\WooCommerce\\Utilities\\OrderUtil';
        $store='Automattic\\WooCommerce\\Internal\\DataStores\\Orders\\OrdersTableDataStore';
        $cache='Automattic\\WooCommerce\\Caches\\OrderCache';
        if(class_exists($util)&&is_callable(array($util,'orders_cache_usage_is_enabled'))&&$util::orders_cache_usage_is_enabled()){
            if(!function_exists('wc_get_container')||!class_exists($cache))throw new RuntimeException('order_cache_unavailable');
            wc_get_container()->get($cache)->remove($id);
        }
        if(class_exists($util)&&is_callable(array($util,'custom_orders_table_usage_is_enabled'))&&$util::custom_orders_table_usage_is_enabled()){
            if(!function_exists('wc_get_container')||!class_exists($store))throw new RuntimeException('hpos_cache_unavailable');
            $instance=wc_get_container()->get($store);if(method_exists($instance,'clear_cached_data'))$instance->clear_cached_data(array($id));
        }
    }
    public static function recover($order_id) {
        global $wpdb;
        $order_id=absint($order_id);if(!$order_id)return;
        $lock='wsm_sw_'.substr(hash('sha256',(string)$order_id),0,40);
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!=='1'){
            if(!wp_next_scheduled('wsm_club_wallet_recover',array($order_id)))wp_schedule_single_event(time()+60,'wsm_club_wallet_recover',array($order_id));return;
        }
        try {
            self::clear_order_cache($order_id);
            $o=wc_get_order($order_id);if(!$o||$o->is_paid()||!$o->needs_payment()||$o->get_payment_method()!=='wsm_club_wallet')return;
            $intent_type=(string)$o->get_meta('_wsm_athlete_portal_intent_type');$debt_portal_order=$intent_type==='debt';$membership_portal_order=$intent_type==='membership';
            $mid=$membership_portal_order||$debt_portal_order?(int)$o->get_meta('_wsm_athlete_portal_member_id'):(int)$o->get_meta('_wsm_portal_shop_member_id');
            if($membership_portal_order&&(!class_exists('WSM_Club_Operations')||!WSM_Club_Operations::athlete_portal_wallet_membership_order_valid($o,$mid)))return;
            if($debt_portal_order&&(!class_exists('WSM_Club_Operations')||!WSM_Club_Operations::athlete_portal_wallet_debt_order_valid($o,$mid)))return;
            $table=WSM_Club::table('financial_ledger');$accounts=WSM_Club_Operations::table('financial_accounts');$table_sql=self::quote_table_identifier($table);$accounts_sql=self::quote_table_identifier($accounts);if($table_sql===false||$accounts_sql===false)return;$rows=$wpdb->get_results($wpdb->prepare("SELECT l.*,a.account_key FROM {$table_sql} l LEFT JOIN {$accounts_sql} a ON a.id=l.account_id WHERE l.reference_id=%s",'shop_order_'.$order_id),ARRAY_A);
            if($wpdb->last_error!==''||count((array)$rows)!==1)return;$r=$rows[0];
            $expected_kind=($debt_portal_order||$membership_portal_order)?'card_spend':'wallet_topup';$expected_source=$membership_portal_order?'athlete_portal_membership_wallet':($debt_portal_order?'athlete_portal_debt_wallet':'shop_wallet_payment');$expected_type=($debt_portal_order||$membership_portal_order)?'liability':'income';
            if((int)$r['order_id']!==$order_id||($mid&&$mid!==(int)$r['member_id'])||$r['kind']!==$expected_kind||$r['source']!==$expected_source||$r['status']!=='posted'||$r['transaction_type']!==$expected_type||$r['account_key']!=='club_credit_liability'||$r['payment_method']!=='credit_nasiye'||wc_format_decimal($r['account_delta'],6)!==wc_format_decimal(-((float)$o->get_total()),6)||wc_format_decimal($r['amount'],6)!==wc_format_decimal($o->get_total(),6))return;
            $o->payment_complete('shop_order_'.$order_id);
        } finally {$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
    }
    public function process_payment($order_id) {
        global $wpdb;
        $member=$this->member(); $order=wc_get_order(absint($order_id));
        if (!$member || !$order || $order->get_type()!=='shop_order' || WSM_Unified_Wallet::has_topup($order)) return $this->failure('نشست ورزشکار یا سفارش معتبر نیست.');
        $mid=(int)$member->id; $portal_mid=(int)$order->get_meta('_wsm_portal_shop_member_id');$intent_type=(string)$order->get_meta('_wsm_athlete_portal_intent_type');$debt_portal_order=$intent_type==='debt';$membership_portal_order=$intent_type==='membership';
        if($membership_portal_order){if(!class_exists('WSM_Club_Operations')||!WSM_Club_Operations::athlete_portal_wallet_membership_order_valid($order,$mid))return $this->failure('این سفارش تعرفه متعلق به پروندهٔ شما نیست یا اعتبار آن پایان یافته است.');}
        elseif($debt_portal_order){if(!class_exists('WSM_Club_Operations')||!WSM_Club_Operations::athlete_portal_wallet_debt_order_valid($order,$mid))return $this->failure('این سفارش تسویهٔ بدهی متعلق به پروندهٔ شما نیست.');}
        elseif ($portal_mid ? $portal_mid!==$mid : (!$order->get_customer_id() || (int)$order->get_customer_id()!==get_current_user_id())) return $this->failure('این سفارش متعلق به حساب شما نیست.');
        if ($order->get_payment_method()!==$this->id || $order->get_currency()!==get_woocommerce_currency()) return $this->failure('روش پرداخت یا ارز سفارش معتبر نیست.');
        $amount=(string)$order->get_total();
        if (!preg_match('/\A\d{1,13}(?:\.\d{1,6})?\z/D',$amount) || (float)$amount<=0) return $this->failure('مبلغ سفارش معتبر نیست.');
        $members=WSM_Club::table('members'); $ledger=WSM_Club_Operations::table('financial_ledger'); $accounts=WSM_Club_Operations::table('financial_accounts');
        $members_sql=self::quote_table_identifier($members);$ledger_sql=self::quote_table_identifier($ledger);$accounts_sql=self::quote_table_identifier($accounts);
        if($members_sql===false||$ledger_sql===false||$accounts_sql===false)return $this->failure('ساختار جدول پرداخت معتبر نیست.');
        foreach (array($members,$ledger,$accounts) as $table) {
            $status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$table),ARRAY_A);
            if (!$status || strtoupper((string)($status['Engine']??''))!=='INNODB') return $this->failure('تراکنش امن در دسترس نیست.');
        }
        $lock='wsm_sw_'.substr(hash('sha256',(string)$order_id),0,40);
        if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!=='1') return $this->failure('پرداخت در حال بررسی است؛ دوباره تلاش کنید.');
        $tx=false; $completed=false; $failure_code='';
        try {
            // Another process may have changed the order while this request waited.
            $util='Automattic\\WooCommerce\\Utilities\\OrderUtil';
            self::clear_order_cache((int)$order_id);
            $order=wc_get_order((int)$order_id); if (!$order) throw new RuntimeException('order_missing'); $order->read_meta_data(true);
            if ($order->get_payment_method()!==$this->id || $order->get_currency()!==get_woocommerce_currency() || wc_format_decimal((string)$order->get_total(),6)!==wc_format_decimal($amount,6)) throw new RuntimeException('order_changed');
            $live_portal_mid=(int)$order->get_meta('_wsm_portal_shop_member_id');
            if($membership_portal_order){if(!class_exists('WSM_Club_Operations')||!WSM_Club_Operations::athlete_portal_wallet_membership_order_valid($order,$mid))throw new RuntimeException('membership_owner_changed');}
            elseif($debt_portal_order){if(!class_exists('WSM_Club_Operations')||!WSM_Club_Operations::athlete_portal_wallet_debt_order_valid($order,$mid))throw new RuntimeException('debt_owner_changed');}
            elseif ($live_portal_mid!==$portal_mid || ($live_portal_mid ? $live_portal_mid!==$mid : (!$order->get_customer_id() || (int)$order->get_customer_id()!==get_current_user_id()))) throw new RuntimeException('owner_changed');
            $reference='shop_order_'.(int)$order_id;
            $rows=$wpdb->get_results($wpdb->prepare("SELECT l.id,l.member_id,l.order_id,l.amount,l.kind,l.source,l.status,l.transaction_type,l.account_id,l.account_delta,l.payment_method,a.account_key FROM {$ledger_sql} l LEFT JOIN {$accounts_sql} a ON a.id=l.account_id WHERE l.reference_id=%s ORDER BY l.id",$reference),ARRAY_A);
            if ($wpdb->last_error!=='' || count($rows)>1) throw new RuntimeException('ledger_conflict');
            if ($rows) {
                $row=$rows[0];$expected_kind=($debt_portal_order||$membership_portal_order)?'card_spend':'wallet_topup';$expected_source=$membership_portal_order?'athlete_portal_membership_wallet':($debt_portal_order?'athlete_portal_debt_wallet':'shop_wallet_payment');$expected_type=($debt_portal_order||$membership_portal_order)?'liability':'income';
                if ((int)$row['member_id']!==$mid || (int)$row['order_id']!==(int)$order_id || $row['kind']!==$expected_kind || $row['source']!==$expected_source || $row['status']!=='posted' || $row['transaction_type']!==$expected_type || $row['account_key']!=='club_credit_liability' || $row['payment_method']!=='credit_nasiye' || wc_format_decimal($row['account_delta'],6)!==wc_format_decimal(-((float)$amount),6) || wc_format_decimal($row['amount'],6)!==wc_format_decimal($amount,6)) throw new RuntimeException('ledger_integrity');
            } else {
                if (!$order->needs_payment() || in_array($order->get_status(),array('cancelled','failed'),true) || $order->get_payment_method()!==$this->id) throw new RuntimeException('order_not_payable');
                $recovery_args=array((int)$order_id);
                if (!wp_next_scheduled('wsm_club_wallet_recover',$recovery_args) && wp_schedule_single_event(time()+60,'wsm_club_wallet_recover',$recovery_args,true)!==true) throw new RuntimeException('recovery_schedule');
                // Lock the authoritative WooCommerce order row as well as the
                // cross-request advisory lock shared with normal CRUD saves.
                $hpos=class_exists($util) && is_callable(array($util,'custom_orders_table_usage_is_enabled')) && $util::custom_orders_table_usage_is_enabled();
                $order_table=$hpos ? $wpdb->prefix.'wc_orders' : $wpdb->posts;
                $engine=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$order_table),ARRAY_A);
                if(!$engine || strtoupper((string)($engine['Engine']??''))!=='INNODB')throw new RuntimeException('order_transaction_unavailable');
                if ($wpdb->query('START TRANSACTION')===false) throw new RuntimeException('transaction_start'); $tx=true;
                $column=$hpos?'status':'post_status';$id_column=$hpos?'id':'ID';
                $order_table_sql=self::quote_table_identifier($order_table);
                if($order_table_sql===false||!in_array($column,array('status','post_status'),true)||!in_array($id_column,array('id','ID'),true))throw new RuntimeException('order_table_identifier_invalid');
                $db_status=$wpdb->get_var($wpdb->prepare('SELECT `'.$column.'` FROM '.$order_table_sql.' WHERE `'.$id_column.'`=%d FOR UPDATE',(int)$order_id));
                if($wpdb->last_error!==''||$db_status===null||$db_status!=='wc-'.$order->get_status()||in_array($db_status,array('wc-cancelled','wc-failed'),true))throw new RuntimeException('order_not_payable');
                $now=current_time('mysql');
                // Match the member-then-account lock order used by wallet top-ups.
                $updated=$wpdb->query($wpdb->prepare('UPDATE '.$members_sql.' SET card_balance=card_balance-CAST(%s AS DECIMAL(20,6)),updated_at=%s WHERE id=%d AND status=%s AND card_balance>=CAST(%s AS DECIMAL(20,6))',$amount,$now,$mid,'active',$amount));
                if ($updated!==1) throw new RuntimeException('insufficient_balance');
                $account=$wpdb->get_row($wpdb->prepare("SELECT id,account_key,account_type,is_active,current_balance FROM {$accounts_sql} WHERE account_key=%s AND is_active=1 LIMIT 1 FOR UPDATE",'club_credit_liability'),ARRAY_A);
                if (!$account || $account['account_key']!=='club_credit_liability' || $account['account_type']!=='virtual' || (int)$account['is_active']!==1) throw new RuntimeException('liability_unavailable');
                $account_id=(int)$account['id'];
                $updated=$wpdb->query($wpdb->prepare('UPDATE '.$accounts_sql.' SET current_balance=current_balance-CAST(%s AS DECIMAL(20,6)),updated_at=%s WHERE id=%d AND account_key=%s AND is_active=1 AND current_balance>=CAST(%s AS DECIMAL(20,6))',$amount,$now,$account_id,'club_credit_liability',$amount));
                if ($updated!==1) throw new RuntimeException('liability_insufficient');
                $row=array('kind'=>($debt_portal_order||$membership_portal_order)?'card_spend':'wallet_topup','source'=>$membership_portal_order?'athlete_portal_membership_wallet':($debt_portal_order?'athlete_portal_debt_wallet':'shop_wallet_payment'),'transaction_type'=>($debt_portal_order||$membership_portal_order)?'liability':'income','amount'=>$amount,'status'=>'posted','reference_id'=>$reference,'order_id'=>(int)$order_id,'member_id'=>$mid,'title'=>$membership_portal_order?'خرید تعرفه با کیف پول #'.(int)$order_id:($debt_portal_order?'تسویهٔ بدهی پورتال با کیف پول #'.(int)$order_id:'پرداخت فروشگاه با کیف پول #'.(int)$order_id),'method'=>'club_credit','payment_method'=>'credit_nasiye','account_id'=>$account_id,'account_delta'=>'-'.ltrim($amount,'+'),'transaction_date'=>$now,'occurred_at'=>$now,'created_at'=>$now,'ledger_status'=>'confirmed','description'=>$membership_portal_order?'کسر اعتبار کیف پول بابت خرید تعرفهٔ ورزشکار':($debt_portal_order?'کاهش بدهی کیف پول بابت تسویهٔ بدهی ورزشکار':'پرداخت خرید از اعتبار کیف پول باشگاه'));
                if ($wpdb->insert($ledger,$row)===false) throw new RuntimeException('ledger_insert');
                if ($wpdb->query('COMMIT')===false) throw new RuntimeException('commit'); $tx=false;
            }
            // Re-read after commit. An independent WooCommerce actor may have
            // cancelled the order while this payment transaction was running.
            self::clear_order_cache((int)$order_id);
            $order=wc_get_order((int)$order_id);if(!$order)throw new RuntimeException('order_missing_after_commit');
            // If the process crashes here a retry detects the durable ledger row.
            if (!$order->is_paid()) {
                if (!$order->needs_payment()) throw new RuntimeException('paid_needs_review');
                $order->payment_complete($reference);
            }
            $completed=(bool)$order->is_paid();
        } catch (Throwable $e) {
            $failure_code=sanitize_key($e->getMessage());
            error_log('[WSM wallet gateway] '.$failure_code.' order='.(int)$order_id);
        } finally {
            if ($tx) $wpdb->query('ROLLBACK');
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        }
        if (!$completed) {
            if($failure_code==='insufficient_balance'&&is_user_logged_in()&&class_exists('WSM_Unified_Wallet')){
                $balance=$wpdb->get_var($wpdb->prepare('SELECT card_balance FROM '.$members_sql.' WHERE id=%d AND status=%s',$mid,'active'));
                if($balance!==null&&$wpdb->last_error===''){
                    $precision=function_exists('wc_get_price_decimals')?min(6,max(0,(int)wc_get_price_decimals())):2;
                    $shortfall=wc_format_decimal(max(0,(float)$amount-(float)$balance),$precision);
                    if((float)$shortfall>0){
                        $wallet_url=add_query_arg('wsm_wallet_shortfall',$shortfall,wc_get_account_endpoint_url('wallet'));
                        $notice='موجودی کیف پول کافی نیست. مبلغ سفارش: <strong>'.wp_kses_post(wc_price((float)$amount)).'</strong>؛ موجودی فعلی: <strong>'.wp_kses_post(wc_price((float)$balance)).'</strong>؛ مبلغی که باید اضافه کنید: <strong>'.wp_kses_post(wc_price((float)$shortfall)).'</strong>. <a class="wsm-wallet-shortfall-link" href="'.esc_url($wallet_url).'">رفتن به کیف پول و شارژ مبلغ کسری</a>';
                        wc_add_notice($notice,'error');return array('result'=>'failure');
                    }
                }
            }
            return $this->failure('پرداخت انجام نشد یا نیازمند بررسی است؛ با همان سفارش دوباره تلاش کنید.');
        }
        return array('result'=>'success','redirect'=>$this->get_return_url($order));
    }
}
