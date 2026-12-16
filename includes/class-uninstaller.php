<?php

namespace RSGP\Includes;

if (!defined('ABSPATH')) {
    exit;
}

// What deleting the plugin from the Plugins screen removes, called by uninstall.php.
//
// Nothing, unless the site owner switched "Remove all data when the plugin is deleted" on: the stored reviews are history Google no
// longer returns, so a plugin that is deleted by accident or to be reinstalled must not take them along.
//
// The two tables are named exactly like the ones the original Widget for Google Reviews plugin keeps, so they are left alone while
// that plugin is still installed. Its own grw_ settings are never touched.
class Uninstaller {

    const FLAG = 'rsgp_remove_data';

    const CRON = 'rsgp_revupd_schedule';

    public static function run() {
        if (function_exists('is_multisite') && is_multisite()) {
            foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
                switch_to_blog($site_id);
                try {
                    self::run_site();
                } finally {
                    restore_current_blog();
                }
            }
            return;
        }
        self::run_site();
    }

    public static function run_site() {
        global $wpdb;

        if (get_option(self::FLAG) !== '1') {
            return false;
        }

        // The widgets, which are posts of the plugin's own type.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once, on uninstall, to find the plugin's own posts
        $feed_ids = (array) $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", Migration::NEW_POST_TYPE));
        foreach ($feed_ids as $id) {
            wp_delete_post((int) $id, true);
        }

        // Every option the plugin owns, and the cached reviews it kept as transients.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once, on uninstall, to find the plugin's own option names
        $names = (array) $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('rsgp_') . '%',
            $wpdb->esc_like('_transient_rsgp_') . '%',
            $wpdb->esc_like('_transient_timeout_rsgp_') . '%'
        ));
        foreach ($names as $name) {
            delete_option($name);
        }

        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook(Refresh_Health::RETRY);

        // The plugin's own tables always; the old copies it was built on only when the original plugin is not there to use them.
        // The old tables' rows point at the same photo files, so they stay while the original plugin may show them.
        if (!Migration::original_installed()) {
            self::delete_photos();
        }
        (new Core\Database())->drop();
        Table_Migration::drop_legacy_forced();
        $dropped = true;

        return array('widgets' => count($feed_ids), 'options' => count($names), 'tables' => $dropped);
    }

    // The review photos kept on this site live in uploads and are named after their place; once the tables go nothing says which they are.
    private static function delete_photos() {
        try {
            $dao = new Core\Google_Dao(new Core\Connect_Helper());
            foreach ((array) $dao->get_places() as $place) {
                $dao->delete_place((int) $place->id);
            }
        } catch (\Throwable $e) {
            // The tables go anyway; a photo left behind is only a file.
        }
    }
}
