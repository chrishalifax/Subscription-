<?php
/**
 * MCS Cron Handler - Scheduled Tasks & Auto-Renewals
 * Configurable reminder emails and automatic subscription renewals
 * 
 * @version 3.1.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Cron {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // Register cron schedules
        add_filter('cron_schedules', array($this, 'add_cron_schedules'));
        
        // Register cron hooks
        add_action('mcs_daily_subscription_check', array($this, 'daily_subscription_check'));
        add_action('mcs_hourly_renewal_check', array($this, 'hourly_renewal_check'));
        add_action('mcs_send_renewal_reminders', array($this, 'send_renewal_reminders'));
        
        // Schedule events on init
        add_action('init', array($this, 'schedule_events'));
    }
    
    /**
     * Add custom cron schedules
     */
    public function add_cron_schedules($schedules) {
        $schedules['every_six_hours'] = array(
            'interval' => 6 * HOUR_IN_SECONDS,
            'display' => 'Every 6 Hours'
        );
        return $schedules;
    }
    
    /**
     * Schedule cron events
     */
    public function schedule_events() {
        // Daily check for expired subscriptions
        if (!wp_next_scheduled('mcs_daily_subscription_check')) {
            wp_schedule_event(time(), 'daily', 'mcs_daily_subscription_check');
        }
        
        // Hourly check for renewals due
        if (!wp_next_scheduled('mcs_hourly_renewal_check')) {
            wp_schedule_event(time(), 'hourly', 'mcs_hourly_renewal_check');
        }
        
        // Every 6 hours send renewal reminders
        if (!wp_next_scheduled('mcs_send_renewal_reminders')) {
            wp_schedule_event(time(), 'every_six_hours', 'mcs_send_renewal_reminders');
        }
    }
    
    /**
     * Unschedule all events (called on deactivation)
     */
    public static function unschedule_events() {
        wp_clear_scheduled_hook('mcs_daily_subscription_check');
        wp_clear_scheduled_hook('mcs_hourly_renewal_check');
        wp_clear_scheduled_hook('mcs_send_renewal_reminders');
    }
    
    /**
     * Daily subscription check
     * - Mark expired subscriptions
     * - Clean old logs
     */
    public function daily_subscription_check() {
        global $wpdb;
        
        error_log('MCS Cron: Running daily subscription check');
        
        // Mark expired non-recurring subscriptions
        $wpdb->query("
            UPDATE {$wpdb->prefix}medecify_subscriptions 
            SET status = 'expired'
            WHERE status = 'active' 
            AND auto_renew = 0 
            AND next_renewal_date < NOW()
        ");
        
        // Clean logs older than 1 year
        $wpdb->query("
            DELETE FROM {$wpdb->prefix}medecify_subscription_logs 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)
        ");
        
        do_action('mcs_daily_check_completed');
    }
    
    /**
     * Hourly renewal check
     * Process auto-renewals that are due
     */
    public function hourly_renewal_check() {
        global $wpdb;
        
        error_log('MCS Cron: Running hourly renewal check');
        
        // Get subscriptions due for renewal (auto-renew enabled, active, past due date)
        $due_subscriptions = $wpdb->get_results("
            SELECT * FROM {$wpdb->prefix}medecify_subscriptions 
            WHERE status = 'active' 
            AND auto_renew = 1 
            AND next_renewal_date <= NOW()
            ORDER BY next_renewal_date ASC
            LIMIT 50
        ");
        
        if (empty($due_subscriptions)) {
            error_log('MCS Cron: No subscriptions due for renewal');
            return;
        }
        
        error_log('MCS Cron: Found ' . count($due_subscriptions) . ' subscriptions due for renewal');
        
        foreach ($due_subscriptions as $sub) {
            $this->process_single_renewal($sub);
        }
    }
    
    /**
     * Process a single subscription renewal
     */
    private function process_single_renewal($sub) {
        global $wpdb;
        
        $user_id = $sub->user_id;
        $renewal_amount = floatval($sub->total);
        
        error_log("MCS Cron: Processing renewal for subscription #{$sub->id}, user #{$user_id}, amount: {$renewal_amount}");
        
        // Check wallet balance
        $wallet_balance = MCS_Wallet::get_balance($user_id);
        
        if ($wallet_balance < $renewal_amount) {
            // Insufficient balance - notify user and pause subscription
            error_log("MCS Cron: Insufficient balance for subscription #{$sub->id}. Balance: {$wallet_balance}, Required: {$renewal_amount}");
            
            $this->send_insufficient_balance_notification($sub, $wallet_balance, $renewal_amount);
            
            // Add grace period before pausing (3 days)
            $grace_date = date('Y-m-d H:i:s', strtotime('+3 days'));
            
            // Log the failed renewal attempt
            MCS_Database::add_log(
                $sub->id,
                'renewal_failed',
                sprintf('Insufficient wallet balance. Required: %s, Available: %s. Grace period until: %s', 
                    wc_price($renewal_amount), 
                    wc_price($wallet_balance),
                    date_i18n('M j, Y', strtotime($grace_date))
                )
            );
            
            // Update next renewal date to grace period end
            $wpdb->update(
                $wpdb->prefix . 'medecify_subscriptions',
                array('next_renewal_date' => $grace_date),
                array('id' => $sub->id)
            );
            
            return false;
        }
        
        // Create renewal order
        $order_id = $this->create_renewal_order($sub);
        
        if (!$order_id) {
            error_log("MCS Cron: Failed to create renewal order for subscription #{$sub->id}");
            return false;
        }
        
        // Debit wallet
        $debit_result = MCS_Wallet::debit(
            $user_id,
            $renewal_amount,
            MCS_Wallet::CAT_SUBSCRIPTION,
            sprintf('Subscription #%d renewal - Order #%d', $sub->id, $order_id),
            'order',
            $order_id
        );
        
        if (is_wp_error($debit_result)) {
            error_log("MCS Cron: Failed to debit wallet for subscription #{$sub->id}: " . $debit_result->get_error_message());
            
            // Cancel the order
            $order = wc_get_order($order_id);
            if ($order) {
                $order->update_status('failed', 'Wallet debit failed');
            }
            
            return false;
        }
        
        // Update order status to processing
        $order = wc_get_order($order_id);
        if ($order) {
            $order->update_status('processing', 'Auto-renewal payment via wallet');
            $order->add_order_note(sprintf(
                '💳 Wallet payment of %s processed for subscription renewal #%d',
                wc_price($renewal_amount),
                $sub->id
            ));
        }
        
        // Calculate new renewal date
        $new_renewal_date = date('Y-m-d H:i:s', strtotime('+' . $sub->plan_days . ' days'));
        
        // Update subscription
        $wpdb->update(
            $wpdb->prefix . 'medecify_subscriptions',
            array(
                'next_renewal_date' => $new_renewal_date,
                'renewal_count' => $sub->renewal_count + 1,
                'total_savings' => $sub->total_savings + $sub->discount_amount,
            ),
            array('id' => $sub->id)
        );
        
        // Log the renewal
        MCS_Database::add_log(
            $sub->id,
            'renewed',
            sprintf('Subscription renewed. Order #%d created. Next renewal: %s', $order_id, date_i18n('M j, Y', strtotime($new_renewal_date))),
            $order_id,
            $renewal_amount
        );
        
        // Award cashback
        if (get_option('mcs_wallet_cashback', 'yes') === 'yes') {
            $cashback_percent = floatval(get_option('mcs_wallet_cashback_percent', 2));
            $cashback = $renewal_amount * ($cashback_percent / 100);
            
            if ($cashback > 0) {
                MCS_Wallet::credit(
                    $user_id,
                    $cashback,
                    MCS_Wallet::CAT_CASHBACK,
                    sprintf('Subscription renewal cashback (%s%%)', $cashback_percent),
                    'subscription',
                    $sub->id
                );
            }
        }
        
        // Send renewal confirmation email
        do_action('mcs_subscription_renewed', $sub->id, $sub);
        
        error_log("MCS Cron: Successfully renewed subscription #{$sub->id}");
        
        return true;
    }
    
    /**
     * Create renewal order
     */
    private function create_renewal_order($sub) {
        $user = get_userdata($sub->user_id);
        if (!$user) return false;
        
        // Get subscription items
        $items = MCS_Database::get_subscription_items($sub->id);
        if (empty($items)) return false;
        
        // Create order
        $order = wc_create_order(array(
            'customer_id' => $sub->user_id,
            'status' => 'pending',
        ));
        
        if (is_wp_error($order)) {
            return false;
        }
        
        // Add items to order
        foreach ($items as $item) {
            $product = wc_get_product($item->product_id);
            if (!$product) continue;
            
            $order_item_id = $order->add_product($product, $item->quantity, array(
                'subtotal' => $item->regular_price * $item->quantity,
                'total' => $item->line_total,
            ));
            
            // Add subscription meta to order item
            wc_add_order_item_meta($order_item_id, '_mcs_subscription', 'yes');
            wc_add_order_item_meta($order_item_id, '_mcs_plan', $sub->plan_key);
            wc_add_order_item_meta($order_item_id, '_mcs_is_renewal', 'yes');
        }
        
        // Set billing address from user meta
        $order->set_billing_first_name(get_user_meta($sub->user_id, 'billing_first_name', true) ?: $user->first_name);
        $order->set_billing_last_name(get_user_meta($sub->user_id, 'billing_last_name', true) ?: $user->last_name);
        $order->set_billing_email($user->user_email);
        $order->set_billing_phone(get_user_meta($sub->user_id, 'billing_phone', true));
        $order->set_billing_address_1(get_user_meta($sub->user_id, 'billing_address_1', true));
        $order->set_billing_city(get_user_meta($sub->user_id, 'billing_city', true));
        $order->set_billing_state(get_user_meta($sub->user_id, 'billing_state', true));
        $order->set_billing_country(get_user_meta($sub->user_id, 'billing_country', true) ?: 'NG');
        
        // Copy to shipping
        $order->set_shipping_first_name($order->get_billing_first_name());
        $order->set_shipping_last_name($order->get_billing_last_name());
        $order->set_shipping_address_1($order->get_billing_address_1());
        $order->set_shipping_city($order->get_billing_city());
        $order->set_shipping_state($order->get_billing_state());
        $order->set_shipping_country($order->get_billing_country());
        
        // Add order meta
        $order->update_meta_data('_mcs_subscription_id', $sub->id);
        $order->update_meta_data('_mcs_is_renewal', 'yes');
        $order->update_meta_data('_mcs_has_subscription', 'yes');
        $order->update_meta_data('_mcs_plan', $sub->plan_key);
        $order->update_meta_data('_mcs_wallet_payment', 'yes');
        $order->update_meta_data('_mcs_wallet_amount_used', $sub->total);
        
        // Calculate totals
        $order->calculate_totals();
        
        // Add order note
        $order->add_order_note(sprintf(
            '🔄 Auto-renewal order for Subscription #%d (%s plan)',
            $sub->id,
            MCS_Subscription::get_plan_label($sub->plan_key)
        ));
        
        $order->save();
        
        return $order->get_id();
    }
    
    /**
     * Send renewal reminder emails
     * Configurable reminder days from admin settings
     */
    public function send_renewal_reminders() {
        global $wpdb;
        
        error_log('MCS Cron: Running renewal reminders');
        
        // Get reminder days from settings (defaults: 14, 7, 3)
        $reminder_days = $this->get_reminder_days();
        
        foreach ($reminder_days as $days) {
            $this->send_reminders_for_days($days);
        }
    }
    
    /**
     * Get configured reminder days
     */
    private function get_reminder_days() {
        $days_string = get_option('mcs_renewal_reminder_days', '14,7,3');
        $days = array_map('intval', array_filter(explode(',', $days_string)));
        
        if (empty($days)) {
            $days = array(14, 7, 3);
        }
        
        return $days;
    }
    
    /**
     * Send reminders for specific days ahead
     */
    private function send_reminders_for_days($days) {
        global $wpdb;
        
        // Get subscriptions renewing in X days
        $subscriptions = MCS_Database::get_expiring_subscriptions($days);
        
        if (empty($subscriptions)) {
            return;
        }
        
        error_log("MCS Cron: Sending {$days}-day reminders for " . count($subscriptions) . " subscriptions");
        
        foreach ($subscriptions as $sub) {
            // Check if reminder already sent for this period
            $reminder_key = '_mcs_reminder_' . $days . 'd_' . date('Y-m', strtotime($sub->next_renewal_date));
            
            $already_sent = $wpdb->get_var($wpdb->prepare("
                SELECT COUNT(*) FROM {$wpdb->prefix}medecify_subscription_logs 
                WHERE subscription_id = %d 
                AND action = %s 
                AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ", $sub->id, 'reminder_' . $days . 'd'));
            
            if ($already_sent > 0) {
                continue;
            }
            
            $this->send_upcoming_renewal_reminder($sub, $days);
            
            // Log that reminder was sent
            MCS_Database::add_log(
                $sub->id,
                'reminder_' . $days . 'd',
                sprintf('%d-day renewal reminder sent', $days)
            );
        }
    }
    
    /**
     * Send upcoming renewal reminder email
     */
    private function send_upcoming_renewal_reminder($sub, $days_until) {
        $user = get_userdata($sub->user_id);
        if (!$user) return;
        
        $wallet_balance = MCS_Wallet::get_balance($sub->user_id);
        $renewal_amount = floatval($sub->total);
        $has_sufficient_balance = $wallet_balance >= $renewal_amount;
        
        $plan_label = MCS_Subscription::get_plan_label($sub->plan_key);
        $renewal_date = date_i18n('F j, Y', strtotime($sub->next_renewal_date));
        
        $subject = sprintf('⏰ Your %s Subscription Renews in %d Days', $plan_label, $days_until);
        
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">';
        
        $html .= '<div style="background: linear-gradient(135deg, #00796b, #26a69a); color: #fff; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">';
        $html .= '<h1 style="margin: 0; font-size: 24px;">⏰ Renewal Reminder</h1>';
        $html .= '</div>';
        
        $html .= '<div style="background: #fff; padding: 30px; border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 10px 10px;">';
        
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>This is a friendly reminder that your subscription will renew in <strong>' . $days_until . ' days</strong>.</p>';
        
        // Subscription details
        $html .= '<div style="background: #f5f5f5; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Subscription:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">#' . $sub->id . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Plan:</td><td style="padding: 8px 0; text-align: right;">' . esc_html($plan_label) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Renewal Amount:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">' . wc_price($renewal_amount) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Renewal Date:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #ff9800;">' . $renewal_date . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        // Wallet balance section
        if ($sub->auto_renew) {
            $html .= '<div style="background: ' . ($has_sufficient_balance ? '#e8f5e9' : '#ffebee') . '; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid ' . ($has_sufficient_balance ? '#4caf50' : '#f44336') . ';">';
            $html .= '<h3 style="margin: 0 0 10px; font-size: 16px;">💰 Wallet Balance</h3>';
            $html .= '<p style="margin: 0; font-size: 24px; font-weight: bold;">' . wc_price($wallet_balance) . '</p>';
            
            if ($has_sufficient_balance) {
                $html .= '<p style="margin: 10px 0 0; color: #4caf50;">✅ You have sufficient balance for auto-renewal.</p>';
            } else {
                $html .= '<p style="margin: 10px 0 0; color: #f44336;">⚠️ Insufficient balance! Please add ' . wc_price($renewal_amount - $wallet_balance) . ' before ' . $renewal_date . ' to avoid service interruption.</p>';
                $html .= '<p style="margin: 15px 0 0;"><a href="' . esc_url(wc_get_endpoint_url('mcs-wallet', '', wc_get_page_permalink('myaccount'))) . '" style="display: inline-block; background: #00796b; color: #fff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">Add Funds Now →</a></p>';
            }
            $html .= '</div>';
        }
        
        $html .= '<p>You can manage your subscription from your account dashboard.</p>';
        $html .= '<p><a href="' . esc_url(wc_get_endpoint_url('mcs-subscriptions', '', wc_get_page_permalink('myaccount'))) . '" style="display: inline-block; background: #00796b; color: #fff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">Manage Subscription</a></p>';
        
        $html .= '</div>';
        
        $html .= '<div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">';
        $html .= '<p>&copy; ' . date('Y') . ' ' . esc_html(get_bloginfo('name')) . '</p>';
        $html .= '</div></body></html>';
        
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        );
        
        wp_mail($user->user_email, $subject, $html, $headers);
    }
    
    /**
     * Send insufficient balance notification
     */
    private function send_insufficient_balance_notification($sub, $current_balance, $required_amount) {
        $user = get_userdata($sub->user_id);
        if (!$user) return;
        
        $shortfall = $required_amount - $current_balance;
        $plan_label = MCS_Subscription::get_plan_label($sub->plan_key);
        
        $subject = '⚠️ Action Required: Insufficient Wallet Balance for Subscription Renewal';
        
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">';
        
        $html .= '<div style="background: linear-gradient(135deg, #f44336, #e53935); color: #fff; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">';
        $html .= '<h1 style="margin: 0; font-size: 24px;">⚠️ Action Required</h1>';
        $html .= '</div>';
        
        $html .= '<div style="background: #fff; padding: 30px; border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 10px 10px;">';
        
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>We tried to renew your <strong>' . esc_html($plan_label) . '</strong> subscription but your wallet balance is insufficient.</p>';
        
        $html .= '<div style="background: #ffebee; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #f44336;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0;">Renewal Amount:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">' . wc_price($required_amount) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0;">Current Balance:</td><td style="padding: 8px 0; text-align: right;">' . wc_price($current_balance) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #f44336; font-weight: bold;">Amount Needed:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #f44336;">' . wc_price($shortfall) . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $html .= '<p><strong>You have 3 days</strong> to add funds before your subscription is paused.</p>';
        
        $html .= '<p style="text-align: center; margin: 25px 0;"><a href="' . esc_url(wc_get_endpoint_url('mcs-wallet', '', wc_get_page_permalink('myaccount'))) . '" style="display: inline-block; background: #f44336; color: #fff; padding: 14px 28px; border-radius: 8px; text-decoration: none; font-weight: bold;">Add Funds Now →</a></p>';
        
        $html .= '</div>';
        
        $html .= '<div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">';
        $html .= '<p>&copy; ' . date('Y') . ' ' . esc_html(get_bloginfo('name')) . '</p>';
        $html .= '</div></body></html>';
        
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        );
        
        wp_mail($user->user_email, $subject, $html, $headers);
    }
    
    /**
     * Manual trigger for testing (admin only)
     */
    public static function manual_trigger($task) {
        if (!current_user_can('manage_options')) {
            return false;
        }
        
        $instance = self::instance();
        
        switch ($task) {
            case 'daily':
                $instance->daily_subscription_check();
                break;
            case 'hourly':
                $instance->hourly_renewal_check();
                break;
            case 'reminders':
                $instance->send_renewal_reminders();
                break;
            default:
                return false;
        }
        
        return true;
    }
}
