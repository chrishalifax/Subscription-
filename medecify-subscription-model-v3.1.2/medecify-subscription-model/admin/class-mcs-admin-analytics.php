<?php
/**
 * MCS Admin Analytics - Dashboard with REAL Data
 * All values pulled directly from database
 * 
 * @version 3.1.1
 */
if (!defined('ABSPATH')) exit;

class MCS_Admin_Analytics {
    private static $instance = null;
    
    public static function instance() {
        if (is_null(self::$instance)) self::$instance = new self();
        return self::$instance;
    }
    
    private function __construct() {
        add_action('wp_ajax_mcs_run_cron', array($this, 'ajax_run_cron'));
        add_action('wp_ajax_mcs_reschedule_cron', array($this, 'ajax_reschedule_cron'));
    }
    
    /**
     * Render analytics page - must be static for menu callback
     */
    public static function render_page() {
        global $wpdb;
        $table = $wpdb->prefix . 'medecify_subscriptions';
        $items_table = $wpdb->prefix . 'medecify_subscription_items';
        
        // Check if table exists
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table'") === $table;
        
        if (!$table_exists) {
            // Initialize with zeros if table doesn't exist
            $total = $active = $paused = $cancelled = $expired = 0;
            $total_revenue = $total_savings = $total_renewals = 0;
            $plan_dist = array();
            $upcoming = array();
            $recent = array();
        } else {
            // Get REAL counts from database
            $total = intval($wpdb->get_var("SELECT COUNT(*) FROM $table"));
            $active = intval($wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'active'"));
            $paused = intval($wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'paused'"));
            $cancelled = intval($wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'cancelled'"));
            $expired = intval($wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status = 'expired'"));
            
            // Get REAL revenue and savings
            $total_revenue = floatval($wpdb->get_var("SELECT COALESCE(SUM(total), 0) FROM $table WHERE status IN ('active', 'completed', 'paused')"));
            $total_savings = floatval($wpdb->get_var("SELECT COALESCE(SUM(discount_amount), 0) FROM $table"));
            
            // Get REAL renewal count
            $total_renewals = intval($wpdb->get_var("SELECT COALESCE(SUM(renewal_count), 0) FROM $table"));
            
            // Get REAL plan distribution
            $plan_dist = $wpdb->get_results("SELECT plan_key, COUNT(*) as count FROM $table WHERE status = 'active' GROUP BY plan_key ORDER BY count DESC");
            
            // Get REAL upcoming renewals (next 30 days)
            $upcoming = $wpdb->get_results("
                SELECT s.*, u.display_name as customer_name 
                FROM $table s 
                LEFT JOIN {$wpdb->users} u ON s.user_id = u.ID 
                WHERE s.status = 'active' 
                AND s.auto_renew = 1
                AND s.next_renewal_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 30 DAY) 
                ORDER BY s.next_renewal_date ASC 
                LIMIT 15
            ");
            
            // Get recent subscriptions
            $recent = $wpdb->get_results("
                SELECT s.*, u.display_name as customer_name 
                FROM $table s 
                LEFT JOIN {$wpdb->users} u ON s.user_id = u.ID 
                ORDER BY s.created_at DESC 
                LIMIT 10
            ");
        }
        
        // Get REAL cron schedule times
        $daily_next = wp_next_scheduled('mcs_daily_subscription_check');
        $hourly_next = wp_next_scheduled('mcs_hourly_renewal_check');
        $reminders_next = wp_next_scheduled('mcs_send_renewal_reminders');
        
        // Get last cron run times from options
        $last_daily = get_option('mcs_last_daily_check', '');
        $last_hourly = get_option('mcs_last_hourly_renewal', '');
        ?>
        <div class="wrap mcs-analytics-wrap">
            <h1>📊 Subscription Analytics</h1>
            
            <!-- Overview Section -->
            <div class="mcs-section">
                <h2>📈 Overview</h2>
                <div class="mcs-stats-grid mcs-grid-5">
                    <div class="mcs-stat-card">
                        <div class="mcs-stat-icon">📦</div>
                        <div class="mcs-stat-value"><?php echo $total; ?></div>
                        <div class="mcs-stat-label">Total Subscriptions</div>
                    </div>
                    <div class="mcs-stat-card mcs-stat-active">
                        <div class="mcs-stat-icon">✅</div>
                        <div class="mcs-stat-value"><?php echo $active; ?></div>
                        <div class="mcs-stat-label">Active</div>
                    </div>
                    <div class="mcs-stat-card mcs-stat-paused">
                        <div class="mcs-stat-icon">⏸️</div>
                        <div class="mcs-stat-value"><?php echo $paused; ?></div>
                        <div class="mcs-stat-label">Paused</div>
                    </div>
                    <div class="mcs-stat-card mcs-stat-cancelled">
                        <div class="mcs-stat-icon">❌</div>
                        <div class="mcs-stat-value"><?php echo $cancelled; ?></div>
                        <div class="mcs-stat-label">Cancelled</div>
                    </div>
                    <div class="mcs-stat-card mcs-stat-expired">
                        <div class="mcs-stat-icon">⏰</div>
                        <div class="mcs-stat-value"><?php echo $expired; ?></div>
                        <div class="mcs-stat-label">Expired</div>
                    </div>
                </div>
            </div>
            
            <!-- Revenue & Savings Section -->
            <div class="mcs-section">
                <h2>💰 Revenue & Savings</h2>
                <div class="mcs-stats-grid mcs-grid-3">
                    <div class="mcs-stat-card mcs-stat-revenue">
                        <div class="mcs-stat-icon">💵</div>
                        <div class="mcs-stat-value"><?php echo wc_price($total_revenue); ?></div>
                        <div class="mcs-stat-label">Total Revenue</div>
                    </div>
                    <div class="mcs-stat-card mcs-stat-savings">
                        <div class="mcs-stat-icon">🎁</div>
                        <div class="mcs-stat-value"><?php echo wc_price($total_savings); ?></div>
                        <div class="mcs-stat-label">Total Customer Savings</div>
                    </div>
                    <div class="mcs-stat-card mcs-stat-renewals">
                        <div class="mcs-stat-icon">🔄</div>
                        <div class="mcs-stat-value"><?php echo $total_renewals; ?></div>
                        <div class="mcs-stat-label">Total Renewals Processed</div>
                    </div>
                </div>
            </div>
            
            <!-- Charts & Tables -->
            <div class="mcs-charts-row">
                <div class="mcs-chart-card">
                    <h3>📊 Active Plan Distribution</h3>
                    <?php if (!empty($plan_dist)): ?>
                    <canvas id="mcs-plan-chart" height="250"></canvas>
                    <?php else: ?>
                    <div class="mcs-empty-chart">
                        <span>📉</span>
                        <p>No active subscriptions to display</p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="mcs-chart-card">
                    <h3>📅 Upcoming Renewals (Next 30 Days)</h3>
                    <?php if (!empty($upcoming)): ?>
                    <div class="mcs-renewals-list">
                        <?php foreach ($upcoming as $sub): ?>
                        <div class="mcs-renewal-item">
                            <div class="mcs-ren-left">
                                <strong>#<?php echo esc_html($sub->id); ?></strong>
                                <span><?php echo esc_html($sub->customer_name ?: 'Customer'); ?></span>
                            </div>
                            <div class="mcs-ren-right">
                                <span class="mcs-ren-date"><?php echo esc_html(date_i18n('M j, Y', strtotime($sub->next_renewal_date))); ?></span>
                                <span class="mcs-ren-amount"><?php echo wc_price($sub->total); ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="mcs-empty-chart">
                        <span>📅</span>
                        <p>No upcoming renewals in the next 30 days</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Recent Subscriptions -->
            <div class="mcs-section">
                <h2>🕐 Recent Subscriptions</h2>
                <?php if (!empty($recent)): ?>
                <table class="mcs-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Plan</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $sub): ?>
                        <tr>
                            <td><a href="<?php echo admin_url('admin.php?page=mcs-subscriptions&action=view&id=' . $sub->id); ?>">#<?php echo $sub->id; ?></a></td>
                            <td><?php echo esc_html($sub->customer_name ?: 'User #' . $sub->user_id); ?></td>
                            <td><?php echo esc_html(MCS_Subscription::get_plan_label($sub->plan_key)); ?></td>
                            <td><?php echo $sub->auto_renew ? '🔄 Auto' : '📦 One-Time'; ?></td>
                            <td><?php echo wc_price($sub->total); ?></td>
                            <td><?php echo MCS_Subscription::get_status_badge($sub->status); ?></td>
                            <td><?php echo date_i18n('M j, Y', strtotime($sub->created_at)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="mcs-empty-chart">
                    <span>📭</span>
                    <p>No subscriptions yet</p>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- System Status Section -->
            <div class="mcs-section">
                <h2>⚙️ System Status</h2>
                <div class="mcs-system-card">
                    <div class="mcs-system-grid">
                        <div class="mcs-system-item">
                            <span class="mcs-sys-label">🕐 Daily Check</span>
                            <div class="mcs-sys-times">
                                <div>
                                    <small>Next Run:</small>
                                    <span><?php echo $daily_next ? date_i18n('M j, Y g:i a', $daily_next) : '<span class="mcs-not-scheduled">Not scheduled</span>'; ?></span>
                                </div>
                                <?php if ($last_daily): ?>
                                <div>
                                    <small>Last Run:</small>
                                    <span><?php echo date_i18n('M j, Y g:i a', strtotime($last_daily)); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mcs-system-item">
                            <span class="mcs-sys-label">⏰ Hourly Renewal</span>
                            <div class="mcs-sys-times">
                                <div>
                                    <small>Next Run:</small>
                                    <span><?php echo $hourly_next ? date_i18n('M j, Y g:i a', $hourly_next) : '<span class="mcs-not-scheduled">Not scheduled</span>'; ?></span>
                                </div>
                                <?php if ($last_hourly): ?>
                                <div>
                                    <small>Last Run:</small>
                                    <span><?php echo date_i18n('M j, Y g:i a', strtotime($last_hourly)); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mcs-system-item">
                            <span class="mcs-sys-label">📧 Reminders</span>
                            <div class="mcs-sys-times">
                                <div>
                                    <small>Next Run:</small>
                                    <span><?php echo $reminders_next ? date_i18n('M j, Y g:i a', $reminders_next) : '<span class="mcs-not-scheduled">Not scheduled</span>'; ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="mcs-system-item">
                            <span class="mcs-sys-label">🗄️ Database</span>
                            <div class="mcs-sys-times">
                                <div>
                                    <small>Status:</small>
                                    <span><?php echo MCS_Database::tables_exist() ? '<span style="color:#4caf50;">✅ All tables OK</span>' : '<span style="color:#f44336;">❌ Tables missing</span>'; ?></span>
                                </div>
                                <div>
                                    <small>Version:</small>
                                    <span><?php echo get_option('mcs_db_version', '1.0.0'); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mcs-system-actions">
                        <button type="button" class="button mcs-run-cron">▶️ Run Cron Tasks Now</button>
                        <button type="button" class="button mcs-reschedule-cron">🔄 Reschedule Cron</button>
                    </div>
                </div>
            </div>
        </div>
        
        <style>
        .mcs-analytics-wrap { max-width: 1400px; }
        .mcs-section { margin-bottom: 30px; }
        .mcs-section h2 { margin: 0 0 15px; font-size: 18px; color: #1d2327; }
        
        /* Stats Grid */
        .mcs-stats-grid { display: grid; gap: 15px; }
        .mcs-grid-5 { grid-template-columns: repeat(5, 1fr); }
        .mcs-grid-3 { grid-template-columns: repeat(3, 1fr); }
        @media (max-width: 1200px) { .mcs-grid-5 { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 800px) { .mcs-grid-5, .mcs-grid-3 { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 500px) { .mcs-grid-5, .mcs-grid-3 { grid-template-columns: 1fr; } }
        
        .mcs-stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border: 1px solid #e0e0e0;
        }
        .mcs-stat-icon { font-size: 28px; margin-bottom: 10px; }
        .mcs-stat-value { font-size: 28px; font-weight: 700; color: #1d2327; }
        .mcs-stat-label { font-size: 12px; color: #666; text-transform: uppercase; margin-top: 5px; }
        
        .mcs-stat-active { border-left: 4px solid #4caf50; }
        .mcs-stat-paused { border-left: 4px solid #ff9800; }
        .mcs-stat-cancelled { border-left: 4px solid #f44336; }
        .mcs-stat-expired { border-left: 4px solid #9e9e9e; }
        .mcs-stat-revenue { border-left: 4px solid #00796b; }
        .mcs-stat-savings { border-left: 4px solid #9c27b0; }
        .mcs-stat-renewals { border-left: 4px solid #2196f3; }
        
        /* Charts Row */
        .mcs-charts-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
        @media (max-width: 900px) { .mcs-charts-row { grid-template-columns: 1fr; } }
        
        .mcs-chart-card {
            background: #fff;
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            padding: 20px;
        }
        .mcs-chart-card h3 { margin: 0 0 15px; font-size: 16px; color: #1d2327; }
        
        .mcs-empty-chart {
            padding: 50px;
            text-align: center;
            color: #999;
        }
        .mcs-empty-chart span { font-size: 48px; display: block; margin-bottom: 10px; }
        
        /* Renewals List */
        .mcs-renewals-list { max-height: 350px; overflow-y: auto; }
        .mcs-renewal-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
        }
        .mcs-renewal-item:hover { background: #f9f9f9; }
        .mcs-ren-left { display: flex; flex-direction: column; }
        .mcs-ren-left strong { color: #00796b; }
        .mcs-ren-left span { font-size: 12px; color: #666; }
        .mcs-ren-right { display: flex; flex-direction: column; align-items: flex-end; }
        .mcs-ren-date { font-size: 13px; font-weight: 500; color: #333; }
        .mcs-ren-amount { font-size: 14px; font-weight: 700; color: #00796b; }
        
        /* Table */
        .mcs-table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .mcs-table th, .mcs-table td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e0e0e0; }
        .mcs-table th { background: #f8f9fa; font-weight: 600; font-size: 12px; text-transform: uppercase; color: #666; }
        .mcs-table tr:hover { background: #f9fafb; }
        
        /* System Status */
        .mcs-system-card {
            background: #fff;
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            padding: 20px;
        }
        .mcs-system-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 20px; }
        @media (max-width: 900px) { .mcs-system-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 500px) { .mcs-system-grid { grid-template-columns: 1fr; } }
        
        .mcs-system-item {
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        .mcs-sys-label { font-size: 14px; font-weight: 600; color: #333; display: block; margin-bottom: 10px; }
        .mcs-sys-times > div { margin-bottom: 8px; }
        .mcs-sys-times small { display: block; font-size: 11px; color: #999; }
        .mcs-sys-times span { font-size: 13px; color: #333; }
        .mcs-not-scheduled { color: #f44336; font-weight: 500; }
        
        .mcs-system-actions { display: flex; gap: 10px; }
        .mcs-run-cron { background: #00796b !important; border-color: #00796b !important; color: #fff !important; }
        .mcs-run-cron:hover { background: #00695c !important; }
        </style>
        
        <?php if (!empty($plan_dist)): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var ctx = document.getElementById('mcs-plan-chart');
            if (ctx) {
                new Chart(ctx.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: [<?php 
                            $labels = array();
                            foreach ($plan_dist as $p) {
                                $labels[] = "'" . esc_js(MCS_Subscription::get_plan_label($p->plan_key)) . " (" . $p->count . ")'";
                            }
                            echo implode(',', $labels);
                        ?>],
                        datasets: [{
                            data: [<?php echo implode(',', array_map(function($p) { return intval($p->count); }, $plan_dist)); ?>],
                            backgroundColor: ['#00796b', '#4caf50', '#ff9800', '#2196f3', '#9c27b0', '#f44336'],
                            borderWidth: 3,
                            borderColor: '#fff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { padding: 15, usePointStyle: true, font: { size: 12 } }
                            }
                        }
                    }
                });
            }
        });
        </script>
        <?php endif; ?>
        
        <script>
        jQuery(document).ready(function($) {
            $('.mcs-run-cron').on('click', function() {
                var $btn = $(this);
                $btn.prop('disabled', true).text('Running...');
                
                $.post(ajaxurl, {
                    action: 'mcs_run_cron',
                    _wpnonce: '<?php echo wp_create_nonce('mcs_cron'); ?>'
                }, function(response) {
                    if (response.success) {
                        alert('✅ Cron tasks executed successfully!');
                        location.reload();
                    } else {
                        alert('❌ Error: ' + (response.data || 'Unknown error'));
                    }
                    $btn.prop('disabled', false).text('▶️ Run Cron Tasks Now');
                }).fail(function() {
                    alert('❌ Request failed');
                    $btn.prop('disabled', false).text('▶️ Run Cron Tasks Now');
                });
            });
            
            $('.mcs-reschedule-cron').on('click', function() {
                var $btn = $(this);
                $btn.prop('disabled', true).text('Rescheduling...');
                
                $.post(ajaxurl, {
                    action: 'mcs_reschedule_cron',
                    _wpnonce: '<?php echo wp_create_nonce('mcs_cron'); ?>'
                }, function(response) {
                    if (response.success) {
                        alert('✅ Cron tasks rescheduled!');
                        location.reload();
                    } else {
                        alert('❌ Error: ' + (response.data || 'Unknown error'));
                    }
                    $btn.prop('disabled', false).text('🔄 Reschedule Cron');
                }).fail(function() {
                    alert('❌ Request failed');
                    $btn.prop('disabled', false).text('🔄 Reschedule Cron');
                });
            });
        });
        </script>
        <?php
    }
    
    public function ajax_run_cron() {
        check_ajax_referer('mcs_cron', '_wpnonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Permission denied');
        }
        
        // Run cron tasks
        do_action('mcs_daily_subscription_check');
        do_action('mcs_hourly_renewal_check');
        do_action('mcs_send_renewal_reminders');
        
        // Update last run times
        update_option('mcs_last_daily_check', current_time('mysql'));
        update_option('mcs_last_hourly_renewal', current_time('mysql'));
        
        wp_send_json_success();
    }
    
    public function ajax_reschedule_cron() {
        check_ajax_referer('mcs_cron', '_wpnonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Permission denied');
        }
        
        // Clear existing schedules
        wp_clear_scheduled_hook('mcs_daily_subscription_check');
        wp_clear_scheduled_hook('mcs_hourly_renewal_check');
        wp_clear_scheduled_hook('mcs_send_renewal_reminders');
        
        // Reschedule
        if (!wp_next_scheduled('mcs_daily_subscription_check')) {
            wp_schedule_event(time(), 'daily', 'mcs_daily_subscription_check');
        }
        if (!wp_next_scheduled('mcs_hourly_renewal_check')) {
            wp_schedule_event(time(), 'hourly', 'mcs_hourly_renewal_check');
        }
        if (!wp_next_scheduled('mcs_send_renewal_reminders')) {
            wp_schedule_event(time(), 'twicedaily', 'mcs_send_renewal_reminders');
        }
        
        wp_send_json_success();
    }
}
