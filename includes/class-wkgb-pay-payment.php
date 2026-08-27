<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WKGB_Pay_Payment {
    public static function init() {
        add_action('template_redirect', array(__CLASS__, 'route_callbacks'), 0);
        add_action('admin_post_wkgb_create_recharge', array(__CLASS__, 'create_recharge'));
        add_action('admin_post_wkgb_buy_membership', array(__CLASS__, 'buy_membership'));
        add_action('admin_post_wkgb_buy_access', array(__CLASS__, 'buy_access'));
        add_action('admin_post_wkgb_download', array(__CLASS__, 'download'));
        add_action('wkgb_pay_daily_cleanup', array(__CLASS__, 'cleanup_orders'));
        add_action('init', array(__CLASS__, 'schedule_cleanup'));
    }

    public static function schedule_cleanup() {
        if (!wp_next_scheduled('wkgb_pay_daily_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'wkgb_pay_daily_cleanup');
        }
    }

    public static function cleanup_orders() {
        global $wpdb;
        $wpdb->query("UPDATE " . WKGB_Pay_DB::orders_table() . " SET status='expired' WHERE status='pending' AND created_at < UTC_TIMESTAMP() - INTERVAL 1 DAY");
    }

    private static function require_user_action($action) {
        if (!is_user_logged_in()) {
            auth_redirect();
        }
        check_admin_referer($action);
        $user_id = get_current_user_id();
        $rate_key = 'wkgb_pay_rate_' . $user_id;
        $count = (int) get_transient($rate_key);
        if ($count >= 10) {
            wp_die(esc_html__('操作过于频繁，请稍后再试。', 'wkgb-lite-pay'), esc_html__('请求受限', 'wkgb-lite-pay'), array('response' => 429));
        }
        set_transient($rate_key, $count + 1, MINUTE_IN_SECONDS);
        return $user_id;
    }

    public static function create_recharge() {
        $user_id = self::require_user_action('wkgb_create_recharge');
        $settings = WKGB_Pay_DB::settings();
        $amount = isset($_POST['amount']) ? round((float) wp_unslash($_POST['amount']), 2) : 0;
        $minimum = max(0.01, (float) $settings['min_recharge']);
        if ($amount < $minimum || $amount > 10000) {
            self::redirect_notice('error', sprintf(__('充值金额应在 %s 至 10000 元之间。', 'wkgb-lite-pay'), $minimum));
        }
        if (!self::valid_gateway_settings($settings)) {
            self::redirect_notice('error', __('支付接口尚未配置完成，请联系管理员。', 'wkgb-lite-pay'));
        }
        $order = WKGB_Pay_DB::create_recharge_order($user_id, $amount);
        if (!$order) {
            self::redirect_notice('error', __('订单创建失败，请稍后重试。', 'wkgb-lite-pay'));
        }
        self::render_cashier($order, $settings);
    }

    private static function valid_gateway_settings($settings) {
        return !empty($settings['epay_url']) && !empty($settings['epay_pid']) && !empty($settings['epay_key']) && 0 === strpos($settings['epay_url'], 'https://');
    }

    private static function render_cashier($order, $settings) {
        nocache_headers();
        $endpoint = trailingslashit($settings['epay_url']) . 'submit.php';
        $params = array(
            'pid' => trim($settings['epay_pid']),
            'notify_url' => home_url('/wkgb-pay/notify/'),
            'return_url' => home_url('/wkgb-pay/return/'),
            'out_trade_no' => $order->order_no,
            'name' => sprintf(__('积分充值 %s', 'wkgb-lite-pay'), number_format_i18n((float) $order->points, 2)),
            'money' => number_format((float) $order->amount, 2, '.', ''),
            'sitename' => get_bloginfo('name'),
        );
        $params['sign'] = self::sign($params, $settings['epay_key']);
        $params['sign_type'] = 'MD5';
        ?><!doctype html>
        <html lang="<?php echo esc_attr(get_bloginfo('language')); ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html__('正在前往收银台', 'wkgb-lite-pay'); ?></title></head>
        <body><main style="max-width:560px;margin:12vh auto;padding:32px;font-family:system-ui;text-align:center"><h1><?php echo esc_html__('正在前往易支付收银台', 'wkgb-lite-pay'); ?></h1><p><?php echo esc_html__('订单正在安全创建，请稍候……', 'wkgb-lite-pay'); ?></p>
        <form id="wkgb-epay" action="<?php echo esc_url($endpoint); ?>" method="post">
        <?php foreach ($params as $key => $value) : ?>
            <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>">
        <?php endforeach; ?>
            <button type="submit"><?php echo esc_html__('继续前往收银台', 'wkgb-lite-pay'); ?></button>
        </form></main><script>document.getElementById('wkgb-epay').submit();</script></body></html><?php
        exit;
    }

    public static function sign($params, $key) {
        unset($params['sign'], $params['sign_type']);
        $params = array_filter($params, static function ($value) {
            return '' !== (string) $value;
        });
        ksort($params, SORT_STRING);
        $pairs = array();
        foreach ($params as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        return md5(implode('&', $pairs) . $key);
    }

    private static function callback_params() {
        $request = array_merge(wp_unslash($_GET), wp_unslash($_POST));
        $params = array();
        foreach ($request as $name => $value) {
            if (is_scalar($value)) {
                $params[sanitize_key($name)] = (string) $value;
            }
        }
        return $params;
    }

    private static function verify_callback($params, $settings) {
        if (empty($params['sign']) || empty($params['out_trade_no']) || empty($params['money'])) {
            return false;
        }
        if (!empty($params['pid']) && !hash_equals((string) $settings['epay_pid'], (string) $params['pid'])) {
            return false;
        }
        $expected = self::sign($params, $settings['epay_key']);
        return hash_equals(strtolower($expected), strtolower((string) $params['sign']));
    }

    public static function route_callbacks() {
        if (get_query_var('wkgb_pay_notify')) {
            self::handle_notify();
        }
        if (get_query_var('wkgb_pay_return')) {
            self::handle_return();
        }
    }

    private static function handle_notify() {
        nocache_headers();
        header('Content-Type: text/plain; charset=UTF-8');
        $settings = WKGB_Pay_DB::settings();
        $params = self::callback_params();
        if (!self::valid_gateway_settings($settings) || !self::verify_callback($params, $settings) || 'TRADE_SUCCESS' !== ($params['trade_status'] ?? '')) {
            status_header(400);
            echo 'fail';
            exit;
        }
        $result = WKGB_Pay_DB::complete_recharge(
            sanitize_text_field($params['out_trade_no']),
            (float) $params['money'],
            sanitize_text_field($params['trade_no'] ?? ''),
            sanitize_key($params['type'] ?? 'epay')
        );
        if (is_wp_error($result)) {
            status_header(400);
            echo 'fail';
            exit;
        }
        echo 'success';
        exit;
    }

    private static function handle_return() {
        nocache_headers();
        $settings = WKGB_Pay_DB::settings();
        $params = self::callback_params();
        $ok = self::valid_gateway_settings($settings) && self::verify_callback($params, $settings) && 'TRADE_SUCCESS' === ($params['trade_status'] ?? '');
        if ($ok) {
            WKGB_Pay_DB::complete_recharge(
                sanitize_text_field($params['out_trade_no']),
                (float) $params['money'],
                sanitize_text_field($params['trade_no'] ?? ''),
                sanitize_key($params['type'] ?? 'epay')
            );
        }
        self::redirect_notice($ok ? 'success' : 'error', $ok ? __('支付成功，积分已经到账。', 'wkgb-lite-pay') : __('支付结果验证失败，请在订单记录中确认。', 'wkgb-lite-pay'));
    }

    public static function buy_membership() {
        $user_id = self::require_user_action('wkgb_buy_membership');
        $plan = isset($_POST['plan']) ? sanitize_key(wp_unslash($_POST['plan'])) : '';
        $settings = WKGB_Pay_DB::settings();
        $prices = array('month'=>(float)$settings['month_price'],'year'=>(float)$settings['year_price'],'lifetime'=>(float)$settings['lifetime_price']);
        $names = array('month'=>__('月度会员', 'wkgb-lite-pay'),'year'=>__('年度会员', 'wkgb-lite-pay'),'lifetime'=>__('永久会员', 'wkgb-lite-pay'));
        if (!isset($prices[$plan]) || $prices[$plan] <= 0) {
            self::redirect_notice('error', __('会员方案无效。', 'wkgb-lite-pay'));
        }
        $result = WKGB_Pay_DB::spend_points($user_id, $prices[$plan], 'membership', 0, sprintf(__('开通%s', 'wkgb-lite-pay'), $names[$plan]), $plan);
        self::result_notice($result, __('会员已经开通。', 'wkgb-lite-pay'));
    }

    public static function buy_access() {
        $user_id = self::require_user_action('wkgb_buy_access');
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $post = get_post($post_id);
        if (!$post || 'publish' !== $post->post_status) {
            self::redirect_notice('error', __('收费内容不存在。', 'wkgb-lite-pay'));
        }
        if (WKGB_Pay_DB::has_access($user_id, $post_id)) {
            wp_safe_redirect(get_permalink($post_id));
            exit;
        }
        $price = WKGB_Pay_Frontend::post_price($post_id);
        if ($price <= 0) {
            wp_safe_redirect(get_permalink($post_id));
            exit;
        }
        $type = WKGB_Pay_Frontend::post_download_url($post_id) ? 'download' : 'content';
        $result = WKGB_Pay_DB::spend_points($user_id, $price, $type, $post_id, sprintf(__('购买：%s', 'wkgb-lite-pay'), get_the_title($post_id)));
        if (is_wp_error($result)) {
            $url = 'wkgb_insufficient_points' === $result->get_error_code() ? self::account_url() : get_permalink($post_id);
            self::redirect_notice('error', $result->get_error_message(), $url);
        }
        wp_safe_redirect(add_query_arg('wkgb_notice', rawurlencode(__('购买成功。', 'wkgb-lite-pay')), get_permalink($post_id)));
        exit;
    }

    public static function download() {
        if (!is_user_logged_in()) {
            auth_redirect();
        }
        $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
        check_admin_referer('wkgb_download_' . $post_id);
        $url = WKGB_Pay_Frontend::post_download_url($post_id);
        if (!$url || !WKGB_Pay_DB::has_access(get_current_user_id(), $post_id)) {
            wp_die(esc_html__('没有该资源的下载权限。', 'wkgb-lite-pay'), esc_html__('无权下载', 'wkgb-lite-pay'), array('response'=>403));
        }
        nocache_headers();
        wp_redirect(esc_url_raw($url));
        exit;
    }

    private static function result_notice($result, $success) {
        self::redirect_notice(is_wp_error($result) ? 'error' : 'success', is_wp_error($result) ? $result->get_error_message() : $success);
    }

    public static function account_url() {
        $settings = WKGB_Pay_DB::settings();
        $url = $settings['account_page_id'] ? get_permalink(absint($settings['account_page_id'])) : home_url('/member-center/');
        return $url ?: home_url('/');
    }

    private static function redirect_notice($type, $message, $url = '') {
        $url = $url ?: self::account_url();
        $url = add_query_arg(array('wkgb_status'=>$type,'wkgb_notice'=>rawurlencode($message)), $url);
        wp_safe_redirect($url);
        exit;
    }
}
