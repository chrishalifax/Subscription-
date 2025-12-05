<?php
/**
 * MCS Subscription Manager - Core Subscription Logic
 * Handles subscription creation, management, and status updates
 * 
 * @version 3.0.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Subscription {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // Add email notification hooks
        add_action('mcs_subscription_created', array($this, 'send_new_subscription_email'), 10, 2);
        add_action('mcs_subscription_status_changed', array($this, 'send_status_change_email'), 10, 3);
        add_action('mcs_subscription_renewed', array($this, 'send_renewal_email'), 10, 2);
    }
    
    /**
     * Create a new subscription from order
     */
    public static function create($order, $items) {
        global $wpdb;
        
        error_log('MCS Subscription::create() called');
        error_log('MCS Subscription: Order: ' . ($order ? $order->get_id() : 'null'));
        error_log('MCS Subscription: Items count: ' . count($items));
        error_log('MCS Subscription: Items data: ' . print_r($items, true));
        
        if (!$order || empty($items)) {
            error_log('MCS Subscription: ABORT - No order or empty items');
            return false;
        }
        
        $user_id = $order->get_user_id();
        if (!$user_id) {
            error_log('MCS Subscription: ABORT - No user ID');
            return false;
        }
        
        // Get plan from first subscription item
        $plan_key = '';
        $delivery_schedule = 'bulk';
        $is_recurring = 'no';
        $discount_percent = 0;
        $family_member_id = 0;
        
        foreach ($items as $item) {
            $is_sub = false;
            if (isset($item['mcs_subscription']) && $item['mcs_subscription'] === 'yes') {
                $is_sub = true;
            } elseif (isset($item['plan'])) {
                $is_sub = true;
            }
            
            if ($is_sub) {
                $plan_key = isset($item['mcs_plan']) ? $item['mcs_plan'] : (isset($item['plan']) ? $item['plan'] : '');
                $delivery_schedule = isset($item['mcs_delivery_schedule']) ? $item['mcs_delivery_schedule'] : (isset($item['delivery_schedule']) ? $item['delivery_schedule'] : 'bulk');
                $is_recurring = isset($item['mcs_is_recurring']) ? $item['mcs_is_recurring'] : (isset($item['is_recurring']) ? $item['is_recurring'] : 'no');
                $discount_percent = isset($item['mcs_discount_percent']) ? floatval($item['mcs_discount_percent']) : (isset($item['discount_percent']) ? floatval($item['discount_percent']) : 0);
                $family_member_id = isset($item['mcs_family_member_id']) ? intval($item['mcs_family_member_id']) : (isset($item['family_member_id']) ? intval($item['family_member_id']) : 0);
                break;
            }
        }
        
        if (!$plan_key) {
            error_log('MCS Subscription: ABORT - No plan_key found in items');
            error_log('MCS Subscription: First item: ' . print_r(reset($items), true));
            return false;
        }
        
        error_log('MCS Subscription: Plan key found: ' . $plan_key);
        
        // Get plan details
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        $plan_days = isset($plans[$plan_key]) ? $plans[$plan_key]['days'] : 30;
        
        // If discount not set, get from settings
        if ($discount_percent <= 0) {
            $discount_percent = MedeCify_Subscription_Model::get_plan_discount($plan_key, 0);
        }
        
        // Calculate totals
        $subtotal = 0;
        $total = 0;
        $subscription_products = array();
        
        foreach ($items as $item) {
            $is_sub = isset($item['mcs_subscription']) && $item['mcs_subscription'] === 'yes';
            if (!$is_sub && isset($item['plan'])) {
                $is_sub = true;
            }
            
            if (!$is_sub) continue;
            
            $product_id = isset($item['product_id']) ? $item['product_id'] : 0;
            $product = wc_get_product($product_id);
            if (!$product) continue;
            
            $qty = isset($item['mcs_calculated_qty']) ? intval($item['mcs_calculated_qty']) : 
                   (isset($item['calculated_qty']) ? intval($item['calculated_qty']) : 
                   (isset($item['quantity']) ? intval($item['quantity']) : 1));
            
            $regular_price = floatval($product->get_price());
            $discounted_price = $regular_price * (1 - $discount_percent / 100);
            
            $line_subtotal = $regular_price * $qty;
            $line_total = $discounted_price * $qty;
            
            $subtotal += $line_subtotal;
            $total += $line_total;
            
            $subscription_products[] = array(
                'product_id' => $product_id,
                'product_name' => $product->get_name(),
                'quantity' => $qty,
                'regular_price' => $regular_price,
                'subscription_price' => $discounted_price,
                'line_total' => $line_total,
            );
        }
        
        $discount_amount = $subtotal - $total;
        
        error_log('MCS Subscription: Creating - User: ' . $user_id . ', Order: ' . $order->get_id() . ', Plan: ' . $plan_key);
        
        // Build insert data - using simple key=>value with no format array issues
        $insert_data = array(
            'user_id' => absint($user_id),
            'order_id' => absint($order->get_id()),
            'status' => 'active',
            'plan_key' => sanitize_text_field($plan_key),
            'plan_days' => absint($plan_days),
            'discount_percent' => floatval($discount_percent),
            'subtotal' => floatval($subtotal),
            'discount_amount' => floatval($discount_amount),
            'total' => floatval($total),
            'delivery_schedule' => sanitize_text_field($delivery_schedule),
            'auto_renew' => ($is_recurring === 'yes') ? 1 : 0,
            'start_date' => current_time('mysql'),
            'next_renewal_date' => date('Y-m-d H:i:s', strtotime('+' . $plan_days . ' days')),
            'renewal_count' => 0,
            'total_savings' => floatval($discount_amount),
            'created_at' => current_time('mysql'),
        );
        
        // Add dependent_id if set
        if ($family_member_id > 0) {
            $insert_data['dependent_id'] = absint($family_member_id);
        }
        
        error_log('MCS Subscription: Insert data prepared: ' . print_r($insert_data, true));
        
        // Use wpdb->insert WITHOUT format array - let WordPress handle it
        $result = $wpdb->insert(
            $wpdb->prefix . 'medecify_subscriptions',
            $insert_data
        );
        
        if ($result === false) {
            error_log('MCS Subscription: FAILED to insert - DB Error: ' . $wpdb->last_error);
            return false;
        }
        
        $sub_id = $wpdb->insert_id;
        
        // Insert subscription items
        foreach ($subscription_products as $prod) {
            $wpdb->insert(
                $wpdb->prefix . 'medecify_subscription_items',
                array(
                    'subscription_id' => $sub_id,
                    'product_id' => $prod['product_id'],
                    'product_name' => $prod['product_name'],
                    'quantity' => $prod['quantity'],
                    'regular_price' => $prod['regular_price'],
                    'subscription_price' => $prod['subscription_price'],
                    'line_total' => $prod['line_total'],
                ),
                array('%d', '%d', '%s', '%d', '%f', '%f', '%f')
            );
        }
        
        // Log subscription creation
        $wpdb->insert(
            $wpdb->prefix . 'medecify_subscription_logs',
            array(
                'subscription_id' => $sub_id,
                'order_id' => $order->get_id(),
                'action' => 'created',
                'status' => 'completed',
                'amount' => $total,
                'notes' => sprintf('Subscription created from Order #%d', $order->get_id()),
                'created_at' => current_time('mysql'),
            )
        );
        
        // Fire action hook for new subscription
        do_action('mcs_subscription_created', $sub_id, $order);
        
        error_log('MCS Subscription: Created subscription #' . $sub_id . ' for order #' . $order->get_id());
        
        return $sub_id;
    }
    
    /**
     * Get subscription by ID
     */
    public static function get($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}medecify_subscriptions WHERE id = %d",
            $id
        ));
    }
    
    /**
     * Get subscription items
     */
    public static function get_items($subscription_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}medecify_subscription_items WHERE subscription_id = %d",
            $subscription_id
        ));
    }
    
    /**
     * Update subscription status
     */
    public static function update_status($id, $status, $note = '') {
        global $wpdb;
        
        $old_sub = self::get($id);
        $old_status = $old_sub ? $old_sub->status : '';
        
        $data = array('status' => $status);
        
        switch ($status) {
            case 'paused':
                $data['paused_date'] = current_time('mysql');
                break;
            case 'cancelled':
                $data['cancelled_date'] = current_time('mysql');
                break;
            case 'active':
                if ($old_status === 'paused') {
                    $data['resumed_date'] = current_time('mysql');
                }
                break;
        }
        
        $result = $wpdb->update(
            $wpdb->prefix . 'medecify_subscriptions',
            $data,
            array('id' => $id)
        );
        
        if ($result !== false) {
            // Log status change
            $wpdb->insert(
                $wpdb->prefix . 'medecify_subscription_logs',
                array(
                    'subscription_id' => $id,
                    'action' => 'status_changed',
                    'status' => $status,
                    'notes' => $note ?: sprintf('Status changed from %s to %s', $old_status, $status),
                    'created_at' => current_time('mysql'),
                )
            );
            
            do_action('mcs_subscription_status_changed', $id, $status, $old_status);
        }
        
        return $result;
    }
    
    /**
     * Renew subscription
     */
    public static function renew($id) {
        global $wpdb;
        
        $sub = self::get($id);
        if (!$sub || $sub->status !== 'active' || $sub->auto_renew != 1) {
            return false;
        }
        
        // Calculate new renewal date
        $new_renewal = date('Y-m-d H:i:s', strtotime('+' . $sub->plan_days . ' days'));
        
        $wpdb->update(
            $wpdb->prefix . 'medecify_subscriptions',
            array(
                'next_renewal_date' => $new_renewal,
                'renewal_count' => $sub->renewal_count + 1,
                'total_savings' => $sub->total_savings + $sub->discount_amount,
            ),
            array('id' => $id)
        );
        
        // Log renewal
        $wpdb->insert(
            $wpdb->prefix . 'medecify_subscription_logs',
            array(
                'subscription_id' => $id,
                'action' => 'renewed',
                'status' => 'completed',
                'amount' => $sub->total,
                'notes' => sprintf('Subscription renewed. Next renewal: %s', $new_renewal),
                'created_at' => current_time('mysql'),
            )
        );
        
        do_action('mcs_subscription_renewed', $id, $sub);
        
        return true;
    }
    
    /**
     * Get user's subscriptions
     */
    public static function get_user_subscriptions($user_id, $status = '') {
        global $wpdb;
        
        $sql = "SELECT * FROM {$wpdb->prefix}medecify_subscriptions WHERE user_id = %d";
        $params = array($user_id);
        
        if ($status) {
            $sql .= " AND status = %s";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY created_at DESC";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get all subscriptions (admin)
     */
    public static function get_all($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'status' => '',
            'user_id' => 0,
            'limit' => 50,
            'offset' => 0,
            'orderby' => 'created_at',
            'order' => 'DESC',
            'search' => '',
        );
        $args = wp_parse_args($args, $defaults);
        
        $where = array('1=1');
        $params = array();
        
        if ($args['status']) {
            $where[] = 's.status = %s';
            $params[] = $args['status'];
        }
        
        if ($args['user_id']) {
            $where[] = 's.user_id = %d';
            $params[] = $args['user_id'];
        }
        
        if ($args['search']) {
            $where[] = '(u.user_email LIKE %s OR u.display_name LIKE %s OR s.id = %d)';
            $search = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = intval($args['search']);
        }
        
        $orderby = in_array($args['orderby'], array('created_at', 'total', 'status', 'next_renewal_date')) ? $args['orderby'] : 'created_at';
        $order = $args['order'] === 'ASC' ? 'ASC' : 'DESC';
        
        $params[] = intval($args['limit']);
        $params[] = intval($args['offset']);
        
        $sql = "SELECT s.*, u.display_name, u.user_email 
                FROM {$wpdb->prefix}medecify_subscriptions s
                LEFT JOIN {$wpdb->users} u ON s.user_id = u.ID
                WHERE " . implode(' AND ', $where) . "
                ORDER BY s.{$orderby} {$order}
                LIMIT %d OFFSET %d";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get subscription count
     */
    public static function get_count($status = '') {
        global $wpdb;
        
        if ($status) {
            return $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}medecify_subscriptions WHERE status = %s",
                $status
            ));
        }
        
        return $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}medecify_subscriptions");
    }
    
    /**
     * Get subscription logs
     */
    public static function get_logs($subscription_id, $limit = 20) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}medecify_subscription_logs 
             WHERE subscription_id = %d 
             ORDER BY created_at DESC 
             LIMIT %d",
            $subscription_id,
            $limit
        ));
    }
    
    /**
     * Get status badge HTML
     */
    public static function get_status_badge($status) {
        $colors = array(
            'active' => '#28a745',
            'paused' => '#ffc107', 
            'cancelled' => '#dc3545',
            'expired' => '#6c757d',
            'pending' => '#17a2b8',
        );
        
        $labels = array(
            'active' => 'Active',
            'paused' => 'Paused',
            'cancelled' => 'Cancelled',
            'expired' => 'Expired',
            'pending' => 'Pending',
        );
        
        $color = isset($colors[$status]) ? $colors[$status] : '#6c757d';
        $label = isset($labels[$status]) ? $labels[$status] : ucfirst($status);
        
        return sprintf(
            '<span style="background:%s;color:#fff;padding:4px 12px;border-radius:12px;font-size:11px;font-weight:600;display:inline-block;">%s</span>',
            esc_attr($color),
            esc_html($label)
        );
    }
    
    /**
     * Get plan label
     */
    public static function get_plan_label($key) {
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        return isset($plans[$key]) ? $plans[$key]['label'] : $key;
    }
    
    /**
     * Send new subscription email
     */
    public function send_new_subscription_email($sub_id, $order) {
        $sub = self::get($sub_id);
        if (!$sub) return;
        
        $user = get_userdata($sub->user_id);
        if (!$user) return;
        
        $plan_label = self::get_plan_label($sub->plan_key);
        
        $subject = sprintf('🔁 Your %s Subscription is Active! - Order #%d', $plan_label, $order->get_id());
        
        $html = $this->get_email_header('Subscription Activated');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Great news! Your subscription has been activated successfully.</p>';
        
        $html .= '<div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Subscription ID:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">#' . $sub_id . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Plan:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">' . esc_html($plan_label) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Type:</td><td style="padding: 8px 0; text-align: right;">' . ($sub->auto_renew ? '🔄 Auto-Renewal' : '📦 One-Time') . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Amount:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #4caf50;">' . wc_price($sub->total) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Next Renewal:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #ff9800;">' . date_i18n('F j, Y', strtotime($sub->next_renewal_date)) . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        if ($sub->discount_amount > 0) {
            $html .= '<p style="color: #4caf50; font-weight: bold;">💰 You saved ' . wc_price($sub->discount_amount) . ' with this subscription!</p>';
        }
        
        $html .= '<p>You can manage your subscription from your account dashboard.</p>';
        $html .= '<p><a href="' . esc_url(wc_get_endpoint_url('mcs-subscriptions', '', wc_get_page_permalink('myaccount'))) . '" style="display: inline-block; background: #00796b; color: #fff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">Manage Subscription</a></p>';
        
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
        
        // Admin notification
        $admin_subject = sprintf('New Subscription #%d - %s (%s)', $sub_id, $user->display_name, $plan_label);
        $admin_html = $this->get_email_header('New Subscription');
        $admin_html .= '<p>A new subscription has been created.</p>';
        $admin_html .= '<p><strong>Customer:</strong> ' . esc_html($user->display_name) . ' (' . esc_html($user->user_email) . ')</p>';
        $admin_html .= '<p><strong>Subscription ID:</strong> #' . $sub_id . '</p>';
        $admin_html .= '<p><strong>Plan:</strong> ' . esc_html($plan_label) . '</p>';
        $admin_html .= '<p><strong>Amount:</strong> ' . wc_price($sub->total) . '</p>';
        $admin_html .= '<p><a href="' . esc_url(admin_url('admin.php?page=mcs-subscriptions')) . '" style="display: inline-block; background: #00796b; color: #fff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">View Subscriptions</a></p>';
        $admin_html .= $this->get_email_footer();
        
        $this->send_email(get_option('admin_email'), $admin_subject, $admin_html);
    }
    
    /**
     * Send status change email
     */
    public function send_status_change_email($sub_id, $new_status, $old_status) {
        $sub = self::get($sub_id);
        if (!$sub) return;
        
        $user = get_userdata($sub->user_id);
        if (!$user) return;
        
        $status_labels = array(
            'active' => 'Activated',
            'paused' => 'Paused',
            'cancelled' => 'Cancelled',
            'expired' => 'Expired',
        );
        
        $status_label = isset($status_labels[$new_status]) ? $status_labels[$new_status] : ucfirst($new_status);
        
        $subject = sprintf('🔁 Subscription #%d %s', $sub_id, $status_label);
        
        $html = $this->get_email_header('Subscription ' . $status_label);
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Your subscription status has been updated.</p>';
        
        $html .= '<div style="background: #f5f5f5; padding: 20px; border-radius: 8px; margin: 20px 0; text-align: center;">';
        $html .= '<div style="font-size: 48px; margin-bottom: 10px;">' . ($new_status === 'active' ? '✅' : ($new_status === 'paused' ? '⏸️' : '❌')) . '</div>';
        $html .= '<div style="font-size: 18px; font-weight: bold;">' . self::get_status_badge($new_status) . '</div>';
        $html .= '</div>';
        
        $html .= '<p>Subscription #' . $sub_id . ' is now <strong>' . esc_html(strtolower($status_label)) . '</strong>.</p>';
        
        if ($new_status === 'paused') {
            $html .= '<p>Your subscription is temporarily paused. You can resume it anytime from your dashboard.</p>';
        } elseif ($new_status === 'cancelled') {
            $html .= '<p>Your subscription has been cancelled. We hope to see you again soon!</p>';
        }
        
        $html .= '<p><a href="' . esc_url(wc_get_endpoint_url('mcs-subscriptions', '', wc_get_page_permalink('myaccount'))) . '" style="display: inline-block; background: #00796b; color: #fff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">View Subscription</a></p>';
        
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send renewal email
     */
    public function send_renewal_email($sub_id, $sub) {
        $user = get_userdata($sub->user_id);
        if (!$user) return;
        
        $plan_label = self::get_plan_label($sub->plan_key);
        
        $subject = sprintf('🔄 Subscription #%d Renewed Successfully', $sub_id);
        
        $html = $this->get_email_header('Subscription Renewed');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Your subscription has been renewed successfully!</p>';
        
        $html .= '<div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Subscription:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">#' . $sub_id . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Plan:</td><td style="padding: 8px 0; text-align: right;">' . esc_html($plan_label) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Amount:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">' . wc_price($sub->total) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Renewal #:</td><td style="padding: 8px 0; text-align: right;">' . ($sub->renewal_count + 1) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Next Renewal:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #ff9800;">' . date_i18n('F j, Y', strtotime('+' . $sub->plan_days . ' days')) . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Get email header
     */
    private function get_email_header($title) {
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">';
        $html .= '<div style="background: linear-gradient(135deg, #00796b, #26a69a); color: #fff; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">';
        $html .= '<h1 style="margin: 0; font-size: 24px;">🔁 ' . esc_html($title) . '</h1>';
        $html .= '</div>';
        $html .= '<div style="background: #fff; padding: 30px; border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 10px 10px;">';
        return $html;
    }
    
    /**
     * Get email footer
     */
    private function get_email_footer() {
        $html = '</div>';
        $html .= '<div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">';
        $html .= '<p>&copy; ' . date('Y') . ' ' . esc_html(get_bloginfo('name')) . '</p>';
        $html .= '</div></body></html>';
        return $html;
    }
    
    /**
     * Send email
     */
    private function send_email($to, $subject, $html) {
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        );
        wp_mail($to, $subject, $html, $headers);
    }
}
