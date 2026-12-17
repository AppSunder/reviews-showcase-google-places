<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- activate-multi is WordPress's own flag on the plugins screen

namespace RSGP\Includes;

use RSGP\Includes\Admin\Admin_Menu;
use RSGP\Includes\Admin\Admin_Notice;
use RSGP\Includes\Admin\Admin_Feed_Columns;

use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Database;

use RSGP\Includes\Core\Google_Dao;
use RSGP\Includes\Core\Connect_Helper;
use RSGP\Includes\Core\Google_Api_Old;
use RSGP\Includes\Core\Google_Api_New;
use RSGP\Includes\Core\Google_Utils;
use RSGP\Includes\Core\Google_Connect;

final class Plugin {

    protected $name;
    protected $version;
    protected $activator;
    protected $deactivator;

    public function __construct() {
        $this->name = 'reviews-showcase-google-places';
        $this->version = RSGP_VERSION;
    }

    public function register() {
        register_activation_hook(RSGP_PLUGIN_FILE, array($this, 'activate'));
        register_deactivation_hook(RSGP_PLUGIN_FILE, array($this, 'deactivate'));

        add_action('init', array($this, 'init'));
        add_action('admin_init', array($this, 'admin_init'));
        add_action('plugins_loaded', array($this, 'register_services'));
        add_action('admin_notices', array($this, 'original_plugin_notice'));
    }

    // The original plugin (its constants exist only when it is running) shares the old shortcode, block and widget names with the aliases
    // kept here. This plugin leaves those names to it, and asks for one of the two to be switched off.
    public function original_plugin_notice() {
        if (!defined('GRW_VERSION') || !current_user_can('activate_plugins')) return;
        echo '<div class="notice notice-warning"><p>' . esc_html__('Reviews Showcase for Google Places and the plugin it was built from (widget-google-reviews) are both active. Please deactivate one of them: they would show the same widgets twice.', 'reviews-showcase-google-places') . '</p></div>';
    }

    public function init() {
    }

    public function admin_init() {
        // A bookmark to the widget list from before the rename: the same list, under the new post type.
        if (isset($_GET['post_type']) && $_GET['post_type'] === Migration::OLD_POST_TYPE && !post_type_exists(Migration::OLD_POST_TYPE)) {
            wp_safe_redirect(add_query_arg('post_type', Migration::NEW_POST_TYPE));
            exit;
        }

        if (wp_doing_ajax() || !get_option('rsgp_do_activation', false)) return;
        if (!current_user_can('manage_options')) {
            // The bulk activation return is not redirected, so it consumes the flag whoever lands on it.
            if (isset($_GET['activate-multi'])) delete_option('rsgp_do_activation');
            return;
        }
        delete_option('rsgp_do_activation');
        // A bulk activation lands back on its plugin list.
        if (!isset($_GET['activate-multi'])) {
            wp_safe_redirect(admin_url('admin.php?page=grw'));
            exit;
        }
    }

    public function register_services() {
        // First: everything below reads options, and activation would otherwise write empty defaults over the ones to be copied.
        Migration::maybe_run();

        // Before anything reads a table: the plugin's own tables, filled from the old ones on the first load after an update.
        Table_Migration::ensure();

        $database = new Database();

        $activator = new Activator($database);
        $activator->register();

        $assets = new Assets(RSGP_ASSETS_URL, $this->version, get_option('rsgp_debug_mode') == '1');
        $assets->register();

        $post_types = new Post_Types();
        $post_types->register();

        $feed_deserializer = new Feed_Deserializer(new \WP_Query());

        $core = new Core();

        $view = new View();

        $connect_helper = new Connect_Helper();
        $google_dao = new Google_Dao($connect_helper);

        $plugin_places = new Plugin_Places($google_dao);

        $privacy = new Privacy($google_dao);
        $privacy->register();

        $feed_page = new Feed_Page();
        $feed_page->register();

        $feed_old = new Feed_Old();

        $feed_shortcode = new Feed_Shortcode($feed_deserializer, $assets, $core, $view, $feed_old);
        $feed_shortcode->register();

        Feed_Widget::$static_feed_deserializer = $feed_deserializer;
        Feed_Widget::$static_core              = $core;
        Feed_Widget::$static_view              = $view;
        Feed_Widget::$static_assets            = $assets;
        Feed_Widget::$static_feed_old          = $feed_old;
        add_action('widgets_init', function() {
            // The classic widget keeps the original's id, so like the old shortcode and block it is left to the original while that runs.
            if (!defined('GRW_VERSION')) {
                register_widget('RSGP\Includes\Feed_Widget');
            }
        });

        $feed_block = new Feed_Block($feed_deserializer, $core, $view, $assets);
        $feed_block->register();

        $badge_global = new Badge_Global($feed_deserializer, $core, $view, $assets);
        $badge_global->register();

        $reviews_ajax = new Reviews_Ajax($feed_deserializer, $core, $view);
        $reviews_ajax->register();

        $google_api_old = new Google_Api_Old($google_dao, $connect_helper);
        $google_api_new = new Google_Api_New($google_dao, $connect_helper);
        $google_utils = new Google_Utils($google_api_old, $google_api_new, $google_dao);

        $reviews_cron = new Reviews_Cron($google_utils, $google_dao);
        $reviews_cron->register();

        // On every request: its daily removal of old reviews runs in wp-cron.php, which is not an admin page.
        $business_profile = new Business_Profile($google_dao);
        $business_profile->register();

        $this->deactivator = new Deactivator($reviews_cron);

        if (is_admin()) {
            $google_connect = new Google_Connect($google_api_old, $google_utils);

            $feed_serializer = new Feed_Serializer();

            add_action('admin_notices', array('RSGP\\Includes\\Refresh_Health', 'admin_notice'));
            add_action('admin_post_rsgp_dismiss_health', array('RSGP\\Includes\\Refresh_Health', 'dismiss'));
            add_filter('site_status_tests', array('RSGP\\Includes\\Refresh_Health', 'site_health_tests'));

            $admin_notice = new Admin_Notice();
            $admin_notice->register();

            $admin_menu = new Admin_Menu();
            $admin_menu->register();

            $admin_feed_columns = new Admin_Feed_Columns($feed_deserializer);
            $admin_feed_columns->register();

            $plugin_overview_ajax = new Plugin_Overview_Ajax($core);
            $plugin_overview = new Plugin_Overview($google_dao);
            $plugin_overview->register();

            $plugin_places->register();

            $plugin_badge = new Plugin_Badge($google_dao, $core, $plugin_places, $feed_serializer, $feed_deserializer);
            $plugin_badge->register();

            $plugin_theme = new Plugin_Theme($plugin_badge, $google_dao, $core, $plugin_places, $feed_serializer, $feed_deserializer);
            $plugin_theme->register();

            $settings_save = new Settings_Save($activator, $reviews_cron);
            $settings_save->register();

            $debug_info = new Debug_Info($activator, $feed_deserializer);

            $plugin_settings = new Plugin_Settings($debug_info);
            $plugin_settings->register();

            $plugin_support = new Plugin_Support($debug_info);
            $plugin_support->register();

        }
    }

    public function activate($network_wide = false) {
        $now = time();
        update_option('rsgp_activation_time', $now);

        update_option('rsgp_is_multisite', $network_wide ? '1' : '0');
        if (!is_multisite()) {
            update_option('rsgp_is_multisite', '0');
        }

        if (!$network_wide && !(defined('WP_CLI') && WP_CLI)) add_option('rsgp_do_activation', true);

        $activator = new Activator(new Database());
        $activator->activate(is_multisite() && $network_wide);
    }

    public function deactivate($network_wide = false) {
        $this->deactivator->deactivate($network_wide);
    }
}

// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
