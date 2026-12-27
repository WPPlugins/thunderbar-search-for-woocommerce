<?php
// Katharisma otan diagrafetai to plugin (oxi apla otan apenergopoieitai)
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('thunderbar_woo');
delete_option('thunderbar_woo_last');
delete_option('thunderbar_woo_dirty');
delete_option('thunderbar_woo_conn');      // 1.2.0
delete_option('thunderbar_woo_cfg_last');
delete_option('thunderbar_woo_feed_token'); // 1.2.2
delete_transient('thunderbar_woo_cfg');
delete_transient('thunderbar_woo_conn_lock'); // 1.2.2
delete_site_transient('thunderbar_woo_upd');
$thunderbar_up = wp_upload_dir(null, false);
$thunderbar_dir = trailingslashit($thunderbar_up['basedir']) . 'thunderbar';
// 1.2.1: wp_delete_file / WP_Filesystem anti gia unlink / rmdir
foreach ((array)glob($thunderbar_dir . '/*') as $thunderbar_f) {
    if (is_file($thunderbar_f)) {
        wp_delete_file($thunderbar_f);
    }
}
require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
$thunderbar_fs = new WP_Filesystem_Direct(null);
if ($thunderbar_fs->is_dir($thunderbar_dir)) {
    $thunderbar_fs->rmdir($thunderbar_dir, true);
}
