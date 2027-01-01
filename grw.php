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
// It is known by its text domain: the folder may have been renamed, and the original plugin's main file is called grw.php too.
$rsgp_is_earlier = function ($plugin) {
    $file = WP_PLUGIN_DIR . '/' . $plugin;
    if (basename($plugin) !== 'grw.php' || $plugin === plugin_basename(__FILE__) || !is_file($file)) return false;
    $header = get_file_data($file, array('domain' => 'Text Domain'));
    return $header['domain'] === 'reviews-showcase-google-places';
};

// Deleting the earlier one must not run its clean-up: it would stop on the classes this one has loaded, or erase the data both use.
$rsgp_no_cleanup = function ($plugin) {
    global $wp_filesystem;
    $file = '/' . dirname($plugin) . '/uninstall.php';
    // While a plugin is being deleted WordPress has its own file access open, which also works where PHP may not delete files itself.
    if ($wp_filesystem instanceof \WP_Filesystem_Base && $wp_filesystem->wp_plugins_dir()) {
        $wp_filesystem->delete(untrailingslashit($wp_filesystem->wp_plugins_dir()) . $file);
    } else {
        wp_delete_file(WP_PLUGIN_DIR . $file);
    }
};

// On a network the earlier one is deleted from the network admin, where a plugin that is active on some sites only is not loaded and
// cannot step in. So its clean-up goes as soon as one site uses this plugin.
$rsgp_protect_network = function () use ($rsgp_is_earlier, $rsgp_no_cleanup) {
    if (!is_multisite()) return;
    foreach ((array) glob(WP_PLUGIN_DIR . '/*/grw.php') as $file) {
        $plugin = basename(dirname($file)) . '/grw.php';
        if ($rsgp_is_earlier($plugin)) $rsgp_no_cleanup($plugin);
    }
};
register_activation_hook(__FILE__, $rsgp_protect_network);

$rsgp_network = is_multisite() ? (array) get_site_option('active_sitewide_plugins', array()) : array();
$rsgp_earlier = array_values(array_filter(array_unique(array_merge((array) get_option('active_plugins', array()), array_keys($rsgp_network))), $rsgp_is_earlier));
if (defined('RSGP_VERSION') || $rsgp_earlier) {
    $rsgp_switch = function ($plugins, $network_wide) {
        deactivate_plugins($plugins, true, $network_wide ? null : false);
        // Pages kept by a caching plugin load their styles and scripts from the earlier one's folder.
        add_action('shutdown', function () {
            if (!class_exists('RSGP\\Includes\\Page_Cache')) {
                require_once __DIR__ . '/includes/class-page-cache.php';
            }
            Includes\Page_Cache::purge();
        }, 1);
    };
    register_activation_hook(__FILE__, function ($network_wide) use ($rsgp_earlier, $rsgp_switch) {
        $rsgp_switch($rsgp_earlier, $network_wide);
        update_option('rsgp_is_multisite', $network_wide ? '1' : '0');
    });
    // Without a network activation of this one, an earlier one that is active for the whole network is left alone: other sites use it.
    $rsgp_for_network = isset($rsgp_network[plugin_basename(__FILE__)]);
    $rsgp_ours = $rsgp_for_network ? $rsgp_earlier : array_values(array_diff($rsgp_earlier, array_keys($rsgp_network)));
    // Activated by something that skips the activation hook.
    add_action('admin_init', function () use ($rsgp_ours, $rsgp_for_network, $rsgp_switch, $rsgp_protect_network) {
        if ($rsgp_ours && !wp_doing_ajax()) {
            $rsgp_protect_network();
            $rsgp_switch($rsgp_ours, $rsgp_for_network);
        }
    });
    if (count($rsgp_ours) < count($rsgp_earlier)) {
        add_action('admin_notices', function () {
            if (!current_user_can('activate_plugins')) return;
            echo '<div class="notice notice-warning"><p>' . esc_html__('AppSunder Reviews for Google Places is not running on this site yet, because Reviews Showcase for Google Places is active for the whole network. A network administrator can activate AppSunder Reviews for Google Places for the network, which switches the other one off.', 'appsunder-reviews-for-google-places') . '</p></div>';
        });
    }
    return;
}

add_action('pre_uninstall_plugin', function ($plugin) use ($rsgp_is_earlier, $rsgp_no_cleanup) {
    if ($rsgp_is_earlier($plugin)) $rsgp_no_cleanup($plugin);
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