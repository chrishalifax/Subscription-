<?php
/**
 * MedeCify Wallet Email Notifications
 * Sends emails for all wallet activities
 * 
 * @version 1.0.0
 */
if (!defined('ABSPATH')) exit;

class MCS_Wallet_Emails {
    private static $instance = null;
    
    public static function instance() { 
        if (is_null(self::$instance)) self::$instance = new self(); 
        return self::$instance; 
    }
    
    private function __construct() {
        // Hook into wallet actions
        add_action('mcs_wallet_funded', array($this, 'send_funding_email'), 10, 3);
        add_action('mcs_wallet_order_payment', array($this, 'send_payment_email'), 10, 4);
        add_action('mcs_wallet_cashback_added', array($this, 'send_cashback_email'), 10, 3);
        add_action('mcs_wallet_bonus_added', array($this, 'send_bonus_email'), 10, 3);
        add_action('mcs_wallet_admin_credit', array($this, 'send_admin_credit_email'), 10, 4);
        add_action('mcs_wallet_admin_debit', array($this, 'send_admin_debit_email'), 10, 4);
        add_action('mcs_wallet_withdrawal_requested', array($this, 'send_withdrawal_request_email'), 10, 2);
        add_action('mcs_wallet_withdrawal_approved', array($this, 'send_withdrawal_approved_email'), 10, 2);
        add_action('mcs_wallet_withdrawal_rejected', array($this, 'send_withdrawal_rejected_email'), 10, 3);
    }
    
    /**
     * Check if email type is enabled
     */
    private function is_email_enabled($type, $recipient = 'user') {
        $option = 'mcs_wallet_email_' . $type . '_' . $recipient;
        return get_option($option, 'yes') === 'yes';
    }
    
    /**
     * Get email header HTML
     */
    private function get_email_header($title) {
        $logo = get_option('mcs_wallet_email_logo', '');
        $brand_color = '#00796b';
        
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">';
        $html .= '<div style="background: linear-gradient(135deg, ' . $brand_color . ', #26a69a); color: #fff; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">';
        if ($logo) {
            $html .= '<img src="' . esc_url($logo) . '" alt="MedeCify" style="max-height: 50px; margin-bottom: 15px;">';
        }
        $html .= '<h1 style="margin: 0; font-size: 24px;">💰 ' . esc_html($title) . '</h1>';
        $html .= '</div>';
        $html .= '<div style="background: #fff; padding: 30px; border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 10px 10px;">';
        
        return $html;
    }
    
    /**
     * Get email footer HTML
     */
    private function get_email_footer() {
        $site_name = get_bloginfo('name');
        $site_url = home_url();
        
        $html = '</div>';
        $html .= '<div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">';
        $html .= '<p>This is an automated message from your MedeCify Wallet.</p>';
        $html .= '<p><a href="' . esc_url(wc_get_endpoint_url('mcs-wallet', '', wc_get_page_permalink('myaccount'))) . '" style="color: #00796b;">View Your Wallet</a></p>';
        $html .= '<p>&copy; ' . date('Y') . ' ' . esc_html($site_name) . '</p>';
        $html .= '</div></body></html>';
        
        return $html;
    }
    
    /**
     * Format price without HTML
     */
    private function format_price($amount) {
        return html_entity_decode(strip_tags(wc_price($amount)));
    }
    
    /**
     * Send wallet funding email
     */
    public function send_funding_email($user_id, $amount, $new_balance) {
        if (!$this->is_email_enabled('funding', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '💰 Wallet Funded Successfully - ' . $this->format_price($amount);
        
        $html = $this->get_email_header('Wallet Funded');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Your MedeCify wallet has been funded successfully!</p>';
        
        $html .= '<div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Amount Added:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #4caf50; font-size: 18px;">+' . $this->format_price($amount) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">New Balance:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; font-size: 18px;">' . $this->format_price($new_balance) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Date & Time:</td><td style="padding: 8px 0; text-align: right;">' . date_i18n('F j, Y \a\t g:i a') . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $html .= '<p>You can use your wallet balance to pay for orders on MedeCify.</p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
        
        // Send admin notification
        if ($this->is_email_enabled('funding', 'admin')) {
            $admin_subject = 'Wallet Funding: ' . $user->display_name . ' added ' . $this->format_price($amount);
            $admin_html = $this->get_email_header('Wallet Funding Notification');
            $admin_html .= '<p>A customer has funded their wallet.</p>';
            $admin_html .= '<p><strong>Customer:</strong> ' . esc_html($user->display_name) . ' (' . esc_html($user->user_email) . ')</p>';
            $admin_html .= '<p><strong>Amount:</strong> ' . $this->format_price($amount) . '</p>';
            $admin_html .= '<p><strong>New Balance:</strong> ' . $this->format_price($new_balance) . '</p>';
            $admin_html .= $this->get_email_footer();
            $this->send_email(get_option('admin_email'), $admin_subject, $admin_html);
        }
    }
    
    /**
     * Send order payment email
     */
    public function send_payment_email($user_id, $amount, $order_id, $new_balance) {
        if (!$this->is_email_enabled('payment', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '💳 Wallet Payment for Order #' . $order_id;
        
        $html = $this->get_email_header('Wallet Payment');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Your wallet was used for a payment.</p>';
        
        $html .= '<div style="background: #fff3e0; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Order Number:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">#' . $order_id . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Amount Used:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #f44336; font-size: 18px;">-' . $this->format_price($amount) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Remaining Balance:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; font-size: 18px;">' . $this->format_price($new_balance) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Date & Time:</td><td style="padding: 8px 0; text-align: right;">' . date_i18n('F j, Y \a\t g:i a') . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $html .= '<p><a href="' . esc_url(wc_get_endpoint_url('view-order', $order_id, wc_get_page_permalink('myaccount'))) . '" style="display: inline-block; background: #00796b; color: #fff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">View Order</a></p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send cashback email
     */
    public function send_cashback_email($user_id, $amount, $new_balance) {
        if (!$this->is_email_enabled('cashback', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '🎉 Cashback Earned! +' . $this->format_price($amount);
        
        $html = $this->get_email_header('Cashback Earned!');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Congratulations! You\'ve earned cashback on your subscription!</p>';
        
        $html .= '<div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 20px 0; text-align: center;">';
        $html .= '<div style="font-size: 48px; margin-bottom: 10px;">🎁</div>';
        $html .= '<div style="font-size: 28px; font-weight: bold; color: #4caf50;">+' . $this->format_price($amount) . '</div>';
        $html .= '<div style="color: #666; margin-top: 10px;">Added to your wallet</div>';
        $html .= '</div>';
        
        $html .= '<p><strong>New Wallet Balance:</strong> ' . $this->format_price($new_balance) . '</p>';
        $html .= '<p>Thank you for subscribing with MedeCify!</p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send bonus email
     */
    public function send_bonus_email($user_id, $amount, $new_balance) {
        if (!$this->is_email_enabled('bonus', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '🎁 Bonus Credit Added! +' . $this->format_price($amount);
        
        $html = $this->get_email_header('Bonus Credit Added!');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Great news! A bonus has been added to your wallet!</p>';
        
        $html .= '<div style="background: linear-gradient(135deg, #fff8e1, #ffecb3); padding: 20px; border-radius: 8px; margin: 20px 0; text-align: center; border: 1px solid #ffc107;">';
        $html .= '<div style="font-size: 48px; margin-bottom: 10px;">🎁</div>';
        $html .= '<div style="font-size: 28px; font-weight: bold; color: #f57c00;">+' . $this->format_price($amount) . '</div>';
        $html .= '<div style="color: #666; margin-top: 10px;">Bonus Credit</div>';
        $html .= '</div>';
        
        $html .= '<p><strong>New Wallet Balance:</strong> ' . $this->format_price($new_balance) . '</p>';
        $html .= '<p>Use your bonus to pay for your next order!</p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send admin credit email
     */
    public function send_admin_credit_email($user_id, $amount, $note, $new_balance) {
        if (!$this->is_email_enabled('admin_adjustment', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '💰 Wallet Credit from MedeCify - ' . $this->format_price($amount);
        
        $html = $this->get_email_header('Wallet Credited');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Your MedeCify wallet has been credited by our team.</p>';
        
        $html .= '<div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Amount Credited:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #4caf50; font-size: 18px;">+' . $this->format_price($amount) . '</td></tr>';
        if ($note) {
            $html .= '<tr><td style="padding: 8px 0; color: #666;">Reason:</td><td style="padding: 8px 0; text-align: right;">' . esc_html($note) . '</td></tr>';
        }
        $html .= '<tr><td style="padding: 8px 0; color: #666;">New Balance:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; font-size: 18px;">' . $this->format_price($new_balance) . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send admin debit email
     */
    public function send_admin_debit_email($user_id, $amount, $note, $new_balance) {
        if (!$this->is_email_enabled('admin_adjustment', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '💰 Wallet Adjustment from MedeCify - ' . $this->format_price($amount);
        
        $html = $this->get_email_header('Wallet Adjusted');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Your MedeCify wallet has been adjusted by our team.</p>';
        
        $html .= '<div style="background: #fff3e0; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Amount Debited:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; color: #f44336; font-size: 18px;">-' . $this->format_price($amount) . '</td></tr>';
        if ($note) {
            $html .= '<tr><td style="padding: 8px 0; color: #666;">Reason:</td><td style="padding: 8px 0; text-align: right;">' . esc_html($note) . '</td></tr>';
        }
        $html .= '<tr><td style="padding: 8px 0; color: #666;">New Balance:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; font-size: 18px;">' . $this->format_price($new_balance) . '</td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $html .= '<p>If you have any questions, please contact our support team.</p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send withdrawal request email
     */
    public function send_withdrawal_request_email($user_id, $withdrawal) {
        if (!$this->is_email_enabled('withdrawal', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '🏦 Withdrawal Request Submitted - ' . $this->format_price($withdrawal->amount);
        
        $html = $this->get_email_header('Withdrawal Request');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Your withdrawal request has been submitted and is pending review.</p>';
        
        $html .= '<div style="background: #e3f2fd; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<table style="width: 100%; border-collapse: collapse;">';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Request ID:</td><td style="padding: 8px 0; text-align: right; font-weight: bold;">#' . $withdrawal->id . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Amount:</td><td style="padding: 8px 0; text-align: right; font-weight: bold; font-size: 18px;">' . $this->format_price($withdrawal->amount) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Bank:</td><td style="padding: 8px 0; text-align: right;">' . esc_html($withdrawal->bank_name) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Account:</td><td style="padding: 8px 0; text-align: right;">' . esc_html($withdrawal->account_number) . '</td></tr>';
        $html .= '<tr><td style="padding: 8px 0; color: #666;">Status:</td><td style="padding: 8px 0; text-align: right;"><span style="background: #ff9800; color: #fff; padding: 4px 10px; border-radius: 12px; font-size: 12px;">Pending</span></td></tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $html .= '<p>We will process your request within 24-48 hours. You will receive an email once it\'s approved.</p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
        
        // Send admin notification
        if ($this->is_email_enabled('withdrawal', 'admin')) {
            $admin_subject = 'New Withdrawal Request: ' . $this->format_price($withdrawal->amount) . ' from ' . $user->display_name;
            $admin_html = $this->get_email_header('New Withdrawal Request');
            $admin_html .= '<p>A customer has submitted a withdrawal request.</p>';
            $admin_html .= '<p><strong>Customer:</strong> ' . esc_html($user->display_name) . ' (' . esc_html($user->user_email) . ')</p>';
            $admin_html .= '<p><strong>Amount:</strong> ' . $this->format_price($withdrawal->amount) . '</p>';
            $admin_html .= '<p><strong>Bank:</strong> ' . esc_html($withdrawal->bank_name) . '</p>';
            $admin_html .= '<p><strong>Account:</strong> ' . esc_html($withdrawal->account_number) . ' (' . esc_html($withdrawal->account_name) . ')</p>';
            $admin_html .= '<p><a href="' . esc_url(admin_url('admin.php?page=mcs-wallet&tab=withdrawals')) . '" style="display: inline-block; background: #00796b; color: #fff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">Review Request</a></p>';
            $admin_html .= $this->get_email_footer();
            $this->send_email(get_option('admin_email'), $admin_subject, $admin_html);
        }
    }
    
    /**
     * Send withdrawal approved email
     */
    public function send_withdrawal_approved_email($user_id, $withdrawal) {
        if (!$this->is_email_enabled('withdrawal', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '✅ Withdrawal Approved - ' . $this->format_price($withdrawal->amount);
        
        $html = $this->get_email_header('Withdrawal Approved');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Great news! Your withdrawal request has been approved.</p>';
        
        $html .= '<div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 20px 0; text-align: center;">';
        $html .= '<div style="font-size: 48px; margin-bottom: 10px;">✅</div>';
        $html .= '<div style="font-size: 24px; font-weight: bold; color: #4caf50;">' . $this->format_price($withdrawal->amount) . '</div>';
        $html .= '<div style="color: #666; margin-top: 10px;">Will be sent to ' . esc_html($withdrawal->bank_name) . '</div>';
        $html .= '</div>';
        
        $html .= '<p>The funds will be transferred to your bank account within 24-48 hours.</p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send withdrawal rejected email
     */
    public function send_withdrawal_rejected_email($user_id, $withdrawal, $reason) {
        if (!$this->is_email_enabled('withdrawal', 'user')) return;
        
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $subject = '❌ Withdrawal Request Declined - ' . $this->format_price($withdrawal->amount);
        
        $html = $this->get_email_header('Withdrawal Declined');
        $html .= '<p>Hi ' . esc_html($user->display_name) . ',</p>';
        $html .= '<p>Unfortunately, your withdrawal request has been declined.</p>';
        
        $html .= '<div style="background: #ffebee; padding: 20px; border-radius: 8px; margin: 20px 0;">';
        $html .= '<p><strong>Amount:</strong> ' . $this->format_price($withdrawal->amount) . '</p>';
        if ($reason) {
            $html .= '<p><strong>Reason:</strong> ' . esc_html($reason) . '</p>';
        }
        $html .= '<p style="color: #4caf50;"><strong>✅ Funds have been returned to your wallet.</strong></p>';
        $html .= '</div>';
        
        $html .= '<p>If you have any questions, please contact our support team.</p>';
        $html .= $this->get_email_footer();
        
        $this->send_email($user->user_email, $subject, $html);
    }
    
    /**
     * Send email
     */
    private function send_email($to, $subject, $html) {
        $headers = array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo('name') . ' <' . get_option('admin_email') . '>',
        );
        
        wp_mail($to, $subject, $html, $headers);
    }
    
    /**
     * Static helper: Send credit notification
     */
    public static function send_credit_notification($user_id, $amount, $note = '') {
        $instance = self::instance();
        $new_balance = MCS_Wallet::get_balance($user_id);
        $instance->send_admin_credit_email($user_id, $amount, $note, $new_balance);
    }
    
    /**
     * Static helper: Send debit notification
     */
    public static function send_debit_notification($user_id, $amount, $note = '') {
        $instance = self::instance();
        $new_balance = MCS_Wallet::get_balance($user_id);
        $instance->send_admin_debit_email($user_id, $amount, $note, $new_balance);
    }
    
    /**
     * Static helper: Send withdrawal approved notification
     */
    public static function send_withdrawal_approved($user_id, $amount) {
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $instance = self::instance();
        
        // Create a fake withdrawal object
        $withdrawal = (object) array(
            'amount' => $amount,
            'bank_name' => 'Bank Account',
        );
        
        $instance->send_withdrawal_approved_email($user_id, $withdrawal);
    }
    
    /**
     * Static helper: Send withdrawal rejected notification
     */
    public static function send_withdrawal_rejected($user_id, $amount, $reason = '') {
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $instance = self::instance();
        
        // Create a fake withdrawal object
        $withdrawal = (object) array(
            'amount' => $amount,
        );
        
        $instance->send_withdrawal_rejected_email($user_id, $withdrawal, $reason);
    }
}

// Initialize
MCS_Wallet_Emails::instance();
