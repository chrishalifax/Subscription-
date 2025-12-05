<?php
/**
 * Plugin Name: MedeCify Subscription Model
 * Plugin URI: https://medecify.com
 * Description: Amazon-style Subscribe & Save with Smart Pricing, Wallet, Family Plans & Modern UI.
 * Version: 3.1.2
 * Author: MedeCify
 * Text Domain: medecify-subscription
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 */

if (!defined('ABSPATH')) exit;

define('MCS_VERSION', '3.1.0');
define('MCS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MCS_PLUGIN_URL', plugin_dir_url(__FILE__));

final class MedeCify_Subscription_Model {
    private static $instance = null;
    
    public static function instance() {
        if (is_null(self::$instance)) self::$instance = new self();
        return self::$instance;
    }
    
    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }
    
    private function includes() {
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-database.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-wallet.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-wallet-emails.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-family.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-subscription.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-cart.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-checkout.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-ajax.php';
        require_once MCS_PLUGIN_DIR . 'includes/class-mcs-cron.php';
        
        if (is_admin()) {
            require_once MCS_PLUGIN_DIR . 'admin/class-mcs-admin.php';
            require_once MCS_PLUGIN_DIR . 'admin/class-mcs-admin-settings.php';
            require_once MCS_PLUGIN_DIR . 'admin/class-mcs-admin-product.php';
            require_once MCS_PLUGIN_DIR . 'admin/class-mcs-admin-analytics.php';
            require_once MCS_PLUGIN_DIR . 'admin/class-mcs-admin-wallet.php';
        }
        
        require_once MCS_PLUGIN_DIR . 'frontend/class-mcs-frontend.php';
        require_once MCS_PLUGIN_DIR . 'frontend/class-mcs-product-display.php';
        require_once MCS_PLUGIN_DIR . 'frontend/class-mcs-my-account.php';
    }
    
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        add_action('plugins_loaded', array($this, 'init'), 0);
        add_action('init', array($this, 'register_endpoints'), 5);
        add_action('init', array($this, 'maybe_flush'), 99);
    }
    
    public function init() {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>MedeCify Subscription requires WooCommerce.</p></div>';
            });
            return;
        }
        
        MCS_Database::instance();
        MCS_Wallet::instance();
        MCS_Family::instance();
        MCS_Subscription::instance();
        MCS_Cart::instance();
        MCS_Checkout::instance();
        MCS_Ajax::instance();
        MCS_Cron::instance();
        
        if (is_admin()) {
            MCS_Admin::instance();
            MCS_Admin_Settings::instance();
            MCS_Admin_Product::instance();
            MCS_Admin_Analytics::instance();
            MCS_Admin_Wallet::instance();
        }
        
        MCS_Frontend::instance();
        MCS_Product_Display::instance();
        MCS_My_Account::instance();
    }
    
    public function register_endpoints() {
        add_rewrite_endpoint('mcs-subscriptions', EP_ROOT | EP_PAGES);
        add_rewrite_endpoint('mcs-wallet', EP_ROOT | EP_PAGES);
        add_rewrite_endpoint('mcs-family', EP_ROOT | EP_PAGES);
    }
    
    public function maybe_flush() {
        if (get_option('mcs_flush') === 'yes') {
            flush_rewrite_rules();
            delete_option('mcs_flush');
        }
    }
    
    public function activate() {
        MCS_Database::create_tables();
        MCS_Wallet::create_tables();
        MCS_Family::create_tables();
        $this->set_defaults();
        $this->register_endpoints();
        update_option('mcs_flush', 'yes');
        flush_rewrite_rules();
    }
    
    public function deactivate() {
        flush_rewrite_rules();
    }
    
    private function set_defaults() {
        $defaults = array(
            'mcs_enabled' => 'yes',
            'mcs_wallet_cashback' => 'yes',
            'mcs_wallet_funding' => 'yes',
            'mcs_family_enabled' => 'yes',
            'mcs_allow_pause' => 'yes',
            'mcs_allow_skip' => 'yes',
            'mcs_allow_cancellation' => 'yes',
            'mcs_delivery_bulk' => 'yes',
            'mcs_delivery_monthly' => 'yes',
            'mcs_plan_enabled_1_month' => 'yes',
            'mcs_plan_enabled_2_months' => 'yes',
            'mcs_plan_enabled_3_months' => 'yes',
            'mcs_plan_enabled_4_months' => 'no',
            'mcs_plan_enabled_6_months' => 'yes',
            'mcs_plan_enabled_1_year' => 'yes',
            'mcs_discount_1_month' => 0,
            'mcs_discount_2_months' => 2,
            'mcs_discount_3_months' => 3,
            'mcs_discount_4_months' => 5,
            'mcs_discount_6_months' => 7,
            'mcs_discount_1_year' => 12,
            'mcs_cashback_3_months' => 2,
            'mcs_cashback_6_months' => 5,
            'mcs_cashback_1_year' => 10,
        );
        foreach ($defaults as $k => $v) {
            if (get_option($k) === false) update_option($k, $v);
        }
    }
    
    public static function get_all_subscription_plans() {
        return array(
            '1_month' => array('label' => '1 Month', 'short_label' => '1M', 'days' => 30),
            '2_months' => array('label' => '2 Months', 'short_label' => '2M', 'days' => 60),
            '3_months' => array('label' => '3 Months', 'short_label' => '3M', 'days' => 90),
            '4_months' => array('label' => '4 Months', 'short_label' => '4M', 'days' => 120),
            '6_months' => array('label' => '6 Months', 'short_label' => '6M', 'days' => 180),
            '1_year' => array('label' => '1 Year', 'short_label' => '1Y', 'days' => 365),
        );
    }
    
    public static function get_subscription_plans($product_id = 0) {
        $all = self::get_all_subscription_plans();
        $enabled = array();
        foreach ($all as $key => $plan) {
            if (get_option('mcs_plan_enabled_' . $key, 'yes') === 'yes') {
                $enabled[$key] = $plan;
            }
        }
        return $enabled;
    }
    
    public static function is_subscription_enabled($product_id) {
        if (get_option('mcs_enabled', 'yes') !== 'yes') return false;
        return get_post_meta($product_id, '_mcs_enable_subscription', true) === 'yes';
    }
    
    public static function get_plan_discount($plan_key, $product_id = 0) {
        if ($product_id > 0 && get_post_meta($product_id, '_mcs_use_custom_settings', true) === 'yes') {
            $custom = get_post_meta($product_id, '_mcs_discount_' . $plan_key, true);
            if ($custom !== '' && $custom !== false) return floatval($custom);
        }
        return floatval(get_option('mcs_discount_' . $plan_key, 0));
    }
    
    public static function calculate_subscription_quantity($product_id, $plan_key) {
        $plans = self::get_all_subscription_plans();
        if (!isset($plans[$plan_key])) return 1;
        $days = $plans[$plan_key]['days'];
        $duration = intval(get_post_meta($product_id, '_mcs_duration_per_pack', true));
        if ($duration <= 0) $duration = 30;
        return max(1, ceil($days / $duration));
    }
    
    public static function get_plan_cashback($plan_key) {
        $map = array(
            '3_months' => floatval(get_option('mcs_cashback_3_months', 2)),
            '6_months' => floatval(get_option('mcs_cashback_6_months', 5)),
            '1_year' => floatval(get_option('mcs_cashback_1_year', 10)),
        );
        return isset($map[$plan_key]) ? $map[$plan_key] : 0;
    }
    
    public static function get_delivery_options() {
        $opts = array();
        if (get_option('mcs_delivery_bulk', 'yes') === 'yes') $opts['bulk'] = 'Deliver Full Supply at Once';
        if (get_option('mcs_delivery_monthly', 'yes') === 'yes') $opts['monthly'] = 'Deliver Monthly';
        if (get_option('mcs_delivery_bimonthly', 'no') === 'yes') $opts['bimonthly'] = 'Deliver Every 2 Months';
        if (get_option('mcs_delivery_quarterly', 'no') === 'yes') $opts['quarterly'] = 'Deliver Every 3 Months';
        return $opts;
    }
    
    public static function is_recurring_allowed($product_id = 0) {
        // Check product-level setting first
        if ($product_id > 0) {
            $product_setting = get_post_meta($product_id, '_mcs_allow_recurring', true);
            if ($product_setting === 'yes') return true;
            if ($product_setting === 'no') return false;
        }
        // Fall back to global setting
        return get_option('mcs_allow_recurring', 'yes') === 'yes';
    }
}

function MCS() { return MedeCify_Subscription_Model::instance(); }
MCS();
