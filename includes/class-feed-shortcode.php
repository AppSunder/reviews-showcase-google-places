<?php

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;

class Feed_Shortcode {

    private $core;
    private $view;
    private $assets;
    private $feed_old;
    private $feed_deserializer;

    public function __construct(Feed_Deserializer $feed_deserializer, Assets $assets, Core $core, View $view, Feed_Old $feed_old) {
        $this->feed_deserializer = $feed_deserializer;
        $this->assets            = $assets;
        $this->core              = $core;
        $this->view              = $view;
        $this->feed_old          = $feed_old;
    }

    const TAG        = 'rsgp_reviews';
    // Saved in pages, widgets and builder templates since before this plugin had its own name; it stays, for good.
    const LEGACY_TAG = 'grw';

    public function register() {
        add_shortcode(self::TAG, array($this, 'init'));
        // When the original plugin is active as well, it owns its own tag.
        add_action('init', function () {
            if (!defined('GRW_VERSION')) {
                add_shortcode(self::LEGACY_TAG, array($this, 'init'));
            }
        });
    }

    public function init($atts, $content = '', $tag = self::LEGACY_TAG) {
        if (get_option('rsgp_active') === '0') {
            return '';
        }

        if (isset($atts['place_id']) && strlen($atts['place_id']) > 0) {
            $feed = $this->feed_old->get_feed(esc_attr($atts['place_id']), $atts);

        } else {
            $atts = shortcode_atts(array('id' => 0, 'keyword' => '', 'min' => 3), $atts, $tag ?: self::TAG);
            $feed = $this->feed_deserializer->get_feed($atts['id']);

            if (!$feed) {
                return null;
            }
        }

        $rsgp_demand_assets = get_option('rsgp_demand_assets');
        if ($rsgp_demand_assets || $rsgp_demand_assets == 'true') {
            $this->assets->enqueue_public_styles();
            $this->assets->enqueue_public_scripts();
        }

        $data = $this->core->get_reviews($feed);
        // Only the shown list is narrowed: the stored copy, the header's rating and the review count stay those of the whole place.
        if (is_array($atts) && isset($atts['keyword']) && trim($atts['keyword']) !== '') {
            $min = isset($atts['min']) && is_numeric($atts['min']) ? $atts['min'] : 3;
            $data['reviews'] = Core::match_keywords($data['reviews'], $atts['keyword'], $min);
            // The badge popup asks for its reviews again, so it needs the same narrowing.
            // On a clone: with an object cache the options object is shared by later renders of this feed.
            $data['options'] = clone $data['options'];
            // Only what match_keywords reads (ten words of a hundred characters) goes into the popup URL, so it stays short.
            $words = array_slice(array_filter(array_map('trim', explode(',', (string) $atts['keyword'])), 'strlen'), 0, 10);
            $data['options']->popup_kw  = implode(',', array_map(function ($w) { return mb_substr($w, 0, 100); }, $words));
            $data['options']->popup_min = (int) $min;
        }
        return $this->view->render($feed->ID, $data['businesses'], $data['reviews'], $data['options']);
    }
}
