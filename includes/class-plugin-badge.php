<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- every AJAX handler calls guard() first, which checks the capability and the nonce before any value is read; the GET values only choose which admin screen to show

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Badge_Live;

// A badge is an ordinary rsgp_feed widget with view_mode 'badge', so Widgets, shortcode, block and cron need nothing of their own.
class Plugin_Badge extends Plugin_Step_Page {

    const GLOBAL_OPTION = 'rsgp_badge_id';
    const LIST_VIEW = 'badge';
    // A badge is told apart by its post_content; every writer in the plugin emits compact JSON.
    const CONTENT_MARK = '"view_mode":"badge"';

    public function register() {
        add_action('wp_ajax_grw_badge_save', array($this, 'save'));
        add_action('admin_init', array($this, 'redirect'));
        add_action('pre_get_posts', array($this, 'only_badges'));
        add_filter('posts_where', array($this, 'where'), 10, 2);
        add_filter('views_edit-' . Post_Types::FEED_POST_TYPE, array($this, 'view'));
        add_filter('display_post_states', array($this, 'post_states'), 10, 2);
        add_action('manage_posts_extra_tablenav', array($this, 'keep_view'));
        add_filter('admin_body_class', array($this, 'body_class'));
    }

    public static function is_list() {
        return $GLOBALS['pagenow'] === 'edit.php' && isset($_GET['post_type'], $_GET['grw_view'])
            && $_GET['post_type'] === Post_Types::FEED_POST_TYPE && $_GET['grw_view'] === self::LIST_VIEW;
    }

    public static function list_url() {
        return admin_url('edit.php?post_type=' . Post_Types::FEED_POST_TYPE . '&grw_view=' . self::LIST_VIEW);
    }

    // The Badges page of 7.1 is kept only for its links: bookmarks, the readme and support answers.
    public function redirect() {
        global $plugin_page;
        if ($plugin_page !== 'grw-badge') return;
        $id = isset($_GET['grw_feed_id']) ? (int) $_GET['grw_feed_id'] : 0;
        $create = admin_url('admin.php?page=grw-widget' . ($id ? '&grw_feed_id=' . $id : '&kind=badge'));
        wp_safe_redirect($id || isset($_GET['new']) || !self::count() ? $create : self::list_url());
        exit;
    }

    private static function count() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a count of this plugin's own widgets in the posts table, shown in the admin only
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash', 'auto-draft') AND post_content LIKE %s",
            Post_Types::FEED_POST_TYPE, '%' . $wpdb->esc_like(self::CONTENT_MARK) . '%'
        ));
    }

    public function view($views) {
        $n = self::count();
        if ($n || self::is_list()) {
            $views[self::LIST_VIEW] = '<a href="' . esc_url(self::list_url()) . '"' . (self::is_list() ? ' class="current" aria-current="page"' : '') . '>'
                . esc_html__('Badges', 'appsunder-reviews-for-google-places') . ' <span class="count">(' . number_format_i18n($n) . ')</span></a>';
        }
        return $views;
    }

    public function only_badges($query) {
        if (is_admin() && $query->is_main_query() && self::is_list() && $query->get('post_type') === Post_Types::FEED_POST_TYPE) {
            $query->set('grw_badges', true);
        }
    }

    public function where($where, $query) {
        if (!$query->get('grw_badges')) return $where;
        global $wpdb;
        return $where . $wpdb->prepare(" AND {$wpdb->posts}.post_content LIKE %s", '%' . $wpdb->esc_like(self::CONTENT_MARK) . '%');
    }

    public function post_states($states, $post) {
        if ($post->post_type === Post_Types::FEED_POST_TYPE && $post->post_status !== 'trash' && (int) get_option(self::GLOBAL_OPTION) === (int) $post->ID) {
            $states['grw_badge_global'] = __('Displayed on the site', 'appsunder-reviews-for-google-places');
        }
        return $states;
    }

    // The list's GET form (search, date filter, bulk actions) carries only core fields; without this it lands on Widgets.
    public function keep_view($which) {
        if ($which === 'top' && self::is_list()) {
            echo '<input type="hidden" name="grw_view" value="' . esc_attr(self::LIST_VIEW) . '">';
        }
    }

    // Every row here is a badge, so the Theme column is hidden by CSS; dropping it from the column set would
    // desync the rows Quick Edit returns over ajax, where the list is not recognisable.
    public function body_class($classes) {
        return self::is_list() ? $classes . ' grw-badges-list' : $classes;
    }

    private static function keys() {
        return array_merge(Core::badge_option_keys(), array('rating_layout', 'style_vars', 'anonym_avatar', 'theme'));
    }

    // What the badge tiles and the badge editor need beside the plugin's renders: the businesses for the "Top rated" gate, the popup.
    public function preview_data($pids, $post_id = 0) {
        if (empty($pids)) {
            return self::sample();
        }
        $data = $this->core->get_data($this->badge_content($pids, array(), $this->existing($post_id, Plugin_Theme::MODES), $this->langs()), false);
        $bizs = array();
        foreach ($data['businesses'] as $b) {
            $bizs[] = array(
                'id'       => $b->id,
                'name'     => $b->name,
                'photo'    => $b->photo,
                'url'      => $b->url,
                'provider' => 'google',
                'rating'   => $b->rating,
                'total'    => (int) $b->review_count,
            );
        }
        $summary = Badge_Live::summary($data['businesses']);
        if ($summary && $summary->provider === 'summary') {
            array_unshift($bizs, array(
                'id'       => 'summary',
                'name'     => $summary->name,
                'photo'    => $summary->photo,
                'url'      => $summary->url,
                'provider' => 'summary',
                'rating'   => $summary->rating,
                'total'    => (int) $summary->review_count,
                'wr'       => $summary->wr,
            ));
        }
        $popup = function($anonym) use ($data) {
            $data['options']->anonym_avatar = $anonym;
            ob_start();
            (new View())->render_popup($data['reviews'], $data['options']);
            return ob_get_clean();
        };
        return array(
            'bizs'         => $bizs,
            'live'         => Badge_Live::build($data['reviews']),
            'popup'        => $popup(false),
            'popup_anonym' => $popup(true),
            'sample'       => false,
        );
    }

    public static function sample() {
        $now = time();
        $recent = array();
        $phrases = array();
        $rows = array(
            array(5, 'Emma Johnson', 'Friendly staff and really quick service', 3),
            array(5, 'Liam Carter', 'Everything was clean and well organized', 6),
            array(4, 'Sofia Martinez', 'Great value, we will definitely come back', 9),
            array(5, 'Noah Williams', 'The team went out of their way to help us', 14),
            array(5, 'Olivia Brown', 'Best experience we have had in a long time', 21),
        );
        foreach ($rows as $r) {
            $recent[] = array('r' => $r[0], 'a' => $r[1], 't' => $now - $r[3] * 86400);
            $phrases[] = array('t' => $r[2], 'a' => $r[1]);
        }
        return array(
            'bizs'   => array(array('id' => 'sample', 'name' => 'Your business', 'photo' => '', 'url' => '', 'provider' => 'google', 'rating' => '4.8', 'total' => 1284)),
            'live'   => array('phrases' => $phrases, 'recent' => $recent),
            'sample' => true,
        );
    }

    // A widget saved as a slider, grid, list or rating drops that design's keys when it becomes a badge.
    private function badge_content($pids, $options, $old = null, $langs = array()) {
        $own = array_merge(self::keys(), array('view_mode'));
        if ($old && ($old['options']['view_mode'] ?? '') !== 'badge') {
            $own = array_merge($own, array_diff(Plugin_Theme::KEYS, Plugin_Theme::SETTINGS));
        }
        return $this->content($pids, $options, $old, $langs, $own, array('view_mode' => 'badge'));
    }

    public function save() {
        $this->guard();

        $pids = $this->pids();
        if (empty($pids)) {
            wp_send_json(array('status' => 'failed', 'result' => array('error_message' => 'Connect a place to publish the badge.')));
        }

        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        // A saved slider, grid, list or rating stays the same widget when it picks a badge design; not on the site until its switch says so.
        $old = $this->existing($post_id, Plugin_Theme::MODES);
        if (!$old) {
            $post_id = 0;
            $title = '';
        }

        $raw = $this->posted_options();
        $options = self::pick($raw, self::keys()) + self::values($raw, Plugin_Theme::SETTINGS);
        // A setting the editor sends replaces the stored one, cleared or not; one it does not send stays.
        foreach (Plugin_Theme::SETTINGS as $key) {
            if (array_key_exists($key, $raw)) unset($old['options'][$key]);
        }
        $content = $this->badge_content($pids, $options, $old, $this->langs());
        $post_id = $this->save_feed($post_id, $title, $content, 'badge');

        $current = (int) get_option(self::GLOBAL_OPTION);
        if (($content->options->badge_pos ?? '') === 'embed') {
            // An embed badge belongs in the page content.
            if ($current === $post_id) {
                delete_option(self::GLOBAL_OPTION);
            }
        } else if ($old && isset($_POST['global'])) {
            // Only the Publish switch posts global, so a save from a stale tab leaves the site badge alone; a new badge gets there by its switch, after this save.
            if (!empty($_POST['global']) && $_POST['global'] !== 'false' && $_POST['global'] !== '0') {
                update_option(self::GLOBAL_OPTION, $post_id);
            } else if ($current === $post_id) {
                delete_option(self::GLOBAL_OPTION);
            }
        }
        $global = (int) get_option(self::GLOBAL_OPTION) === $post_id;

        wp_send_json(array('status' => 'success', 'result' => array(
            'id'        => $post_id,
            'title'     => get_post_field('post_title', $post_id, 'raw'),
            'shortcode' => '[rsgp_reviews id=' . $post_id . ']',
            'page'      => self::page_of($post_id),
            'global'    => $global,
            'replaced'  => $global && $current && $current !== $post_id ? $current : 0,
        )));
    }
}

// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
