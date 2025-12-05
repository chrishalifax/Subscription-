<?php
/**
 * MCS Admin - Modern Admin Interface
 * Complete subscription management dashboard with beautiful UI
 * 
 * @version 3.1.1
 */
if (!defined('ABSPATH')) exit;

class MCS_Admin {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'register_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_mcs_admin_update_subscription', array($this, 'ajax_update_subscription'));
    }
    
    /**
     * Register admin menu - Single unified registration
     */
    public function register_menu() {
        add_menu_page(
            'Subscriptions',
            'Subscriptions',
            'manage_woocommerce',
            'mcs-subscriptions',
            array($this, 'render_subscriptions_page'),
            'dashicons-update',
            56
        );
        
        add_submenu_page(
            'mcs-subscriptions',
            'All Subscriptions',
            'All Subscriptions',
            'manage_woocommerce',
            'mcs-subscriptions'
        );
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'mcs-') === false && strpos($hook, 'subscriptions') === false) {
            return;
        }
        
        wp_enqueue_style('mcs-admin', MCS_PLUGIN_URL . 'assets/css/admin.css', array(), MCS_VERSION);
        
        wp_localize_script('jquery', 'mcsAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mcs_admin_nonce'),
        ));
    }
    
    /**
     * Render subscriptions page
     */
    public function render_subscriptions_page() {
        $action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'list';
        
        if ($action === 'view' && isset($_GET['id'])) {
            $this->render_single_subscription(absint($_GET['id']));
            return;
        }
        
        $this->render_subscriptions_list();
    }
    
    /**
     * Render subscriptions list
     */
    private function render_subscriptions_list() {
        global $wpdb;
        
        // Ensure tables exist
        if (!MCS_Database::tables_exist()) {
            MCS_Database::create_tables();
        }
        
        // Get filters
        $status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
        $search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
        
        // Get stats from database directly
        $stats = MCS_Database::get_subscription_stats();
        $total = intval($stats->total);
        $active = intval($stats->active);
        $paused = intval($stats->paused);
        $cancelled = intval($stats->cancelled);
        $revenue = floatval($stats->revenue);
        $savings = floatval($stats->savings);
        
        // Get subscriptions
        $args = array('limit' => 50);
        if ($status_filter) $args['status'] = $status_filter;
        if ($search) $args['search'] = $search;
        
        $subscriptions = MCS_Database::get_all_subscriptions($args);
        ?>
        <div class="wrap mcs-admin-wrap">
            <div class="mcs-admin-header">
                <h1>🔁 Subscription Management</h1>
                <p class="mcs-admin-subtitle">Manage all customer subscriptions from one place</p>
            </div>
            
            <!-- Stats Cards -->
            <div class="mcs-stats-grid">
                <div class="mcs-stat-card mcs-stat-total">
                    <div class="mcs-stat-icon">📊</div>
                    <div class="mcs-stat-content">
                        <span class="mcs-stat-number"><?php echo number_format($total); ?></span>
                        <span class="mcs-stat-label">Total Subscriptions</span>
                    </div>
                </div>
                
                <div class="mcs-stat-card mcs-stat-active">
                    <div class="mcs-stat-icon">✅</div>
                    <div class="mcs-stat-content">
                        <span class="mcs-stat-number"><?php echo number_format($active); ?></span>
                        <span class="mcs-stat-label">Active</span>
                    </div>
                </div>
                
                <div class="mcs-stat-card mcs-stat-paused">
                    <div class="mcs-stat-icon">⏸️</div>
                    <div class="mcs-stat-content">
                        <span class="mcs-stat-number"><?php echo number_format($paused); ?></span>
                        <span class="mcs-stat-label">Paused</span>
                    </div>
                </div>
                
                <div class="mcs-stat-card mcs-stat-cancelled">
                    <div class="mcs-stat-icon">❌</div>
                    <div class="mcs-stat-content">
                        <span class="mcs-stat-number"><?php echo number_format($cancelled); ?></span>
                        <span class="mcs-stat-label">Cancelled</span>
                    </div>
                </div>
                
                <div class="mcs-stat-card mcs-stat-revenue">
                    <div class="mcs-stat-icon">💰</div>
                    <div class="mcs-stat-content">
                        <span class="mcs-stat-number"><?php echo wc_price($revenue); ?></span>
                        <span class="mcs-stat-label">Total Revenue</span>
                    </div>
                </div>
                
                <div class="mcs-stat-card mcs-stat-savings">
                    <div class="mcs-stat-icon">🎁</div>
                    <div class="mcs-stat-content">
                        <span class="mcs-stat-number"><?php echo wc_price($savings); ?></span>
                        <span class="mcs-stat-label">Customer Savings</span>
                    </div>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="mcs-filters-bar">
                <form method="get" class="mcs-filters-form">
                    <input type="hidden" name="page" value="mcs-subscriptions">
                    
                    <div class="mcs-filter-group">
                        <label>Status:</label>
                        <select name="status">
                            <option value="">All Statuses</option>
                            <option value="active" <?php selected($status_filter, 'active'); ?>>Active</option>
                            <option value="paused" <?php selected($status_filter, 'paused'); ?>>Paused</option>
                            <option value="cancelled" <?php selected($status_filter, 'cancelled'); ?>>Cancelled</option>
                            <option value="expired" <?php selected($status_filter, 'expired'); ?>>Expired</option>
                        </select>
                    </div>
                    
                    <div class="mcs-filter-group">
                        <label>Search:</label>
                        <input type="text" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Customer name, email, or ID">
                    </div>
                    
                    <button type="submit" class="button">🔍 Filter</button>
                    <a href="?page=mcs-subscriptions" class="button">Reset</a>
                </form>
            </div>
            
            <!-- Subscriptions Table -->
            <div class="mcs-table-wrap">
                <table class="mcs-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Plan</th>
                            <th>Type</th>
                            <th>Delivery</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Next Renewal</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($subscriptions): foreach ($subscriptions as $sub): 
                            $user = get_userdata($sub->user_id);
                            $plan_label = MCS_Subscription::get_plan_label($sub->plan_key);
                            $delivery_labels = array(
                                'bulk' => 'Full Supply',
                                'monthly' => 'Monthly',
                                'bimonthly' => 'Every 2 Months',
                                'quarterly' => 'Quarterly',
                            );
                            $delivery_label = isset($delivery_labels[$sub->delivery_schedule]) ? $delivery_labels[$sub->delivery_schedule] : $sub->delivery_schedule;
                        ?>
                        <tr class="mcs-row-<?php echo esc_attr($sub->status); ?>">
                            <td><a href="?page=mcs-subscriptions&action=view&id=<?php echo $sub->id; ?>">#<?php echo $sub->id; ?></a></td>
                            <td>
                                <?php if ($user): ?>
                                <strong><?php echo esc_html($user->display_name); ?></strong><br>
                                <small><?php echo esc_html($user->user_email); ?></small>
                                <?php else: ?>
                                <span style="color:#999;">User #<?php echo $sub->user_id; ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($plan_label); ?></td>
                            <td>
                                <?php if ($sub->auto_renew): ?>
                                <span class="mcs-badge mcs-badge-recurring">🔄 Auto</span>
                                <?php else: ?>
                                <span class="mcs-badge mcs-badge-onetime">📦 One-Time</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($delivery_label); ?></td>
                            <td><strong><?php echo wc_price($sub->total); ?></strong></td>
                            <td><?php echo MCS_Subscription::get_status_badge($sub->status); ?></td>
                            <td>
                                <?php if ($sub->next_renewal_date && $sub->status === 'active'): ?>
                                <?php echo date_i18n('M j, Y', strtotime($sub->next_renewal_date)); ?>
                                <?php else: ?>
                                <span style="color:#999;">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="?page=mcs-subscriptions&action=view&id=<?php echo $sub->id; ?>" class="button button-small">View</a>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 40px; color: #666;">
                                <span style="font-size: 48px; display: block; margin-bottom: 10px;">📭</span>
                                No subscriptions found.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <style>
        .mcs-admin-wrap { max-width: 1400px; }
        .mcs-admin-header { margin-bottom: 30px; }
        .mcs-admin-header h1 { font-size: 28px; color: #1d2327; margin-bottom: 5px; }
        .mcs-admin-subtitle { color: #666; font-size: 14px; }
        
        .mcs-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .mcs-stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border: 1px solid #e0e0e0;
        }
        .mcs-stat-icon { font-size: 32px; }
        .mcs-stat-number { font-size: 24px; font-weight: 700; display: block; color: #1d2327; }
        .mcs-stat-label { font-size: 12px; color: #666; text-transform: uppercase; }
        
        .mcs-stat-active { border-left: 4px solid #4caf50; }
        .mcs-stat-paused { border-left: 4px solid #ff9800; }
        .mcs-stat-cancelled { border-left: 4px solid #f44336; }
        .mcs-stat-revenue { border-left: 4px solid #00796b; }
        .mcs-stat-savings { border-left: 4px solid #9c27b0; }
        
        .mcs-filters-bar {
            background: #fff;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #e0e0e0;
        }
        .mcs-filters-form { display: flex; gap: 15px; align-items: center; flex-wrap: wrap; }
        .mcs-filter-group { display: flex; align-items: center; gap: 8px; }
        .mcs-filter-group label { font-weight: 600; color: #666; font-size: 13px; }
        
        .mcs-table-wrap {
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border: 1px solid #e0e0e0;
        }
        .mcs-table { width: 100%; border-collapse: collapse; }
        .mcs-table th, .mcs-table td { padding: 14px 15px; text-align: left; border-bottom: 1px solid #e0e0e0; }
        .mcs-table th { background: #f8f9fa; font-weight: 600; font-size: 12px; text-transform: uppercase; color: #666; }
        .mcs-table tr:hover { background: #f9fafb; }
        
        .mcs-badge { padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; }
        .mcs-badge-recurring { background: #e3f2fd; color: #1976d2; }
        .mcs-badge-onetime { background: #f3e5f5; color: #7b1fa2; }
        
        .mcs-row-paused { background: #fff8e1; }
        .mcs-row-cancelled { background: #ffebee; }
        </style>
        <?php
    }
    
    /**
     * Render single subscription view
     */
    private function render_single_subscription($id) {
        $sub = MCS_Database::get_subscription($id);
        
        if (!$sub) {
            echo '<div class="wrap"><div class="notice notice-error"><p>Subscription not found.</p></div></div>';
            return;
        }
        
        $user = get_userdata($sub->user_id);
        $items = MCS_Database::get_subscription_items($id);
        $logs = MCS_Database::get_subscription_logs($id);
        $order = $sub->order_id ? wc_get_order($sub->order_id) : null;
        $plan_label = MCS_Subscription::get_plan_label($sub->plan_key);
        
        // Get family member if applicable
        $family_member = null;
        if ($sub->dependent_id > 0) {
            $family_member = MCS_Family::get($sub->dependent_id);
        }
        
        $delivery_labels = array(
            'bulk' => 'Full Supply at Once',
            'monthly' => 'Monthly Delivery',
            'bimonthly' => 'Every 2 Months',
            'quarterly' => 'Every 3 Months',
        );
        $delivery_label = isset($delivery_labels[$sub->delivery_schedule]) ? $delivery_labels[$sub->delivery_schedule] : $sub->delivery_schedule;
        ?>
        <div class="wrap mcs-admin-wrap">
            <a href="?page=mcs-subscriptions" class="mcs-back-link">← Back to All Subscriptions</a>
            
            <div class="mcs-admin-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <h1>Subscription #<?php echo $id; ?></h1>
                    <p class="mcs-admin-subtitle">Created on <?php echo date_i18n('F j, Y g:i a', strtotime($sub->created_at)); ?></p>
                </div>
                <div>
                    <?php echo MCS_Subscription::get_status_badge($sub->status); ?>
                </div>
            </div>
            
            <div class="mcs-detail-grid">
                <!-- Subscription Details -->
                <div class="mcs-detail-card">
                    <div class="mcs-card-header">
                        <h2>📦 Subscription Details</h2>
                    </div>
                    <div class="mcs-card-body">
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Plan</span>
                            <span class="mcs-info-value"><?php echo esc_html($plan_label); ?></span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Type</span>
                            <span class="mcs-info-value"><?php echo $sub->auto_renew ? '🔄 Auto-Renewal' : '📦 One-Time'; ?></span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Delivery Schedule</span>
                            <span class="mcs-info-value"><?php echo esc_html($delivery_label); ?></span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Discount</span>
                            <span class="mcs-info-value"><?php echo $sub->discount_percent > 0 ? $sub->discount_percent . '%' : 'None'; ?></span>
                        </div>
                        <div class="mcs-info-row mcs-total-row">
                            <span class="mcs-info-label"><strong>Total Amount</strong></span>
                            <span class="mcs-info-value" style="color: #00796b; font-size: 18px;"><?php echo wc_price($sub->total); ?></span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Total Savings</span>
                            <span class="mcs-info-value" style="color: #4caf50;"><?php echo wc_price($sub->total_savings); ?></span>
                        </div>
                        <?php if ($sub->next_renewal_date && $sub->status === 'active'): ?>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Next Renewal</span>
                            <span class="mcs-info-value" style="color: #ff9800; font-weight: bold;"><?php echo date_i18n('F j, Y', strtotime($sub->next_renewal_date)); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Renewal Count</span>
                            <span class="mcs-info-value"><?php echo intval($sub->renewal_count); ?></span>
                        </div>
                    </div>
                    <div class="mcs-card-actions">
                        <?php if ($sub->status === 'active'): ?>
                        <button class="button mcs-action-btn" data-action="pause" data-id="<?php echo $id; ?>">⏸️ Pause</button>
                        <button class="button button-danger mcs-action-btn" data-action="cancel" data-id="<?php echo $id; ?>">❌ Cancel</button>
                        <?php elseif ($sub->status === 'paused'): ?>
                        <button class="button button-primary mcs-action-btn" data-action="resume" data-id="<?php echo $id; ?>">▶️ Resume</button>
                        <button class="button button-danger mcs-action-btn" data-action="cancel" data-id="<?php echo $id; ?>">❌ Cancel</button>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Customer Details -->
                <div class="mcs-detail-card">
                    <div class="mcs-card-header">
                        <h2>👤 Customer</h2>
                    </div>
                    <div class="mcs-card-body">
                        <?php if ($user): ?>
                        <div class="mcs-customer-profile">
                            <span class="mcs-profile-avatar">👤</span>
                            <div class="mcs-profile-info">
                                <strong><?php echo esc_html($user->display_name); ?></strong>
                                <span><?php echo esc_html($user->user_email); ?></span>
                            </div>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">User ID</span>
                            <span class="mcs-info-value">#<?php echo $sub->user_id; ?></span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Member Since</span>
                            <span class="mcs-info-value"><?php echo date_i18n('M j, Y', strtotime($user->user_registered)); ?></span>
                        </div>
                        <?php else: ?>
                        <p style="color: #666;">User not found (ID: <?php echo $sub->user_id; ?>)</p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php if ($family_member): ?>
                <!-- Family Member Details -->
                <div class="mcs-detail-card">
                    <div class="mcs-card-header">
                        <h2>👨‍👩‍👧 Family Member</h2>
                    </div>
                    <div class="mcs-card-body">
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Name</span>
                            <span class="mcs-info-value"><?php echo esc_html($family_member->name); ?></span>
                        </div>
                        <?php if ($family_member->relationship): ?>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Relationship</span>
                            <span class="mcs-info-value"><?php echo esc_html($family_member->relationship); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($family_member->phone): ?>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Phone</span>
                            <span class="mcs-info-value"><?php echo esc_html($family_member->phone); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($family_member->address || $family_member->city || $family_member->state): ?>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Delivery Address</span>
                            <span class="mcs-info-value">
                                <?php 
                                $addr_parts = array_filter(array(
                                    $family_member->address,
                                    $family_member->city,
                                    $family_member->state
                                ));
                                echo esc_html(implode(', ', $addr_parts));
                                ?>
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if ($order): ?>
                <!-- Order Details -->
                <div class="mcs-detail-card">
                    <div class="mcs-card-header">
                        <h2>🧾 Original Order</h2>
                    </div>
                    <div class="mcs-card-body">
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Order ID</span>
                            <span class="mcs-info-value">
                                <a href="<?php echo admin_url('post.php?post=' . $order->get_id() . '&action=edit'); ?>">#<?php echo $order->get_id(); ?></a>
                            </span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Order Date</span>
                            <span class="mcs-info-value"><?php echo $order->get_date_created()->date_i18n('M j, Y g:i a'); ?></span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Order Status</span>
                            <span class="mcs-info-value"><?php echo wc_get_order_status_name($order->get_status()); ?></span>
                        </div>
                        <div class="mcs-info-row">
                            <span class="mcs-info-label">Order Total</span>
                            <span class="mcs-info-value"><?php echo $order->get_formatted_order_total(); ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Subscription Items -->
            <div class="mcs-detail-card mcs-full-width">
                <div class="mcs-card-header">
                    <h2>📦 Subscription Items</h2>
                </div>
                <div class="mcs-card-body">
                    <table class="mcs-items-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Quantity</th>
                                <th>Regular Price</th>
                                <th>Subscription Price</th>
                                <th>Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($items): foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html($item->product_name); ?></strong>
                                    <br><small>ID: <?php echo $item->product_id; ?></small>
                                </td>
                                <td><?php echo $item->quantity; ?></td>
                                <td><?php echo wc_price($item->regular_price); ?></td>
                                <td style="color: #4caf50;"><?php echo wc_price($item->subscription_price); ?></td>
                                <td><strong><?php echo wc_price($item->line_total); ?></strong></td>
                            </tr>
                            <?php endforeach; else: ?>
                            <tr><td colspan="5" style="text-align: center; padding: 20px;">No items found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Activity Log -->
            <div class="mcs-detail-card mcs-full-width">
                <div class="mcs-card-header">
                    <h2>📜 Activity Log</h2>
                </div>
                <div class="mcs-card-body">
                    <?php if ($logs): ?>
                    <div class="mcs-activity-log">
                        <?php foreach ($logs as $log): ?>
                        <div class="mcs-log-item">
                            <div class="mcs-log-icon">
                                <?php 
                                $icons = array('created' => '✨', 'renewed' => '🔄', 'status_changed' => '📝', 'paused' => '⏸️', 'cancelled' => '❌', 'upgraded' => '⬆️');
                                echo isset($icons[$log->action]) ? $icons[$log->action] : '📋';
                                ?>
                            </div>
                            <div class="mcs-log-content">
                                <strong><?php echo esc_html(ucfirst(str_replace('_', ' ', $log->action))); ?></strong>
                                <p><?php echo esc_html($log->notes); ?></p>
                                <small><?php echo date_i18n('M j, Y g:i a', strtotime($log->created_at)); ?></small>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p style="text-align: center; color: #666; padding: 20px;">No activity recorded yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <style>
        .mcs-back-link { text-decoration: none; color: #00796b; margin-bottom: 10px; display: inline-block; }
        .mcs-back-link:hover { color: #004d40; }
        
        .mcs-detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .mcs-detail-card { background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); overflow: hidden; border: 1px solid #e0e0e0; }
        .mcs-full-width { grid-column: 1 / -1; }
        .mcs-card-header { padding: 20px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center; }
        .mcs-card-header h2 { margin: 0; font-size: 16px; color: #1d2327; }
        .mcs-card-body { padding: 20px; }
        .mcs-card-actions { padding: 15px 20px; background: #f8f9fa; border-top: 1px solid #e0e0e0; display: flex; gap: 10px; }
        
        .mcs-info-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #f0f0f0; }
        .mcs-info-row:last-child { border-bottom: none; }
        .mcs-info-label { color: #666; }
        .mcs-info-value { font-weight: 600; color: #1d2327; }
        .mcs-total-row { background: #f8f9fa; margin: 10px -20px; padding: 15px 20px !important; }
        
        .mcs-customer-profile { display: flex; align-items: center; gap: 15px; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid #e0e0e0; }
        .mcs-profile-avatar { font-size: 40px; }
        .mcs-profile-info { display: flex; flex-direction: column; }
        .mcs-profile-info strong { font-size: 16px; }
        .mcs-profile-info span { color: #666; font-size: 13px; }
        
        .mcs-items-table { width: 100%; border-collapse: collapse; }
        .mcs-items-table th, .mcs-items-table td { padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0; }
        .mcs-items-table th { background: #f8f9fa; font-weight: 600; font-size: 12px; text-transform: uppercase; }
        
        .mcs-activity-log { display: flex; flex-direction: column; gap: 15px; }
        .mcs-log-item { display: flex; gap: 15px; padding: 15px; background: #f8f9fa; border-radius: 8px; }
        .mcs-log-icon { font-size: 24px; }
        .mcs-log-content { flex: 1; }
        .mcs-log-content strong { color: #1d2327; }
        .mcs-log-content p { margin: 5px 0; color: #666; font-size: 13px; }
        .mcs-log-content small { color: #999; }
        
        .button-danger { background: #dc3545 !important; border-color: #dc3545 !important; color: #fff !important; }
        .button-danger:hover { background: #c82333 !important; border-color: #bd2130 !important; }
        </style>
        
        <script>
        jQuery(function($) {
            $('.mcs-action-btn').on('click', function() {
                var $btn = $(this);
                var action = $btn.data('action');
                var id = $btn.data('id');
                
                if (!confirm('Are you sure you want to ' + action + ' this subscription?')) return;
                
                $.post(mcsAdmin.ajaxUrl, {
                    action: 'mcs_admin_update_subscription',
                    subscription_id: id,
                    status_action: action,
                    _wpnonce: mcsAdmin.nonce
                }, function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert('Error: ' + response.data.message);
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    /**
     * AJAX: Update subscription status
     */
    public function ajax_update_subscription() {
        check_ajax_referer('mcs_admin_nonce', '_wpnonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }
        
        $sub_id = absint($_POST['subscription_id'] ?? 0);
        $action = sanitize_text_field($_POST['status_action'] ?? '');
        
        if (!$sub_id || !$action) {
            wp_send_json_error(array('message' => 'Invalid request'));
        }
        
        $status_map = array(
            'pause' => 'paused',
            'resume' => 'active',
            'cancel' => 'cancelled',
        );
        
        if (!isset($status_map[$action])) {
            wp_send_json_error(array('message' => 'Invalid action'));
        }
        
        $result = MCS_Database::update_status($sub_id, $status_map[$action], 'Status changed by admin');
        
        if ($result !== false) {
            wp_send_json_success(array('message' => 'Subscription updated'));
        } else {
            wp_send_json_error(array('message' => 'Failed to update subscription'));
        }
    }
}
