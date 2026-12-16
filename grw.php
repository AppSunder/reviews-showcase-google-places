<?php
/*
Plugin Name: Reviews Showcase for Google Places
Description: Put your Google rating and reviews on your website as a slider, grid, list or badge, using your own Google API key.
Version: 1.3.1
Requires at least: 6.0
Requires PHP: 7.2
Author: AppSunder
Author URI: https://appsunder.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: reviews-showcase-google-places
Domain Path: /languages
*/

namespace RSGP;

if (!defined('ABSPATH')) {
    exit;
}

require(ABSPATH . 'wp-includes/version.php');

define('RSGP_VERSION'              , '1.3.1');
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
function rsgp_plugin_action_links($links, $file) {
    // The whole folder/file name: the original plugin's main file is called grw.php too.
    if ($file === plugin_basename(__FILE__)) {
        $settings_link = '<a href="' . admin_url('admin.php?page=grw-widget') . '">' .
                             '<span style="background-color:#008a20;color:#fff;font-weight:bold;padding:0px 8px 2px">' .
                                 esc_html__('Create Widget', 'reviews-showcase-google-places') .
                             '</span>' .
                         '</a>';
        $own = array();
        if (current_user_can('manage_options')) {
            $own[] = $settings_link;
            $own[] = '<a href="' . esc_url(admin_url('admin.php?page=grw-settings')) . '">' . esc_html__('Settings', 'reviews-showcase-google-places') . '</a>';
        }
        $links = array_merge($own, $links);
    }
    return $links;
}
add_filter('plugin_action_links', 'RSGP\\rsgp_plugin_action_links', 10, 2);

/*-------------------------------- Plugin init --------------------------------*/
$rsgp = new Includes\Plugin();
$rsgp->register();

?>