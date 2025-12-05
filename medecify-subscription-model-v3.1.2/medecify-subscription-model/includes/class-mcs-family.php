<?php
/**
 * MedeCify Family & Dependents System
 * Complete family management with address fields and email notifications
 * 
 * @version 3.1.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Family {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // AJAX handlers are now in MCS_Ajax class
        
        // Checkout integration - "Order for" selection
        add_action('woocommerce_before_order_notes', array($this, 'display_order_for_field'));
        add_action('woocommerce_checkout_order_processed', array($this, 'save_order_for_meta'), 10, 3);
        
        // Display in order details
        add_action('woocommerce_order_details_after_order_table', array($this, 'display_order_for_details'));
        add_action('woocommerce_admin_order_data_after_billing_address', array($this, 'admin_display_order_for'));
        
        // Email integration
        add_action('woocommerce_email_order_meta', array($this, 'email_display_order_for'), 10, 3);
        
        // Send notification to family member when order is placed for them
        add_action('woocommerce_order_status_processing', array($this, 'notify_family_member'), 20);
        add_action('woocommerce_order_status_completed', array($this, 'notify_family_member'), 20);
    }
    
    /**
     * Create database table
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        
        $table_name = $wpdb->prefix . 'mcs_dependents';
        
        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            name varchar(255) NOT NULL,
            relationship varchar(100) DEFAULT '',
            date_of_birth date DEFAULT NULL,
            age int(11) DEFAULT NULL,
            gender varchar(20) DEFAULT '',
            phone varchar(50) DEFAULT '',
            email varchar(255) DEFAULT '',
            address text,
            city varchar(100) DEFAULT '',
            state varchar(100) DEFAULT '',
            postal_code varchar(20) DEFAULT '',
            country varchar(100) DEFAULT 'Nigeria',
            medical_conditions text,
            allergies text,
            current_medications text,
            blood_type varchar(10) DEFAULT '',
            emergency_contact varchar(255) DEFAULT '',
            notes text,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY status (status)
        ) $charset;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        return true;
    }
    
    /**
     * Add a new family member
     */
    public static function add($user_id, $data) {
        global $wpdb;
        
        // Ensure table exists
        self::create_tables();
        
        $name = isset($data['name']) ? sanitize_text_field($data['name']) : '';
        if (empty($name)) {
            return new WP_Error('name_required', 'Name is required');
        }
        
        $insert_data = array(
            'user_id' => absint($user_id),
            'name' => $name,
            'relationship' => sanitize_text_field($data['relationship'] ?? ''),
            'age' => isset($data['age']) && $data['age'] !== '' ? absint($data['age']) : null,
            'gender' => sanitize_text_field($data['gender'] ?? ''),
            'phone' => sanitize_text_field($data['phone'] ?? ''),
            'email' => sanitize_email($data['email'] ?? ''),
            'address' => sanitize_textarea_field($data['address'] ?? ''),
            'city' => sanitize_text_field($data['city'] ?? ''),
            'state' => sanitize_text_field($data['state'] ?? ''),
            'postal_code' => sanitize_text_field($data['postal_code'] ?? ''),
            'country' => sanitize_text_field($data['country'] ?? 'Nigeria'),
            'medical_conditions' => sanitize_textarea_field($data['medical_conditions'] ?? ''),
            'allergies' => sanitize_textarea_field($data['allergies'] ?? ''),
            'current_medications' => sanitize_textarea_field($data['current_medications'] ?? ''),
            'blood_type' => sanitize_text_field($data['blood_type'] ?? ''),
            'emergency_contact' => sanitize_text_field($data['emergency_contact'] ?? ''),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
            'status' => 'active',
            'created_at' => current_time('mysql'),
        );
        
        // Handle date_of_birth
        if (!empty($data['date_of_birth'])) {
            $insert_data['date_of_birth'] = sanitize_text_field($data['date_of_birth']);
        }
        
        $format = array('%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s');
        
        $result = $wpdb->insert($wpdb->prefix . 'mcs_dependents', $insert_data, $format);
        
        if ($result === false) {
            error_log('MCS Family: Failed to add member - ' . $wpdb->last_error);
            error_log('MCS Family: Insert data - ' . print_r($insert_data, true));
            return new WP_Error('insert_failed', 'Failed to add family member. Database error.');
        }
        
        $member_id = $wpdb->insert_id;
        
        do_action('mcs_family_member_added', $member_id, $insert_data);
        
        return $member_id;
    }
    
    /**
     * Get all family members for a user
     */
    public static function get_all($user_id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'mcs_dependents';
        
        // Check if table exists
        if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") !== $table_name) {
            self::create_tables();
            return array();
        }
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name 
             WHERE user_id = %d AND status = 'active' 
             ORDER BY name ASC",
            $user_id
        ));
    }
    
    /**
     * Get single family member
     */
    public static function get($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mcs_dependents WHERE id = %d",
            $id
        ));
    }
    
    /**
     * Update family member
     */
    public static function update($id, $data) {
        global $wpdb;
        
        $name = isset($data['name']) ? sanitize_text_field($data['name']) : '';
        if (empty($name)) {
            return new WP_Error('name_required', 'Name is required');
        }
        
        $update_data = array(
            'name' => $name,
            'relationship' => sanitize_text_field($data['relationship'] ?? ''),
            'age' => isset($data['age']) && $data['age'] !== '' ? absint($data['age']) : null,
            'gender' => sanitize_text_field($data['gender'] ?? ''),
            'phone' => sanitize_text_field($data['phone'] ?? ''),
            'email' => sanitize_email($data['email'] ?? ''),
            'address' => sanitize_textarea_field($data['address'] ?? ''),
            'city' => sanitize_text_field($data['city'] ?? ''),
            'state' => sanitize_text_field($data['state'] ?? ''),
            'postal_code' => sanitize_text_field($data['postal_code'] ?? ''),
            'country' => sanitize_text_field($data['country'] ?? 'Nigeria'),
            'medical_conditions' => sanitize_textarea_field($data['medical_conditions'] ?? ''),
            'allergies' => sanitize_textarea_field($data['allergies'] ?? ''),
            'current_medications' => sanitize_textarea_field($data['current_medications'] ?? ''),
            'blood_type' => sanitize_text_field($data['blood_type'] ?? ''),
            'emergency_contact' => sanitize_text_field($data['emergency_contact'] ?? ''),
            'notes' => sanitize_textarea_field($data['notes'] ?? ''),
        );
        
        if (!empty($data['date_of_birth'])) {
            $update_data['date_of_birth'] = sanitize_text_field($data['date_of_birth']);
        }
        
        $result = $wpdb->update(
            $wpdb->prefix . 'mcs_dependents',
            $update_data,
            array('id' => absint($id))
        );
        
        if ($result === false) {
            return new WP_Error('update_failed', 'Failed to update family member');
        }
        
        do_action('mcs_family_member_updated', $id, $update_data);
        
        return true;
    }
    
    /**
     * Delete (soft delete) family member
     */
    public static function delete($id) {
        global $wpdb;
        
        $result = $wpdb->update(
            $wpdb->prefix . 'mcs_dependents',
            array('status' => 'deleted'),
            array('id' => absint($id))
        );
        
        if ($result) {
            do_action('mcs_family_member_deleted', $id);
        }
        
        return $result !== false;
    }
    
    /**
     * Count family members
     */
    public static function count($user_id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}mcs_dependents 
             WHERE user_id = %d AND status = 'active'",
            $user_id
        ));
    }
    
    /**
     * Get orders for a specific family member
     */
    public static function get_member_orders($member_id, $limit = 10) {
        global $wpdb;
        
        // WooCommerce HPOS compatible query
        if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && 
            Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            // HPOS enabled
            $order_ids = $wpdb->get_col($wpdb->prepare("
                SELECT order_id FROM {$wpdb->prefix}wc_orders_meta 
                WHERE meta_key = '_mcs_order_for_member_id' AND meta_value = %d
                ORDER BY order_id DESC
                LIMIT %d
            ", $member_id, $limit));
        } else {
            // Traditional post meta
            $order_ids = $wpdb->get_col($wpdb->prepare("
                SELECT post_id FROM {$wpdb->postmeta} 
                WHERE meta_key = '_mcs_order_for_member_id' AND meta_value = %d
                ORDER BY post_id DESC
                LIMIT %d
            ", $member_id, $limit));
        }
        
        $orders = array();
        foreach ($order_ids as $order_id) {
            $order = wc_get_order($order_id);
            if ($order) {
                $orders[] = $order;
            }
        }
        
        return $orders;
    }
    
    /**
     * Get relationship options
     */
    public static function get_relationships() {
        return apply_filters('mcs_family_relationships', array(
            'spouse' => 'Spouse/Partner',
            'child' => 'Child',
            'parent' => 'Parent',
            'sibling' => 'Sibling',
            'grandparent' => 'Grandparent',
            'grandchild' => 'Grandchild',
            'in-law' => 'In-Law',
            'guardian' => 'Guardian/Ward',
            'friend' => 'Friend',
            'other' => 'Other',
        ));
    }
    
    /**
     * Get blood type options
     */
    public static function get_blood_types() {
        return array('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown');
    }
    
    /**
     * Get Nigerian states
     */
    public static function get_nigerian_states() {
        return array(
            'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 
            'Borno', 'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'FCT',
            'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 
            'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 
            'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara'
        );
    }
    
    // ============================================================
    // CHECKOUT INTEGRATION
    // ============================================================
    
    /**
     * Display "Order For" field at checkout
     */
    public function display_order_for_field($checkout) {
        if (!is_user_logged_in()) return;
        if (get_option('mcs_family_enabled', 'yes') !== 'yes') return;
        
        $family_members = self::get_all(get_current_user_id());
        if (empty($family_members)) return;
        
        $options = array('myself' => '👤 Myself');
        foreach ($family_members as $member) {
            $label = esc_html($member->name);
            if ($member->relationship) {
                $label .= ' (' . esc_html($member->relationship) . ')';
            }
            $options[$member->id] = $label;
        }
        
        echo '<div class="mcs-order-for-section" style="background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); padding: 20px; border-radius: 12px; margin-bottom: 20px; border: 2px solid #81c784;">';
        echo '<h3 style="margin-top: 0; color: #2e7d32; font-size: 16px;">👨‍👩‍👧 Who is this order for?</h3>';
        
        woocommerce_form_field('mcs_order_for', array(
            'type' => 'select',
            'class' => array('form-row-wide'),
            'label' => '',
            'required' => false,
            'options' => $options,
            'default' => 'myself',
        ), $checkout->get_value('mcs_order_for'));
        
        echo '<p style="font-size: 12px; color: #666; margin-bottom: 0; margin-top: 10px;">💊 Select a family member to order medications on their behalf. They will receive a notification email.</p>';
        echo '</div>';
    }
    
    /**
     * Save "Order For" meta to order
     */
    public function save_order_for_meta($order_id, $posted, $order) {
        if (empty($_POST['mcs_order_for']) || $_POST['mcs_order_for'] === 'myself') {
            return;
        }
        
        $member_id = absint($_POST['mcs_order_for']);
        $member = self::get($member_id);
        
        if (!$member || $member->user_id != get_current_user_id()) {
            return;
        }
        
        $order->update_meta_data('_mcs_order_for_member_id', $member_id);
        $order->update_meta_data('_mcs_order_for_member_name', $member->name);
        $order->update_meta_data('_mcs_order_for_relationship', $member->relationship);
        
        // If family member has address, save it for shipping
        if (!empty($member->address)) {
            $order->update_meta_data('_mcs_family_member_address', $member->address);
            $order->update_meta_data('_mcs_family_member_city', $member->city);
            $order->update_meta_data('_mcs_family_member_state', $member->state);
        }
        
        $order->save();
        
        $order->add_order_note(sprintf(
            '👨‍👩‍👧 Order placed for family member: %s (%s)',
            $member->name,
            $member->relationship ?: 'Family'
        ));
    }
    
    /**
     * Send notification to family member when order is placed for them
     */
    public function notify_family_member($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) return;
        
        // Check if already notified
        if ($order->get_meta('_mcs_family_notified') === 'yes') return;
        
        // Check both meta key formats
        $member_id = $order->get_meta('_mcs_order_for_member_id');
        if (!$member_id) {
            $member_id = $order->get_meta('_mcs_family_member_id');
        }
        if (!$member_id) return;
        
        error_log('MCS Family: Sending notification to member ID: ' . $member_id);
        
        $member = self::get($member_id);
        if (!$member || empty($member->email)) {
            error_log('MCS Family: Member not found or no email');
            return;
        }
        
        $orderer = get_userdata($order->get_user_id());
        $orderer_name = $orderer ? $orderer->display_name : 'Someone';
        
        $subject = sprintf('💊 %s ordered medication for you!', $orderer_name);
        
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">';
        $html .= '<div style="background: linear-gradient(135deg, #00796b, #26a69a); color: #fff; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">';
        $html .= '<h1 style="margin: 0; font-size: 24px;">💊 Medication On The Way!</h1>';
        $html .= '</div>';
        $html .= '<div style="background: #fff; padding: 30px; border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 10px 10px;">';
        
        $html .= '<p>Hi ' . esc_html($member->name) . ',</p>';
        $html .= '<p>Great news! <strong>' . esc_html($orderer_name) . '</strong> has ordered medication for you from ' . esc_html(get_bloginfo('name')) . '.</p>';
        
        $html .= '<div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<h3 style="margin-top: 0; color: #2e7d32;">Order Details</h3>';
        $html .= '<p><strong>Order Number:</strong> #' . $order->get_id() . '</p>';
        $html .= '<p><strong>Status:</strong> ' . wc_get_order_status_name($order->get_status()) . '</p>';
        
        // List items
        $html .= '<p><strong>Items:</strong></p><ul>';
        foreach ($order->get_items() as $item) {
            $html .= '<li>' . esc_html($item->get_name()) . ' × ' . $item->get_quantity() . '</li>';
        }
        $html .= '</ul>';
        $html .= '</div>';
        
        $html .= '<p>If you have any questions about this order, please contact ' . esc_html($orderer_name) . ' or our support team.</p>';
        
        $html .= '</div>';
        $html .= '<div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">';
        $html .= '<p>&copy; ' . date('Y') . ' ' . esc_html(get_bloginfo('name')) . '</p>';
        $html .= '</div></body></html>';
        
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        );
        
        wp_mail($member->email, $subject, $html, $headers);
        
        $order->update_meta_data('_mcs_family_notified', 'yes');
        $order->add_order_note('📧 Family member notification sent to ' . $member->email);
        $order->save();
    }
    
    /**
     * Display in My Account order details
     */
    public function display_order_for_details($order) {
        $member_name = $order->get_meta('_mcs_order_for_member_name');
        if (!$member_name) return;
        
        $relationship = $order->get_meta('_mcs_order_for_relationship');
        
        echo '<div class="mcs-order-for-info" style="background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); padding: 15px; border-radius: 10px; margin: 15px 0; border-left: 4px solid #4caf50;">';
        echo '<strong style="color: #2e7d32;">👨‍👩‍👧 Order For:</strong> ' . esc_html($member_name);
        if ($relationship) {
            echo ' <span style="color: #666;">(' . esc_html($relationship) . ')</span>';
        }
        echo '</div>';
    }
    
    /**
     * Display in admin order page
     */
    public function admin_display_order_for($order) {
        $member_id = $order->get_meta('_mcs_order_for_member_id');
        $member_name = $order->get_meta('_mcs_order_for_member_name');
        
        if (!$member_name) return;
        
        $relationship = $order->get_meta('_mcs_order_for_relationship');
        $member = $member_id ? self::get($member_id) : null;
        
        echo '<div style="margin-top: 15px; padding: 15px; background: #e8f5e9; border-radius: 8px; border-left: 4px solid #4caf50;">';
        echo '<h4 style="margin: 0 0 10px; color: #2e7d32;">👨‍👩‍👧 Order For Family Member</h4>';
        echo '<p style="margin: 5px 0;"><strong>Name:</strong> ' . esc_html($member_name) . '</p>';
        if ($relationship) {
            echo '<p style="margin: 5px 0;"><strong>Relationship:</strong> ' . esc_html($relationship) . '</p>';
        }
        if ($member) {
            if ($member->phone) {
                echo '<p style="margin: 5px 0;"><strong>Phone:</strong> ' . esc_html($member->phone) . '</p>';
            }
            if ($member->email) {
                echo '<p style="margin: 5px 0;"><strong>Email:</strong> ' . esc_html($member->email) . '</p>';
            }
            if ($member->address) {
                echo '<p style="margin: 5px 0;"><strong>Address:</strong> ' . esc_html($member->address);
                if ($member->city) echo ', ' . esc_html($member->city);
                if ($member->state) echo ', ' . esc_html($member->state);
                echo '</p>';
            }
        }
        echo '</div>';
    }
    
    /**
     * Display in order emails
     */
    public function email_display_order_for($order, $sent_to_admin, $plain_text) {
        $member_name = $order->get_meta('_mcs_order_for_member_name');
        if (!$member_name) return;
        
        $relationship = $order->get_meta('_mcs_order_for_relationship');
        
        if ($plain_text) {
            echo "\n\n========================================\n";
            echo "ORDER FOR FAMILY MEMBER\n";
            echo "========================================\n";
            echo "Name: " . $member_name;
            if ($relationship) {
                echo " (" . $relationship . ")";
            }
            echo "\n========================================\n\n";
        } else {
            echo '<div style="margin: 20px 0; padding: 20px; background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); border-radius: 10px; border: 2px solid #81c784;">';
            echo '<h3 style="margin: 0 0 10px; color: #2e7d32; font-size: 16px;">👨‍👩‍👧 Order For Family Member</h3>';
            echo '<p style="margin: 0; font-size: 15px;"><strong>' . esc_html($member_name) . '</strong>';
            if ($relationship) {
                echo ' <span style="color: #666;">(' . esc_html($relationship) . ')</span>';
            }
            echo '</p></div>';
        }
    }
}
