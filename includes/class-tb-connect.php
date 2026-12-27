<?php
/**
 * 1.2.0: Syndesi me to ThunderBar XORIS antigrafi kleidion / feed (opos to OpenCart module).
 *  - To plugin pou katevainei apo to panel exei preset.php me to kleidi tou katastimatos: stin energopoiisi
 *    (i sto proto anoigma tou admin) to kleidi grafetai stis rythmiseis kai to preset.php sviinetai.
 *  - connect(): stelnei sto thunderbar.io to feed URL kai to URL "ftiakse to feed tora" (tb_build=1).
 *    O server anoigei to aftomato "Feed + Sync": prin apo kathe sync zitaei feed - xoris cron sto WordPress.
 *  - Rythmiseis apo to panel (module_config.php): wc_live (Proepiskopisi / Energo) - ana 10 lepta (transient).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ThunderBar_Connect
{
    const CFG = 'thunderbar_woo_cfg';     // transient: rythmiseis tou panel
    const CONN = 'thunderbar_woo_conn';   // option: teleytaia syndesi (xronos, apotelesma)
    const LOCK = 'thunderbar_woo_conn_lock'; // 1.2.2: transient, mia syndesi ana lepto

    public static function init()
    {
        add_action('admin_init', [__CLASS__, 'maybe_preset'], 5);
        add_action('admin_init', [__CLASS__, 'maybe_reconnect'], 20);
        add_action('admin_post_thunderbar_connect', [__CLASS__, 'connect_action']);
        // allagi API key apo ti selida rythmiseon -> syndesi amesos
        add_action('update_option_' . ThunderBar_Woo::OPT, [__CLASS__, 'on_save'], 10, 2);
    }

    /** To preset.php tou panel (mia fora): kleidi + energopoiisi, meta svisimo tou arxeiou. */
    public static function maybe_preset()
    {
        $f = dirname(THUNDERBAR_WOO_FILE) . '/preset.php';
        if (!is_file($f)) {
            return;
        }
        $p = include $f;
        $o = ThunderBar_Woo::opts();
        if (is_array($p) && preg_match('/^ts_[a-f0-9]{40}$/', (string)($p['api_key'] ?? '')) && $o['api_key'] === '') {
            $o['api_key'] = (string)$p['api_key'];
            $base = esc_url_raw(trim((string)($p['base_url'] ?? '')), ['https']);
            $o['base_url'] = $base !== '' ? untrailingslashit($base) : 'https://thunderbar.io';
            $o['enabled'] = '1';
            remove_action('update_option_' . ThunderBar_Woo::OPT, [__CLASS__, 'on_save'], 10);
            update_option(ThunderBar_Woo::OPT, $o, false);
            add_action('update_option_' . ThunderBar_Woo::OPT, [__CLASS__, 'on_save'], 10, 2);
            self::connect();
        }
        wp_delete_file($f); // to kleidi den menei mesa ston fakelo tou plugin
    }

    /** Ksana syndesi otan allaksei i ekdosi tou plugin (enimerosi) i an den egine pote. */
    public static function maybe_reconnect()
    {
        self::reconnect_if_needed(true);
    }

    /**
     * 1.2.2: $admin = true apo to admin (xristis me dikaioma), false apo aitima tou ThunderBar me palio feed URL.
     * To poly mia syndesi ana lepto (lock), gia na min ginontai polles mazi.
     */
    public static function reconnect_if_needed($admin)
    {
        $o = ThunderBar_Woo::opts();
        if ($o['api_key'] === '' || ($admin && !current_user_can('manage_woocommerce'))) {
            return;
        }
        $c = get_option(self::CONN);
        if (is_array($c) && ($c['version'] ?? '') === THUNDERBAR_WOO_VERSION && (!empty($c['ok']) || time() - (int)($c['time'] ?? 0) <= 3600)) {
            return;
        }
        if (get_transient(self::LOCK)) {
            return;
        }
        set_transient(self::LOCK, 1, MINUTE_IN_SECONDS);
        self::connect();
    }

    public static function on_save($old, $new)
    {
        $a = is_array($old) ? (string)($old['api_key'] ?? '') : '';
        $b = is_array($new) ? (string)($new['api_key'] ?? '') : '';
        delete_transient(self::CFG);
        if ($b !== '' && $a !== $b) {
            self::connect();
        }
    }

    public static function connect_action()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Forbidden', 403);
        }
        check_admin_referer('thunderbar_connect');
        $r = self::connect();
        wp_safe_redirect(add_query_arg('tb_conn', !empty($r['ok']) ? '1' : '0', admin_url('admin.php?page=thunderbar')));
        exit;
    }

    /** URL pou zitaei feed TORA (o server to kalei prin apo kathe sync). */
    public static function build_url()
    {
        return add_query_arg('tb_build', '1', ThunderBar_Woo::feed_url());
    }

    /** 1.2.4: i apantisi tou thunderbar.io einai eisodos opos kathe alli: pinakas i tipota. */
    private static function body($resp)
    {
        $j = is_wp_error($resp) ? null : json_decode((string)wp_remote_retrieve_body($resp), true);
        return is_array($j) ? $j : [];
    }

    /** 1.2.4: aplo keimeno apo tin apantisi, katharo kai me megisto mikos, PRIN apothikeutei. */
    private static function text($v, $max)
    {
        return is_scalar($v) ? mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', sanitize_text_field((string)$v)), 0, $max) : '';
    }

    /** 1.2.4: akeraios apo tin apantisi (oxi pinakas). */
    private static function number($v)
    {
        return is_scalar($v) ? absint($v) : 0;
    }

    /** 1.2.4: mono oi rythmiseis pou xrisimopoioume, katharismenes mia-mia. */
    private static function clean_cfg(array $c)
    {
        $progress = $c['progress'] ?? -1;
        $sync = self::text($c['last_sync'] ?? '', 19);
        return [
            'live' => !empty($c['live']),
            'products' => self::number($c['products'] ?? 0),
            'last_sync' => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $sync) ? $sync : '', // mono imerominia
            'progress' => is_numeric($progress) ? max(-1, min(100, (int)$progress)) : -1,
        ];
    }

    /** POST module_connect.php. Epistrefei ['ok', 'message', ...] kai to krataei sto option CONN. */
    public static function connect()
    {
        $o = ThunderBar_Woo::opts();
        if ($o['api_key'] === '') {
            return ['ok' => false, 'message' => 'no_key'];
        }
        $resp = wp_remote_post(rtrim($o['base_url'], '/') . '/api/v1/module_connect.php', [
            'timeout' => 15,
            'headers' => ['Authorization' => 'Bearer ' . $o['api_key'], 'X-TB-Token' => ThunderBar_Woo::feed_token(), 'Content-Type' => 'application/json'],
            'body' => wp_json_encode([
                'feed_url' => ThunderBar_Woo::feed_url(),
                'feed_build_url' => self::build_url(),
                'version' => THUNDERBAR_WOO_VERSION,
                'platform' => 'woocommerce',
                'site' => home_url('/'),
            ]),
        ]);
        $code = is_wp_error($resp) ? 0 : (int)wp_remote_retrieve_response_code($resp);
        $j = self::body($resp);
        $r = [
            'ok' => $code === 200 && !empty($j['ok']),
            'time' => time(),
            'version' => THUNDERBAR_WOO_VERSION,
            'store' => self::text($j['store'] ?? '', 190),
            'products' => self::number($j['products'] ?? 0),
            'message' => self::text(is_wp_error($resp) ? $resp->get_error_message() : ($j['message'] ?? ($j['error'] ?? ('HTTP ' . $code))), 300),
        ];
        update_option(self::CONN, $r, false);
        delete_transient(self::CFG);
        return $r;
    }

    /** Rythmiseis tou panel (status kai products / last_sync). Cache 10 lepta. */
    public static function cfg($force = false)
    {
        $o = ThunderBar_Woo::opts();
        if ($o['api_key'] === '') {
            return [];
        }
        $c = $force ? false : get_transient(self::CFG);
        if (is_array($c)) {
            return $c;
        }
        $resp = wp_remote_get(rtrim($o['base_url'], '/') . '/api/v1/module_config.php', [
            'timeout' => 4,
            'headers' => ['Authorization' => 'Bearer ' . $o['api_key'], 'X-TB-Token' => ThunderBar_Woo::feed_token()],
        ]);
        $j = self::body($resp);
        if (!empty($j['ok']) && is_array($j['settings'] ?? null)) {
            $c = self::clean_cfg(['live' => $j['wc_live'] ?? false, 'products' => $j['products'] ?? 0,
                'last_sync' => $j['last_sync'] ?? '', 'progress' => $j['progress'] ?? -1]);
            set_transient(self::CFG, $c, 600);
            update_option('thunderbar_woo_cfg_last', $c, false); // an to thunderbar.io den apantisei: i teleytaia gnosti
            return $c;
        }
        $last = get_option('thunderbar_woo_cfg_last');
        $last = is_array($last) ? self::clean_cfg($last) : []; // kai oti eixe meinei apo palia ekdosi
        set_transient(self::CFG, $last, 120);
        return $last;
    }

    /** Energo gia olous (panel: widget oxi se Proepiskopisi) - alliws dokimi (mono me ?tb_preview=1). */
    public static function live()
    {
        $c = self::cfg();
        return !empty($c['live']);
    }
}
