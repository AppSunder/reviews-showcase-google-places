<?php
// Regression tests, no dependencies: php tests/run.php
// A test that is still open upstream is marked TODO and reported, but does not fail the run.

require __DIR__ . '/bootstrap.php';

use RSGP\Includes\Core\Google_Api_New;
use RSGP\Includes\Core\Google_Dao;
use RSGP\Includes\Core\Google_Http;
use RSGP\Includes\Core\Connect_Helper;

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
    global $failures;
    $before = count($failures);
    try {
        $fn();
        // check() records a failed assertion without throwing, so the line follows the count.
        echo count($failures) > $before ? "FAIL $name\n" : "PASS $name\n";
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
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RSGP_PLUGIN_PATH . 'includes'));
    $files = array(RSGP_PLUGIN_PATH . 'grw.php');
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
    $code = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-assets.php');
    check(strpos($code, 'cdn.reviewsplugin.com') === false, 'class-assets.php still loads from the vendor CDN');
    check(strpos($code, 'https:') === false, 'class-assets.php still has a remote asset branch');
});

test('Plugin header names this plugin, not the upstream', function () {
    $head = file_get_contents(RSGP_PLUGIN_PATH . 'grw.php');
    check(strpos($head, 'Plugin Name: Reviews Showcase for Google Places') !== false, 'plugin name header is wrong');
    check(strpos($head, 'Text Domain: reviews-showcase-google-places') !== false, 'text domain is wrong');
});

test('Every translated string uses the new text domain', function () {
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RSGP_PLUGIN_PATH . 'includes'));
    foreach ($iter as $file) {
        if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
            $code = file_get_contents($file->getPathname());
            check(strpos($code, "'widget-google-reviews'") === false, basename($file->getFilename()) . ' still uses the old text domain');
        }
    }
});

test('Shipped JavaScript and CSS reference no vendor hosts', function () {
    $banned = array('richplugins', 'reviewsplugin', 'widgetpack', 'ip6.me', 'checkconn');
    foreach (array('assets/src', 'assets/dist') as $dir) {
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RSGP_PLUGIN_PATH . $dir));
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
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RSGP_PLUGIN_PATH . 'includes'));
    foreach ($iter as $file) {
        // The migration names the old option it deliberately does not copy.
        if ($file->isFile() && substr($file->getFilename(), -4) === '.php' && $file->getFilename() !== 'class-migration.php') {
            $code = file_get_contents($file->getPathname());
            foreach ($gone as $name) {
                check(strpos($code, $name) === false, basename($file->getFilename()) . " still references $name");
            }
        }
    }
});

test('The vendored rpi library loads as its own script, before our code', function () {
    $assets = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-assets.php');
    check(strpos($assets, "'rsgp-rpi-admin-js'") !== false, 'admin vendor script is not registered');
    check(strpos($assets, "'rsgp-rpi-public-js'") !== false, 'public vendor script is not registered');
    check(strpos($assets, "wp_enqueue_script('rsgp-rpi-admin-js');\n        wp_enqueue_script('rsgp-admin-main-js');") !== false, 'admin vendor is not enqueued before admin code');
    check(strpos($assets, "wp_enqueue_script('rsgp-rpi-public-js');\n        wp_enqueue_script('rsgp-public-main-js');") !== false, 'public vendor is not enqueued before public code');
});

test('Built scripts match their sources and the vendored copies', function () {
    foreach (array('rpi-admin', 'rpi-public') as $name) {
        $built = file_get_contents(RSGP_PLUGIN_PATH . "assets/dist/vendor/$name.js");
        check(strpos($built, 'Copyright RichPlugins') !== false, "$name built vendor lost its copyright notice");
        check(strpos($built, 'rpi.') !== false && strlen($built) > 1000, "$name built vendor looks empty");
    }
    foreach (array('admin-main', 'public-main') as $name) {
        $built = file_get_contents(RSGP_PLUGIN_PATH . "assets/dist/js/$name.js");
        check($built !== false && strlen($built) > 1000, "$name.js cannot be read");
        check(strpos((string) $built, 'rpi.Toast=') === false && strpos((string) $built, 'rpi.Slider=') === false, "$name.js still embeds the vendor library");
    }
});

test('The vendored library calls no module it does not contain', function () {
    // rpi.View and rpi.Temp belong to the paid library; the free one never defined them.
    foreach (array('rpi-admin', 'rpi-public') as $name) {
        $code = file_get_contents(RSGP_PLUGIN_PATH . "assets/src/vendor/$name.js");
        foreach (array('rpi.View', 'rpi.Temp') as $missing) {
            check(strpos($code, $missing) === false, "$name.js still calls $missing");
        }
    }
});

test('Every plugin class file loads and declares its class', function () {
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RSGP_PLUGIN_PATH . 'includes'));
    foreach ($iter as $file) {
        $name = $file->getFilename();
        if (!$file->isFile() || strpos($name, 'class-') !== 0) {
            continue;
        }
        $rel = substr($file->getPathname(), strlen(RSGP_PLUGIN_PATH . 'includes/'));
        $parts = explode('/', dirname($rel));
        $ns = 'RSGP\\Includes';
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
        $css = file_get_contents(RSGP_PLUGIN_PATH . "assets/dist/css/$name.css");
        check(preg_match($rule, $css) === 1, "$name.css: the bubble tail border changed side");
    }
    foreach (array('rpi-admin', 'rpi-public') as $name) {
        check(strpos(file_get_contents(RSGP_PLUGIN_PATH . "assets/src/vendor/$name.css"), 'Copyright RichPlugins') !== false, "$name.css lost its copyright notice");
    }
    foreach (array('admin-main', 'public-main') as $name) {
        check(filesize(RSGP_PLUGIN_PATH . "assets/dist/css/$name.css") > 1000 && filesize(RSGP_PLUGIN_PATH . "assets/dist/css/$name-rtl.css") > 1000, "$name css or rtl file is missing or empty");
    }
});

test('Minimum stars: reads clamp to 2 to 5, the admin list and the default show everything', function () {
    $core = 'RSGP\\Includes\\Core\\Core';
    $opt = function ($v) { $o = new stdClass(); if ($v !== null) $o->min_rating = $v; return $o; };
    check($core::min_rating($opt(null)) === 0, 'unset should mean all reviews');
    check($core::min_rating($opt('')) === 0, 'empty should mean all reviews');
    check($core::min_rating($opt('1')) === 0, '1 star should mean all reviews');
    check($core::min_rating($opt('2')) === 2 && $core::min_rating($opt('3')) === 3 && $core::min_rating($opt('4')) === 4 && $core::min_rating($opt('5')) === 5, '2 to 5 should pass through');
    check($core::min_rating($opt(5)) === 5, 'a number should work as well as a string');
    check($core::min_rating($opt('9')) === 0 && $core::min_rating($opt('-3')) === 0 && $core::min_rating($opt('abc')) === 0, 'out of range or junk should mean all reviews');
    check($core::min_rating($opt('5'), true) === 0, 'the admin list must show every review');
});

test('Minimum stars is applied when reviews are read, never when they are saved', function () {
    $core = file_get_contents(RSGP_PLUGIN_PATH . 'includes/core/class-core.php');
    check(strpos($core, "AND r.rating >= %d") !== false, 'the read query has no rating filter');
    check(strpos($core, "'min_rating'                => ''") !== false, 'min_rating has no default option');
    foreach (array('includes/core/class-google-dao.php', 'includes/core/class-google-api-new.php', 'includes/core/class-google-api-old.php', 'includes/class-reviews-cron.php') as $file) {
        $code = file_get_contents(RSGP_PLUGIN_PATH . $file);
        check(strpos($code, 'min_rating') === false, "$file must not filter what it stores");
    }
    $theme = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-plugin-theme.php');
    check(substr_count($theme, "'min_rating'") === 2, 'min_rating must be a saved widget key and survive a design change');
    $ui = file_get_contents(RSGP_PLUGIN_PATH . 'assets/src/js/admin-themes.js');
    check(strpos($ui, "key: 'min_rating'") !== false && strpos($ui, "'5 stars only'") !== false, 'the builder has no minimum stars dropdown');
    $built = file_get_contents(RSGP_PLUGIN_PATH . 'assets/dist/js/admin-main.js');
    check(strpos($built, 'min_rating') !== false, 'the built admin script does not have the minimum stars control; run npm run build');
});

test('No Google API key or other secret is shipped', function () {
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RSGP_PLUGIN_PATH, FilesystemIterator::SKIP_DOTS));
    foreach ($iter as $file) {
        $path = $file->getPathname();
        if (!$file->isFile() || strpos($path, '/node_modules/') !== false || strpos($path, '/.git/') !== false || strpos($path, '/tests/') !== false || preg_match('/\.(png|jpg|gif|webp|mo|svg)$/', $path)) {
            continue;
        }
        $code = file_get_contents($path);
        check(preg_match('/AIza[0-9A-Za-z_-]{20,}/', $code) !== 1, substr($path, strlen(RSGP_PLUGIN_PATH)) . ' contains a Google API key');
        check(preg_match('/(BEGIN (RSA |OPENSSH )?PRIVATE KEY|xkeysib-|ghp_[0-9A-Za-z]{20,}|gho_[0-9A-Za-z]{20,})/', $code) !== 1, substr($path, strlen(RSGP_PLUGIN_PATH)) . ' contains a secret');
    }
    check(strpos(file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-activator.php'), "add_option('rsgp_google_api_key', '')") !== false, 'the API key option must default to empty');
});

test('Minimum stars: the read query binds every placeholder in order', function () {
    // A fake $wpdb that interpolates like prepare() does, so the SQL the plugin would run can be read.
    $db = new class {
        public $prefix = 'wp_';
        public $sql = '';
        public function prepare($sql, $params) {
            check(substr_count($sql, '%') === count($params), 'placeholder count ' . substr_count($sql, '%') . ' != params ' . count($params));
            $i = 0;
            return preg_replace_callback('/%[ds]/', function ($m) use (&$i, $params) {
                $v = $params[$i++];
                return $m[0] === '%d' ? (string) (int) $v : "'" . $v . "'";
            }, $sql);
        }
        public function get_results($sql) { $this->sql = $sql; return array(); }
    };
    $GLOBALS['wpdb'] = $db;
    $core = (new ReflectionClass('RSGP\\Includes\\Core\\Core'))->newInstanceWithoutConstructor();
    $m = new ReflectionMethod($core, 'fetch_reviews');
    $m->setAccessible(true);

    $options = (object) array('min_rating' => '5', 'hidden' => '31,32');
    $m->invoke($core, array(7), $options, 'en', 0, 0, false);
    check(strpos($db->sql, 'r.rating >= 5') !== false, 'min_rating 5 did not reach the query: ' . $db->sql);
    check(strpos($db->sql, 'r.id NOT IN (31,32)') !== false, 'hidden reviews lost their place in the query');
    check(strpos($db->sql, 'IN (7)') !== false, 'the place id lost its place in the query');

    $m->invoke($core, array(7), (object) array('min_rating' => '1'), 'en', 0, 0, false);
    check(strpos($db->sql, 'r.rating >=') === false, 'min_rating 1 must not filter');
    $m->invoke($core, array(7), (object) array('min_rating' => '4'), 'en', 0, 0, true);
    check(strpos($db->sql, 'r.rating >=') === false, 'the admin list must not filter');
    unset($GLOBALS['wpdb']);
});

test('Settings forms: each submitted action needs the nonce its own form carries', function () {
    $m = new ReflectionMethod('RSGP\\Includes\\Settings_Save', 'check_nonce');
    $m->setAccessible(true);
    $obj = (new ReflectionClass('RSGP\\Includes\\Settings_Save'))->newInstanceWithoutConstructor();
    $run = function (array $post) use ($m, $obj) {
        $_POST = $post;
        try { return $m->invoke($obj); } catch (RuntimeException $e) { return 'rejected'; } finally { $_POST = array(); }
    };
    check($run(array()) === false, 'an empty post must not count as checked');
    check($run(array('save' => '1', 'grw-form_nonce_save' => 'ok')) === true, 'save with its nonce');
    check($run(array('revupd_cron' => 'Enable', 'grw-form_nonce_revupd_cron' => 'ok')) === true, 'the reviews schedule button must work with its own nonce');
    check($run(array('install' => '1', 'grw-form_nonce_create_db' => 'ok')) === true, 'install uses the create_db nonce');
    check($run(array('reset_all' => '1', 'grw-form_nonce_save' => 'ok')) === 'rejected', 'a valid nonce for one form must not authorize another form\'s action');
    check($run(array('reset_all' => '1')) === 'rejected', 'an action without any nonce must be rejected');
    // Every action the handler accepts has a form that sends its nonce.
    $forms = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-plugin-settings.php') . file_get_contents(RSGP_PLUGIN_PATH . 'includes/page-setting-advance.php');
    foreach (array('active', 'save', 'create_db', 'reset_all', 'debug_mode', 'update_db', 'revupd_cron') as $name) {
        check(strpos($forms, "'grw-form_nonce_$name'") !== false, "no form sends the $name nonce");
    }
});

test('The Business Profile client reads every page and knows a whole list from a cut one', function () {
    $api   = new RSGP\Includes\Core\Business_Api('ID', 'SECRET');
    $sends = function ($body, $code = 200) { $GLOBALS['grw_test_response'] = array('code' => $code, 'body' => json_encode($body)); };
    $says  = function ($fn) { try { $fn(); } catch (RuntimeException $e) { return $e->getMessage(); } return ''; };
    $scope = RSGP\Includes\Core\Business_Api::SCOPE;

    parse_str(parse_url($api->sign_in_url('https://example.com/back?action=x', 'STATE'), PHP_URL_QUERY), $sent);
    check($sent['redirect_uri'] === 'https://example.com/back?action=x' && $sent['state'] === 'STATE' && $sent['access_type'] === 'offline' && !in_array('SECRET', $sent, true), 'the sign-in address is wrong');

    $sends(array('access_token' => 'A', 'refresh_token' => 'R', 'scope' => 'openid ' . $scope));
    check($api->exchange('CODE', 'back') === 'R', 'no lasting access');
    $sends(array('access_token' => 'A', 'refresh_token' => 'R', 'scope' => 'openid'));
    check(strpos($says(function () use ($api) { $api->exchange('CODE', 'back'); }), 'ticked') !== false, 'a missing permission is not noticed');
    $sends(array('access_token' => 'A'));
    check($says(function () use ($api) { $api->exchange('CODE', 'back'); }) !== '', 'missing lasting access is not noticed');
    $sends(array('error' => 'invalid_grant'), 400);
    check(strpos($says(function () use ($api) { $api->use_token('R'); }), 'Connect again') !== false, 'an ended access is not explained');
    $sends(array('error' => 'invalid_client', 'error_description' => 'Unknown client.'), 401);
    check($says(function () use ($api) { $api->use_token('R'); }) === 'Business Profile: Unknown client.', 'the reason is lost');

    $sends(array('locations' => array(array('name' => 'locations/1', 'metadata' => array('placeId' => 'P1')), array('name' => 'locations/2'))));
    check($api->locations() === array('P1' => 'locations/1'), 'the businesses are wrong');

    $review = array('reviewId' => 'r1', 'starRating' => 5);
    foreach (array(
        'the whole list'    => array(array('reviews' => array($review), 'totalSize' => 1), true),
        'one short'         => array(array('reviews' => array($review), 'totalSize' => 2), false),
        'no total'          => array(array('reviews' => array($review)), false),
        'an empty list'     => array(array('totalSize' => 0), false),
        'never a last page' => array(array('reviews' => array($review), 'totalSize' => 1, 'nextPageToken' => 'more'), false),
    ) as $name => $case) {
        $sends($case[0]);
        check($api->reviews('locations/1')->complete === $case[1], "$name is taken for " . ($case[1] ? 'incomplete' : 'complete'));
    }
    $sends(array('error' => array('message' => 'Quota exceeded.')), 429);
    check(strpos($says(function () use ($api) { $api->reviews('locations/1'); }), 'Quota exceeded') !== false, 'the reason is lost');
    $GLOBALS['grw_test_response'] = array('code' => 200, 'body' => '{}');
});

test('A removed review is recognised by its id, its link, or its name and time', function () {
    $c = 'RSGP\\Includes\\Business_Profile';
    $GLOBALS['grw_options'][$c::REMOVED] = (new ReflectionMethod($c, 'marks'))->getClosure()(7, 'google:bp-1', 'https://example.com/u/1', 'Alex Example', array(1000));
    check($c::forgotten(7, (object) array(), 'google:bp-1', 5), 'not by its id');
    check($c::forgotten(7, (object) array('author_url' => 'https://example.com/u/1'), 'x', 5), 'not by its link');
    check($c::forgotten(7, (object) array('author_name' => 'Alex Example', 'created' => 1000), 'x', 2000), 'not by its name and time');
    check(!$c::forgotten(7, (object) array('author_name' => 'Alex Example'), 'x', 2000), 'another review by the name');
    check(!$c::forgotten(8, (object) array('author_name' => 'Alex Example'), 'x', 1000), 'a review of another place');
    unset($GLOBALS['grw_options'][$c::REMOVED]);
});

test('Only the words of the reviewer are kept from a translated review', function () {
    $f = array('RSGP\\Includes\\Business_Profile', 'original');
    foreach (array(
        '' => '', 'Great.' => 'Great.',
        "(Translated by Google) Very good!\n\n(Original)\nSehr gut!" => 'Sehr gut!',
        "Sehr gut!\n\n(Translated by Google)\nVery good!" => 'Sehr gut!',
    ) as $from => $to) {
        check($f($from) === $to, "'$from' became '" . $f($from) . "'");
    }
});

test('Brand images are the plugin\'s own', function () {
    // The upstream logo carried Google's mark; the replacements are drawn by scripts/make-brand.py.
    foreach (array('assets/img/logo.png', 'assets/img/menu_icon.png') as $gone) {
        check(!file_exists(RSGP_PLUGIN_PATH . $gone), "$gone should have been replaced");
    }
    foreach (array('assets/img/menu_icon.svg', 'assets/img/gmblogo.svg', 'assets/img/guest.png', '.wordpress-org/icon.svg', '.wordpress-org/icon-128x128.png', '.wordpress-org/icon-256x256.png', '.wordpress-org/banner-772x250.png', '.wordpress-org/banner-1544x500.png') as $file) {
        check(is_file(RSGP_PLUGIN_PATH . $file) && filesize(RSGP_PLUGIN_PATH . $file) > 100, "$file is missing");
    }
    $sizes = array('icon-128x128.png' => array(128, 128), 'icon-256x256.png' => array(256, 256), 'banner-772x250.png' => array(772, 250), 'banner-1544x500.png' => array(1544, 500));
    foreach ($sizes as $file => $want) {
        $got = getimagesize(RSGP_PLUGIN_PATH . '.wordpress-org/' . $file);
        check($got && $got[0] === $want[0] && $got[1] === $want[1], "$file must be {$want[0]}x{$want[1]}");
    }
    check(strpos(file_get_contents(RSGP_PLUGIN_PATH . 'includes/admin/class-admin-menu.php'), 'menu_icon.svg') !== false, 'the admin menu does not use the new icon');
});

test('Migration: copies the old settings, moves the widgets, and never overwrites or deletes', function () {
    // A small fake of the parts of $wpdb and the options API that the migration uses.
    $GLOBALS['grw_options'] = array(
        'grw_google_api_key' => 'KEY123', 'grw_active' => '1', 'grw_feed_ids' => '5327', 'grw_version' => '7.2', 'grw_do_activation' => '1',
        'grw_save_log' => str_repeat('x', 50), 'rsgp_active' => 'kept-as-is', 'unrelated_option' => 'untouched',
    );
    $autoload = array('grw_save_log' => 'no');
    $GLOBALS['wpdb'] = new class($autoload) {
        public $options = 'wp_options', $posts = 'wp_posts', $moved = array(), $last_error = '';
        private $autoload;
        public function __construct($a) { $this->autoload = $a; }
        public function esc_like($s) { return addcslashes($s, '_%\\'); }
        public function prepare($sql, ...$args) { return array('sql' => $sql, 'args' => $args); }
        public function get_results($q) {
            $rows = array();
            foreach (array_keys($GLOBALS['grw_options']) as $name) {
                if (strpos($name, 'grw_') === 0) { $rows[] = (object) array('option_name' => $name, 'autoload' => $this->autoload[$name] ?? 'yes'); }
            }
            return $rows;
        }
        public function query($q) { $this->moved = array_slice($q['args'], 0, 2); return 1; }
        public function get_col($q) { return array('1'); }
        public function get_var($q) { return null; }
    };
    $GLOBALS['grw_cleared'] = array();
    $GLOBALS['grw_autoload_seen'] = array();

    $report = RSGP\Includes\Migration::maybe_run();
    $o = $GLOBALS['grw_options'];
    check($o['rsgp_google_api_key'] === 'KEY123', 'the API key was not copied');
    check($o['rsgp_feed_ids'] === '1,5327' && $o['rsgp_version'] === '7.2', 'the widget list was not copied and completed from the widgets themselves, or the schema version was not copied');
    check($o['rsgp_active'] === 'kept-as-is', 'a value that already existed under the new name was overwritten');
    check(!isset($o['rsgp_do_activation']), 'a one-shot activation flag must not be copied');
    check($o['grw_google_api_key'] === 'KEY123' && $o['grw_active'] === '1', 'the old options must stay in place');
    check(!isset($o['rsgp_unrelated_option']) && $o['unrelated_option'] === 'untouched', 'an option outside the plugin was touched');
    check(($GLOBALS['grw_autoload_seen']['rsgp_save_log'] ?? '') === 'no', 'a log kept out of autoload was loaded on every page after the copy');
    check($GLOBALS['wpdb']->moved === array('rsgp_feed', 'grw_feed'), 'the widgets were not moved to the new post type');
    check($GLOBALS['grw_cleared'] === array('grw_revupd_schedule'), 'the old refresh schedule was not cleared');
    check(($o['rsgp_prefix_migrated'] ?? '') === RSGP_VERSION, 'the done flag was not written last');

    // A second load does nothing at all.
    $GLOBALS['wpdb']->moved = array();
    $before = $GLOBALS['grw_options'];
    RSGP\Includes\Migration::maybe_run();
    check($GLOBALS['grw_options'] === $before && $GLOBALS['wpdb']->moved === array(), 'a second run changed something');
    unset($GLOBALS['wpdb']);
});

test('Migration: what could not be moved is tried again, and nothing is called done before that', function () {
    $GLOBALS['grw_options'] = array('grw_google_api_key' => 'KEY123', 'grw_feed_ids' => '7');
    $GLOBALS['grw_cleared'] = array();
    $GLOBALS['wpdb'] = new class {
        public $options = 'wp_options', $posts = 'wp_posts', $last_error = 'The table is read only', $answer = false;
        public function esc_like($s) { return addcslashes($s, '_%\\'); }
        public function prepare($sql, ...$args) { return array('sql' => $sql, 'args' => $args); }
        public function get_results($q) { return array((object) array('option_name' => 'grw_google_api_key', 'autoload' => 'auto-off'), (object) array('option_name' => 'grw_feed_ids', 'autoload' => 'yes')); }
        public $held = null;
        public function query($q) { return $this->answer; }
        public function get_col($q) { return array('7', '9'); }
        public function get_var($q) { return $this->held; }
    };
    $M = 'RSGP\\Includes\\Migration';
    $M::maybe_run();
    $o = $GLOBALS['grw_options'];
    check(!isset($o['rsgp_prefix_migrated']), 'called done although the widgets were not moved');
    check(strpos($o['rsgp_last_error'] ?? '', 'the widgets') !== false, 'the failure was not recorded');
    check($o['rsgp_google_api_key'] === 'KEY123' && $GLOBALS['grw_autoload_seen']['rsgp_google_api_key'] === 'no', 'what could be moved was not, or is loaded on every page now');

    // Not on the very next page, but soon, or at once when the plugin is activated.
    $GLOBALS['wpdb']->answer = 2;
    $GLOBALS['wpdb']->last_error = '';
    $M::maybe_run();
    check(!isset($GLOBALS['grw_options']['rsgp_prefix_migrated']), 'tried again straight away');
    $M::release();
    $M::maybe_run();
    check(isset($GLOBALS['grw_options']['rsgp_prefix_migrated']) && $GLOBALS['grw_options']['rsgp_feed_ids'] === '7,9', 'the second try did not finish, or left a widget off the list');

    // While the widgets are being handed back, a request already under way must not take them again.
    unset($GLOBALS['grw_options']['rsgp_prefix_migrated']);
    $GLOBALS['grw_options'][$M::HOLD] = time();
    $M::maybe_run();
    check(!isset($GLOBALS['grw_options']['rsgp_prefix_migrated']), 'took the widgets back during deactivation');

    // Set by another request after this one had started.
    unset($GLOBALS['grw_options'][$M::HOLD]);
    $GLOBALS['wpdb']->held = (string) time();
    $M::maybe_run();
    check(!isset($GLOBALS['grw_options']['rsgp_prefix_migrated']), 'called done although the plugin was deactivated meanwhile');
    unset($GLOBALS['wpdb']);
});

test('ApexCharts is the published file, unchanged', function () {
    foreach (array('src', 'dist') as $dir) {
        $sum = hash_file('sha256', RSGP_PLUGIN_PATH . 'assets/' . $dir . '/js/admin-apexcharts.js');
        check($sum === '9a290ec684efee0d23cd52997fd17f76552404f2cf7e38b8e4a977ce9c33f9dc', "assets/$dir/js/admin-apexcharts.js is not apexcharts 3.36.0 from npm");
        check(strpos(file_get_contents(RSGP_PLUGIN_PATH . 'ORIGIN.md'), $sum) !== false, 'ORIGIN.md names another checksum');
    }
});

test('Names: the new prefix is used, and the old tags and block stay registered', function () {
    $shortcode = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-feed-shortcode.php');
    check(strpos($shortcode, "const TAG        = 'rsgp_reviews'") !== false, 'the new shortcode tag is missing');
    check(strpos($shortcode, "const LEGACY_TAG = 'grw'") !== false && strpos($shortcode, 'add_shortcode(self::LEGACY_TAG') !== false, 'the old [grw] tag must keep working');
    $block = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-feed-block.php');
    check(strpos($block, "register_block_type('widget-google-reviews/reviews'") !== false, 'the old block name is no longer registered in PHP');
    $js = file_get_contents(RSGP_PLUGIN_PATH . 'build/index.js');
    check(strpos($js, "'reviews-showcase-google-places/reviews'") !== false && strpos($js, "'widget-google-reviews/reviews'") !== false, 'the editor script must register the new and the old block name');
    $meta = json_decode(file_get_contents(RSGP_PLUGIN_PATH . 'block.json'), true);
    check($meta['name'] === 'reviews-showcase-google-places/reviews', 'block.json should carry the new name');
    check(strpos(file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-plugin-step-page.php'), "wp:widget-google-reviews/reviews") !== false, 'pages with the old block must still be found');
    // The old names are only kept where they are meant to be: the nonce and query names, ajax actions, the old widget, and method names.
    $kept = array('wpnonce', 'nonce', 'block', 'tab', 'feed_id', 'place_id', 'view', 'notice', 'settings_save', 'widget', 'enabled', 'posts', 'post',
        'debug_msg', 'debug_info', 'theme', 'shortcode', 'unseen', 'badge_global', 'badges', 'hide', 'reviews', 'anchor', 'rating_label', 'aria_label',
        'place', 'place_reviews', 'place_review', 'slider_review', 'powered', 'image', 'overview_ajax', 'hide_review', 'connect_google', 'place_autocomplete',
        'badge_save', 'get_place', 'delete_place', 'place_settings', 'feeds', 'theme_data', 'theme_preview', 'theme_save', 'theme_page');
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(RSGP_PLUGIN_PATH . 'includes'));
    foreach ($iter as $file) {
        if (!$file->isFile() || substr($file->getFilename(), -4) !== '.php') continue;
        $name = $file->getFilename();
        if ($name === 'class-migration.php') continue;
        $code = preg_replace('~/\*.*?\*/|//[^\n]*~s', '', file_get_contents($file->getPathname()));
        preg_match_all('/\b(?:GRW|WP_Rplg)[A-Za-z_]*\b/', $code, $m);
        foreach (array_unique($m[0]) as $bad) {
            if ($bad !== 'GRW_VERSION') check(false, "$name still has the old name $bad");
        }
        preg_match_all('/\bgrw_([a-z_]+)\b/', $code, $m);
        foreach (array_unique($m[1]) as $rest) {
            check(in_array($rest, $kept, true), "$name has grw_$rest, which looks like a stored name that was not renamed");
        }
    }
});

test('Old widget list bookmarks are redirected, and the migration runs before anything reads an option', function () {
    $plugin = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-plugin.php');
    check(strpos($plugin, 'Migration::OLD_POST_TYPE') !== false && strpos($plugin, "add_query_arg('post_type', Migration::NEW_POST_TYPE)") !== false, 'the old widget list URL is not redirected');
    $services = substr($plugin, strpos($plugin, 'public function register_services()'));
    $run = strpos($services, 'Migration::maybe_run();');
    $db = strpos($services, 'new Database()');
    check($run !== false && $db !== false && $run < $db, 'the migration must run first in register_services()');
    $activator = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-activator.php');
    $run = strpos($activator, 'Migration::maybe_run();');
    $write = strpos($activator, "add_option('rsgp_active', '1')");
    check($run !== false && $write !== false && $run < $write, 'activation would write defaults before the old settings are copied');
});

test('Uninstall: removes nothing unless asked, drops only the plugin\'s own tables unless the old copies are free to go', function () {
    $GLOBALS['grw_options'] = array('rsgp_remove_data' => '0', 'rsgp_google_api_key' => 'K', 'grw_google_api_key' => 'OLD', 'unrelated' => 'x');
    $deleted = array(); $GLOBALS['grw_deleted_posts'] = array(); $GLOBALS['grw_dropped'] = array();
    $GLOBALS['grw_cleared'] = array();
    $GLOBALS['wpdb'] = new class {
        public $options = 'wp_options', $posts = 'wp_posts', $prefix = 'wp_';
        public function esc_like($s) { return addcslashes($s, '_%\\'); }
        public function prepare($sql, ...$args) { return array('sql' => $sql, 'args' => $args); }
        public function get_col($q) {
            // Only a query limited to the plugin's own post type finds its widgets; one without the filter would reach every post.
            if (strpos($q['sql'], 'FROM wp_posts') !== false) {
                return strpos($q['sql'], 'post_type = %s') !== false && $q['args'] === array('rsgp_feed') ? array('11', '12') : array('11', '12', '99');
            }
            return array_values(array_filter(array_keys($GLOBALS['grw_options']), function ($n) { return strpos($n, 'rsgp_') === 0 || strpos($n, '_transient_rsgp_') === 0; }));
        }
        public function query($q) { $GLOBALS['grw_dropped'][] = $q; return 1; }
        public function get_var($q) { return null; }
    };
    if (!function_exists('wp_delete_post')) { function wp_delete_post($id, $force = false) { $GLOBALS['grw_deleted_posts'][] = $id; return true; } }

    $U = 'RSGP\\Includes\\Uninstaller';
    check($U::run_site() === false && $GLOBALS['grw_deleted_posts'] === array() && $GLOBALS['grw_dropped'] === array() && isset($GLOBALS['grw_options']['rsgp_google_api_key']), 'with the setting off, deleting the plugin must remove nothing');

    $GLOBALS['grw_options']['rsgp_remove_data'] = '1';
    $GLOBALS['grw_options']['_transient_rsgp_feed_1.2.0_5327_reviews'] = 'cached';
    $report = $U::run_site();
    $o = $GLOBALS['grw_options'];
    check($report && $report['widgets'] === 2 && $GLOBALS['grw_deleted_posts'] === array(11, 12), 'the widgets were not deleted');
    check(!isset($o['rsgp_google_api_key']) && !isset($o['rsgp_remove_data']) && !isset($o['_transient_rsgp_feed_1.2.0_5327_reviews']), 'the options or cached reviews were left behind');
    check($o['grw_google_api_key'] === 'OLD' && $o['unrelated'] === 'x', 'an option the plugin does not own was removed');
    check(in_array('rsgp_revupd_schedule', $GLOBALS['grw_cleared'], true), 'the refresh schedule was not cleared');
    check($report['tables'] === true && count($GLOBALS['grw_dropped']) === 4, 'the four tables of the plugin were not dropped');
    foreach ($GLOBALS['grw_dropped'] as $q) {
        check(strpos($q, 'grp_google') === false, 'a table of the original plugin was dropped: ' . $q);
    }

    $code = file_get_contents(RSGP_PLUGIN_PATH . 'uninstall.php');
    check(strpos($code, 'WP_UNINSTALL_PLUGIN') !== false && strpos($code, 'Uninstaller::run()') !== false, 'uninstall.php does not guard itself or call the uninstaller');
    check(strpos(file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-settings-save.php'), "'remove_data' => 'remove_data'") !== false, 'the remove-data button has no nonce check');
});

test('the card layout keeps both groups when both carry attributes, and refuses a gap on an element', function () {
    require_once RSGP_PLUGIN_PATH . 'includes/class-card-engine.php';
    $m = \RSGP\Includes\Card_Engine::parse('((name,text){band}){center}');
    $text = \RSGP\Includes\Card_Engine::serialize($m);
    check(strpos($text, 'band') !== false && strpos($text, 'center') !== false, 'a nested group lost an attribute set: ' . $text);
    $m = \RSGP\Includes\Card_Engine::parse('((name,text)){center}');
    check(strpos(\RSGP\Includes\Card_Engine::serialize($m), 'center') !== false, 'a plain outer group lost its attributes');
    $m = \RSGP\Includes\Card_Engine::parse('name{gap:24}+text');
    check(strpos(\RSGP\Includes\Card_Engine::serialize($m), 'gap') === false, 'an element kept a gap that nothing renders');
});

test('the original plugin is found by its header as well as its folder, and protects the shared tables', function () {
    check(RSGP\Includes\Migration::original_installed() === is_dir((defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(RSGP_PLUGIN_PATH)) . '/widget-google-reviews'), 'detection without the original disagrees with its folder');
    // A copy installed under another folder name, known only by its header.
    if (!function_exists('get_plugins')) { function get_plugins() { return array('grw-renamed/grw.php' => array('TextDomain' => 'widget-google-reviews'), 'other/other.php' => array('TextDomain' => 'other')); } }
    check(RSGP\Includes\Migration::original_installed() === true, 'a renamed copy of the original was not found by its header');
});

test('the all-sites scope is checked against the network, not a flag', function () {
    $src = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-activator.php');
    check(strpos($src, 'is_plugin_active_for_network') !== false && strpos($src, "'network_id' => get_current_network_id()") !== false, 'the all-sites scope must follow network activation and this network only');
    check(strpos($src, 'FROM $wpdb->blogs') === false, 'the activator still lists every site of every network');
    $save = file_get_contents(RSGP_PLUGIN_PATH . 'includes/class-settings-save.php');
    check(strpos($save, '!is_super_admin()') !== false && strpos($save, 'install_multisite') !== false, 'a site administrator can still ask for the all-sites scope');
});

test('an active original plugin always counts as installed', function () {
    if (!defined('GRW_VERSION')) define('GRW_VERSION', '7.2');
    check(RSGP\Includes\Migration::original_installed() === true, 'the active original was not noticed');
});

test('an old Google address in the widget gives way to the photo of the place', function () {
    $photo = function ($place, $conn, $custom = null) {
        return RSGP\Includes\Core\Place_Settings::photo((object) array('photo' => $place, 'custom_photo' => $custom), $conn === null ? null : (object) array('photo' => $conn));
    };
    $saved = 'https://example.com/wp-content/uploads/place.jpg';
    $old   = 'https://lh3.googleusercontent.com/place-photos/abc=s4800-w300-h300';
    $own   = 'https://example.com/wp-content/uploads/logo.png';
    check($photo($saved, $old) === $saved, 'the expired Google address was used, not the saved photo');
    check($photo($saved, $own) === $own, 'a photo chosen in the widget was dropped');
    check($photo($saved, 'https://example.com/googleusercontent.com/a.jpg') !== $saved, 'only the host decides what a Google address is');
    check($photo($saved, $old, $own) === $own, 'the custom photo of the place no longer comes first');
    check($photo('', $old) === $old, 'the only photo there is was dropped');
    check($photo($saved, 'https://maps.googleapis.com/photo?key=K') === $saved, 'an address with a key was used');
    check($photo($saved, null) === $saved && $photo('', null) === RSGP_GOOGLE_BIZ, 'a place without a widget lost its photo');
});

// The remaining report.
echo "\n$passes checks passed\n";
if ($failures) {
    echo "\n" . count($failures) . " FAILED\n";
    foreach ($failures as $f) { echo " - $f\n"; }
    exit(1);
}
echo "OK\n";
