<?php
/*
Plugin Name: AppSunder Reviews for Google Places
Description: Put your Google rating and reviews on your website as a slider, grid, list or badge, using your own Google API key.
Version: 1.4.0
Requires at least: 6.0
Requires PHP: 7.2
Author: AppSunder
Author URI: https://appsunder.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: appsunder-reviews-for-google-places
Domain Path: /languages
*/

namespace RSGP;

if (!defined('ABSPATH')) {
    exit;
}

// Up to 1.3.2 this plugin was called Reviews Showcase for Google Places and lived in another folder, which a site sees as another plugin.
// Both keep the same settings, widgets and reviews and use the same names in PHP, so only one can run. While the earlier one is active
// this one only switches it off, without its deactivation step: the schedule and the widgets stay as they are for this one.
$rsgp_earlier = 'reviews-showcase-google-places/grw.php';
$rsgp_network = is_multisite() ? (array) get_site_option('active_sitewide_plugins', array()) : array();
if (defined('RSGP_VERSION') || ((in_array($rsgp_earlier, (array) get_option('active_plugins', array()), true) || isset($rsgp_network[$rsgp_earlier])) && file_exists(WP_PLUGIN_DIR . '/' . $rsgp_earlier))) {
    // Without a network activation of this one, an earlier one that is active for the whole network is left alone: other sites use it.
    register_activation_hook(__FILE__, function ($network_wide) use ($rsgp_earlier) {
        deactivate_plugins($rsgp_earlier, true, $network_wide ? null : false);
        update_option('rsgp_is_multisite', $network_wide ? '1' : '0');
    });
    // Activated by something that skips the activation hook.
    add_action('admin_init', function () use ($rsgp_earlier) {
        if (!wp_doing_ajax()) {
            deactivate_plugins($rsgp_earlier, true, is_plugin_active_for_network(plugin_basename(__FILE__)) ? null : false);
        }
    });
    return;
}

// Deleting the earlier one must not run its clean-up: it would stop on the classes this one has loaded, or erase the data both use.
add_action('pre_uninstall_plugin', function ($plugin) use ($rsgp_earlier) {
    if ($plugin === $rsgp_earlier) {
        wp_delete_file(WP_PLUGIN_DIR . '/' . dirname($rsgp_earlier) . '/uninstall.php');
    }
});

require(ABSPATH . 'wp-includes/version.php');

define('RSGP_VERSION'              , '1.4.0');
// The database layout the stored data is at. It is not the plugin version: upgrade steps compare against it, so it stays where the upstream left it.
define('RSGP_SCHEMA_VERSION'       , '7.2');
define('RSGP_PLUGIN_FILE'          , __FILE__);
define('RSGP_PLUGIN_PATH'          , plugin_dir_path(RSGP_PLUGIN_FILE));
define('RSGP_PLUGIN_URL'           , plugins_url(basename(RSGP_PLUGIN_PATH), basename(__FILE__)));
define('RSGP_ASSETS_URL'           , RSGP_PLUGIN_URL . '/assets/');
define('RSGP_GOOGLE_BIZ'           , RSGP_ASSETS_URL . 'img/gmblogo.svg');
define('RSGP_GOOGLE_PLACE_API'     , 'https://maps.googleapis.com/maps/api/place/');
define('RSGP_GOOGLE_PLACE_API_NEW' , 'https://places.googleapis.com/v1/places/');

require_once __DIR__ . '/autoloader.php';

/*-------------------------------- Links --------------------------------*/
// Declared here and not when the file is read: the return above has to come first.
if (!function_exists('RSGP\\rsgp_plugin_action_links')) {
    function rsgp_plugin_action_links($links, $file) {
        // The whole folder/file name: the original plugin's main file is called grw.php too.
        if ($file === plugin_basename(__FILE__)) {
            $settings_link = '<a href="' . admin_url('admin.php?page=grw-widget') . '">' .
                                 '<span style="background-color:#008a20;color:#fff;font-weight:bold;padding:0px 8px 2px">' .
                                     esc_html__('Create Widget', 'appsunder-reviews-for-google-places') .
                                 '</span>' .
                             '</a>';
            $own = array();
            if (current_user_can('manage_options')) {
                $own[] = $settings_link;
                $own[] = '<a href="' . esc_url(admin_url('admin.php?page=grw-settings')) . '">' . esc_html__('Settings', 'appsunder-reviews-for-google-places') . '</a>';
            }
            $links = array_merge($own, $links);
        }
        return $links;
    }
}
add_filter('plugin_action_links', 'RSGP\\rsgp_plugin_action_links', 10, 2);

/*-------------------------------- Plugin init --------------------------------*/
$rsgp = new Includes\Plugin();
$rsgp->register();

?>