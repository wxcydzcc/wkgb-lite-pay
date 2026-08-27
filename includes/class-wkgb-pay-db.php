<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WKGB_Pay_DB {
    public static function wallet_table() {
        global $wpdb;
        return $wpdb->prefix . 'wkgb_wallets';
    }

    public static function orders_table() {
        global $wpdb;
        return $wpdb->prefix . 'wkgb_pay_orders';
    }

    public static function ledger_table() {
        global $wpdb;
        return $wpdb->prefix . 'wkgb_point_ledger';
    }

    public static function defaults() {
        return array(
            'epay_url' => '',
            'epay_pid' => '',
            'epay_key' => '',
            'points_per_yuan' => '1',
            'min_recharge' => '10',
            'month_price' => '68',
            'year_price' => '198',
            'lifetime_price' => '288',
            'account_page_id' => 0,
        );
    }

    public static function settings() {
        return wp_parse_args((array) get_option('wkgb_pay_settings', array()), self::defaults());
    }

    public static function install() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $wallets = self::wallet_table();
        $orders = self::orders_table();
        $ledger = self::ledger_table();

        $queries = array("CREATE TABLE IF NOT EXISTS $wallets (
            user_id bigint(20) unsigned NOT NULL,
            balance decimal(18,2) NOT NULL DEFAULT 0.00,
            member_plan varchar(20) NOT NULL DEFAULT '',
            member_expires datetime NULL DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (user_id),
            KEY member_expires (member_expires)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS $orders (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_no varchar(64) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            order_type varchar(20) NOT NULL,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            amount decimal(18,2) NOT NULL DEFAULT 0.00,
            points decimal(18,2) NOT NULL DEFAULT 0.00,
            status varchar(20) NOT NULL DEFAULT 'pending',
            payment_method varchar(30) NOT NULL DEFAULT '',
            provider_trade_no varchar(100) NULL DEFAULT NULL,
            created_at datetime NOT NULL,
            paid_at datetime NULL DEFAULT NULL,
            expires_at datetime NULL DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY order_no (order_no),
            KEY user_status (user_id,status),
            KEY product_access (user_id,product_id,order_type,status),
            KEY created_status (created_at,status)
        ) $charset",

        "CREATE TABLE IF NOT EXISTS $ledger (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            change_amount decimal(18,2) NOT NULL,
            balance_after decimal(18,2) NOT NULL,
            event_type varchar(30) NOT NULL,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            note varchar(190) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY user_time (user_id,created_at),
            KEY order_id (order_id)
        ) $charset");

        foreach ($queries as $query) {
            if (false === $wpdb->query($query)) {
                throw new RuntimeException(__('数据表创建失败：', 'wkgb-lite-pay') . $wpdb->last_error);
            }
        }

        $settings = self::settings();
        update_option('wkgb_pay_settings', $settings, false);
        update_option('wkgb_pay_db_version', WKGB_PAY_VERSION, false);
    }

    public static function ensure_wallet($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if (!$user_id) {
            return false;
        }
        $now = current_time('mysql', true);
        return false !== $wpdb->query($wpdb->prepare(
            'INSERT IGNORE INTO ' . self::wallet_table() . ' (user_id,balance,member_plan,created_at,updated_at) VALUES (%d,0,%s,%s,%s)',
            $user_id,
            '',
            $now,
            $now
        ));
    }

    public static function get_wallet($user_id) {
        global $wpdb;
        self::ensure_wallet($user_id);
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . self::wallet_table() . ' WHERE user_id=%d',
            absint($user_id)
        ));
    }

    public static function is_member($user_id) {
        $wallet = self::get_wallet($user_id);
        if (!$wallet || !$wallet->member_plan) {
            return false;
        }
        return 'lifetime' === $wallet->member_plan || (!$wallet->member_expires || strtotime($wallet->member_expires . ' UTC') >= time());
    }

    public static function has_access($user_id, $post_id) {
        global $wpdb;
        if (self::is_member($user_id)) {
            return true;
        }
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM " . self::orders_table() . " WHERE user_id=%d AND product_id=%d AND order_type IN ('download','content') AND status='paid' LIMIT 1",
            absint($user_id),
            absint($post_id)
        ));
    }

    public static function create_recharge_order($user_id, $amount) {
        global $wpdb;
        $settings = self::settings();
        $amount = round((float) $amount, 2);
        $points = round($amount * (float) $settings['points_per_yuan'], 2);
        $order_no = 'WK' . gmdate('YmdHis') . strtoupper(wp_generate_password(8, false, false));
        $now = current_time('mysql', true);
        $ok = $wpdb->insert(self::orders_table(), array(
            'order_no' => $order_no,
            'user_id' => absint($user_id),
            'order_type' => 'recharge',
            'amount' => $amount,
            'points' => $points,
            'status' => 'pending',
            'created_at' => $now,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
        ), array('%s','%d','%s','%f','%f','%s','%s','%s'));
        return $ok ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::orders_table() . ' WHERE order_no=%s', $order_no)) : false;
    }

    public static function complete_recharge($order_no, $amount, $trade_no, $method) {
        global $wpdb;
        $orders = self::orders_table();
        $wallets = self::wallet_table();
        $ledger = self::ledger_table();
        $wpdb->query('START TRANSACTION');
        try {
            $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $orders WHERE order_no=%s FOR UPDATE", $order_no));
            if (!$order || 'recharge' !== $order->order_type) {
                throw new RuntimeException('order_not_found');
            }
            if ('paid' === $order->status) {
                $wpdb->query('COMMIT');
                return true;
            }
            if ('pending' !== $order->status || abs((float) $order->amount - (float) $amount) > 0.001) {
                throw new RuntimeException('order_mismatch');
            }
            self::ensure_wallet($order->user_id);
            $now = current_time('mysql', true);
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE $orders SET status='paid',payment_method=%s,provider_trade_no=%s,paid_at=%s WHERE id=%d AND status='pending'",
                sanitize_key($method), sanitize_text_field($trade_no), $now, $order->id
            ));
            if (1 !== $updated) {
                throw new RuntimeException('order_update_failed');
            }
            $wpdb->query($wpdb->prepare("UPDATE $wallets SET balance=balance+%f,updated_at=%s WHERE user_id=%d", $order->points, $now, $order->user_id));
            $balance = $wpdb->get_var($wpdb->prepare("SELECT balance FROM $wallets WHERE user_id=%d", $order->user_id));
            $wpdb->insert($ledger, array(
                'user_id' => $order->user_id,
                'change_amount' => $order->points,
                'balance_after' => $balance,
                'event_type' => 'recharge',
                'order_id' => $order->id,
                'note' => __('易支付充值', 'wkgb-lite-pay'),
                'created_at' => $now,
            ), array('%d','%f','%f','%s','%d','%s','%s'));
            $wpdb->query('COMMIT');
            return true;
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('wkgb_payment_error', $e->getMessage());
        }
    }

    public static function spend_points($user_id, $points, $type, $product_id, $note, $member_plan = '') {
        global $wpdb;
        $user_id = absint($user_id);
        $points = round((float) $points, 2);
        if (!$user_id || $points < 0 || !in_array($type, array('download','content','membership'), true)) {
            return new WP_Error('invalid_purchase', __('购买参数无效。', 'wkgb-lite-pay'));
        }
        $wallets = self::wallet_table();
        $orders = self::orders_table();
        $ledger = self::ledger_table();
        $wpdb->query('START TRANSACTION');
        try {
            self::ensure_wallet($user_id);
            $wallet = $wpdb->get_row($wpdb->prepare("SELECT * FROM $wallets WHERE user_id=%d FOR UPDATE", $user_id));
            if ((float) $wallet->balance + 0.0001 < $points) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('wkgb_insufficient_points', __('积分不足，请先充值或开通会员。', 'wkgb-lite-pay'));
            }
            if (in_array($type, array('download','content'), true)) {
                $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $orders WHERE user_id=%d AND product_id=%d AND order_type IN ('download','content') AND status='paid' LIMIT 1", $user_id, absint($product_id)));
                if ($exists) {
                    $wpdb->query('COMMIT');
                    return true;
                }
            }
            $new_balance = round((float) $wallet->balance - $points, 2);
            $now = current_time('mysql', true);
            $member_expires = $wallet->member_expires;
            if ('membership' === $type) {
                $base = ($member_expires && strtotime($member_expires . ' UTC') > time()) ? strtotime($member_expires . ' UTC') : time();
                if ('month' === $member_plan) {
                    $member_expires = gmdate('Y-m-d H:i:s', strtotime('+1 month', $base));
                } elseif ('year' === $member_plan) {
                    $member_expires = gmdate('Y-m-d H:i:s', strtotime('+1 year', $base));
                } elseif ('lifetime' === $member_plan) {
                    $member_expires = null;
                } else {
                    throw new RuntimeException(__('会员方案无效。', 'wkgb-lite-pay'));
                }
            }
            $order_no = 'WK' . gmdate('YmdHis') . strtoupper(wp_generate_password(8, false, false));
            $wpdb->insert($orders, array(
                'order_no' => $order_no,
                'user_id' => $user_id,
                'order_type' => $type,
                'product_id' => absint($product_id),
                'amount' => 0,
                'points' => $points,
                'status' => 'paid',
                'payment_method' => 'points',
                'created_at' => $now,
                'paid_at' => $now,
            ), array('%s','%d','%s','%d','%f','%f','%s','%s','%s','%s'));
            $order_id = $wpdb->insert_id;
            if (!$order_id) {
                throw new RuntimeException(__('订单创建失败。', 'wkgb-lite-pay'));
            }
            if ('membership' === $type) {
                $wpdb->update($wallets, array('balance'=>$new_balance,'member_plan'=>$member_plan,'member_expires'=>$member_expires,'updated_at'=>$now), array('user_id'=>$user_id), array('%f','%s','%s','%s'), array('%d'));
            } else {
                $wpdb->update($wallets, array('balance'=>$new_balance,'updated_at'=>$now), array('user_id'=>$user_id), array('%f','%s'), array('%d'));
            }
            $wpdb->insert($ledger, array(
                'user_id'=>$user_id,'change_amount'=>-$points,'balance_after'=>$new_balance,'event_type'=>$type,'order_id'=>$order_id,'note'=>$note,'created_at'=>$now,
            ), array('%d','%f','%f','%s','%d','%s','%s'));
            $wpdb->query('COMMIT');
            return true;
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('wkgb_purchase_error', $e->getMessage());
        }
    }

    public static function ensure_account_page() {
        $settings = self::settings();
        $page_id = absint($settings['account_page_id']);
        if ($page_id && get_post($page_id)) {
            return $page_id;
        }
        $existing = get_page_by_path('member-center');
        if ($existing) {
            $page_id = $existing->ID;
        } else {
            $page_id = wp_insert_post(array(
                'post_title' => __('会员中心', 'wkgb-lite-pay'),
                'post_name' => 'member-center',
                'post_content' => '[wkgb_account]',
                'post_status' => 'publish',
                'post_type' => 'page',
                'comment_status' => 'closed',
            ));
        }
        if (!is_wp_error($page_id) && $page_id) {
            $settings['account_page_id'] = absint($page_id);
            update_option('wkgb_pay_settings', $settings, false);
            return absint($page_id);
        }
        return 0;
    }

}
