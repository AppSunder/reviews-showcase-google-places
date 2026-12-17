<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- the plugin's own tables: the only text put into a query is a table name made from $wpdb->prefix and fixed constants, and every value goes through a placeholder

namespace RSGP\Includes;

use RSGP\Includes\Core\Database;
use RSGP\Includes\Core\Place_Settings;

class Activator {

    private $database;

    public function __construct(Database $database) {
        $this->database = $database;
    }

    public function options() {
        return array(
            'rsgp_version',
            'rsgp_active',
            'rsgp_async_css',
            'rsgp_freq_revs_upd',
            'rsgp_google_api_key',
            'rsgp_google_key_saved',
            'rsgp_google_key_site',
            Business_Profile::CLIENT,
            Business_Profile::SECRET,
            Business_Profile::TOKEN,
            Business_Profile::SITE,
            Business_Profile::PLACES,
            Business_Profile::REMOVED,
            'rsgp_gpa_old',
            'rsgp_google_api_error',
            'rsgp_language',
            'rsgp_activation_time',
            'rsgp_debug_mode',
            'rsgp_remove_data',
            'rsgp_retention_months',
            'rsgp_seen_column',
            'rsgp_feed_ids',
            'rsgp_do_activation',
            'rsgp_demand_assets',
            'rsgp_revupd_cron',
            'rsgp_revupd_cron_timeout',
            'rsgp_revupd_cron_log',
            'rsgp_revupd_cron_last',
            'rsgp_save_log',
            'rsgp_debug_refresh',
            'rsgp_notice_msg',
            'rsgp_notice_type',
            'rsgp_rev_notice_hide',
            'rsgp_last_error',
            'rsgp_refresh_health',
            Activity_Log::OPTION,
            'rsgp_upgrade_tried',
            'rsgp_migration_tried',
            'rsgp_migration_hold',
            'rsgp_inlinecss',
            'rsgp_rucss_safelist',
            'rsgp_badge_id',
        );
    }

    public function register() {
        add_action('init', array($this, 'init'));
        // A site added to a network after the plugin was activated there has had no activation of its own: before its first refresh.
        add_action('rsgp_revupd_schedule', array($this, 'check_version'), 5);
    }

    public function init() {
        if (is_admin()) {
            $this->check_version();
        }
    }

    public function check_version() {
        if (version_compare((string) get_option('rsgp_version'), RSGP_SCHEMA_VERSION, '<')) {
            // An upgrade that fails is tried again, but not on every page of the admin.
            if (time() - (int) get_option('rsgp_upgrade_tried', 0) < 300) {
                return;
            }
            update_option('rsgp_upgrade_tried', time(), false);
            if ($this->activate()) {
                delete_option('rsgp_upgrade_tried');
            }
        }
    }

    /**
	 * Activates the plugin on a multisite
	 */
    // WordPress runs the activation hook before it records a network activation, so the hook says so itself.
    public function activate($network_wide = null) {
        if ($network_wide === null ? $this->is_multisite_flag() : (is_multisite() && $network_wide)) {
            return $this->activate_multisite($network_wide !== null);
        }
        return $this->activate_single_site($network_wide !== null);
    }

    private function activate_multisite($by_hand) {
        $site_ids = $this->site_ids();
        $ok = true;

        foreach($site_ids as $site_id) {
            try {
                switch_to_blog($site_id);
                $ok = $this->activate_single_site($by_hand) && $ok;
            } finally {
                restore_current_blog();
            }
        }
        return $ok;
    }

    // The version is recorded only once the tables are right, so whatever failed is tried again.
    private function activate_single_site($by_hand) {
        // Only when someone activates the plugin: an upgrade noticed by a page still loading must not undo a deactivation.
        if ($by_hand) {
            Migration::release();
        }

        // An update that is activated rather than loaded must carry the old settings over before the defaults below are written.
        Migration::maybe_run();

        // The plugin's own tables, filled from the old ones, before the column checks below look at them.
        if (!Table_Migration::ensure()) {
            return false;
        }

        $current_version     = RSGP_SCHEMA_VERSION;
        $last_active_version = get_option('rsgp_version');

        if (empty($last_active_version)) {
            if (!$this->first_install()) {
                return false;
            }
            update_option('rsgp_version', $current_version);
            update_option('rsgp_revupd_cron', '1');
        } elseif ($last_active_version !== $current_version) {
            if (!$this->exist_install($last_active_version)) {
                return false;
            }
            update_option('rsgp_version', $current_version);
            add_option('rsgp_revupd_cron', '1');
        }
        return true;
    }

    private function first_install() {
        add_option('rsgp_active', '1');
        add_option('rsgp_google_api_key', '');

        return $this->database->create();
    }

    private function exist_install($last_active_version) {
        return $this->update_db($last_active_version);
    }

    // Every statement of the upgrade that failed. All of them can be run again.
    private $failed = array();

    // Whether every step worked.
    public function update_db($last_active_version) {
        global $wpdb;

        $this->failed = array();

        $biz = $wpdb->prefix . Database::BUSINESS_TABLE;
        $rev = $wpdb->prefix . Database::REVIEW_TABLE;
        $text = $wpdb->prefix . Database::TEXT_TABLE;

        $biz_colms = $wpdb->get_col("SHOW COLUMNS FROM {$biz}", 0);
        $rev_colms = $wpdb->get_col("SHOW COLUMNS FROM {$rev}", 0);

        $this->add_columns($biz, $biz_colms, array(
            'review_count' => 'INTEGER',
            'map_url'      => 'VARCHAR(512)'
        ) + Place_Settings::COLUMNS);
        $this->add_columns($rev, $rev_colms, array(
            'hide'       => "VARCHAR(1) DEFAULT '' NOT NULL",
            'images'     => 'TEXT',
            'reply'      => 'TEXT',
            'reply_time' => 'INTEGER',
            'url'        => 'VARCHAR(255)',
            'provider'   => 'VARCHAR(32)'
        ));

        if (version_compare($last_active_version, '2.1.5', '<')) {
            if (!function_exists('drop_index') || !function_exists('dbDelta')) {
                require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            }
            if (!function_exists(__NAMESPACE__ . '\\maybe_drop_column')) {
                // Define 'maybe_drop_column' function without including install-helper.php due to error:
                // Fatal error: Cannot redeclare maybe_create_table()
                // (previously declared in /wp-admin/install-helper.php:52) in /wp-admin/includes/upgrade.php on line 1616
                function maybe_drop_column($table_name, $column_name, $drop_ddl) {
                    global $wpdb;
                    foreach ($wpdb->get_col( "DESC $table_name", 0) as $column) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names and placeholders only
                        if ($column === $column_name) {
                            $wpdb->query($drop_ddl); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names and placeholders only
                            foreach ($wpdb->get_col("DESC $table_name", 0) as $column) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names and placeholders only
                                if ($column === $column_name) {
                                    return false;
                                }
                            }
                        }
                    }
                    return true;
                }
            }
            if (drop_index($rev, 'grp_google_review_hash')) {
                maybe_drop_column($rev, "hash", "ALTER TABLE {$rev} DROP COLUMN hash");
            }
            $sql = "CREATE TABLE IF NOT EXISTS " . $wpdb->prefix . Database::STATS_TABLE . " (".
                "id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,".
                "google_place_id BIGINT(20) UNSIGNED NOT NULL,".
                "time INTEGER NOT NULL,".
                "rating DOUBLE PRECISION,".
                "review_count INTEGER,".
                "PRIMARY KEY (`id`),".
                "INDEX grp_google_place_id (`google_place_id`)".
                ") " . $wpdb->get_charset_collate() . ";";
            dbDelta($sql);
        }

        if (version_compare($last_active_version, '4.8.1', '<')) {
            $this->step("ALTER TABLE {$rev} MODIFY COLUMN `author_url` VARCHAR(127)");
        }

        if (version_compare($last_active_version, '6.9.4.1', '<')) {
            update_option('rsgp_debug_mode', '0');
        }

        if (version_compare($last_active_version, '6.9.5', '<')) {
            delete_option('rsgp_inlinecss_off');
        }

        if (version_compare($last_active_version, '6.9.7', '<')) {

            $this->step("UPDATE {$rev} SET provider = 'google' WHERE provider IS NULL OR provider = ''");

            if (!in_array('review_id', $rev_colms, true)) {
                $this->step("ALTER TABLE {$rev} ADD review_id VARCHAR(80)");
            }

            // Set review_id
            $this->step(
                "UPDATE {$rev} r
                 JOIN {$biz} b ON b.id = r.google_place_id
                 SET r.review_id = MD5(CONCAT(
                     r.provider, ':', b.place_id, ':',
                     COALESCE(
                         NULLIF(r.author_url, ''),
                         CONCAT(COALESCE(NULLIF(r.author_name, ''), ''), ':', r.time)
                     )
                 ))
                 WHERE r.review_id IS NULL OR r.review_id = ''"
            );

            // Delete orphan reviews
            $orphan_revs = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$rev} r LEFT JOIN {$biz} b ON b.id = r.google_place_id WHERE b.id IS NULL");
            if ($orphan_revs > 0) {
                $this->step("DELETE r FROM {$rev} r LEFT JOIN {$biz} b ON b.id = r.google_place_id WHERE b.id IS NULL");
            }

            $this->step("ALTER TABLE {$rev} MODIFY COLUMN `review_id` VARCHAR(80) NOT NULL");

            $this->kept($this->database->create_text_table());
            $this->step("ALTER TABLE " . $wpdb->prefix . Database::TEXT_TABLE . " MODIFY COLUMN `review_id` VARCHAR(80) NOT NULL");
            $this->kept($this->database->migrate_review_texts());
        }

        if (version_compare($last_active_version, '6.9.8', '<')) {
            $rev_col = $wpdb->get_row("SHOW FULL COLUMNS FROM {$rev} WHERE Field = 'review_id'");
            $txt_col = $wpdb->get_row("SHOW FULL COLUMNS FROM {$text} WHERE Field = 'review_id'");

            if ($rev_col && $txt_col && !empty($rev_col->Collation)) {
                $collation = $rev_col->Collation;

                if ($txt_col->Collation !== $collation) {
                    $valid_collation = $wpdb->get_var($wpdb->prepare("SHOW COLLATION WHERE `Collation` = %s", $collation));
                    if ($valid_collation) {
                        $this->step("ALTER TABLE {$text} MODIFY review_id VARCHAR(80) COLLATE {$collation} NOT NULL"); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names and placeholders only
                    }
                }
            }
        }

        if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $text))) {
            $this->kept($this->database->create_text_table());
            $this->kept($this->database->migrate_review_texts());
        }

        if ($this->failed) {
            update_option('rsgp_last_error', time() . ': ' . implode('; ', array_unique($this->failed)));
        }
        return !$this->failed;
    }

    private function step($sql) {
        global $wpdb;
        $done = $wpdb->query($sql); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- every statement comes from update_db(), made of internal table names and placeholders
        $this->kept($done !== false);
        return $done;
    }

    private function kept($ok) {
        global $wpdb;
        if (!$ok) {
            $this->failed[] = $wpdb->last_error ? $wpdb->last_error : 'a step of the upgrade failed';
        }
    }

    private function add_columns($table, $existing, $columns) {
        foreach ($columns as $name => $type) {
            if (!in_array($name, $existing, true)) {
                $this->step("ALTER TABLE {$table} ADD {$name} {$type}"); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names and placeholders only
            }
        }
    }

    /**
	 * Creates the plugin database on a multisite
	 */
    public function create_db() {
        if ($this->is_multisite_flag()) {
            return $this->create_db_multisite();
        }
        return $this->create_db_single_site();
    }

    private function create_db_multisite() {
        $ok = true;
        $site_ids = $this->site_ids();

        foreach($site_ids as $site_id) {
            try {
                switch_to_blog($site_id);
                $ok = $this->create_db_single_site() && $ok;
            } finally {
                restore_current_blog();
            }
        }
        return $ok;
    }

    private function create_db_single_site() {
        return $this->database->create();
    }

    /**
	 * Drops the plugin database on a multisite
	 */
    public function drop_db($multisite = false) {
        if ($multisite && $this->is_multisite_flag()) {
            return $this->drop_db_multisite();
        }
        return $this->drop_db_single_site();
    }

    private function drop_db_multisite() {
        $ok = true;
        $site_ids = $this->site_ids();

        foreach($site_ids as $site_id) {
            try {
                switch_to_blog($site_id);
                $ok = $this->drop_db_single_site() && $ok;
            } finally {
                restore_current_blog();
            }
        }
        return $ok;
    }

    private function drop_db_single_site() {
        // Only the plugin's own tables: the old copies the original plugin may use are never dropped here.
        return Table_Migration::erase(array($this->database, 'drop'));
    }

    /**
	 * Delete all options of the plugin on a multisite
	 */
    public function delete_all_options($multisite = false) {
        if ($multisite && $this->is_multisite_flag()) {
            $this->delete_all_options_multisite();
        } else {
            $this->delete_all_options_single_site();
        }
    }

    private function delete_all_options_multisite() {
        $site_ids = $this->site_ids();

        foreach($site_ids as $site_id) {
            try {
                switch_to_blog($site_id);
                $this->delete_all_options_single_site();
            } finally {
                restore_current_blog();
            }
        }
    }

    private function delete_all_options_single_site() {
        foreach ($this->options() as $opt) {
            delete_option($opt);
        }
    }

    /**
	 * Delete all feeds of the plugin on a multisite
	 */
    public function delete_all_feeds($multisite = false) {
        if ($multisite && $this->is_multisite_flag()) {
            $this->delete_all_feeds_multisite();
        } else {
            $this->delete_all_feeds_single_site();
        }
    }

    private function delete_all_feeds_multisite() {
        $site_ids = $this->site_ids();

        foreach($site_ids as $site_id) {
            try {
                switch_to_blog($site_id);
                $this->delete_all_feeds_single_site();
            } finally {
                restore_current_blog();
            }
        }
    }

    private function delete_all_feeds_single_site() {
        $args = array(
            'post_type'      => Post_Types::FEED_POST_TYPE,
            'post_status'    => array('any', 'trash'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
        );

        $query = new \WP_Query($args);
        $grw_posts = $query->posts;

        if (!empty($grw_posts)) {
            foreach ($grw_posts as $grw_post) {
                wp_delete_post($grw_post, true);
            }
        }
    }

    // Only a plugin that is network activated now works network-wide: the flag alone is left over when it was later activated per site.
    private function is_multisite_flag() {
        if (!is_multisite()) return false;
        if (get_option('rsgp_is_multisite') != '1') return false;
        if (!function_exists('is_plugin_active_for_network') && defined('ABSPATH') && is_readable(ABSPATH . 'wp-admin/includes/plugin.php')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return !function_exists('is_plugin_active_for_network') || !defined('RSGP_PLUGIN_FILE') || is_plugin_active_for_network(plugin_basename(RSGP_PLUGIN_FILE));
    }

    // The sites of this network only: a multisite install can hold several networks, and the wp_blogs table holds them all.
    private function site_ids() {
        return get_sites(array('network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 0));
    }

}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
