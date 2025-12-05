<?php
/**
 * MedeCify Wallet System - Complete Implementation
 * Full wallet for all site purchases, subscriptions, cashback, and more
 * 
 * @version 2.0.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Wallet {
    private static $instance = null;
    
    // Transaction Categories
    const CAT_FUNDING = 'funding';
    const CAT_BONUS = 'bonus';
    const CAT_CASHBACK = 'cashback';
    const CAT_ORDER_PAYMENT = 'order_payment';
    const CAT_SUBSCRIPTION_PAYMENT = 'subscription_payment';
    const CAT_SUBSCRIPTION_RENEWAL = 'subscription_renewal';
    const CAT_ADMIN_CREDIT = 'admin_credit';
    const CAT_ADMIN_DEBIT = 'admin_debit';
    const CAT_REFUND = 'refund';
    const CAT_WITHDRAWAL = 'withdrawal';
    const CAT_TRANSFER = 'transfer';
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // Checkout integration
        add_action('woocommerce_review_order_before_payment', array($this, 'display_wallet_checkout_option'));
        add_action('woocommerce_checkout_order_processed', array($this, 'process_wallet_payment'), 10, 3);
        
        // Subscription cashback
        add_action('mcs_subscription_created', array($this, 'add_subscription_cashback'), 10, 2);
        
        // AJAX handlers
        add_action('wp_ajax_mcs_wallet_add_funds', array($this, 'ajax_create_funding_order'));
        add_action('wp_ajax_mcs_wallet_withdraw', array($this, 'ajax_process_withdrawal'));
        add_action('wp_ajax_mcs_get_wallet_balance', array($this, 'ajax_get_balance'));
        
        // Order completion - process wallet funding
        add_action('woocommerce_order_status_completed', array($this, 'process_funding_order'), 5);
        add_action('woocommerce_order_status_processing', array($this, 'process_funding_order'), 5);
        
        // Order refund - refund to wallet
        add_action('woocommerce_order_refunded', array($this, 'process_order_refund'), 10, 2);
        
        // Scripts
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    /**
     * Create database tables
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        
        // Main wallet table
        $sql1 = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mcs_wallet (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            balance decimal(12,2) DEFAULT 0.00,
            total_credited decimal(12,2) DEFAULT 0.00,
            total_debited decimal(12,2) DEFAULT 0.00,
            total_funded decimal(12,2) DEFAULT 0.00,
            total_cashback decimal(12,2) DEFAULT 0.00,
            total_bonus decimal(12,2) DEFAULT 0.00,
            total_withdrawn decimal(12,2) DEFAULT 0.00,
            is_locked tinyint(1) DEFAULT 0,
            lock_reason varchar(255) DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_id (user_id)
        ) $charset;";
        
        // Transactions table
        $sql2 = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mcs_wallet_transactions (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            type enum('credit','debit') NOT NULL,
            category varchar(50) NOT NULL,
            amount decimal(12,2) NOT NULL,
            balance_before decimal(12,2) NOT NULL,
            balance_after decimal(12,2) NOT NULL,
            description text,
            reference_type varchar(50) DEFAULT '',
            reference_id bigint(20) UNSIGNED DEFAULT NULL,
            meta_data longtext,
            status varchar(20) DEFAULT 'completed',
            created_by bigint(20) UNSIGNED DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY category (category),
            KEY reference_type (reference_type),
            KEY created_at (created_at)
        ) $charset;";
        
        // Withdrawal requests table
        $sql3 = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mcs_wallet_withdrawals (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            amount decimal(12,2) NOT NULL,
            bank_name varchar(100) DEFAULT '',
            account_number varchar(50) DEFAULT '',
            account_name varchar(100) DEFAULT '',
            status varchar(20) DEFAULT 'pending',
            admin_notes text,
            processed_by bigint(20) UNSIGNED DEFAULT NULL,
            processed_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY status (status)
        ) $charset;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql1);
        dbDelta($sql2);
        dbDelta($sql3);
    }
    
    /**
     * Get user's wallet balance
     */
    public static function get_balance($user_id) {
        global $wpdb;
        $balance = $wpdb->get_var($wpdb->prepare(
            "SELECT balance FROM {$wpdb->prefix}mcs_wallet WHERE user_id = %d",
            $user_id
        ));
        return $balance !== null ? floatval($balance) : 0.00;
    }
    
    /**
     * Get complete wallet stats
     */
    public static function get_wallet_stats($user_id) {
        global $wpdb;
        $wallet = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mcs_wallet WHERE user_id = %d",
            $user_id
        ));
        
        if (!$wallet) {
            return (object) array(
                'balance' => 0.00,
                'total_credited' => 0.00,
                'total_debited' => 0.00,
                'total_funded' => 0.00,
                'total_cashback' => 0.00,
                'total_bonus' => 0.00,
                'total_withdrawn' => 0.00,
                'total_earned' => 0.00,
                'total_used' => 0.00,
                'is_locked' => 0,
            );
        }
        
        // Add calculated fields
        $wallet->total_earned = floatval($wallet->total_cashback) + floatval($wallet->total_bonus);
        $wallet->total_used = floatval($wallet->total_debited);
        
        return $wallet;
    }
    
    /**
     * Check if wallet is locked
     */
    public static function is_locked($user_id) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT is_locked FROM {$wpdb->prefix}mcs_wallet WHERE user_id = %d",
            $user_id
        ));
    }
    
    /**
     * Credit wallet (add funds)
     */
    public static function credit($user_id, $amount, $category, $description = '', $ref_type = '', $ref_id = 0, $meta = array()) {
        global $wpdb;
        
        if (self::is_locked($user_id)) {
            return new WP_Error('wallet_locked', 'Wallet is locked');
        }
        
        $amount = abs(floatval($amount));
        if ($amount <= 0) {
            return new WP_Error('invalid_amount', 'Invalid amount');
        }
        
        $balance_before = self::get_balance($user_id);
        $balance_after = $balance_before + $amount;
        
        // Determine which stat column to update
        $stat_column = 'total_credited';
        switch ($category) {
            case self::CAT_FUNDING:
                $stat_column = 'total_funded';
                break;
            case self::CAT_CASHBACK:
                $stat_column = 'total_cashback';
                break;
            case self::CAT_BONUS:
                $stat_column = 'total_bonus';
                break;
        }
        
        // Check if wallet exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}mcs_wallet WHERE user_id = %d",
            $user_id
        ));
        
        if (!$exists) {
            // Create wallet
            $wpdb->insert($wpdb->prefix . 'mcs_wallet', array(
                'user_id' => $user_id,
                'balance' => $balance_after,
                'total_credited' => $amount,
                $stat_column => $amount,
            ));
        } else {
            // Update wallet - set balance directly to calculated value for accuracy
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}mcs_wallet SET 
                    balance = %f,
                    total_credited = total_credited + %f
                WHERE user_id = %d",
                $balance_after, $amount, $user_id
            ));
            
            // Update specific stat column separately
            if ($stat_column === 'total_funded') {
                $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}mcs_wallet SET total_funded = total_funded + %f WHERE user_id = %d", $amount, $user_id));
            } elseif ($stat_column === 'total_cashback') {
                $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}mcs_wallet SET total_cashback = total_cashback + %f WHERE user_id = %d", $amount, $user_id));
            } elseif ($stat_column === 'total_bonus') {
                $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}mcs_wallet SET total_bonus = total_bonus + %f WHERE user_id = %d", $amount, $user_id));
            }
        }
        
        // Record transaction
        $wpdb->insert($wpdb->prefix . 'mcs_wallet_transactions', array(
            'user_id' => $user_id,
            'type' => 'credit',
            'category' => $category,
            'amount' => $amount,
            'balance_before' => $balance_before,
            'balance_after' => $balance_after,
            'description' => $description,
            'reference_type' => $ref_type,
            'reference_id' => $ref_id,
            'meta_data' => !empty($meta) ? wp_json_encode($meta) : '',
            'created_by' => get_current_user_id(),
        ));
        
        do_action('mcs_wallet_credited', $user_id, $amount, $category, $ref_type, $ref_id);
        
        // Fire category-specific email hooks
        switch ($category) {
            case self::CAT_FUNDING:
                do_action('mcs_wallet_funded', $user_id, $amount, $balance_after);
                break;
            case self::CAT_CASHBACK:
                do_action('mcs_wallet_cashback_added', $user_id, $amount, $balance_after);
                break;
            case self::CAT_BONUS:
                do_action('mcs_wallet_bonus_added', $user_id, $amount, $balance_after);
                break;
        }
        
        return $balance_after;
    }
    
    /**
     * Debit wallet (remove funds)
     */
    public static function debit($user_id, $amount, $category, $description = '', $ref_type = '', $ref_id = 0, $meta = array()) {
        global $wpdb;
        
        if (self::is_locked($user_id)) {
            return new WP_Error('wallet_locked', 'Wallet is locked');
        }
        
        $amount = abs(floatval($amount));
        $balance_before = self::get_balance($user_id);
        
        if ($amount <= 0) {
            return new WP_Error('invalid_amount', 'Invalid amount');
        }
        
        if ($amount > $balance_before) {
            return new WP_Error('insufficient_balance', 'Insufficient wallet balance');
        }
        
        $balance_after = $balance_before - $amount;
        
        // Determine stat column
        $stat_column = 'total_debited';
        if ($category === self::CAT_WITHDRAWAL) {
            $stat_column = 'total_withdrawn';
        }
        
        // Update wallet
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}mcs_wallet SET 
                balance = balance - %f,
                total_debited = total_debited + %f,
                {$stat_column} = {$stat_column} + %f
            WHERE user_id = %d",
            $amount, $amount, $amount, $user_id
        ));
        
        // Record transaction
        $wpdb->insert($wpdb->prefix . 'mcs_wallet_transactions', array(
            'user_id' => $user_id,
            'type' => 'debit',
            'category' => $category,
            'amount' => $amount,
            'balance_before' => $balance_before,
            'balance_after' => $balance_after,
            'description' => $description,
            'reference_type' => $ref_type,
            'reference_id' => $ref_id,
            'meta_data' => !empty($meta) ? wp_json_encode($meta) : '',
            'created_by' => get_current_user_id(),
        ));
        
        do_action('mcs_wallet_debited', $user_id, $amount, $category, $ref_type, $ref_id);
        
        // Fire category-specific email hooks for payment
        if ($category === self::CAT_ORDER_PAYMENT && $ref_id) {
            do_action('mcs_wallet_order_payment', $user_id, $amount, $ref_id, $balance_after);
        }
        
        return $balance_after;
    }
    
    /**
     * Get transactions for user
     */
    public static function get_transactions($user_id, $args = array()) {
        global $wpdb;
        
        $defaults = array(
            'limit' => 20,
            'offset' => 0,
            'category' => '',
            'type' => '',
            'date_from' => '',
            'date_to' => '',
        );
        $args = wp_parse_args($args, $defaults);
        
        $where = array('user_id = %d');
        $params = array($user_id);
        
        if ($args['category']) {
            $where[] = 'category = %s';
            $params[] = $args['category'];
        }
        
        if ($args['type']) {
            $where[] = 'type = %s';
            $params[] = $args['type'];
        }
        
        if ($args['date_from']) {
            $where[] = 'created_at >= %s';
            $params[] = $args['date_from'];
        }
        
        if ($args['date_to']) {
            $where[] = 'created_at <= %s';
            $params[] = $args['date_to'];
        }
        
        $params[] = intval($args['limit']);
        $params[] = intval($args['offset']);
        
        $sql = "SELECT * FROM {$wpdb->prefix}mcs_wallet_transactions 
                WHERE " . implode(' AND ', $where) . "
                ORDER BY created_at DESC 
                LIMIT %d OFFSET %d";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get transaction count
     */
    public static function get_transaction_count($user_id) {
        global $wpdb;
        return intval($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}mcs_wallet_transactions WHERE user_id = %d",
            $user_id
        )));
    }
    
    /**
     * Admin credit
     */
    public static function admin_credit($user_id, $amount, $note = '') {
        $result = self::credit(
            $user_id,
            $amount,
            self::CAT_ADMIN_CREDIT,
            $note ?: 'Admin credit',
            'admin',
            get_current_user_id()
        );
        
        if (!is_wp_error($result)) {
            do_action('mcs_wallet_admin_credit', $user_id, $amount, $note, $result);
        }
        
        return $result;
    }
    
    /**
     * Admin debit
     */
    public static function admin_debit($user_id, $amount, $note = '') {
        $result = self::debit(
            $user_id,
            $amount,
            self::CAT_ADMIN_DEBIT,
            $note ?: 'Admin debit',
            'admin',
            get_current_user_id()
        );
        
        if (!is_wp_error($result)) {
            do_action('mcs_wallet_admin_debit', $user_id, $amount, $note, $result);
        }
        
        return $result;
    }
    
    /**
     * Lock wallet
     */
    public static function lock_wallet($user_id, $reason = '') {
        global $wpdb;
        return $wpdb->update(
            $wpdb->prefix . 'mcs_wallet',
            array('is_locked' => 1, 'lock_reason' => $reason),
            array('user_id' => $user_id)
        );
    }
    
    /**
     * Unlock wallet
     */
    public static function unlock_wallet($user_id) {
        global $wpdb;
        return $wpdb->update(
            $wpdb->prefix . 'mcs_wallet',
            array('is_locked' => 0, 'lock_reason' => ''),
            array('user_id' => $user_id)
        );
    }
    
    /**
     * Display wallet option at checkout
     */
    public function display_wallet_checkout_option() {
        if (!is_user_logged_in()) return;
        if (get_option('mcs_wallet_enabled', 'yes') !== 'yes') return;
        
        $user_id = get_current_user_id();
        $balance = self::get_balance($user_id);
        
        if ($balance <= 0) return;
        
        $cart_total = WC()->cart->get_total('edit');
        $max_usable = min($balance, $cart_total);
        ?>
        <div class="mcs-checkout-wallet">
            <div class="mcs-cw-header">
                <span class="mcs-cw-icon">💰</span>
                <span class="mcs-cw-title">MedeCify Wallet</span>
            </div>
            <div class="mcs-cw-body">
                <div class="mcs-cw-balance">
                    <span>Available Balance:</span>
                    <strong><?php echo wc_price($balance); ?></strong>
                </div>
                <div class="mcs-cw-option">
                    <label class="mcs-cw-checkbox">
                        <input type="checkbox" name="mcs_use_wallet" id="mcs_use_wallet" value="1">
                        <span class="mcs-cw-checkmark"></span>
                        <span class="mcs-cw-text">
                            Use wallet balance
                            <small>(Deduct up to <?php echo wc_price($max_usable); ?> from order)</small>
                        </span>
                    </label>
                </div>
                <div class="mcs-cw-amount-row" style="display:none;">
                    <label for="mcs_wallet_amount">Amount to use:</label>
                    <input type="number" name="mcs_wallet_amount" id="mcs_wallet_amount" 
                           min="0" max="<?php echo esc_attr($max_usable); ?>" 
                           step="0.01" value="<?php echo esc_attr($max_usable); ?>">
                </div>
            </div>
        </div>
        
        <style>
        .mcs-checkout-wallet {
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            border: 2px solid #4caf50;
            border-radius: 12px;
            margin-bottom: 20px;
            overflow: hidden;
        }
        .mcs-cw-header {
            background: linear-gradient(135deg, #00796b 0%, #26a69a 100%);
            color: #fff;
            padding: 12px 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .mcs-cw-icon { font-size: 24px; }
        .mcs-cw-title { font-size: 16px; font-weight: 600; }
        .mcs-cw-body { padding: 16px; }
        .mcs-cw-balance {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            font-size: 14px;
        }
        .mcs-cw-balance strong { font-size: 20px; color: #00796b; }
        .mcs-cw-checkbox {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            cursor: pointer;
        }
        .mcs-cw-checkbox input { width: 20px; height: 20px; margin: 0; }
        .mcs-cw-text { display: flex; flex-direction: column; }
        .mcs-cw-text small { color: #666; font-size: 12px; }
        .mcs-cw-amount-row {
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid #a5d6a7;
        }
        .mcs-cw-amount-row label { display: block; font-size: 13px; margin-bottom: 6px; }
        .mcs-cw-amount-row input {
            width: 100%;
            padding: 10px;
            border: 1px solid #4caf50;
            border-radius: 6px;
            font-size: 16px;
        }
        </style>
        
        <script>
        jQuery(document).ready(function($) {
            $('#mcs_use_wallet').on('change', function() {
                $('.mcs-cw-amount-row').toggle(this.checked);
            });
        });
        </script>
        <?php
    }
    
    /**
     * Process wallet payment at checkout
     */
    public function process_wallet_payment($order_id, $posted, $order) {
        if (!isset($_POST['mcs_use_wallet']) || $_POST['mcs_use_wallet'] != '1') return;
        
        $user_id = $order->get_user_id();
        if (!$user_id) return;
        
        $balance = self::get_balance($user_id);
        $order_total = $order->get_total();
        
        // Get amount to use
        $amount = isset($_POST['mcs_wallet_amount']) ? floatval($_POST['mcs_wallet_amount']) : $balance;
        $amount = min($amount, $balance, $order_total);
        
        if ($amount <= 0) return;
        
        // Debit wallet
        $result = self::debit(
            $user_id,
            $amount,
            self::CAT_ORDER_PAYMENT,
            sprintf('Payment for Order #%d', $order_id),
            'order',
            $order_id
        );
        
        if (is_wp_error($result)) {
            wc_add_notice($result->get_error_message(), 'error');
            return;
        }
        
        // Add negative fee to order
        $fee = new WC_Order_Item_Fee();
        $fee->set_name('Wallet Payment');
        $fee->set_amount(-$amount);
        $fee->set_total(-$amount);
        $fee->set_tax_status('none');
        $order->add_item($fee);
        
        // Add order meta
        $order->update_meta_data('_mcs_wallet_amount_used', $amount);
        $order->add_order_note(sprintf('💰 Wallet payment of %s applied.', wc_price($amount)));
        
        $order->calculate_totals();
        $order->save();
    }
    
    /**
     * Add subscription cashback
     */
    public function add_subscription_cashback($sub_id, $order) {
        if (get_option('mcs_wallet_cashback', 'yes') !== 'yes') return;
        
        $sub = MCS_Database::get_subscription($sub_id);
        if (!$sub) return;
        
        $cashback_percent = MedeCify_Subscription_Model::get_plan_cashback($sub->plan_key);
        if ($cashback_percent <= 0) return;
        
        $cashback_amount = ($sub->total * $cashback_percent) / 100;
        if ($cashback_amount < 1) return;
        
        self::credit(
            $sub->user_id,
            $cashback_amount,
            self::CAT_CASHBACK,
            sprintf('Cashback for Subscription #%d (%s%%)', $sub_id, $cashback_percent),
            'subscription',
            $sub_id
        );
    }
    
    /**
     * Add subscription cashback (static method for external calls)
     */
    public static function add_subscription_cashback_static($sub_id, $order) {
        $instance = self::instance();
        $instance->add_subscription_cashback($sub_id, $order);
    }
    
    /**
     * AJAX: Create funding order
     */
    public function ajax_create_funding_order() {
        check_ajax_referer('mcs_wallet_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please login first'));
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
        
        // Add wallet funding as a fee/product
        $fee = new WC_Order_Item_Fee();
        $fee->set_name('Wallet Funding');
        $fee->set_amount($amount);
        $fee->set_total($amount);
        $fee->set_tax_status('none');
        $order->add_item($fee);
        
        // Calculate bonus
        $bonus = self::calculate_funding_bonus($amount);
        
        // Add meta
        $order->update_meta_data('_mcs_wallet_funding', 'yes');
        $order->update_meta_data('_mcs_wallet_funding_amount', $amount);
        $order->update_meta_data('_mcs_wallet_funding_bonus', $bonus);
        
        $order->calculate_totals();
        $order->save();
        
        wp_send_json_success(array(
            'order_id' => $order->get_id(),
            'redirect' => $order->get_checkout_payment_url(),
        ));
    }
    
    /**
     * Calculate funding bonus based on rules
     */
    public static function calculate_funding_bonus($amount) {
        $bonus_rules = get_option('mcs_wallet_bonus_rules', array());
        
        if (empty($bonus_rules)) {
            // Default rules
            $bonus_rules = array(
                array('min' => 50000, 'bonus' => 5000),
                array('min' => 20000, 'bonus' => 1500),
                array('min' => 10000, 'bonus' => 500),
            );
        }
        
        // Sort by min amount descending
        usort($bonus_rules, function($a, $b) {
            return $b['min'] - $a['min'];
        });
        
        foreach ($bonus_rules as $rule) {
            if ($amount >= floatval($rule['min'])) {
                return floatval($rule['bonus']);
            }
        }
        
        return 0;
    }
    
    /**
     * Process wallet funding order
     */
    public function process_funding_order($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) return;
        
        // Check if this is a wallet funding order
        if ($order->get_meta('_mcs_wallet_funding') !== 'yes') return;
        if ($order->get_meta('_mcs_wallet_funding_processed')) return;
        
        $user_id = $order->get_user_id();
        $amount = floatval($order->get_meta('_mcs_wallet_funding_amount'));
        $bonus = floatval($order->get_meta('_mcs_wallet_funding_bonus'));
        
        if ($amount <= 0 || !$user_id) return;
        
        // Credit wallet with funding amount
        self::credit(
            $user_id,
            $amount,
            self::CAT_FUNDING,
            sprintf('Wallet funding via Order #%d', $order_id),
            'order',
            $order_id
        );
        
        // Credit bonus if any
        if ($bonus > 0) {
            self::credit(
                $user_id,
                $bonus,
                self::CAT_BONUS,
                sprintf('Funding bonus for Order #%d', $order_id),
                'order',
                $order_id
            );
        }
        
        // Mark as processed
        $order->update_meta_data('_mcs_wallet_funding_processed', 'yes');
        $order->add_order_note(sprintf('💰 Wallet funded: %s' . ($bonus > 0 ? ' + %s bonus' : ''), wc_price($amount), wc_price($bonus)));
        $order->save();
    }
    
    /**
     * AJAX: Process withdrawal request
     */
    public function ajax_process_withdrawal() {
        check_ajax_referer('mcs_wallet_nonce', 'nonce');
        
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
        
        $min_withdrawal = floatval(get_option('mcs_wallet_min_withdrawal', 5000));
        $balance = self::get_balance($user_id);
        
        if ($amount < $min_withdrawal) {
            wp_send_json_error(array('message' => sprintf('Minimum withdrawal is %s', wc_price($min_withdrawal))));
        }
        
        if ($amount > $balance) {
            wp_send_json_error(array('message' => 'Insufficient balance'));
        }
        
        if (empty($bank_name) || empty($account_number) || empty($account_name)) {
            wp_send_json_error(array('message' => 'Please provide complete bank details'));
        }
        
        global $wpdb;
        
        // Create withdrawal request
        $wpdb->insert($wpdb->prefix . 'mcs_wallet_withdrawals', array(
            'user_id' => $user_id,
            'amount' => $amount,
            'bank_name' => $bank_name,
            'account_number' => $account_number,
            'account_name' => $account_name,
            'status' => 'pending',
        ));
        
        $withdrawal_id = $wpdb->insert_id;
        
        // Debit wallet immediately (hold funds)
        self::debit(
            $user_id,
            $amount,
            self::CAT_WITHDRAWAL,
            sprintf('Withdrawal Request #%d (Pending)', $withdrawal_id),
            'withdrawal',
            $withdrawal_id
        );
        
        wp_send_json_success(array(
            'message' => 'Withdrawal request submitted. You will be notified once processed.',
            'request_id' => $withdrawal_id,
        ));
    }
    
    /**
     * AJAX: Get wallet balance
     */
    public function ajax_get_balance() {
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Not logged in'));
        }
        
        $balance = self::get_balance(get_current_user_id());
        wp_send_json_success(array('balance' => $balance, 'formatted' => wc_price($balance)));
    }
    
    /**
     * Process order refund to wallet
     */
    public function process_order_refund($order_id, $refund_id) {
        $order = wc_get_order($order_id);
        if (!$order) return;
        
        $user_id = $order->get_user_id();
        if (!$user_id) return;
        
        $refund = wc_get_order($refund_id);
        if (!$refund) return;
        
        $refund_amount = abs($refund->get_total());
        
        // Check if refund to wallet is enabled
        if (get_option('mcs_wallet_refund_enabled', 'yes') === 'yes') {
            self::credit(
                $user_id,
                $refund_amount,
                self::CAT_REFUND,
                sprintf('Refund for Order #%d', $order_id),
                'order',
                $order_id
            );
            
            $order->add_order_note(sprintf('💰 %s refunded to wallet.', wc_price($refund_amount)));
        }
    }
    
    /**
     * Enqueue frontend scripts
     */
    public function enqueue_scripts() {
        if (is_account_page()) {
            wp_localize_script('mcs-frontend', 'mcsWallet', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('mcs_wallet_nonce'),
                'minDeposit' => floatval(get_option('mcs_wallet_min_deposit', 1000)),
                'minWithdrawal' => floatval(get_option('mcs_wallet_min_withdrawal', 5000)),
                'withdrawalEnabled' => get_option('mcs_wallet_withdrawal_enabled', 'no') === 'yes',
            ));
        }
    }
    
    /**
     * Get category label
     */
    public static function get_category_label($category) {
        $labels = array(
            self::CAT_FUNDING => 'Wallet Funding',
            self::CAT_BONUS => 'Bonus',
            self::CAT_CASHBACK => 'Cashback',
            self::CAT_ORDER_PAYMENT => 'Order Payment',
            self::CAT_SUBSCRIPTION_PAYMENT => 'Subscription Payment',
            self::CAT_SUBSCRIPTION_RENEWAL => 'Subscription Renewal',
            self::CAT_ADMIN_CREDIT => 'Admin Credit',
            self::CAT_ADMIN_DEBIT => 'Admin Adjustment',
            self::CAT_REFUND => 'Refund',
            self::CAT_WITHDRAWAL => 'Withdrawal',
            self::CAT_TRANSFER => 'Transfer',
        );
        return isset($labels[$category]) ? $labels[$category] : ucfirst(str_replace('_', ' ', $category));
    }
    
    /**
     * Get category icon
     */
    public static function get_category_icon($category) {
        $icons = array(
            self::CAT_FUNDING => '💳',
            self::CAT_BONUS => '🎁',
            self::CAT_CASHBACK => '💰',
            self::CAT_ORDER_PAYMENT => '🛒',
            self::CAT_SUBSCRIPTION_PAYMENT => '🔁',
            self::CAT_SUBSCRIPTION_RENEWAL => '🔄',
            self::CAT_ADMIN_CREDIT => '⬆️',
            self::CAT_ADMIN_DEBIT => '⬇️',
            self::CAT_REFUND => '↩️',
            self::CAT_WITHDRAWAL => '🏦',
            self::CAT_TRANSFER => '↔️',
        );
        return isset($icons[$category]) ? $icons[$category] : '💵';
    }
    
    /**
     * Get all wallets (admin)
     */
    public static function get_all_wallets($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'limit' => 20,
            'offset' => 0,
            'orderby' => 'balance',
            'order' => 'DESC',
            'search' => '',
        );
        $args = wp_parse_args($args, $defaults);
        
        $join = "LEFT JOIN {$wpdb->users} u ON w.user_id = u.ID";
        $where = '1=1';
        $params = array();
        
        if ($args['search']) {
            $where .= " AND (u.user_email LIKE %s OR u.display_name LIKE %s)";
            $search = '%' . $wpdb->esc_like($args['search']) . '%';
            $params[] = $search;
            $params[] = $search;
        }
        
        $orderby = in_array($args['orderby'], array('balance', 'total_credited', 'created_at')) 
            ? $args['orderby'] : 'balance';
        $order = $args['order'] === 'ASC' ? 'ASC' : 'DESC';
        
        $params[] = intval($args['limit']);
        $params[] = intval($args['offset']);
        
        $sql = "SELECT w.*, u.user_email, u.display_name 
                FROM {$wpdb->prefix}mcs_wallet w 
                $join 
                WHERE $where 
                ORDER BY w.{$orderby} {$order}
                LIMIT %d OFFSET %d";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get global wallet stats (admin)
     */
    public static function get_global_stats() {
        global $wpdb;
        
        return $wpdb->get_row("
            SELECT 
                COUNT(*) as total_wallets,
                SUM(balance) as total_balance,
                SUM(total_credited) as total_credited,
                SUM(total_debited) as total_debited,
                SUM(total_funded) as total_funded,
                SUM(total_cashback) as total_cashback,
                SUM(total_bonus) as total_bonus,
                SUM(total_withdrawn) as total_withdrawn
            FROM {$wpdb->prefix}mcs_wallet
        ");
    }
    
    /**
     * Get pending withdrawals (admin)
     */
    public static function get_pending_withdrawals() {
        global $wpdb;
        return $wpdb->get_results("
            SELECT w.*, u.user_email, u.display_name 
            FROM {$wpdb->prefix}mcs_wallet_withdrawals w
            LEFT JOIN {$wpdb->users} u ON w.user_id = u.ID
            WHERE w.status = 'pending'
            ORDER BY w.created_at ASC
        ");
    }
    
    /**
     * Get all transactions (admin)
     */
    public static function get_all_transactions($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'limit' => 50,
            'offset' => 0,
            'user_id' => 0,
            'type' => '',
            'category' => '',
        );
        $args = wp_parse_args($args, $defaults);
        
        // Support simple limit parameter
        if (is_numeric($args)) {
            $args = array('limit' => intval($args));
        }
        
        $where = array('1=1');
        $params = array();
        
        if (!empty($args['user_id'])) {
            $where[] = 't.user_id = %d';
            $params[] = $args['user_id'];
        }
        
        if (!empty($args['type'])) {
            $where[] = 't.type = %s';
            $params[] = $args['type'];
        }
        
        if (!empty($args['category'])) {
            $where[] = 't.category = %s';
            $params[] = $args['category'];
        }
        
        $limit = isset($args['limit']) ? intval($args['limit']) : 50;
        $offset = isset($args['offset']) ? intval($args['offset']) : 0;
        
        $params[] = $limit;
        $params[] = $offset;
        
        $sql = "SELECT t.*, u.display_name, u.user_email
                FROM {$wpdb->prefix}mcs_wallet_transactions t
                LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
                WHERE " . implode(' AND ', $where) . "
                ORDER BY t.created_at DESC
                LIMIT %d OFFSET %d";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
}
