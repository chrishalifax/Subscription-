<?php
/**
 * MCS Admin Settings - Plugin Configuration
 * Comprehensive settings for subscriptions, wallet, family, and customization
 * 
 * @version 3.1.1
 */
if (!defined('ABSPATH')) exit;

class MCS_Admin_Settings {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'), 20);
        add_action('admin_init', array($this, 'register_settings'));
    }
    
    public function add_settings_page() {
        add_submenu_page(
            'mcs-subscriptions',
            'Settings',
            '⚙️ Settings',
            'manage_woocommerce',
            'mcs-settings',
            array($this, 'render_settings_page')
        );
        
        add_submenu_page(
            'mcs-subscriptions',
            'Analytics',
            '📊 Analytics',
            'manage_woocommerce',
            'mcs-analytics',
            array('MCS_Admin_Analytics', 'render_page')
        );
    }
    
    public function register_settings() {
        // General subscription settings
        register_setting('mcs_settings', 'mcs_enabled');
        register_setting('mcs_settings', 'mcs_allow_cancellation');
        register_setting('mcs_settings', 'mcs_allow_skip');
        register_setting('mcs_settings', 'mcs_allow_pause');
        register_setting('mcs_settings', 'mcs_allow_recurring');
        register_setting('mcs_settings', 'mcs_renewal_reminder_days');
        
        // Plan settings
        register_setting('mcs_settings', 'mcs_plan_enabled_1_month');
        register_setting('mcs_settings', 'mcs_plan_enabled_2_months');
        register_setting('mcs_settings', 'mcs_plan_enabled_3_months');
        register_setting('mcs_settings', 'mcs_plan_enabled_4_months');
        register_setting('mcs_settings', 'mcs_plan_enabled_6_months');
        register_setting('mcs_settings', 'mcs_plan_enabled_1_year');
        
        // Discount settings
        register_setting('mcs_settings', 'mcs_discount_1_month');
        register_setting('mcs_settings', 'mcs_discount_2_months');
        register_setting('mcs_settings', 'mcs_discount_3_months');
        register_setting('mcs_settings', 'mcs_discount_4_months');
        register_setting('mcs_settings', 'mcs_discount_6_months');
        register_setting('mcs_settings', 'mcs_discount_1_year');
        
        // Delivery settings
        register_setting('mcs_settings', 'mcs_delivery_bulk');
        register_setting('mcs_settings', 'mcs_delivery_monthly');
        register_setting('mcs_settings', 'mcs_delivery_bimonthly');
        register_setting('mcs_settings', 'mcs_delivery_quarterly');
        
        // Customization
        register_setting('mcs_settings', 'mcs_box_cancel_text');
        register_setting('mcs_settings', 'mcs_box_skip_text');
        register_setting('mcs_settings', 'mcs_box_pause_text');
        register_setting('mcs_settings', 'mcs_box_delivery_text');
        register_setting('mcs_settings', 'mcs_box_extra_features');
        
        // Wallet settings
        register_setting('mcs_settings', 'mcs_wallet_enabled');
        register_setting('mcs_settings', 'mcs_wallet_funding');
        register_setting('mcs_settings', 'mcs_wallet_min_deposit');
        register_setting('mcs_settings', 'mcs_wallet_withdrawal_enabled');
        register_setting('mcs_settings', 'mcs_wallet_min_withdrawal');
        register_setting('mcs_settings', 'mcs_wallet_cashback');
        register_setting('mcs_settings', 'mcs_wallet_cashback_percent');
        register_setting('mcs_settings', 'mcs_wallet_bonus_enabled');
        register_setting('mcs_settings', 'mcs_wallet_bonus_threshold');
        register_setting('mcs_settings', 'mcs_wallet_bonus_percent');
        
        // Cashback per plan
        register_setting('mcs_settings', 'mcs_cashback_3_months');
        register_setting('mcs_settings', 'mcs_cashback_6_months');
        register_setting('mcs_settings', 'mcs_cashback_1_year');
        
        // Family settings
        register_setting('mcs_settings', 'mcs_family_enabled');
        register_setting('mcs_settings', 'mcs_family_max_members');
        register_setting('mcs_settings', 'mcs_family_notify_member');
    }
    
    public function render_settings_page() {
        if (isset($_POST['mcs_save_settings']) && check_admin_referer('mcs_settings_nonce')) {
            $this->save_settings();
            echo '<div class="notice notice-success"><p>✅ Settings saved successfully!</p></div>';
        }
        
        if (isset($_POST['mcs_trigger_cron']) && check_admin_referer('mcs_settings_nonce')) {
            $task = sanitize_text_field($_POST['cron_task']);
            if (class_exists('MCS_Cron')) {
                MCS_Cron::manual_trigger($task);
            }
            echo '<div class="notice notice-success"><p>✅ Cron task triggered!</p></div>';
        }
        
        if (isset($_POST['mcs_recreate_tables']) && check_admin_referer('mcs_settings_nonce')) {
            MCS_Database::force_create_tables();
            echo '<div class="notice notice-success"><p>✅ Database tables recreated!</p></div>';
        }
        
        $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'subscription';
        ?>
        <div class="wrap mcs-settings-wrap">
            <h1>⚙️ MedeCify Subscription Settings</h1>
            
            <nav class="nav-tab-wrapper">
                <a href="?page=mcs-settings&tab=subscription" class="nav-tab <?php echo $active_tab === 'subscription' ? 'nav-tab-active' : ''; ?>">📦 Subscription</a>
                <a href="?page=mcs-settings&tab=plans" class="nav-tab <?php echo $active_tab === 'plans' ? 'nav-tab-active' : ''; ?>">📋 Plans</a>
                <a href="?page=mcs-settings&tab=wallet" class="nav-tab <?php echo $active_tab === 'wallet' ? 'nav-tab-active' : ''; ?>">💰 Wallet</a>
                <a href="?page=mcs-settings&tab=family" class="nav-tab <?php echo $active_tab === 'family' ? 'nav-tab-active' : ''; ?>">👨‍👩‍👧 Family</a>
                <a href="?page=mcs-settings&tab=customization" class="nav-tab <?php echo $active_tab === 'customization' ? 'nav-tab-active' : ''; ?>">🎨 Customization</a>
                <a href="?page=mcs-settings&tab=tools" class="nav-tab <?php echo $active_tab === 'tools' ? 'nav-tab-active' : ''; ?>">🔧 Tools</a>
            </nav>
            
            <form method="post" class="mcs-settings-form">
                <?php wp_nonce_field('mcs_settings_nonce'); ?>
                
                <?php if ($active_tab === 'subscription'): ?>
                <div class="mcs-settings-section">
                    <h2>📦 Subscription Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th>Enable Subscriptions</th>
                            <td>
                                <label class="mcs-switch">
                                    <input type="checkbox" name="mcs_enabled" value="yes" <?php checked(get_option('mcs_enabled', 'yes'), 'yes'); ?>>
                                    <span class="mcs-slider"></span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Allow Recurring (Auto-Renew)</th>
                            <td>
                                <label class="mcs-switch">
                                    <input type="checkbox" name="mcs_allow_recurring" value="yes" <?php checked(get_option('mcs_allow_recurring', 'yes'), 'yes'); ?>>
                                    <span class="mcs-slider"></span>
                                </label>
                                <p class="description">Allow customers to enable auto-renewal for subscriptions</p>
                            </td>
                        </tr>
                        <tr>
                            <th>Allow Cancellation</th>
                            <td>
                                <label class="mcs-switch">
                                    <input type="checkbox" name="mcs_allow_cancellation" value="yes" <?php checked(get_option('mcs_allow_cancellation', 'yes'), 'yes'); ?>>
                                    <span class="mcs-slider"></span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Allow Skip Delivery</th>
                            <td>
                                <label class="mcs-switch">
                                    <input type="checkbox" name="mcs_allow_skip" value="yes" <?php checked(get_option('mcs_allow_skip', 'yes'), 'yes'); ?>>
                                    <span class="mcs-slider"></span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Allow Pause</th>
                            <td>
                                <label class="mcs-switch">
                                    <input type="checkbox" name="mcs_allow_pause" value="yes" <?php checked(get_option('mcs_allow_pause', 'yes'), 'yes'); ?>>
                                    <span class="mcs-slider"></span>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Renewal Reminder Days</th>
                            <td>
                                <input type="text" name="mcs_renewal_reminder_days" value="<?php echo esc_attr(get_option('mcs_renewal_reminder_days', '14,7,3')); ?>" class="regular-text">
                                <p class="description">Comma-separated days before renewal to send reminders (e.g., 14,7,3)</p>
                            </td>
                        </tr>
                    </table>
                    
                    <h3>🚚 Delivery Options</h3>
                    <table class="form-table">
                        <tr>
                            <th>Full Supply at Once</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_delivery_bulk" value="yes" <?php checked(get_option('mcs_delivery_bulk', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>Monthly Delivery</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_delivery_monthly" value="yes" <?php checked(get_option('mcs_delivery_monthly', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>Every 2 Months</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_delivery_bimonthly" value="yes" <?php checked(get_option('mcs_delivery_bimonthly', 'no'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>Quarterly</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_delivery_quarterly" value="yes" <?php checked(get_option('mcs_delivery_quarterly', 'no'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                    </table>
                </div>
                
                <?php elseif ($active_tab === 'plans'): ?>
                <div class="mcs-settings-section">
                    <h2>📋 Subscription Plans</h2>
                    <p>Enable/disable plans and set discounts for each duration.</p>
                    
                    <h3>Enabled Plans</h3>
                    <table class="form-table">
                        <tr>
                            <th>1 Month</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_plan_enabled_1_month" value="yes" <?php checked(get_option('mcs_plan_enabled_1_month', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>2 Months</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_plan_enabled_2_months" value="yes" <?php checked(get_option('mcs_plan_enabled_2_months', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>3 Months</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_plan_enabled_3_months" value="yes" <?php checked(get_option('mcs_plan_enabled_3_months', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>4 Months</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_plan_enabled_4_months" value="yes" <?php checked(get_option('mcs_plan_enabled_4_months', 'no'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>6 Months</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_plan_enabled_6_months" value="yes" <?php checked(get_option('mcs_plan_enabled_6_months', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                        <tr>
                            <th>1 Year</th>
                            <td><label class="mcs-switch"><input type="checkbox" name="mcs_plan_enabled_1_year" value="yes" <?php checked(get_option('mcs_plan_enabled_1_year', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td>
                        </tr>
                    </table>
                    
                    <h3>💰 Plan Discounts (%)</h3>
                    <table class="form-table">
                        <tr><th>1 Month</th><td><input type="number" name="mcs_discount_1_month" value="<?php echo esc_attr(get_option('mcs_discount_1_month', 0)); ?>" min="0" max="100" step="0.5">%</td></tr>
                        <tr><th>2 Months</th><td><input type="number" name="mcs_discount_2_months" value="<?php echo esc_attr(get_option('mcs_discount_2_months', 2)); ?>" min="0" max="100" step="0.5">%</td></tr>
                        <tr><th>3 Months</th><td><input type="number" name="mcs_discount_3_months" value="<?php echo esc_attr(get_option('mcs_discount_3_months', 3)); ?>" min="0" max="100" step="0.5">%</td></tr>
                        <tr><th>4 Months</th><td><input type="number" name="mcs_discount_4_months" value="<?php echo esc_attr(get_option('mcs_discount_4_months', 5)); ?>" min="0" max="100" step="0.5">%</td></tr>
                        <tr><th>6 Months</th><td><input type="number" name="mcs_discount_6_months" value="<?php echo esc_attr(get_option('mcs_discount_6_months', 7)); ?>" min="0" max="100" step="0.5">%</td></tr>
                        <tr><th>1 Year</th><td><input type="number" name="mcs_discount_1_year" value="<?php echo esc_attr(get_option('mcs_discount_1_year', 12)); ?>" min="0" max="100" step="0.5">%</td></tr>
                    </table>
                    
                    <h3>🎁 Cashback per Plan (%)</h3>
                    <p class="description">Extra wallet cashback for longer plans (in addition to regular cashback).</p>
                    <table class="form-table">
                        <tr><th>3 Months</th><td><input type="number" name="mcs_cashback_3_months" value="<?php echo esc_attr(get_option('mcs_cashback_3_months', 2)); ?>" min="0" max="50" step="0.5">%</td></tr>
                        <tr><th>6 Months</th><td><input type="number" name="mcs_cashback_6_months" value="<?php echo esc_attr(get_option('mcs_cashback_6_months', 5)); ?>" min="0" max="50" step="0.5">%</td></tr>
                        <tr><th>1 Year</th><td><input type="number" name="mcs_cashback_1_year" value="<?php echo esc_attr(get_option('mcs_cashback_1_year', 10)); ?>" min="0" max="50" step="0.5">%</td></tr>
                    </table>
                </div>
                
                <?php elseif ($active_tab === 'wallet'): ?>
                <div class="mcs-settings-section">
                    <h2>💰 Wallet Settings</h2>
                    <table class="form-table">
                        <tr><th>Enable Wallet</th><td><label class="mcs-switch"><input type="checkbox" name="mcs_wallet_enabled" value="yes" <?php checked(get_option('mcs_wallet_enabled', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td></tr>
                        <tr><th>Enable Funding</th><td><label class="mcs-switch"><input type="checkbox" name="mcs_wallet_funding" value="yes" <?php checked(get_option('mcs_wallet_funding', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td></tr>
                        <tr><th>Min Deposit (₦)</th><td><input type="number" name="mcs_wallet_min_deposit" value="<?php echo esc_attr(get_option('mcs_wallet_min_deposit', 1000)); ?>" min="100"></td></tr>
                        <tr><th>Enable Withdrawals</th><td><label class="mcs-switch"><input type="checkbox" name="mcs_wallet_withdrawal_enabled" value="yes" <?php checked(get_option('mcs_wallet_withdrawal_enabled', 'no'), 'yes'); ?>><span class="mcs-slider"></span></label></td></tr>
                        <tr><th>Min Withdrawal (₦)</th><td><input type="number" name="mcs_wallet_min_withdrawal" value="<?php echo esc_attr(get_option('mcs_wallet_min_withdrawal', 5000)); ?>" min="1000"></td></tr>
                    </table>
                    <h3>🎁 Cashback & Bonus</h3>
                    <table class="form-table">
                        <tr><th>Enable Cashback</th><td><label class="mcs-switch"><input type="checkbox" name="mcs_wallet_cashback" value="yes" <?php checked(get_option('mcs_wallet_cashback', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td></tr>
                        <tr><th>Cashback %</th><td><input type="number" name="mcs_wallet_cashback_percent" value="<?php echo esc_attr(get_option('mcs_wallet_cashback_percent', 2)); ?>" min="0" max="50" step="0.5">%</td></tr>
                        <tr><th>Enable Funding Bonus</th><td><label class="mcs-switch"><input type="checkbox" name="mcs_wallet_bonus_enabled" value="yes" <?php checked(get_option('mcs_wallet_bonus_enabled', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td></tr>
                        <tr><th>Bonus Threshold (₦)</th><td><input type="number" name="mcs_wallet_bonus_threshold" value="<?php echo esc_attr(get_option('mcs_wallet_bonus_threshold', 10000)); ?>" min="0"></td></tr>
                        <tr><th>Bonus %</th><td><input type="number" name="mcs_wallet_bonus_percent" value="<?php echo esc_attr(get_option('mcs_wallet_bonus_percent', 5)); ?>" min="0" max="50" step="0.5">%</td></tr>
                    </table>
                </div>
                
                <?php elseif ($active_tab === 'family'): ?>
                <div class="mcs-settings-section">
                    <h2>👨‍👩‍👧 Family Settings</h2>
                    <table class="form-table">
                        <tr><th>Enable Family Feature</th><td><label class="mcs-switch"><input type="checkbox" name="mcs_family_enabled" value="yes" <?php checked(get_option('mcs_family_enabled', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label></td></tr>
                        <tr><th>Max Family Members</th><td><input type="number" name="mcs_family_max_members" value="<?php echo esc_attr(get_option('mcs_family_max_members', 10)); ?>" min="1" max="50"></td></tr>
                        <tr><th>Notify Family Member</th><td><label class="mcs-switch"><input type="checkbox" name="mcs_family_notify_member" value="yes" <?php checked(get_option('mcs_family_notify_member', 'yes'), 'yes'); ?>><span class="mcs-slider"></span></label><p class="description">Email family member when order placed for them</p></td></tr>
                    </table>
                </div>
                
                <?php elseif ($active_tab === 'customization'): ?>
                <div class="mcs-settings-section">
                    <h2>🎨 Subscription Box Text</h2>
                    <p>Customize the feature text displayed on product pages.</p>
                    <table class="form-table">
                        <tr><th>Cancel Text</th><td><input type="text" name="mcs_box_cancel_text" value="<?php echo esc_attr(get_option('mcs_box_cancel_text', '❌ Cancel Anytime')); ?>" class="regular-text"></td></tr>
                        <tr><th>Skip Text</th><td><input type="text" name="mcs_box_skip_text" value="<?php echo esc_attr(get_option('mcs_box_skip_text', '⏭️ Skip Delivery')); ?>" class="regular-text"></td></tr>
                        <tr><th>Pause Text</th><td><input type="text" name="mcs_box_pause_text" value="<?php echo esc_attr(get_option('mcs_box_pause_text', '⏸️ Pause Anytime')); ?>" class="regular-text"></td></tr>
                        <tr><th>Delivery Text</th><td><input type="text" name="mcs_box_delivery_text" value="<?php echo esc_attr(get_option('mcs_box_delivery_text', '🚚 Free Delivery')); ?>" class="regular-text"></td></tr>
                        <tr><th>Extra Features</th><td><textarea name="mcs_box_extra_features" rows="4" class="large-text"><?php echo esc_textarea(get_option('mcs_box_extra_features', '')); ?></textarea><p class="description">One per line</p></td></tr>
                    </table>
                </div>
                
                <?php elseif ($active_tab === 'tools'): ?>
                <div class="mcs-settings-section">
                    <h2>🔧 Tools & Diagnostics</h2>
                    <h3>Database</h3>
                    <table class="form-table">
                        <tr><th>Status</th><td><?php echo MCS_Database::tables_exist() ? '<span style="color:#4caf50;">✅ All tables exist</span>' : '<span style="color:#f44336;">❌ Tables missing</span>'; ?></td></tr>
                        <tr><th>Recreate Tables</th><td><button type="submit" name="mcs_recreate_tables" class="button">🔄 Recreate Tables</button></td></tr>
                    </table>
                    <h3>Cron Jobs</h3>
                    <table class="form-table">
                        <tr><th>Daily Check</th><td><?php $n = wp_next_scheduled('mcs_daily_subscription_check'); echo $n ? date_i18n('M j, Y g:i a', $n) : 'Not scheduled'; ?></td></tr>
                        <tr><th>Hourly Renewal</th><td><?php $n = wp_next_scheduled('mcs_hourly_renewal_check'); echo $n ? date_i18n('M j, Y g:i a', $n) : 'Not scheduled'; ?></td></tr>
                        <tr><th>Reminders</th><td><?php $n = wp_next_scheduled('mcs_send_renewal_reminders'); echo $n ? date_i18n('M j, Y g:i a', $n) : 'Not scheduled'; ?></td></tr>
                        <tr><th>Manual Trigger</th><td><select name="cron_task"><option value="daily">Daily Check</option><option value="hourly">Hourly Renewal</option><option value="reminders">Reminders</option></select> <button type="submit" name="mcs_trigger_cron" class="button">▶️ Run</button></td></tr>
                    </table>
                    <h3>Statistics</h3>
                    <?php $stats = MCS_Database::get_subscription_stats(); ?>
                    <table class="form-table">
                        <tr><th>Total Subscriptions</th><td><?php echo intval($stats->total); ?></td></tr>
                        <tr><th>Active</th><td><?php echo intval($stats->active); ?></td></tr>
                        <tr><th>Paused</th><td><?php echo intval($stats->paused); ?></td></tr>
                        <tr><th>Cancelled</th><td><?php echo intval($stats->cancelled); ?></td></tr>
                        <tr><th>Total Revenue</th><td><?php echo wc_price($stats->revenue); ?></td></tr>
                        <tr><th>Customer Savings</th><td><?php echo wc_price($stats->savings); ?></td></tr>
                    </table>
                </div>
                <?php endif; ?>
                
                <?php if ($active_tab !== 'tools'): ?>
                <p class="submit"><button type="submit" name="mcs_save_settings" class="button button-primary button-large">💾 Save Settings</button></p>
                <?php endif; ?>
            </form>
        </div>
        <style>
        .mcs-settings-wrap { max-width: 900px; }
        .mcs-settings-section { background: #fff; padding: 20px 25px; border: 1px solid #ccd0d4; border-radius: 4px; margin: 20px 0; }
        .mcs-settings-section h2 { margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px; }
        .mcs-settings-section h3 { margin-top: 25px; border-top: 1px solid #eee; padding-top: 15px; }
        .mcs-switch { position: relative; display: inline-block; width: 50px; height: 26px; }
        .mcs-switch input { opacity: 0; width: 0; height: 0; }
        .mcs-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background: #ccc; transition: .3s; border-radius: 26px; }
        .mcs-slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 3px; bottom: 3px; background: white; transition: .3s; border-radius: 50%; }
        .mcs-switch input:checked + .mcs-slider { background: #00796b; }
        .mcs-switch input:checked + .mcs-slider:before { transform: translateX(24px); }
        .form-table th { width: 200px; padding: 15px 10px 15px 0; }
        .form-table input[type="number"] { width: 100px; }
        </style>
        <?php
    }
    
    private function save_settings() {
        // Checkboxes - must explicitly handle unchecked state
        $checkboxes = array(
            'mcs_enabled', 'mcs_allow_cancellation', 'mcs_allow_skip', 'mcs_allow_pause', 'mcs_allow_recurring',
            'mcs_delivery_bulk', 'mcs_delivery_monthly', 'mcs_delivery_bimonthly', 'mcs_delivery_quarterly',
            'mcs_plan_enabled_1_month', 'mcs_plan_enabled_2_months', 'mcs_plan_enabled_3_months',
            'mcs_plan_enabled_4_months', 'mcs_plan_enabled_6_months', 'mcs_plan_enabled_1_year',
            'mcs_wallet_enabled', 'mcs_wallet_funding', 'mcs_wallet_withdrawal_enabled', 
            'mcs_wallet_cashback', 'mcs_wallet_bonus_enabled',
            'mcs_family_enabled', 'mcs_family_notify_member'
        );
        foreach ($checkboxes as $cb) {
            update_option($cb, isset($_POST[$cb]) ? 'yes' : 'no');
        }
        
        // Text fields
        $text_fields = array('mcs_renewal_reminder_days', 'mcs_box_cancel_text', 'mcs_box_skip_text', 'mcs_box_pause_text', 'mcs_box_delivery_text');
        foreach ($text_fields as $f) {
            if (isset($_POST[$f])) update_option($f, sanitize_text_field($_POST[$f]));
        }
        
        // Textarea
        if (isset($_POST['mcs_box_extra_features'])) {
            update_option('mcs_box_extra_features', sanitize_textarea_field($_POST['mcs_box_extra_features']));
        }
        
        // Numbers
        $numbers = array(
            'mcs_discount_1_month', 'mcs_discount_2_months', 'mcs_discount_3_months',
            'mcs_discount_4_months', 'mcs_discount_6_months', 'mcs_discount_1_year',
            'mcs_cashback_3_months', 'mcs_cashback_6_months', 'mcs_cashback_1_year',
            'mcs_wallet_min_deposit', 'mcs_wallet_min_withdrawal', 
            'mcs_wallet_cashback_percent', 'mcs_wallet_bonus_threshold', 'mcs_wallet_bonus_percent',
            'mcs_family_max_members'
        );
        foreach ($numbers as $n) {
            if (isset($_POST[$n])) update_option($n, floatval($_POST[$n]));
        }
    }
}
