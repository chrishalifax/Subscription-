<?php
/**
 * MCS Database Handler - Complete Database Management
 * Creates and manages ALL plugin database tables with proper error handling
 * 
 * @version 3.1.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Database {
    private static $instance = null;
    private static $db_version = '3.1.0';
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // Check if tables need updating on admin init
        add_action('admin_init', array($this, 'maybe_update_tables'));
    }
    
    /**
     * Create ALL plugin tables - Called on plugin activation
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        $tables_created = array();
        
        // =========================================
        // 1. SUBSCRIPTIONS TABLE
        // =========================================
        $table_name = $wpdb->prefix . 'medecify_subscriptions';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            order_id bigint(20) UNSIGNED DEFAULT NULL,
            dependent_id bigint(20) UNSIGNED DEFAULT NULL,
            status varchar(50) DEFAULT 'active',
            plan_key varchar(50) NOT NULL,
            plan_days int(11) DEFAULT 30,
            discount_percent decimal(5,2) DEFAULT 0.00,
            subtotal decimal(12,2) DEFAULT 0.00,
            discount_amount decimal(12,2) DEFAULT 0.00,
            total decimal(12,2) DEFAULT 0.00,
            delivery_schedule varchar(50) DEFAULT 'bulk',
            auto_renew tinyint(1) DEFAULT 0,
            start_date datetime DEFAULT NULL,
            next_renewal_date datetime DEFAULT NULL,
            paused_date datetime DEFAULT NULL,
            resumed_date datetime DEFAULT NULL,
            cancelled_date datetime DEFAULT NULL,
            renewal_count int(11) DEFAULT 0,
            total_savings decimal(12,2) DEFAULT 0.00,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY order_id (order_id),
            KEY status (status),
            KEY next_renewal_date (next_renewal_date),
            KEY auto_renew (auto_renew)
        ) $charset;";
        dbDelta($sql);
        $tables_created[] = 'medecify_subscriptions';
        
        // =========================================
        // 2. SUBSCRIPTION ITEMS TABLE
        // =========================================
        $table_name = $wpdb->prefix . 'medecify_subscription_items';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscription_id bigint(20) UNSIGNED NOT NULL,
            product_id bigint(20) UNSIGNED NOT NULL,
            variation_id bigint(20) UNSIGNED DEFAULT 0,
            product_name varchar(255) NOT NULL,
            quantity int(11) DEFAULT 1,
            regular_price decimal(12,2) DEFAULT 0.00,
            subscription_price decimal(12,2) DEFAULT 0.00,
            line_total decimal(12,2) DEFAULT 0.00,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY subscription_id (subscription_id),
            KEY product_id (product_id)
        ) $charset;";
        dbDelta($sql);
        $tables_created[] = 'medecify_subscription_items';
        
        // =========================================
        // 3. SUBSCRIPTION LOGS TABLE
        // =========================================
        $table_name = $wpdb->prefix . 'medecify_subscription_logs';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscription_id bigint(20) UNSIGNED NOT NULL,
            order_id bigint(20) UNSIGNED DEFAULT NULL,
            action varchar(50) NOT NULL,
            status varchar(50) DEFAULT 'completed',
            amount decimal(12,2) DEFAULT 0.00,
            notes text,
            created_by bigint(20) UNSIGNED DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY subscription_id (subscription_id),
            KEY action (action),
            KEY created_at (created_at)
        ) $charset;";
        dbDelta($sql);
        $tables_created[] = 'medecify_subscription_logs';
        
        // =========================================
        // 4. WALLET TABLE
        // =========================================
        $table_name = $wpdb->prefix . 'mcs_wallet';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            balance decimal(12,2) DEFAULT 0.00,
            total_credited decimal(12,2) DEFAULT 0.00,
            total_debited decimal(12,2) DEFAULT 0.00,
            total_funded decimal(12,2) DEFAULT 0.00,
            total_cashback decimal(12,2) DEFAULT 0.00,
            total_bonus decimal(12,2) DEFAULT 0.00,
            is_locked tinyint(1) DEFAULT 0,
            lock_reason varchar(255) DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_id (user_id)
        ) $charset;";
        dbDelta($sql);
        $tables_created[] = 'mcs_wallet';
        
        // =========================================
        // 5. WALLET TRANSACTIONS TABLE
        // =========================================
        $table_name = $wpdb->prefix . 'mcs_wallet_transactions';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            type varchar(20) NOT NULL,
            category varchar(50) NOT NULL,
            amount decimal(12,2) NOT NULL,
            balance_after decimal(12,2) DEFAULT 0.00,
            description text,
            reference_type varchar(50) DEFAULT '',
            reference_id bigint(20) UNSIGNED DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY type (type),
            KEY category (category),
            KEY created_at (created_at)
        ) $charset;";
        dbDelta($sql);
        $tables_created[] = 'mcs_wallet_transactions';
        
        // =========================================
        // 6. WALLET WITHDRAWALS TABLE
        // =========================================
        $table_name = $wpdb->prefix . 'mcs_wallet_withdrawals';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            amount decimal(12,2) NOT NULL,
            bank_name varchar(255) DEFAULT '',
            account_number varchar(50) DEFAULT '',
            account_name varchar(255) DEFAULT '',
            status varchar(50) DEFAULT 'pending',
            processed_at datetime DEFAULT NULL,
            processed_by bigint(20) UNSIGNED DEFAULT NULL,
            reject_reason text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY status (status)
        ) $charset;";
        dbDelta($sql);
        $tables_created[] = 'mcs_wallet_withdrawals';
        
        // =========================================
        // 7. DEPENDENTS (FAMILY MEMBERS) TABLE
        // =========================================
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
        dbDelta($sql);
        $tables_created[] = 'mcs_dependents';
        
        // Update database version
        update_option('mcs_db_version', self::$db_version);
        
        // Log success
        error_log('MCS Database: Tables created/updated - ' . implode(', ', $tables_created));
        
        return true;
    }
    
    /**
     * Check and update tables if needed
     */
    public function maybe_update_tables() {
        $current_version = get_option('mcs_db_version', '1.0.0');
        
        if (version_compare($current_version, self::$db_version, '<')) {
            self::create_tables();
        }
    }
    
    /**
     * Force recreate tables (for debugging)
     */
    public static function force_create_tables() {
        delete_option('mcs_db_version');
        return self::create_tables();
    }
    
    /**
     * Check if all tables exist
     */
    public static function tables_exist() {
        global $wpdb;
        
        $tables = array(
            'medecify_subscriptions',
            'medecify_subscription_items',
            'medecify_subscription_logs',
            'mcs_wallet',
            'mcs_wallet_transactions',
            'mcs_wallet_withdrawals',
            'mcs_dependents',
        );
        
        foreach ($tables as $table) {
            $table_name = $wpdb->prefix . $table;
            if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") !== $table_name) {
                return false;
            }
        }
        
        return true;
    }
    
    // =========================================
    // SUBSCRIPTION METHODS
    // =========================================
    
    /**
     * Get subscription by ID
     */
    public static function get_subscription($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}medecify_subscriptions WHERE id = %d",
            $id
        ));
    }
    
    /**
     * Get subscription items
     */
    public static function get_subscription_items($subscription_id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}medecify_subscription_items WHERE subscription_id = %d",
            $subscription_id
        ));
    }
    
    /**
     * Get user subscriptions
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
     * Get all subscriptions with pagination and filters
     */
    public static function get_all_subscriptions($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'status' => '',
            'search' => '',
            'limit' => 20,
            'offset' => 0,
            'orderby' => 'created_at',
            'order' => 'DESC',
        );
        $args = wp_parse_args($args, $defaults);
        
        $where = array('1=1');
        $params = array();
        
        if (!empty($args['status'])) {
            $where[] = 's.status = %s';
            $params[] = $args['status'];
        }
        
        if (!empty($args['search'])) {
            $where[] = "(u.display_name LIKE %s OR u.user_email LIKE %s OR s.id = %d)";
            $search = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = intval($args['search']);
        }
        
        $orderby = sanitize_sql_orderby($args['orderby'] . ' ' . $args['order']);
        if (!$orderby) {
            $orderby = 's.created_at DESC';
        } else {
            $orderby = 's.' . $orderby;
        }
        
        $sql = "SELECT s.*, u.display_name, u.user_email
                FROM {$wpdb->prefix}medecify_subscriptions s
                LEFT JOIN {$wpdb->users} u ON s.user_id = u.ID
                WHERE " . implode(' AND ', $where) . "
                ORDER BY $orderby
                LIMIT %d OFFSET %d";
        
        $params[] = $args['limit'];
        $params[] = $args['offset'];
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get subscription stats
     */
    public static function get_subscription_stats($user_id = 0) {
        global $wpdb;
        
        $where = $user_id ? $wpdb->prepare("WHERE user_id = %d", $user_id) : "";
        
        $result = $wpdb->get_row("
            SELECT 
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) as active,
                COALESCE(SUM(CASE WHEN status = 'paused' THEN 1 ELSE 0 END), 0) as paused,
                COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) as cancelled,
                COALESCE(SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END), 0) as expired,
                COALESCE(SUM(total), 0) as revenue,
                COALESCE(SUM(discount_amount), 0) as discounts,
                COALESCE(SUM(total_savings), 0) as savings
            FROM {$wpdb->prefix}medecify_subscriptions 
            $where
        ");
        
        // Ensure all values are set
        if (!$result) {
            $result = (object) array(
                'total' => 0,
                'active' => 0,
                'paused' => 0,
                'cancelled' => 0,
                'expired' => 0,
                'revenue' => 0,
                'discounts' => 0,
                'savings' => 0,
            );
        }
        
        return $result;
    }
    
    /**
     * Get total subscription count
     */
    public static function get_total_count($status = '') {
        global $wpdb;
        
        if ($status) {
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}medecify_subscriptions WHERE status = %s",
                $status
            ));
        }
        
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}medecify_subscriptions");
    }
    
    /**
     * Update subscription status
     */
    public static function update_status($id, $status, $note = '') {
        global $wpdb;
        
        $old_sub = self::get_subscription($id);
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
            // Log the action
            $wpdb->insert(
                $wpdb->prefix . 'medecify_subscription_logs',
                array(
                    'subscription_id' => $id,
                    'action' => 'status_changed',
                    'status' => $status,
                    'notes' => $note ?: sprintf('Status changed from %s to %s', $old_status, $status),
                    'created_by' => get_current_user_id(),
                    'created_at' => current_time('mysql'),
                )
            );
            
            do_action('mcs_subscription_status_changed', $id, $status, $old_status);
        }
        
        return $result;
    }
    
    /**
     * Get subscriptions due for renewal
     */
    public static function get_due_renewals($days_ahead = 0) {
        global $wpdb;
        
        $date = date('Y-m-d H:i:s', strtotime('+' . intval($days_ahead) . ' days'));
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT * FROM {$wpdb->prefix}medecify_subscriptions 
            WHERE status = 'active' 
            AND auto_renew = 1 
            AND next_renewal_date <= %s
            ORDER BY next_renewal_date ASC
        ", $date));
    }
    
    /**
     * Get subscriptions expiring soon (for reminders)
     */
    public static function get_expiring_subscriptions($days) {
        global $wpdb;
        
        $start = date('Y-m-d 00:00:00', strtotime('+' . $days . ' days'));
        $end = date('Y-m-d 23:59:59', strtotime('+' . $days . ' days'));
        
        return $wpdb->get_results($wpdb->prepare("
            SELECT * FROM {$wpdb->prefix}medecify_subscriptions 
            WHERE status = 'active' 
            AND next_renewal_date BETWEEN %s AND %s
            ORDER BY next_renewal_date ASC
        ", $start, $end));
    }
    
    /**
     * Get subscription logs
     */
    public static function get_subscription_logs($subscription_id, $limit = 20) {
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
     * Add subscription log
     */
    public static function add_log($subscription_id, $action, $notes = '', $order_id = 0, $amount = 0) {
        global $wpdb;
        
        return $wpdb->insert(
            $wpdb->prefix . 'medecify_subscription_logs',
            array(
                'subscription_id' => $subscription_id,
                'order_id' => $order_id > 0 ? $order_id : null,
                'action' => $action,
                'amount' => $amount,
                'notes' => $notes,
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql'),
            )
        );
    }
    
    /**
     * Delete subscription (hard delete - use carefully)
     */
    public static function delete_subscription($id) {
        global $wpdb;
        
        // Delete items first
        $wpdb->delete($wpdb->prefix . 'medecify_subscription_items', array('subscription_id' => $id));
        
        // Delete logs
        $wpdb->delete($wpdb->prefix . 'medecify_subscription_logs', array('subscription_id' => $id));
        
        // Delete subscription
        return $wpdb->delete($wpdb->prefix . 'medecify_subscriptions', array('id' => $id));
    }
    
    /**
     * Upgrade subscription plan
     */
    public static function upgrade_subscription($subscription_id, $new_plan_key) {
        global $wpdb;
        
        $subscription = self::get_subscription($subscription_id);
        if (!$subscription) {
            return new WP_Error('not_found', 'Subscription not found');
        }
        
        if ($subscription->status !== 'active') {
            return new WP_Error('not_active', 'Only active subscriptions can be upgraded');
        }
        
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        if (!isset($plans[$new_plan_key])) {
            return new WP_Error('invalid_plan', 'Invalid plan selected');
        }
        
        $old_plan_key = $subscription->plan_key;
        $new_plan = $plans[$new_plan_key];
        $new_discount = MedeCify_Subscription_Model::get_plan_discount($new_plan_key);
        
        // Calculate new totals
        $items = self::get_subscription_items($subscription_id);
        $new_subtotal = 0;
        $new_total = 0;
        
        foreach ($items as $item) {
            $product = wc_get_product($item->product_id);
            if (!$product) continue;
            
            $price = floatval($product->get_price());
            $qty = MedeCify_Subscription_Model::calculate_subscription_quantity($item->product_id, $new_plan_key);
            $discounted_price = $price * (1 - $new_discount / 100);
            
            $new_subtotal += $price * $qty;
            $new_total += $discounted_price * $qty;
            
            // Update item quantity
            $wpdb->update(
                $wpdb->prefix . 'medecify_subscription_items',
                array(
                    'quantity' => $qty,
                    'subscription_price' => $discounted_price,
                    'line_total' => $discounted_price * $qty,
                ),
                array('id' => $item->id)
            );
        }
        
        $new_discount_amount = $new_subtotal - $new_total;
        
        // Update subscription
        $result = $wpdb->update(
            $wpdb->prefix . 'medecify_subscriptions',
            array(
                'plan_key' => $new_plan_key,
                'plan_days' => $new_plan['days'],
                'discount_percent' => $new_discount,
                'subtotal' => $new_subtotal,
                'discount_amount' => $new_discount_amount,
                'total' => $new_total,
                'next_renewal_date' => date('Y-m-d H:i:s', strtotime('+' . $new_plan['days'] . ' days')),
            ),
            array('id' => $subscription_id)
        );
        
        if ($result !== false) {
            // Log the upgrade
            self::add_log(
                $subscription_id,
                'upgraded',
                sprintf('Plan upgraded from %s to %s', $old_plan_key, $new_plan_key)
            );
            
            do_action('mcs_subscription_upgraded', $subscription_id, $old_plan_key, $new_plan_key);
            
            return true;
        }
        
        return new WP_Error('update_failed', 'Failed to upgrade subscription');
    }
}
