<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables: the only text put into a query is a table name made from $wpdb->prefix and fixed constants, and every value goes through a placeholder

namespace RSGP\Includes\Core;

use RSGP\Includes\Table_Migration;

class Google_Dao {

    private $helper;

    // What the database said when a write of the last save() failed.
    private $problem = '';

    public function __construct(Connect_Helper $helper) {
        $this->helper = $helper;
    }

    public function problem() {
        return $this->problem;
    }

    // Whether the place and every review Google sent are in the database now. The place counts as refreshed only then, so one that keeps
    // failing shows up as getting older.
    public function save($place, $local_img = true) {
        global $wpdb;

        $this->problem = '';

        // Until the old tables are copied over, nothing is written: the copy empties the new tables first, which would lose it.
        if (!\RSGP\Includes\Table_Migration::done()) {
            $this->problem = 'the old tables are still being copied';
            return false;
        }

        $log = array(round(microtime(true) * 1000));
        update_option('rsgp_last_error', '');

        $db_place_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM " . $wpdb->prefix . Database::BUSINESS_TABLE . " WHERE place_id = %s", $place->place_id
            )
        );

        // Insert or update Google place
        if ($db_place_id) {
            $this->update_place($place, $db_place_id, $local_img, $log);
        } else {
            $db_place_id = $this->insert_place($place, $local_img, $log);
        }
        $this->log_last_error($wpdb);

        // Reviews without a place would belong to nobody.
        if (!$db_place_id) {
            update_option('rsgp_save_log', implode('_', $log));
            return false;
        }

        // Insert or update Google reviews
        if (isset($place->reviews)) {

            $reviews = $place->reviews;

            foreach ($reviews as $review) {
                if (!is_object($review)) continue;

                $db_review_id = 0;

                $review->provider = empty($review->provider) ? 'google' : $review->provider;

                $rid = $this->review_id($place->place_id, $review);
                if (empty($rid) || \RSGP\Includes\Business_Profile::forgotten($db_place_id, $review, $rid, $this->review_time($review))) continue;

                $db_review_id = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id FROM " . $wpdb->prefix . Database::REVIEW_TABLE . "
                         WHERE google_place_id = %d AND provider = %s AND review_id = %s
                         LIMIT 1",
                        $db_place_id,
                        $review->provider,
                        $rid
                    )
                );

                if (empty($db_review_id)) {
                    $db_review_id = $this->old_review_id($db_place_id, $review);
                }

                // The Business Profile refresh decides per review whether its photo is copied here.
                $copy = isset($review->local_img) ? $review->local_img : ($local_img === true || $local_img == 'true');
                $author_img = null;
                if (isset($review->profile_photo_url)) {
                    if ($copy) {
                        $img_name = $place->place_id . '_' . md5($review->profile_photo_url);
                        $author_img = $this->helper->upload_image($review->profile_photo_url, $img_name);
                    } else {
                        $author_img = $review->profile_photo_url;
                    }
                }

                $images = null;
                if (isset($review->images) && count($review->images) > 0) {
                    if ($local_img === true || $local_img == 'true') {
                        $saved_imgs = [];
                        foreach ($review->images as $img) {
                            $img_name = $place->place_id . '_img_' . md5($img);
                            $saved_img = $this->helper->upload_image($img, $img_name);
                            array_push($saved_imgs, $saved_img);
                        }
                        $images = implode(';', $saved_imgs);
                    } else {
                        $images = implode(';', $review->images);
                    }
                }

                $reply = null;
                $reply_time = null;
                if (isset($review->reply) && strlen($review->reply) > 0) {
                    $reply = $review->reply;
                    $reply_time = $review->reply_time;
                }

                $review_lang = null;
                if (isset($review->language)) {
                    $review_lang = ($review->language == 'en-US' ? 'en' : $review->language);
                }

                if ($db_review_id) {
                    $this->update_review($place->place_id, $review, $review_lang, $author_img, $images, $reply, $reply_time, $db_review_id, $log);
                } else {
                    $this->insert_review($place->place_id, $review, $review_lang, $author_img, $images, $reply, $reply_time, $db_place_id, $log);
                }
                $this->log_last_error($wpdb);
            }
        }

        if ($this->problem === '') {
            $this->wrote($wpdb->update($wpdb->prefix . Database::BUSINESS_TABLE, array('updated' => round(microtime(true) * 1000)), array('id' => $db_place_id)));
        }

        update_option('rsgp_save_log', implode('_', $log));
        return $this->problem === '';
    }

    // Notes a write that failed, and passes its result on.
    private function wrote($result) {
        global $wpdb;
        if ($result === false && $this->problem === '') {
            $this->problem = $wpdb->last_error ? $wpdb->last_error : 'a write to the database failed';
        }
        return $result;
    }

    private function old_review_id($db_place_id, $review) {
        global $wpdb;

        // Read through the Business Profile, a review has an id of its own: name and time may only lead to one that was read the other way.
        if (!empty($review->created)) {
            return $this->same_review($db_place_id, $review);
        }

        $where = " WHERE";
        $where_params = array();

        if (!empty($review->author_url)) {
            $where .= " author_url = %s";
            array_push($where_params, $review->author_url);
        } else {
            $where .= " time = %d";
            array_push($where_params, $this->review_time($review));

            if (!empty($review->author_name)) {
                $where .= " AND author_name = %s";
                array_push($where_params, $review->author_name);
            }
        }

        if ($db_place_id) {
            $where .= " AND google_place_id = %d";
            array_push($where_params, $db_place_id);
        }

        $sql = "SELECT id FROM " . $wpdb->prefix . Database::REVIEW_TABLE . $where . " ORDER BY time DESC, id DESC LIMIT 1";
        $id  = $wpdb->get_var($wpdb->prepare($sql, $where_params)); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- internal table names and placeholders only
        return $id ? $id : $this->same_review($db_place_id, $review);
    }

    // The same review stored by the other way of reading: the Places API sends a profile link and no id, the Business Profile an id and no
    // link. Both send the name and the second it was written.
    private function same_review($db_place_id, $review) {
        global $wpdb;

        if (empty($review->author_name) || !$this->review_time($review)) {
            return null;
        }
        return $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE google_place_id = %d AND author_name = %s AND time IN (%d, %d) AND (review_id LIKE %s) = %d ORDER BY id DESC LIMIT 1",
            $db_place_id, $review->author_name, $this->review_time($review), empty($review->created) ? 0 : $review->created,
            $wpdb->esc_like(\RSGP\Includes\Business_Profile::PREFIX) . '%', empty($review->created) ? 1 : 0
        ));
    }

    public function insert_place($place, $local_img, &$log = []) {
        global $wpdb;

        // Insert Google place
        $pid = $place->place_id;
        $name = $place->name;
        $rating = isset($place->rating) ? $place->rating : null;
        $review_count = isset($place->user_ratings_total) ? $place->user_ratings_total : (isset($place->reviews) ? count($place->reviews) : null);
        $place->photo = $this->get_place_photo($place, $local_img);

        $atts = array(
            'place_id'     => $pid,
            'rating'       => $rating,
            'review_count' => $review_count,
            'name'         => $name,
            'photo'        => $place->photo,
            'url'          => isset($place->url) ? $place->url     : null,
            'website'      => isset($place->website) ? $place->website : null,
            'icon'         => isset($place->icon) ? $place->icon : null,
            'address'      => isset($place->formatted_address) ? $place->formatted_address : null
        );
        if (isset($place->map_url) && strlen($place->map_url) > 0) {
            $atts['map_url'] = $place->map_url;
        }

        if ($wpdb->insert($wpdb->prefix . Database::BUSINESS_TABLE, $atts) === false) {
            $error = $wpdb->last_error;
            // Another request may have added the same place since it was looked up: that row is the place, rating history included.
            $other = $wpdb->get_var($wpdb->prepare("SELECT id FROM " . $wpdb->prefix . Database::BUSINESS_TABLE . " WHERE place_id = %s", $pid));
            if (!$other) {
                $this->problem = $error ? $error : 'the place could not be added';
            }
            return (int) $other;
        }
        $db_place_id = $wpdb->insert_id;

        array_push($log, 'ip[' . $pid . ',' . $name . ',' . $rating . ',' . $review_count . ']');

        if ($rating > 0) {
            $this->insert_stats($rating, $review_count, $db_place_id);
        }

        return $db_place_id;
    }

    public function update_place($place, $db_place_id, $local_img, &$log = []) {
        global $wpdb;

        $name = empty($place->name) ? '' : $place->name;
        $rating = empty($place->rating) ? '' : $place->rating;

        // Update Google place name and rating
        $update_params = array();

        if (!empty($name)) {
            $update_params['name'] = $name;
        }
        if (!empty($rating)) {
            $update_params['rating'] = $rating;
        }

        // Update total reviews
        $review_count = isset($place->user_ratings_total) ? $place->user_ratings_total : 0;
        if ($review_count > 0) {
            $update_params['review_count'] = $review_count;
        }

        // Update business photo
        if (!empty($place->business_photo)) {
            $place->photo = $this->get_place_photo($place, $local_img);
            $update_params['photo'] = $place->photo;
        }

        // Update the map URL and the place URL
        if (isset($place->map_url) && strlen($place->map_url) > 0) {
            $update_params['map_url'] = $place->map_url;
        }
        if (isset($place->url)) {
            $update_params['url'] = $place->url;
        }

        if ($update_params) {
            $this->wrote($wpdb->update($wpdb->prefix . Database::BUSINESS_TABLE, $update_params, array('id' => $db_place_id)));
        }

        array_push($log, 'up[' . $db_place_id . ',' . $name . ',' . $rating . ',' . $review_count . ']');

        if (!empty($rating)) {
            $this->update_stats($rating, $review_count, $db_place_id);
        }
    }

    public function get_places() {
        global $wpdb;

        $reviews = " FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " r WHERE r.google_place_id = p.id";
        return $wpdb->get_results(
            "SELECT p.*, (SELECT COUNT(DISTINCT COALESCE(r.author_url, r.review_id))" . $reviews . ") AS db_review_count," .
            " (SELECT COUNT(*)" . $reviews . " AND SUBSTRING_INDEX(r.profile_photo_url, '/', 3) LIKE '%.googleusercontent.%') AS remote_photos" .
            " FROM " . $wpdb->prefix . Database::BUSINESS_TABLE . " p ORDER BY p.name ASC"
        );
    }

    public function get_place($place_id) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM " . $wpdb->prefix . Database::BUSINESS_TABLE . " WHERE place_id = %s", $place_id)
        );
    }

    // Every place in id order, starting after $id and wrapping round: the cron's queue across runs.
    public function places_from($id) {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM " . $wpdb->prefix . Database::BUSINESS_TABLE . " ORDER BY id > %d DESC, id ASC", $id)
        );
    }

    // One language per update to keep it to a single Google request: the site language when the place
    // has reviews in it, otherwise the language it was fetched in last. Other languages are left to the cron.
    public function place_lang($place) {
        $langs = $this->get_place_langs($place->id);
        $site_lang = substr(get_locale(), 0, 2);
        return (empty($langs) || in_array($site_lang, $langs, true)) ? $site_lang : $langs[0];
    }

    // Languages the reviews of a place were fetched in, most recent first. The review row only keeps
    // the language of the last fetch, so the per-language text table is the source; older rows without texts fall back.
    public function get_place_langs($db_place_id) {
        global $wpdb;

        $langs = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT t.lang FROM " . $wpdb->prefix . Database::TEXT_TABLE . " t" .
                " JOIN " . $wpdb->prefix . Database::REVIEW_TABLE . " r ON r.review_id = t.review_id" .
                " WHERE r.google_place_id = %d AND t.lang <> ''" .
                " GROUP BY t.lang ORDER BY MAX(t.id) DESC", $db_place_id
            )
        );
        if (!empty($langs)) {
            return $langs;
        }
        return $wpdb->get_col(
            $wpdb->prepare(
                "SELECT language FROM " . $wpdb->prefix . Database::REVIEW_TABLE .
                " WHERE google_place_id = %d AND language IS NOT NULL AND language <> ''" .
                " GROUP BY language ORDER BY MAX(id) DESC", $db_place_id
            )
        );
    }

    public function has_local_images($db_place_id) {
        global $wpdb;

        $base_url = wp_upload_dir(null, false)['baseurl'];
        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT 1 FROM " . $wpdb->prefix . Database::REVIEW_TABLE .
                " WHERE google_place_id = %d AND profile_photo_url LIKE %s LIMIT 1",
                $db_place_id, $wpdb->esc_like($base_url) . '%'
            )
        );
    }

    public function get_place_by_id($db_place_id) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM " . $wpdb->prefix . Database::BUSINESS_TABLE . " WHERE id = %d", $db_place_id)
        );
    }

    public function save_place_settings($db_place_id, $settings) {
        global $wpdb;

        return $wpdb->update($wpdb->prefix . Database::BUSINESS_TABLE, $settings, array('id' => $db_place_id)) !== false;
    }

    // What is stored of a place's reviews, for a comparison with Google's list. Needs the "seen" column (Retention::ready()).
    // Null when the database could not say.
    public function review_rows($db_place_id) {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, review_id, profile_photo_url, seen FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE google_place_id = %d", $db_place_id
        ));
        return $wpdb->last_error === '' ? (array) $rows : null;
    }

    // Reviews whose id starts with $prefix and that Google last sent before $time.
    public function unseen_since($prefix, $time) {
        global $wpdb;

        return (array) $wpdb->get_results($wpdb->prepare(
            "SELECT id, seen FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE review_id LIKE %s AND seen < %d", $wpdb->esc_like($prefix) . '%', $time
        ));
    }

    public function delete_place($db_place_id) {
        global $wpdb;

        $review_table = $wpdb->prefix . Database::REVIEW_TABLE;

        $place = $wpdb->get_row($wpdb->prepare("SELECT place_id, photo FROM " . $wpdb->prefix . Database::BUSINESS_TABLE . " WHERE id = %d", $db_place_id));
        $urls  = array($place ? $place->photo : '');
        foreach ($wpdb->get_results($wpdb->prepare("SELECT profile_photo_url, images FROM " . $review_table . " WHERE google_place_id = %d", $db_place_id)) as $row) {
            $urls[] = $row->profile_photo_url;
            $urls = array_merge($urls, explode(';', (string) $row->images));
        }
        // A photo that is still there keeps its rows, or nothing would say which file it was.
        if (!$this->delete_files($this->local_files($urls, $place ? $place->place_id : ''))) {
            return false;
        }
        // The business row goes last: if a step before it fails the place stays listed and the delete can be run again.
        $steps = array(
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM " . $wpdb->prefix . Database::TEXT_TABLE .
                    " WHERE review_id IN (SELECT review_id FROM " . $review_table . " WHERE google_place_id = %d)", $db_place_id
                )
            ),
            $wpdb->delete($review_table, array("google_place_id" => $db_place_id)),
            $wpdb->delete($wpdb->prefix . Database::STATS_TABLE, array("google_place_id" => $db_place_id)),
        );
        if (in_array(false, $steps, true)) {
            return false;
        }
        return $wpdb->delete($wpdb->prefix . Database::BUSINESS_TABLE, array("id" => $db_place_id)) !== false;
    }

    // Reviews by their rows (id, review_id, profile_photo_url, images): the files, then the texts, then the rows. Returns how many rows
    // went; a failed step leaves the rows in place so the same call can be made again.
    public function delete_reviews($rows) {
        // One removal at a time: two reviews sharing a photo, removed at once, would each leave the file to the other.
        $lock = Table_Migration::take('rsgp_delete', 'rsgp_delete_lock', 10);
        if ($lock === '') {
            return 0;
        }
        try {
            return $this->delete_rows($rows);
        } finally {
            Table_Migration::unlock($lock);
        }
    }

    private function delete_rows($rows) {
        global $wpdb;

        $rows = array_values((array) $rows);
        if (!$rows) {
            return 0;
        }
        $chosen = array_column($rows, null, 'id');
        $ids   = array_map('intval', wp_list_pluck($rows, 'id'));
        $marks = implode(',', array_fill(0, count($ids), '%d'));
        // As they are now: another removal may have been faster than this one's wait for the lock.
        $rows  = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE id IN ($marks)", $ids));
        // Chosen for its age, and sent by Google again since: it stays.
        $rows  = array_values(array_filter($rows, function ($row) use ($chosen) {
            return !isset($chosen[$row->id]->seen, $row->seen) || (int) $row->seen <= (int) $chosen[$row->id]->seen;
        }));
        if (!$rows) {
            return 0;
        }
        $ids   = array_map('intval', wp_list_pluck($rows, 'id'));
        $marks = implode(',', array_fill(0, count($ids), '%d'));
        $urls = array();
        foreach ($rows as $row) {
            $urls[] = $row->profile_photo_url;
            $urls   = array_merge($urls, explode(';', (string) $row->images));
        }
        // Two reviews can show the same file, and the one that stays still needs it. Only addresses in an uploads folder can be one.
        $folder = '%' . $wpdb->esc_like($this->uploads_tail()) . '%';
        $others = $wpdb->get_results($wpdb->prepare(
            "SELECT profile_photo_url, images FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE id NOT IN ($marks) AND CONCAT_WS(';', profile_photo_url, images) LIKE %s",
            array_merge($ids, array($folder))
        ));
        if ($wpdb->last_error !== '') {
            return 0;
        }
        $used = array();
        foreach ($others as $row) {
            $used[] = $row->profile_photo_url;
            $used   = array_merge($used, explode(';', (string) $row->images));
        }
        // Compared as files: one review may name it by the site's old address and the other by the new one.
        $files = array_diff($this->local_files($urls), $this->local_files($used));
        // A file that is still there keeps its rows, so the removal can be run again.
        if (!$this->delete_files($files)) {
            return 0;
        }

        $review_ids = array_values(array_unique(array_filter(array_map('strval', wp_list_pluck($rows, 'review_id')))));
        // An upgraded install can have two rows for one review_id (one per language); the texts stay while one of them does.
        if ($review_ids) {
            $kept = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT review_id FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE review_id IN (" . implode(',', array_fill(0, count($review_ids), '%s')) . ")" .
                " AND id NOT IN (" . implode(',', array_fill(0, count($ids), '%d')) . ")",
                array_merge($review_ids, $ids)
            ));
            if ($wpdb->last_error !== '') {
                return 0;
            }
            $review_ids = array_values(array_diff($review_ids, (array) $kept));
        }
        if ($review_ids) {
            $text_done = $wpdb->query($wpdb->prepare(
                "DELETE FROM " . $wpdb->prefix . Database::TEXT_TABLE . " WHERE review_id IN (" . implode(',', array_fill(0, count($review_ids), '%s')) . ")",
                $review_ids
            ));
            if ($text_done === false) {
                return 0;
            }
        }
        $done = $wpdb->query($wpdb->prepare(
            "DELETE FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE id IN (" . implode(',', array_fill(0, count($ids), '%d')) . ")",
            $ids
        ));
        return $done === false ? 0 : (int) $done;
    }

    // The files in uploads behind these addresses, only those this plugin saved. save() and Connect_Helper name a review's photo by a
    // hash and a place's by its id: an address that came in with an import may lead to a picture that is the site's own. The place id
    // before the hash is 20 characters or more, so no name a person or another program gives a picture is taken for one.
    private function local_files($urls, $place_id = '') {
        $upload_dir = wp_upload_dir(null, false);
        $tail = $this->uploads_tail();
        $base_dir = trailingslashit($upload_dir['basedir']);
        $place = $place_id === '' ? '' : sanitize_file_name($place_id . '.jpg');
        $files = array();
        foreach (array_unique(array_filter($urls)) as $url) {
            $at = $tail !== '//' ? strpos((string) wp_parse_url($url, PHP_URL_PATH), $tail) : false;
            if ($at === false) {
                continue;
            }
            $path = $base_dir . str_replace('..', '', substr((string) wp_parse_url($url, PHP_URL_PATH), $at + strlen($tail)));
            // WordPress puts a number after a name that was taken.
            $name = preg_replace('/(-\d+|_new)+\.jpg$/', '.jpg', basename($path));
            if (preg_match('/^[A-Za-z0-9_-]{20,}_(img_)?[0-9a-f]{32}\.jpg$/', $name) || ($place !== '' && ($name === $place || basename($path) === $place))) {
                $files[] = $path;
            }
        }
        return array_unique($files);
    }

    // The uploads folder by its path alone: the address before it may have changed since the file was saved, from http to https or to
    // another domain. The last two folders (wp-content/uploads, or sites/2 on a network) also survive a move out of a subfolder.
    private function uploads_tail() {
        $path = (string) wp_parse_url(wp_upload_dir(null, false)['baseurl'], PHP_URL_PATH);
        return '/' . implode('/', array_slice(array_filter(explode('/', $path), 'strlen'), -2)) . '/';
    }

    // Whether none of them is left.
    private function delete_files($files) {
        $left = false;
        foreach ($files as $path) {
            if (is_file($path)) {
                wp_delete_file($path);
                // wp_delete_file has no result on older WordPress: look.
                clearstatcache(true, $path);
                $left = $left || is_file($path);
            }
        }
        return !$left;
    }

    public function get_place_photo($place, $local_img) {
        $photo = null;
        if (!empty($place->business_photo)) {
            // The new Places API path uploads the photo before saving, so it is already local.
            if (strpos($place->business_photo, wp_upload_dir(null, false)['baseurl']) === 0) {
                $photo = $place->business_photo;
            } else if ($local_img === true || $local_img == 'true') {
                $photo = $this->helper->upload_image($place->business_photo, $place->place_id);
            } else {
                $photo = $place->business_photo;
            }
        }
        return $photo;
    }

    // A fingerprint of everything a widget can show: it differs only when a visitor would see a difference. When a place was last
    // fetched and the rating history are left out, as every refresh may touch them.
    public function shown_fingerprint() {
        global $wpdb;

        // Hidden reviews count too: an extra clear costs little, and telling which translation belongs to a hidden row risks missing one.
        $tables = array(
            Database::BUSINESS_TABLE => 'id, name, photo, custom_photo, rating, review_count, url',
            Database::REVIEW_TABLE   => 'id, rating, text, time, author_name, author_url, profile_photo_url, images, reply, reply_time, hide',
            Database::TEXT_TABLE     => 'review_id, lang, text',
        );
        $print = '';
        foreach ($tables as $table => $columns) {
            $row = $wpdb->get_row("SELECT COUNT(*) AS n, SUM(CRC32(CONCAT_WS('|', " . $columns . "))) AS s FROM " . $wpdb->prefix . $table);
            $print .= $row ? $row->n . ':' . $row->s . ';' : '?;';
        }
        return $print;
    }

    public function update_stats($rating, $review_count, $db_place_id) {
        global $wpdb;

        // Insert Google place rating stats
        $stats = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT rating, review_count FROM " . $wpdb->prefix . Database::STATS_TABLE .
                " WHERE google_place_id = %d ORDER BY id DESC LIMIT 1", $db_place_id
            )
        );
        if (count($stats) > 0) {
            if ($stats[0]->rating != $rating || ($review_count > 0 && $stats[0]->review_count != $review_count)) {
                $this->insert_stats($rating, $review_count, $db_place_id);
            }
        } else {
            $this->insert_stats($rating, $review_count, $db_place_id);
        }
    }

    public function insert_stats($rating, $review_count, $db_place_id) {
        global $wpdb;

        $this->wrote($wpdb->insert($wpdb->prefix . Database::STATS_TABLE, array(
            'google_place_id' => $db_place_id,
            'time'            => time(),
            'rating'          => $rating,
            'review_count'    => $review_count
        )));
        $this->log_last_error($wpdb);
    }

    public function update_review($pid, $review, $review_lang, $author_img, $images, $reply, $reply_time, $db_review_id, &$log = []) {
        global $wpdb;

        $update_params = array();

        $rating = empty($review->rating) ? null : $review->rating;
        $text = empty($review->text) ? null : $review->text;
        $text_size = empty($text) ? 0 : strlen($text);
        $author_name = empty($review->author_name) ? null : $review->author_name;

        $review_id = $this->review_id($pid, $review);
        if (!empty($review_id)) {
            $update_params['review_id'] = $review_id;
        }
        $bp  = \RSGP\Includes\Business_Profile::PREFIX;
        $was = $wpdb->get_row($wpdb->prepare("SELECT review_id, time FROM " . $wpdb->prefix . Database::REVIEW_TABLE . " WHERE id = %d", $db_review_id));
        $was_bp = $was && strpos($was->review_id, $bp) === 0;
        // A review that is now read the other way gets another id, and takes its words along.
        if ($was && $was->review_id !== $review_id && $was_bp !== (strpos((string) $review_id, $bp) === 0)) {
            $this->wrote($wpdb->query($wpdb->prepare("UPDATE IGNORE " . $wpdb->prefix . Database::TEXT_TABLE . " SET review_id = %s WHERE review_id = %s", $review_id, $was->review_id)));
            if ($was_bp && !empty($review->author_url)) {
                $update_params['author_url'] = $review->author_url;
            }
        }
        // The Business Profile sends the review as it is now: an edit has a new time, and words or a reply that were taken back are gone.
        if (!empty($review->created)) {
            $update_params += array('time' => $this->review_time($review), 'author_name' => $author_name, 'text' => null, 'reply' => null, 'reply_time' => null);
            if ($text === null || !$was || (int) $was->time !== $this->review_time($review)) {
                $this->wrote($wpdb->delete($wpdb->prefix . Database::TEXT_TABLE, array('review_id' => $review_id)));
            }
        }
        if (\RSGP\Includes\Retention::ready()) {
            $update_params['seen'] = time();
        }
        if (!empty($rating)) {
            $update_params['rating'] = $rating;
        }
        if ($author_img) {
            $update_params['profile_photo_url'] = $author_img;
        }
        if ($images) {
            $update_params['images'] = $images;
        }
        if ($reply) {
            $update_params['reply'] = $reply;
            $update_params['reply_time'] = $reply_time;
        }
        if (isset($review->url)) {
            $update_params['url'] = $review->url;
        }
        if (isset($review->provider)) {
            $update_params['provider'] = $review->provider;
        }

        if (!empty($update_params)) {
            $this->wrote($wpdb->update($wpdb->prefix . Database::REVIEW_TABLE, $update_params, array('id' => $db_review_id)));
        }

        $this->upsert_review_text($pid, $review, $review_lang, $text);

        array_push($log, 'ur[' . $db_review_id . ',' . $author_name . ',' . $rating . ',' . $text_size . ',' . $review_lang . ']');
    }

    public function insert_review($pid, $review, $review_lang, $author_img, $images, $reply, $reply_time, $db_place_id, &$log = []) {
        global $wpdb;

        $review_id = $this->review_id($pid, $review);
        if (empty($review_id)) return;

        $rating = empty($review->rating) ? null : $review->rating;
        $text = empty($review->text) ? null : $review->text;
        $text_size = empty($text) ? 0 : strlen($text);
        $time = $this->review_time($review);
        $author_name = empty($review->author_name) ? null : $review->author_name;

        $added = $wpdb->insert($wpdb->prefix . Database::REVIEW_TABLE, array(
            'google_place_id'   => $db_place_id,
            'review_id'         => $review_id,
            'rating'            => $rating,
            'time'              => $time,
            'language'          => $review_lang,
            'author_name'       => $author_name,
            'author_url'        => isset($review->author_url) ? $review->author_url : null,
            'profile_photo_url' => $author_img,
            'url'               => isset($review->url) ? $review->url : null,
            'provider'          => isset($review->provider) ? $review->provider : null,
            'images'            => $images,
            'reply'             => $reply,
            'reply_time'        => $reply_time
        ) + (\RSGP\Includes\Retention::ready() ? array('seen' => time()) : array()));

        if ($added === false) {
            $error = $wpdb->last_error;
            // Added by another request in the meantime, or not at all.
            $other = $this->old_review_id($db_place_id, $review);
            if ($other) {
                $this->update_review($pid, $review, $review_lang, $author_img, $images, $reply, $reply_time, $other, $log);
            } else {
                $this->problem = $this->problem !== '' ? $this->problem : ($error ? $error : 'a review could not be added');
            }
            return;
        }

        $this->upsert_review_text($pid, $review, $review_lang, $text);

        array_push($log, 'ir[' . $author_name . ',' . $rating . ',' . $text_size . ',' . $review_lang . ']');
    }

    private function upsert_review_text($pid, $review, $lang, $text) {
        global $wpdb;

        if (empty($lang) || !isset($text) || $text === '') {
            return;
        }

        $review_id = $this->review_id($pid, $review);
        if (empty($review_id)) {
            return;
        }

        $this->wrote($wpdb->query($wpdb->prepare('INSERT INTO ' . $wpdb->prefix . Database::TEXT_TABLE . ' (review_id, lang, text) ' .
            'VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE text = VALUES(text)', $review_id, $lang, $text)));

        $this->log_last_error($wpdb);
    }

    private function review_id($pid, $review) {
        if (empty($review->provider)) return;

        if (!empty($review->id)) {
            return $review->provider . ':' . $review->id;
        }

        if (empty($pid)) return;

        $time = (string)$this->review_time($review);

        return md5($review->provider . ':' . $pid . ':' . (
            empty($review->author_url)
                ? (empty($review->author_name) ? $time : $review->author_name . ':' . $time)
                : $review->author_url
        ));
    }

    private function review_time($review) {
        if (!empty($review->time)) return (int)$review->time;

        if (!empty($review->time_str)) {
            $ts = strtotime($review->time_str);
            if ($ts) return (int)$ts;
        }

        return 0;
    }

    private function log_last_error($wpdb) {
        if (!empty($wpdb->last_error)) {
            $last_error = $wpdb->last_error;
            $opt = get_option('rsgp_last_error');
            if (empty($opt)) {
                $now = floor(microtime(true) * 1000);
                $opt = $now . ': ';
            }
            update_option('rsgp_last_error', $opt . $last_error . '; ');
        }
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
