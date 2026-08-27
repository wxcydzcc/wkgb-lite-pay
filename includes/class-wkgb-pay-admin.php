<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WKGB_Pay_Admin {
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('add_meta_boxes', array(__CLASS__, 'meta_boxes'));
        add_action('save_post', array(__CLASS__, 'save_post_meta'));
        add_action('edit_user_profile', array(__CLASS__, 'user_profile'));
        add_action('edit_user_profile_update', array(__CLASS__, 'save_user_profile'));
        add_action('wp_dashboard_setup', array(__CLASS__, 'clean_dashboard'));
    }

    public static function clean_dashboard() {
        remove_meta_box('dashboard_primary', 'dashboard', 'side');
    }

    public static function menu() {
        add_menu_page(__('WKGB 会员下载', 'wkgb-lite-pay'), __('会员下载', 'wkgb-lite-pay'), 'manage_options', 'wkgb-pay', array(__CLASS__, 'settings_page'), 'dashicons-download', 58);
        add_submenu_page('wkgb-pay', __('支付设置', 'wkgb-lite-pay'), __('支付设置', 'wkgb-lite-pay'), 'manage_options', 'wkgb-pay', array(__CLASS__, 'settings_page'));
        add_submenu_page('wkgb-pay', __('订单记录', 'wkgb-lite-pay'), __('订单记录', 'wkgb-lite-pay'), 'manage_options', 'wkgb-pay-orders', array(__CLASS__, 'orders_page'));
    }

    public static function register_settings() {
        register_setting('wkgb_pay_group', 'wkgb_pay_settings', array('sanitize_callback'=>array(__CLASS__, 'sanitize_settings')));
    }

    public static function sanitize_settings($input) {
        $old = WKGB_Pay_DB::settings();
        $out = $old;
        $url = isset($input['epay_url']) ? esc_url_raw(trim($input['epay_url'])) : '';
        if ($url && 0 === strpos($url, 'https://')) {
            $out['epay_url'] = trailingslashit($url);
        }
        $out['epay_pid'] = sanitize_text_field($input['epay_pid'] ?? '');
        if (!empty($input['epay_key'])) {
            $out['epay_key'] = trim((string) $input['epay_key']);
        }
        foreach (array('points_per_yuan','min_recharge','month_price','year_price','lifetime_price') as $key) {
            $out[$key] = (string) max(0, round((float) ($input[$key] ?? $old[$key]), 2));
        }
        $out['account_page_id'] = absint($old['account_page_id']);
        return $out;
    }

    public static function settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $s = WKGB_Pay_DB::settings();
        ?>
        <div class="wrap"><h1><?php echo esc_html__('WKGB 轻量会员下载', 'wkgb-lite-pay'); ?></h1>
        <form method="post" action="options.php"><?php settings_fields('wkgb_pay_group'); ?>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><?php echo esc_html__('易支付接口地址', 'wkgb-lite-pay'); ?></th><td><input class="regular-text" type="url" required name="wkgb_pay_settings[epay_url]" value="<?php echo esc_attr($s['epay_url']); ?>"><p class="description"><?php echo esc_html__('必须使用 HTTPS，填写到易支付网站根目录。', 'wkgb-lite-pay'); ?></p></td></tr>
            <tr><th scope="row"><?php echo esc_html__('商户 ID', 'wkgb-lite-pay'); ?></th><td><input class="regular-text" type="text" required name="wkgb_pay_settings[epay_pid]" value="<?php echo esc_attr($s['epay_pid']); ?>"></td></tr>
            <tr><th scope="row"><?php echo esc_html__('商户密钥', 'wkgb-lite-pay'); ?></th><td><input class="regular-text" type="password" name="wkgb_pay_settings[epay_key]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr__('留空则保持现有密钥', 'wkgb-lite-pay'); ?>"><p class="description"><?php echo esc_html__('密钥不会在页面中回显。', 'wkgb-lite-pay'); ?></p></td></tr>
            <tr><th scope="row"><?php echo esc_html__('积分兑换比例', 'wkgb-lite-pay'); ?></th><td><input type="number" min="0.01" step="0.01" name="wkgb_pay_settings[points_per_yuan]" value="<?php echo esc_attr($s['points_per_yuan']); ?>"> <?php echo esc_html__('积分 / 元', 'wkgb-lite-pay'); ?></td></tr>
            <tr><th scope="row"><?php echo esc_html__('最低充值', 'wkgb-lite-pay'); ?></th><td><input type="number" min="0.01" step="0.01" name="wkgb_pay_settings[min_recharge]" value="<?php echo esc_attr($s['min_recharge']); ?>"> <?php echo esc_html__('元', 'wkgb-lite-pay'); ?></td></tr>
            <tr><th scope="row"><?php echo esc_html__('月度会员', 'wkgb-lite-pay'); ?></th><td><input type="number" min="0" step="0.01" name="wkgb_pay_settings[month_price]" value="<?php echo esc_attr($s['month_price']); ?>"> <?php echo esc_html__('积分', 'wkgb-lite-pay'); ?></td></tr>
            <tr><th scope="row"><?php echo esc_html__('年度会员', 'wkgb-lite-pay'); ?></th><td><input type="number" min="0" step="0.01" name="wkgb_pay_settings[year_price]" value="<?php echo esc_attr($s['year_price']); ?>"> <?php echo esc_html__('积分', 'wkgb-lite-pay'); ?></td></tr>
            <tr><th scope="row"><?php echo esc_html__('永久会员', 'wkgb-lite-pay'); ?></th><td><input type="number" min="0" step="0.01" name="wkgb_pay_settings[lifetime_price]" value="<?php echo esc_attr($s['lifetime_price']); ?>"> <?php echo esc_html__('积分', 'wkgb-lite-pay'); ?></td></tr>
            <tr><th scope="row"><?php echo esc_html__('会员中心', 'wkgb-lite-pay'); ?></th><td><?php if ($s['account_page_id']) : ?><a href="<?php echo esc_url(get_permalink($s['account_page_id'])); ?>" target="_blank" rel="noopener"><?php echo esc_html__('打开会员中心', 'wkgb-lite-pay'); ?></a><?php else : ?><?php echo esc_html__('启用插件后自动创建', 'wkgb-lite-pay'); ?><?php endif; ?></td></tr>
            <tr><th scope="row"><?php echo esc_html__('异步通知地址', 'wkgb-lite-pay'); ?></th><td><code><?php echo esc_html(home_url('/wkgb-pay/notify/')); ?></code></td></tr>
        </table><?php submit_button(); ?></form></div>
        <?php
    }

    public static function orders_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        global $wpdb;
        $orders = $wpdb->get_results('SELECT * FROM ' . WKGB_Pay_DB::orders_table() . ' ORDER BY id DESC LIMIT 200');
        echo '<div class="wrap"><h1>' . esc_html__('订单记录', 'wkgb-lite-pay') . '</h1><table class="widefat striped"><thead><tr><th>' . esc_html__('订单号', 'wkgb-lite-pay') . '</th><th>' . esc_html__('用户', 'wkgb-lite-pay') . '</th><th>' . esc_html__('类型', 'wkgb-lite-pay') . '</th><th>' . esc_html__('金额', 'wkgb-lite-pay') . '</th><th>' . esc_html__('积分', 'wkgb-lite-pay') . '</th><th>' . esc_html__('状态', 'wkgb-lite-pay') . '</th><th>' . esc_html__('时间', 'wkgb-lite-pay') . '</th></tr></thead><tbody>';
        foreach ($orders as $o) {
            $user = get_userdata($o->user_id);
            echo '<tr><td>' . esc_html($o->order_no) . '</td><td>' . esc_html($user ? $user->user_login : '#' . $o->user_id) . '</td><td>' . esc_html($o->order_type) . '</td><td>' . esc_html(number_format_i18n((float)$o->amount,2)) . '</td><td>' . esc_html(number_format_i18n((float)$o->points,2)) . '</td><td>' . esc_html($o->status) . '</td><td>' . esc_html(get_date_from_gmt($o->created_at,'Y-m-d H:i')) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function meta_boxes() {
        add_meta_box('wkgb-pay-download', __('收费内容与下载', 'wkgb-lite-pay'), array(__CLASS__, 'meta_box'), 'post', 'side', 'default');
    }

    public static function meta_box($post) {
        wp_nonce_field('wkgb_pay_post_meta', 'wkgb_pay_post_nonce');
        $price = WKGB_Pay_Frontend::post_price($post->ID);
        $url = WKGB_Pay_Frontend::post_download_url($post->ID);
        echo '<p><label for="wkgb-download-price"><strong>' . esc_html__('价格（积分）', 'wkgb-lite-pay') . '</strong></label><input id="wkgb-download-price" name="wkgb_download_price" type="number" min="0" step="0.01" style="width:100%" value="' . esc_attr($price) . '"></p>';
        echo '<p><label for="wkgb-download-url"><strong>' . esc_html__('下载地址', 'wkgb-lite-pay') . '</strong></label><input id="wkgb-download-url" name="wkgb_download_url" type="url" style="width:100%" value="' . esc_attr($url) . '"></p>';
        echo '<p class="description">' . wp_kses_post(__('有下载地址时显示下载框；使用 <code>[wkgb_protected]隐藏内容[/wkgb_protected]</code> 可保护文章片段。所有有效会员免费访问。', 'wkgb-lite-pay')) . '</p>';
    }

    public static function save_post_meta($post_id) {
        if (!isset($_POST['wkgb_pay_post_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wkgb_pay_post_nonce'])), 'wkgb_pay_post_meta') || !current_user_can('edit_post', $post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        update_post_meta($post_id, '_wkgb_download_price', max(0, round((float) ($_POST['wkgb_download_price'] ?? 0), 2)));
        $url = isset($_POST['wkgb_download_url']) ? esc_url_raw(wp_unslash($_POST['wkgb_download_url'])) : '';
        $url ? update_post_meta($post_id, '_wkgb_download_url', $url) : delete_post_meta($post_id, '_wkgb_download_url');
    }

    public static function user_profile($user) {
        if (!current_user_can('manage_options')) {
            return;
        }
        $wallet = WKGB_Pay_DB::get_wallet($user->ID);
        ?><h2><?php echo esc_html__('WKGB 积分与会员', 'wkgb-lite-pay'); ?></h2><table class="form-table">
        <tr><th><label for="wkgb_balance"><?php echo esc_html__('积分余额', 'wkgb-lite-pay'); ?></label></th><td><input type="number" step="0.01" min="0" id="wkgb_balance" name="wkgb_balance" value="<?php echo esc_attr($wallet->balance); ?>"></td></tr>
        <tr><th><label for="wkgb_member_plan"><?php echo esc_html__('会员类型', 'wkgb-lite-pay'); ?></label></th><td><select id="wkgb_member_plan" name="wkgb_member_plan"><option value=""><?php echo esc_html__('普通用户', 'wkgb-lite-pay'); ?></option><?php foreach(array('month'=>__('月度会员', 'wkgb-lite-pay'),'year'=>__('年度会员', 'wkgb-lite-pay'),'lifetime'=>__('永久会员', 'wkgb-lite-pay')) as $k=>$v) echo '<option value="'.esc_attr($k).'" '.selected($wallet->member_plan,$k,false).'>'.esc_html($v).'</option>'; ?></select></td></tr>
        <tr><th><label for="wkgb_member_expires"><?php echo esc_html__('到期时间', 'wkgb-lite-pay'); ?></label></th><td><input type="datetime-local" id="wkgb_member_expires" name="wkgb_member_expires" value="<?php echo esc_attr($wallet->member_expires ? gmdate('Y-m-d\TH:i', strtotime($wallet->member_expires . ' UTC')) : ''); ?>"><p class="description"><?php echo esc_html__('永久会员留空。', 'wkgb-lite-pay'); ?></p></td></tr>
        </table><?php
    }

    public static function save_user_profile($user_id) {
        if (!current_user_can('manage_options')) {
            return;
        }
        global $wpdb;
        $wallet = WKGB_Pay_DB::get_wallet($user_id);
        $balance = max(0, round((float) ($_POST['wkgb_balance'] ?? $wallet->balance), 2));
        $plan = sanitize_key($_POST['wkgb_member_plan'] ?? '');
        if (!in_array($plan, array('','month','year','lifetime'), true)) {
            $plan = '';
        }
        $expires = null;
        if ($plan && 'lifetime' !== $plan && !empty($_POST['wkgb_member_expires'])) {
            $timestamp = strtotime(sanitize_text_field(wp_unslash($_POST['wkgb_member_expires'])));
            $expires = $timestamp ? gmdate('Y-m-d H:i:s', $timestamp) : null;
        }
        $now = current_time('mysql', true);
        $wpdb->update(WKGB_Pay_DB::wallet_table(), array('balance'=>$balance,'member_plan'=>$plan,'member_expires'=>$expires,'updated_at'=>$now), array('user_id'=>$user_id), array('%f','%s','%s','%s'), array('%d'));
        if (abs($balance - (float)$wallet->balance) > 0.001) {
            $wpdb->insert(WKGB_Pay_DB::ledger_table(), array('user_id'=>$user_id,'change_amount'=>$balance-(float)$wallet->balance,'balance_after'=>$balance,'event_type'=>'admin_adjust','order_id'=>0,'note'=>__('管理员调整', 'wkgb-lite-pay'),'created_at'=>$now), array('%d','%f','%f','%s','%d','%s','%s'));
        }
    }
}
