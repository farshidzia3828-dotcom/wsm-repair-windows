<?php
/** WooCommerce Checkout Blocks payment method adapter. */
if (!defined('ABSPATH')) exit;
class WSM_Wallet_Blocks extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
    protected $name='wsm_club_wallet';
    public function initialize() {$this->settings=get_option('woocommerce_wsm_club_wallet_settings',array());}
    public function is_active() {return $this->get_setting('enabled','no')==='yes';}
    public function get_payment_method_script_handles() {
        wp_register_script('wsm-wallet-blocks',plugins_url('assets/js/wallet-blocks.js',WSM_PATH.'wp-store-manager.php'),array('wc-blocks-registry','wc-settings','wp-element','wp-html-entities'),defined('WSM_VERSION') ? WSM_VERSION : '2.3.0.20',true);
        return array('wsm-wallet-blocks');
    }
    public function get_payment_method_data() {
        $gateway=WC()->payment_gateways()->payment_gateways()['wsm_club_wallet']??null;
        return array('title'=>$gateway?$gateway->get_title():'کیف پول باشگاه','description'=>$gateway?$gateway->get_description():'',
            'eligible'=>(bool)($gateway&&is_user_logged_in()&&$gateway->is_available()),'supports'=>array('products'));
    }
}
