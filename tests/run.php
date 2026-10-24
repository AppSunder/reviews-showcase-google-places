<?php
// Regression tests, no dependencies: php tests/run.php
// A test that is still open upstream is marked TODO and reported, but does not fail the run.

require __DIR__ . '/bootstrap.php';

use WP_Rplg_Google_Reviews\Includes\Core\Google_Api_New;
use WP_Rplg_Google_Reviews\Includes\Core\Google_Dao;
use WP_Rplg_Google_Reviews\Includes\Core\Google_Http;
use WP_Rplg_Google_Reviews\Includes\Core\Connect_Helper;

$failures = array();
$todos = array();
$passes = 0;

function check($cond, $message) {
    global $failures, $passes;
    if ($cond) { $passes++; } else { $failures[] = $message; }
}

function reset_state() {
    $GLOBALS['grw_options'] = array();
    $GLOBALS['grw_http_calls'] = array();
    $GLOBALS['grw_test_response'] = array('code' => 200, 'body' => '{}');
}

function test($name, callable $fn) {
    reset_state();
    try {
        $fn();
        echo "PASS $name\n";
    } catch (Throwable $e) {
        global $failures;
        $failures[] = "$name threw " . $e->getMessage();
        echo "FAIL $name\n";
    }
}

// Shared fakes: an unhydrated DAO, since these tests never reach the database.
function make_api_new() {
    $dao = (new ReflectionClass(Google_Dao::class))->newInstanceWithoutConstructor();
    $helper = new Connect_Helper();
    return new Google_Api_New($dao, $helper);
}

test('Google_Http sends the site address as Referer', function () {
    $args = Google_Http::args();
    check(isset($args['headers']['Referer']), 'Referer header missing');
    check($args['headers']['Referer'] === 'https://example.com/', 'Referer should be home_url with a trailing slash, got ' . ($args['headers']['Referer'] ?? 'none'));
});

test('Google_Http keeps caller headers and timeout', function () {
    $args = Google_Http::args(array('timeout' => 8, 'headers' => array('X-Goog-Api-Key' => 'k')));
    check($args['timeout'] === 8, 'caller timeout was lost');
    check($args['headers']['X-Goog-Api-Key'] === 'k', 'caller header was lost');
    check($args['headers']['Referer'] === 'https://example.com/', 'Referer was lost when headers were passed');
});

test('Places (New) request carries the Referer header', function () {
    $GLOBALS['grw_test_response'] = array('code' => 403, 'body' => '{"error":{"status":"PERMISSION_DENIED","details":[{"reason":"API_KEY_HTTP_REFERRER_BLOCKED"}]}}');
    make_api_new()->connect('ChIJ3TH9CwFZwokRIvNO1SP0WLg', 'en', 'TEST_KEY');
    check(count($GLOBALS['grw_http_calls']) >= 1, 'no HTTP request was made');
    $call = $GLOBALS['grw_http_calls'][0];
    check(strpos($call['url'], 'places.googleapis.com/v1/places/') !== false, 'wrong endpoint: ' . $call['url']);
    check(($call['args']['headers']['Referer'] ?? '') === 'https://example.com/', 'Places request sent without Referer');
});

test('Places (New) error from Google is reported, not swallowed', function () {
    $GLOBALS['grw_test_response'] = array('code' => 403, 'body' => '{"error":{"status":"PERMISSION_DENIED","message":"Requests from referer are blocked."}}');
    $out = make_api_new()->connect('ChIJ3TH9CwFZwokRIvNO1SP0WLg', 'en', 'TEST_KEY');
    check($out['status'] === 'failed', 'status should be failed');
    check(strpos($out['result']['error_message'], 'Requests from referer are blocked') !== false, 'Google error message not passed through');
    check($out['result']['denied'] === true, 'PERMISSION_DENIED should mark the key as denied');
});

test('No outgoing request goes to RichPlugins or other vendor hosts', function () {
    // Runs the whole plugin source, so a stray phone-home call in any file fails this.
    $banned = array('richplugins', 'reviewsplugin', 'widgetpack', 'ip6.me', 'checkconn', 'Rich Showcase');
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(GRW_PLUGIN_PATH . 'includes'));
    $files = array(GRW_PLUGIN_PATH . 'grw.php');
    foreach ($iter as $file) {
        if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
            $files[] = $file->getPathname();
        }
    }
    foreach ($files as $path) {
        $code = file_get_contents($path);
        foreach ($banned as $host) {
            check(strpos($code, $host) === false, basename($path) . " still references $host");
        }
    }
});

test('Shipped assets are loaded from this plugin, not a vendor CDN', function () {
    $code = file_get_contents(GRW_PLUGIN_PATH . 'includes/class-assets.php');
    check(strpos($code, 'cdn.reviewsplugin.com') === false, 'class-assets.php still loads from the vendor CDN');
    check(strpos($code, 'https:') === false, 'class-assets.php still has a remote asset branch');
});

test('Plugin header names this plugin, not the upstream', function () {
    $head = file_get_contents(GRW_PLUGIN_PATH . 'grw.php');
    check(strpos($head, 'Plugin Name: Reviews Showcase for Google Places') !== false, 'plugin name header is wrong');
    check(strpos($head, 'Text Domain: reviews-showcase-google-places') !== false, 'text domain is wrong');
});

test('Every translated string uses the new text domain', function () {
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(GRW_PLUGIN_PATH . 'includes'));
    foreach ($iter as $file) {
        if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
            $code = file_get_contents($file->getPathname());
            check(strpos($code, "'widget-google-reviews'") === false, basename($file->getFilename()) . ' still uses the old text domain');
        }
    }
});

test('Shipped JavaScript and CSS reference no vendor hosts', function () {
    $banned = array('richplugins', 'reviewsplugin', 'widgetpack', 'ip6.me', 'checkconn');
    foreach (array('assets/src', 'assets/7.2') as $dir) {
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(GRW_PLUGIN_PATH . $dir));
        foreach ($iter as $file) {
            if (!$file->isFile() || !preg_match('/\.(js|css)$/', $file->getFilename())) {
                continue;
            }
            // The vendored rpi library keeps its upstream copyright notice, which names the upstream.
            if (strpos($file->getPathname(), '/vendor/') !== false) {
                check(strpos(file_get_contents($file->getPathname()), 'Copyright RichPlugins') !== false, $file->getFilename() . ' lost its copyright notice');
                continue;
            }
            $code = file_get_contents($file->getPathname());
            // A built file may carry the vendored library's /*! copyright */ notice, which names the upstream.
            $code = preg_replace('~/\*!.*?\*/~s', '', $code);
            foreach ($banned as $host) {
                check(stripos($code, $host) === false, $dir . '/' . $file->getFilename() . " still references $host");
            }
        }
    }
});

test('Removed classes and the auth code are not referenced anywhere', function () {
    $gone = array('Admin_Rev', 'Admin_Tophead', 'Admin_Rateus_Ajax', 'Admin_Deactivate', 'grw_auth_code', 'is_playground', 'random_str');
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(GRW_PLUGIN_PATH . 'includes'));
    foreach ($iter as $file) {
        if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
            $code = file_get_contents($file->getPathname());
            foreach ($gone as $name) {
                check(strpos($code, $name) === false, basename($file->getFilename()) . " still references $name");
            }
        }
    }
});

test('The vendored rpi library loads as its own script, before our code', function () {
    $assets = file_get_contents(GRW_PLUGIN_PATH . 'includes/class-assets.php');
    check(strpos($assets, "'grw-rpi-admin-js'") !== false, 'admin vendor script is not registered');
    check(strpos($assets, "'grw-rpi-public-js'") !== false, 'public vendor script is not registered');
    check(strpos($assets, "wp_enqueue_script('grw-rpi-admin-js');\n        wp_enqueue_script('grw-admin-main-js');") !== false, 'admin vendor is not enqueued before admin code');
    check(strpos($assets, "wp_enqueue_script('grw-rpi-public-js');\n        wp_enqueue_script('grw-public-main-js');") !== false, 'public vendor is not enqueued before public code');
});

test('Built scripts match their sources and the vendored copies', function () {
    foreach (array('rpi-admin', 'rpi-public') as $name) {
        $built = file_get_contents(GRW_PLUGIN_PATH . "assets/7.2/vendor/$name.js");
        check(strpos($built, 'Copyright RichPlugins') !== false, "$name built vendor lost its copyright notice");
        check(strpos($built, 'rpi.') !== false && strlen($built) > 1000, "$name built vendor looks empty");
    }
    foreach (array('admin-main', 'public-main') as $name) {
        $built = file_get_contents(GRW_PLUGIN_PATH . "assets/7.2/js/$name.js");
        check(strpos($built, 'rpi.Toast=') === false && strpos($built, 'rpi.Slider=') === false, "$name.js still embeds the vendor library");
    }
});

test('The vendored library calls no module it does not contain', function () {
    // rpi.View and rpi.Temp belong to the paid library; the free one never defined them.
    foreach (array('rpi-admin', 'rpi-public') as $name) {
        $code = file_get_contents(GRW_PLUGIN_PATH . "assets/src/vendor/$name.js");
        foreach (array('rpi.View', 'rpi.Temp') as $missing) {
            check(strpos($code, $missing) === false, "$name.js still calls $missing");
        }
    }
});

test('Every plugin class file loads and declares its class', function () {
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(GRW_PLUGIN_PATH . 'includes'));
    foreach ($iter as $file) {
        $name = $file->getFilename();
        if (!$file->isFile() || strpos($name, 'class-') !== 0) {
            continue;
        }
        $rel = substr($file->getPathname(), strlen(GRW_PLUGIN_PATH . 'includes/'));
        $parts = explode('/', dirname($rel));
        $ns = 'WP_Rplg_Google_Reviews\\Includes';
        foreach ($parts as $part) {
            if ($part !== '.') {
                $ns .= '\\' . str_replace(' ', '_', ucwords(str_replace('-', ' ', $part)));
            }
        }
        $class = str_replace(' ', '_', ucwords(str_replace('-', ' ', substr($name, 6, -4))));
        check(class_exists($ns . '\\' . $class) || interface_exists($ns . '\\' . $class), "$rel does not declare $ns\\$class");
    }
});

test('Built stylesheets keep the right-to-left directives', function () {
    // The bubble tail is marked rtl:ignore upstream: its border sides must not flip in the RTL file.
    $rule = '/\.rpi-bubble:not\(:last-child\):after\{[^}]*border-right:/';
    foreach (array('public-main', 'public-main-rtl') as $name) {
        $css = file_get_contents(GRW_PLUGIN_PATH . "assets/7.2/css/$name.css");
        check(preg_match($rule, $css) === 1, "$name.css: the bubble tail border changed side");
    }
    foreach (array('rpi-admin', 'rpi-public') as $name) {
        check(strpos(file_get_contents(GRW_PLUGIN_PATH . "assets/src/vendor/$name.css"), 'Copyright RichPlugins') !== false, "$name.css lost its copyright notice");
    }
    foreach (array('admin-main', 'public-main') as $name) {
        check(filesize(GRW_PLUGIN_PATH . "assets/7.2/css/$name.css") > 1000 && filesize(GRW_PLUGIN_PATH . "assets/7.2/css/$name-rtl.css") > 1000, "$name css or rtl file is missing or empty");
    }
});

// The remaining report.
echo "\n$passes checks passed\n";
if ($failures) {
    echo "\n" . count($failures) . " FAILED\n";
    foreach ($failures as $f) { echo " - $f\n"; }
    exit(1);
}
echo "OK\n";
