<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- the plugin's own tables: the only text put into a query is a table name made from $wpdb->prefix and a constant, and every value goes through a placeholder

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Database;
use RSGP\Includes\Core\Google_Dao;

if (!defined('ABSPATH')) {
    exit;
}

// What the plugin keeps about the people who wrote the reviews, and how a site owner finds it, exports it and erases it.
//
// A review holds the reviewer's public Google name, profile link and photo, and what they wrote. There is no email address, so the
// WordPress export and erase tools (which start from an email) find a reviewer by the names of the WordPress account that has that
// email, and a site can add more with the rsgp_privacy_identifiers filter. The Advance tab has an exact removal by name or profile link.
class Privacy {

    const GROUP = 'reviews-showcase-google-places';

    const PAGE = 50;

    private $dao;

    public function __construct(Google_Dao $dao) {
        $this->dao = $dao;
    }

    public function register() {
        add_filter('wp_privacy_personal_data_exporters', array($this, 'add_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array($this, 'add_eraser'));
        add_action('admin_init', array($this, 'policy_text'));
    }

    public function add_exporter($exporters) {
        $exporters[self::GROUP] = array('exporter_friendly_name' => 'Google reviews shown by Reviews Showcase', 'callback' => array($this, 'export'));
        return $exporters;
    }

    public function add_eraser($erasers) {
        $erasers[self::GROUP] = array('eraser_friendly_name' => 'Google reviews shown by Reviews Showcase', 'callback' => array($this, 'erase'));
        return $erasers;
    }

    public function policy_text() {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        wp_add_privacy_policy_content('Reviews Showcase for Google Places', wp_kses_post(
            '<h2>Google reviews</h2>' .
            '<p>This site shows reviews of the business from Google. For each review the site keeps the reviewer\'s public Google name, profile link and photo, and what they wrote, in the site\'s own database and, when the option is on, uploads folder. They are collected from Google using the site owner\'s own key and kept until the site owner removes them. Reviewers can ask the site owner to export or remove them.</p>'
        ));
    }

    // The names and profile links that stand for an email address: those of the WordPress account that has it, and what a site adds.
    public function identifiers($email) {
        $names = array();
        $urls  = array();
        $user  = get_user_by('email', $email);
        if ($user) {
            $names[] = $user->display_name;
            $names[] = trim($user->first_name . ' ' . $user->last_name);
            // Google shows a reviewer as a first name and the initial of the last.
            if ($user->first_name && $user->last_name) {
                $names[] = $user->first_name . ' ' . mb_substr($user->last_name, 0, 1);
            }
        }
        $ids = apply_filters('rsgp_privacy_identifiers', array('names' => $names, 'urls' => $urls), $email);
        $out = array('names' => array(), 'urls' => array());
        foreach (array('names', 'urls') as $key) {
            foreach ((array) (isset($ids[$key]) ? $ids[$key] : array()) as $v) {
                $v = trim((string) $v);
                if ($v !== '') {
                    $out[$key][$v] = $v;
                }
            }
            $out[$key] = array_values($out[$key]);
        }
        return $out;
    }

    // The review rows of a reviewer, by exact name or profile link, with their place's name. $limit 0 is all; $offset pages through.
    public function find($ids, $limit = 0, $offset = 0) {
        global $wpdb;
        $names = isset($ids['names']) ? $ids['names'] : array();
        $urls  = isset($ids['urls']) ? $ids['urls'] : array();
        $where = array();
        $args  = array();
        if ($names) {
            $where[] = 'BINARY r.author_name IN (' . implode(',', array_fill(0, count($names), 'BINARY %s')) . ')';
            $args    = array_merge($args, $names);
        }
        if ($urls) {
            $where[] = 'BINARY r.author_url IN (' . implode(',', array_fill(0, count($urls), 'BINARY %s')) . ')';
            $args    = array_merge($args, $urls);
        }
        if (!$where) {
            return array();
        }
        $sql = 'SELECT r.*, p.name AS place_name FROM ' . $wpdb->prefix . Database::REVIEW_TABLE . ' r LEFT JOIN ' . $wpdb->prefix . Database::BUSINESS_TABLE .
            ' p ON p.id = r.google_place_id WHERE ' . implode(' OR ', $where) . ' ORDER BY r.id';
        if ($limit > 0) {
            $sql    .= ' LIMIT %d OFFSET %d';
            $args[]  = (int) $limit;
            $args[]  = (int) $offset;
        }
        return (array) $wpdb->get_results($wpdb->prepare($sql, $args));
    }

    public function export($email, $page = 1) {
        $page  = max(1, (int) $page);
        $rows  = $this->find($this->identifiers($email), self::PAGE, ($page - 1) * self::PAGE);
        $items = array();
        $texts = $this->texts($rows);
        foreach ($rows as $r) {
            $data = array(
                array('name' => 'Reviewer name', 'value' => (string) $r->author_name),
                array('name' => 'Reviewer Google profile', 'value' => (string) $r->author_url),
                array('name' => 'Reviewer photo', 'value' => (string) $r->profile_photo_url),
                array('name' => 'Business reviewed', 'value' => (string) $r->place_name),
                array('name' => 'Rating', 'value' => (string) $r->rating),
                array('name' => 'Review', 'value' => isset($texts[$r->review_id]) ? implode("\n\n", $texts[$r->review_id]) : (string) $r->text),
                array('name' => 'Written', 'value' => $r->time ? gmdate('Y-m-d H:i', (int) $r->time) . ' UTC' : ''),
                array('name' => 'Language', 'value' => (string) $r->language),
            );
            if (!empty($r->images)) {
                $data[] = array('name' => 'Review pictures', 'value' => str_replace(';', ', ', (string) $r->images));
            }
            if (!empty($r->reply)) {
                $data[] = array('name' => 'Reply from the business', 'value' => (string) $r->reply);
            }
            $items[] = array('group_id' => self::GROUP, 'group_label' => 'Google reviews', 'item_id' => 'rsgp-review-' . $r->id, 'data' => $data);
        }
        return array('data' => $items, 'done' => count($rows) < self::PAGE);
    }

    // What the reviewer wrote, by review: the text table holds it, one entry per language, the review row itself may hold none.
    private function texts($rows) {
        global $wpdb;
        $ids = array_values(array_unique(array_filter(wp_list_pluck($rows, 'review_id'))));
        $out = array();
        if (!$ids) {
            return $out;
        }
        $found = $wpdb->get_results($wpdb->prepare(
            'SELECT review_id, lang, text FROM ' . $wpdb->prefix . Database::TEXT_TABLE . ' WHERE review_id IN (' . implode(',', array_fill(0, count($ids), '%s')) . ') ORDER BY id',
            $ids
        ));
        foreach ((array) $found as $t) {
            if ((string) $t->text !== '') {
                $out[$t->review_id][] = (string) $t->text;
            }
        }
        return $out;
    }

    // Always the first page again: what was erased is gone, so the next call finds the next batch.
    public function erase($email, $page = 1) {
        $rows = $this->find($this->identifiers($email), self::PAGE, 0);
        $res  = $this->remove($rows, true);
        return array(
            'items_removed'  => $res['removed'],
            'items_retained' => $res['failed'] > 0,
            'messages'       => $res['failed'] > 0 ? array('Some Google reviews could not be removed. Try again, or remove them from Settings, Advance.') : array(),
            'done'           => count($rows) < self::PAGE || $res['removed'] === 0,
        );
    }

    // The one deletion path: files, texts, rows, then the caches that would go on showing them. $on_request: the reviewer wants it gone,
    // so a full read of the Business Profile must not bring it back.
    public function remove($rows, $on_request = false) {
        $removed = $this->dao->delete_reviews($rows);
        if ($removed > 0) {
            if ($on_request) {
                Business_Profile::forget($rows);
            }
            Activity_Log::add('Removed ' . $removed . ' stored review' . ($removed === 1 ? '' : 's'));
            Core::clear_feed_cache();
            Core::clear_old_caches();
            Page_Cache::purge();
        }
        return array('removed' => $removed, 'failed' => count($rows) - $removed);
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
