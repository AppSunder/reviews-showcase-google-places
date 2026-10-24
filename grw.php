<?php
/*
Plugin Name: Reviews Showcase for Google Places
Plugin URI: https://appsunder.com
Description: Instantly display Google reviews on your website to increase user confidence and sales.
Version: 7.2
Requires at least: 6.0
Requires PHP: 7.2
Author: AppSunder
Author URI: https://appsunder.com
Text Domain: reviews-showcase-google-places
Domain Path: /languages
*/

namespace WP_Rplg_Google_Reviews;

if (!defined('ABSPATH')) {
    exit;
}

require(ABSPATH . 'wp-includes/version.php');

define('GRW_VERSION'              , '7.2');
define('GRW_PLUGIN_FILE'          , __FILE__);
define('GRW_PLUGIN_PATH'          , plugin_dir_path(GRW_PLUGIN_FILE));
define('GRW_PLUGIN_URL'           , plugins_url(basename(GRW_PLUGIN_PATH), basename(__FILE__)));
define('GRW_ASSETS_URL'           , GRW_PLUGIN_URL . '/assets/');
define('GRW_GOOGLE_BIZ'           , GRW_ASSETS_URL . 'img/gmblogo.svg');
define('GRW_GOOGLE_PLACE_API'     , 'https://maps.googleapis.com/maps/api/place/');
define('GRW_GOOGLE_PLACE_API_NEW' , 'https://places.googleapis.com/v1/places/');

require_once __DIR__ . '/autoloader.php';

/*-------------------------------- Links --------------------------------*/
function grw_plugin_action_links($links, $file) {
    $plugin_file = basename(__FILE__);
    if (basename($file) == $plugin_file) {
        $settings_link = '<a href="' . admin_url('admin.php?page=grw-widget') . '">' .
                             '<span style="background-color:#fb8e28;color:#fff;font-weight:bold;padding:0px 8px 2px">' .
                                 esc_html__('Create Widget', 'reviews-showcase-google-places') .
                             '</span>' .
                         '</a>';
        array_unshift($links, $settings_link);
    }
    return $links;
}
add_filter('plugin_action_links', 'WP_Rplg_Google_Reviews\\grw_plugin_action_links', 10, 2);

/*-------------------------------- Plugin init --------------------------------*/
$grw = new Includes\Plugin();
$grw->register();

?>