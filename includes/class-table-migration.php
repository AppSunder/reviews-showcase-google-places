<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own tables, and the original plugin's tables it copies from: table names come from $wpdb->prefix and constants, never from input

namespace RSGP\Includes;

use RSGP\Includes\Core\Database;

if (!defined('ABSPATH')) {
    exit;
}

// Gives a site the plugin's own tables (rsgp_*) and fills them from the tables the plugin was built on (grp_google_*, the same names
// the original Widget for Google Reviews plugin uses).
//
// It only copies. The old tables are never altered or emptied here: the original plugin may still be using them, and a site that goes
// back to it finds them as they were. Row ids are kept as they are, because widgets store the reviews they hide by id.
//
// The original kept a row per language. Here an author has one row per place, the newest (the one widgets showed), and what the other
// rows said in other languages goes to the text table under it.
//
// It runs once per site, before anything reads a table, and again harmlessly if it was interrupted: the new tables are emptied and
// copied afresh until the flag that says it is done, which is written last, after the row counts agree. Nothing writes to the new
// tables before then, because every request waits for this first.
class Table_Migration {

    const DONE = 'rsgp_tables_migrated';

    const ERROR = 'rsgp_tables_error';

    // Seconds a request waits for another one that is copying.
    const WAIT_SECONDS = 15;

    // The lock for a database that has no GET_LOCK, and the seconds after which one left by a request that died is taken over.
    const LOCK = 'rsgp_tables_lock';
    const LOCK_SECONDS = 600;

    // The old name of each table, by the new one.
    public static function legacy() {
        return array(
            Database::BUSINESS_TABLE => 'grp_google_place',
            Database::REVIEW_TABLE   => 'grp_google_review',
            Database::TEXT_TABLE     => 'grp_google_review_text',
            Database::STATS_TABLE    => 'grp_google_stats',
        );
    }

    private static function exists($table) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    }

    public static function legacy_exists() {
        global $wpdb;
        foreach (self::legacy() as $old) {
            if (self::exists($wpdb->prefix . $old)) {
                return true;
            }
        }
        return false;
    }

    public static function done() {
        return get_option(self::DONE) === '1';
    }

    // Called before anything reads the tables. Cheap once it is done: one autoloaded option.
    public static function ensure() {
        if (self::done()) {
            return true;
        }
        // A failed attempt is not repeated on every request.
        $error = get_option(self::ERROR);
        if (is_array($error) && isset($error['at']) && time() - (int) $error['at'] < 300) {
            return false;
        }
        return self::run();
    }

    // One at a time: a database lock, which belongs to this connection and goes with it, so none is ever left behind and nobody can
    // release another's. Some clustered databases refuse GET_LOCK; there a row in the options table does the job. Returns what unlock()
    // needs, or an empty string if another request holds the lock.
    private static function lock() {
        return self::take('rsgp_tables', self::LOCK, self::WAIT_SECONDS);
    }

    // The same for other work that must not run twice at once: $db names the database lock, $row the options row.
    public static function take($db, $row, $wait) {
        global $wpdb;
        $name = substr($wpdb->prefix . $db, 0, 64);
        $got  = null;
        if (apply_filters('rsgp_tables_database_lock', true)) {
            $quiet = $wpdb->suppress_errors(true);
            $got   = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, $wait));
            $wpdb->suppress_errors($quiet);
        }
        if ($got !== null) {
            return (string) $got === '1' ? 'db:' . $name : '';
        }
        // Microseconds, always 16 digits, so they compare as text and tell one holder from another.
        $now   = sprintf('%.0f', microtime(true) * 1000000);
        $stale = sprintf('%.0f', (microtime(true) - self::LOCK_SECONDS) * 1000000);
        $mine  = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $row, $now));
        if (!$mine) {
            $mine = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value < %s", $now, $row, $stale));
        }
        return $mine ? 'row:' . $row . ':' . $now : '';
    }

    public static function unlock($lock) {
        global $wpdb;
        if (strpos($lock, 'db:') === 0) {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', substr($lock, 3)));
        } elseif (strpos($lock, 'row:') === 0) {
            list(, $row, $at) = explode(':', $lock);
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $row, $at));
        }
    }

    // Erasing on purpose, after any copy under way has finished: the old rows must not come back afterwards.
    public static function erase(callable $drop) {
        $lock = self::lock();
        try {
            // Tables that are still there may still need the old ones copied into them.
            if ($drop() === false) {
                return false;
            }
            update_option(self::DONE, '1');
            delete_option(self::ERROR);
            return true;
        } finally {
            self::unlock($lock);
        }
    }

    public static function run() {
        // The others wait rather than read empty tables.
        $lock = self::lock();
        if ($lock === '') {
            return false;
        }

        try {
            // Whoever held the lock before may have finished the job.
            wp_cache_delete(self::DONE, 'options');
            wp_cache_delete('alloptions', 'options');
            if (self::done()) {
                return true;
            }
            return self::copy();
        } catch (\Throwable $e) {
            self::fail($e->getMessage());
            return false;
        } finally {
            self::unlock($lock);
        }
    }

    private static function copy() {
        global $wpdb;

        (new Database())->create();

        $copied = array();
        foreach (self::legacy() as $new => $old) {
            $from = $wpdb->prefix . $old;
            $to   = $wpdb->prefix . $new;
            if (!self::exists($to)) {
                return self::fail('The table ' . $to . ' could not be created.');
            }
            if (!self::exists($from)) {
                continue;
            }
            // Only the columns both have: an old install may lack a newer one (it gets its default), and ours may add one.
            $have = $wpdb->get_col("SHOW COLUMNS FROM {$from}", 0);
            $want = $wpdb->get_col("SHOW COLUMNS FROM {$to}", 0);
            $cols = array_values(array_intersect($have, $want));
            if (!$cols) {
                continue;
            }
            $list = '`' . implode('`,`', $cols) . '`';
            $pick = "SELECT {$list} FROM {$from}";
            $count = "SELECT COUNT(*) FROM {$from}";
            if ($new === Database::REVIEW_TABLE) {
                $keep = "SELECT google_place_id, author_url, CAST(SUBSTRING_INDEX(GROUP_CONCAT(id ORDER BY time DESC, id DESC), ',', 1) AS UNSIGNED) AS id" .
                        " FROM {$from} WHERE author_url IS NOT NULL GROUP BY google_place_id, author_url";
                $pick = 'SELECT f.`' . implode('`, f.`', $cols) . "` FROM {$from} f LEFT JOIN ({$keep}) k ON k.id = f.id WHERE f.author_url IS NULL OR k.id IS NOT NULL";
                $count = "SELECT (SELECT COUNT(*) FROM {$from} WHERE author_url IS NULL) + (SELECT COUNT(*) FROM ({$keep}) k)";
            }
            // Emptied first: a copy that was interrupted must not leave half of it to be added to.
            if ($wpdb->query("DELETE FROM {$to}") === false) {
                return self::fail('The table ' . $to . ' could not be emptied: ' . $wpdb->last_error);
            }
            if ($wpdb->query("INSERT INTO {$to} ({$list}) {$pick}") === false) {
                return self::fail('Copying ' . $from . ' failed: ' . $wpdb->last_error);
            }
            $a = (int) $wpdb->get_var($count);
            $b = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$to}");
            if ($a !== $b) {
                return self::fail('Copying ' . $from . ' gave ' . $b . ' rows of ' . $a . '.');
            }
            $copied[$new] = $b;
        }

        if (!self::keep_texts()) {
            return self::fail('Keeping the texts in other languages failed: ' . $wpdb->last_error);
        }

        // Reviews copied from before the retention rule count as seen now.
        $review = $wpdb->prefix . Database::REVIEW_TABLE;
        if ($wpdb->query($wpdb->prepare("UPDATE {$review} SET seen = %d WHERE seen IS NULL", time())) === false) {
            return self::fail('Setting the seen time on the copied reviews failed: ' . $wpdb->last_error);
        }

        delete_option(self::ERROR);
        update_option('rsgp_tables_report', wp_json_encode(array('rows' => $copied, 'at' => time())), false);
        update_option(self::DONE, '1');

        // Anything built from the tables before this is out of date.
        if (class_exists('RSGP\\Includes\\Core\\Core')) {
            Core\Core::clear_feed_cache();
        }
        // So is a page a cache kept while the tables were empty. Later, when the caching plugins have loaded.
        if ($copied) {
            add_action('shutdown', array(__NAMESPACE__ . '\\Page_Cache', 'purge'), 1);
        }
        return true;
    }

    // What the rows left out of the copy said, stored under the row that was kept: first the kept row's own words, so that an older
    // row in the same language does not replace them, then the texts of the others, newest first.
    private static function keep_texts() {
        global $wpdb;
        $from = $wpdb->prefix . 'grp_google_review';
        $from_text = $wpdb->prefix . 'grp_google_review_text';
        if (!self::exists($from)) {
            return true;
        }
        $kept = $wpdb->prefix . Database::REVIEW_TABLE;
        $has_ids = in_array('review_id', $wpdb->get_col("SHOW COLUMNS FROM {$from}", 0), true);
        // A table from before review ids (original 6.9.6 and older): give the kept rows theirs, by the same formula the upgrade used.
        if (!$has_ids && $wpdb->query(
            "UPDATE {$kept} r JOIN {$wpdb->prefix}" . Database::BUSINESS_TABLE . " b ON b.id = r.google_place_id" .
            " SET r.review_id = MD5(CONCAT(COALESCE(NULLIF(r.provider, ''), 'google'), ':', b.place_id, ':'," .
            " COALESCE(NULLIF(r.author_url, ''), CONCAT(COALESCE(NULLIF(r.author_name, ''), ''), ':', r.time))))" .
            " WHERE r.review_id IS NULL OR r.review_id = ''"
        ) === false) {
            return false;
        }
        $into = 'INSERT IGNORE INTO ' . $wpdb->prefix . Database::TEXT_TABLE . ' (review_id, lang, text) ';
        // d is a row left out, k the row kept for the same author and place.
        $pairs = "FROM {$from} d JOIN {$kept} k ON k.google_place_id = d.google_place_id AND k.author_url = d.author_url AND k.id <> d.id";
        $steps = array(
            "{$into} SELECT k.review_id, k.language, k.text {$pairs} WHERE k.review_id <> '' AND k.language <> '' AND k.text <> ''",
        );
        if ($has_ids && self::exists($from_text)) {
            $steps[] = "{$into} SELECT k.review_id, t.lang, t.text {$pairs} JOIN {$from_text} t ON t.review_id = d.review_id" .
                       " WHERE k.review_id <> '' AND d.review_id <> k.review_id ORDER BY d.time DESC, d.id DESC";
        }
        $steps[] = "{$into} SELECT k.review_id, d.language, d.text {$pairs} WHERE k.review_id <> '' AND d.language <> '' AND d.text <> '' ORDER BY d.time DESC, d.id DESC";
        foreach ($steps as $sql) {
            if ($wpdb->query($sql) === false) {
                return false;
            }
        }
        return true;
    }

    private static function fail($message) {
        update_option(self::ERROR, array('message' => $message, 'at' => time()), false);
        return false;
    }

    // Shown with the refresh problems: the reviews are in the old tables and widgets read the new, empty ones until this works.
    public static function problem() {
        $error = get_option(self::ERROR);
        return is_array($error) && !self::done() ? (string) $error['message'] : '';
    }

    // Removes the copies the plugin was built on, for a site that no longer has the original plugin. Returns the tables dropped.
    public static function drop_legacy() {
        return !self::done() ? 0 : self::drop_legacy_forced();
    }

    // The same without needing the copy to be done: on uninstall with "remove all data", when nothing is wanted back.
    public static function drop_legacy_forced() {
        global $wpdb;
        if (Migration::original_installed()) {
            return 0;
        }
        $dropped = 0;
        foreach (self::legacy() as $old) {
            if (self::exists($wpdb->prefix . $old)) {
                if ($wpdb->query('DROP TABLE ' . $wpdb->prefix . $old) !== false) {
                    $dropped++;
                }
            }
        }
        return $dropped;
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange
