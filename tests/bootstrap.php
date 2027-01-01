<?php
// Minimal WordPress stand-ins so the plugin classes load without a WordPress install.
// wp_remote_get / wp_remote_post record their calls, and tests set $GLOBALS['grw_test_response'] to fake an answer.

define('ABSPATH', __DIR__ . '/');
if (!defined('MB_IN_BYTES')) define('MB_IN_BYTES', 1048576);
define('RSGP_VERSION', '1.2.0');
define('RSGP_SCHEMA_VERSION', '7.2');
define('RSGP_PLUGIN_PATH', dirname(__DIR__) . '/');
define('RSGP_PLUGIN_URL', 'https://example.org/wp-content/plugins/appsunder-reviews-for-google-places');
define('RSGP_ASSETS_URL', RSGP_PLUGIN_URL . '/assets/');
define('RSGP_GOOGLE_BIZ', RSGP_ASSETS_URL . 'img/gmblogo.svg');
define('RSGP_GOOGLE_PLACE_API', 'https://maps.googleapis.com/maps/api/place/');
define('RSGP_GOOGLE_PLACE_API_NEW', 'https://places.googleapis.com/v1/places/');

$GLOBALS['grw_options'] = array();
$GLOBALS['grw_http_calls'] = array();
$GLOBALS['grw_test_response'] = array('code' => 200, 'body' => '{}');

function __($text) { return $text; }
function check_admin_referer($action, $field = '_wpnonce') { if (!isset($_POST[$field]) || $_POST[$field] !== 'ok') { throw new RuntimeException("bad nonce $field"); } return 1; }
function wp_json_encode($v, $f = 0, $d = 512) { return json_encode($v, $f, $d); }
function wp_rand($min = 0, $max = 0) { return random_int($min, $max); }
function home_url($path = '') { return 'https://example.com' . $path; }
function trailingslashit($s) { return rtrim($s, '/') . '/'; }
function get_option($name, $default = false) { return array_key_exists($name, $GLOBALS['grw_options']) ? $GLOBALS['grw_options'][$name] : $default; }
function update_option($name, $value) { $GLOBALS['grw_options'][$name] = $value; return true; }
function add_option($name, $value = '', $deprecated = '', $autoload = 'yes') { if (array_key_exists($name, $GLOBALS['grw_options'])) { return false; } $GLOBALS['grw_options'][$name] = $value; $GLOBALS['grw_autoload_seen'][$name] = $autoload; return true; }
function wp_next_scheduled($hook) { return $hook === 'grw_revupd_schedule' ? 1790000000 : false; }
function wp_clear_scheduled_hook($hook) { $GLOBALS['grw_cleared'][] = $hook; return 1; }
function delete_option($name) { unset($GLOBALS['grw_options'][$name]); return true; }
function is_wp_error($thing) { return false; }
function wp_remote_get($url, $args = array()) {
    $GLOBALS['grw_http_calls'][] = array('method' => 'GET', 'url' => $url, 'args' => $args);
    return $GLOBALS['grw_test_response'];
}
function wp_remote_post($url, $args = array()) {
    $GLOBALS['grw_http_calls'][] = array('method' => 'POST', 'url' => $url, 'args' => $args);
    return $GLOBALS['grw_test_response'];
}
function wp_remote_retrieve_body($res) { return isset($res['body']) ? $res['body'] : ''; }
function wp_remote_retrieve_response_code($res) { return isset($res['code']) ? $res['code'] : 0; }
function wp_remote_retrieve_response_message($res) { return ''; }
function wp_upload_dir() { return array('path' => sys_get_temp_dir(), 'url' => 'https://example.com/uploads', 'error' => false); }

spl_autoload_register(function ($class) {
    $prefix = 'RSGP\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $parts = explode('\\', substr($class, strlen($prefix)));
    $name = 'class-' . str_replace('_', '-', strtolower(array_pop($parts))) . '.php';
    $dir = RSGP_PLUGIN_PATH;
    foreach ($parts as $part) {
        $dir .= str_replace('_', '-', strtolower($part)) . '/';
    }
    if (is_file($dir . $name)) {
        require_once $dir . $name;
    }
});

// Parent classes the plugin extends; the tests only need them to exist.
class WP_Widget {}
