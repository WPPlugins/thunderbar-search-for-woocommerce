<?php
/**
 * 1.1.0: H selida anazitisis tou WooCommerce (/?s=...&post_type=product) deixnei ta
 * apotelesmata tou ThunderBar - me to template, tis kartes proionton, ta filtra tis
 * stilis kai ti selidopoiisi TOU THEMATOS tou pelati (den allazoume tipota sto HTML).
 *
 * Pos: sto kyrio query tis anazitisis antikathistoume MONO to SQL tis anazitisis
 * (LIKE ston titlo) me "ID IN (ta apotelesmata tou ThunderBar)" kai ti seira "sxetikotita"
 * me ti seira tou ThunderBar. Ta filtra tou thematos (katigoria, timi, marka) kai i
 * taksinomisi tou WooCommerce (timi, nea klp) douleuoun kanonika pano sto idio synolo.
 * Oi metriseis ton filtron tis stilis (WooCommerce widgets) ftiaxnoun to diko tous
 * LIKE apo ta search_terms: ekei vazoume to simadi MARK kai to filtro 'query' to
 * antikathista me to idio "ID IN (...)".
 *
 * Asfaleia: an to API den apantisei (timeout / sfalma), i selida menei OPOS PRIN
 * (anazitisi tou WooCommerce). Me "Proepiskopisi" energo mono me cookie tb_preview=1.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ThunderBar_Results
{
    const MARK = 'tbmrk7x3q';

    /** @var WP_Query|null */
    private static $q = null;
    /** @var int[] */
    private static $ids = [];

    public static function init()
    {
        add_action('pre_get_posts', [__CLASS__, 'pre_get_posts'], 999);
    }

    /** off | preview | on (1.2.0: kai auto = opos to panel) */
    public static function mode()
    {
        $o = ThunderBar_Woo::opts();
        $m = in_array($o['results'] ?? '', ['off', 'preview', 'on', 'auto'], true) ? $o['results'] : 'auto';
        if ($m === 'auto') { // 1.2.0: opos to panel
            return ThunderBar_Connect::live() ? 'on' : 'preview';
        }
        return $m;
    }

    private static function wanted()
    {
        $o = ThunderBar_Woo::opts();
        if ($o['enabled'] !== '1' || $o['api_key'] === '') {
            return false;
        }
        $m = self::mode();
        if ($m === 'off') {
            return false;
        }
        if ($m === 'preview') {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dimosia parametros anagnosis (proepiskopisi), den allazei tipota
            $v = isset($_GET['tb_preview']) ? sanitize_key(wp_unslash($_GET['tb_preview'])) : (isset($_COOKIE['tb_preview']) ? sanitize_key(wp_unslash($_COOKIE['tb_preview'])) : '');
            return $v === '1';
        }
        return true;
    }

    public static function pre_get_posts($q)
    {
        if (self::$q !== null || is_admin() || wp_doing_ajax() || !($q instanceof WP_Query) || !$q->is_main_query() || !$q->is_search()) {
            return;
        }
        $pt = $q->get('post_type');
        if (!($pt === 'product' || (is_array($pt) && in_array('product', $pt, true)))) {
            return;
        }
        $term = trim((string)$q->get('s'));
        if ($term === '' || mb_strlen($term) > 200 || !self::wanted()) {
            return;
        }
        // 1.1.1: klik se katigoria tou dropdown -> anazitisi mesa stin katigoria (tb_cat = id katigorias tou ThunderBar)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dimosia parametros anazitisis
        $cat = isset($_GET['tb_cat']) ? sanitize_text_field(wp_unslash($_GET['tb_cat'])) : '';
        $cat = (ctype_digit($cat) && strlen($cat) <= 12) ? $cat : '';
        $ids = self::search_ids($term, max(1, (int)$q->get('paged')) === 1, $cat);
        if ($ids === null) {
            return; // API mi diathesimo: i anazitisi tou WooCommerce opos prin
        }
        self::$q = $q;
        self::$ids = $ids;
        add_filter('posts_search', [__CLASS__, 'posts_search'], PHP_INT_MAX, 2);
        add_filter('posts_orderby', [__CLASS__, 'posts_orderby'], PHP_INT_MAX, 2);
        add_filter('query', [__CLASS__, 'rewrite_sql'], 99);
        if (self::mode() === 'preview') {
            // i selida me cookie den prepei na mpei se page cache
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- stathera tou WordPress gia ta cache plugins
            }
            if (!headers_sent()) {
                nocache_headers();
            }
        }
    }

    private static function in_list()
    {
        return self::$ids ? implode(',', array_map('absint', self::$ids)) : '0'; // mono akeraioi mesa sto SQL
    }

    public static function posts_search($search, $q)
    {
        if ($q !== self::$q) {
            return $search;
        }
        global $wpdb;
        // ta widgets filtron tou WooCommerce xtizoun to diko tous LIKE apo ta search_terms
        $q->query_vars['search_terms'] = [self::MARK];
        return " AND ({$wpdb->posts}.ID IN (" . self::in_list() . ")) ";
    }

    public static function posts_orderby($orderby, $q)
    {
        if ($q !== self::$q || !self::$ids) {
            return $orderby;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- i taksinomisi tou WooCommerce (dimosia parametros)
        $ob = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : '';
        if ($ob !== '' && $ob !== 'relevance' && $ob !== 'menu_order') {
            return $orderby; // timi / nea / dimotikotita: taksinomei to WooCommerce
        }
        global $wpdb;
        return "FIELD({$wpdb->posts}.ID, " . self::in_list() . ")";
    }

    public static function rewrite_sql($sql)
    {
        if (strpos($sql, self::MARK) === false) {
            return $sql;
        }
        global $wpdb;
        return preg_replace(
            "/[`\\w.]*post_(?:title|excerpt|content)`?\\s+LIKE\\s+'%" . self::MARK . "%'/i",
            "{$wpdb->posts}.ID IN (" . self::in_list() . ")",
            $sql
        );
    }

    /**
     * Ola ta IDs tis anazitisis me ti seira tou ThunderBar (opos to OpenCart module):
     * proto austiro (titlos / marka / kodikos / katigoria), kai mono an den vrei tipota, AI.
     * Paralages -> to goniko proion. null = to API den apantise.
     */
    private static function search_ids($term, $first_page, $cat = '')
    {
        $o = ThunderBar_Woo::opts();
        // 1.1.2: to API kaleitai XORIS katigoria -> TO IDIO synolo me to dropdown (proto austiro, alliws AI).
        // H katigoria (tb_cat) filtrarei edo, me ta idia ids pou xrisimopoiei to ThunderBar (crc32 tis diadromis).
        $ck = 'thunderbar_woo_res_' . md5(strtolower($term) . '|' . ThunderBar_Woo::lang() . '|' . $o['api_key']);
        $raw = get_transient($ck);
        if (!is_array($raw)) {
            $raw = self::api($term, 1, $first_page);
            if (is_array($raw) && !$raw) {
                $raw = self::api($term, 0, $first_page);
            }
            if (!is_array($raw)) {
                return null;
            }
            $raw = array_values(array_filter(array_map('absint', $raw))); // 1.2.4: mono thetikoi akeraioi stin cache
            set_transient($ck, $raw, 5 * MINUTE_IN_SECONDS);
        }
        if (!$raw) {
            return [];
        }
        global $wpdb;
        $raw = array_values(array_filter(array_map('absint', $raw))); // 1.2.1: mono akeraioi, me prepare
        if (!$raw) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($raw), '%d'));
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- $ph einai mono %d; ta IDs erxontai apo transient 5 lepton
        $rows = $wpdb->get_results($wpdb->prepare("SELECT ID, post_parent, post_type FROM {$wpdb->posts} WHERE ID IN ($ph)", $raw), OBJECT_K);
        $out = [];
        $seen = [];
        foreach ($raw as $id) {
            if (!isset($rows[$id])) {
                continue;
            }
            $pid = $rows[$id]->post_type === 'product_variation' ? (int)$rows[$id]->post_parent : (int)$id;
            if ($pid > 0 && !isset($seen[$pid])) {
                $seen[$pid] = true;
                $out[] = $pid;
            }
        }
        if ($cat !== '' && $out) {
            $want = (int)$cat;
            update_object_term_cache($out, 'product');
            $out = array_values(array_filter($out, function ($pid) use ($want) {
                return in_array($want, self::cat_ids($pid), true);
            }));
        }
        return $out;
    }

    /** Ta ids katigorias tou ThunderBar gia ena proion: crc32 kathe epipedou tis diadromis tou feed (opos to feed_sync). */
    private static function cat_ids($pid)
    {
        $path = ThunderBar_Feed::category_path($pid);
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s*(?:>|\||\/)\s*/u', (string)$path)), 'strlen'));
        $ids = [];
        for ($i = 0; $i < count($parts); $i++) {
            $ids[] = crc32(implode(' > ', array_slice($parts, 0, $i + 1))) & 0x7FFFFFFF;
        }
        return $ids;
    }

    /** @return int[]|null */
    private static function api($term, $strict, $log, $cat = '')
    {
        $o = ThunderBar_Woo::opts();
        $params = [
            'q' => $term, 'limit' => 1, 'page' => 1, 'sort' => 'relevance', 'final' => 1,
            'strict' => $strict ? 1 : 0, 'ids' => 1, 'lang' => ThunderBar_Woo::lang(), 'log' => $log ? 1 : 0,
        ];
        if ($cat !== '') {
            $params['cat'] = $cat;
        }
        $url = rtrim($o['base_url'], '/') . '/api/v1/search.php?' . http_build_query($params);
        $r = wp_remote_get($url, [
            'timeout' => 3,
            'headers' => ['Authorization' => 'Bearer ' . $o['api_key'], 'X-TB-Token' => ThunderBar_Woo::feed_token()],
            'user-agent' => 'ThunderBar-Woo/' . THUNDERBAR_WOO_VERSION,
        ]);
        if (is_wp_error($r) || (int)wp_remote_retrieve_response_code($r) !== 200) {
            return null;
        }
        $j = json_decode((string)wp_remote_retrieve_body($r), true);
        if (!is_array($j) || !isset($j['all_ids']) || !is_array($j['all_ids'])) {
            return null;
        }
        $ids = [];
        foreach ($j['all_ids'] as $id) {
            if (is_scalar($id) && ctype_digit((string)$id)) {
                $ids[] = absint($id);
            }
        }
        return array_slice($ids, 0, 5000);
    }
}
