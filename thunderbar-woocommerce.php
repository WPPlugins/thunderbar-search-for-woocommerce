<?php
/**
 * Plugin Name:       ThunderBar Search for WooCommerce
 * Plugin URI:        https://thunderbar.io/
 * Description:       AI site search for WooCommerce: typos, Greeklish, meaning and images. Connects to ThunderBar by itself, sends your products without cron jobs and shows the results in your theme.
 * Version:           1.2.4
 * Author:            INWEBPRO
 * Author URI:        https://www.inwebpro.gr/
 * License:           GPL-2.0-or-later
 * Text Domain:       thunderbar-search-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   11.4
 * Requires Plugins:  woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

define('THUNDERBAR_WOO_VERSION', '1.2.4');
define('THUNDERBAR_WOO_FILE', __FILE__);

// Symvatotita me HPOS (neoi pinakes paraggelion tou WooCommerce)
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', THUNDERBAR_WOO_FILE, true);
    }
});

require_once __DIR__ . '/includes/class-tb-feed.php';
require_once __DIR__ . '/includes/class-tb-admin.php';
require_once __DIR__ . '/includes/class-tb-results.php';
require_once __DIR__ . '/includes/class-tb-connect.php'; // 1.2.0
require_once __DIR__ . '/includes/class-tb-orders.php';  // 1.2.0
if (is_file(__DIR__ . '/includes/class-tb-updater.php')) {
    require_once __DIR__ . '/includes/class-tb-updater.php'; // 1.2.0: mono stin ekdosi tou panel (oxi WordPress.org)
}

final class ThunderBar_Woo
{
    const OPT = 'thunderbar_woo';
    const TOKEN_OPT = 'thunderbar_woo_feed_token'; // 1.2.2: tyxaio token tou feed (oxi apo ta salts tou WordPress)

    public static function defaults()
    {
        return [
            'api_key'  => '',
            'base_url' => 'https://thunderbar.io',
            'enabled'  => '0',
            'lang'     => 'auto',
            'results'  => 'auto', // 1.2.0: auto = opos to panel (Proepiskopisi -> mono ?tb_preview=1, Energo -> oloi)
            'conversion' => '1',  // 1.2.0: metrisi paraggelion apo anazitisi
        ];
    }

    public static function opts()
    {
        $o = get_option(self::OPT, []);
        return array_merge(self::defaults(), is_array($o) ? $o : []);
    }

    /**
     * 1.2.2: tyxaio token tou feed, ftiaxnetai mia fora kai kratietai sto option TOKEN_OPT.
     * Den vgainei apo kleidia / salts tou WordPress (kanonas WordPress.org).
     */
    public static function feed_token()
    {
        $t = get_option(self::TOKEN_OPT, '');
        if (is_string($t) && preg_match('/^[a-f0-9]{32}$/', $t)) {
            return $t;
        }
        try {
            $new = bin2hex(random_bytes(16));
        } catch (Exception $e) {
            $new = md5(wp_generate_password(64, true, true));
        }
        // add_option: an dyo aitimata to ftiaxnoun mazi, kerdizei to proto kai to diavazoun kai ta dyo
        if (!add_option(self::TOKEN_OPT, $new, '', false)) {
            update_option(self::TOKEN_OPT, $new, false);
        }
        $t = (string)get_option(self::TOKEN_OPT, $new);
        ThunderBar_Feed::remove_old_files($t);
        return $t;
    }

    public static function feed_url()
    {
        return add_query_arg('thunderbar_feed', self::feed_token(), home_url('/'));
    }

    /** Ellinika gia ellinika sites, alliws agglika. */
    public static function lang()
    {
        $o = self::opts();
        if (in_array($o['lang'], ['el', 'en'], true)) {
            return $o['lang'];
        }
        $loc = function_exists('determine_locale') ? determine_locale() : get_locale();
        return strpos((string)$loc, 'el') === 0 ? 'el' : 'en';
    }

    public static function t($el, $en)
    {
        $loc = is_admin() && function_exists('get_user_locale') ? get_user_locale() : get_locale();
        return strpos((string)$loc, 'el') === 0 ? $el : $en;
    }

    public static function init()
    {
        // wp_loaded: meta tin kataxwrisi ton post types/taxonomies tou WooCommerce (sto init einai nwris)
        add_action('wp_loaded', ['ThunderBar_Feed', 'maybe_serve'], 1);
        add_action('wp_enqueue_scripts', [__CLASS__, 'widget_snippet']); // 1.2.1: wp_enqueue_script (WordPress.org)
        ThunderBar_Results::init();
        ThunderBar_Orders::init();
        if (class_exists('ThunderBar_Updater')) {
            ThunderBar_Updater::init();
        }
        if (is_admin()) {
            ThunderBar_Admin::init();
            ThunderBar_Connect::init();
        }
        // Otan allazei proion, to feed ksanaftiaxnetai ston epomeno kyklo
        foreach (['woocommerce_update_product', 'woocommerce_new_product', 'woocommerce_delete_product', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock'] as $h) {
            add_action($h, ['ThunderBar_Feed', 'mark_dirty']);
        }
    }

    /** To snippet tou ThunderBar sto footer (mono sto frontend, mono an einai energo). */
    public static function widget_snippet()
    {
        $o = self::opts();
        if ($o['enabled'] !== '1' || $o['api_key'] === '' || is_admin()) {
            return;
        }
        $src = rtrim($o['base_url'], '/') . '/api/v1/widget.php?key=' . rawurlencode($o['api_key']) . '&lang=' . self::lang() . '&platform=woocommerce&wcv=' . rawurlencode(THUNDERBAR_WOO_VERSION);
        // 1.2.1: me wp_enqueue_script, async, sto footer
        wp_enqueue_script('thunderbar-widget', $src, [], THUNDERBAR_WOO_VERSION, ['in_footer' => true, 'strategy' => 'async']);
    }
}

ThunderBar_Woo::init();

register_activation_hook(__FILE__, function () {
    if (get_option(ThunderBar_Woo::OPT) === false) {
        add_option(ThunderBar_Woo::OPT, ThunderBar_Woo::defaults(), '', false);
    }
    // 1.2.0: plugin apo to panel (preset.php) -> syndesi amesos stin energopoiisi
    ThunderBar_Connect::maybe_preset();
});
