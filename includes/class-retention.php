<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own tables: table names come from $wpdb->prefix and constants, every value goes through a placeholder

namespace RSGP\Includes;

use RSGP\Includes\Core\Database;
use RSGP\Includes\Core\Google_Dao;

if (!defined('ABSPATH')) {
    exit;
}

// An owner-set limit on how long a review is kept after Google last returned it. Off by default.
//
// Google only returns a handful of reviews per place, so the plugin collects more over time than any one answer holds. A review that
// Google still returns is stamped "seen" on every refresh and never ages out; one it no longer returns keeps its old stamp and goes
// once it is older than the limit. Nothing is removed unless the places were fetched from Google recently, so an outage cannot age
// every review at once.
class Retention {

    const OPTION = 'rsgp_retention_months';

    const COLUMN_OPTION = 'rsgp_seen_column';

    const MIN_MONTHS = 3;

    const MAX_MONTHS = 120;

    const BATCH = 100;

    // The places must have been fetched this recently for anything to be removed on their behalf.
    const FRESH_DAYS = 7;

    public static function months() {
        $m = (int) get_option(self::OPTION, 0);
        return $m >= self::MIN_MONTHS ? min($m, self::MAX_MONTHS) : 0;
    }

    // The "seen" column is added the first time it is needed, so an upgrade needs no schema version of its own. Reviews stored before it
    // existed count as seen now.
    public static function ready() {
        global $wpdb;
        if (get_option(self::COLUMN_OPTION) === '1') {
            return true;
        }
        $table = $wpdb->prefix . Database::REVIEW_TABLE;
        if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
            return false;
        }
        if (!in_array('seen', $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0), true)) {
            if ($wpdb->query("ALTER TABLE {$table} ADD seen INTEGER") === false) {
                return false;
            }
        }
        // Run until it works: readiness is only recorded once every old review has a time.
        if ($wpdb->query($wpdb->prepare("UPDATE {$table} SET seen = %d WHERE seen IS NULL", time())) === false) {
            return false;
        }
        update_option(self::COLUMN_OPTION, '1', false);
        return true;
    }

    // The reviews that are old enough to go, with their columns, at most one batch.
    public function expired($now = null) {
        global $wpdb;
        $months = self::months();
        if ($months === 0 || !self::ready()) {
            return array();
        }
        $now    = $now === null ? time() : (int) $now;
        $cutoff = $now - $months * 30 * DAY_IN_SECONDS;
        $fresh  = ($now - self::FRESH_DAYS * DAY_IN_SECONDS) * 1000;
        return (array) $wpdb->get_results($wpdb->prepare(
            'SELECT r.* FROM ' . $wpdb->prefix . Database::REVIEW_TABLE . ' r INNER JOIN ' . $wpdb->prefix . Database::BUSINESS_TABLE .
            ' p ON p.id = r.google_place_id WHERE r.seen IS NOT NULL AND r.seen < %d AND p.updated > %d ORDER BY r.seen LIMIT %d',
            $cutoff, $fresh, self::BATCH
        ));
    }

    // Removes one batch by the same path as the privacy eraser, so files, texts and caches go with the rows. Returns how many went.
    public function prune(Google_Dao $dao) {
        global $wpdb;
        // A review stored while the column was being added has no time yet: it counts as seen now, so it can age out later.
        if (self::months() > 0 && self::ready()) {
            $wpdb->query($wpdb->prepare('UPDATE ' . $wpdb->prefix . Database::REVIEW_TABLE . ' SET seen = %d WHERE seen IS NULL', time()));
        }
        $rows = $this->expired();
        if (!$rows) {
            return 0;
        }
        $res = (new Privacy($dao))->remove($rows);
        return $res['removed'];
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
