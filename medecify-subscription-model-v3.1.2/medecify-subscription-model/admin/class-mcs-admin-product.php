<?php
/**
 * MCS Admin Product - Product-level subscription settings
 * Includes recurring subscription toggle per product
 */
if (!defined('ABSPATH')) exit;

class MCS_Admin_Product {
    private static $instance = null;
    
    public static function instance() {
        if (is_null(self::$instance)) self::$instance = new self();
        return self::$instance;
    }
    
    private function __construct() {
        add_filter('woocommerce_product_data_tabs', array($this, 'add_tab'));
        add_action('woocommerce_product_data_panels', array($this, 'add_panel'));
        add_action('woocommerce_process_product_meta', array($this, 'save_settings'));
    }
    
    public function add_tab($tabs) {
        $tabs['mcs_subscription'] = array(
            'label' => __('🔁 Subscribe & Save', 'medecify-subscription'),
            'target' => 'mcs_subscription_data',
            'class' => array('show_if_simple', 'show_if_variable'),
            'priority' => 70,
        );
        return $tabs;
    }
    
    public function add_panel() {
        global $post;
        $id = $post->ID;
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        ?>
        <div id="mcs_subscription_data" class="panel woocommerce_options_panel">
            <div class="options_group">
                <h4 style="padding-left:12px;">📦 Subscription Settings</h4>
                
                <?php
                woocommerce_wp_checkbox(array(
                    'id' => '_mcs_enable_subscription',
                    'label' => __('Enable Subscription', 'medecify-subscription'),
                    'description' => __('Allow this product to be purchased as a subscription', 'medecify-subscription'),
                    'value' => get_post_meta($id, '_mcs_enable_subscription', true),
                ));
                ?>
            </div>
            
            <div class="options_group">
                <h4 style="padding-left:12px;">📏 Product Duration Settings</h4>
                
                <?php
                woocommerce_wp_text_input(array(
                    'id' => '_mcs_duration_per_pack',
                    'label' => __('Duration per Pack (days)', 'medecify-subscription'),
                    'type' => 'number',
                    'value' => get_post_meta($id, '_mcs_duration_per_pack', true) ?: 30,
                    'custom_attributes' => array('min' => 1, 'step' => 1),
                    'description' => __('How many days does one pack last?', 'medecify-subscription'),
                ));
                
                woocommerce_wp_text_input(array(
                    'id' => '_mcs_units_per_pack',
                    'label' => __('Units per Pack', 'medecify-subscription'),
                    'type' => 'number',
                    'value' => get_post_meta($id, '_mcs_units_per_pack', true) ?: 30,
                    'custom_attributes' => array('min' => 1),
                    'description' => __('Number of tablets/capsules/units per pack', 'medecify-subscription'),
                ));
                
                woocommerce_wp_text_input(array(
                    'id' => '_mcs_dosage_per_day',
                    'label' => __('Dosage per Day', 'medecify-subscription'),
                    'type' => 'number',
                    'value' => get_post_meta($id, '_mcs_dosage_per_day', true) ?: 1,
                    'custom_attributes' => array('min' => 0.5, 'step' => 0.5),
                    'description' => __('Recommended daily dosage', 'medecify-subscription'),
                ));
                ?>
            </div>
            
            <div class="options_group">
                <h4 style="padding-left:12px;">🔄 Subscription Type</h4>
                
                <?php
                woocommerce_wp_select(array(
                    'id' => '_mcs_allow_recurring',
                    'label' => __('Recurring Subscription', 'medecify-subscription'),
                    'options' => array(
                        '' => __('Use Global Setting', 'medecify-subscription'),
                        'yes' => __('Allow Recurring (Auto-Renew)', 'medecify-subscription'),
                        'no' => __('One-Time Subscription Only', 'medecify-subscription'),
                    ),
                    'value' => get_post_meta($id, '_mcs_allow_recurring', true),
                    'description' => __('Override global setting for this product', 'medecify-subscription'),
                ));
                ?>
            </div>
            
            <div class="options_group">
                <h4 style="padding-left:12px;">💰 Custom Discounts (Optional)</h4>
                
                <?php
                woocommerce_wp_checkbox(array(
                    'id' => '_mcs_use_custom_settings',
                    'label' => __('Use Custom Discounts', 'medecify-subscription'),
                    'description' => __('Override global discount percentages for this product', 'medecify-subscription'),
                    'value' => get_post_meta($id, '_mcs_use_custom_settings', true),
                ));
                ?>
                
                <div class="mcs-custom-discounts" style="padding-left: 12px; margin-top: 10px;">
                    <p class="description">Set custom discount percentages for each plan:</p>
                    <?php foreach ($plans as $key => $plan): 
                        $custom_val = get_post_meta($id, '_mcs_discount_' . $key, true);
                    ?>
                    <p class="form-field">
                        <label><?php echo esc_html($plan['label']); ?>:</label>
                        <input type="number" name="_mcs_discount_<?php echo esc_attr($key); ?>" 
                               value="<?php echo esc_attr($custom_val !== '' ? $custom_val : get_option('mcs_discount_' . $key, 0)); ?>" 
                               min="0" max="100" step="0.5" style="width:70px;"> %
                    </p>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="options_group">
                <h4 style="padding-left:12px;">📋 Plan Availability (Optional)</h4>
                <p style="padding-left:12px;" class="description">Leave all unchecked to use global settings, or select specific plans for this product.</p>
                
                <?php foreach ($plans as $key => $plan): ?>
                <p class="form-field" style="padding-left:12px;">
                    <label>
                        <input type="checkbox" name="_mcs_product_plan_<?php echo esc_attr($key); ?>" value="yes" 
                               <?php checked(get_post_meta($id, '_mcs_product_plan_' . $key, true), 'yes'); ?>>
                        <?php echo esc_html($plan['label']); ?>
                    </label>
                </p>
                <?php endforeach; ?>
            </div>
        </div>
        
        <script>
        jQuery(function($) {
            function toggleCustomDiscounts() {
                if ($('#_mcs_use_custom_settings').is(':checked')) {
                    $('.mcs-custom-discounts').show();
                } else {
                    $('.mcs-custom-discounts').hide();
                }
            }
            toggleCustomDiscounts();
            $('#_mcs_use_custom_settings').on('change', toggleCustomDiscounts);
        });
        </script>
        <?php
    }
    
    public function save_settings($id) {
        // Basic settings
        update_post_meta($id, '_mcs_enable_subscription', isset($_POST['_mcs_enable_subscription']) ? 'yes' : 'no');
        
        // Duration settings
        if (isset($_POST['_mcs_duration_per_pack'])) {
            update_post_meta($id, '_mcs_duration_per_pack', absint($_POST['_mcs_duration_per_pack']));
        }
        if (isset($_POST['_mcs_units_per_pack'])) {
            update_post_meta($id, '_mcs_units_per_pack', absint($_POST['_mcs_units_per_pack']));
        }
        if (isset($_POST['_mcs_dosage_per_day'])) {
            update_post_meta($id, '_mcs_dosage_per_day', floatval($_POST['_mcs_dosage_per_day']));
        }
        
        // Recurring setting
        if (isset($_POST['_mcs_allow_recurring'])) {
            update_post_meta($id, '_mcs_allow_recurring', sanitize_text_field($_POST['_mcs_allow_recurring']));
        }
        
        // Custom discounts
        update_post_meta($id, '_mcs_use_custom_settings', isset($_POST['_mcs_use_custom_settings']) ? 'yes' : 'no');
        
        $plans = MedeCify_Subscription_Model::get_all_subscription_plans();
        foreach ($plans as $key => $plan) {
            if (isset($_POST['_mcs_discount_' . $key])) {
                update_post_meta($id, '_mcs_discount_' . $key, floatval($_POST['_mcs_discount_' . $key]));
            }
            // Product-specific plan availability
            update_post_meta($id, '_mcs_product_plan_' . $key, isset($_POST['_mcs_product_plan_' . $key]) ? 'yes' : '');
        }
    }
}
