<?php
/**
 * MCS AJAX Handler - All AJAX Actions
 * Handles subscriptions, family, wallet, and upgrade AJAX requests
 * 
 * @version 3.1.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Ajax {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // Subscription actions
        add_action('wp_ajax_mcs_pause_subscription', array($this, 'pause_subscription'));
        add_action('wp_ajax_mcs_resume_subscription', array($this, 'resume_subscription'));
        add_action('wp_ajax_mcs_cancel_subscription', array($this, 'cancel_subscription'));
        add_action('wp_ajax_mcs_skip_delivery', array($this, 'skip_delivery'));
        add_action('wp_ajax_mcs_upgrade_subscription', array($this, 'upgrade_subscription'));
        
        // Family member actions
        add_action('wp_ajax_mcs_add_family_member', array($this, 'add_family_member'));
        add_action('wp_ajax_mcs_update_family_member', array($this, 'update_family_member'));
        add_action('wp_ajax_mcs_delete_family_member', array($this, 'delete_family_member'));
        add_action('wp_ajax_mcs_get_family_member', array($this, 'get_family_member'));
        
        // Wallet actions
        add_action('wp_ajax_mcs_wallet_add_funds', array($this, 'wallet_add_funds'));
        add_action('wp_ajax_mcs_wallet_withdraw', array($this, 'wallet_withdraw'));
        
        // Admin subscription actions
        add_action('wp_ajax_mcs_admin_update_subscription', array($this, 'admin_update_subscription'));
        
        // Admin wallet actions
        add_action('wp_ajax_mcs_admin_wallet_action', array($this, 'admin_wallet_action'));
        add_action('wp_ajax_mcs_admin_process_withdrawal', array($this, 'admin_process_withdrawal'));
        
        // Database debug action (admin only)
        add_action('wp_ajax_mcs_recreate_tables', array($this, 'recreate_tables'));
    }
    
    /**
     * Verify nonce for security
     */
    private function verify_nonce($nonce_name = 'nonce') {
        if (!check_ajax_referer('mcs_wallet_nonce', $nonce_name, false)) {
            wp_send_json_error(array('message' => 'Security verification failed. Please refresh the page and try again.'));
        }
    }
    
    /**
     * Verify admin nonce
     */
    private function verify_admin_nonce() {
        if (!check_ajax_referer('mcs_admin_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Security verification failed'));
        }
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => 'Insufficient permissions'));
        }
    }
    
    /**
     * Check if user owns subscription
     */
    private function verify_subscription_ownership($subscription_id) {
        $subscription = MCS_Database::get_subscription($subscription_id);
        
        if (!$subscription) {
            wp_send_json_error(array('message' => 'Subscription not found'));
        }
        
        if ($subscription->user_id != get_current_user_id() && !current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => 'You do not have permission to modify this subscription'));
        }
        
        return $subscription;
    }
    
    // ========================================
    // SUBSCRIPTION ACTIONS
    // ========================================
    
    /**
     * Pause subscription
     */
    public function pause_subscription() {
        $this->verify_nonce();
        
        $subscription_id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
        if (!$subscription_id) {
            wp_send_json_error(array('message' => 'Invalid subscription ID'));
        }
        
        $subscription = $this->verify_subscription_ownership($subscription_id);
        
        if ($subscription->status !== 'active') {
            wp_send_json_error(array('message' => 'Only active subscriptions can be paused'));
        }
        
        $result = MCS_Database::update_status($subscription_id, 'paused', 'Paused by customer');
        
        if ($result !== false) {
            wp_send_json_success(array(
                'message' => 'Subscription paused successfully',
                'status' => 'paused'
            ));
        } else {
            wp_send_json_error(array('message' => 'Failed to pause subscription'));
        }
    }
    
    /**
     * Resume subscription
     */
    public function resume_subscription() {
        $this->verify_nonce();
        
        $subscription_id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
        if (!$subscription_id) {
            wp_send_json_error(array('message' => 'Invalid subscription ID'));
        }
        
        $subscription = $this->verify_subscription_ownership($subscription_id);
        
        if ($subscription->status !== 'paused') {
            wp_send_json_error(array('message' => 'Only paused subscriptions can be resumed'));
        }
        
        // Update status
        MCS_Database::update_status($subscription_id, 'active', 'Resumed by customer');
        
        // Update next renewal date
        global $wpdb;
        $next_date = date('Y-m-d H:i:s', strtotime('+' . $subscription->plan_days . ' days'));
        $wpdb->update(
            $wpdb->prefix . 'medecify_subscriptions',
            array('next_renewal_date' => $next_date),
            array('id' => $subscription_id)
        );
        
        wp_send_json_success(array(
            'message' => 'Subscription resumed successfully',
            'status' => 'active'
        ));
    }
    
    /**
     * Cancel subscription
     */
    public function cancel_subscription() {
        $this->verify_nonce();
        
        if (get_option('mcs_allow_cancellation', 'yes') !== 'yes') {
            wp_send_json_error(array('message' => 'Subscription cancellation is not allowed. Please contact support.'));
        }
        
        $subscription_id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
        if (!$subscription_id) {
            wp_send_json_error(array('message' => 'Invalid subscription ID'));
        }
        
        $subscription = $this->verify_subscription_ownership($subscription_id);
        
        if ($subscription->status === 'cancelled') {
            wp_send_json_error(array('message' => 'Subscription is already cancelled'));
        }
        
        $result = MCS_Database::update_status($subscription_id, 'cancelled', 'Cancelled by customer');
        
        if ($result !== false) {
            wp_send_json_success(array(
                'message' => 'Subscription cancelled successfully',
                'status' => 'cancelled'
            ));
        } else {
            wp_send_json_error(array('message' => 'Failed to cancel subscription'));
        }
    }
    
    /**
     * Skip next delivery
     */
    public function skip_delivery() {
        $this->verify_nonce();
        
        $subscription_id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
        if (!$subscription_id) {
            wp_send_json_error(array('message' => 'Invalid subscription ID'));
        }
        
        $subscription = $this->verify_subscription_ownership($subscription_id);
        
        if ($subscription->status !== 'active') {
            wp_send_json_error(array('message' => 'Only active subscriptions can skip deliveries'));
        }
        
        // Push the next renewal date forward by one cycle
        global $wpdb;
        $new_date = date('Y-m-d H:i:s', strtotime($subscription->next_renewal_date . ' +' . $subscription->plan_days . ' days'));
        
        $wpdb->update(
            $wpdb->prefix . 'medecify_subscriptions',
            array('next_renewal_date' => $new_date),
            array('id' => $subscription_id)
        );
        
        MCS_Database::add_log(
            $subscription_id,
            'delivery_skipped',
            sprintf('Next delivery skipped. New date: %s', date_i18n('M j, Y', strtotime($new_date)))
        );
        
        wp_send_json_success(array(
            'message' => 'Next delivery skipped. New renewal date: ' . date_i18n('M j, Y', strtotime($new_date)),
            'next_date' => $new_date
        ));
    }
    
    /**
     * Upgrade subscription plan
     */
    public function upgrade_subscription() {
        $this->verify_nonce();
        
        $subscription_id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
        $new_plan = isset($_POST['new_plan']) ? sanitize_text_field($_POST['new_plan']) : '';
        
        if (!$subscription_id || !$new_plan) {
            wp_send_json_error(array('message' => 'Invalid request'));
        }
        
        $subscription = $this->verify_subscription_ownership($subscription_id);
        
        if ($subscription->plan_key === $new_plan) {
            wp_send_json_error(array('message' => 'You are already on this plan'));
        }
        
        $result = MCS_Database::upgrade_subscription($subscription_id, $new_plan);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success(array(
            'message' => 'Subscription upgraded successfully!',
            'new_plan' => $new_plan
        ));
    }
    
    // ========================================
    // FAMILY MEMBER ACTIONS
    // ========================================
    
    /**
     * Add family member
     */
    public function add_family_member() {
        $this->verify_nonce();
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please login first'));
        }
        
        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
        if (empty($name)) {
            wp_send_json_error(array('message' => 'Name is required'));
        }
        
        // Ensure tables exist
        MCS_Database::create_tables();
        
        $data = array(
            'name' => $name,
            'relationship' => isset($_POST['relationship']) ? sanitize_text_field($_POST['relationship']) : '',
            'age' => isset($_POST['age']) && $_POST['age'] !== '' ? absint($_POST['age']) : null,
            'gender' => isset($_POST['gender']) ? sanitize_text_field($_POST['gender']) : '',
            'phone' => isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '',
            'email' => isset($_POST['email']) ? sanitize_email($_POST['email']) : '',
            'blood_type' => isset($_POST['blood_type']) ? sanitize_text_field($_POST['blood_type']) : '',
            'address' => isset($_POST['address']) ? sanitize_textarea_field($_POST['address']) : '',
            'city' => isset($_POST['city']) ? sanitize_text_field($_POST['city']) : '',
            'state' => isset($_POST['state']) ? sanitize_text_field($_POST['state']) : '',
            'postal_code' => isset($_POST['postal_code']) ? sanitize_text_field($_POST['postal_code']) : '',
            'allergies' => isset($_POST['allergies']) ? sanitize_textarea_field($_POST['allergies']) : '',
            'medical_conditions' => isset($_POST['medical_conditions']) ? sanitize_textarea_field($_POST['medical_conditions']) : '',
            'current_medications' => isset($_POST['current_medications']) ? sanitize_textarea_field($_POST['current_medications']) : '',
        );
        
        $member_id = MCS_Family::add(get_current_user_id(), $data);
        
        if (is_wp_error($member_id)) {
            wp_send_json_error(array('message' => $member_id->get_error_message()));
        }
        
        if ($member_id) {
            wp_send_json_success(array(
                'message' => 'Family member added successfully',
                'member_id' => $member_id
            ));
        } else {
            wp_send_json_error(array('message' => 'Failed to add family member. Please try again.'));
        }
    }
    
    /**
     * Update family member
     */
    public function update_family_member() {
        $this->verify_nonce();
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please login first'));
        }
        
        $member_id = isset($_POST['member_id']) ? absint($_POST['member_id']) : 0;
        if (!$member_id) {
            wp_send_json_error(array('message' => 'Invalid member ID'));
        }
        
        // Verify ownership
        $member = MCS_Family::get($member_id);
        if (!$member || $member->user_id != get_current_user_id()) {
            wp_send_json_error(array('message' => 'You do not have permission to edit this member'));
        }
        
        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
        if (empty($name)) {
            wp_send_json_error(array('message' => 'Name is required'));
        }
        
        $data = array(
            'name' => $name,
            'relationship' => isset($_POST['relationship']) ? sanitize_text_field($_POST['relationship']) : '',
            'age' => isset($_POST['age']) && $_POST['age'] !== '' ? absint($_POST['age']) : null,
            'gender' => isset($_POST['gender']) ? sanitize_text_field($_POST['gender']) : '',
            'phone' => isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '',
            'email' => isset($_POST['email']) ? sanitize_email($_POST['email']) : '',
            'blood_type' => isset($_POST['blood_type']) ? sanitize_text_field($_POST['blood_type']) : '',
            'address' => isset($_POST['address']) ? sanitize_textarea_field($_POST['address']) : '',
            'city' => isset($_POST['city']) ? sanitize_text_field($_POST['city']) : '',
            'state' => isset($_POST['state']) ? sanitize_text_field($_POST['state']) : '',
            'postal_code' => isset($_POST['postal_code']) ? sanitize_text_field($_POST['postal_code']) : '',
            'allergies' => isset($_POST['allergies']) ? sanitize_textarea_field($_POST['allergies']) : '',
            'medical_conditions' => isset($_POST['medical_conditions']) ? sanitize_textarea_field($_POST['medical_conditions']) : '',
            'current_medications' => isset($_POST['current_medications']) ? sanitize_textarea_field($_POST['current_medications']) : '',
        );
        
        $result = MCS_Family::update($member_id, $data);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success(array('message' => 'Family member updated successfully'));
    }
    
    /**
     * Delete family member
     */
    public function delete_family_member() {
        $this->verify_nonce();
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please login first'));
        }
        
        $member_id = isset($_POST['member_id']) ? absint($_POST['member_id']) : 0;
        if (!$member_id) {
            wp_send_json_error(array('message' => 'Invalid member ID'));
        }
        
        // Verify ownership
        $member = MCS_Family::get($member_id);
        if (!$member || $member->user_id != get_current_user_id()) {
            wp_send_json_error(array('message' => 'You do not have permission to delete this member'));
        }
        
        $result = MCS_Family::delete($member_id);
        
        if ($result) {
            wp_send_json_success(array('message' => 'Family member removed successfully'));
        } else {
            wp_send_json_error(array('message' => 'Failed to remove family member'));
        }
    }
    
    /**
     * Get family member details
     */
    public function get_family_member() {
        $this->verify_nonce();
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please login first'));
        }
        
        $member_id = isset($_POST['member_id']) ? absint($_POST['member_id']) : 0;
        if (!$member_id) {
            wp_send_json_error(array('message' => 'Invalid member ID'));
        }
        
        $member = MCS_Family::get($member_id);
        
        if (!$member || $member->user_id != get_current_user_id()) {
            wp_send_json_error(array('message' => 'Family member not found'));
        }
        
        wp_send_json_success(array('member' => $member));
    }
    
    // ========================================
    // WALLET ACTIONS
    // ========================================
    
    /**
     * Add funds to wallet
     */
    public function wallet_add_funds() {
        $this->verify_nonce();
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please login first'));
        }
        
        if (get_option('mcs_wallet_funding', 'yes') !== 'yes') {
            wp_send_json_error(array('message' => 'Wallet funding is currently disabled'));
        }
        
        $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
        $min_deposit = floatval(get_option('mcs_wallet_min_deposit', 1000));
        
        if ($amount < $min_deposit) {
            wp_send_json_error(array('message' => sprintf('Minimum deposit is %s', wc_price($min_deposit))));
        }
        
        // Create WooCommerce order for wallet funding
        $order = wc_create_order(array(
            'customer_id' => get_current_user_id(),
            'status' => 'pending',
        ));
        
        if (is_wp_error($order)) {
            wp_send_json_error(array('message' => 'Failed to create funding order'));
        }
        
        // Add wallet funding as a fee
        $fee = new WC_Order_Item_Fee();
        $fee->set_name('Wallet Funding');
        $fee->set_amount($amount);
        $fee->set_total($amount);
        $fee->set_tax_status('none');
        $order->add_item($fee);
        
        // Calculate bonus
        $bonus = MCS_Wallet::calculate_funding_bonus($amount);
        
        // Add meta
        $order->update_meta_data('_mcs_wallet_funding', 'yes');
        $order->update_meta_data('_mcs_wallet_funding_amount', $amount);
        $order->update_meta_data('_mcs_wallet_funding_bonus', $bonus);
        
        $order->calculate_totals();
        $order->save();
        
        wp_send_json_success(array(
            'message' => 'Redirecting to payment...',
            'order_id' => $order->get_id(),
            'redirect' => $order->get_checkout_payment_url(),
        ));
    }
    
    /**
     * Request withdrawal
     */
    public function wallet_withdraw() {
        $this->verify_nonce();
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please login first'));
        }
        
        if (get_option('mcs_wallet_withdrawal_enabled', 'no') !== 'yes') {
            wp_send_json_error(array('message' => 'Withdrawals are currently disabled'));
        }
        
        $user_id = get_current_user_id();
        $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
        $bank_name = isset($_POST['bank_name']) ? sanitize_text_field($_POST['bank_name']) : '';
        $account_number = isset($_POST['account_number']) ? sanitize_text_field($_POST['account_number']) : '';
        $account_name = isset($_POST['account_name']) ? sanitize_text_field($_POST['account_name']) : '';
        
        // Validate
        $min_withdrawal = floatval(get_option('mcs_wallet_min_withdrawal', 5000));
        $balance = MCS_Wallet::get_balance($user_id);
        
        if ($amount < $min_withdrawal) {
            wp_send_json_error(array('message' => sprintf('Minimum withdrawal is %s', wc_price($min_withdrawal))));
        }
        
        if ($amount > $balance) {
            wp_send_json_error(array('message' => 'Insufficient balance'));
        }
        
        if (empty($bank_name) || empty($account_number) || empty($account_name)) {
            wp_send_json_error(array('message' => 'Please fill in all bank details'));
        }
        
        // Debit the amount (pending withdrawal)
        $debit_result = MCS_Wallet::debit(
            $user_id,
            $amount,
            MCS_Wallet::CAT_WITHDRAWAL,
            'Withdrawal request (pending)',
            'withdrawal',
            0
        );
        
        if (is_wp_error($debit_result)) {
            wp_send_json_error(array('message' => $debit_result->get_error_message()));
        }
        
        // Create withdrawal request
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . 'mcs_wallet_withdrawals',
            array(
                'user_id' => $user_id,
                'amount' => $amount,
                'bank_name' => $bank_name,
                'account_number' => $account_number,
                'account_name' => $account_name,
                'status' => 'pending',
                'created_at' => current_time('mysql'),
            )
        );
        
        $withdrawal_id = $wpdb->insert_id;
        
        // Send email notification to admin
        $admin_email = get_option('admin_email');
        $user = get_userdata($user_id);
        
        $subject = sprintf('[%s] New Withdrawal Request', get_bloginfo('name'));
        $message = sprintf(
            "A new withdrawal request has been submitted.\n\n" .
            "Customer: %s (%s)\n" .
            "Amount: %s\n" .
            "Bank: %s\n" .
            "Account: %s - %s\n\n" .
            "Please review and process in the admin panel.",
            $user->display_name,
            $user->user_email,
            wc_price($amount),
            $bank_name,
            $account_number,
            $account_name
        );
        
        wp_mail($admin_email, $subject, $message);
        
        wp_send_json_success(array(
            'message' => 'Withdrawal request submitted successfully. It will be processed within 24-48 hours.',
            'withdrawal_id' => $withdrawal_id
        ));
    }
    
    // ========================================
    // ADMIN ACTIONS
    // ========================================
    
    /**
     * Admin: Update subscription status
     */
    public function admin_update_subscription() {
        $this->verify_admin_nonce();
        
        $subscription_id = isset($_POST['subscription_id']) ? absint($_POST['subscription_id']) : 0;
        $action = isset($_POST['status_action']) ? sanitize_text_field($_POST['status_action']) : '';
        
        if (!$subscription_id || !$action) {
            wp_send_json_error(array('message' => 'Invalid request'));
        }
        
        $subscription = MCS_Database::get_subscription($subscription_id);
        if (!$subscription) {
            wp_send_json_error(array('message' => 'Subscription not found'));
        }
        
        $status_map = array(
            'pause' => 'paused',
            'resume' => 'active',
            'cancel' => 'cancelled',
        );
        
        if (!isset($status_map[$action])) {
            wp_send_json_error(array('message' => 'Invalid action'));
        }
        
        $new_status = $status_map[$action];
        $result = MCS_Database::update_status($subscription_id, $new_status, 'Updated by admin');
        
        if ($result !== false) {
            wp_send_json_success(array(
                'message' => 'Subscription updated successfully',
                'status' => $new_status
            ));
        } else {
            wp_send_json_error(array('message' => 'Failed to update subscription'));
        }
    }
    
    /**
     * Admin: Wallet credit/debit action
     */
    public function admin_wallet_action() {
        $this->verify_admin_nonce();
        
        $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $action = isset($_POST['wallet_action']) ? sanitize_text_field($_POST['wallet_action']) : '';
        $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
        $note = isset($_POST['note']) ? sanitize_textarea_field($_POST['note']) : '';
        
        if (!$user_id || !$action || $amount <= 0) {
            wp_send_json_error(array('message' => 'Invalid request. Please check all fields.'));
        }
        
        if ($action === 'credit') {
            $result = MCS_Wallet::credit(
                $user_id,
                $amount,
                MCS_Wallet::CAT_ADMIN_CREDIT,
                $note ?: 'Credit by admin',
                'admin',
                get_current_user_id()
            );
            
            if (!is_wp_error($result)) {
                wp_send_json_success(array(
                    'message' => sprintf('%s credited successfully', wc_price($amount)),
                    'new_balance' => MCS_Wallet::get_balance($user_id)
                ));
            }
        } elseif ($action === 'debit') {
            $balance = MCS_Wallet::get_balance($user_id);
            
            if ($amount > $balance) {
                wp_send_json_error(array('message' => sprintf('Insufficient balance. Current balance: %s', wc_price($balance))));
            }
            
            $result = MCS_Wallet::debit(
                $user_id,
                $amount,
                MCS_Wallet::CAT_ADMIN_DEBIT,
                $note ?: 'Debit by admin',
                'admin',
                get_current_user_id()
            );
            
            if (!is_wp_error($result)) {
                wp_send_json_success(array(
                    'message' => sprintf('%s debited successfully', wc_price($amount)),
                    'new_balance' => MCS_Wallet::get_balance($user_id)
                ));
            }
        } else {
            wp_send_json_error(array('message' => 'Invalid action'));
        }
        
        if (isset($result) && is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
    }
    
    /**
     * Admin: Process withdrawal request
     */
    public function admin_process_withdrawal() {
        $this->verify_admin_nonce();
        
        $withdrawal_id = isset($_POST['withdrawal_id']) ? absint($_POST['withdrawal_id']) : 0;
        $action = isset($_POST['withdrawal_action']) ? sanitize_text_field($_POST['withdrawal_action']) : '';
        
        if (!$withdrawal_id || !in_array($action, array('approve', 'reject'))) {
            wp_send_json_error(array('message' => 'Invalid request'));
        }
        
        global $wpdb;
        $withdrawal = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mcs_wallet_withdrawals WHERE id = %d",
            $withdrawal_id
        ));
        
        if (!$withdrawal) {
            wp_send_json_error(array('message' => 'Withdrawal not found'));
        }
        
        if ($withdrawal->status !== 'pending') {
            wp_send_json_error(array('message' => 'This withdrawal has already been processed'));
        }
        
        if ($action === 'approve') {
            $wpdb->update(
                $wpdb->prefix . 'mcs_wallet_withdrawals',
                array(
                    'status' => 'approved',
                    'processed_at' => current_time('mysql'),
                    'processed_by' => get_current_user_id(),
                ),
                array('id' => $withdrawal_id)
            );
            
            do_action('mcs_wallet_withdrawal_approved', $withdrawal_id, $withdrawal);
            
            wp_send_json_success(array('message' => 'Withdrawal approved successfully'));
            
        } elseif ($action === 'reject') {
            // Refund to wallet
            MCS_Wallet::credit(
                $withdrawal->user_id,
                $withdrawal->amount,
                MCS_Wallet::CAT_REFUND,
                sprintf('Refund for rejected withdrawal #%d', $withdrawal_id),
                'withdrawal',
                $withdrawal_id
            );
            
            $wpdb->update(
                $wpdb->prefix . 'mcs_wallet_withdrawals',
                array(
                    'status' => 'rejected',
                    'processed_at' => current_time('mysql'),
                    'processed_by' => get_current_user_id(),
                ),
                array('id' => $withdrawal_id)
            );
            
            do_action('mcs_wallet_withdrawal_rejected', $withdrawal_id, $withdrawal);
            
            wp_send_json_success(array('message' => 'Withdrawal rejected and amount refunded to wallet'));
        }
    }
    
    /**
     * Admin: Recreate tables (for debugging)
     */
    public function recreate_tables() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Insufficient permissions'));
        }
        
        check_ajax_referer('mcs_admin_nonce', 'nonce');
        
        MCS_Database::force_create_tables();
        MCS_Wallet::create_tables();
        MCS_Family::create_tables();
        
        wp_send_json_success(array('message' => 'Database tables recreated successfully'));
    }
}
