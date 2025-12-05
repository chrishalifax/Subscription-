<?php
/**
 * MCS Admin Wallet - Complete Wallet Management for Admin
 * Credit, Debit, Withdrawals, Transaction History
 * 
 * @version 3.0.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Admin_Wallet {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'add_menu'));
        add_action('wp_ajax_mcs_admin_wallet_action', array($this, 'ajax_wallet_action'));
        add_action('wp_ajax_mcs_admin_process_withdrawal', array($this, 'ajax_process_withdrawal'));
    }
    
    /**
     * Add admin menu
     */
    public function add_menu() {
        add_submenu_page(
            'mcs-subscriptions',
            'Wallet Management',
            '💰 Wallet',
            'manage_woocommerce',
            'mcs-wallet',
            array($this, 'render_page')
        );
    }
    
    /**
     * Render wallet page
     */
    public function render_page() {
        $tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'wallets';
        ?>
        <div class="wrap mcs-admin-wrap">
            <div class="mcs-admin-header">
                <h1>💰 Wallet Management</h1>
                <p class="mcs-admin-subtitle">Manage customer wallets, transactions, and withdrawals</p>
            </div>
            
            <nav class="mcs-nav-tabs">
                <a href="<?php echo esc_url(add_query_arg('tab', 'wallets')); ?>" class="mcs-nav-tab <?php echo $tab === 'wallets' ? 'active' : ''; ?>">
                    👛 All Wallets
                </a>
                <a href="<?php echo esc_url(add_query_arg('tab', 'transactions')); ?>" class="mcs-nav-tab <?php echo $tab === 'transactions' ? 'active' : ''; ?>">
                    📋 Transactions
                </a>
                <a href="<?php echo esc_url(add_query_arg('tab', 'withdrawals')); ?>" class="mcs-nav-tab <?php echo $tab === 'withdrawals' ? 'active' : ''; ?>">
                    🏦 Withdrawals
                    <?php 
                    $pending = $this->get_pending_withdrawal_count();
                    if ($pending > 0): 
                    ?>
                    <span class="mcs-badge-pending"><?php echo $pending; ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?php echo esc_url(add_query_arg('tab', 'settings')); ?>" class="mcs-nav-tab <?php echo $tab === 'settings' ? 'active' : ''; ?>">
                    ⚙️ Settings
                </a>
            </nav>
            
            <div class="mcs-tab-content">
                <?php
                switch ($tab) {
                    case 'transactions':
                        $this->render_transactions_tab();
                        break;
                    case 'withdrawals':
                        $this->render_withdrawals_tab();
                        break;
                    case 'settings':
                        $this->render_settings_tab();
                        break;
                    default:
                        $this->render_wallets_tab();
                        break;
                }
                ?>
            </div>
        </div>
        
        <!-- Wallet Action Modal -->
        <div id="mcs-wallet-modal" class="mcs-modal">
            <div class="mcs-modal-overlay"></div>
            <div class="mcs-modal-content">
                <div class="mcs-modal-header">
                    <h3 id="mcs-modal-title">Wallet Action</h3>
                    <button class="mcs-modal-close">&times;</button>
                </div>
                <form id="mcs-wallet-form" class="mcs-modal-body">
                    <input type="hidden" name="user_id" id="mcs-modal-user">
                    <input type="hidden" name="action_type" id="mcs-modal-action">
                    
                    <div class="mcs-modal-user-info">
                        <span class="mcs-user-avatar">👤</span>
                        <span id="mcs-modal-name"></span>
                    </div>
                    
                    <div class="mcs-form-group">
                        <label>Amount (₦)</label>
                        <input type="number" name="amount" id="mcs-modal-amount" min="1" step="0.01" required placeholder="Enter amount">
                    </div>
                    
                    <div class="mcs-form-group">
                        <label>Note / Reason</label>
                        <textarea name="note" id="mcs-modal-note" rows="3" placeholder="Enter reason for this action..."></textarea>
                    </div>
                    
                    <div class="mcs-form-actions">
                        <button type="button" class="button" onclick="closeMcsModal()">Cancel</button>
                        <button type="submit" class="button button-primary" id="mcs-modal-submit">Confirm Action</button>
                    </div>
                </form>
            </div>
        </div>
        
        <style>
        .mcs-admin-wrap { max-width: 1400px; margin: 20px auto; padding: 0 20px; }
        .mcs-admin-header { margin-bottom: 20px; }
        .mcs-admin-header h1 { font-size: 28px; margin: 0 0 5px; }
        .mcs-admin-subtitle { color: #666; margin: 0; }
        
        .mcs-nav-tabs { display: flex; gap: 5px; border-bottom: 2px solid #e0e0e0; margin-bottom: 25px; }
        .mcs-nav-tab { display: flex; align-items: center; gap: 8px; padding: 12px 20px; text-decoration: none; color: #666; border-bottom: 2px solid transparent; margin-bottom: -2px; transition: all 0.2s; font-weight: 500; }
        .mcs-nav-tab:hover { color: #00796b; }
        .mcs-nav-tab.active { color: #00796b; border-bottom-color: #00796b; }
        .mcs-badge-pending { background: #f44336; color: #fff; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; }
        
        .mcs-stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .mcs-stat-card { background: #fff; border-radius: 12px; padding: 20px; display: flex; align-items: center; gap: 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .mcs-stat-icon { font-size: 32px; }
        .mcs-stat-content { display: flex; flex-direction: column; }
        .mcs-stat-number { font-size: 24px; font-weight: 700; color: #1d2327; }
        .mcs-stat-label { font-size: 12px; color: #666; text-transform: uppercase; }
        
        .mcs-table-wrapper { background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); overflow: hidden; }
        .mcs-admin-table { width: 100%; border-collapse: collapse; }
        .mcs-admin-table th { background: #f8f9fa; padding: 15px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; border-bottom: 2px solid #e0e0e0; }
        .mcs-admin-table td { padding: 15px; border-bottom: 1px solid #f0f0f0; }
        .mcs-admin-table tbody tr:hover { background: #f8f9fa; }
        
        .mcs-user-cell { display: flex; flex-direction: column; }
        .mcs-user-cell strong { color: #1d2327; }
        .mcs-user-cell small { color: #666; }
        
        .mcs-balance { font-size: 18px; font-weight: 700; color: #00796b; }
        
        .mcs-btn-group { display: flex; gap: 8px; }
        .mcs-btn { padding: 8px 15px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; border: none; transition: all 0.2s; }
        .mcs-btn-credit { background: #4caf50; color: #fff; }
        .mcs-btn-credit:hover { background: #43a047; }
        .mcs-btn-debit { background: #ff9800; color: #fff; }
        .mcs-btn-debit:hover { background: #fb8c00; }
        .mcs-btn-view { background: #2196f3; color: #fff; }
        .mcs-btn-view:hover { background: #1e88e5; }
        .mcs-btn-approve { background: #4caf50; color: #fff; }
        .mcs-btn-approve:hover { background: #43a047; }
        .mcs-btn-reject { background: #f44336; color: #fff; }
        .mcs-btn-reject:hover { background: #e53935; }
        
        .mcs-type-badge { padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; }
        .mcs-type-credit { background: #e8f5e9; color: #2e7d32; }
        .mcs-type-debit { background: #ffebee; color: #c62828; }
        
        .mcs-amount-credit { color: #4caf50; font-weight: 700; }
        .mcs-amount-debit { color: #f44336; font-weight: 700; }
        
        .mcs-status-pending { background: #fff3e0; color: #e65100; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; }
        .mcs-status-approved { background: #e8f5e9; color: #2e7d32; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; }
        .mcs-status-rejected { background: #ffebee; color: #c62828; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; }
        
        /* Modal */
        .mcs-modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 100000; align-items: center; justify-content: center; }
        .mcs-modal.active { display: flex; }
        .mcs-modal-overlay { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); }
        .mcs-modal-content { position: relative; background: #fff; border-radius: 12px; width: 450px; max-width: 90%; max-height: 90vh; overflow: auto; }
        .mcs-modal-header { display: flex; justify-content: space-between; align-items: center; padding: 20px; border-bottom: 1px solid #e0e0e0; }
        .mcs-modal-header h3 { margin: 0; font-size: 18px; }
        .mcs-modal-close { font-size: 28px; background: none; border: none; cursor: pointer; color: #666; }
        .mcs-modal-body { padding: 20px; }
        
        .mcs-modal-user-info { display: flex; align-items: center; gap: 12px; background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .mcs-user-avatar { font-size: 32px; }
        
        .mcs-form-group { margin-bottom: 20px; }
        .mcs-form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: #1d2327; }
        .mcs-form-group input, .mcs-form-group textarea, .mcs-form-group select { width: 100%; padding: 12px; border: 2px solid #e0e0e0; border-radius: 8px; font-size: 14px; }
        .mcs-form-group input:focus, .mcs-form-group textarea:focus, .mcs-form-group select:focus { border-color: #00796b; outline: none; }
        
        .mcs-form-actions { display: flex; gap: 12px; justify-content: flex-end; padding-top: 20px; border-top: 1px solid #e0e0e0; }
        
        .mcs-empty-state { text-align: center; padding: 60px 20px; }
        .mcs-empty-state .mcs-empty-icon { font-size: 64px; margin-bottom: 15px; }
        .mcs-empty-state h3 { margin: 0 0 10px; }
        .mcs-empty-state p { color: #666; }
        
        .mcs-settings-form { max-width: 700px; }
        .mcs-settings-section { background: #fff; padding: 25px; border-radius: 12px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .mcs-settings-section h3 { margin: 0 0 20px; padding-bottom: 15px; border-bottom: 1px solid #e0e0e0; }
        </style>
        
        <script>
        function openWalletModal(action, userId, userName) {
            document.getElementById('mcs-modal-title').textContent = action === 'credit' ? '➕ Credit Wallet' : '➖ Debit Wallet';
            document.getElementById('mcs-modal-user').value = userId;
            document.getElementById('mcs-modal-action').value = action;
            document.getElementById('mcs-modal-name').textContent = userName;
            document.getElementById('mcs-modal-amount').value = '';
            document.getElementById('mcs-modal-note').value = '';
            document.getElementById('mcs-modal-submit').className = action === 'credit' ? 'button mcs-btn-credit' : 'button mcs-btn-debit';
            document.getElementById('mcs-modal-submit').textContent = action === 'credit' ? '✅ Credit Wallet' : '⚠️ Debit Wallet';
            document.getElementById('mcs-wallet-modal').classList.add('active');
        }
        
        function closeMcsModal() {
            document.getElementById('mcs-wallet-modal').classList.remove('active');
        }
        
        document.querySelector('.mcs-modal-overlay')?.addEventListener('click', closeMcsModal);
        document.querySelector('.mcs-modal-close')?.addEventListener('click', closeMcsModal);
        
        jQuery(function($) {
            $('#mcs-wallet-form').on('submit', function(e) {
                e.preventDefault();
                var $btn = $('#mcs-modal-submit').prop('disabled', true).text('Processing...');
                
                $.post(ajaxurl, {
                    action: 'mcs_admin_wallet_action',
                    user_id: $('#mcs-modal-user').val(),
                    action_type: $('#mcs-modal-action').val(),
                    amount: $('#mcs-modal-amount').val(),
                    note: $('#mcs-modal-note').val(),
                    _wpnonce: '<?php echo wp_create_nonce('mcs_admin_wallet'); ?>'
                }, function(r) {
                    if (r.success) {
                        alert('✅ ' + r.data.message);
                        location.reload();
                    } else {
                        alert('❌ ' + r.data.message);
                        $btn.prop('disabled', false).text('Confirm Action');
                    }
                });
            });
            
            $('.mcs-withdrawal-action').on('click', function() {
                var $btn = $(this);
                var action = $btn.data('action');
                var id = $btn.data('id');
                var note = '';
                
                if (action === 'reject') {
                    note = prompt('Enter rejection reason:');
                    if (note === null) return;
                }
                
                if (!confirm('Are you sure you want to ' + action + ' this withdrawal?')) return;
                
                $btn.prop('disabled', true).text('Processing...');
                
                $.post(ajaxurl, {
                    action: 'mcs_admin_process_withdrawal',
                    withdrawal_id: id,
                    withdrawal_action: action,
                    note: note,
                    _wpnonce: '<?php echo wp_create_nonce('mcs_admin_withdrawal'); ?>'
                }, function(r) {
                    if (r.success) {
                        alert('✅ ' + r.data.message);
                        location.reload();
                    } else {
                        alert('❌ ' + r.data.message);
                        $btn.prop('disabled', false);
                    }
                });
            });
        });
        </script>
        <?php
    }
    
    /**
     * Render wallets tab
     */
    private function render_wallets_tab() {
        $stats = MCS_Wallet::get_global_stats();
        $wallets = MCS_Wallet::get_all_wallets(array('limit' => 100));
        ?>
        <!-- Stats -->
        <div class="mcs-stats-grid">
            <div class="mcs-stat-card">
                <div class="mcs-stat-icon">👛</div>
                <div class="mcs-stat-content">
                    <span class="mcs-stat-number"><?php echo number_format($stats->total_wallets ?: 0); ?></span>
                    <span class="mcs-stat-label">Total Wallets</span>
                </div>
            </div>
            <div class="mcs-stat-card">
                <div class="mcs-stat-icon">💰</div>
                <div class="mcs-stat-content">
                    <span class="mcs-stat-number"><?php echo wc_price($stats->total_balance ?: 0); ?></span>
                    <span class="mcs-stat-label">Total Balance</span>
                </div>
            </div>
            <div class="mcs-stat-card">
                <div class="mcs-stat-icon">💳</div>
                <div class="mcs-stat-content">
                    <span class="mcs-stat-number"><?php echo wc_price($stats->total_funded ?: 0); ?></span>
                    <span class="mcs-stat-label">Total Funded</span>
                </div>
            </div>
            <div class="mcs-stat-card">
                <div class="mcs-stat-icon">🎁</div>
                <div class="mcs-stat-content">
                    <span class="mcs-stat-number"><?php echo wc_price(($stats->total_cashback ?: 0) + ($stats->total_bonus ?: 0)); ?></span>
                    <span class="mcs-stat-label">Cashback + Bonus</span>
                </div>
            </div>
        </div>
        
        <!-- Wallets Table -->
        <div class="mcs-table-wrapper">
            <table class="mcs-admin-table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Balance</th>
                        <th>Total Funded</th>
                        <th>Total Spent</th>
                        <th>Total Cashback</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($wallets): foreach ($wallets as $w): ?>
                    <tr>
                        <td class="mcs-user-cell">
                            <strong><?php echo esc_html($w->display_name ?: 'User #' . $w->user_id); ?></strong>
                            <small><?php echo esc_html($w->user_email ?: '-'); ?></small>
                        </td>
                        <td><span class="mcs-balance"><?php echo wc_price($w->balance); ?></span></td>
                        <td><?php echo wc_price($w->total_funded); ?></td>
                        <td><?php echo wc_price($w->total_debited); ?></td>
                        <td><?php echo wc_price($w->total_cashback); ?></td>
                        <td>
                            <div class="mcs-btn-group">
                                <button class="mcs-btn mcs-btn-credit" onclick="openWalletModal('credit', <?php echo $w->user_id; ?>, '<?php echo esc_js($w->display_name); ?>')">➕ Credit</button>
                                <button class="mcs-btn mcs-btn-debit" onclick="openWalletModal('debit', <?php echo $w->user_id; ?>, '<?php echo esc_js($w->display_name); ?>')">➖ Debit</button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr>
                        <td colspan="6" class="mcs-empty-state">
                            <div class="mcs-empty-icon">💳</div>
                            <h3>No Wallets Yet</h3>
                            <p>Wallets will appear here when customers start using them.</p>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    /**
     * Render transactions tab
     */
    private function render_transactions_tab() {
        $transactions = $this->get_all_transactions(100);
        ?>
        <div class="mcs-table-wrapper">
            <table class="mcs-admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Type</th>
                        <th>Category</th>
                        <th>Amount</th>
                        <th>Balance After</th>
                        <th>Description</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($transactions): foreach ($transactions as $t): ?>
                    <tr>
                        <td>#<?php echo $t->id; ?></td>
                        <td class="mcs-user-cell">
                            <strong><?php echo esc_html($t->display_name ?: 'User #' . $t->user_id); ?></strong>
                            <small><?php echo esc_html($t->user_email ?: '-'); ?></small>
                        </td>
                        <td>
                            <span class="mcs-type-badge mcs-type-<?php echo $t->type; ?>">
                                <?php echo $t->type === 'credit' ? '↑ Credit' : '↓ Debit'; ?>
                            </span>
                        </td>
                        <td><?php echo MCS_Wallet::get_category_icon($t->category); ?> <?php echo MCS_Wallet::get_category_label($t->category); ?></td>
                        <td class="mcs-amount-<?php echo $t->type; ?>">
                            <?php echo $t->type === 'credit' ? '+' : '-'; ?><?php echo wc_price($t->amount); ?>
                        </td>
                        <td><?php echo wc_price($t->balance_after); ?></td>
                        <td><?php echo esc_html($t->description); ?></td>
                        <td><?php echo date_i18n('M j, Y g:i a', strtotime($t->created_at)); ?></td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr>
                        <td colspan="8" class="mcs-empty-state">
                            <div class="mcs-empty-icon">📋</div>
                            <h3>No Transactions Yet</h3>
                            <p>Transaction history will appear here.</p>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    /**
     * Render withdrawals tab
     */
    private function render_withdrawals_tab() {
        $withdrawals = $this->get_all_withdrawals();
        ?>
        <div class="mcs-table-wrapper">
            <table class="mcs-admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Amount</th>
                        <th>Bank Details</th>
                        <th>Status</th>
                        <th>Requested</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($withdrawals): foreach ($withdrawals as $w): ?>
                    <tr>
                        <td>#<?php echo $w->id; ?></td>
                        <td class="mcs-user-cell">
                            <strong><?php echo esc_html($w->display_name ?: 'User #' . $w->user_id); ?></strong>
                            <small><?php echo esc_html($w->user_email ?: '-'); ?></small>
                        </td>
                        <td><strong><?php echo wc_price($w->amount); ?></strong></td>
                        <td>
                            <strong><?php echo esc_html($w->bank_name); ?></strong><br>
                            <small><?php echo esc_html($w->account_number); ?></small><br>
                            <small><?php echo esc_html($w->account_name); ?></small>
                        </td>
                        <td>
                            <span class="mcs-status-<?php echo $w->status; ?>">
                                <?php echo ucfirst($w->status); ?>
                            </span>
                        </td>
                        <td><?php echo date_i18n('M j, Y g:i a', strtotime($w->created_at)); ?></td>
                        <td>
                            <?php if ($w->status === 'pending'): ?>
                            <div class="mcs-btn-group">
                                <button class="mcs-btn mcs-btn-approve mcs-withdrawal-action" data-id="<?php echo $w->id; ?>" data-action="approve">✅ Approve</button>
                                <button class="mcs-btn mcs-btn-reject mcs-withdrawal-action" data-id="<?php echo $w->id; ?>" data-action="reject">❌ Reject</button>
                            </div>
                            <?php else: ?>
                            <span style="color: #666;"><?php echo $w->status === 'approved' ? 'Processed' : 'Rejected'; ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr>
                        <td colspan="7" class="mcs-empty-state">
                            <div class="mcs-empty-icon">🏦</div>
                            <h3>No Withdrawal Requests</h3>
                            <p>Pending withdrawal requests will appear here.</p>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    /**
     * Render settings tab
     */
    private function render_settings_tab() {
        if (isset($_POST['save_wallet_settings']) && wp_verify_nonce($_POST['_wpnonce'], 'mcs_wallet_settings')) {
            $this->save_settings();
            echo '<div class="notice notice-success is-dismissible"><p>✅ Settings saved!</p></div>';
        }
        ?>
        <form method="post" class="mcs-settings-form">
            <?php wp_nonce_field('mcs_wallet_settings'); ?>
            
            <div class="mcs-settings-section">
                <h3>💰 General Settings</h3>
                
                <div class="mcs-form-group">
                    <label>
                        <input type="checkbox" name="mcs_wallet_enabled" value="yes" <?php checked(get_option('mcs_wallet_enabled', 'yes'), 'yes'); ?>>
                        Enable Wallet System
                    </label>
                </div>
                
                <div class="mcs-form-group">
                    <label>
                        <input type="checkbox" name="mcs_wallet_funding" value="yes" <?php checked(get_option('mcs_wallet_funding', 'yes'), 'yes'); ?>>
                        Allow Wallet Funding
                    </label>
                </div>
                
                <div class="mcs-form-group">
                    <label>
                        <input type="checkbox" name="mcs_wallet_withdrawal_enabled" value="yes" <?php checked(get_option('mcs_wallet_withdrawal_enabled', 'no'), 'yes'); ?>>
                        Allow Withdrawals
                    </label>
                </div>
            </div>
            
            <div class="mcs-settings-section">
                <h3>💳 Funding Settings</h3>
                
                <div class="mcs-form-group">
                    <label>Minimum Deposit Amount (₦)</label>
                    <input type="number" name="mcs_wallet_min_deposit" value="<?php echo esc_attr(get_option('mcs_wallet_min_deposit', 1000)); ?>" min="0" step="100">
                </div>
            </div>
            
            <div class="mcs-settings-section">
                <h3>🏦 Withdrawal Settings</h3>
                
                <div class="mcs-form-group">
                    <label>Minimum Withdrawal Amount (₦)</label>
                    <input type="number" name="mcs_wallet_min_withdrawal" value="<?php echo esc_attr(get_option('mcs_wallet_min_withdrawal', 5000)); ?>" min="0" step="100">
                </div>
            </div>
            
            <div class="mcs-settings-section">
                <h3>🎁 Cashback Settings</h3>
                
                <div class="mcs-form-group">
                    <label>
                        <input type="checkbox" name="mcs_wallet_cashback" value="yes" <?php checked(get_option('mcs_wallet_cashback', 'yes'), 'yes'); ?>>
                        Enable Subscription Cashback
                    </label>
                </div>
                
                <div class="mcs-form-group">
                    <label>
                        <input type="checkbox" name="mcs_wallet_refund_enabled" value="yes" <?php checked(get_option('mcs_wallet_refund_enabled', 'yes'), 'yes'); ?>>
                        Refund to Wallet on Order Refund
                    </label>
                </div>
            </div>
            
            <p>
                <button type="submit" name="save_wallet_settings" class="button button-primary button-large">💾 Save Settings</button>
            </p>
        </form>
        <?php
    }
    
    /**
     * Save settings
     */
    private function save_settings() {
        update_option('mcs_wallet_enabled', isset($_POST['mcs_wallet_enabled']) ? 'yes' : 'no');
        update_option('mcs_wallet_funding', isset($_POST['mcs_wallet_funding']) ? 'yes' : 'no');
        update_option('mcs_wallet_withdrawal_enabled', isset($_POST['mcs_wallet_withdrawal_enabled']) ? 'yes' : 'no');
        update_option('mcs_wallet_min_deposit', absint($_POST['mcs_wallet_min_deposit'] ?? 1000));
        update_option('mcs_wallet_min_withdrawal', absint($_POST['mcs_wallet_min_withdrawal'] ?? 5000));
        update_option('mcs_wallet_cashback', isset($_POST['mcs_wallet_cashback']) ? 'yes' : 'no');
        update_option('mcs_wallet_refund_enabled', isset($_POST['mcs_wallet_refund_enabled']) ? 'yes' : 'no');
    }
    
    /**
     * Get all transactions
     */
    private function get_all_transactions($limit = 100) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("
            SELECT t.*, u.display_name, u.user_email
            FROM {$wpdb->prefix}mcs_wallet_transactions t
            LEFT JOIN {$wpdb->users} u ON t.user_id = u.ID
            ORDER BY t.created_at DESC
            LIMIT %d
        ", $limit));
    }
    
    /**
     * Get all withdrawals
     */
    private function get_all_withdrawals() {
        global $wpdb;
        return $wpdb->get_results("
            SELECT w.*, u.display_name, u.user_email
            FROM {$wpdb->prefix}mcs_wallet_withdrawals w
            LEFT JOIN {$wpdb->users} u ON w.user_id = u.ID
            ORDER BY FIELD(w.status, 'pending', 'approved', 'rejected'), w.created_at DESC
        ");
    }
    
    /**
     * Get pending withdrawal count
     */
    private function get_pending_withdrawal_count() {
        global $wpdb;
        return $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}mcs_wallet_withdrawals WHERE status = 'pending'");
    }
    
    /**
     * AJAX: Wallet action (credit/debit)
     */
    public function ajax_wallet_action() {
        check_ajax_referer('mcs_admin_wallet', '_wpnonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }
        
        $user_id = absint($_POST['user_id'] ?? 0);
        $action_type = sanitize_text_field($_POST['action_type'] ?? '');
        $amount = floatval($_POST['amount'] ?? 0);
        $note = sanitize_text_field($_POST['note'] ?? '');
        
        if (!$user_id || !$action_type || $amount <= 0) {
            wp_send_json_error(array('message' => 'Invalid data'));
        }
        
        if ($action_type === 'credit') {
            $result = MCS_Wallet::admin_credit($user_id, $amount, $note);
        } else {
            $result = MCS_Wallet::admin_debit($user_id, $amount, $note);
        }
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success(array(
            'message' => sprintf('Wallet %s successfully! New balance: %s', 
                $action_type === 'credit' ? 'credited' : 'debited',
                html_entity_decode(strip_tags(wc_price($result)))
            )
        ));
    }
    
    /**
     * AJAX: Process withdrawal
     */
    public function ajax_process_withdrawal() {
        check_ajax_referer('mcs_admin_withdrawal', '_wpnonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }
        
        global $wpdb;
        
        $id = absint($_POST['withdrawal_id'] ?? 0);
        $action = sanitize_text_field($_POST['withdrawal_action'] ?? '');
        $note = sanitize_text_field($_POST['note'] ?? '');
        
        if (!$id || !in_array($action, array('approve', 'reject'))) {
            wp_send_json_error(array('message' => 'Invalid request'));
        }
        
        $withdrawal = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mcs_wallet_withdrawals WHERE id = %d",
            $id
        ));
        
        if (!$withdrawal || $withdrawal->status !== 'pending') {
            wp_send_json_error(array('message' => 'Withdrawal not found or already processed'));
        }
        
        if ($action === 'approve') {
            $wpdb->update(
                $wpdb->prefix . 'mcs_wallet_withdrawals',
                array(
                    'status' => 'approved',
                    'processed_by' => get_current_user_id(),
                    'processed_at' => current_time('mysql'),
                    'admin_notes' => $note,
                ),
                array('id' => $id)
            );
            
            do_action('mcs_wallet_withdrawal_approved', $withdrawal->user_id, $withdrawal);
            
            wp_send_json_success(array('message' => 'Withdrawal approved'));
        } else {
            // Refund amount back to wallet
            MCS_Wallet::credit(
                $withdrawal->user_id,
                $withdrawal->amount,
                'refund',
                sprintf('Withdrawal #%d rejected: %s', $id, $note),
                'withdrawal',
                $id
            );
            
            $wpdb->update(
                $wpdb->prefix . 'mcs_wallet_withdrawals',
                array(
                    'status' => 'rejected',
                    'processed_by' => get_current_user_id(),
                    'processed_at' => current_time('mysql'),
                    'admin_notes' => $note,
                ),
                array('id' => $id)
            );
            
            do_action('mcs_wallet_withdrawal_rejected', $withdrawal->user_id, $withdrawal, $note);
            
            wp_send_json_success(array('message' => 'Withdrawal rejected and funds returned to wallet'));
        }
    }
}
