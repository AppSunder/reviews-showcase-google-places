<?php
this is not php;

namespace RSGP\Includes;

if (!defined('ABSPATH')) {
    exit;
}

// Moves a site from the names the plugin was built with (grw_*) to its own (rsgp_*).
//
// It only adds. The old options stay in place as they were, so a downgrade, or the original plugin on the same site, still finds its
// settings. It runs once per site, on the first load after the update, and again harmlessly if it was interrupted: nothing that
// already exists under a new name is overwritten, and the flag that says it is done is written last.
//
// What it does not touch: the content customers have saved. [grw id=1], the old block and the old sidebar widget keep working
// through names this plugin still registers (see Feed_Shortcode and Feed_Block).
class Migration {

    const DONE = 'rsgp_prefix_migrated';

    // The post type and cron event the plugin used before.
    const OLD_POST_TYPE = 'grw_feed';
    const NEW_POST_TYPE = 'rsgp_feed';
    const OLD_CRON      = 'grw_revupd_schedule';

    // One-shot flags that mean "do this on the next admin load" rather than a setting, which copying would repeat, and the
    // account code of a connection service this plugin no longer has.
    const NOT_COPIED = array('grw_do_activation', 'grw_auth_code');

    private static $missing = '__rsgp_option_missing__';

    public static function maybe_run() {
        if (get_option(self::DONE, self::$missing) !== self::$missing) {
            return;
        }
        self::run();
    }

    // Returns what it did, for the tests and the debug page.
    public static function run() {
        global $wpdb;

        $report = array('options' => 0, 'widgets' => 0, 'cron' => false);

        // Every option the plugin owned. The names are read from the database, not from a list, so one added in a later version is found too.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once per site, on the options table, to find the plugin's own option names
        $old_rows = (array) $wpdb->get_results($wpdb->prepare("SELECT option_name, autoload FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('grw_') . '%'));
        foreach ($old_rows as $row) {
            $old = $row->option_name;
            if (in_array($old, self::NOT_COPIED, true)) {
                continue;
            }
            $new = 'rsgp_' . substr($old, 4);
            if (get_option($new, self::$missing) !== self::$missing) {
                continue;
            }
            // The copy loads the way the original did: a log kept out of every page load stays out of it.
            add_option($new, get_option($old), '', in_array($row->autoload, array('no', 'off'), true) ? 'no' : 'yes');
            $report['options']++;
        }

        // Saved widgets are posts of the plugin's own type.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one update of the plugin's own posts, once per site
        $moved = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s", self::NEW_POST_TYPE, self::OLD_POST_TYPE));
        $report['widgets'] = (int) $moved;

        // The refresh schedule under its old name would never run again; the new one is scheduled by Reviews_Cron once the options are in place.
        if (function_exists('wp_clear_scheduled_hook') && wp_next_scheduled(self::OLD_CRON)) {
            wp_clear_scheduled_hook(self::OLD_CRON);
            $report['cron'] = true;
        }

        update_option('rsgp_prefix_migration_report', wp_json_encode($report + array('at' => time())), false);
        update_option(self::DONE, RSGP_VERSION);

        return $report;
    }
}
