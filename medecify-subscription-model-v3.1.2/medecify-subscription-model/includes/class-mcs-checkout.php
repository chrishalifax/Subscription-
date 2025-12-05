<?php
/**
 * MCS Checkout Handler - Order Processing & Subscription Creation
 * COMPLETELY REWRITTEN with comprehensive debugging and multiple capture points
 * 
 * @version 3.1.2
 */
if (!defined('ABSPATH')) exit;

class MCS_Checkout {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // CRITICAL: Multiple hooks to ensure subscription capture
        
        // Hook 1: During order creation (from cart data)
        add_action('woocommerce_checkout_create_order', array($this, 'save_subscription_to_order'), 20, 2);
        
        // Hook 2: After order is processed (backup)
        add_action('woocommerce_checkout_order_processed', array($this, 'backup_save_subscription_meta'), 10, 3);
        
        // Hook 3-5: Create subscription on various payment hooks
        add_action('woocommerce_order_status_processing', array($this, 'create_subscription_from_order'), 5);
        add_action('woocommerce_order_status_completed', array($this, 'create_subscription_from_order'), 5);
        add_action('woocommerce_payment_complete', array($this, 'create_subscription_from_order'), 5);
        
        // Hook 6: Thankyou page (CRITICAL BACKUP - runs for ALL payment methods)
        add_action('woocommerce_thankyou', array($this, 'thankyou_create_subscription'), 5);
        
        // Hook 7: New order (another backup)
        add_action('woocommerce_new_order', array($this, 'new_order_backup'), 20);
        
        // Display hooks
        add_action('woocommerce_order_details_after_order_table', array($this, 'display_subscription_details'), 10);
        add_action('woocommerce_admin_order_data_after_billing_address', array($this, 'admin_display_subscription'), 10);
        
        // Email hooks
        add_action('woocommerce_email_order_meta', array($this, 'email_subscription_details'), 10, 3);
        add_action('woocommerce_email_after_order_table', array($this, 'email_family_member_address'), 15, 4);
        
        // Checkout summary
        add_action('woocommerce_review_order_before_payment', array($this, 'display_checkout_subscription_summary'), 5);
        
        error_log('MCS Checkout: Class initialized with all hooks');
    }
    
    /**
     * Save subscription data to order during checkout create order
     * This captures data from cart session
     */
    public function save_subscription_to_order($order, $data) {
        error_log('MCS Checkout: save_subscription_to_order called for order #' . $order->get_id());
        
        if (!WC()->cart) {
            error_log('MCS Checkout: No cart available');
            return;
        }
        
        $has_subscription = false;
        $subscription_items = array();
        
        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            error_log('MCS Checkout: Cart item check - mcs_subscription=' . (isset($cart_item['mcs_subscription']) ? $cart_item['mcs_subscription'] : 'not set'));
            
            if (isset($cart_item['mcs_subscription']) && $cart_item['mcs_subscription'] === 'yes') {
                $has_subscription = true;
                
                $item_data = array(
                    'product_id' => $cart_item['product_id'],
                    'variation_id' => isset($cart_item['variation_id']) ? $cart_item['variation_id'] : 0,
                    'quantity' => $cart_item['quantity'],
                    'mcs_subscription' => 'yes',
                    'mcs_plan' => isset($cart_item['mcs_plan']) ? $cart_item['mcs_plan'] : '1_month',
                    'mcs_delivery_schedule' => isset($cart_item['mcs_delivery_schedule']) ? $cart_item['mcs_delivery_schedule'] : 'bulk',
                    'mcs_is_recurring' => isset($cart_item['mcs_is_recurring']) ? $cart_item['mcs_is_recurring'] : 'no',
                    'mcs_discount_percent' => isset($cart_item['mcs_discount_percent']) ? floatval($cart_item['mcs_discount_percent']) : 0,
                    'mcs_calculated_qty' => isset($cart_item['mcs_calculated_qty']) ? intval($cart_item['mcs_calculated_qty']) : $cart_item['quantity'],
                    'mcs_family_member_id' => isset($cart_item['mcs_family_member_id']) ? intval($cart_item['mcs_family_member_id']) : 0,
                );
                
                error_log('MCS Checkout: Subscription item found - Plan: ' . $item_data['mcs_plan']);
                $subscription_items[] = $item_data;
            }
        }
        
        if ($has_subscription && !empty($subscription_items)) {
            $first_item = $subscription_items[0];
            
            // Save ALL subscription data to order meta
            $order->update_meta_data('_mcs_has_subscription', 'yes');
            $order->update_meta_data('_mcs_plan', $first_item['mcs_plan']);
            $order->update_meta_data('_mcs_delivery_schedule', $first_item['mcs_delivery_schedule']);
            $order->update_meta_data('_mcs_is_recurring', $first_item['mcs_is_recurring']);
            $order->update_meta_data('_mcs_discount_percent', $first_item['mcs_discount_percent']);
            $order->update_meta_data('_mcs_subscription_items', $subscription_items);
            
            // Family member - save with BOTH meta key formats for compatibility
            if ($first_item['mcs_family_member_id'] > 0) {
                $member = MCS_Family::get($first_item['mcs_family_member_id']);
                if ($member) {
                    // New format
                    $order->update_meta_data('_mcs_family_member_id', $first_item['mcs_family_member_id']);
                    $order->update_meta_data('_mcs_family_member_name', $member->name);
                    $order->update_meta_data('_mcs_family_member_address', $member->address);
                    $order->update_meta_data('_mcs_family_member_city', $member->city);
                    $order->update_meta_data('_mcs_family_member_state', $member->state);
                    $order->update_meta_data('_mcs_family_member_phone', $member->phone);
                    
                    // Old format (for family notification compatibility)
                    $order->update_meta_data('_mcs_order_for_member_id', $first_item['mcs_family_member_id']);
                    $order->update_meta_data('_mcs_order_for_member_name', $member->name);
                    $order->update_meta_data('_mcs_order_for_relationship', $member->relationship);
                }
            }
            
            error_log('MCS Checkout: Subscription data saved to order #' . $order->get_id() . '. Plan: ' . $first_item['mcs_plan']);
        } else {
            error_log('MCS Checkout: No subscription items found in cart');
        }
    }
    
    /**
     * Backup: Save subscription meta after order processed
     */
    public function backup_save_subscription_meta($order_id, $posted, $order) {
        error_log('MCS Checkout: backup_save_subscription_meta called for order #' . $order_id);
        
        // Only run if not already saved
        if ($order->get_meta('_mcs_has_subscription') === 'yes') {
            error_log('MCS Checkout: Subscription already saved, skipping backup');
            return;
        }
        
        // Try to save from cart
        $this->save_subscription_to_order($order, array());
        $order->save();
    }
    
    /**
     * Create subscription from order - CORE METHOD
     */
    public function create_subscription_from_order($order_id) {
        error_log('MCS Checkout: ====== create_subscription_from_order START ======');
        error_log('MCS Checkout: Order ID: ' . $order_id);
        
        $order = wc_get_order($order_id);
        if (!$order) {
            error_log('MCS Checkout: Order not found');
            return;
        }
        
        // Check if subscription already created
        if ($order->get_meta('_mcs_subscription_created') === 'yes') {
            error_log('MCS Checkout: Subscription already created, skipping');
            return;
        }
        
        // Check if this is a renewal order
        if ($order->get_meta('_mcs_is_renewal') === 'yes') {
            error_log('MCS Checkout: This is a renewal order, skipping');
            return;
        }
        
        // Check if order has subscription via meta
        $has_subscription = $order->get_meta('_mcs_has_subscription') === 'yes';
        error_log('MCS Checkout: Has subscription from meta: ' . ($has_subscription ? 'yes' : 'no'));
        
        // Fallback: Check order items for subscription data
        if (!$has_subscription) {
            error_log('MCS Checkout: Checking order items for subscription data...');
            foreach ($order->get_items() as $item_id => $item) {
                $item_sub = $item->get_meta('_mcs_subscription');
                $item_plan = $item->get_meta('_mcs_plan');
                error_log('MCS Checkout: Item #' . $item_id . ' - _mcs_subscription=' . $item_sub . ', _mcs_plan=' . $item_plan);
                
                if ($item_sub === 'yes' || !empty($item_plan)) {
                    $has_subscription = true;
                    
                    // Rebuild order meta from item
                    $order->update_meta_data('_mcs_has_subscription', 'yes');
                    $order->update_meta_data('_mcs_plan', $item_plan ?: '1_month');
                    $order->update_meta_data('_mcs_delivery_schedule', $item->get_meta('_mcs_delivery_schedule') ?: 'bulk');
                    $order->update_meta_data('_mcs_is_recurring', $item->get_meta('_mcs_is_recurring') ?: 'no');
                    $order->update_meta_data('_mcs_discount_percent', $item->get_meta('_mcs_discount_percent') ?: 0);
                    $order->save();
                    
                    error_log('MCS Checkout: Rebuilt order meta from item. Plan: ' . ($item_plan ?: '1_month'));
                    break;
                }
            }
        }
        
        if (!$has_subscription) {
            error_log('MCS Checkout: No subscription found for order #' . $order_id);
            return;
        }
        
        error_log('MCS Checkout: Creating subscription for order #' . $order_id);
        
        // Get subscription items from meta
        $subscription_items = $order->get_meta('_mcs_subscription_items');
        
        // Fallback: build from order items
        if (empty($subscription_items)) {
            error_log('MCS Checkout: Building subscription items from order items...');
            $subscription_items = $this->build_subscription_items_from_order($order);
        }
        
        if (empty($subscription_items)) {
            error_log('MCS Checkout: ERROR - No subscription items could be built');
            return;
        }
        
        error_log('MCS Checkout: Subscription items count: ' . count($subscription_items));
        error_log('MCS Checkout: Subscription items data: ' . print_r($subscription_items, true));
        
        // Ensure database tables exist
        if (!MCS_Database::tables_exist()) {
            error_log('MCS Checkout: Creating database tables...');
            MCS_Database::create_tables();
        }
        
        // Create subscription
        $sub_id = MCS_Subscription::create($order, $subscription_items);
        
        if ($sub_id) {
            error_log('MCS Checkout: SUCCESS - Subscription #' . $sub_id . ' created!');
            
            $order->update_meta_data('_mcs_subscription_created', 'yes');
            $order->update_meta_data('_mcs_subscription_id', $sub_id);
            $order->add_order_note(sprintf('✅ Subscription #%d created successfully.', $sub_id));
            $order->save();
            
            // Award cashback
            if (get_option('mcs_wallet_cashback', 'yes') === 'yes') {
                $this->award_subscription_cashback($order, $sub_id);
            }
            
            // Fire action
            do_action('mcs_subscription_created_from_order', $sub_id, $order);
            
        } else {
            error_log('MCS Checkout: FAILED to create subscription');
            $order->add_order_note('⚠️ Failed to create subscription. Check error logs for details.');
            $order->save();
        }
        
        error_log('MCS Checkout: ====== create_subscription_from_order END ======');
    }
    
    /**
     * Thankyou page hook - CRITICAL BACKUP
     * This runs for ALL payment methods
     */
    public function thankyou_create_subscription($order_id) {
        error_log('MCS Checkout: thankyou_create_subscription called for order #' . $order_id);
        $this->create_subscription_from_order($order_id);
    }
    
    /**
     * New order hook - Another backup
     */
    public function new_order_backup($order_id) {
        error_log('MCS Checkout: new_order_backup called for order #' . $order_id);
        // Don't create here, just log - let payment hooks handle it
    }
    
    /**
     * Build subscription items array from order items
     */
    private function build_subscription_items_from_order($order) {
        $items = array();
        
        foreach ($order->get_items() as $item) {
            $is_subscription = $item->get_meta('_mcs_subscription') === 'yes';
            $has_plan = !empty($item->get_meta('_mcs_plan'));
            
            // Also check the order-level meta
            $order_has_sub = $order->get_meta('_mcs_has_subscription') === 'yes';
            
            error_log('MCS Checkout: build_subscription_items - Item: ' . $item->get_name() . ', is_sub=' . ($is_subscription ? 'yes' : 'no') . ', has_plan=' . ($has_plan ? 'yes' : 'no'));
            
            if ($is_subscription || $has_plan || $order_has_sub) {
                $plan = $item->get_meta('_mcs_plan');
                if (empty($plan)) {
                    $plan = $order->get_meta('_mcs_plan');
                }
                if (empty($plan)) {
                    // Get default plan
                    $plan = '2_months';
                }
                
                $items[] = array(
                    'product_id' => $item->get_product_id(),
                    'variation_id' => $item->get_variation_id(),
                    'quantity' => $item->get_quantity(),
                    'mcs_subscription' => 'yes',
                    'mcs_plan' => $plan,
                    'mcs_delivery_schedule' => $item->get_meta('_mcs_delivery_schedule') ?: $order->get_meta('_mcs_delivery_schedule') ?: 'bulk',
                    'mcs_is_recurring' => $item->get_meta('_mcs_is_recurring') ?: $order->get_meta('_mcs_is_recurring') ?: 'no',
                    'mcs_discount_percent' => floatval($item->get_meta('_mcs_discount_percent') ?: $order->get_meta('_mcs_discount_percent') ?: 0),
                    'mcs_calculated_qty' => intval($item->get_meta('_mcs_calculated_qty') ?: $item->get_quantity()),
                    'mcs_family_member_id' => intval($item->get_meta('_mcs_family_member_id') ?: $order->get_meta('_mcs_family_member_id') ?: 0),
                );
                
                error_log('MCS Checkout: Built item with plan: ' . $plan);
            }
        }
        
        return $items;
    }
    
    /**
     * Award subscription cashback
     */
    private function award_subscription_cashback($order, $sub_id) {
        $user_id = $order->get_user_id();
        if (!$user_id) return;
        
        $plan_key = $order->get_meta('_mcs_plan');
        $order_total = $order->get_total();
        
        $plan_cashback = MedeCify_Subscription_Model::get_plan_cashback($plan_key);
        
        if ($plan_cashback > 0) {
            $cashback_amount = ($order_total * $plan_cashback) / 100;
            
            if ($cashback_amount > 0) {
                MCS_Wallet::credit(
                    $user_id,
                    $cashback_amount,
                    'cashback',
                    sprintf('Subscription #%d cashback (%s%% of ₦%s)', $sub_id, $plan_cashback, number_format($order_total, 2)),
                    $order->get_id()
                );
                
                error_log('MCS Checkout: Awarded cashback ₦' . number_format($cashback_amount, 2) . ' to user #' . $user_id);
            }
        }
    }
    
    /**
     * Display subscription info in customer order details
     */
    public function display_subscription_details($order) {
        if ($order->get_meta('_mcs_has_subscription') !== 'yes') return;
        
        $sub_id = $order->get_meta('_mcs_subscription_id');
        $plan_key = $order->get_meta('_mcs_plan');
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        $plan_label = isset($plans[$plan_key]) ? $plans[$plan_key]['label'] : $plan_key;
        $is_recurring = $order->get_meta('_mcs_is_recurring') === 'yes';
        
        echo '<div class="mcs-order-subscription-info" style="background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%); padding: 20px; border-radius: 12px; margin: 20px 0; border-left: 4px solid #1976d2;">';
        echo '<h3 style="margin: 0 0 15px; color: #1565c0;">🔁 Subscription Details</h3>';
        
        if ($sub_id) {
            echo '<p><strong>Subscription ID:</strong> #' . esc_html($sub_id) . '</p>';
        }
        echo '<p><strong>Plan:</strong> ' . esc_html($plan_label) . ' Supply</p>';
        echo '<p><strong>Type:</strong> ' . ($is_recurring ? '🔄 Auto-Renewal (Recurring)' : '📦 One-Time Subscription') . '</p>';
        
        $discount = $order->get_meta('_mcs_discount_percent');
        if ($discount > 0) {
            echo '<p><strong>Discount:</strong> ' . esc_html($discount) . '% OFF</p>';
        }
        
        if ($sub_id) {
            echo '<p><a href="' . esc_url(wc_get_account_endpoint_url('subscriptions')) . '" class="button" style="background: #1976d2; color: #fff; border: none;">View My Subscriptions</a></p>';
        }
        
        echo '</div>';
    }
    
    /**
     * Display subscription info in admin order page
     */
    public function admin_display_subscription($order) {
        if ($order->get_meta('_mcs_has_subscription') !== 'yes') return;
        
        $sub_id = $order->get_meta('_mcs_subscription_id');
        $plan_key = $order->get_meta('_mcs_plan');
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        $plan_label = isset($plans[$plan_key]) ? $plans[$plan_key]['label'] : $plan_key;
        $is_recurring = $order->get_meta('_mcs_is_recurring') === 'yes';
        $delivery = $order->get_meta('_mcs_delivery_schedule');
        
        $delivery_labels = array(
            'bulk' => 'Full Supply at Once',
            'monthly' => 'Monthly Delivery',
            'bimonthly' => 'Every 2 Months',
            'quarterly' => 'Every 3 Months',
        );
        $delivery_label = isset($delivery_labels[$delivery]) ? $delivery_labels[$delivery] : $delivery;
        
        echo '<div style="margin-top: 15px; padding: 15px; background: linear-gradient(135deg, #e3f2fd, #bbdefb); border-radius: 8px; border-left: 4px solid #1976d2;">';
        echo '<h4 style="margin: 0 0 10px; color: #1565c0;">🔁 Subscription Order</h4>';
        
        if ($sub_id) {
            $sub_url = admin_url('admin.php?page=mcs-subscriptions&action=view&id=' . $sub_id);
            echo '<p style="margin: 5px 0;"><strong>Subscription:</strong> <a href="' . esc_url($sub_url) . '">#' . esc_html($sub_id) . '</a></p>';
        } else {
            echo '<p style="margin: 5px 0; color: #f44336;"><strong>⚠️ Subscription not yet created</strong></p>';
        }
        
        echo '<p style="margin: 5px 0;"><strong>Plan:</strong> ' . esc_html($plan_label) . '</p>';
        echo '<p style="margin: 5px 0;"><strong>Type:</strong> ' . ($is_recurring ? 'Auto-Renewal' : 'One-Time') . '</p>';
        echo '<p style="margin: 5px 0;"><strong>Delivery:</strong> ' . esc_html($delivery_label) . '</p>';
        
        $discount = $order->get_meta('_mcs_discount_percent');
        if ($discount > 0) {
            echo '<p style="margin: 5px 0;"><strong>Discount:</strong> ' . esc_html($discount) . '%</p>';
        }
        
        // Show family member info
        $member_name = $order->get_meta('_mcs_family_member_name');
        if ($member_name) {
            echo '<div style="margin-top: 10px; padding: 10px; background: #e8f5e9; border-radius: 5px;">';
            echo '<strong>👤 Family Member Delivery:</strong><br>';
            echo '<span>' . esc_html($member_name) . '</span><br>';
            
            $address = $order->get_meta('_mcs_family_member_address');
            $city = $order->get_meta('_mcs_family_member_city');
            $state = $order->get_meta('_mcs_family_member_state');
            $phone = $order->get_meta('_mcs_family_member_phone');
            
            if ($address) echo '<span style="color: #666;">' . esc_html($address) . '</span><br>';
            if ($city || $state) echo '<span style="color: #666;">' . esc_html($city . ($city && $state ? ', ' : '') . $state) . '</span><br>';
            if ($phone) echo '<span style="color: #666;">📞 ' . esc_html($phone) . '</span>';
            echo '</div>';
        }
        
        echo '</div>';
    }
    
    /**
     * Add subscription details to order emails
     */
    public function email_subscription_details($order, $sent_to_admin, $plain_text) {
        if ($order->get_meta('_mcs_has_subscription') !== 'yes') return;
        
        $plan_key = $order->get_meta('_mcs_plan');
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        $plan_label = isset($plans[$plan_key]) ? $plans[$plan_key]['label'] : $plan_key;
        $is_recurring = $order->get_meta('_mcs_is_recurring') === 'yes';
        $sub_id = $order->get_meta('_mcs_subscription_id');
        $discount = $order->get_meta('_mcs_discount_percent');
        
        if ($plain_text) {
            echo "\n\n========================================\n";
            echo "SUBSCRIPTION DETAILS\n";
            echo "========================================\n";
            if ($sub_id) echo "Subscription ID: #" . $sub_id . "\n";
            echo "Plan: " . $plan_label . " Supply\n";
            echo "Type: " . ($is_recurring ? "Auto-Renewal (Recurring)" : "One-Time Subscription") . "\n";
            if ($discount > 0) echo "Discount: " . $discount . "% OFF\n";
            echo "========================================\n\n";
        } else {
            echo '<div style="background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%); padding: 20px; border-radius: 12px; margin: 20px 0; border-left: 4px solid #1976d2;">';
            echo '<h3 style="margin: 0 0 15px; color: #1565c0; font-size: 18px;">🔁 Subscription Details</h3>';
            echo '<table cellpadding="6" cellspacing="0" style="width: 100%; border: none;">';
            if ($sub_id) {
                echo '<tr><td style="border: none;"><strong>Subscription ID:</strong></td><td style="border: none;">#' . esc_html($sub_id) . '</td></tr>';
            }
            echo '<tr><td style="border: none;"><strong>Plan:</strong></td><td style="border: none;">' . esc_html($plan_label) . ' Supply</td></tr>';
            echo '<tr><td style="border: none;"><strong>Type:</strong></td><td style="border: none;">' . ($is_recurring ? '🔄 Auto-Renewal' : '📦 One-Time') . '</td></tr>';
            if ($discount > 0) {
                echo '<tr><td style="border: none;"><strong>Discount:</strong></td><td style="border: none; color: #4caf50; font-weight: bold;">' . esc_html($discount) . '% OFF</td></tr>';
            }
            echo '</table>';
            echo '</div>';
        }
    }
    
    /**
     * Add family member delivery address to emails
     */
    public function email_family_member_address($order, $sent_to_admin, $plain_text, $email) {
        // Check both meta key formats
        $member_name = $order->get_meta('_mcs_family_member_name');
        if (!$member_name) {
            $member_name = $order->get_meta('_mcs_order_for_member_name');
        }
        
        if (!$member_name) return;
        
        $address = $order->get_meta('_mcs_family_member_address');
        $city = $order->get_meta('_mcs_family_member_city');
        $state = $order->get_meta('_mcs_family_member_state');
        $phone = $order->get_meta('_mcs_family_member_phone');
        
        if ($plain_text) {
            echo "\n\n========================================\n";
            echo "FAMILY MEMBER DELIVERY ADDRESS\n";
            echo "========================================\n";
            echo "Name: " . $member_name . "\n";
            if ($address) echo "Address: " . $address . "\n";
            if ($city || $state) echo "City/State: " . $city . ($city && $state ? ', ' : '') . $state . "\n";
            if ($phone) echo "Phone: " . $phone . "\n";
            echo "========================================\n\n";
        } else {
            echo '<div style="background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); padding: 20px; border-radius: 12px; margin: 20px 0; border-left: 4px solid #4caf50;">';
            echo '<h3 style="margin: 0 0 15px; color: #2e7d32; font-size: 18px;">👤 Family Member Delivery Address</h3>';
            echo '<table cellpadding="6" cellspacing="0" style="width: 100%; border: none;">';
            echo '<tr><td style="border: none;"><strong>Name:</strong></td><td style="border: none;">' . esc_html($member_name) . '</td></tr>';
            if ($address) {
                echo '<tr><td style="border: none;"><strong>Address:</strong></td><td style="border: none;">' . esc_html($address) . '</td></tr>';
            }
            if ($city || $state) {
                echo '<tr><td style="border: none;"><strong>City/State:</strong></td><td style="border: none;">' . esc_html($city . ($city && $state ? ', ' : '') . $state) . '</td></tr>';
            }
            if ($phone) {
                echo '<tr><td style="border: none;"><strong>Phone:</strong></td><td style="border: none;">📞 ' . esc_html($phone) . '</td></tr>';
            }
            echo '</table>';
            echo '</div>';
        }
    }
    
    /**
     * Display checkout summary
     */
    public function display_checkout_subscription_summary() {
        if (!MCS_Cart::cart_has_subscription()) return;
        
        $items = MCS_Cart::get_subscription_items();
        if (empty($items)) return;
        
        $first = reset($items);
        $plan_key = isset($first['mcs_plan']) ? $first['mcs_plan'] : '';
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        $plan_label = isset($plans[$plan_key]) ? $plans[$plan_key]['label'] : $plan_key;
        $is_recurring = isset($first['mcs_is_recurring']) && $first['mcs_is_recurring'] === 'yes';
        $discount = isset($first['mcs_discount_percent']) ? $first['mcs_discount_percent'] : 0;
        
        echo '<div class="mcs-checkout-summary" style="background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%); padding: 20px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid #1976d2;">';
        echo '<h3 style="margin: 0 0 10px; color: #1565c0; font-size: 16px;">🔁 Subscription Order</h3>';
        echo '<p style="margin: 5px 0;"><strong>Plan:</strong> ' . esc_html($plan_label) . ' Supply</p>';
        echo '<p style="margin: 5px 0;"><strong>Type:</strong> ' . ($is_recurring ? '🔄 Auto-Renewal' : '📦 One-Time') . '</p>';
        if ($discount > 0) {
            echo '<p style="margin: 5px 0; color: #4caf50;"><strong>You\'re saving ' . esc_html($discount) . '%!</strong></p>';
        }
        echo '</div>';
    }
}
