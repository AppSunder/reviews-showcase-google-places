<?php

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;

class Feed_Block {

    static $name = 'rsgp-reviews-block';

    private $core;
    private $view;
    private $assets;
    private $feed_deserializer;

    public function __construct(Feed_Deserializer $feed_deserializer, Core $core, View $view, Assets $assets) {
        $this->core = $core;
        $this->view = $view;
        $this->assets = $assets;
        $this->feed_deserializer = $feed_deserializer;
    }

    public function register() {
        add_action('enqueue_block_editor_assets', [$this, 'enqueue_assets']);
        add_action('init', [$this, 'register_block'], 999);
        add_action('block_categories_all', [$this, 'register_category']);
        add_action('wp_ajax_grw_feeds', [$this, 'feeds']);
    }

    // The block's select re-reads the widgets (one made in another tab); for everyone who edits posts, as the block is.
    public function feeds() {
        check_ajax_referer('grw_block', 'grw_nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json(array('status' => 'failed'));
        }
        wp_send_json(array('status' => 'success', 'result' => $this->feed_deserializer->get_all_feeds_short()));
    }

    public function enqueue_assets() {
        $assets = require(RSGP_PLUGIN_PATH . 'build/index.asset.php');

        wp_register_script(
            self::$name,
            plugins_url('build/index.js', RSGP_PLUGIN_FILE),
            $assets['dependencies'],
            $this->assets->version(),
            true
        );
        wp_set_script_translations(self::$name, 'appsunder-reviews-for-google-places');

        wp_localize_script(
            self::$name,
            'rsgpBlockData',
            array(
                'feeds' => $this->feed_deserializer->get_all_feeds_short(),
                'createUrl' => admin_url('admin.php?page=grw-widget'),
                'manage' => current_user_can('manage_options'),
                // The block's old name, kept so saved pages still open in the editor; off when the original plugin is active and owns it.
                'legacy' => !defined('GRW_VERSION'),
                'ajax' => admin_url('admin-ajax.php', 'relative'),
                'nonce' => wp_create_nonce('grw_block')
            )
        );

        wp_enqueue_script(self::$name);
    }

    public function register_block() {
        register_block_type(RSGP_PLUGIN_PATH, [
            'editor_script'   => self::$name,
            'render_callback' => [$this, 'render'],
            'attributes'      => ['id' => ['type' => 'string']]
        ]);

        // Pages keep the block name they were saved with: this plugin's until 1.3.2, or the original plugin's. Both keep rendering, and
        // are left out of the inserter.
        $names = array('reviews-showcase-google-places/reviews');
        if (!defined('GRW_VERSION')) {
            $names[] = 'widget-google-reviews/reviews';
        }
        foreach ($names as $name) {
            register_block_type($name, [
                'api_version'     => 3,
                'title'           => 'Google Reviews Block',
                'category'        => 'widgets',
                'editor_script'   => self::$name,
                'render_callback' => [$this, 'render'],
                'attributes'      => ['id' => ['type' => 'string']],
                'supports'        => ['inserter' => false]
            ]);
        }
    }

    public function register_category($cats) {
        return array_merge($cats, [['slug' => 'grw', 'title' => 'Google Reviews Block']]);
    }

    public function render($atts) {
        if (get_option('rsgp_active') !== '0' && !empty($atts['id'])) {

            $feed = $this->feed_deserializer->get_feed($atts['id']);
            if (!$feed) {
                return null;
            }

            $rsgp_demand_assets = get_option('rsgp_demand_assets');
            if ($rsgp_demand_assets || $rsgp_demand_assets == 'true') {
                $this->assets->enqueue_public_styles();
                $this->assets->enqueue_public_scripts();
            }

            $data = $this->core->get_reviews($feed);
            return $this->view->render($feed->ID, $data['businesses'], $data['reviews'], $data['options']);
        }
    }
}
