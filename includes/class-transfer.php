<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own tables: table names come from $wpdb->prefix and constants, every value goes through a placeholder

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Database;

if (!defined('ABSPATH')) {
    exit;
}

// Takes the stored places and reviews out as one JSON file and puts them back, here or on another site. Google hands out only a few
// reviews at a time, so the ones collected over the years exist nowhere else.
//
// An import only adds: what the site already has stays as it is, so the same file can be imported twice. Nothing in the file depends on
// row ids. The Google key and the widgets are not part of it.
class Transfer {

    const FORMAT  = 'rsgp-reviews';

    const VERSION = 1;

    const PLACE_COLUMNS = array('place_id', 'name', 'photo', 'icon', 'address', 'rating', 'url', 'map_url', 'website', 'review_count', 'updated', 'refresh', 'local_img', 'custom_photo');

    const REVIEW_COLUMNS = array('review_id', 'rating', 'text', 'time', 'url', 'language', 'author_name', 'author_url', 'profile_photo_url', 'provider', 'images', 'reply', 'reply_time', 'hide');

    public function register() {
        add_action('admin_post_rsgp_export_reviews', array($this, 'download'));
        add_action('admin_post_rsgp_import_reviews', array($this, 'upload'));
    }

    // ---------------------------------------------------------------- Out

    // Throws when anything could not be read: a copy with a part missing would look like a good one.
    public function export() {
        if (!Table_Migration::done()) {
            throw new \RuntimeException('the reviews are still being moved to the plugin\'s own tables, try again in a few minutes');
        }
        $reviews = $stats = $texts = array();
        foreach ($this->read('review_id, lang, text', Database::TEXT_TABLE) as $t) {
            $texts[$t['review_id']][$t['lang']] = (string) $t['text'];
        }
        foreach ($this->read('*', Database::REVIEW_TABLE) as $r) {
            // Google allows these to be kept for 30 days only, so they do not go into a file. The other site can read them itself.
            if (strpos($r['review_id'], Business_Profile::PREFIX) === 0) continue;
            $row = $this->pick($r, self::REVIEW_COLUMNS);
            $row['profile_photo_url'] = $this->without_key($row['profile_photo_url']);
            $row['images'] = $this->images((string) $row['images']);
            $row['texts']  = (object) (isset($texts[$r['review_id']]) ? $texts[$r['review_id']] : array());
            $reviews[$r['google_place_id']][] = $row;
        }
        foreach ($this->read('*', Database::STATS_TABLE) as $s) {
            $stats[$s['google_place_id']][] = $this->pick($s, array('time', 'rating', 'review_count'));
        }
        $places = array();
        foreach ($this->read('*', Database::BUSINESS_TABLE) as $b) {
            $place = $this->pick($b, self::PLACE_COLUMNS);
            $place['photo'] = $this->without_key($place['photo']);
            $place['reviews'] = isset($reviews[$b['id']]) ? $reviews[$b['id']] : array();
            $place['stats']   = isset($stats[$b['id']]) ? $stats[$b['id']] : array();
            $places[] = $place;
        }
        return array(
            'format'   => self::FORMAT,
            'version'  => self::VERSION,
            'plugin'   => RSGP_VERSION,
            'site'     => home_url('/'),
            'exported' => gmdate('c'),
            'places'   => $places,
        );
    }

    private function read($columns, $table) {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT ' . $columns . ' FROM ' . $wpdb->prefix . $table . ' ORDER BY id', ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) {
            throw new \RuntimeException(esc_html('the table ' . $table . ' could not be read: ' . $wpdb->last_error));
        }
        return $rows;
    }

    public function download() {
        $this->allow('rsgp_export_reviews');

        $data = null;
        try {
            $data = $this->export();
        } catch (\Throwable $e) {
            $this->back('error', 'The reviews could not be exported: ' . $e->getMessage() . '.');
        }
        $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!$json) {
            $this->back('error', 'The reviews could not be exported: ' . json_last_error_msg() . '.');
        }
        $host = preg_replace('/[^a-z0-9.-]/i', '', (string) wp_parse_url(home_url(), PHP_URL_HOST));
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="google-reviews-' . $host . '-' . wp_date('Y-m-d') . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON file sent as a download, not a page
        exit;
    }

    // ---------------------------------------------------------------- In

    // Adds what the site does not have. Returns the counts, or a WP_Error.
    public function import($data) {
        global $wpdb;

        if (!is_array($data) || !isset($data['format'], $data['version'], $data['places']) || $data['format'] !== self::FORMAT || !is_array($data['places'])) {
            return new \WP_Error('rsgp_format', 'This is not a reviews file exported by this plugin.');
        }
        if ((int) $data['version'] > self::VERSION) {
            return new \WP_Error('rsgp_version', 'This file was exported by a newer version of the plugin. Update the plugin first.');
        }
        if (!Table_Migration::done()) {
            return new \WP_Error('rsgp_tables', 'The reviews are still being moved to the plugin\'s own tables. Try again in a few minutes.');
        }

        // All or nothing, where the tables support it; where they do not, importing the file again adds only the rest.
        $wpdb->query('START TRANSACTION');
        try {
            $count = array('places' => 0, 'added' => 0, 'kept' => 0, 'skipped' => 0);
            foreach ($data['places'] as $place) {
                $this->import_place($place, $count);
            }
            if ($wpdb->query('COMMIT') === false) {
                throw new \RuntimeException($wpdb->last_error);
            }
        } catch (\Throwable $e) {
            $wpdb->query('ROLLBACK');
            return new \WP_Error('rsgp_database', 'The import stopped, the database refused a row: ' . $e->getMessage() . '. Importing the file again is safe, nothing is added twice.');
        }
        return $count;
    }

    private function import_place($in, &$count) {
        global $wpdb;

        $pid  = $this->text($in, 'place_id', 80);
        $name = $this->text($in, 'name', 255);
        $rows = isset($in['reviews']) && is_array($in['reviews']) ? $in['reviews'] : array();
        if (!preg_match('/^[\w-]+$/', (string) $pid) || $name === null) {
            $count['skipped'] += count($rows);
            return;
        }

        $business = $wpdb->prefix . Database::BUSINESS_TABLE;
        $place_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $business WHERE place_id = %s", $pid));
        if (!$place_id) {
            $this->insert($business, array(
                'place_id'     => $pid,
                'name'         => $name,
                'photo'        => $this->link($in, 'photo', 255),
                'icon'         => $this->link($in, 'icon', 255),
                'address'      => $this->text($in, 'address', 255),
                'rating'       => isset($in['rating']) && is_numeric($in['rating']) ? min(5, max(0, (float) $in['rating'])) : null,
                'url'          => $this->link($in, 'url', 255),
                'map_url'      => $this->link($in, 'map_url', 512),
                'website'      => $this->link($in, 'website', 255),
                'review_count' => $this->number($in, 'review_count'),
                'updated'      => $this->number($in, 'updated', PHP_INT_MAX),
                'refresh'      => $this->number($in, 'refresh', 1),
                'local_img'    => $this->number($in, 'local_img', 1),
                'custom_photo' => $this->link($in, 'custom_photo', 255),
            ));
            $place_id = (int) $wpdb->insert_id;
            $count['places']++;
        }

        // What is here already, by review and by author. The database compares without regard to case, so this does too.
        $review_table = $wpdb->prefix . Database::REVIEW_TABLE;
        $by_review = $by_author = array();
        $existing = $wpdb->get_results($wpdb->prepare("SELECT review_id, author_url FROM $review_table WHERE google_place_id = %d", $place_id));
        // Not knowing what is there already would add it twice.
        $this->must($wpdb->last_error === '');
        foreach ((array) $existing as $r) {
            $by_review[strtolower($r->review_id)] = $r->review_id;
            if ($r->author_url !== null) {
                $by_author[strtolower($r->author_url)] = $r->review_id;
            }
        }

        foreach ($rows as $row) {
            $rid    = $this->text($row, 'review_id', 80);
            $rating = $this->number($row, 'rating');
            $time   = $this->number($row, 'time');
            $author = $this->link($row, 'author_url', 127);
            // An author link that is there but not usable would make the review a nobody's, which is never shown.
            if ($rid === null || $rating < 1 || $rating > 5 || $time === null || ($author === null && !empty($row['author_url']))) {
                $count['skipped']++;
                continue;
            }
            $here = isset($by_review[strtolower($rid)]) ? $by_review[strtolower($rid)] : ($author !== null && isset($by_author[strtolower($author)]) ? $by_author[strtolower($author)] : null);
            if ($here === null) {
                $provider = $this->text($row, 'provider', 32);
                $this->insert($review_table, array(
                    'google_place_id'   => $place_id,
                    'review_id'         => $rid,
                    'rating'            => $rating,
                    'text'              => $this->text($row, 'text', 10000),
                    'time'              => $time,
                    'url'               => $this->link($row, 'url', 255),
                    'language'          => $this->lang(isset($row['language']) ? $row['language'] : null),
                    'author_name'       => $this->text($row, 'author_name', 255),
                    'author_url'        => $author,
                    'profile_photo_url' => $this->link($row, 'profile_photo_url', 255),
                    'provider'          => preg_match('/^[a-z_]+$/', (string) $provider) ? $provider : 'google',
                    'images'            => $this->images(isset($row['images']) && is_string($row['images']) ? $row['images'] : ''),
                    'reply'             => $this->text($row, 'reply', 10000),
                    'reply_time'        => $this->number($row, 'reply_time'),
                    'hide'              => empty($row['hide']) ? '' : 'y',
                    // Counted as seen now, or the retention rule could remove it at the next refresh.
                    'seen'              => time(),
                ));
                $here = $rid;
                $by_review[strtolower($rid)] = $rid;
                if ($author !== null) {
                    $by_author[strtolower($author)] = $rid;
                }
                $count['added']++;
            } else {
                $count['kept']++;
            }

            // Words in a language the site does not have yet are added to a review it does have.
            foreach (isset($row['texts']) && is_array($row['texts']) ? $row['texts'] : array() as $lang => $words) {
                $lang  = $this->lang($lang);
                $words = $this->text(array('t' => $words), 't', 10000);
                if ($lang !== null && $words !== null) {
                    $this->must($wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . $wpdb->prefix . Database::TEXT_TABLE . ' (review_id, lang, text) VALUES (%s, %s, %s)', $here, $lang, $words)));
                }
            }
        }

        // The rating history of the Overview page.
        $stats_table = $wpdb->prefix . Database::STATS_TABLE;
        $known = $wpdb->get_col($wpdb->prepare("SELECT time FROM $stats_table WHERE google_place_id = %d", $place_id));
        $this->must($wpdb->last_error === '');
        $times = array_flip(array_map('intval', $known));
        foreach (isset($in['stats']) && is_array($in['stats']) ? $in['stats'] : array() as $s) {
            $time = $this->number($s, 'time');
            if (!$time || isset($times[$time])) {
                continue;
            }
            $times[$time] = true;
            $this->insert($stats_table, array(
                'google_place_id' => $place_id,
                'time'            => $time,
                'rating'          => isset($s['rating']) && is_numeric($s['rating']) ? min(5, max(0, (float) $s['rating'])) : null,
                'review_count'    => $this->number($s, 'review_count'),
            ));
        }
    }

    public function upload() {
        $this->allow('rsgp_import_reviews');

        $file = isset($_FILES['rsgp_file']) && is_array($_FILES['rsgp_file']) ? $_FILES['rsgp_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- checked in allow(); the content is checked value by value in import()
        $code = isset($file['error']) && is_int($file['error']) ? $file['error'] : UPLOAD_ERR_NO_FILE;
        if ($code === UPLOAD_ERR_NO_FILE) {
            $this->back('error', 'Choose an exported reviews file first.');
        }
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            $this->back('error', 'The file is larger than this site accepts (' . size_format(wp_max_upload_size()) . ').');
        }
        if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $this->back('error', 'The file did not arrive. Try again.');
        }
        $done = $this->import(json_decode((string) file_get_contents($file['tmp_name']), true, 16)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded temporary file
        if (is_wp_error($done)) {
            $this->back('error', $done->get_error_message());
        }
        Core::clear_feed_cache();
        Page_Cache::purge();
        Activity_Log::add('Imported reviews from a file');
        $this->back('success', self::summary($done));
    }

    public static function summary($done) {
        $n = function ($count, $one, $many) { return number_format_i18n($count) . ' ' . ($count === 1 ? $one : $many); };
        return 'Imported ' . $n($done['added'], 'review', 'reviews') . ' and ' . $n($done['places'], 'new place', 'new places') . '. ' .
            number_format_i18n($done['kept']) . ' already here, left as they were.' .
            ($done['skipped'] ? ' ' . number_format_i18n($done['skipped']) . ' could not be read and were left out.' : '');
    }

    // ---------------------------------------------------------------- The Places page

    public function render($has_places) {
        $url = admin_url('admin-post.php');
        ?>
        <div class="grw-places-transfer">
            <h2>Export and import</h2>
            <p class="description">Google returns only a few reviews at a time, so the ones collected here cannot all be fetched again. Keep a copy, or move them to another site.</p>
            <?php if ($has_places) { ?>
            <form method="post" action="<?php echo esc_url($url); ?>">
                <input type="hidden" name="action" value="rsgp_export_reviews">
                <?php wp_nonce_field('rsgp_export_reviews', 'rsgp_nonce', false); ?>
                <p><button type="submit" class="button">Export reviews</button></p>
                <p class="description">One file with every place, review, translation and the rating history. It holds reviewers' names and photo links, so store it with care. Widgets, settings, the Google key, stored photo files and reviews read through a Google Business Profile are not in it.</p>
            </form>
            <?php } ?>
            <form method="post" action="<?php echo esc_url($url); ?>" enctype="multipart/form-data">
                <input type="hidden" name="action" value="rsgp_import_reviews">
                <?php wp_nonce_field('rsgp_import_reviews', 'rsgp_nonce', false); ?>
                <p>
                    <label class="screen-reader-text" for="rsgp-import-file">Exported reviews file</label>
                    <input type="file" id="rsgp-import-file" name="rsgp_file" accept=".json,application/json" required>
                    <button type="submit" class="button">Import reviews</button>
                </p>
                <p class="description">Adds what is missing and changes nothing that is here. A review removed since the file was made comes back.</p>
            </form>
        </div>
        <?php
    }

    // ---------------------------------------------------------------- Helpers

    private function allow($action) {
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to do this.', '', array('response' => 403));
        }
        check_admin_referer($action, 'rsgp_nonce');
    }

    private function back($type, $message) {
        update_option('rsgp_notice_type', $type);
        update_option('rsgp_notice_msg', $message);
        wp_safe_redirect(admin_url('admin.php?page=grw-places&grw_notice=custom_msg'));
        exit;
    }

    private function insert($table, $row) {
        global $wpdb;
        $this->must($wpdb->insert($table, $row));
    }

    private function must($result) {
        global $wpdb;
        if ($result === false) {
            throw new \RuntimeException(esc_html($wpdb->last_error ? $wpdb->last_error : 'a value does not fit'));
        }
    }

    private function pick($row, $columns) {
        $out = array();
        foreach ($columns as $name) {
            $out[$name] = isset($row[$name]) ? $row[$name] : null;
        }
        return $out;
    }

    private function text($row, $name, $max) {
        $value = is_array($row) && isset($row[$name]) && is_scalar($row[$name]) ? wp_check_invalid_utf8((string) $row[$name]) : '';
        return $value === '' ? null : mb_substr($value, 0, $max, 'UTF-8');
    }

    private function number($row, $name, $max = 2147483647) {
        $value = is_array($row) && isset($row[$name]) && is_numeric($row[$name]) ? (int) $row[$name] : null;
        return $value === null || $value < 0 || $value > $max ? null : $value;
    }

    // An http(s) address that fits, or nothing: half an address is of no use.
    private function link($row, $name, $max) {
        $value = $this->text($row, $name, 2000);
        $value = $value !== null && preg_match('#^https?://#i', $value) ? esc_url_raw($value, array('http', 'https')) : '';
        return $value === '' || strlen($value) > $max ? null : $this->without_key($value);
    }

    private function lang($value) {
        return is_string($value) && preg_match('/^[A-Za-z][A-Za-z-]{0,9}$/', $value) ? $value : null;
    }

    private function images($list) {
        $kept = array();
        foreach (explode(';', $list) as $url) {
            $kept[] = $this->link(array('u' => $url), 'u', 2000);
        }
        $kept = implode(';', array_filter($kept));
        return $kept === '' ? null : $kept;
    }

    // Photo addresses stored by 7.1 and older of the original plugin may carry the Google key.
    private function without_key($url) {
        return strpos((string) $url, 'key=') !== false ? null : $url;
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
