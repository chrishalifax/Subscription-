<?php
/**
 * MCS My Account - User Dashboard
 * Complete Subscriptions (with upgrade), Wallet & Family Management
 * 
 * @version 3.1.0
 */
if (!defined('ABSPATH')) exit;

class MCS_My_Account {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        add_action('init', array($this, 'register_endpoints'), 1);
        add_filter('query_vars', array($this, 'add_query_vars'), 0);
        add_filter('woocommerce_account_menu_items', array($this, 'add_menu_items'));
        add_action('woocommerce_account_mcs-subscriptions_endpoint', array($this, 'render_subscriptions_page'));
        add_action('woocommerce_account_mcs-wallet_endpoint', array($this, 'render_wallet_page'));
        add_action('woocommerce_account_mcs-family_endpoint', array($this, 'render_family_page'));
        add_action('template_redirect', array($this, 'redirect_guests'));
        add_action('wp_head', array($this, 'output_styles'));
        add_action('wp_footer', array($this, 'output_scripts'));
    }
    
    public function register_endpoints() {
        add_rewrite_endpoint('mcs-subscriptions', EP_ROOT | EP_PAGES);
        add_rewrite_endpoint('mcs-wallet', EP_ROOT | EP_PAGES);
        add_rewrite_endpoint('mcs-family', EP_ROOT | EP_PAGES);
    }
    
    public function add_query_vars($vars) {
        $vars[] = 'mcs-subscriptions';
        $vars[] = 'mcs-wallet';
        $vars[] = 'mcs-family';
        return $vars;
    }
    
    public function redirect_guests() {
        if (!is_user_logged_in()) {
            $endpoints = array('mcs-subscriptions', 'mcs-wallet', 'mcs-family');
            foreach ($endpoints as $ep) {
                if (is_wc_endpoint_url($ep)) {
                    wp_redirect(wc_get_page_permalink('myaccount'));
                    exit;
                }
            }
        }
    }
    
    public function add_menu_items($items) {
        $new_items = array();
        
        foreach ($items as $key => $label) {
            if ($key === 'customer-logout') {
                $new_items['mcs-subscriptions'] = '🔁 My Subscriptions';
                
                if (get_option('mcs_wallet_enabled', 'yes') === 'yes') {
                    $new_items['mcs-wallet'] = '💰 Wallet';
                }
                
                if (get_option('mcs_family_enabled', 'yes') === 'yes') {
                    $new_items['mcs-family'] = '👨‍👩‍👧 Family';
                }
            }
            $new_items[$key] = $label;
        }
        
        return $new_items;
    }
    
    private function get_delivery_label($schedule) {
        $labels = array(
            'bulk' => 'Full Supply at Once',
            'monthly' => 'Monthly',
            'bimonthly' => 'Every 2 Months',
            'quarterly' => 'Every 3 Months',
        );
        return isset($labels[$schedule]) ? $labels[$schedule] : 'Standard';
    }
    
    /**
     * Render subscriptions page
     */
    public function render_subscriptions_page() {
        $user_id = get_current_user_id();
        
        // Ensure tables exist
        if (!MCS_Database::tables_exist()) {
            MCS_Database::create_tables();
        }
        
        $subscriptions = MCS_Database::get_user_subscriptions($user_id);
        $stats = MCS_Database::get_subscription_stats($user_id);
        $wallet_balance = MCS_Wallet::get_balance($user_id);
        $all_plans = MedeCify_Subscription_Model::get_subscription_plans();
        ?>
        <div class="mcs-dashboard">
            <h2>🔁 My Subscriptions</h2>
            
            <!-- Stats -->
            <div class="mcs-dash-stats">
                <div class="mcs-dash-stat">
                    <span class="mcs-ds-val"><?php echo intval($stats->total); ?></span>
                    <span class="mcs-ds-label">Total</span>
                </div>
                <div class="mcs-dash-stat mcs-ds-active">
                    <span class="mcs-ds-val"><?php echo intval($stats->active); ?></span>
                    <span class="mcs-ds-label">Active</span>
                </div>
                <div class="mcs-dash-stat mcs-ds-paused">
                    <span class="mcs-ds-val"><?php echo intval($stats->paused); ?></span>
                    <span class="mcs-ds-label">Paused</span>
                </div>
                <div class="mcs-dash-stat mcs-ds-cancelled">
                    <span class="mcs-ds-val"><?php echo intval($stats->cancelled); ?></span>
                    <span class="mcs-ds-label">Cancelled</span>
                </div>
            </div>
            
            <!-- Wallet Mini Card -->
            <div class="mcs-wallet-mini">
                <div class="mcs-wm-left">
                    <span class="mcs-wm-icon">💰</span>
                    <div class="mcs-wm-info">
                        <span class="mcs-wm-label">Wallet Balance</span>
                        <span class="mcs-wm-balance"><?php echo wc_price($wallet_balance); ?></span>
                    </div>
                </div>
                <a href="<?php echo esc_url(wc_get_endpoint_url('mcs-wallet')); ?>" class="mcs-btn mcs-btn-outline">View Wallet →</a>
            </div>
            
            <!-- Subscriptions List -->
            <?php if ($subscriptions && count($subscriptions) > 0): ?>
            <h3 style="margin-top: 30px;">Your Subscriptions</h3>
            <div class="mcs-subs-list">
                <?php foreach ($subscriptions as $sub): 
                    $items = MCS_Database::get_subscription_items($sub->id);
                    $first_item = !empty($items) ? $items[0] : null;
                    $delivery_label = $this->get_delivery_label($sub->delivery_schedule);
                    $plan_label = MCS_Subscription::get_plan_label($sub->plan_key);
                ?>
                <div class="mcs-sub-card mcs-sub-<?php echo esc_attr($sub->status); ?>">
                    <div class="mcs-sc-header">
                        <div class="mcs-sc-id">
                            <strong>Subscription #<?php echo esc_html($sub->id); ?></strong>
                            <?php echo MCS_Subscription::get_status_badge($sub->status); ?>
                        </div>
                        <div class="mcs-sc-type">
                            <?php if ($sub->auto_renew == 1): ?>
                            <span class="mcs-type-recurring">🔄 Auto-Renew</span>
                            <?php else: ?>
                            <span class="mcs-type-onetime">📦 One-Time</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="mcs-sc-body">
                        <div class="mcs-sc-product">
                            <?php if ($first_item): ?>
                            <div class="mcs-sc-prod-name">
                                <?php echo esc_html($first_item->product_name); ?>
                                <?php if (count($items) > 1): ?>
                                <span class="mcs-sc-more">+<?php echo count($items) - 1; ?> more</span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <div class="mcs-sc-plan-label"><?php echo esc_html($plan_label); ?> Plan</div>
                        </div>
                        
                        <div class="mcs-sc-details">
                            <div class="mcs-sc-detail">
                                <span class="mcs-scd-icon">💰</span>
                                <span class="mcs-scd-label">Amount</span>
                                <span class="mcs-scd-value"><?php echo wc_price($sub->total); ?></span>
                            </div>
                            <div class="mcs-sc-detail">
                                <span class="mcs-scd-icon">📅</span>
                                <span class="mcs-scd-label">Next Renewal</span>
                                <span class="mcs-scd-value">
                                    <?php 
                                    if ($sub->status === 'paused') {
                                        echo 'Paused';
                                    } elseif ($sub->status === 'cancelled') {
                                        echo 'Cancelled';
                                    } elseif ($sub->next_renewal_date) {
                                        echo date_i18n('M j, Y', strtotime($sub->next_renewal_date));
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="mcs-sc-detail">
                                <span class="mcs-scd-icon">🚚</span>
                                <span class="mcs-scd-label">Delivery</span>
                                <span class="mcs-scd-value"><?php echo esc_html($delivery_label); ?></span>
                            </div>
                            <div class="mcs-sc-detail">
                                <span class="mcs-scd-icon">🏷️</span>
                                <span class="mcs-scd-label">Discount</span>
                                <span class="mcs-scd-value"><?php echo esc_html($sub->discount_percent); ?>% OFF</span>
                            </div>
                        </div>
                        
                        <?php if ($sub->discount_amount > 0): ?>
                        <div class="mcs-sc-savings">
                            💰 You saved <?php echo wc_price($sub->discount_amount); ?> with this subscription!
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mcs-sc-actions">
                        <?php if ($sub->status === 'active'): ?>
                            <!-- Upgrade Button -->
                            <button class="mcs-btn mcs-btn-success mcs-upgrade-btn" data-id="<?php echo esc_attr($sub->id); ?>" data-current="<?php echo esc_attr($sub->plan_key); ?>">⬆️ Upgrade</button>
                            
                            <button class="mcs-btn mcs-btn-outline mcs-sub-action" data-action="pause" data-id="<?php echo esc_attr($sub->id); ?>">⏸️ Pause</button>
                            
                            <?php if (get_option('mcs_allow_skip', 'yes') === 'yes'): ?>
                            <button class="mcs-btn mcs-btn-outline mcs-sub-action" data-action="skip" data-id="<?php echo esc_attr($sub->id); ?>">⏭️ Skip</button>
                            <?php endif; ?>
                            
                            <?php if (get_option('mcs_allow_cancellation', 'yes') === 'yes'): ?>
                            <button class="mcs-btn mcs-btn-danger mcs-sub-action" data-action="cancel" data-id="<?php echo esc_attr($sub->id); ?>">❌ Cancel</button>
                            <?php endif; ?>
                        <?php elseif ($sub->status === 'paused'): ?>
                            <button class="mcs-btn mcs-btn-success mcs-sub-action" data-action="resume" data-id="<?php echo esc_attr($sub->id); ?>">▶️ Resume</button>
                        <?php endif; ?>
                        
                        <?php if ($sub->order_id): ?>
                        <a href="<?php echo esc_url(wc_get_endpoint_url('view-order', $sub->order_id)); ?>" class="mcs-btn mcs-btn-outline">📄 View Order</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="mcs-empty-state">
                <div class="mcs-empty-icon">📦</div>
                <h3>No Subscriptions Yet</h3>
                <p>Start saving with Subscribe & Save!</p>
                <a href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>" class="mcs-btn mcs-btn-primary">🛒 Shop Now</a>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Upgrade Modal -->
        <div class="mcs-modal" id="mcs-upgrade-modal">
            <div class="mcs-modal-overlay"></div>
            <div class="mcs-modal-content">
                <div class="mcs-modal-header">
                    <h3>⬆️ Upgrade Your Subscription</h3>
                    <button class="mcs-modal-close">&times;</button>
                </div>
                <div class="mcs-modal-body">
                    <p>Select a longer duration to get more savings!</p>
                    <form id="mcs-upgrade-form">
                        <input type="hidden" name="subscription_id" id="mcs-upgrade-sub-id">
                        <div class="mcs-upgrade-plans">
                            <?php foreach ($all_plans as $key => $plan): 
                                $discount = MedeCify_Subscription_Model::get_plan_discount($key);
                            ?>
                            <label class="mcs-upgrade-plan" data-plan="<?php echo esc_attr($key); ?>">
                                <input type="radio" name="new_plan" value="<?php echo esc_attr($key); ?>">
                                <div class="mcs-up-content">
                                    <span class="mcs-up-name"><?php echo esc_html($plan['label']); ?></span>
                                    <span class="mcs-up-discount"><?php echo $discount > 0 ? $discount . '% OFF' : 'No discount'; ?></span>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="mcs-btn mcs-btn-primary mcs-btn-block">Upgrade Now</button>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render wallet page
     */
    public function render_wallet_page() {
        $user_id = get_current_user_id();
        $wallet = MCS_Wallet::get_wallet_stats($user_id);
        $balance = $wallet ? $wallet->balance : 0;
        $transactions = MCS_Wallet::get_transactions($user_id, array('limit' => 30));
        
        $funding_enabled = get_option('mcs_wallet_funding', 'yes') === 'yes';
        $withdrawal_enabled = get_option('mcs_wallet_withdrawal_enabled', 'no') === 'yes';
        $min_deposit = floatval(get_option('mcs_wallet_min_deposit', 1000));
        $min_withdrawal = floatval(get_option('mcs_wallet_min_withdrawal', 5000));
        ?>
        <div class="mcs-wallet-page">
            <h2>💰 MedeCify Wallet</h2>
            
            <div class="mcs-wallet-hero">
                <div class="mcs-wh-balance-section">
                    <span class="mcs-wh-label">Available Balance</span>
                    <span class="mcs-wh-balance"><?php echo wc_price($balance); ?></span>
                </div>
                <div class="mcs-wh-actions">
                    <?php if ($funding_enabled): ?>
                    <button type="button" class="mcs-btn mcs-btn-primary" id="mcs-add-funds-btn">➕ Add Funds</button>
                    <?php endif; ?>
                    <?php if ($withdrawal_enabled && $balance >= $min_withdrawal): ?>
                    <button type="button" class="mcs-btn mcs-btn-outline" id="mcs-withdraw-btn">🏦 Withdraw</button>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="mcs-wallet-stats">
                <div class="mcs-ws-card">
                    <span class="mcs-ws-icon">💳</span>
                    <div class="mcs-ws-info">
                        <span class="mcs-ws-value"><?php echo wc_price($wallet ? $wallet->total_funded : 0); ?></span>
                        <span class="mcs-ws-label">Total Funded</span>
                    </div>
                </div>
                <div class="mcs-ws-card">
                    <span class="mcs-ws-icon">🎁</span>
                    <div class="mcs-ws-info">
                        <span class="mcs-ws-value"><?php echo wc_price(($wallet ? $wallet->total_cashback : 0) + ($wallet ? $wallet->total_bonus : 0)); ?></span>
                        <span class="mcs-ws-label">Total Earned</span>
                    </div>
                </div>
                <div class="mcs-ws-card">
                    <span class="mcs-ws-icon">🛒</span>
                    <div class="mcs-ws-info">
                        <span class="mcs-ws-value"><?php echo wc_price($wallet ? $wallet->total_debited : 0); ?></span>
                        <span class="mcs-ws-label">Total Spent</span>
                    </div>
                </div>
            </div>
            
            <div class="mcs-transactions-section">
                <h3>📋 Transaction History</h3>
                <?php if ($transactions && count($transactions) > 0): ?>
                <div class="mcs-trans-list">
                    <?php foreach ($transactions as $t): ?>
                    <div class="mcs-trans-item mcs-trans-<?php echo esc_attr($t->type); ?>">
                        <div class="mcs-ti-icon"><?php echo MCS_Wallet::get_category_icon($t->category); ?></div>
                        <div class="mcs-ti-info">
                            <span class="mcs-ti-title"><?php echo esc_html(MCS_Wallet::get_category_label($t->category)); ?></span>
                            <span class="mcs-ti-desc"><?php echo esc_html($t->description); ?></span>
                            <span class="mcs-ti-date"><?php echo date_i18n('M j, Y g:i a', strtotime($t->created_at)); ?></span>
                        </div>
                        <div class="mcs-ti-amount mcs-amt-<?php echo $t->type; ?>">
                            <?php echo $t->type === 'credit' ? '+' : '-'; ?><?php echo wc_price($t->amount); ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="mcs-no-trans"><p>No transactions yet.</p></div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Add Funds Modal -->
        <?php if ($funding_enabled): ?>
        <div class="mcs-modal" id="mcs-add-funds-modal">
            <div class="mcs-modal-overlay"></div>
            <div class="mcs-modal-content">
                <div class="mcs-modal-header">
                    <h3>➕ Add Funds to Wallet</h3>
                    <button class="mcs-modal-close">&times;</button>
                </div>
                <div class="mcs-modal-body">
                    <form id="mcs-add-funds-form">
                        <div class="mcs-form-group">
                            <label>Amount (₦)</label>
                            <input type="number" name="amount" id="mcs-fund-amount" min="<?php echo esc_attr($min_deposit); ?>" step="100" placeholder="Enter amount" required>
                            <small>Minimum: <?php echo wc_price($min_deposit); ?></small>
                        </div>
                        <div class="mcs-quick-amounts">
                            <button type="button" class="mcs-quick-amt" data-amount="5000">₦5,000</button>
                            <button type="button" class="mcs-quick-amt" data-amount="10000">₦10,000</button>
                            <button type="button" class="mcs-quick-amt" data-amount="20000">₦20,000</button>
                            <button type="button" class="mcs-quick-amt" data-amount="50000">₦50,000</button>
                        </div>
                        <button type="submit" class="mcs-btn mcs-btn-primary mcs-btn-block">Proceed to Payment →</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Withdraw Modal -->
        <?php if ($withdrawal_enabled): ?>
        <div class="mcs-modal" id="mcs-withdraw-modal">
            <div class="mcs-modal-overlay"></div>
            <div class="mcs-modal-content">
                <div class="mcs-modal-header">
                    <h3>🏦 Withdraw Funds</h3>
                    <button class="mcs-modal-close">&times;</button>
                </div>
                <div class="mcs-modal-body">
                    <form id="mcs-withdraw-form">
                        <div class="mcs-form-group">
                            <label>Amount (₦)</label>
                            <input type="number" name="amount" min="<?php echo esc_attr($min_withdrawal); ?>" max="<?php echo esc_attr($balance); ?>" step="100" required>
                            <small>Min: <?php echo wc_price($min_withdrawal); ?> | Available: <?php echo wc_price($balance); ?></small>
                        </div>
                        <div class="mcs-form-group">
                            <label>Bank Name</label>
                            <select name="bank_name" required>
                                <option value="">Select Bank</option>
                                <?php 
                                $banks = array('Access Bank', 'Zenith Bank', 'GTBank', 'First Bank', 'UBA', 'Sterling Bank', 'Union Bank', 'Fidelity Bank', 'Stanbic IBTC', 'Wema Bank', 'Polaris Bank', 'Keystone Bank', 'Ecobank', 'FCMB', 'Kuda Bank', 'Opay', 'Moniepoint', 'Palmpay');
                                foreach ($banks as $bank): 
                                ?>
                                <option value="<?php echo esc_attr($bank); ?>"><?php echo esc_html($bank); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mcs-form-group">
                            <label>Account Number</label>
                            <input type="text" name="account_number" maxlength="10" pattern="[0-9]{10}" required>
                        </div>
                        <div class="mcs-form-group">
                            <label>Account Name</label>
                            <input type="text" name="account_name" required>
                        </div>
                        <div class="mcs-withdraw-note">
                            <p>⚠️ Withdrawals are processed within 24-48 hours.</p>
                        </div>
                        <button type="submit" class="mcs-btn mcs-btn-primary mcs-btn-block">Submit Request</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php
    }
    
    /**
     * Render family page
     */
    public function render_family_page() {
        $user_id = get_current_user_id();
        $members = MCS_Family::get_all($user_id);
        $relationships = MCS_Family::get_relationships();
        $states = MCS_Family::get_nigerian_states();
        ?>
        <div class="mcs-family-page">
            <h2>👨‍👩‍👧 Family & Dependents</h2>
            <p class="mcs-family-intro">Manage medications for your loved ones. At checkout, you can choose to order for any family member.</p>
            
            <button class="mcs-btn mcs-btn-primary" id="mcs-add-member-btn">➕ Add Family Member</button>
            
            <?php if ($members && count($members) > 0): ?>
            <div class="mcs-family-grid">
                <?php foreach ($members as $m): 
                    $member_orders = MCS_Family::get_member_orders($m->id, 3);
                ?>
                <div class="mcs-family-card">
                    <div class="mcs-fc-header">
                        <span class="mcs-fc-avatar">👤</span>
                        <div class="mcs-fc-name">
                            <strong><?php echo esc_html($m->name); ?></strong>
                            <span class="mcs-fc-rel"><?php echo esc_html($m->relationship ?: 'Family Member'); ?></span>
                        </div>
                        <div class="mcs-fc-actions">
                            <button class="mcs-edit-member" data-id="<?php echo $m->id; ?>" title="Edit">✏️</button>
                            <button class="mcs-delete-member" data-id="<?php echo $m->id; ?>" title="Remove">🗑️</button>
                        </div>
                    </div>
                    <div class="mcs-fc-body">
                        <div class="mcs-fc-info-grid">
                            <?php if ($m->age): ?>
                            <div class="mcs-fc-info">
                                <span class="mcs-fci-label">Age</span>
                                <span class="mcs-fci-value"><?php echo esc_html($m->age); ?> years</span>
                            </div>
                            <?php endif; ?>
                            <?php if ($m->gender): ?>
                            <div class="mcs-fc-info">
                                <span class="mcs-fci-label">Gender</span>
                                <span class="mcs-fci-value"><?php echo esc_html(ucfirst($m->gender)); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($m->phone): ?>
                            <div class="mcs-fc-info">
                                <span class="mcs-fci-label">Phone</span>
                                <span class="mcs-fci-value"><?php echo esc_html($m->phone); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($m->blood_type): ?>
                            <div class="mcs-fc-info">
                                <span class="mcs-fci-label">Blood Type</span>
                                <span class="mcs-fci-value"><?php echo esc_html($m->blood_type); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($m->address): ?>
                        <div class="mcs-fc-section">
                            <span class="mcs-fcs-label">📍 Address</span>
                            <p><?php echo esc_html($m->address); ?><?php if ($m->city) echo ', ' . esc_html($m->city); ?><?php if ($m->state) echo ', ' . esc_html($m->state); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($m->allergies): ?>
                        <div class="mcs-fc-section mcs-fc-allergies">
                            <span class="mcs-fcs-label">⚠️ Allergies</span>
                            <p><?php echo esc_html($m->allergies); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($m->medical_conditions): ?>
                        <div class="mcs-fc-section">
                            <span class="mcs-fcs-label">🏥 Medical Conditions</span>
                            <p><?php echo esc_html($m->medical_conditions); ?></p>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($member_orders): ?>
                        <div class="mcs-fc-orders">
                            <span class="mcs-fco-label">📦 Recent Orders</span>
                            <ul>
                                <?php foreach ($member_orders as $order): ?>
                                <li>
                                    <a href="<?php echo esc_url($order->get_view_order_url()); ?>">
                                        Order #<?php echo $order->get_id(); ?>
                                    </a>
                                    - <?php echo $order->get_formatted_order_total(); ?>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="mcs-empty-state">
                <div class="mcs-empty-icon">👨‍👩‍👧</div>
                <h3>No Family Members Added</h3>
                <p>Add family members to easily order medications on their behalf.</p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Add/Edit Member Modal -->
        <div class="mcs-modal" id="mcs-member-modal">
            <div class="mcs-modal-overlay"></div>
            <div class="mcs-modal-content mcs-modal-lg">
                <div class="mcs-modal-header">
                    <h3 id="mcs-member-modal-title">➕ Add Family Member</h3>
                    <button class="mcs-modal-close">&times;</button>
                </div>
                <div class="mcs-modal-body">
                    <form id="mcs-member-form">
                        <input type="hidden" name="member_id" id="mcs-member-id" value="0">
                        
                        <div class="mcs-form-row">
                            <div class="mcs-form-group">
                                <label>Full Name *</label>
                                <input type="text" name="name" id="mcs-member-name" required>
                            </div>
                            <div class="mcs-form-group">
                                <label>Relationship</label>
                                <select name="relationship" id="mcs-member-relationship">
                                    <option value="">Select...</option>
                                    <?php foreach ($relationships as $key => $label): ?>
                                    <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mcs-form-row">
                            <div class="mcs-form-group">
                                <label>Age</label>
                                <input type="number" name="age" id="mcs-member-age" min="0" max="150">
                            </div>
                            <div class="mcs-form-group">
                                <label>Gender</label>
                                <select name="gender" id="mcs-member-gender">
                                    <option value="">Select...</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                </select>
                            </div>
                            <div class="mcs-form-group">
                                <label>Blood Type</label>
                                <select name="blood_type" id="mcs-member-blood">
                                    <option value="">Unknown</option>
                                    <option value="A+">A+</option>
                                    <option value="A-">A-</option>
                                    <option value="B+">B+</option>
                                    <option value="B-">B-</option>
                                    <option value="AB+">AB+</option>
                                    <option value="AB-">AB-</option>
                                    <option value="O+">O+</option>
                                    <option value="O-">O-</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mcs-form-row">
                            <div class="mcs-form-group">
                                <label>Phone</label>
                                <input type="tel" name="phone" id="mcs-member-phone" placeholder="08012345678">
                            </div>
                            <div class="mcs-form-group">
                                <label>Email</label>
                                <input type="email" name="email" id="mcs-member-email" placeholder="email@example.com">
                                <small>They will be notified when you order for them</small>
                            </div>
                        </div>
                        
                        <div class="mcs-form-section">
                            <h4>📍 Delivery Address</h4>
                            <div class="mcs-form-group">
                                <label>Street Address</label>
                                <textarea name="address" id="mcs-member-address" rows="2" placeholder="Enter street address..."></textarea>
                            </div>
                            <div class="mcs-form-row">
                                <div class="mcs-form-group">
                                    <label>City</label>
                                    <input type="text" name="city" id="mcs-member-city">
                                </div>
                                <div class="mcs-form-group">
                                    <label>State</label>
                                    <select name="state" id="mcs-member-state">
                                        <option value="">Select State</option>
                                        <?php foreach ($states as $state): ?>
                                        <option value="<?php echo esc_attr($state); ?>"><?php echo esc_html($state); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mcs-form-section">
                            <h4>📋 Medical Information</h4>
                            <div class="mcs-form-group">
                                <label>Allergies</label>
                                <textarea name="allergies" id="mcs-member-allergies" rows="2" placeholder="List any known allergies..."></textarea>
                            </div>
                            <div class="mcs-form-group">
                                <label>Medical Conditions</label>
                                <textarea name="medical_conditions" id="mcs-member-conditions" rows="2" placeholder="List any medical conditions..."></textarea>
                            </div>
                            <div class="mcs-form-group">
                                <label>Current Medications</label>
                                <textarea name="current_medications" id="mcs-member-medications" rows="2" placeholder="List current medications..."></textarea>
                            </div>
                        </div>
                        
                        <div class="mcs-form-actions">
                            <button type="button" class="mcs-btn mcs-btn-outline mcs-modal-close-btn">Cancel</button>
                            <button type="submit" class="mcs-btn mcs-btn-primary">💾 Save Member</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Output styles
     */
    public function output_styles() {
        if (!is_account_page()) return;
        ?>
        <style>
        .mcs-dashboard h2, .mcs-wallet-page h2, .mcs-family-page h2 { margin-bottom: 20px; font-size: 24px; color: #1d2327; }
        .mcs-dash-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 25px; }
        @media (max-width: 768px) { .mcs-dash-stats { grid-template-columns: repeat(2, 1fr); } }
        .mcs-dash-stat { background: #fff; border: 1px solid #e0e0e0; border-radius: 12px; padding: 20px; text-align: center; }
        .mcs-ds-val { display: block; font-size: 28px; font-weight: 700; color: #333; }
        .mcs-ds-label { font-size: 12px; color: #666; text-transform: uppercase; }
        .mcs-ds-active { border-left: 4px solid #4caf50; }
        .mcs-ds-paused { border-left: 4px solid #ff9800; }
        .mcs-ds-cancelled { border-left: 4px solid #f44336; }
        .mcs-wallet-mini { display: flex; justify-content: space-between; align-items: center; background: linear-gradient(135deg, #00796b, #26a69a); color: #fff; padding: 20px; border-radius: 12px; margin-bottom: 25px; flex-wrap: wrap; gap: 15px; }
        .mcs-wm-left { display: flex; align-items: center; gap: 15px; }
        .mcs-wm-icon { font-size: 36px; }
        .mcs-wm-info { display: flex; flex-direction: column; }
        .mcs-wm-label { font-size: 12px; opacity: 0.9; }
        .mcs-wm-balance { font-size: 28px; font-weight: 700; }
        .mcs-subs-list { display: flex; flex-direction: column; gap: 20px; }
        .mcs-sub-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 12px; overflow: hidden; border-left: 4px solid #4caf50; }
        .mcs-sub-paused { border-left-color: #ff9800; }
        .mcs-sub-cancelled { border-left-color: #f44336; opacity: 0.7; }
        .mcs-sc-header { display: flex; justify-content: space-between; align-items: center; padding: 15px 20px; background: #f8f9fa; border-bottom: 1px solid #e0e0e0; flex-wrap: wrap; gap: 10px; }
        .mcs-sc-id { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .mcs-type-recurring { color: #00796b; font-size: 13px; font-weight: 600; }
        .mcs-type-onetime { color: #666; font-size: 13px; }
        .mcs-sc-body { padding: 20px; }
        .mcs-sc-prod-name { font-weight: 600; font-size: 16px; color: #1d2327; }
        .mcs-sc-more { font-size: 12px; color: #666; margin-left: 8px; }
        .mcs-sc-plan-label { font-size: 13px; color: #00796b; margin-top: 4px; }
        .mcs-sc-details { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-top: 20px; padding-top: 20px; border-top: 1px solid #f0f0f0; }
        @media (max-width: 600px) { .mcs-sc-details { grid-template-columns: 1fr 1fr; } }
        .mcs-sc-detail { display: flex; flex-direction: column; }
        .mcs-scd-icon { font-size: 18px; margin-bottom: 4px; }
        .mcs-scd-label { font-size: 11px; color: #999; text-transform: uppercase; }
        .mcs-scd-value { font-size: 14px; font-weight: 600; color: #333; }
        .mcs-sc-savings { margin-top: 15px; padding: 12px; background: #e8f5e9; border-radius: 8px; color: #2e7d32; font-size: 13px; font-weight: 500; }
        .mcs-sc-actions { display: flex; gap: 10px; padding: 15px 20px; border-top: 1px solid #e0e0e0; background: #fafafa; flex-wrap: wrap; }
        .mcs-btn { display: inline-flex; align-items: center; justify-content: center; padding: 10px 20px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; border: none; transition: all 0.2s; text-decoration: none; }
        .mcs-btn-primary { background: #00796b; color: #fff; }
        .mcs-btn-primary:hover { background: #00695c; color: #fff; }
        .mcs-btn-success { background: #4caf50; color: #fff; }
        .mcs-btn-success:hover { background: #43a047; }
        .mcs-btn-outline { background: #fff; border: 2px solid #00796b; color: #00796b; }
        .mcs-btn-outline:hover { background: #e0f2f1; color: #00796b; }
        .mcs-btn-danger { background: #f44336; color: #fff; }
        .mcs-btn-danger:hover { background: #e53935; }
        .mcs-btn-block { width: 100%; }
        .mcs-empty-state { text-align: center; padding: 60px 20px; background: #f8f9fa; border-radius: 12px; margin-top: 25px; }
        .mcs-empty-icon { font-size: 64px; margin-bottom: 15px; }
        .mcs-empty-state h3 { margin: 0 0 10px; color: #1d2327; }
        .mcs-empty-state p { color: #666; margin-bottom: 20px; }
        .mcs-wallet-hero { background: linear-gradient(135deg, #00796b, #26a69a); color: #fff; padding: 30px; border-radius: 16px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 20px; }
        .mcs-wh-label { display: block; font-size: 14px; opacity: 0.9; margin-bottom: 5px; }
        .mcs-wh-balance { font-size: 36px; font-weight: 700; }
        .mcs-wh-actions { display: flex; gap: 12px; flex-wrap: wrap; }
        .mcs-wh-actions .mcs-btn-outline { border-color: #fff; color: #fff; }
        .mcs-wh-actions .mcs-btn-outline:hover { background: rgba(255,255,255,0.1); }
        .mcs-wallet-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-bottom: 25px; }
        @media (max-width: 768px) { .mcs-wallet-stats { grid-template-columns: 1fr; } }
        .mcs-ws-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 12px; padding: 20px; display: flex; align-items: center; gap: 15px; }
        .mcs-ws-icon { font-size: 32px; }
        .mcs-ws-info { display: flex; flex-direction: column; }
        .mcs-ws-value { font-size: 20px; font-weight: 700; color: #333; }
        .mcs-ws-label { font-size: 12px; color: #666; }
        .mcs-transactions-section h3 { margin-bottom: 15px; }
        .mcs-trans-list { background: #fff; border: 1px solid #e0e0e0; border-radius: 12px; overflow: hidden; }
        .mcs-trans-item { display: flex; align-items: center; gap: 15px; padding: 15px 20px; border-bottom: 1px solid #f0f0f0; }
        .mcs-trans-item:last-child { border-bottom: none; }
        .mcs-ti-icon { font-size: 28px; }
        .mcs-ti-info { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .mcs-ti-title { font-weight: 600; font-size: 14px; color: #333; }
        .mcs-ti-desc { font-size: 12px; color: #666; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .mcs-ti-date { font-size: 11px; color: #999; margin-top: 4px; }
        .mcs-ti-amount { font-size: 16px; font-weight: 700; white-space: nowrap; }
        .mcs-amt-credit { color: #4caf50; }
        .mcs-amt-debit { color: #f44336; }
        .mcs-no-trans { text-align: center; padding: 40px; color: #666; background: #f8f9fa; border-radius: 12px; }
        .mcs-family-intro { color: #666; margin-bottom: 20px; }
        .mcs-family-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 20px; margin-top: 25px; }
        .mcs-family-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 12px; overflow: hidden; }
        .mcs-fc-header { display: flex; align-items: center; gap: 12px; padding: 16px; background: #f8f9fa; border-bottom: 1px solid #e0e0e0; }
        .mcs-fc-avatar { font-size: 40px; }
        .mcs-fc-name { flex: 1; min-width: 0; }
        .mcs-fc-name strong { display: block; font-size: 16px; color: #1d2327; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .mcs-fc-rel { font-size: 13px; color: #666; }
        .mcs-fc-actions { display: flex; gap: 8px; }
        .mcs-fc-actions button { background: none; border: none; cursor: pointer; font-size: 18px; padding: 5px; border-radius: 6px; }
        .mcs-fc-actions button:hover { background: #e0e0e0; }
        .mcs-fc-body { padding: 16px; }
        .mcs-fc-info-grid { display: flex; flex-wrap: wrap; gap: 15px; margin-bottom: 15px; }
        .mcs-fc-info { display: flex; flex-direction: column; min-width: 70px; }
        .mcs-fci-label { font-size: 11px; color: #999; text-transform: uppercase; }
        .mcs-fci-value { font-size: 14px; font-weight: 600; color: #333; }
        .mcs-fc-section { margin-bottom: 12px; padding: 12px; background: #f8f9fa; border-radius: 8px; }
        .mcs-fc-allergies { background: #fff3e0; }
        .mcs-fcs-label { display: block; font-size: 12px; font-weight: 600; color: #666; margin-bottom: 6px; }
        .mcs-fc-section p { margin: 0; font-size: 13px; color: #333; }
        .mcs-fc-orders { margin-top: 15px; padding-top: 15px; border-top: 1px solid #e0e0e0; }
        .mcs-fco-label { display: block; font-size: 12px; font-weight: 600; color: #666; margin-bottom: 8px; }
        .mcs-fc-orders ul { margin: 0; padding-left: 18px; font-size: 13px; }
        .mcs-fc-orders li { margin-bottom: 4px; }
        .mcs-fc-orders a { color: #00796b; }
        .mcs-modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 999999; align-items: center; justify-content: center; padding: 20px; }
        .mcs-modal.active { display: flex; }
        .mcs-modal-overlay { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); }
        .mcs-modal-content { position: relative; background: #fff; border-radius: 16px; width: 100%; max-width: 450px; max-height: 90vh; overflow-y: auto; }
        .mcs-modal-lg { max-width: 600px; }
        .mcs-modal-header { display: flex; justify-content: space-between; align-items: center; padding: 20px; border-bottom: 1px solid #e0e0e0; position: sticky; top: 0; background: #fff; z-index: 1; }
        .mcs-modal-header h3 { margin: 0; font-size: 18px; }
        .mcs-modal-close { font-size: 28px; cursor: pointer; background: none; border: none; color: #666; line-height: 1; }
        .mcs-modal-body { padding: 20px; }
        .mcs-form-group { margin-bottom: 18px; }
        .mcs-form-group label { display: block; font-weight: 600; margin-bottom: 8px; font-size: 14px; color: #333; }
        .mcs-form-group input, .mcs-form-group select, .mcs-form-group textarea { width: 100%; padding: 12px; border: 2px solid #e0e0e0; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
        .mcs-form-group input:focus, .mcs-form-group select:focus, .mcs-form-group textarea:focus { outline: none; border-color: #00796b; }
        .mcs-form-group small { display: block; margin-top: 6px; color: #666; font-size: 12px; }
        .mcs-form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 15px; }
        .mcs-form-section { margin-top: 20px; padding-top: 20px; border-top: 1px solid #e0e0e0; }
        .mcs-form-section h4 { margin: 0 0 18px; color: #00796b; font-size: 15px; }
        .mcs-form-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px; padding-top: 20px; border-top: 1px solid #e0e0e0; }
        .mcs-quick-amounts { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .mcs-quick-amt { flex: 1; min-width: 70px; padding: 12px; border: 2px solid #e0e0e0; border-radius: 8px; background: #fff; cursor: pointer; font-size: 13px; font-weight: 600; }
        .mcs-quick-amt:hover { border-color: #00796b; background: #e0f2f1; }
        .mcs-withdraw-note { background: #fff3e0; border: 1px solid #ff9800; border-radius: 8px; padding: 12px; margin-bottom: 18px; }
        .mcs-withdraw-note p { margin: 0; font-size: 13px; color: #e65100; }
        .mcs-upgrade-plans { display: flex; flex-direction: column; gap: 10px; margin-bottom: 20px; }
        .mcs-upgrade-plan { display: flex; align-items: center; padding: 15px; border: 2px solid #e0e0e0; border-radius: 10px; cursor: pointer; transition: all 0.2s; }
        .mcs-upgrade-plan:hover { border-color: #00796b; background: #f5f5f5; }
        .mcs-upgrade-plan.selected { border-color: #00796b; background: #e0f2f1; }
        .mcs-upgrade-plan.current { opacity: 0.5; pointer-events: none; }
        .mcs-upgrade-plan input { margin-right: 12px; }
        .mcs-up-content { display: flex; justify-content: space-between; flex: 1; }
        .mcs-up-name { font-weight: 600; }
        .mcs-up-discount { color: #4caf50; font-weight: 600; }
        </style>
        <?php
    }
    
    /**
     * Output scripts
     */
    public function output_scripts() {
        if (!is_account_page()) return;
        ?>
        <script>
        jQuery(function($) {
            var mcsData = {
                ajaxUrl: '<?php echo admin_url('admin-ajax.php'); ?>',
                nonce: '<?php echo wp_create_nonce('mcs_wallet_nonce'); ?>'
            };
            
            // Modal functions
            window.closeMemberModal = function() {
                $('#mcs-member-modal').removeClass('active');
            };
            
            $('.mcs-modal-overlay, .mcs-modal-close, .mcs-modal-close-btn').on('click', function() {
                $(this).closest('.mcs-modal').removeClass('active');
            });
            
            // Subscription actions
            $('.mcs-sub-action').on('click', function() {
                var $btn = $(this);
                var action = $btn.data('action');
                var id = $btn.data('id');
                
                var confirmMsg = {
                    'pause': 'Pause this subscription?',
                    'resume': 'Resume this subscription?',
                    'cancel': 'Cancel this subscription? This cannot be undone.',
                    'skip': 'Skip next delivery?'
                };
                
                if (!confirm(confirmMsg[action])) return;
                
                $btn.prop('disabled', true).text('Processing...');
                
                $.post(mcsData.ajaxUrl, {
                    action: 'mcs_' + action + '_subscription',
                    subscription_id: id,
                    nonce: mcsData.nonce
                }, function(r) {
                    if (r.success) {
                        alert('✅ ' + r.data.message);
                        location.reload();
                    } else {
                        alert('❌ ' + r.data.message);
                        $btn.prop('disabled', false);
                    }
                }).fail(function() {
                    alert('❌ Request failed. Please try again.');
                    $btn.prop('disabled', false);
                });
            });
            
            // Upgrade subscription
            $('.mcs-upgrade-btn').on('click', function() {
                var id = $(this).data('id');
                var current = $(this).data('current');
                
                $('#mcs-upgrade-sub-id').val(id);
                $('.mcs-upgrade-plan').removeClass('selected current');
                $('.mcs-upgrade-plan[data-plan="' + current + '"]').addClass('current');
                $('#mcs-upgrade-modal').addClass('active');
            });
            
            $('.mcs-upgrade-plan').on('click', function() {
                if ($(this).hasClass('current')) return;
                $('.mcs-upgrade-plan').removeClass('selected');
                $(this).addClass('selected');
                $(this).find('input').prop('checked', true);
            });
            
            $('#mcs-upgrade-form').on('submit', function(e) {
                e.preventDefault();
                var subId = $('#mcs-upgrade-sub-id').val();
                var newPlan = $('input[name="new_plan"]:checked').val();
                
                if (!newPlan) {
                    alert('Please select a plan');
                    return;
                }
                
                var $btn = $(this).find('button[type="submit"]').prop('disabled', true).text('Upgrading...');
                
                $.post(mcsData.ajaxUrl, {
                    action: 'mcs_upgrade_subscription',
                    subscription_id: subId,
                    new_plan: newPlan,
                    nonce: mcsData.nonce
                }, function(r) {
                    if (r.success) {
                        alert('✅ ' + r.data.message);
                        location.reload();
                    } else {
                        alert('❌ ' + r.data.message);
                        $btn.prop('disabled', false).text('Upgrade Now');
                    }
                });
            });
            
            // Wallet - Add Funds
            $('#mcs-add-funds-btn').on('click', function() {
                $('#mcs-add-funds-modal').addClass('active');
            });
            
            $('.mcs-quick-amt').on('click', function() {
                $('#mcs-fund-amount').val($(this).data('amount'));
            });
            
            $('#mcs-add-funds-form').on('submit', function(e) {
                e.preventDefault();
                var $btn = $(this).find('button[type="submit"]').prop('disabled', true).text('Processing...');
                
                $.post(mcsData.ajaxUrl, {
                    action: 'mcs_wallet_add_funds',
                    amount: $('#mcs-fund-amount').val(),
                    nonce: mcsData.nonce
                }, function(r) {
                    if (r.success) {
                        window.location.href = r.data.redirect;
                    } else {
                        alert('❌ ' + r.data.message);
                        $btn.prop('disabled', false).text('Proceed to Payment →');
                    }
                });
            });
            
            // Wallet - Withdraw
            $('#mcs-withdraw-btn').on('click', function() {
                $('#mcs-withdraw-modal').addClass('active');
            });
            
            $('#mcs-withdraw-form').on('submit', function(e) {
                e.preventDefault();
                var $form = $(this);
                var $btn = $form.find('button[type="submit"]').prop('disabled', true).text('Submitting...');
                
                $.post(mcsData.ajaxUrl, {
                    action: 'mcs_wallet_withdraw',
                    amount: $form.find('[name="amount"]').val(),
                    bank_name: $form.find('[name="bank_name"]').val(),
                    account_number: $form.find('[name="account_number"]').val(),
                    account_name: $form.find('[name="account_name"]').val(),
                    nonce: mcsData.nonce
                }, function(r) {
                    if (r.success) {
                        alert('✅ ' + r.data.message);
                        location.reload();
                    } else {
                        alert('❌ ' + r.data.message);
                        $btn.prop('disabled', false).text('Submit Request');
                    }
                });
            });
            
            // Family - Add Member
            $('#mcs-add-member-btn').on('click', function() {
                $('#mcs-member-modal-title').text('➕ Add Family Member');
                $('#mcs-member-form')[0].reset();
                $('#mcs-member-id').val(0);
                $('#mcs-member-modal').addClass('active');
            });
            
            // Family - Edit Member
            $('.mcs-edit-member').on('click', function() {
                var id = $(this).data('id');
                $('#mcs-member-modal-title').text('✏️ Edit Family Member');
                
                $.post(mcsData.ajaxUrl, {
                    action: 'mcs_get_family_member',
                    member_id: id,
                    nonce: mcsData.nonce
                }, function(r) {
                    if (r.success) {
                        var m = r.data.member;
                        $('#mcs-member-id').val(m.id);
                        $('#mcs-member-name').val(m.name);
                        $('#mcs-member-relationship').val(m.relationship);
                        $('#mcs-member-age').val(m.age);
                        $('#mcs-member-gender').val(m.gender);
                        $('#mcs-member-blood').val(m.blood_type);
                        $('#mcs-member-phone').val(m.phone);
                        $('#mcs-member-email').val(m.email);
                        $('#mcs-member-address').val(m.address);
                        $('#mcs-member-city').val(m.city);
                        $('#mcs-member-state').val(m.state);
                        $('#mcs-member-allergies').val(m.allergies);
                        $('#mcs-member-conditions').val(m.medical_conditions);
                        $('#mcs-member-medications').val(m.current_medications);
                        $('#mcs-member-modal').addClass('active');
                    } else {
                        alert('❌ ' + r.data.message);
                    }
                });
            });
            
            // Family - Delete Member
            $('.mcs-delete-member').on('click', function() {
                if (!confirm('Remove this family member?')) return;
                
                var id = $(this).data('id');
                $.post(mcsData.ajaxUrl, {
                    action: 'mcs_delete_family_member',
                    member_id: id,
                    nonce: mcsData.nonce
                }, function(r) {
                    if (r.success) {
                        location.reload();
                    } else {
                        alert('❌ ' + r.data.message);
                    }
                });
            });
            
            // Family - Submit Form
            $('#mcs-member-form').on('submit', function(e) {
                e.preventDefault();
                var $form = $(this);
                var memberId = $('#mcs-member-id').val();
                var action = memberId > 0 ? 'mcs_update_family_member' : 'mcs_add_family_member';
                
                var $btn = $form.find('button[type="submit"]').prop('disabled', true).text('Saving...');
                
                var data = {
                    action: action,
                    nonce: mcsData.nonce,
                    member_id: memberId,
                    name: $('#mcs-member-name').val(),
                    relationship: $('#mcs-member-relationship').val(),
                    age: $('#mcs-member-age').val(),
                    gender: $('#mcs-member-gender').val(),
                    blood_type: $('#mcs-member-blood').val(),
                    phone: $('#mcs-member-phone').val(),
                    email: $('#mcs-member-email').val(),
                    address: $('#mcs-member-address').val(),
                    city: $('#mcs-member-city').val(),
                    state: $('#mcs-member-state').val(),
                    allergies: $('#mcs-member-allergies').val(),
                    medical_conditions: $('#mcs-member-conditions').val(),
                    current_medications: $('#mcs-member-medications').val()
                };
                
                $.post(mcsData.ajaxUrl, data, function(r) {
                    if (r.success) {
                        alert('✅ ' + r.data.message);
                        location.reload();
                    } else {
                        alert('❌ ' + r.data.message);
                        $btn.prop('disabled', false).text('💾 Save Member');
                    }
                }).fail(function() {
                    alert('❌ Request failed. Please try again.');
                    $btn.prop('disabled', false).text('💾 Save Member');
                });
            });
        });
        </script>
        <?php
    }
}
