<?php
/**
 * 1.2.0: Paraggelies apo anazitisi (opos sto OpenCart module).
 * To widget grafei to cookie tb_attr ([{p: id proiontos, q: anazitisi, t: xronos}]) otan o episkeptis
 * pataei proion apo ta apotelesmata. Stin paraggelia kratame to cookie (meta tis paraggelias) kai
 * otan i paraggelia plirothei / oloklirothei stelnoume sto thunderbar.io MONO ta proionta pou irthan apo anazitisi.
 * Pote den xalame to checkout (ola se try/catch, timeout 3").
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ThunderBar_Orders
{
    const META = '_thunderbar_attr';
    const SENT = '_thunderbar_sent';

    public static function init()
    {
        add_action('woocommerce_checkout_order_created', [__CLASS__, 'remember']);
        add_action('woocommerce_store_api_checkout_order_processed', [__CLASS__, 'remember']); // checkout se blocks
        add_action('woocommerce_payment_complete', [__CLASS__, 'send']);
        add_action('woocommerce_order_status_processing', [__CLASS__, 'send']);
        add_action('woocommerce_order_status_completed', [__CLASS__, 'send']);
        add_action('woocommerce_order_status_on-hold', [__CLASS__, 'send']); // antikatavoli / trapeza
    }

    private static function enabled()
    {
        $o = ThunderBar_Woo::opts();
        return $o['enabled'] === '1' && $o['api_key'] !== '' && ($o['conversion'] ?? '1') !== '0';
    }

    /** Kratame to cookie tb_attr kai to vid me tin paraggelia. */
    public static function remember($order)
    {
        try {
            if (!self::enabled()) {
                return;
            }
            $order = is_numeric($order) ? wc_get_order($order) : $order;
            if (!$order || !is_a($order, 'WC_Order')) {
                return;
            }
            $raw = isset($_COOKIE['tb_attr']) ? sanitize_text_field(wp_unslash($_COOKIE['tb_attr'])) : ''; // JSON, elegxetai pedio-pedio pio kato
            $attr = json_decode((string)$raw, true);
            if (!is_array($attr) || !$attr) {
                return;
            }
            $keep = [];
            foreach (array_slice($attr, -60) as $a) {
                if (!is_array($a) || !is_scalar($a['p'] ?? null) || !is_scalar($a['q'] ?? null)) {
                    continue;
                }
                $t = is_scalar($a['t'] ?? null) ? absint($a['t']) : 0;
                if (time() - $t < 30 * DAY_IN_SECONDS) {
                    // 1.2.4: katharismos META to json_decode (prin, oi xaraktires \uXXXX den fainontai)
                    $keep[] = ['p' => absint($a['p']), 'q' => mb_substr(sanitize_text_field((string)$a['q']), 0, 255), 't' => $t];
                }
            }
            if (!$keep) {
                return;
            }
            $vid = isset($_COOKIE['tb_vid']) ? sanitize_key(wp_unslash($_COOKIE['tb_vid'])) : '';
            $vid = preg_match('/^[a-f0-9]{32}$/', $vid) ? $vid : '';
            $order->update_meta_data(self::META, wp_json_encode(['a' => $keep, 'vid' => $vid]));
            $order->save();
        } catch (\Throwable $e) {
        }
    }

    public static function send($orderId)
    {
        try {
            if (!self::enabled()) {
                return;
            }
            $order = wc_get_order($orderId);
            if (!$order || $order->get_meta(self::SENT)) {
                return;
            }
            $snap = json_decode((string)$order->get_meta(self::META), true);
            if (!is_array($snap) || empty($snap['a'])) {
                return;
            }
            $byPid = [];
            foreach ($snap['a'] as $a) {
                $byPid[(string)(int)$a['p']] = $a;
            }
            $items = [];
            foreach ($order->get_items() as $it) {
                if (!is_a($it, 'WC_Order_Item_Product')) {
                    continue;
                }
                $pid = (string)(int)$it->get_product_id(); // paralages: to gonio (opos sto feed)
                if (!isset($byPid[$pid])) {
                    continue;
                }
                $items[] = ['product_id' => $pid, 'quantity' => (int)$it->get_quantity(),
                    'revenue' => round((float)$it->get_total() + (float)$it->get_total_tax(), 2),
                    'query' => (string)$byPid[$pid]['q'], 'clicked_at' => (int)$byPid[$pid]['t']];
                unset($byPid[$pid]);
            }
            $order->update_meta_data(self::SENT, time());
            $order->save();
            if (!$items) {
                return;
            }
            $o = ThunderBar_Woo::opts();
            wp_remote_post(rtrim($o['base_url'], '/') . '/api/v1/conversion.php', [
                'timeout' => 3,
                'blocking' => false,
                'headers' => ['Authorization' => 'Bearer ' . $o['api_key'], 'X-TB-Token' => ThunderBar_Woo::feed_token(), 'Content-Type' => 'application/json'],
                'body' => wp_json_encode([
                    'order_ref' => (string)$order->get_order_number(),
                    'order_total' => round((float)$order->get_total(), 2),
                    'currency' => (string)$order->get_currency(),
                    'items' => $items,
                    'vid' => (string)($snap['vid'] ?? ''),
                    'cid' => '',
                    'payment' => mb_substr((string)$order->get_payment_method_title(), 0, 100),
                    'payment_code' => mb_substr((string)$order->get_payment_method(), 0, 64),
                ]),
            ]);
        } catch (\Throwable $e) {
        }
    }
}
