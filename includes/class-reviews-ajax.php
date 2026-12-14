<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- a public, read-only request for a published widget's reviews

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;

class Reviews_Ajax {

    private $core;
    private $view;
    private $feed_deserializer;

    public function __construct(Feed_Deserializer $feed_deserializer, Core $core, View $view) {
        $this->feed_deserializer = $feed_deserializer;
        $this->core              = $core;
        $this->view              = $view;
    }

    public function register() {
        add_action('wp_ajax_grw_reviews', array($this, 'reviews'));
        add_action('wp_ajax_nopriv_grw_reviews', array($this, 'reviews'));
    }

    public function reviews() {
        if (get_option('rsgp_active') === '0') {
            wp_die('', '', 404);
        }
        // WP_Query drops a non-positive p and would answer with an arbitrary feed instead of nothing.
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $feed = $id > 0 ? $this->feed_deserializer->get_feed($id) : null;
        if (!$feed) {
            wp_die('', '', 404);
        }
        $data = $this->core->get_reviews($feed);
        // A badge shortcode with a keyword shows only matching reviews, and its popup keeps that narrowing.
        $kw = isset($_GET['kw']) ? trim(wp_strip_all_tags(wp_unslash($_GET['kw']))) /* not sanitize_text_field, which would strip an encoded %20 the shortcode keeps */ : '';
        if ($kw !== '') {
            $data['reviews'] = Core::match_keywords($data['reviews'], $kw, isset($_GET['min']) ? (int) $_GET['min'] : 3);
        }
        if (!$this->view->badge_popup($data['reviews'], $data['options'])) {
            wp_die('', '', 404);
        }
        $this->view->render_popup($data['reviews'], $data['options']);
        wp_die();
    }
}

// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
