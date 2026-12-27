<?php
/**
 * Selida rythmiseon: WooCommerce -> ThunderBar.
 * Deixnei to feed URL (to vazei o pelatis sto dashboard tou thunderbar.io) kai
 * energopoiei to widget anazitisis sto katastima.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class ThunderBar_Admin
{
    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'menu'], 60);
        add_action('admin_init', [__CLASS__, 'register']);
        add_action('admin_post_thunderbar_rebuild', [__CLASS__, 'rebuild']);
        add_filter('plugin_action_links_' . plugin_basename(THUNDERBAR_WOO_FILE), [__CLASS__, 'links']);
    }

    public static function links($links)
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=thunderbar')) . '">' . esc_html(ThunderBar_Woo::t('Ρυθμίσεις', 'Settings')) . '</a>');
        return $links;
    }

    public static function menu()
    {
        $parent = class_exists('WooCommerce') ? 'woocommerce' : 'options-general.php';
        add_submenu_page($parent, 'ThunderBar', 'ThunderBar', 'manage_woocommerce', 'thunderbar', [__CLASS__, 'page']);
    }

    public static function register()
    {
        register_setting('thunderbar_woo', ThunderBar_Woo::OPT, [
            'type' => 'array',
            'sanitize_callback' => [__CLASS__, 'sanitize'],
            'default' => ThunderBar_Woo::defaults(),
        ]);
    }

    public static function sanitize($in)
    {
        $o = ThunderBar_Woo::defaults();
        $in = is_array($in) ? $in : [];
        $o['api_key'] = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($in['api_key'] ?? ''));
        $url = esc_url_raw(trim((string)($in['base_url'] ?? '')));
        $o['base_url'] = (strpos($url, 'https://') === 0) ? untrailingslashit($url) : 'https://thunderbar.io';
        $o['enabled'] = !empty($in['enabled']) ? '1' : '0';
        $o['lang'] = in_array($in['lang'] ?? 'auto', ['auto', 'el', 'en'], true) ? $in['lang'] : 'auto';
        $o['results'] = in_array($in['results'] ?? 'auto', ['auto', 'off', 'preview', 'on'], true) ? $in['results'] : 'auto';
        $o['conversion'] = !empty($in['conversion']) ? '1' : '0';
        return $o;
    }

    public static function rebuild()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Forbidden', 403);
        }
        check_admin_referer('thunderbar_rebuild');
        $ok = ThunderBar_Feed::build(ThunderBar_Feed::path());
        wp_safe_redirect(add_query_arg('tb_rebuilt', $ok ? '1' : '0', admin_url('admin.php?page=thunderbar')));
        exit;
    }

    public static function page()
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $o = ThunderBar_Woo::opts();
        $last = get_option('thunderbar_woo_last');
        $t = ['ThunderBar_Woo', 't'];
        ?>
        <div class="wrap">
            <h1><span style="color:#E0A800">&#9889;</span> ThunderBar <small style="font-size:12px;color:#666">v<?php echo esc_html(THUNDERBAR_WOO_VERSION); ?></small></h1>
            <?php
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- mono endeiksi minimatos meta to redirect tis ftheias energeias (pou exei nonce)
            $tb_rebuilt = isset($_GET['tb_rebuilt']) ? sanitize_key(wp_unslash($_GET['tb_rebuilt'])) : '';
            $tb_conn = isset($_GET['tb_conn']) ? sanitize_key(wp_unslash($_GET['tb_conn'])) : '';
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            ?>
            <?php if ($tb_rebuilt !== ''): ?>
                <div class="notice notice-<?php echo esc_attr($tb_rebuilt === '1' ? 'success' : 'error'); ?> is-dismissible"><p>
                    <?php echo esc_html($tb_rebuilt === '1' ? $t('Το feed ανανεώθηκε.', 'The feed was rebuilt.') : $t('Η ανανέωση του feed απέτυχε. Ελέγξτε ότι ο φάκελος uploads είναι εγγράψιμος.', 'Feed rebuild failed. Check that the uploads folder is writable.')); ?>
                </p></div>
            <?php endif; ?>

            <?php if ($tb_conn !== ''): ?>
                <div class="notice notice-<?php echo esc_attr($tb_conn === '1' ? 'success' : 'error'); ?> is-dismissible"><p>
                    <?php echo esc_html($tb_conn === '1' ? $t('Συνδέθηκε με το ThunderBar.', 'Connected to ThunderBar.') : $t('Η σύνδεση απέτυχε. Ελέγξτε το API key.', 'Connection failed. Check the API key.')); ?>
                </p></div>
            <?php endif; ?>
            <?php $conn = get_option(ThunderBar_Connect::CONN); $cfg = ThunderBar_Connect::cfg(); ?>
            <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid <?php echo !empty($conn['ok']) ? '#00a32a' : '#dba617'; ?>;padding:12px 16px;margin:12px 0;max-width:820px">
                <p style="margin:0 0 6px;font-size:14px"><b><?php echo esc_html(!empty($conn['ok']) ? $t('Συνδεδεμένο με το ThunderBar', 'Connected to ThunderBar') : $t('Δεν έχει συνδεθεί ακόμα', 'Not connected yet')); ?></b>
                    <?php if (!empty($conn['store'])): ?> · <?php echo esc_html($conn['store']); ?><?php endif; ?></p>
                <?php if (!empty($conn['ok'])): ?>
                    <p style="margin:0;color:#555"><?php
                        $prods = (int)($cfg['products'] ?? 0);
                        if ($prods > 0 && !empty($cfg['last_sync'])) {
                            echo esc_html(sprintf($t('%s προϊόντα στο ThunderBar · τελευταίος συγχρονισμός %s', '%s products in ThunderBar · last sync %s'), number_format_i18n($prods), $cfg['last_sync']));
                        } else {
                            $pr = (int)($cfg['progress'] ?? -1);
                            echo esc_html($t('Ο πρώτος συγχρονισμός των προϊόντων τρέχει (5–15 λεπτά).', 'The first product sync is running (5–15 minutes).') . ($pr >= 0 ? ' ' . $pr . '%' : ''));
                        }
                        echo ' · ' . esc_html(!empty($cfg['live']) ? $t('Ενεργό για όλους τους επισκέπτες', 'Live for all visitors') : $t('Σε δοκιμή: φαίνεται μόνο με ?tb_preview=1', 'In test mode: visible only with ?tb_preview=1'));
                    ?></p>
                    <p style="margin:6px 0 0;color:#555"><?php echo esc_html($t('Χωρίς cron: το ThunderBar ζητάει μόνο του τα προϊόντα πριν από κάθε συγχρονισμό. Εμφάνιση και λειτουργίες ρυθμίζονται από το panel του ThunderBar.', 'No cron needed: ThunderBar requests your products by itself before each sync. Appearance and features are set in the ThunderBar dashboard.')); ?>
                        <a href="https://thunderbar.io/panel/" target="_blank" rel="noopener"><?php echo esc_html($t('Άνοιγμα panel', 'Open dashboard')); ?> &rarr;</a></p>
                <?php elseif (!empty($conn['message']) && $o['api_key'] !== ''): ?>
                    <p style="margin:0;color:#b32d2e"><?php echo esc_html($conn['message']); ?></p>
                <?php else: ?>
                    <p style="margin:0;color:#555"><?php echo esc_html($t('Γράψτε το API key του καταστήματος παρακάτω και πατήστε «Αποθήκευση»: το plugin συνδέεται μόνο του. Αν κατεβάσατε το plugin από το panel του ThunderBar, είναι ήδη συνδεδεμένο.', 'Enter your store API key below and click "Save": the plugin connects by itself. If you downloaded the plugin from the ThunderBar dashboard, it is already connected.')); ?></p>
                <?php endif; ?>
                <?php if ($o['api_key'] !== ''): ?>
                    <p style="margin:8px 0 0"><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=thunderbar_connect'), 'thunderbar_connect')); ?>"><?php echo esc_html($t('Σύνδεση ξανά', 'Connect again')); ?></a></p>
                <?php endif; ?>
            </div>

            <details style="max-width:820px"><summary style="cursor:pointer;font-weight:600;margin:8px 0"><?php echo esc_html($t('Feed προϊόντων (για έλεγχο)', 'Product feed (for checking)')); ?></summary>
            <p><?php echo esc_html($t('Το plugin δίνει αυτή τη διεύθυνση στο ThunderBar μόνο του. Δεν χρειάζεται να την αντιγράψετε.', 'The plugin gives this address to ThunderBar by itself. You do not need to copy it.')); ?></p>
            <p><input type="text" readonly class="large-text code" value="<?php echo esc_attr(ThunderBar_Woo::feed_url()); ?>" onclick="this.select()"></p>
            <p>
                <a class="button" href="<?php echo esc_url(ThunderBar_Woo::feed_url()); ?>" target="_blank" rel="noopener"><?php echo esc_html($t('Άνοιγμα feed', 'Open feed')); ?></a>
                <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=thunderbar_rebuild'), 'thunderbar_rebuild')); ?>"><?php echo esc_html($t('Ανανέωση τώρα', 'Rebuild now')); ?></a>
                <?php if (is_array($last)): ?>
                    <span style="margin-left:10px;color:#555"><?php echo esc_html(sprintf($t('Τελευταία δημιουργία: %s, %d εγγραφές', 'Last built: %s, %d entries'), wp_date('d/m/Y H:i', $last['time']), $last['items'])); ?></span>
                <?php endif; ?>
            </p>

            </details>

            <h2><?php echo esc_html($t('Ρυθμίσεις', 'Settings')); ?></h2>
            <form method="post" action="options.php">
                <?php settings_fields('thunderbar_woo'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="tb_api_key">API key</label></th>
                        <td><input id="tb_api_key" type="text" class="regular-text code" name="<?php echo esc_attr(ThunderBar_Woo::OPT); ?>[api_key]" value="<?php echo esc_attr($o['api_key']); ?>" placeholder="ts_...">
                            <p class="description"><?php echo esc_html($t('Από το dashboard του ThunderBar → κατάστημα → API key.', 'From your ThunderBar dashboard → store → API key.')); ?></p></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html($t('Ενεργή αναζήτηση', 'Enable search')); ?></th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr(ThunderBar_Woo::OPT); ?>[enabled]" value="1" <?php checked($o['enabled'], '1'); ?>>
                            <?php echo esc_html($t('Προσθήκη του ThunderBar στο κατάστημα', 'Add ThunderBar to the store')); ?></label>
                            <p class="description"><?php echo esc_html($t('Όσο η «Προεπισκόπηση» είναι ενεργή στο dashboard, η αναζήτηση φαίνεται μόνο με ?tb_preview=1 στη διεύθυνση.', 'While "Preview" is on in the dashboard, search is only visible with ?tb_preview=1 in the address.')); ?></p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="tb_results"><?php echo esc_html($t('Σελίδα αποτελεσμάτων', 'Results page')); ?></label></th>
                        <td><select id="tb_results" name="<?php echo esc_attr(ThunderBar_Woo::OPT); ?>[results]">
                            <option value="auto" <?php selected($o['results'], 'auto'); ?>><?php echo esc_html($t('Όπως στο panel (δοκιμή ή ενεργό)', 'As in the dashboard (test or live)')); ?></option>
                            <option value="preview" <?php selected($o['results'], 'preview'); ?>><?php echo esc_html($t('Μόνο σε προεπισκόπηση (?tb_preview=1)', 'Preview only (?tb_preview=1)')); ?></option>
                            <option value="on" <?php selected($o['results'], 'on'); ?>><?php echo esc_html($t('Ενεργή για όλους', 'On for everyone')); ?></option>
                            <option value="off" <?php selected($o['results'], 'off'); ?>><?php echo esc_html($t('Ανενεργή (αναζήτηση του WooCommerce)', 'Off (WooCommerce search)')); ?></option>
                        </select>
                            <p class="description"><?php echo esc_html($t('Η σελίδα αναζήτησης του καταστήματος (/?s=…) δείχνει τα αποτελέσματα του ThunderBar, με το template, τα φίλτρα και την ταξινόμηση του θέματός σας. Αν το ThunderBar δεν απαντήσει, η σελίδα λειτουργεί όπως πριν.', 'Your store search page (/?s=…) shows ThunderBar results, using your theme template, filters and sorting. If ThunderBar does not respond, the page works as before.')); ?></p></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html($t('Παραγγελίες από αναζήτηση', 'Orders from search')); ?></th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr(ThunderBar_Woo::OPT); ?>[conversion]" value="1" <?php checked($o['conversion'] ?? '1', '1'); ?>>
                            <?php echo esc_html($t('Μέτρηση των παραγγελιών που ήρθαν από την αναζήτηση (έσοδα ανά λέξη στο panel)', 'Count orders that came from search (revenue per search term in the dashboard)')); ?></label></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="tb_lang"><?php echo esc_html($t('Γλώσσα', 'Language')); ?></label></th>
                        <td><select id="tb_lang" name="<?php echo esc_attr(ThunderBar_Woo::OPT); ?>[lang]">
                            <option value="auto" <?php selected($o['lang'], 'auto'); ?>><?php echo esc_html($t('Αυτόματα (από το site)', 'Automatic (from site)')); ?></option>
                            <option value="el" <?php selected($o['lang'], 'el'); ?>>Ελληνικά</option>
                            <option value="en" <?php selected($o['lang'], 'en'); ?>>English</option>
                        </select></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="tb_base">ThunderBar URL</label></th>
                        <td><input id="tb_base" type="url" class="regular-text code" name="<?php echo esc_attr(ThunderBar_Woo::OPT); ?>[base_url]" value="<?php echo esc_attr($o['base_url']); ?>">
                            <p class="description"><?php echo esc_html($t('Αλλάζει μόνο σε εγκατάσταση στον δικό σας server.', 'Change only for an installation on your own server.')); ?></p></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <p style="color:#666"><?php echo wp_kses_post($t('Βοήθεια: <a href="https://thunderbar.io/contact.php" target="_blank" rel="noopener">thunderbar.io</a>', 'Help: <a href="https://thunderbar.io/en/contact/" target="_blank" rel="noopener">thunderbar.io</a>')); ?></p>
        </div>
        <?php
    }
}
