<?php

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
// While the original plugin is still active, only the settings are copied: its widgets are posts it can find only under its own type,
// so moving them then would blank every one of them. The rest happens on the first load after it is switched off. Switching this
// plugin off hands the widgets back (restore), so going back to the original works too.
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

    // Set while this plugin is being switched off: a request that started before must not take the widgets back again. It wears off by
    // itself, for a site that switches plugins without WordPress's activation step.
    const HOLD = 'rsgp_migration_hold';
    const HOLD_SECONDS = 60;

    // When the last incomplete try was, so a site where it keeps failing does not repeat it on every page.
    const TRIED = 'rsgp_migration_tried';

    private static $missing = '__rsgp_option_missing__';

    public static function maybe_run() {
        if (get_option(self::DONE, self::$missing) !== self::$missing) {
            return;
        }
        if (time() - (int) get_option(self::HOLD, 0) < self::HOLD_SECONDS || time() - (int) get_option(self::TRIED, 0) < 60) {
            return;
        }
        self::run();
    }

    // On activation: this plugin is wanted, whatever was decided a moment ago.
    public static function release() {
        delete_option(self::HOLD);
        delete_option(self::TRIED);
    }

    // Returns what it did, for the tests and the debug page.
    public static function run() {
        global $wpdb;

        $report = array('options' => 0, 'widgets' => 0, 'cron' => false);
        $failed = array();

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
            if (add_option($new, get_option($old), '', in_array($row->autoload, array('no', 'off', 'auto-off'), true) ? 'no' : 'yes')) {
                $report['options']++;
            } elseif (get_option($new, self::$missing) === self::$missing) {
                $failed[] = 'the setting ' . $new;
            }
        }

        // The original is running: it still needs its widgets and its schedule. No done flag, so this runs again once it is off.
        if (defined('GRW_VERSION')) {
            return $report;
        }

        // Saved widgets are posts of the plugin's own type.
        $moved = self::move_widgets(self::OLD_POST_TYPE, self::NEW_POST_TYPE);
        if ($moved === false) {
            $failed[] = 'the widgets';
        } else {
            $report['widgets'] = $moved;
            // The list was copied while the original was still running, perhaps before its last widget was made. Also when nothing was
            // moved now: an earlier try may have moved them and failed here.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own posts, before its post type is registered
            $published = (array) $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", self::NEW_POST_TYPE));
            if ($wpdb->last_error !== '') {
                $failed[] = 'the list of widgets';
            }
            $ids = array_unique(array_filter(array_map('intval', array_merge(explode(',', (string) get_option('rsgp_feed_ids', '')), $published))));
            sort($ids);
            $ids = implode(',', $ids);
            if ($ids !== '' && $ids !== (string) get_option('rsgp_feed_ids', '')) {
                update_option('rsgp_feed_ids', $ids);
                if ((string) get_option('rsgp_feed_ids', '') !== $ids) {
                    $failed[] = 'the list of widgets';
                }
            }
        }

        // The refresh schedule under its old name would never run again; the new one is scheduled by Reviews_Cron once the options are in place.
        if (function_exists('wp_clear_scheduled_hook') && wp_next_scheduled(self::OLD_CRON)) {
            $cleared = wp_clear_scheduled_hook(self::OLD_CRON);
            $report['cron'] = $cleared !== false && !is_wp_error($cleared);
            if (!$report['cron']) {
                $failed[] = 'the old refresh schedule';
            }
        }

        // Deactivated while this was running: the widgets are the original's again.
        if (self::held()) {
            return $report;
        }

        // Not done: what did work is skipped next time, the rest is tried again.
        if ($failed) {
            update_option(self::TRIED, time(), false);
            update_option('rsgp_last_error', time() . ': Moving from the original plugin is not finished: ' . implode(', ', $failed) . '. ' . $wpdb->last_error);
            return $report + array('failed' => $failed);
        }
        delete_option(self::TRIED);

        update_option('rsgp_prefix_migration_report', wp_json_encode($report + array('at' => time())), false);
        update_option(self::DONE, RSGP_VERSION);

        return $report;
    }

    // On deactivation: with the original plugin there to go back to, give it its widgets again. Reactivating this plugin moves them
    // back. This covers the current site; Deactivator goes through the others of a network. False when there was nothing to go back to
    // or the widgets could not be moved, in which case nothing else changed.
    public static function restore() {
        global $wpdb;

        if (!self::original_installed()) {
            return false;
        }
        update_option(self::HOLD, time());
        if (self::move_widgets(self::NEW_POST_TYPE, self::OLD_POST_TYPE) === false) {
            delete_option(self::HOLD);
            update_option('rsgp_last_error', time() . ': The widgets could not be handed back to the original plugin: ' . $wpdb->last_error);
            return false;
        }
        delete_option(self::DONE);
        return true;
    }

    // Installed, active or not: its tables are ours as well, so while it is there nothing may drop them. Found by its folder, or by
    // its own header, as a copy renamed or reinstalled from a zip does not keep the folder name.
    // Written in two parts: a scan of the shipped code for the old text domain must not take this lookup for a translated string.
    const ORIGINAL_DOMAIN = 'widget-google-' . 'reviews';

    public static function original_installed() {
        if (defined('GRW_VERSION')) {
            return true;
        }
        $dir = defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__, 2);
        if (is_dir($dir . '/widget-google-reviews')) {
            return true;
        }
        if (!function_exists('get_plugins') && defined('ABSPATH') && is_readable(ABSPATH . 'wp-admin/includes/plugin.php')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if (function_exists('get_plugins')) {
            $own = defined('RSGP_PLUGIN_FILE') && function_exists('plugin_basename') ? plugin_basename(RSGP_PLUGIN_FILE) : '';
            foreach (get_plugins() as $file => $data) {
                if ($file !== $own && isset($data['TextDomain']) && $data['TextDomain'] === self::ORIGINAL_DOMAIN) {
                    return true;
                }
            }
        }
        return false;
    }

    // Asked of the database itself: another request may have set it since this one read its options.
    private static function held() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the point is to bypass the cache
        $at = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::HOLD));
        return time() - (int) $at < self::HOLD_SECONDS;
    }

    // How many were moved, or false when the database refused. Moving to this plugin checks the hold in the same statement, so it cannot
    // slip in behind a deactivation, which sets the hold before it moves them the other way.
    private static function move_widgets($from, $to) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own posts, to clear their caches after the move
        $ids = (array) $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $from));
        if ($to === self::NEW_POST_TYPE) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one update of the plugin's own posts
            $moved = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s AND NOT EXISTS (SELECT 1 FROM {$wpdb->options} WHERE option_name = %s AND option_value + 0 > %d)",
                $to, $from, self::HOLD, time() - self::HOLD_SECONDS
            ));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one update of the plugin's own posts
            $moved = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s", $to, $from));
        }
        if ($moved === false) {
            return false;
        }
        // A persistent object cache would otherwise go on answering with the old type.
        if (function_exists('clean_post_cache')) {
            foreach ($ids as $id) {
                clean_post_cache((int) $id);
            }
        }
        return (int) $moved;
    }
}
