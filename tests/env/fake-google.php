<?php
// Test environment only, loaded as a must-use plugin. It answers for Google with the saved responses in tests/fixtures/google
// and refuses every other outbound request, so no test can reach the network. Which answers it gives is set by the option
// rsgp_test_google. Never part of the shipped plugin.

// No test sends a real email; the ones that look at emails collect them with their own pre_wp_mail filter.
add_filter('pre_wp_mail', '__return_true');

add_filter('pre_http_request', function ($pre, $args, $url) {
    $GLOBALS['rsgp_fake_calls'][] = array('url' => $url, 'referer' => isset($args['headers']['Referer']) ? $args['headers']['Referer'] : '');

    $host = (string) parse_url($url, PHP_URL_HOST);
    $path = (string) parse_url($url, PHP_URL_PATH);

    if (in_array($host, array('oauth2.googleapis.com', 'mybusinessbusinessinformation.googleapis.com', 'businessprofilereviews.googleapis.com'), true)) {
        return rsgp_fake_business($host, $path, $args, $url);
    }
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

// A right to left page without a language pack, which would have to be downloaded.
add_action('after_setup_theme', function () {
    if (isset($_GET['rsgp_test_rtl'])) $GLOBALS['wp_locale']->text_direction = 'rtl';
});

// The Business Profile is behind a switch on real sites. Here it is available, and not connected until a test connects it.
add_filter('rsgp_business_profile', function () { return get_option('rsgp_test_business') !== 'off'; });

// Google as somebody who manages a business sees it. Option rsgp_test_business: '' all is well, 'cut' a page is short of a review,
// 'broken' the second page fails, 'empty' an unverified business, 'revoked' the access was ended.
function rsgp_fake_business($host, $path, $args, $url) {
    $mode = get_option('rsgp_test_business', '');
    $data = json_decode(file_get_contents('/var/www/rsgp-tests/fixtures/google/business-profile.json'));
    $say  = function ($body, $code = 200) { return rsgp_fake_response(wp_json_encode($body), $code); };
    if ($host === 'oauth2.googleapis.com') {
        $sent = isset($args['body']) ? $args['body'] : array();
        if ($path === '/revoke') return $say(new stdClass());
        if ($sent['client_id'] !== 'TEST_CLIENT' || $sent['client_secret'] !== 'TEST_SECRET') return $say(array('error' => 'invalid_client', 'error_description' => 'The OAuth client was not found.'), 401);
        if ($sent['grant_type'] === 'authorization_code' && $sent['code'] === 'TEST_CODE') {
            return $say(array('access_token' => 'TEST_ACCESS', 'refresh_token' => 'TEST_REFRESH', 'scope' => 'https://www.googleapis.com/auth/business.manage'));
        }
        if ($sent['grant_type'] === 'refresh_token' && $sent['refresh_token'] === 'TEST_REFRESH' && $mode !== 'revoked') return $say(array('access_token' => 'TEST_ACCESS'));
        return $say(array('error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'), 400);
    }
    if (!isset($args['headers']['Authorization']) || $args['headers']['Authorization'] !== 'Bearer TEST_ACCESS') {
        return $say(array('error' => array('code' => 401, 'message' => 'Request had invalid authentication credentials.', 'status' => 'UNAUTHENTICATED')), 401);
    }
    if ($host === 'mybusinessbusinessinformation.googleapis.com') return $say($data->locations);
    if ($mode === 'empty') return $say(substr($path, -14) === '/reviewSummary' ? new stdClass() : array('totalSize' => 0));
    if (substr($path, -14) === '/reviewSummary') return $say($data->summary);
    if (strpos($url, 'pageToken=page2') === false) return $say($data->pages[0]);
    if ($mode === 'broken') return $say(array('error' => array('code' => 500, 'message' => 'Internal error encountered.')), 500);
    if ($mode === 'cut') array_pop($data->pages[1]->reviews);
    return $say($data->pages[1]);
}

// Helpers for the security tests: a valid nonce for whoever is asking, and a fingerprint of everything the plugin can change.
foreach (array('wp_ajax_', 'wp_ajax_nopriv_') as $prefix) {
    add_action($prefix . 'rsgp_test_nonce', function () {
        echo wp_create_nonce((string) $_GET['for']);
        wp_die();
    });
    add_action($prefix . 'rsgp_test_state', function () {
        global $wpdb;
        $state = array(
            $wpdb->get_results("SELECT ID, post_type, post_status, post_title, post_content FROM {$wpdb->posts} WHERE post_type IN ('rsgp_feed', 'page') ORDER BY ID"),
            $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'rsgp\\_%' AND option_name NOT IN ('rsgp_notice_type', 'rsgp_last_error', 'rsgp_activity') ORDER BY option_name"),
            $wpdb->get_results("SELECT * FROM {$wpdb->prefix}rsgp_place ORDER BY id"),
            $wpdb->get_results("SELECT id, hide FROM {$wpdb->prefix}rsgp_review ORDER BY id"),
        );
        wp_send_json(array(
            'hash'   => md5(wp_json_encode($state)),
            'review' => (int) $wpdb->get_var("SELECT MIN(id) FROM {$wpdb->prefix}rsgp_review"),
            'place'  => (int) $wpdb->get_var("SELECT MIN(id) FROM {$wpdb->prefix}rsgp_place"),
            'feed'   => (int) $wpdb->get_var("SELECT MIN(ID) FROM {$wpdb->posts} WHERE post_type = 'rsgp_feed'"),
            'badge'  => (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'rsgp_feed' AND post_content LIKE '%\"badge\"%' LIMIT 1"),
        ));
    });
}
