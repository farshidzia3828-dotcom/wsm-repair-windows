<?php
/** Coordinate normal WooCommerce order saves with wallet charges. */
if (!defined('ABSPATH')) exit;
// Error is intentional: WooCommerce's WC_Abstract_Order::save catches Exception
// and would otherwise continue to fire status-transition hooks after a failed save.
class WSM_Wallet_Order_Conflict extends Error {}
final class WSM_Wallet_Order_Guard {
    private static $held=array();
    private static $post_held=array();
    public static function lock_name($id){return 'wsm_sw_'.substr(hash('sha256',(string)(int)$id),0,40);}
    private static function fully_refunded_to_wallet($id,$total,$refunded){global $wpdb;if((float)$total<=0||abs((float)$total-(float)$refunded)>0.000001)return false;$table=$wpdb->prefix.'wsm_club_financial_ledger';$exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));if($exists!==$table||$wpdb->last_error!=='')return false;$credited=(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM `$table` WHERE order_id=%d AND source='portal_shop_wallet_refund' AND kind='card_recharge' AND status='posted'",(int)$id));return $wpdb->last_error===''&&abs($credited-(float)$refunded)<0.000001;}
    public static function before_save($order){
        global $wpdb;
        if (!is_object($order)||!method_exists($order,'get_id')||!$order->get_id()||!method_exists($order,'get_changes'))return;
        $changes=$order->get_changes();
        // A status change made by WooCommerce CRUD must not pass an in-flight wallet debit.
        if (!array_key_exists('status',$changes))return;
        $id=(int)$order->get_id();$lock=self::lock_name($id);
        $owner=$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$lock));
        $connection=$wpdb->get_var('SELECT CONNECTION_ID()');
        if($wpdb->last_error!=='')throw new Error('WSM: cannot verify order lock.');
        // The gateway/recovery already owns this lock on this DB connection.
        if($owner!==null && (string)$owner===(string)$connection)return;
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,30)',$lock))!=='1')throw new Error('WSM: order is being processed; retry.');
        $key=spl_object_hash($order);self::$held[$key]=$lock;
        try {
            $status=$order->get_status('edit');
            if(!in_array($status,array('processing','completed'),true)){
                $table=$wpdb->prefix.'wsm_club_financial_ledger';
                // If the extension has not yet been installed, unrelated orders remain usable.
                $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
                if($wpdb->last_error!=='')throw new Error('WSM: cannot check wallet ledger.');
                if($exists===$table){
$n=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$table` WHERE reference_id=%s AND source IN (%s,%s) AND status=%s",'shop_order_'.$id,'shop_wallet_payment','athlete_portal_membership_wallet','posted'));
                    if($wpdb->last_error!=='')throw new Error('WSM: cannot check wallet ledger.');
                    if((int)$n>0){$target=$order->get_status('edit');$allow=method_exists($order,'get_total')&&method_exists($order,'get_total_refunded')&&in_array($target,array('refunded','cancelled'),true)&&self::fully_refunded_to_wallet($id,$order->get_total(),$order->get_total_refunded());if(!$allow)throw new WSM_Wallet_Order_Conflict('Paid wallet order requires financial review.');}
                } elseif ($order->get_payment_method('edit')==='wsm_club_wallet') throw new Error('WSM: wallet ledger is unavailable.');
            }
        } catch (Throwable $e) {
            self::release($order);error_log('[WSM wallet guard] order='.$id.' '.sanitize_text_field($e->getMessage()));
            if($e instanceof WSM_Wallet_Order_Conflict && !(defined('WP_CLI') && WP_CLI)) {
                wp_die('این سفارش با کیف پول پرداخت شده است و تغییر آن به وضعیت پرداخت‌نشده یا لغوشده بدون بررسی مالی مجاز نیست.', 'تعارض وضعیت پرداخت', array('response'=>409));
            }
            throw $e;
        }
    }
    public static function release($order){global $wpdb;if(!is_object($order))return;$key=spl_object_hash($order);if(isset(self::$held[$key])){$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',self::$held[$key]));unset(self::$held[$key]);}}
    // Legacy storage can also be updated via WordPress post APIs rather than WC CRUD.
    public static function before_post_update($id,$data){
        global $wpdb;
        if(!is_array($data)||($data['post_type']??'')!=='shop_order'||!isset($data['post_status']))return;
        $id=(int)$id;$lock=self::lock_name($id);
        $owner=$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$lock));$conn=$wpdb->get_var('SELECT CONNECTION_ID()');
        if($wpdb->last_error!=='')throw new Error('WSM: cannot verify order lock.');
        if($owner!==null&&(string)$owner===(string)$conn)return;
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,30)',$lock))!=='1')throw new Error('WSM: order is being processed; retry.');
        self::$post_held[$id]=$lock;
        try {
            if(!in_array((string)$data['post_status'],array('wc-processing','wc-completed'),true)){
                $table=$wpdb->prefix.'wsm_club_financial_ledger';
                $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
                if($wpdb->last_error!=='')throw new Error('WSM: cannot check wallet ledger.');
                if($exists===$table){$n=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$table` WHERE reference_id=%s AND source IN (%s,%s) AND status=%s",'shop_order_'.$id,'shop_wallet_payment','athlete_portal_membership_wallet','posted'));
                    if($wpdb->last_error!=='')throw new Error('WSM: cannot check wallet ledger.');
                    if((int)$n>0){$order=function_exists('wc_get_order')?wc_get_order($id):false;$target=(string)$data['post_status'];$allow=$order instanceof WC_Order&&in_array($target,array('wc-refunded','wc-cancelled'),true)&&self::fully_refunded_to_wallet($id,$order->get_total(),$order->get_total_refunded());if(!$allow)throw new WSM_Wallet_Order_Conflict('Paid wallet order requires financial review.');}}
            }
        } catch(Throwable $e){
            self::release_post($id);error_log('[WSM wallet post guard] order='.$id.' '.sanitize_text_field($e->getMessage()));
            if($e instanceof WSM_Wallet_Order_Conflict && !(defined('WP_CLI')&&WP_CLI))wp_die('این سفارش با کیف پول پرداخت شده است و تغییر آن به وضعیت پرداخت‌نشده یا لغوشده بدون بررسی مالی مجاز نیست.','تعارض وضعیت پرداخت',array('response'=>409));
            throw $e;
        }
    }
    public static function release_post($id){global $wpdb;$id=(int)$id;if(isset(self::$post_held[$id])){$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',self::$post_held[$id]));unset(self::$post_held[$id]);}}
    public static function shutdown(){global $wpdb;foreach(self::$held as $lock)$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));foreach(self::$post_held as $lock)$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));self::$held=array();self::$post_held=array();}
}
add_action('woocommerce_before_order_object_save',array('WSM_Wallet_Order_Guard','before_save'),PHP_INT_MAX,1);
add_action('woocommerce_after_order_object_save',array('WSM_Wallet_Order_Guard','release'),PHP_INT_MAX,1);
add_action('pre_post_update',array('WSM_Wallet_Order_Guard','before_post_update'),PHP_INT_MAX,2);
add_action('wp_after_insert_post',array('WSM_Wallet_Order_Guard','release_post'),PHP_INT_MAX,1);
add_action('shutdown',array('WSM_Wallet_Order_Guard','shutdown'),PHP_INT_MAX);
