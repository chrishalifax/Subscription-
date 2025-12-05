<?php
/**
 * MCS Product Display - Frontend Subscription Widget v1.4.1
 * Fixed: Price clarity with supply explanation
 * Fixed: Responsive plan cards (no overlapping)
 * Shows ALL enabled plans with 2 Months selected first
 */
if (!defined('ABSPATH')) exit;

class MCS_Product_Display {
    private static $instance = null;
    private static $displayed = false;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        add_action('woocommerce_single_product_summary', array($this, 'display'), 15);
        add_filter('woocommerce_get_price_html', array($this, 'maybe_hide_price'), 100, 2);
        add_action('woocommerce_before_add_to_cart_button', array($this, 'hidden_fields'), 5);
        add_action('wp_head', array($this, 'inline_styles'));
    }
    
    public function maybe_hide_price($html, $product) {
        if (!is_product()) return $html;
        if (!$product || !MedeCify_Subscription_Model::is_subscription_enabled($product->get_id())) {
            return $html;
        }
        return '';
    }
    
    private function get_default_plan($plans) {
        if (isset($plans['2_months'])) return '2_months';
        $keys = array_keys($plans);
        return $keys[0] ?? '1_month';
    }
    
    private function reorder_plans($plans) {
        if (!isset($plans['2_months'])) return $plans;
        $two_months = array('2_months' => $plans['2_months']);
        unset($plans['2_months']);
        return array_merge($two_months, $plans);
    }
    
    public function display() {
        if (self::$displayed) return;
        
        global $product;
        if (!$product) $product = wc_get_product(get_the_ID());
        if (!$product) return;
        
        $id = $product->get_id();
        if (!MedeCify_Subscription_Model::is_subscription_enabled($id)) return;
        
        $plans = MedeCify_Subscription_Model::get_subscription_plans($id);
        if (empty($plans)) return;
        
        $plans = $this->reorder_plans($plans);
        $base = floatval($product->get_price());
        if ($base <= 0) return;
        
        $default = $this->get_default_plan($plans);
        $plan_data = array();
        
        foreach ($plans as $key => $plan) {
            $disc = MedeCify_Subscription_Model::get_plan_discount($key, $id);
            $qty = MedeCify_Subscription_Model::calculate_subscription_quantity($id, $key);
            $unit = $base * (1 - $disc / 100);
            $total = $unit * $qty;
            $orig = $base * $qty;
            $save = $orig - $total;
            $cb = MedeCify_Subscription_Model::get_plan_cashback($key);
            
            $plan_data[$key] = array(
                'key' => $key,
                'label' => $plan['label'],
                'short' => $plan['short_label'],
                'days' => $plan['days'],
                'discount' => $disc,
                'qty' => $qty,
                'unit_price' => $unit,
                'total' => $total,
                'original' => $orig,
                'savings' => $save,
                'cashback' => $cb,
                'renewal_date' => date_i18n('F j, Y', strtotime('+' . $plan['days'] . ' days')),
            );
        }
        
        $d = $plan_data[$default];
        $delivery = MedeCify_Subscription_Model::get_delivery_options();
        
        $allow_recurring = get_post_meta($id, '_mcs_allow_recurring', true);
        if ($allow_recurring === '') $allow_recurring = get_option('mcs_allow_recurring', 'yes');
        
        self::$displayed = true;
        ?>
        <div id="mcs-subscription-widget" class="mcs-subscription-widget" 
             data-product-id="<?php echo esc_attr($id); ?>" 
             data-base-price="<?php echo esc_attr($base); ?>" 
             data-plans='<?php echo esc_attr(wp_json_encode($plan_data)); ?>'
             data-default-plan="<?php echo esc_attr($default); ?>">
            
            <!-- Purchase Type Selection -->
            <div class="mcs-purchase-options">
                <!-- Buy Once Option -->
                <label class="mcs-purchase-option" data-type="onetime">
                    <input type="radio" name="mcs_purchase_type" value="onetime" checked>
                    <div class="mcs-option-content">
                        <div class="mcs-option-icon">🛒</div>
                        <div class="mcs-option-details">
                            <span class="mcs-option-title">Buy Once</span>
                            <span class="mcs-option-price mcs-onetime-price"><?php echo wc_price($base); ?></span>
                            <span class="mcs-option-subtitle">Single pack purchase</span>
                        </div>
                        <div class="mcs-option-radio"></div>
                    </div>
                </label>
                
                <!-- Subscribe & Save Option -->
                <label class="mcs-purchase-option mcs-subscribe-option" data-type="subscribe">
                    <input type="radio" name="mcs_purchase_type" value="subscribe">
                    <div class="mcs-option-content">
                        <div class="mcs-option-icon">🔁</div>
                        <div class="mcs-option-details">
                            <span class="mcs-option-title">Subscribe & Save</span>
                            <span class="mcs-option-price mcs-subscribe-price"><?php echo wc_price($d['total']); ?></span>
                            <!-- 🔥 FIX #1: Clear explanation of what they're paying for -->
                            <span class="mcs-option-subtitle mcs-supply-label">
                                For a <strong class="mcs-supply-duration"><?php echo esc_html(strtolower($d['label'])); ?></strong> supply
                                <?php if ($d['discount'] > 0): ?>
                                <span class="mcs-inline-savings">(Save <?php echo $d['discount']; ?>%)</span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="mcs-option-radio"></div>
                    </div>
                    <span class="mcs-best-value-badge">BEST VALUE</span>
                </label>
            </div>
            
            <!-- Plans Panel -->
            <div class="mcs-plans-panel" style="display:none;">
                <div class="mcs-plans-header">
                    <span class="mcs-plans-title">Choose Your Plan</span>
                </div>
                
                <!-- 🔥 FIX #2 & #3: Vertical Grid Layout - No Overlapping -->
                <div class="mcs-plans-grid">
                    <?php foreach ($plans as $key => $plan): $p = $plan_data[$key]; ?>
                    <label class="mcs-plan-card <?php echo $key === $default ? 'mcs-plan-selected' : ''; ?>" data-plan-key="<?php echo esc_attr($key); ?>">
                        <input type="radio" name="mcs_plan" value="<?php echo esc_attr($key); ?>" <?php checked($key, $default); ?>>
                        
                        <div class="mcs-plan-row">
                            <div class="mcs-plan-left">
                                <span class="mcs-plan-checkmark">✓</span>
                                <div class="mcs-plan-info">
                                    <span class="mcs-plan-name"><?php echo esc_html($plan['label']); ?></span>
                                    <span class="mcs-plan-packs"><?php echo $p['qty']; ?> pack<?php echo $p['qty'] > 1 ? 's' : ''; ?></span>
                                </div>
                            </div>
                            
                            <div class="mcs-plan-right">
                                <div class="mcs-plan-pricing">
                                    <span class="mcs-plan-total"><?php echo wc_price($p['total']); ?></span>
                                    <?php if ($p['original'] > $p['total']): ?>
                                    <span class="mcs-plan-was"><?php echo wc_price($p['original']); ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="mcs-plan-badges">
                                    <?php if ($p['discount'] > 0): ?>
                                    <span class="mcs-discount-tag"><?php echo $p['discount']; ?>% OFF</span>
                                    <?php endif; ?>
                                    
                                    <?php if ($key === '2_months'): ?>
                                    <span class="mcs-tag-default">DEFAULT</span>
                                    <?php elseif ($key === '3_months'): ?>
                                    <span class="mcs-tag-popular">POPULAR</span>
                                    <?php elseif ($key === '1_year'): ?>
                                    <span class="mcs-tag-best">BEST DEAL</span>
                                    <?php endif; ?>
                                    
                                    <?php if ($p['cashback'] > 0): ?>
                                    <span class="mcs-cashback-tag">+<?php echo $p['cashback']; ?>% Cashback</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
                
                <!-- Recurring Subscription Toggle -->
                <?php if ($allow_recurring === 'yes'): ?>
                <div class="mcs-recurring-section">
                    <label class="mcs-section-label">Subscription Type</label>
                    <div class="mcs-recurring-options">
                        <label class="mcs-recurring-option">
                            <input type="radio" name="mcs_recurring" value="onetime" checked>
                            <span class="mcs-recurring-box">
                                <span class="mcs-recurring-icon">📦</span>
                                <span class="mcs-recurring-text">
                                    <strong>One-Time Subscription</strong>
                                    <small>Buy once at subscription price</small>
                                </span>
                            </span>
                        </label>
                        <label class="mcs-recurring-option">
                            <input type="radio" name="mcs_recurring" value="recurring">
                            <span class="mcs-recurring-box">
                                <span class="mcs-recurring-icon">🔄</span>
                                <span class="mcs-recurring-text">
                                    <strong>Recurring (Auto-Renew)</strong>
                                    <small>Automatically renew when plan ends</small>
                                </span>
                            </span>
                        </label>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Delivery Schedule -->
                <?php if (!empty($delivery)): ?>
                <div class="mcs-delivery-section">
                    <label class="mcs-section-label">Delivery Schedule</label>
                    <select class="mcs-delivery-select" name="mcs_delivery_schedule_ui">
                        <?php foreach ($delivery as $dk => $dv): ?>
                        <option value="<?php echo esc_attr($dk); ?>"><?php echo esc_html($dv); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                
                <!-- Summary Box -->
                <div class="mcs-summary-box">
                    <div class="mcs-savings-highlight">
                        <span class="mcs-savings-icon">💰</span>
                        <div class="mcs-savings-content">
                            <span class="mcs-savings-text">You save</span>
                            <span class="mcs-savings-amount"><?php echo wc_price($d['savings']); ?></span>
                        </div>
                    </div>
                    
                    <div class="mcs-summary-details">
                        <div class="mcs-summary-row">
                            <span>📅 Renews On</span>
                            <strong class="mcs-renewal-date"><?php echo esc_html($d['renewal_date']); ?></strong>
                        </div>
                        <?php if ($d['cashback'] > 0): ?>
                        <div class="mcs-summary-row mcs-cashback-row">
                            <span>🎁 Wallet Cashback</span>
                            <strong class="mcs-cashback-percent"><?php echo $d['cashback']; ?>%</strong>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mcs-benefits">
                        <?php 
                        // Get customizable text from settings
                        $cancel_text = get_option('mcs_box_cancel_text', '❌ Cancel Anytime');
                        $skip_text = get_option('mcs_box_skip_text', '⏭️ Skip Delivery');
                        $pause_text = get_option('mcs_box_pause_text', '⏸️ Pause Anytime');
                        $delivery_text = get_option('mcs_box_delivery_text', '🚚 Free Delivery');
                        $extra_features = get_option('mcs_box_extra_features', '');
                        ?>
                        <span class="mcs-benefit">✅ <?php echo esc_html($cancel_text); ?></span>
                        <span class="mcs-benefit">✅ <?php echo esc_html($pause_text); ?> / <?php echo esc_html($skip_text); ?></span>
                        <span class="mcs-benefit">✅ <?php echo esc_html($delivery_text); ?></span>
                        <?php 
                        // Display extra features if configured
                        if (!empty($extra_features)) {
                            $features = array_filter(explode("\n", $extra_features));
                            foreach ($features as $feature) {
                                $feature = trim($feature);
                                if (!empty($feature)) {
                                    echo '<span class="mcs-benefit">✅ ' . esc_html($feature) . '</span>';
                                }
                            }
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
        jQuery(function($) {
            var $widget = $('#mcs-subscription-widget');
            if (!$widget.length) return;
            
            var plans = $widget.data('plans');
            var basePrice = parseFloat($widget.data('base-price'));
            
            // Toggle subscription panel
            $('input[name="mcs_purchase_type"]').on('change', function() {
                var isSubscribe = $(this).val() === 'subscribe';
                $('.mcs-plans-panel').toggle(isSubscribe);
                $('#mcs_subscription').val(isSubscribe ? 'yes' : 'no');
                
                console.log('MCS: Purchase type changed to', isSubscribe ? 'subscribe' : 'onetime');
                console.log('MCS: mcs_subscription set to', $('#mcs_subscription').val());
            });
            
            // Plan selection
            $('.mcs-plan-card').on('click', function() {
                var planKey = $(this).data('plan-key');
                var plan = plans[planKey];
                
                $('.mcs-plan-card').removeClass('mcs-plan-selected');
                $(this).addClass('mcs-plan-selected');
                $(this).find('input[type="radio"]').prop('checked', true);
                
                // Update hidden field
                $('#mcs_selected_plan').val(planKey);
                $('#mcs_plan').val(planKey);
                
                // Update display
                $('.mcs-subscribe-price').html(formatPrice(plan.total));
                $('.mcs-supply-duration').text(plan.label.toLowerCase());
                $('.mcs-inline-savings').text(plan.discount > 0 ? '(Save ' + plan.discount + '%)' : '');
                $('.mcs-savings-amount').html(formatPrice(plan.savings));
                $('.mcs-renewal-date').text(plan.renewal_date);
                
                console.log('MCS: Plan selected:', planKey);
            });
            
            // Recurring toggle
            $('input[name="mcs_recurring"]').on('change', function() {
                var isRecurring = $(this).val() === 'recurring';
                $('#mcs_is_recurring').val(isRecurring ? 'yes' : 'no');
            });
            
            // Delivery schedule
            $('select[name="mcs_delivery"]').on('change', function() {
                $('#mcs_delivery_schedule').val($(this).val());
            });
            
            // Format price helper
            function formatPrice(amount) {
                return '₦' + parseFloat(amount).toLocaleString('en-NG', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            }
            
            // Debug: Log form data before submit
            $('form.cart').on('submit', function() {
                console.log('MCS: Form submitting with:', {
                    mcs_subscription: $('#mcs_subscription').val(),
                    mcs_plan: $('#mcs_selected_plan').val(),
                    mcs_delivery: $('#mcs_delivery_schedule').val(),
                    mcs_recurring: $('#mcs_is_recurring').val()
                });
            });
        });
        </script>
        <?php
    }
    
    public function hidden_fields() {
        global $product;
        if (!$product) return;
        if (!MedeCify_Subscription_Model::is_subscription_enabled($product->get_id())) return;
        
        $plans = MedeCify_Subscription_Model::get_subscription_plans($product->get_id());
        $plans = $this->reorder_plans($plans);
        $default = $this->get_default_plan($plans);
        ?>
        <input type="hidden" name="mcs_subscription" id="mcs_subscription" value="no">
        <input type="hidden" name="mcs_plan" id="mcs_plan" value="<?php echo esc_attr($default); ?>">
        <input type="hidden" name="mcs_selected_plan" id="mcs_selected_plan" value="<?php echo esc_attr($default); ?>">
        <input type="hidden" name="mcs_delivery_schedule" id="mcs_delivery_schedule" value="bulk">
        <input type="hidden" name="mcs_is_recurring" id="mcs_is_recurring" value="no">
        <?php
    }
    
    public function inline_styles() {
        if (!is_product()) return;
        ?>
        <style>
        /* Hide WooCommerce default price */
        .woocommerce div.product p.price,
        .woocommerce div.product span.price,
        .woocommerce-Price-amount { }
        
        /* Main Widget */
        .mcs-subscription-widget {
            margin: 20px 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        /* ========================================
           PURCHASE OPTIONS (Buy Once / Subscribe)
           ======================================== */
        .mcs-purchase-options {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        
        .mcs-purchase-option {
            position: relative;
            cursor: pointer;
        }
        
        .mcs-purchase-option input { display: none; }
        
        .mcs-option-content {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 16px;
            background: #fff;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            transition: all 0.2s ease;
        }
        
        .mcs-purchase-option:hover .mcs-option-content {
            border-color: #b2dfdb;
        }
        
        .mcs-purchase-option input:checked + .mcs-option-content {
            border-color: #00796b;
            background: #f0fdf4;
            box-shadow: 0 2px 8px rgba(0,121,107,0.15);
        }
        
        .mcs-option-icon {
            font-size: 28px;
            flex-shrink: 0;
        }
        
        .mcs-option-details {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        
        .mcs-option-title {
            font-size: 14px;
            font-weight: 600;
            color: #333;
        }
        
        .mcs-option-price {
            font-size: 22px;
            font-weight: 700;
            color: #00796b;
        }
        
        /* 🔥 FIX #1: Supply explanation label */
        .mcs-option-subtitle {
            font-size: 12px;
            color: #666;
            margin-top: 2px;
        }
        
        .mcs-supply-label strong {
            color: #00796b;
        }
        
        .mcs-inline-savings {
            color: #2e7d32;
            font-weight: 600;
        }
        
        .mcs-option-radio {
            width: 22px;
            height: 22px;
            border: 2px solid #ccc;
            border-radius: 50%;
            flex-shrink: 0;
            position: relative;
            transition: all 0.2s;
        }
        
        .mcs-purchase-option input:checked + .mcs-option-content .mcs-option-radio {
            border-color: #00796b;
            background: #00796b;
        }
        
        .mcs-purchase-option input:checked + .mcs-option-content .mcs-option-radio::after {
            content: '✓';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            color: #fff;
            font-size: 12px;
            font-weight: bold;
        }
        
        .mcs-best-value-badge {
            position: absolute;
            top: -10px;
            right: 16px;
            background: linear-gradient(135deg, #00796b 0%, #26a69a 100%);
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 12px;
            letter-spacing: 0.5px;
        }
        
        /* ========================================
           PLANS PANEL
           ======================================== */
        .mcs-plans-panel {
            margin-top: 16px;
            padding: 18px;
            background: #f8faf9;
            border-radius: 12px;
            border: 1px solid #e0e0e0;
        }
        
        .mcs-plans-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
        }
        
        .mcs-plans-title {
            font-size: 15px;
            font-weight: 600;
            color: #333;
        }
        
        /* ========================================
           🔥 FIX #2 & #3: VERTICAL PLAN CARDS GRID
           Clean, responsive, no overlapping
           ======================================== */
        .mcs-plans-grid {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .mcs-plan-card {
            cursor: pointer;
            position: relative;
        }
        
        .mcs-plan-card input { display: none; }
        
        .mcs-plan-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px;
            background: #fff;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            transition: all 0.2s ease;
            gap: 12px;
        }
        
        .mcs-plan-card:hover .mcs-plan-row {
            border-color: #b2dfdb;
            background: #fafffe;
        }
        
        .mcs-plan-card.mcs-plan-selected .mcs-plan-row {
            border-color: #00796b;
            background: #f0fdf4;
            box-shadow: 0 2px 8px rgba(0,121,107,0.12);
        }
        
        /* Left side: Checkmark + Plan Info */
        .mcs-plan-left {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }
        
        .mcs-plan-checkmark {
            width: 24px;
            height: 24px;
            border: 2px solid #ccc;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            color: transparent;
            transition: all 0.2s;
            flex-shrink: 0;
        }
        
        .mcs-plan-card.mcs-plan-selected .mcs-plan-checkmark {
            background: #00796b;
            border-color: #00796b;
            color: #fff;
        }
        
        .mcs-plan-info {
            display: flex;
            flex-direction: column;
        }
        
        .mcs-plan-name {
            font-size: 14px;
            font-weight: 600;
            color: #333;
        }
        
        .mcs-plan-packs {
            font-size: 12px;
            color: #666;
        }
        
        /* Right side: Pricing + Badges */
        .mcs-plan-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }
        
        .mcs-plan-pricing {
            text-align: right;
        }
        
        .mcs-plan-total {
            font-size: 16px;
            font-weight: 700;
            color: #00796b;
            display: block;
        }
        
        .mcs-plan-was {
            font-size: 12px;
            color: #999;
            text-decoration: line-through;
        }
        
        .mcs-plan-badges {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }
        
        .mcs-discount-tag {
            background: linear-gradient(135deg, #ff6b6b, #ee5a5a);
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 10px;
        }
        
        .mcs-tag-default {
            background: linear-gradient(135deg, #2196f3, #42a5f5);
            color: #fff;
            font-size: 9px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 10px;
        }
        
        .mcs-tag-popular {
            background: linear-gradient(135deg, #ffc107, #ffca28);
            color: #333;
            font-size: 9px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 10px;
        }
        
        .mcs-tag-best {
            background: linear-gradient(135deg, #00796b, #26a69a);
            color: #fff;
            font-size: 9px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 10px;
        }
        
        .mcs-cashback-tag {
            background: linear-gradient(135deg, #ff9800, #ffb74d);
            color: #fff;
            font-size: 9px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 10px;
        }
        
        /* ========================================
           RECURRING SECTION
           ======================================== */
        .mcs-recurring-section {
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #e0e0e0;
        }
        
        .mcs-section-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        
        .mcs-recurring-options {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .mcs-recurring-option { cursor: pointer; }
        .mcs-recurring-option input { display: none; }
        
        .mcs-recurring-box {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            background: #fff;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            transition: all 0.2s;
        }
        
        .mcs-recurring-option:hover .mcs-recurring-box {
            border-color: #b2dfdb;
        }
        
        .mcs-recurring-option input:checked + .mcs-recurring-box {
            border-color: #00796b;
            background: #f0fdf4;
        }
        
        .mcs-recurring-icon { font-size: 22px; flex-shrink: 0; }
        
        .mcs-recurring-text {
            display: flex;
            flex-direction: column;
        }
        
        .mcs-recurring-text strong { font-size: 13px; color: #333; }
        .mcs-recurring-text small { font-size: 11px; color: #666; }
        
        /* ========================================
           DELIVERY SECTION
           ======================================== */
        .mcs-delivery-section {
            margin-top: 16px;
        }
        
        .mcs-delivery-select {
            width: 100%;
            padding: 12px 14px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            background: #fff;
            cursor: pointer;
        }
        
        .mcs-delivery-select:focus {
            outline: none;
            border-color: #00796b;
        }
        
        /* ========================================
           SUMMARY BOX
           ======================================== */
        .mcs-summary-box {
            background: #fff;
            border-radius: 10px;
            padding: 14px;
            margin-top: 16px;
            border: 1px solid #e0e0e0;
        }
        
        .mcs-savings-highlight {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px;
            background: linear-gradient(135deg, #c8e6c9 0%, #dcedc8 100%);
            border-radius: 8px;
            margin-bottom: 12px;
        }
        
        .mcs-savings-icon { font-size: 24px; }
        
        .mcs-savings-content {
            display: flex;
            flex-direction: column;
        }
        
        .mcs-savings-text { font-size: 12px; color: #2e7d32; }
        .mcs-savings-amount { font-size: 18px; font-weight: 700; color: #1b5e20; }
        
        .mcs-summary-details {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .mcs-summary-row {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            color: #555;
        }
        
        .mcs-summary-row strong { color: #333; }
        .mcs-cashback-row strong { color: #ff9800; }
        
        .mcs-benefits {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid #e0e0e0;
        }
        
        .mcs-benefit {
            font-size: 11px;
            color: #666;
        }
        
        /* ========================================
           RESPONSIVE - MOBILE
           ======================================== */
        @media (max-width: 600px) {
            .mcs-option-content {
                padding: 14px 12px;
                gap: 10px;
            }
            
            .mcs-option-icon { font-size: 24px; }
            .mcs-option-price { font-size: 18px; }
            .mcs-option-title { font-size: 13px; }
            .mcs-option-subtitle { font-size: 11px; }
            
            .mcs-plans-panel { padding: 14px; }
            
            .mcs-plan-row {
                padding: 12px;
                flex-wrap: wrap;
            }
            
            .mcs-plan-left { flex: 1; min-width: 0; }
            
            .mcs-plan-right {
                flex: 0 0 auto;
                flex-direction: column;
                align-items: flex-end;
                gap: 6px;
            }
            
            .mcs-plan-name { font-size: 13px; }
            .mcs-plan-total { font-size: 15px; }
            
            .mcs-plan-badges {
                justify-content: flex-end;
            }
        }
        
        @media (max-width: 400px) {
            .mcs-option-content {
                padding: 12px 10px;
            }
            
            .mcs-plan-row {
                padding: 10px;
            }
            
            .mcs-plan-checkmark {
                width: 20px;
                height: 20px;
                font-size: 10px;
            }
            
            .mcs-plan-badges {
                gap: 4px;
            }
            
            .mcs-discount-tag,
            .mcs-tag-default,
            .mcs-tag-popular,
            .mcs-tag-best,
            .mcs-cashback-tag {
                font-size: 8px;
                padding: 2px 6px;
            }
        }
        </style>
        <?php
    }
}
