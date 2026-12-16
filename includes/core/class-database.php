<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- the plugin's own tables: the only text put into a query is a table name made from $wpdb->prefix and fixed constants, and every value goes through a placeholder

namespace RSGP\Includes\Core;

class Database {

    // The plugin's own tables. Until 1.3 it used the names of the original Widget for Google Reviews plugin (grp_google_place and so on,
    // see Table_Migration), and the first load after the update copies them over.
    const BUSINESS_TABLE = 'rsgp_place';

    const REVIEW_TABLE = 'rsgp_review';

    const TEXT_TABLE = self::REVIEW_TABLE . '_text';

    const STATS_TABLE = 'rsgp_stats';

    // Whether all four tables are there afterwards.
    public function create() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS " . $wpdb->prefix . self::BUSINESS_TABLE . " (".
               "id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,".
               "place_id VARCHAR(80) NOT NULL,".
               "name VARCHAR(255) NOT NULL,".
               "photo VARCHAR(255),".
               "icon VARCHAR(255),".
               "address VARCHAR(255),".
               "rating DOUBLE PRECISION,".
               "url VARCHAR(255),".
               "map_url VARCHAR(512),".
               "website VARCHAR(255),".
               "review_count INTEGER,".
               "updated BIGINT(20),".
               "refresh TINYINT(1),".
               "local_img TINYINT(1),".
               "custom_photo VARCHAR(255),".
               "PRIMARY KEY (`id`),".
               "UNIQUE INDEX grp_place_id (`place_id`)".
               ") " . $charset_collate . ";";

        $this->execsql($sql);

        $sql = "CREATE TABLE IF NOT EXISTS " . $wpdb->prefix . self::REVIEW_TABLE . " (".
               "id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,".
               "google_place_id BIGINT(20) UNSIGNED NOT NULL,".
               "review_id VARCHAR(80) NOT NULL,".
               "rating INTEGER NOT NULL,".
               "text VARCHAR(10000),".
               "time INTEGER NOT NULL,".
               "url VARCHAR(255),".
               "language VARCHAR(10),".
               "author_name VARCHAR(255),".
               "author_url VARCHAR(127),".
               "profile_photo_url VARCHAR(255),".
               "provider VARCHAR(32),".
               "images TEXT,".
               "reply TEXT,".
               "reply_time INTEGER,".
               "hide VARCHAR(1) DEFAULT '' NOT NULL,".
               "seen INTEGER,".
               "PRIMARY KEY (`id`),".
               // Google allows one review per author and place; the languages it was fetched in are in the text table.
               "UNIQUE INDEX rsgp_place_author (`google_place_id`, `author_url`),".
               "INDEX grp_google_place_id (`google_place_id`)".
               ") " . $charset_collate . ";";

        $this->execsql($sql);

        $this->create_text_table();

        $sql = "CREATE TABLE IF NOT EXISTS " . $wpdb->prefix . self::STATS_TABLE . " (".
               "id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,".
               "google_place_id BIGINT(20) UNSIGNED NOT NULL,".
               "time INTEGER NOT NULL,".
               "rating DOUBLE PRECISION,".
               "review_count INTEGER,".
               "PRIMARY KEY (`id`),".
               "INDEX grp_google_place_id (`google_place_id`)".
               ") " . $charset_collate . ";";

        $this->execsql($sql);

        foreach (array(self::BUSINESS_TABLE, self::REVIEW_TABLE, self::TEXT_TABLE, self::STATS_TABLE) as $table) {
            if (!$this->exists($table)) {
                return false;
            }
        }
        return true;
    }

    private function exists($table) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . $table)));
    }

    public function create_text_table() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS " . $wpdb->prefix . self::TEXT_TABLE . " (".
               "id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,".
               "review_id VARCHAR(80) NOT NULL,".
               "lang VARCHAR(10) NOT NULL,".
               "text TEXT,".
               "PRIMARY KEY (`id`),".
               "UNIQUE INDEX uniq_review_lang (`review_id`, `lang`),".
               "INDEX idx_review_id (`review_id`)".
               ") " . $charset_collate . ";";

        $this->execsql($sql);
        return $this->exists(self::TEXT_TABLE);
    }

    public function migrate_review_texts() {
        global $wpdb;

        // A text that is there already came later than the copy on the review row, so it stays.
        $done = $wpdb->query("INSERT IGNORE INTO " . $wpdb->prefix . self::TEXT_TABLE . " (review_id, lang, text)
                      SELECT
                          x.review_id,
                          x.lang,
                          r.text
                      FROM (
                          SELECT
                              MAX(r.id) AS max_id,
                              r.review_id AS review_id,
                              r.language AS lang
                          FROM " . $wpdb->prefix . self::REVIEW_TABLE . " r
                          WHERE r.text IS NOT NULL AND r.text <> ''
                            AND r.review_id IS NOT NULL AND r.review_id <> ''
                            AND r.provider = 'google'
                            AND r.language IS NOT NULL AND r.language <> ''
                          GROUP BY r.review_id, r.language
                      ) x
                      JOIN " . $wpdb->prefix . self::REVIEW_TABLE . " r ON r.id = x.max_id");

        $this->log_error($wpdb->last_error);
        return $done !== false;
    }

    private function execsql($sql) {
        global $wpdb;

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        dbDelta($sql);

        $this->log_error($wpdb->last_error);
    }

    // Whether none of them is left.
    public function drop() {
        global $wpdb;

        $ok = true;
        foreach (array(self::BUSINESS_TABLE, self::REVIEW_TABLE, self::TEXT_TABLE, self::STATS_TABLE) as $table) {
            $ok = $wpdb->query("DROP TABLE IF EXISTS " . $wpdb->prefix . $table . ";") !== false && $ok;
        }
        return $ok;
    }

    private function log_error($last_error) {
        if (isset($last_error) && strlen($last_error) > 0) {
            $now = (int) floor(microtime(true) * 1000);
            update_option('rsgp_last_error', $now . ': ' . $last_error);
        }
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
