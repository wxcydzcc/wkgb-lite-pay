<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WKGB_Pay_Frontend {
    private static $assets_loaded = false;

    public static function init() {
        add_shortcode('wkgb_account', array(__CLASS__, 'account_shortcode'));
        add_shortcode('wkgb_recharge', array(__CLASS__, 'recharge_shortcode'));
        add_shortcode('wkgb_membership', array(__CLASS__, 'membership_shortcode'));
        add_shortcode('wkgb_download', array(__CLASS__, 'download_shortcode'));
        add_shortcode('wkgb_protected', array(__CLASS__, 'protected_shortcode'));
        add_filter('the_content', array(__CLASS__, 'append_download_box'), 30);
        add_filter('wp_nav_menu_items', array(__CLASS__, 'auth_menu_items'), 10, 2);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_auth_menu_assets'));
    }

    public static function enqueue_auth_menu_assets() {
        if (!is_user_logged_in()) {
            wp_enqueue_style('wkgb-auth-menu', WKGB_PAY_URL . 'assets/wkgb-auth-menu.css', array(), WKGB_PAY_VERSION);
        }
    }

    public static function auth_menu_items($items, $args) {
        if (is_user_logged_in() || empty($args->theme_location) || 'header' !== $args->theme_location) {
            return $items;
        }

        $account_url = WKGB_Pay_Payment::account_url();
        $login_url = wp_login_url($account_url);
        $items .= '<li class="menu-item wkgb-auth-menu wkgb-auth-menu-login"><div class="menu-item-wrapper"><a rel="nofollow" href="' . esc_url($login_url) . '"><span>' . esc_html__('登录', 'wkgb-lite-pay') . '</span></a></div></li>';

        if (get_option('users_can_register')) {
            $register_url = add_query_arg('redirect_to', $account_url, wp_registration_url());
            $items .= '<li class="menu-item wkgb-auth-menu wkgb-auth-menu-register"><div class="menu-item-wrapper"><a rel="nofollow" href="' . esc_url($register_url) . '"><span>' . esc_html__('注册', 'wkgb-lite-pay') . '</span></a></div></li>';
        }

        return $items;
    }

    public static function enqueue_assets() {
        if (self::$assets_loaded) {
            return;
        }
        wp_enqueue_style('wkgb-lite-pay', WKGB_PAY_URL . 'assets/wkgb-lite-pay.css', array(), WKGB_PAY_VERSION);
        wp_enqueue_style('wkgb-lite-pay-alert', WKGB_PAY_URL . 'assets/wkgb-lite-pay-alert.css', array('wkgb-lite-pay'), WKGB_PAY_VERSION);
        self::$assets_loaded = true;
    }

    public static function post_price($post_id) {
        $value = get_post_meta($post_id, '_wkgb_download_price', true);
        if ('' === $value) {
            $value = get_post_meta($post_id, 'down_price', true);
        }
        return max(0, round((float) $value, 2));
    }

    public static function post_download_url($post_id) {
        $url = get_post_meta($post_id, '_wkgb_download_url', true);
        if (!$url) {
            $url = get_post_meta($post_id, 'down_url', true);
        }
        return $url ? esc_url_raw($url) : '';
    }

    public static function account_shortcode() {
        self::enqueue_assets();
        if (!is_user_logged_in()) {
            return self::login_prompt(__('登录后可查看积分、会员和购买记录。', 'wkgb-lite-pay'));
        }
        $user_id = get_current_user_id();
        $wallet = WKGB_Pay_DB::get_wallet($user_id);
        $member = self::member_label($wallet);
        ob_start();
        echo '<div class="wkgb-pay">';
        self::render_notice();
        echo '<div class="wkgb-pay-cards">';
        echo '<section class="wkgb-pay-stat"><span>' . esc_html__('当前积分', 'wkgb-lite-pay') . '</span><strong>' . esc_html(number_format_i18n((float) $wallet->balance, 2)) . '</strong></section>';
        echo '<section class="wkgb-pay-stat"><span>' . esc_html__('会员状态', 'wkgb-lite-pay') . '</span><strong>' . esc_html($member) . '</strong></section>';
        echo '</div>';
        echo '<div class="wkgb-pay-grid">';
        echo '<section class="wkgb-pay-panel"><h2>' . esc_html__('充值积分', 'wkgb-lite-pay') . '</h2>' . self::recharge_form() . '</section>';
        echo '<section class="wkgb-pay-panel"><h2>' . esc_html__('开通会员', 'wkgb-lite-pay') . '</h2>' . self::membership_plans() . '</section>';
        echo '</div>';
        echo '<section class="wkgb-pay-panel"><h2>' . esc_html__('最近订单', 'wkgb-lite-pay') . '</h2>' . self::orders_table($user_id) . '</section>';
        echo '</div>';
        return ob_get_clean();
    }

    public static function recharge_shortcode() {
        self::enqueue_assets();
        if (!is_user_logged_in()) {
            return self::login_prompt(__('登录后可以充值积分。', 'wkgb-lite-pay'));
        }
        return '<div class="wkgb-pay"><section class="wkgb-pay-panel"><h2>' . esc_html__('充值积分', 'wkgb-lite-pay') . '</h2>' . self::recharge_form() . '</section></div>';
    }

    private static function recharge_form() {
        $settings = WKGB_Pay_DB::settings();
        $minimum = number_format((float) $settings['min_recharge'], 2, '.', '');
        $rate = number_format_i18n((float) $settings['points_per_yuan'], 2);
        ob_start(); ?>
        <form class="wkgb-pay-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="wkgb_create_recharge">
            <?php wp_nonce_field('wkgb_create_recharge'); ?>
            <label><?php echo esc_html__('充值金额（元）', 'wkgb-lite-pay'); ?><input type="number" name="amount" min="<?php echo esc_attr($minimum); ?>" max="10000" step="0.01" required></label>
            <p class="wkgb-pay-help"><?php echo esc_html(sprintf(__('1 元兑换 %1$s 积分，最低充值 %2$s 元。', 'wkgb-lite-pay'), $rate, $minimum)); ?></p>
            <button type="submit" class="wkgb-pay-button"><?php echo esc_html__('立即支付', 'wkgb-lite-pay'); ?></button>
        </form>
        <?php return ob_get_clean();
    }

    public static function membership_shortcode() {
        self::enqueue_assets();
        if (!is_user_logged_in()) {
            return self::login_prompt(__('登录后可以开通会员。', 'wkgb-lite-pay'));
        }
        return '<div class="wkgb-pay"><section class="wkgb-pay-panel"><h2>' . esc_html__('开通会员', 'wkgb-lite-pay') . '</h2>' . self::membership_plans() . '</section></div>';
    }

    private static function membership_plans() {
        $settings = WKGB_Pay_DB::settings();
        $plans = array(
            'month' => array(__('月度会员', 'wkgb-lite-pay'), $settings['month_price'], __('有效期 1 个月', 'wkgb-lite-pay'), __('灵活体验', 'wkgb-lite-pay'), array(__('会员内容免费阅读', 'wkgb-lite-pay'), __('收费资源免费下载', 'wkgb-lite-pay'), __('到期后可随时续费', 'wkgb-lite-pay'))),
            'year' => array(__('年度会员', 'wkgb-lite-pay'), $settings['year_price'], __('有效期 1 年', 'wkgb-lite-pay'), __('推荐', 'wkgb-lite-pay'), array(__('会员内容免费阅读', 'wkgb-lite-pay'), __('收费资源免费下载', 'wkgb-lite-pay'), __('全年无需重复开通', 'wkgb-lite-pay'))),
            'lifetime' => array(__('永久会员', 'wkgb-lite-pay'), $settings['lifetime_price'], __('永久有效', 'wkgb-lite-pay'), __('一步到位', 'wkgb-lite-pay'), array(__('会员内容永久免费', 'wkgb-lite-pay'), __('收费资源免费下载', 'wkgb-lite-pay'), __('无需续费，长期有效', 'wkgb-lite-pay'))),
        );
        ob_start();
        echo '<div class="wkgb-pay-plans">';
        foreach ($plans as $slug => $plan) {
            if ((float) $plan[1] <= 0) {
                continue;
            }
            $featured = 'year' === $slug ? ' wkgb-pay-plan-featured' : '';
            echo '<form class="wkgb-pay-plan wkgb-pay-plan-' . esc_attr($slug) . $featured . '" action="' . esc_url(admin_url('admin-post.php')) . '" method="post">';
            echo '<input type="hidden" name="action" value="wkgb_buy_membership"><input type="hidden" name="plan" value="' . esc_attr($slug) . '">';
            wp_nonce_field('wkgb_buy_membership');
            echo '<span class="wkgb-pay-plan-badge">' . esc_html($plan[3]) . '</span>';
            echo '<div class="wkgb-pay-plan-heading"><h3>' . esc_html($plan[0]) . '</h3><p>' . esc_html($plan[2]) . '</p></div>';
            echo '<div class="wkgb-pay-plan-price"><strong>' . esc_html(number_format_i18n((float) $plan[1], 2)) . '</strong><span>' . esc_html__('积分', 'wkgb-lite-pay') . '</span></div>';
            echo '<ul class="wkgb-pay-plan-features">';
            foreach ($plan[4] as $feature) {
                echo '<li>' . esc_html($feature) . '</li>';
            }
            echo '</ul><button type="submit" class="wkgb-pay-button wkgb-pay-button-plan">' . esc_html__('立即开通', 'wkgb-lite-pay') . '</button></form>';
        }
        echo '</div>';
        return ob_get_clean();
    }

    public static function protected_shortcode($atts, $content = '') {
        self::enqueue_assets();
        $post_id = get_the_ID();
        if (current_user_can('edit_post', $post_id) || (is_user_logged_in() && WKGB_Pay_DB::has_access(get_current_user_id(), $post_id))) {
            return do_shortcode($content);
        }
        return self::purchase_box($post_id, __('此部分为会员或付费内容。', 'wkgb-lite-pay'));
    }

    public static function download_shortcode($atts = array()) {
        self::enqueue_assets();
        $atts = shortcode_atts(array('id'=>get_the_ID()), $atts, 'wkgb_download');
        return self::download_box(absint($atts['id']));
    }

    public static function append_download_box($content) {
        if (!is_singular('post') || !in_the_loop() || !is_main_query()) {
            return $content;
        }
        $post_id = get_the_ID();
        if (!self::post_download_url($post_id)) {
            return $content;
        }
        self::enqueue_assets();
        return $content . self::download_box($post_id);
    }

    private static function download_box($post_id) {
        $url = self::post_download_url($post_id);
        if (!$url) {
            return '';
        }
        if (is_user_logged_in() && WKGB_Pay_DB::has_access(get_current_user_id(), $post_id)) {
            $download = wp_nonce_url(admin_url('admin-post.php?action=wkgb_download&post_id=' . absint($post_id)), 'wkgb_download_' . absint($post_id));
            return '<section class="wkgb-pay wkgb-pay-download"><h3>' . esc_html__('资源下载', 'wkgb-lite-pay') . '</h3><p>' . esc_html__('你已拥有该资源的下载权限。', 'wkgb-lite-pay') . '</p><a class="wkgb-pay-button" rel="nofollow" href="' . esc_url($download) . '">' . esc_html__('安全下载', 'wkgb-lite-pay') . '</a></section>';
        }
        return self::purchase_box($post_id, __('购买后即可下载该资源，会员可直接下载。', 'wkgb-lite-pay'));
    }

    private static function purchase_box($post_id, $message) {
        $price = self::post_price($post_id);
        if ($price <= 0) {
            return '<section class="wkgb-pay wkgb-pay-download"><p>' . esc_html($message) . '</p></section>';
        }
        ob_start();
        echo '<section class="wkgb-pay wkgb-pay-download"><h3>' . esc_html__('付费内容', 'wkgb-lite-pay') . '</h3><p>' . esc_html($message) . '</p><strong>' . esc_html(sprintf(__('%s 积分', 'wkgb-lite-pay'), number_format_i18n($price, 2))) . '</strong>';
        if (!is_user_logged_in()) {
            echo '<p><a class="wkgb-pay-button" href="' . esc_url(wp_login_url(get_permalink($post_id))) . '">' . esc_html__('登录后购买', 'wkgb-lite-pay') . '</a></p>';
        } else {
            $wallet = WKGB_Pay_DB::get_wallet(get_current_user_id());
            echo '<p class="wkgb-pay-help">' . esc_html(sprintf(__('当前积分：%s', 'wkgb-lite-pay'), number_format_i18n((float) $wallet->balance, 2))) . '</p>';
            if ((float) $wallet->balance + 0.0001 < $price) {
                $shortfall = max(0, $price - (float) $wallet->balance);
                echo '<div class="wkgb-pay-insufficient"><strong>' . esc_html__('积分不足', 'wkgb-lite-pay') . '</strong><span>' . esc_html(sprintf(__('还差 %s 积分，请先充值或开通会员。', 'wkgb-lite-pay'), number_format_i18n($shortfall, 2))) . '</span></div>';
                echo '<a class="wkgb-pay-button" href="' . esc_url(WKGB_Pay_Payment::account_url()) . '">' . esc_html__('去充值或开通会员', 'wkgb-lite-pay') . '</a>';
            } else {
                echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post"><input type="hidden" name="action" value="wkgb_buy_access"><input type="hidden" name="post_id" value="' . absint($post_id) . '">';
                wp_nonce_field('wkgb_buy_access');
                echo '<button type="submit" class="wkgb-pay-button">' . esc_html__('使用积分购买', 'wkgb-lite-pay') . '</button> <a class="wkgb-pay-link" href="' . esc_url(WKGB_Pay_Payment::account_url()) . '">' . esc_html__('充值或开会员', 'wkgb-lite-pay') . '</a></form>';
            }
        }
        echo '</section>';
        return ob_get_clean();
    }

    private static function login_prompt($message) {
        return '<div class="wkgb-pay"><section class="wkgb-pay-panel"><p>' . esc_html($message) . '</p><a class="wkgb-pay-button" href="' . esc_url(wp_login_url(WKGB_Pay_Payment::account_url())) . '">' . esc_html__('登录', 'wkgb-lite-pay') . '</a></section></div>';
    }

    private static function member_label($wallet) {
        if (!$wallet || !WKGB_Pay_DB::is_member($wallet->user_id)) {
            return __('普通用户', 'wkgb-lite-pay');
        }
        if ('lifetime' === $wallet->member_plan) {
            return __('永久会员', 'wkgb-lite-pay');
        }
        $names = array('month'=>__('月度会员', 'wkgb-lite-pay'),'year'=>__('年度会员', 'wkgb-lite-pay'));
        $name = $names[$wallet->member_plan] ?? __('会员', 'wkgb-lite-pay');
        return sprintf(__('%1$s（至 %2$s）', 'wkgb-lite-pay'), $name, get_date_from_gmt($wallet->member_expires, 'Y-m-d'));
    }

    private static function orders_table($user_id) {
        global $wpdb;
        $orders = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . WKGB_Pay_DB::orders_table() . ' WHERE user_id=%d ORDER BY id DESC LIMIT 20', $user_id));
        if (!$orders) {
            return '<p class="wkgb-pay-help">' . esc_html__('暂无订单。', 'wkgb-lite-pay') . '</p>';
        }
        $types = array('recharge'=>__('积分充值', 'wkgb-lite-pay'),'membership'=>__('开通会员', 'wkgb-lite-pay'),'download'=>__('收费下载', 'wkgb-lite-pay'),'content'=>__('付费内容', 'wkgb-lite-pay'));
        $statuses = array('paid'=>__('已完成', 'wkgb-lite-pay'),'pending'=>__('待支付', 'wkgb-lite-pay'),'expired'=>__('已过期', 'wkgb-lite-pay'),'failed'=>__('失败', 'wkgb-lite-pay'));
        $html = '<div class="wkgb-pay-table-wrap"><table class="wkgb-pay-table"><thead><tr><th>' . esc_html__('订单', 'wkgb-lite-pay') . '</th><th>' . esc_html__('类型', 'wkgb-lite-pay') . '</th><th>' . esc_html__('金额/积分', 'wkgb-lite-pay') . '</th><th>' . esc_html__('状态', 'wkgb-lite-pay') . '</th><th>' . esc_html__('时间', 'wkgb-lite-pay') . '</th></tr></thead><tbody>';
        foreach ($orders as $order) {
            $value = 'recharge' === $order->order_type ? sprintf(__('¥%s', 'wkgb-lite-pay'), number_format_i18n((float)$order->amount,2)) : sprintf(__('%s 积分', 'wkgb-lite-pay'), number_format_i18n((float)$order->points,2));
            $html .= '<tr><td>' . esc_html($order->order_no) . '</td><td>' . esc_html($types[$order->order_type] ?? $order->order_type) . '</td><td>' . esc_html($value) . '</td><td>' . esc_html($statuses[$order->status] ?? $order->status) . '</td><td>' . esc_html(get_date_from_gmt($order->created_at, 'Y-m-d H:i')) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    private static function render_notice() {
        if (empty($_GET['wkgb_notice'])) {
            return;
        }
        $type = isset($_GET['wkgb_status']) && 'error' === sanitize_key(wp_unslash($_GET['wkgb_status'])) ? 'error' : 'success';
        $message = sanitize_text_field(rawurldecode(wp_unslash($_GET['wkgb_notice'])));
        echo '<div class="wkgb-pay-notice wkgb-pay-notice-' . esc_attr($type) . '">' . esc_html($message) . '</div>';
    }
}
