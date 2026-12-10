<?php
// Test environment only, loaded as a must-use plugin. It answers for Google with the saved responses in tests/fixtures/google
// and refuses every other outbound request, so no test can reach the network. Which answers it gives is set by the option
// rsgp_test_google. Never part of the shipped plugin.

add_filter('pre_http_request', function ($pre, $args, $url) {
    $GLOBALS['rsgp_fake_calls'][] = array('url' => $url, 'referer' => isset($args['headers']['Referer']) ? $args['headers']['Referer'] : '');

    $host = (string) parse_url($url, PHP_URL_HOST);
    $path = (string) parse_url($url, PHP_URL_PATH);

    if ($host !== 'maps.googleapis.com' && $host !== 'places.googleapis.com' && $host !== 'lh3.googleusercontent.com') {
        return new WP_Error('rsgp_blocked', 'Tests may not call ' . $host);
    }

    $mode = get_option('rsgp_test_google', 'normal');
    if ($mode === 'timeout') {
        return new WP_Error('http_request_failed', 'cURL error 28: Operation timed out');
    }
    if ($mode === 'server_error') {
        return rsgp_fake_response('<html><body>Internal error</body></html>', 500);
    }

    // Place and reviewer photos: a 1x1 GIF.
    if ($host === 'lh3.googleusercontent.com' || substr($path, -6) === '/photo' || substr($path, -6) === '/media') {
        return rsgp_fake_response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200);
    }

    // mode => legacy answer, Places (New) answer, Places (New) HTTP status
    $modes = array(
        'normal'     => array('legacy-details', 'new-place', 200),
        'no_reviews' => array('legacy-no-reviews', 'new-place', 200),
        'hostile'    => array('legacy-hostile', 'new-place', 200),
        'legacy_off' => array('legacy-not-enabled', 'new-place', 200),
        'billing'    => array('legacy-billing', 'new-denied', 403),
        'referrer'   => array('legacy-referrer', 'new-referrer', 403),
        'quota'      => array('legacy-quota', 'new-quota', 429),
    );
    if (!isset($modes[$mode])) {
        return new WP_Error('rsgp_unknown_mode', 'Unknown test mode ' . $mode);
    }
    $new = $host === 'places.googleapis.com';
    $file = '/var/www/rsgp-tests/fixtures/google/' . $modes[$mode][$new ? 1 : 0] . '.json';

    return rsgp_fake_response(file_get_contents($file), $new ? $modes[$mode][2] : 200);
}, 10, 3);

function rsgp_fake_response($body, $code) {
    return array('headers' => array(), 'body' => $body, 'response' => array('code' => $code, 'message' => get_status_header_desc($code)), 'cookies' => array(), 'filename' => null);
}

// The default block themes have no widget areas, and without one widgets.php refuses to open. The plugin's classic widget
// is used on sites whose theme has them, so give the test site one.
add_action('widgets_init', function () {
    register_sidebar(array('id' => 'rsgp-test-sidebar', 'name' => 'Test sidebar'));
});
