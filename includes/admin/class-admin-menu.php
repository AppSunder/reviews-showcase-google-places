<?php

namespace RSGP\Includes\Admin;

use RSGP\Includes\Post_Types;

class Admin_Menu {

    public function __construct() {

    }

    public function register() {
        add_action('admin_menu', array($this, 'add_page'), 9);
        add_action('admin_menu', array($this, 'add_subpages'));
        add_filter('submenu_file', array($this, 'remove_submenu_pages'));
        add_filter('admin_body_class', array($this, 'add_admin_body_class'));
    }

    public function add_page() {
        // Editors see the menu for the Widgets list (its own capability); the pages are for administrators.
        add_menu_page(
            'Google Reviews Plugin',
            'Google Reviews',
            'edit_others_posts',
            'grw',
            '',
            // A one-colour SVG as a data URI: WordPress paints it to match the admin colour scheme.
            'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents(RSGP_PLUGIN_PATH . 'assets/img/menu_icon.svg')), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the data URI is the format WordPress asks for in a menu icon, from a file shipped with the plugin
            25
        );

        $overview_page = new Admin_Page(
            'grw',
            'Overview',
            'Overview',
            'manage_options',
            'grw'
        );
        $overview_page->add_page();

        $places_page = new Admin_Page(
            'grw',
            'Places',
            'Places',
            'manage_options',
            'grw-places'
        );
        $places_page->add_page();

        $badge_page = new Admin_Page(
            'grw',
            'Badges',
            'Badges',
            'manage_options',
            'grw-badge'
        );
        $badge_page->add_page();

        $widget_page = new Admin_Page(
            'grw',
            __('Create Widget', 'reviews-showcase-google-places'),
            __('Create Widget', 'reviews-showcase-google-places'),
            'manage_options',
            'grw-widget'
        );
        $widget_page->add_page();
    }

    // Screen ids are toplevel_page_grw, google-reviews_page_grw-*, edit-rsgp_feed, rsgp_feed.
    public static function is_plugin_screen($screen_id) {
        return (bool) preg_match('/(^|[_-])grw([_-]|$)/', (string) $screen_id) || in_array($screen_id, array('edit-rsgp_feed', 'rsgp_feed'), true);
    }

    public function add_subpages() {
        // Registered so that Plugin_Theme::redirect can run: WordPress denies an unregistered page before admin_init.
        $builder_page = new Admin_Page(
            'grw',
            'Reviews Builder',
            'Builder',
            'manage_options',
            'grw-builder'
        );
        $builder_page->add_page();

        $setting_page = new Admin_Page(
            'grw',
            'Settings',
            'Settings',
            'manage_options',
            'grw-settings'
        );
        $setting_page->add_page();

        $support_page = new Admin_Page(
            'grw',
            'Support',
            'Support',
            'manage_options',
            'grw-support'
        );
        $support_page->add_page();
    }

    public function remove_submenu_pages($submenu_file) {
        global $plugin_page;

        $hidden_pages = array(
            'grw-builder',
            'grw-badge',
            'grw-widget',
        );

        if ($plugin_page && in_array($plugin_page, $hidden_pages)) {
            $submenu_file = 'edit.php?post_type=' . Post_Types::FEED_POST_TYPE;
        }

        foreach ($hidden_pages as $page) {
            remove_submenu_page('grw', $page);
        }
        // For an Editor the first page under the menu is the Widgets list, so WordPress put a link to Overview before it; Overview is not theirs.
        if (!current_user_can('manage_options')) {
            remove_submenu_page('grw', 'grw');
        }

        return $submenu_file;
    }

    public function add_admin_body_class($classes) {
        $current_screen = get_current_screen();

        if (!empty($current_screen) && self::is_plugin_screen($current_screen->id)) {
            $classes .= ' grw-admin ';
        }
        return $classes;
    }

}
