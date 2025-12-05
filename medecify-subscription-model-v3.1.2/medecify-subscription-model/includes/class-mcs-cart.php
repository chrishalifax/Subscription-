<?php
/**
 * MCS Cart Handler - Comprehensive Subscription Cart Integration
 * Handles both Add to Cart and Buy Now with full subscription support
 * 
 * @version 3.0.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Cart {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // Add subscription data to cart item
        add_filter('woocommerce_add_cart_item_data', array($this, 'add_subscription_data'), 10, 3);
        
        // Display subscription info in cart
        add_filter('woocommerce_get_item_data', array($this, 'display_cart_item_data'), 10, 2);
        
        // Apply subscription discount
        add_action('woocommerce_before_calculate_totals', array($this, 'apply_subscription_discount'), 20);
        
        // Save subscription data to order item
        add_action('woocommerce_checkout_create_order_line_item', array($this, 'save_to_order_item'), 10, 4);
        
        // Persist cart data across sessions
        add_filter('woocommerce_get_cart_item_from_session', array($this, 'get_cart_item_from_session'), 10, 3);
        
        // Handle unique cart item key for subscription options
        add_filter('woocommerce_add_cart_item', array($this, 'add_cart_item'), 10, 2);
        
        // Create unique cart item key based on subscription options
        add_filter('woocommerce_cart_id', array($this, 'create_unique_cart_id'), 10, 5);
    }
    
    /**
     * Add subscription data to cart item when adding to cart
     */
    public function add_subscription_data($cart_item_data, $product_id, $variation_id) {
        // Check if subscription is selected
        $is_subscription = isset($_POST['mcs_subscription']) && $_POST['mcs_subscription'] === 'yes';
        
        if (!$is_subscription) {
            // Clean any existing subscription data
            unset($cart_item_data['mcs_subscription']);
            unset($cart_item_data['mcs_plan']);
            unset($cart_item_data['mcs_delivery_schedule']);
            unset($cart_item_data['mcs_is_recurring']);
            return $cart_item_data;
        }
        
        // Verify subscription is enabled for this product
        $target_product = $variation_id ? $variation_id : $product_id;
        if (!MedeCify_Subscription_Model::is_subscription_enabled($product_id)) {
            return $cart_item_data;
        }
        
        // Get plan from various possible sources
        $plan = '';
        if (isset($_POST['mcs_plan']) && !empty($_POST['mcs_plan'])) {
            $plan = sanitize_text_field($_POST['mcs_plan']);
        } elseif (isset($_POST['mcs_selected_plan']) && !empty($_POST['mcs_selected_plan'])) {
            $plan = sanitize_text_field($_POST['mcs_selected_plan']);
        }
        
        // Validate plan exists
        $plans = MedeCify_Subscription_Model::get_subscription_plans($product_id);
        if (empty($plan) || !isset($plans[$plan])) {
            // Default to first available plan
            $plan_keys = array_keys($plans);
            $plan = !empty($plan_keys) ? $plan_keys[0] : '1_month';
        }
        
        // Get delivery schedule
        $delivery = 'bulk';
        if (isset($_POST['mcs_delivery_schedule']) && !empty($_POST['mcs_delivery_schedule'])) {
            $delivery = sanitize_text_field($_POST['mcs_delivery_schedule']);
        } elseif (isset($_POST['mcs_delivery_schedule_ui']) && !empty($_POST['mcs_delivery_schedule_ui'])) {
            $delivery = sanitize_text_field($_POST['mcs_delivery_schedule_ui']);
        }
        
        // Validate delivery option
        $delivery_options = MedeCify_Subscription_Model::get_delivery_options();
        if (!isset($delivery_options[$delivery])) {
            $delivery_keys = array_keys($delivery_options);
            $delivery = !empty($delivery_keys) ? $delivery_keys[0] : 'bulk';
        }
        
        // Get recurring status
        $is_recurring = 'no';
        if (isset($_POST['mcs_is_recurring'])) {
            $is_recurring = $_POST['mcs_is_recurring'] === 'yes' ? 'yes' : 'no';
        } elseif (isset($_POST['mcs_recurring'])) {
            $is_recurring = $_POST['mcs_recurring'] === 'recurring' ? 'yes' : 'no';
        }
        
        // Check if recurring is allowed
        if (!MedeCify_Subscription_Model::is_recurring_allowed($product_id)) {
            $is_recurring = 'no';
        }
        
        // Calculate subscription quantity
        $calculated_qty = MedeCify_Subscription_Model::calculate_subscription_quantity($product_id, $plan);
        
        // Get discount and prices for display
        $product = wc_get_product($target_product);
        $base_price = $product ? floatval($product->get_price()) : 0;
        $discount_percent = MedeCify_Subscription_Model::get_plan_discount($plan, $product_id);
        $discounted_price = $base_price * (1 - $discount_percent / 100);
        
        // Family member selection
        $family_member_id = 0;
        if (isset($_POST['mcs_family_member']) && is_numeric($_POST['mcs_family_member'])) {
            $family_member_id = absint($_POST['mcs_family_member']);
        }
        
        // Store all subscription data
        $cart_item_data['mcs_subscription'] = 'yes';
        $cart_item_data['mcs_plan'] = $plan;
        $cart_item_data['mcs_delivery_schedule'] = $delivery;
        $cart_item_data['mcs_is_recurring'] = $is_recurring;
        $cart_item_data['mcs_calculated_qty'] = $calculated_qty;
        $cart_item_data['mcs_discount_percent'] = $discount_percent;
        $cart_item_data['mcs_unit_price'] = $discounted_price;
        $cart_item_data['mcs_original_price'] = $base_price;
        $cart_item_data['mcs_family_member_id'] = $family_member_id;
        $cart_item_data['mcs_key'] = md5(microtime() . wp_rand()); // Unique key
        
        return $cart_item_data;
    }
    
    /**
     * Create unique cart item key when subscription options differ
     */
    public function create_unique_cart_id($cart_id, $product_id, $variation_id, $variation, $cart_item_data) {
        if (isset($cart_item_data['mcs_subscription']) && $cart_item_data['mcs_subscription'] === 'yes') {
            $cart_id = md5($cart_id . '_mcs_' . $cart_item_data['mcs_plan'] . '_' . $cart_item_data['mcs_delivery_schedule'] . '_' . $cart_item_data['mcs_is_recurring']);
        }
        return $cart_id;
    }
    
    /**
     * Process cart item after it's added
     */
    public function add_cart_item($cart_item, $cart_item_key) {
        if (isset($cart_item['mcs_subscription']) && $cart_item['mcs_subscription'] === 'yes') {
            // Apply calculated quantity
            if (isset($cart_item['mcs_calculated_qty']) && $cart_item['mcs_calculated_qty'] > 1) {
                $cart_item['quantity'] = intval($cart_item['mcs_calculated_qty']);
            }
        }
        return $cart_item;
    }
    
    /**
     * Restore subscription data from session
     */
    public function get_cart_item_from_session($cart_item, $values, $key) {
        $mcs_keys = array(
            'mcs_subscription', 'mcs_plan', 'mcs_delivery_schedule', 'mcs_is_recurring',
            'mcs_calculated_qty', 'mcs_discount_percent', 'mcs_unit_price', 
            'mcs_original_price', 'mcs_family_member_id', 'mcs_key'
        );
        
        foreach ($mcs_keys as $mcs_key) {
            if (isset($values[$mcs_key])) {
                $cart_item[$mcs_key] = $values[$mcs_key];
            }
        }
        
        return $cart_item;
    }
    
    /**
     * Display subscription details in cart and checkout
     */
    public function display_cart_item_data($item_data, $cart_item) {
        if (!isset($cart_item['mcs_subscription']) || $cart_item['mcs_subscription'] !== 'yes') {
            return $item_data;
        }
        
        // Plan details
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        $plan_key = $cart_item['mcs_plan'];
        $plan_label = isset($plans[$plan_key]) ? $plans[$plan_key]['label'] : $plan_key;
        
        $item_data[] = array(
            'key' => __('Subscription Plan', 'medecify-subscription'),
            'value' => '🔁 ' . esc_html($plan_label) . ' Supply'
        );
        
        // Discount
        if (isset($cart_item['mcs_discount_percent']) && $cart_item['mcs_discount_percent'] > 0) {
            $item_data[] = array(
                'key' => __('Discount', 'medecify-subscription'),
                'value' => '💰 ' . $cart_item['mcs_discount_percent'] . '% OFF'
            );
        }
        
        // Subscription type
        if (isset($cart_item['mcs_is_recurring']) && $cart_item['mcs_is_recurring'] === 'yes') {
            $item_data[] = array(
                'key' => __('Subscription Type', 'medecify-subscription'),
                'value' => '🔄 Auto-Renewal (Recurring)'
            );
        } else {
            $item_data[] = array(
                'key' => __('Subscription Type', 'medecify-subscription'),
                'value' => '📦 One-Time Subscription'
            );
        }
        
        // Delivery schedule
        $delivery_labels = array(
            'bulk' => 'Full Supply at Once',
            'monthly' => 'Monthly Delivery',
            'bimonthly' => 'Every 2 Months',
            'quarterly' => 'Every 3 Months',
        );
        $delivery_schedule = isset($cart_item['mcs_delivery_schedule']) ? $cart_item['mcs_delivery_schedule'] : 'bulk';
        $delivery_label = isset($delivery_labels[$delivery_schedule]) ? $delivery_labels[$delivery_schedule] : 'Standard Delivery';
        
        $item_data[] = array(
            'key' => __('Delivery', 'medecify-subscription'),
            'value' => '🚚 ' . esc_html($delivery_label)
        );
        
        // Calculated packs
        if (isset($cart_item['mcs_calculated_qty']) && $cart_item['mcs_calculated_qty'] > 1) {
            $item_data[] = array(
                'key' => __('Supply', 'medecify-subscription'),
                'value' => sprintf('%d packs for %s', $cart_item['mcs_calculated_qty'], $plan_label)
            );
        }
        
        // Next renewal date
        if (isset($plans[$plan_key])) {
            $days = $plans[$plan_key]['days'];
            $renewal_date = date_i18n('F j, Y', strtotime('+' . $days . ' days'));
            $item_data[] = array(
                'key' => __('Renews On', 'medecify-subscription'),
                'value' => '📅 ' . $renewal_date
            );
        }
        
        // Family member
        if (isset($cart_item['mcs_family_member_id']) && $cart_item['mcs_family_member_id'] > 0) {
            $member = MCS_Family::get($cart_item['mcs_family_member_id']);
            if ($member) {
                $item_data[] = array(
                    'key' => __('Ordering For', 'medecify-subscription'),
                    'value' => '👤 ' . esc_html($member->name) . ($member->relationship ? ' (' . esc_html($member->relationship) . ')' : '')
                );
            }
        }
        
        return $item_data;
    }
    
    /**
     * Apply subscription discount during cart calculation
     */
    public function apply_subscription_discount($cart) {
        if (is_admin() && !defined('DOING_AJAX')) {
            return;
        }
        
        if (did_action('woocommerce_before_calculate_totals') >= 2) {
            return;
        }
        
        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            if (!isset($cart_item['mcs_subscription']) || $cart_item['mcs_subscription'] !== 'yes') {
                continue;
            }
            
            $product = $cart_item['data'];
            if (!$product) continue;
            
            // Apply discount
            $discount_percent = isset($cart_item['mcs_discount_percent']) ? floatval($cart_item['mcs_discount_percent']) : 0;
            
            if ($discount_percent > 0) {
                $original_price = floatval($product->get_price());
                $discounted_price = $original_price * (1 - $discount_percent / 100);
                $product->set_price($discounted_price);
            }
            
            // Update quantity to calculated quantity
            if (isset($cart_item['mcs_calculated_qty']) && $cart_item['mcs_calculated_qty'] > 0) {
                $cart->cart_contents[$cart_item_key]['quantity'] = intval($cart_item['mcs_calculated_qty']);
            }
        }
    }
    
    /**
     * Save subscription data to order item meta
     */
    public function save_to_order_item($item, $cart_item_key, $values, $order) {
        if (!isset($values['mcs_subscription']) || $values['mcs_subscription'] !== 'yes') {
            return;
        }
        
        // Save all subscription meta to the order item
        $item->add_meta_data('_mcs_subscription', 'yes');
        $item->add_meta_data('_mcs_plan', $values['mcs_plan']);
        $item->add_meta_data('_mcs_delivery_schedule', $values['mcs_delivery_schedule']);
        $item->add_meta_data('_mcs_is_recurring', $values['mcs_is_recurring']);
        $item->add_meta_data('_mcs_calculated_qty', $values['mcs_calculated_qty']);
        $item->add_meta_data('_mcs_discount_percent', $values['mcs_discount_percent']);
        
        if (isset($values['mcs_original_price'])) {
            $item->add_meta_data('_mcs_original_price', $values['mcs_original_price']);
        }
        if (isset($values['mcs_unit_price'])) {
            $item->add_meta_data('_mcs_unit_price', $values['mcs_unit_price']);
        }
        if (isset($values['mcs_family_member_id']) && $values['mcs_family_member_id'] > 0) {
            $item->add_meta_data('_mcs_family_member_id', $values['mcs_family_member_id']);
        }
        
        // IMPORTANT: Also flag the order as having a subscription
        $order->update_meta_data('_mcs_has_subscription', 'yes');
        $order->update_meta_data('_mcs_plan', $values['mcs_plan']);
        $order->update_meta_data('_mcs_delivery_schedule', $values['mcs_delivery_schedule']);
        $order->update_meta_data('_mcs_is_recurring', $values['mcs_is_recurring']);
        $order->update_meta_data('_mcs_discount_percent', $values['mcs_discount_percent']);
        
        // Add readable meta for admin display
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        $plan_label = isset($plans[$values['mcs_plan']]) ? $plans[$values['mcs_plan']]['label'] : $values['mcs_plan'];
        
        $item->add_meta_data('Subscription Plan', $plan_label, true);
        $item->add_meta_data('Subscription Type', $values['mcs_is_recurring'] === 'yes' ? 'Auto-Renewal' : 'One-Time', true);
        
        $delivery_labels = array(
            'bulk' => 'Full Supply at Once',
            'monthly' => 'Monthly Delivery',
            'bimonthly' => 'Every 2 Months',
            'quarterly' => 'Every 3 Months',
        );
        $delivery_label = isset($delivery_labels[$values['mcs_delivery_schedule']]) ? $delivery_labels[$values['mcs_delivery_schedule']] : $values['mcs_delivery_schedule'];
        $item->add_meta_data('Delivery Schedule', $delivery_label, true);
        
        if ($values['mcs_discount_percent'] > 0) {
            $item->add_meta_data('Subscription Discount', $values['mcs_discount_percent'] . '%', true);
        }
        
        error_log('MCS Cart: Saved subscription data for order item. Plan: ' . $values['mcs_plan'] . ', Order ID: ' . $order->get_id());
    }
    
    /**
     * Check if cart has subscription items
     */
    public static function cart_has_subscription() {
        if (!WC()->cart) return false;
        
        foreach (WC()->cart->get_cart() as $cart_item) {
            if (isset($cart_item['mcs_subscription']) && $cart_item['mcs_subscription'] === 'yes') {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Get subscription items from cart
     */
    public static function get_subscription_items() {
        if (!WC()->cart) return array();
        
        $items = array();
        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            if (isset($cart_item['mcs_subscription']) && $cart_item['mcs_subscription'] === 'yes') {
                $items[$cart_item_key] = $cart_item;
            }
        }
        return $items;
    }
}
