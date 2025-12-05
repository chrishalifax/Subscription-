<?php
if (!defined('ABSPATH')) exit;

class MCS_Frontend {
    private static $instance = null;
    public static function instance() { if (is_null(self::$instance)) self::$instance = new self(); return self::$instance; }
    
    private function __construct() {
        add_action('wp_enqueue_scripts', array($this, 'scripts'));
    }
    
    public function scripts() {
        if (is_product() || is_cart() || is_checkout() || is_account_page()) {
            wp_enqueue_style('mcs-frontend', MCS_PLUGIN_URL . 'assets/css/frontend.css', array(), MCS_VERSION);
            wp_enqueue_script('mcs-frontend', MCS_PLUGIN_URL . 'assets/js/frontend.js', array('jquery'), MCS_VERSION, true);
            wp_localize_script('mcs-frontend', 'mcsData', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('mcs_wallet_nonce'),
                'currency' => get_woocommerce_currency_symbol(),
                'strings' => array(
                    'confirmPause' => 'Pause this subscription?',
                    'confirmResume' => 'Resume this subscription?',
                    'confirmCancel' => 'Cancel this subscription?',
                    'error' => 'An error occurred.',
                ),
            ));
        }
    }
}
