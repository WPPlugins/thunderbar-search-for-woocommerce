<?php
/**
 * Feed proionton se morfi Google Merchant (RSS 2.0 + g:), pou to ThunderBar idi diavazei.
 *  - Aplo proion: ena <item>.
 *  - Proion me paralages: prota to "gonio" (link, elaxisti timi), meta kathe paralagi me to idio
 *    g:item_group_id, mono gia na mathei to ThunderBar megethi/xromata (ginontai ena proion).
 * To arxeio kratietai sto uploads/thunderbar/ kai ksanaftiaxnetai to poly ana 10 lepta
 * i amesos otan allaksei kapoio proion.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ThunderBar_Feed
{
    const TTL = 600;
    const BATCH = 200;

    public static function dir()
    {
        $u = wp_upload_dir(null, false);
        return trailingslashit($u['basedir']) . 'thunderbar';
    }

    public static function path()
    {
        return self::dir() . '/feed-' . ThunderBar_Woo::feed_token() . '.xml';
    }

    /** 1.2.2: svinei ta palia arxeia feed (me allo token) apo to uploads/thunderbar. */
    public static function remove_old_files($token)
    {
        foreach ((array)glob(self::dir() . '/feed-*.xml') as $f) {
            if (is_string($f) && is_file($f) && basename($f) !== 'feed-' . $token . '.xml') {
                wp_delete_file($f);
            }
        }
    }

    public static function mark_dirty()
    {
        update_option('thunderbar_woo_dirty', time(), false);
    }

    public static function maybe_serve()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- to feed prostateuetai me mystiko token (hash_equals), oxi me nonce: to zitaei o server tou ThunderBar
        if (!isset($_GET['thunderbar_feed'])) {
            return;
        }
        $given = sanitize_text_field(wp_unslash($_GET['thunderbar_feed']));
        // An o sync prosthesei cache-buster me '?' anti gia '&' (px ...=TOKEN?t=123), kratame mono to token
        $given = substr(preg_replace('/[^a-f0-9].*$/', '', $given), 0, 32);
        if (!hash_equals(ThunderBar_Woo::feed_token(), $given)) {
            // 1.2.2: palio feed URL (prin to tyxaio token) -> stelnoume amesos to neo URL sto ThunderBar
            ThunderBar_Connect::reconnect_if_needed(false);
            status_header(403);
            exit('Forbidden');
        }
        // 1.2.0: entoles tou thunderbar.io me to idio token (opos to OpenCart module)
        $act = isset($_GET['tb_action']) ? sanitize_key(wp_unslash($_GET['tb_action'])) : '';
        if ($act !== '') {
            ob_start();
            if ($act === 'update') {
                $r = class_exists('ThunderBar_Updater')
                    ? ThunderBar_Updater::remote_update(isset($_GET['force']) && sanitize_key(wp_unslash($_GET['force'])) === '1')
                    : ['ok' => false, 'updated' => false, 'from' => THUNDERBAR_WOO_VERSION, 'to' => THUNDERBAR_WOO_VERSION,
                        'message' => 'Η έκδοση από το WordPress.org ενημερώνεται από το ίδιο το WordPress.'];
            } elseif ($act === 'config') {
                delete_transient(ThunderBar_Connect::CFG);
                $r = ['ok' => true];
            } else {
                $r = ['ok' => false, 'error' => 'action'];
            }
            ob_end_clean();
            nocache_headers();
            wp_send_json($r);
        }
        if (!function_exists('wc_get_products')) {
            status_header(503);
            exit('WooCommerce is not active');
        }
        $file = self::path();
        // 1.2.0: tb_build=1 -> to thunderbar.io zitaei feed TORA prin apo to sync (xoris cron sto WordPress)
        if (isset($_GET['tb_build']) && sanitize_key(wp_unslash($_GET['tb_build'])) === '1') {
            $ok = self::build($file);
            $last = get_option('thunderbar_woo_last');
            nocache_headers();
            wp_send_json(['ok' => (bool)$ok, 'items' => is_array($last) ? (int)$last['items'] : 0]);
        }
        $fresh = is_file($file) && (time() - filemtime($file) < self::TTL)
            && (int)get_option('thunderbar_woo_dirty', 0) < filemtime($file);
        if (!$fresh) {
            $ok = self::build($file);
            if (!$ok && !is_file($file)) {
                status_header(500);
                exit('Feed build failed');
            }
        }
        nocache_headers();
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Length: ' . filesize($file));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- stelnei to XML feed (arxeio sta uploads) xoris na to fortonei olo sti mnimi
        readfile($file);
        exit;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** Grafei to feed se proswrino arxeio kai to antikathista atomika. */
    public static function build($file)
    {
        if (function_exists('wc_set_time_limit')) {
            wc_set_time_limit(600); // 1.2.4: tou WooCommerce
        }
        wp_raise_memory_limit('admin');
        if (!wp_mkdir_p(dirname($file))) {
            return false;
        }
        // 1.2.1: WP_Filesystem (direct): to arxeio einai sta uploads, xoris FTP stoixeia
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        $fs = new WP_Filesystem_Direct(null);
        $idx = dirname($file) . '/index.html';
        if (!$fs->exists($idx)) {
            $fs->put_contents($idx, '', 0644); // me dikaiomata: to FS_CHMOD_FILE den yparxei ektos admin
        }
        $tmp = $file . '.tmp' . getmypid();

        $w = new XMLWriter();
        if (!$w->openUri($tmp)) {
            return false;
        }
        $w->startDocument('1.0', 'UTF-8');
        $w->setIndent(false);
        $w->startElement('rss');
        $w->writeAttribute('version', '2.0');
        $w->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $w->startElement('channel');
        $w->writeElement('title', wp_strip_all_tags(get_bloginfo('name')));
        $w->writeElement('link', home_url('/'));
        $w->writeElement('description', 'ThunderBar product feed (WooCommerce ' . (defined('WC_VERSION') ? WC_VERSION : '') . ', plugin ' . THUNDERBAR_WOO_VERSION . ')');

        $count = 0;
        $page = 1;
        do {
            $ids = wc_get_products([
                'status'  => 'publish',
                'type'    => ['simple', 'variable', 'external', 'grouped'],
                'limit'   => self::BATCH,
                'page'    => $page,
                'orderby' => 'ID',
                'order'   => 'ASC',
                'return'  => 'ids',
            ]);
            foreach ($ids as $id) {
                $p = wc_get_product($id);
                if (!$p || !in_array($p->get_catalog_visibility(), ['visible', 'search'], true)) {
                    continue;
                }
                if (post_password_required($id)) {
                    continue;
                }
                $count += self::write_product($w, $p);
            }
            $page++;
            if (function_exists('wp_cache_flush_runtime')) {
                wp_cache_flush_runtime();
            }
        } while (count($ids) === self::BATCH);

        $w->endElement(); // channel
        $w->endElement(); // rss
        $w->endDocument();
        $w->flush();
        unset($w);

        if (!$fs->move($tmp, $file, true)) {
            wp_delete_file($tmp);
            return false;
        }
        update_option('thunderbar_woo_last', ['time' => time(), 'items' => $count], false);
        return true;
    }

    private static function write_product(XMLWriter $w, WC_Product $p)
    {
        $cats = self::category_path($p->get_id());
        $brand = self::brand($p);
        $image = self::image_url($p->get_image_id());
        $desc = self::clean_text($p->get_short_description() ?: $p->get_description());

        if ($p->is_type('variable')) {
            $group = 'wc' . $p->get_id();
            $reg = (float)$p->get_variation_regular_price('min', true);
            $sale = (float)$p->get_variation_sale_price('min', true);
            self::item($w, [
                'id' => $p->get_id(), 'title' => $p->get_name(), 'desc' => $desc, 'link' => $p->get_permalink(),
                'image' => $image, 'price' => $reg ?: (float)$p->get_price(), 'sale' => ($sale && $sale < $reg) ? $sale : null,
                'stock' => $p->is_in_stock(), 'brand' => $brand, 'mpn' => $p->get_sku(), 'gtin' => self::gtin($p),
                'type' => $cats, 'group' => $group, 'attrs' => [],
            ]);
            $n = 1;
            foreach ($p->get_children() as $vid) {
                $v = wc_get_product($vid);
                if (!$v || $v->get_status() !== 'publish') {
                    continue;
                }
                self::item($w, [
                    'id' => $vid, 'title' => $p->get_name(), 'desc' => '', 'link' => $v->get_permalink(),
                    'image' => self::image_url($v->get_image_id()) ?: $image,
                    'price' => (float)$v->get_regular_price() ?: (float)$v->get_price(),
                    'sale' => $v->is_on_sale() ? (float)$v->get_sale_price() : null,
                    'stock' => $v->is_in_stock(), 'brand' => $brand, 'mpn' => $v->get_sku(), 'gtin' => self::gtin($v),
                    'type' => $cats, 'group' => $group, 'attrs' => self::variation_attrs($v),
                ]);
                $n++;
            }
            return $n;
        }

        $reg = (float)$p->get_regular_price();
        self::item($w, [
            'id' => $p->get_id(), 'title' => $p->get_name(), 'desc' => $desc, 'link' => $p->get_permalink(),
            'image' => $image, 'price' => $reg ?: (float)$p->get_price(),
            'sale' => $p->is_on_sale() ? (float)$p->get_sale_price() : null,
            'stock' => $p->is_in_stock(), 'brand' => $brand, 'mpn' => $p->get_sku(), 'gtin' => self::gtin($p),
            'type' => $cats, 'group' => null, 'attrs' => self::simple_attrs($p),
        ]);
        return 1;
    }

    private static function item(XMLWriter $w, array $d)
    {
        $cur = get_woocommerce_currency();
        $w->startElement('item');
        $w->writeElement('g:id', (string)$d['id']);
        $w->writeElement('title', self::clean_text($d['title']));
        $w->writeElement('description', $d['desc']);
        $w->writeElement('link', $d['link']);
        if ($d['image']) {
            $w->writeElement('g:image_link', $d['image']);
        }
        $w->writeElement('g:price', number_format((float)$d['price'], 2, '.', '') . ' ' . $cur);
        if ($d['sale'] !== null && $d['sale'] > 0 && $d['sale'] < $d['price']) {
            $w->writeElement('g:sale_price', number_format((float)$d['sale'], 2, '.', '') . ' ' . $cur);
        }
        $w->writeElement('g:availability', $d['stock'] ? 'in stock' : 'out of stock');
        if ($d['brand']) {
            $w->writeElement('g:brand', $d['brand']);
        }
        if ($d['mpn']) {
            $w->writeElement('g:mpn', $d['mpn']);
        }
        if ($d['gtin']) {
            $w->writeElement('g:gtin', $d['gtin']);
        }
        if ($d['type']) {
            $w->writeElement('g:product_type', $d['type']);
        }
        if ($d['group']) {
            $w->writeElement('g:item_group_id', $d['group']);
        }
        foreach ($d['attrs'] as $k => $v) {
            if ($v !== '') {
                $w->writeElement('g:' . $k, $v);
            }
        }
        $w->endElement();
    }

    /** "Κοσμήματα > Δαχτυλίδια": i pio "vathia" katigoria tou proiontos me olous tous gonis. */
    public static function category_path($pid)
    {
        $terms = get_the_terms($pid, 'product_cat');
        if (!$terms || is_wp_error($terms)) {
            return '';
        }
        $best = '';
        $depth = -1;
        foreach ($terms as $t) {
            $names = [$t->name];
            foreach (get_ancestors($t->term_id, 'product_cat', 'taxonomy') as $a) {
                $at = get_term($a, 'product_cat');
                if ($at && !is_wp_error($at)) {
                    array_unshift($names, $at->name);
                }
            }
            if (count($names) > $depth) {
                $depth = count($names);
                $best = implode(' > ', array_map('wp_strip_all_tags', $names));
            }
        }
        return html_entity_decode($best, ENT_QUOTES, 'UTF-8');
    }

    private static function brand(WC_Product $p)
    {
        // 1.0.2: kai 'brand' (thema XStore / 8theme) kai opoiadipote taxonomia proionton me brand / manufacturer
        // sto onoma (px pa_kataskevastis) - prin se katastima me XStore evgaze 0 brands se 986 proionta
        static $taxes = null;
        if ($taxes === null) {
            $taxes = ['product_brand', 'brand', 'pwb-brand', 'yith_product_brand', 'berocket_brand', 'pa_brand', 'pa_marka', 'pa_manufacturer', 'pa_kataskevastis', 'pa_kataskeuastis'];
            foreach (get_object_taxonomies('product') as $tx) {
                if (!in_array($tx, $taxes, true) && preg_match('/brand|manufacturer|marka|kataske/i', $tx)) {
                    $taxes[] = $tx;
                }
            }
        }
        foreach ($taxes as $tax) {
            if (taxonomy_exists($tax)) {
                $t = get_the_terms($p->get_id(), $tax);
                if ($t && !is_wp_error($t)) {
                    return html_entity_decode($t[0]->name, ENT_QUOTES, 'UTF-8');
                }
            }
        }
        foreach (['brand', 'manufacturer', 'marka'] as $an) {
            $a = $p->get_attribute($an);
            if ($a) {
                return $a;
            }
        }
        return '';
    }

    /** EAN/barcode: to pedio tou WooCommerce 9.2+ i ta pio syxna meta-pedia apo plugins. */
    private static function gtin(WC_Product $p)
    {
        if (method_exists($p, 'get_global_unique_id')) {
            $g = $p->get_global_unique_id();
            if ($g) {
                return $g;
            }
        }
        foreach (['_gtin', '_ean', '_barcode', 'hwp_product_gtin', 'hwp_var_gtin', '_wpm_gtin_code', '_alg_ean'] as $k) {
            $v = $p->get_meta($k, true);
            if ($v) {
                return (string)$v;
            }
        }
        return '';
    }

    private static function variation_attrs(WC_Product $v)
    {
        $out = [];
        $parent = wc_get_product($v->get_parent_id());
        foreach ($v->get_attributes() as $tax => $val) {
            $label = self::attr_key($tax);
            if (!$label) {
                continue;
            }
            if ($val === '') { // "opoiodipote": pairnoume oles tis times tou goniou
                if ($parent && ($all = $parent->get_attribute($tax))) {
                    $out[$label] = implode(', ', array_map('trim', explode('|', str_replace(', ', '|', $all))));
                }
                continue;
            }
            $name = $val;
            if (taxonomy_exists($tax)) {
                $t = get_term_by('slug', $val, $tax);
                if ($t) {
                    $name = $t->name;
                }
            }
            $out[$label] = html_entity_decode($name, ENT_QUOTES, 'UTF-8');
        }
        return $out;
    }

    private static function simple_attrs(WC_Product $p)
    {
        $out = [];
        foreach ($p->get_attributes() as $tax => $attr) {
            $label = self::attr_key($tax);
            if (!$label) {
                continue;
            }
            $vals = $p->get_attribute($tax);
            if ($vals) {
                $out[$label] = implode(', ', array_map('trim', explode('|', str_replace(', ', '|', $vals))));
            }
        }
        return $out;
    }

    /** Antistoixisi onomaton idiotiton se pedia tou Google feed (to ThunderBar ta kanei filtra). */
    private static function attr_key($tax)
    {
        $k = urldecode(preg_replace('/^(attribute_)?(pa_)?/', '', (string)$tax));
        $k = function_exists('mb_strtolower') ? mb_strtolower($k, 'UTF-8') : strtolower($k);
        $k = strtr(remove_accents($k), ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ϋ' => 'υ', 'ΰ' => 'υ']);
        $map = [
            'color' => ['color', 'colour', 'xroma', 'chroma', 'χρωμα'],
            'size' => ['size', 'megethos', 'μεγεθος', 'noumero', 'νουμερο', 'shoe-size'],
            'material' => ['material', 'yliko', 'υλικο'],
            'gender' => ['gender', 'fylo', 'φυλο'],
        ];
        foreach ($map as $key => $names) {
            foreach ($names as $n) {
                if ($k === $n || strpos($k, $n) !== false) {
                    return $key;
                }
            }
        }
        return '';
    }

    private static function image_url($id)
    {
        if (!$id) {
            return '';
        }
        $u = wp_get_attachment_image_url($id, 'woocommerce_single');
        return $u ?: (wp_get_attachment_url($id) ?: '');
    }

    private static function clean_text($s)
    {
        $s = wp_strip_all_tags(strip_shortcodes((string)$s));
        $s = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
        $s = preg_replace('/\s+/u', ' ', $s);
        // XML 1.0: vgazoume xaraktires elegxou pou spane to arxeio
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s);
        return trim(mb_substr($s, 0, 1000));
    }
}
