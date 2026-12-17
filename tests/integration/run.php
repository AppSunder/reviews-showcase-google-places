<?php
// Integration tests: real WordPress, real database, saved Google responses (tests/env/fake-google.php).
// Run with: scripts/ci integration

use RSGP\Includes\Business_Profile;
use RSGP\Includes\Core\Connect_Helper;
use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Database;
use RSGP\Includes\Core\Google_Api_New;
use RSGP\Includes\Core\Google_Api_Old;
use RSGP\Includes\Core\Google_Dao;
use RSGP\Includes\Core\Google_Utils;
use RSGP\Includes\Refresh_Health;

const PID = 'ChIJfakeTestPlace000000001';

$GLOBALS['failures'] = array();

function check($cond, $message) {
    if (!$cond) $GLOBALS['failures'][] = $GLOBALS['current'] . ': ' . $message;
}

function test($name, callable $fn) {
    $GLOBALS['current'] = $name;
    $before = count($GLOBALS['failures']);
    reset_state();
    try {
        $fn();
    } catch (Throwable $e) {
        $GLOBALS['failures'][] = $name . ': threw ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    echo (count($GLOBALS['failures']) === $before ? 'PASS ' : 'FAIL ') . $name . "\n";
}

function table($name) {
    global $wpdb;
    return $wpdb->prefix . $name;
}

function reset_state() {
    global $wpdb;
    foreach (array(Database::BUSINESS_TABLE, Database::REVIEW_TABLE, Database::TEXT_TABLE, Database::STATS_TABLE) as $t) {
        $wpdb->query('TRUNCATE TABLE ' . table($t));
    }
    foreach (get_posts(array('post_type' => 'rsgp_feed', 'numberposts' => -1, 'post_status' => 'any')) as $post) {
        wp_delete_post($post->ID, true);
    }
    foreach (array('rsgp_feed_ids', 'rsgp_google_api_error', 'rsgp_last_error', 'rsgp_revupd_cron_last', 'rsgp_revupd_cron_log', 'rsgp_refresh_health', 'rsgp_test_business',
        Business_Profile::CLIENT, Business_Profile::SECRET, Business_Profile::TOKEN, Business_Profile::SITE, Business_Profile::PLACES, Business_Profile::REMOVED) as $option) {
        delete_option($option);
    }
    update_option('rsgp_google_api_key', 'TEST_KEY');
    update_option('rsgp_test_google', 'normal');
    $GLOBALS['rsgp_fake_calls'] = array();
}

// A new one for each fetch: it remembers within one request that the legacy API said no.
function google() {
    $helper = new Connect_Helper();
    $dao = new Google_Dao($helper);
    return new Google_Utils(new Google_Api_Old($dao, $helper), new Google_Api_New($dao, $helper), $dao);
}

function connect($mode = 'normal') {
    update_option('rsgp_test_google', $mode);
    return google()->call('connect', PID, null, 'TEST_KEY', false);
}

function review_count() {
    global $wpdb;
    return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . table(Database::REVIEW_TABLE));
}

function widget($layout = 'list') {
    $id = wp_insert_post(array(
        'post_type'    => 'rsgp_feed',
        'post_status'  => 'publish',
        'post_title'   => 'Test widget',
        'post_content' => wp_slash(wp_json_encode(array(
            'connections' => array(array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google')),
            'options'     => array('view_mode' => $layout),
        ))),
    ));
    update_option('rsgp_feed_ids', (string) $id);
    return $id;
}

function render($id, $tag = 'rsgp_reviews') {
    return (string) do_shortcode('[' . $tag . ' id=' . $id . ']');
}

test('activation creates the tables, the defaults and the refresh schedule', function () {
    global $wpdb;
    foreach (array(Database::BUSINESS_TABLE, Database::REVIEW_TABLE, Database::TEXT_TABLE, Database::STATS_TABLE) as $t) {
        check($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', table($t))) === table($t), 'table missing: ' . $t);
    }
    check(get_option('rsgp_active') === '1', 'rsgp_active is not set');
    check((bool) wp_next_scheduled('rsgp_revupd_schedule'), 'refresh is not scheduled');
});

test('the plugins page links are on our row only: a green button and Settings', function () {
    $row = function ($file) { return implode('', apply_filters('plugin_action_links', array(), $file)); };
    wp_set_current_user(1);
    $ours = $row(plugin_basename(RSGP_PLUGIN_FILE));
    check(strpos($ours, 'Create Widget') !== false && strpos($ours, '#008a20') !== false, 'our row has no green button');
    check(strpos($ours, 'page=grw-settings') !== false, 'our row has no Settings link');
    $theirs = $row('widget-google-reviews/grw.php');
    check(strpos($theirs, 'Create Widget') === false && strpos($theirs, 'page=grw-settings') === false, 'our links were added to the original plugin\'s row');
    wp_set_current_user(0);
    check(strpos($row(plugin_basename(RSGP_PLUGIN_FILE)), 'page=grw-settings') === false, 'Settings is offered to someone who cannot open it');
});

// Stand-ins for the caching plugins, counting what they are asked to do.
$GLOBALS['purges'] = array('siteground' => 0, 'rocket' => 0, 'litespeed' => 0);
function sg_cachepress_purge_cache() { $GLOBALS['purges']['siteground']++; }
function rocket_clean_domain() { $GLOBALS['purges']['rocket']++; }
add_action('litespeed_purge_all', function () { $GLOBALS['purges']['litespeed']++; });

test('page caches are cleared when a refresh changes what visitors see, and only then', function () {
    global $wpdb;
    connect();
    widget();
    do_action('rsgp_revupd_schedule');
    $count = function () { return array_values($GLOBALS['purges']); };

    $before = $count();
    do_action('rsgp_revupd_schedule');
    check($count() === $before, 'cleared although nothing changed');

    // A count that has fallen behind, which the next refresh corrects. No refused answer here: the plugin's own object would
    // remember it for the rest of this run, and the tests after this one share it.
    $wpdb->query('UPDATE ' . table(Database::BUSINESS_TABLE) . ' SET review_count = 1');
    do_action('rsgp_revupd_schedule');
    check($count() === array($before[0] + 1, $before[1] + 1, $before[2] + 1), 'not cleared once after a change: ' . wp_json_encode($GLOBALS['purges']));
});

test('connecting a place saves the place and its reviews', function () {
    global $wpdb;
    $res = connect();
    check($res['status'] === 'success', 'connect failed: ' . wp_json_encode($res));
    check($wpdb->get_var('SELECT name FROM ' . table(Database::BUSINESS_TABLE)) === 'Example Test Cafe', 'place not saved');
    check(review_count() === 3, 'expected 3 reviews, got ' . review_count());
});

test('fetching again does not duplicate reviews', function () {
    connect();
    connect();
    check(review_count() === 3, 'expected 3 reviews, got ' . review_count());
});

test('every request to Google carries the site address as Referer', function () {
    connect();
    check(count($GLOBALS['rsgp_fake_calls']) > 0, 'no requests were made');
    foreach ($GLOBALS['rsgp_fake_calls'] as $call) {
        check($call['referer'] === trailingslashit(home_url('/')), 'no Referer on ' . strtok($call['url'], '?'));
    }
});

test('every layout shortcode shows the saved reviews, under the old tag too', function () {
    connect();
    foreach (array('list', 'grid', 'slider') as $layout) {
        $html = render(widget($layout));
        check(strpos($html, 'Alex Example') !== false && strpos($html, 'Friendly staff and great coffee.') !== false, $layout . ' does not show the review');
        check(strpos($html, 'TEST_KEY') === false, $layout . ' leaks the API key');
    }
    check(strpos(render(widget(), 'grw'), 'Alex Example') !== false, '[grw] tag shows nothing');
    check(strpos(render(widget('rating')), 'Example Test Cafe') !== false, 'rating layout does not name the place');
});

test('the block, the block of the original and the classic widget show what the shortcode shows', function () {
    connect();
    $id = widget('list');
    $shown = array(
        'block'          => do_blocks('<!-- wp:reviews-showcase-google-places/reviews {"id":"' . $id . '"} /-->'),
        'original block' => do_blocks('<!-- wp:widget-google-reviews/reviews {"id":"' . $id . '"} /-->'),
    );
    ob_start();
    the_widget('RSGP\\Includes\\Feed_Widget', array('feed_id' => (string) $id));
    $shown['classic widget'] = ob_get_clean();
    foreach ($shown as $name => $html) {
        foreach (array('Alex Example', 'Sam Sample', 'Jordan Test') as $author) check(strpos($html, $author) !== false, "the $name does not show $author");
    }
});

test('a hidden review, the number of reviews and hiding them all do what they say, newest first', function () {
    global $wpdb;
    connect();
    $show = function ($options) {
        RSGP\Includes\Core\Core::clear_feed_cache();
        $id = widget('list');
        $content = json_decode(get_post($id)->post_content, true);
        $content['options'] = $options + $content['options'];
        wp_update_post(array('ID' => $id, 'post_content' => wp_slash(wp_json_encode($content))));
        $html = render($id);
        $at = array_filter(array('Alex' => strpos($html, 'Alex Example'), 'Sam' => strpos($html, 'Sam Sample'), 'Jordan' => strpos($html, 'Jordan Test')), 'is_int');
        asort($at);
        return array_keys($at);
    };
    check($show(array()) === array('Jordan', 'Sam', 'Alex'), 'not all three, newest first: ' . implode(', ', $show(array())));
    check($show(array('reviews_limit' => 2)) === array('Jordan', 'Sam'), 'a limit of two does not show the two newest');
    check($show(array('hide_reviews' => true)) === array(), 'reviews show although they are switched off');
    $wpdb->update(table(Database::REVIEW_TABLE), array('hide' => '1'), array('author_name' => 'Sam Sample'));
    check($show(array()) === array('Jordan', 'Alex'), 'a hidden review still shows');
});

test('deactivating stops the refresh and keeps everything, activating again goes on where it was', function () {
    connect();
    $id = widget('list');
    $file = plugin_basename(RSGP_PLUGIN_FILE);
    do_action('deactivate_' . $file, false);
    check(!wp_next_scheduled('rsgp_revupd_schedule'), 'the refresh is still scheduled');
    check(review_count() === 3 && get_post_status($id) === 'publish' && get_option('rsgp_google_api_key') === 'TEST_KEY', 'reviews, widget or key were lost');
    do_action('activate_' . $file, false);
    // The plugin schedules it whenever it loads, so the first page after the activation does.
    (new RSGP\Includes\Reviews_Cron(google(), new Google_Dao(new Connect_Helper())))->activate();
    check((bool) wp_next_scheduled('rsgp_revupd_schedule'), 'the refresh is not scheduled again');
    check(review_count() === 3 && strpos(render($id), 'Alex Example') !== false, 'the widget no longer shows its reviews');
});

test('a shortcode for a widget that does not exist prints nothing', function () {
    check(trim(render(999999)) === '', 'something was printed');
});

test('a keyword on the shortcode narrows the reviews, falls back when too few match, and leaves the cache alone', function () {
    connect();
    $id = widget('list');
    $show = function ($atts) use ($id) { return (string) do_shortcode('[rsgp_reviews id=' . $id . ' ' . $atts . ']'); };
    $names = function ($html) { return array(strpos($html, 'Friendly staff') !== false, strpos($html, 'short wait at lunch') !== false, strpos($html, 'Would come again') !== false); };

    check($names($show('keyword="coffee" min=1')) === array(true, false, false), 'one keyword with min=1 did not show only the match');
    check($names($show('keyword="coffee"')) === array(true, true, true), 'too few matches did not fall back to every review');
    check($names($show('keyword="LUNCH, again" min=2')) === array(false, true, true), 'two keywords, any case, did not match both reviews');
    check($names($show('keyword="offee" min=1')) === array(true, true, true), 'a keyword matched in the middle of a word');
    check($names($show('keyword="cof" min=1')) === array(true, false, false), 'a keyword did not match the start of a word');
    check(trim(strip_tags($show('keyword="zzz" min=0'))) === '' || !array_filter($names($show('keyword="zzz" min=0'))), 'min=0 fell back although the keyword matched nothing');
    check($names($show('keyword=""')) === array(true, true, true), 'an empty keyword hid reviews');
    check($names(render($id)) === array(true, true, true), 'a filtered page changed what the same widget shows elsewhere');
    check($names(render($id, 'grw')) === array(true, true, true), 'the old tag changed');
    check(strpos($show('keyword="coffee" min=1'), 'TEST_KEY') === false, 'the key leaked');
    check(!array_filter($names($show('keyword="0" min=0'))), 'a keyword of 0 was treated as no keyword');

    $core = new RSGP\Includes\Core\Core();
    $review = function ($text) { return (object) array('text' => $text); };
    check(count($core::match_keywords(array($review('Great &#x1f600; service')), 'x', 0)) === 0, 'a keyword matched inside an emoji entity');
    check(count($core::match_keywords(array($review('Great &#x1f600; service')), 'service', 1)) === 1, 'a word after an emoji was missed');
    check(count($core::match_keywords(array($review("\u{2615}\u{FE0F}Coffee was great")), 'coffee', 0)) === 1, 'a word right after an emoji was missed');
    check(count($core::match_keywords(array($review("I \u{2764}\u{FE0F} this")), "\u{2764}\u{FE0F}", 0)) === 1, 'an emoji keyword did not match its own emoji');
    check(count($core::match_keywords(array($review('Great')), "\u{FE0F}", 0)) === 1, 'a keyword that is only a selector hid every review');
    check(count($core::match_keywords(array($review('किरण')), 'र', 0)) === 0, 'a keyword matched inside a word after a combining mark');
    check(count($core::match_keywords(array($review('किरण')), 'किर', 0)) === 1, 'the start of a word with combining marks was missed');
});

test('a hostile review is shown as text, never as markup', function () {
    connect('hostile');
    $html = render(widget());
    check(strpos($html, 'Eve') !== false, 'the review is not shown at all');
    check(stripos($html, '<script>alert') === false, 'script tag came through');
    check(stripos($html, '<img src=x') === false, 'injected img came through');
    check(stripos($html, 'href="javascript:alert') === false, 'javascript: link came through');
});

test('when the legacy API is off, Places (New) is used and no error is left behind', function () {
    $res = connect('legacy_off');
    check($res['status'] === 'success', 'connect failed: ' . wp_json_encode($res));
    check(review_count() === 1, 'expected the new API review');
    check(!get_option('rsgp_google_api_error'), 'an API error was recorded');
});

test('billing not enabled: nothing is lost and the reason is recorded', function () {
    connect();
    $id = widget();
    $res = connect('billing');
    check($res['status'] === 'failed', 'expected failure');
    check(review_count() === 3, 'reviews were lost');
    $error = (string) get_option('rsgp_google_api_error');
    check(strpos($error, 'Billing') !== false && strpos($error, 'permission') !== false, 'error not recorded: ' . $error);
    check(strpos(render($id), 'Alex Example') !== false, 'widget went blank');
});

test('referrer blocked, quota, server error and timeout all fail safely', function () {
    connect();
    $id = widget();
    foreach (array('referrer', 'quota', 'server_error', 'timeout') as $mode) {
        $res = connect($mode);
        check($res['status'] === 'failed', $mode . ': expected failure');
        check(!empty($res['result']['error_message']), $mode . ': no message for the admin');
        check(review_count() === 3, $mode . ': reviews were lost');
        check(strpos(render($id), 'Alex Example') !== false, $mode . ': widget went blank');
    }
});

test('a successful fetch clears the recorded error', function () {
    connect('billing');
    check((bool) get_option('rsgp_google_api_error'), 'no error recorded first');
    connect();
    check(!get_option('rsgp_google_api_error'), 'error was not cleared');
});

test('every Google failure is put in plain words with the next step', function () {
    connect();
    connect('billing');
    check(Refresh_Health::explain(get_option('rsgp_google_api_error'))[0] === 'billing', 'billing not recognised');
    check(strpos(Refresh_Health::explain(get_option('rsgp_google_api_error'))[1], 'billing account') !== false, 'no next step for billing');
    connect('referrer');
    $why = Refresh_Health::explain(get_option('rsgp_google_api_error'));
    check($why[0] === 'referrer', 'referrer not recognised: ' . get_option('rsgp_google_api_error'));
    check(strpos($why[1], (string) wp_parse_url(home_url('/'), PHP_URL_HOST)) !== false, 'the referrer step does not name this site');
    foreach (array('quota' => 'quota', 'timeout' => 'network', 'server_error' => 'network') as $mode => $kind) {
        $res = connect($mode);
        check(Refresh_Health::explain($res['result']['error_message'])[0] === $kind, $mode . ' not recognised: ' . wp_json_encode($res['result']['error_message']));
    }
});

test('a failing refresh is reported to the admin, backs off, and never reaches a visitor', function () {
    connect();
    $id = widget();
    check(!Refresh_Health::problems(), 'a healthy site reports a problem: ' . wp_json_encode(Refresh_Health::problems()));
    update_option('rsgp_test_google', 'timeout');
    do_action('rsgp_revupd_schedule');
    check(Refresh_Health::backing_off(), 'a failed run did not back off');
    $retry = wp_next_scheduled(Refresh_Health::RETRY);
    check($retry !== false && $retry > time(), 'no retry is scheduled');
    $cron = new RSGP\Includes\Reviews_Cron(google(), new Google_Dao(new Connect_Helper()));
    $cron->reschedule();
    check(wp_next_scheduled(Refresh_Health::RETRY) === $retry && wp_next_scheduled('rsgp_revupd_schedule') !== false, 'a new frequency dropped the retry or the schedule');
    $problems = Refresh_Health::problems();
    check($problems && strpos($problems[0][0], 'getting older') !== false, 'the admin is not told: ' . wp_json_encode($problems));
    $calls = count($GLOBALS['rsgp_fake_calls']);
    do_action('rsgp_revupd_schedule');
    check(count($GLOBALS['rsgp_fake_calls']) === $calls, 'asked Google again while backing off');
    $html = render($id);
    check(strpos($html, 'Alex Example') !== false, 'the widget went blank');
    check(stripos($html, 'getting older') === false && stripos($html, 'google did not') === false, 'a visitor can see the problem');
    update_option('rsgp_test_google', 'normal');
    connect();
    check(!Refresh_Health::backing_off() && !Refresh_Health::problems(), 'a working connection did not clear the problem: ' . wp_json_encode(Refresh_Health::problems()));
});

test('places that stopped refreshing, and a refresh that is not running, are flagged', function () {
    global $wpdb;
    connect();
    widget();
    $wpdb->query('UPDATE ' . table(Database::BUSINESS_TABLE) . ' SET updated = ' . ((time() - 3 * DAY_IN_SECONDS) * 1000));
    check(count(Refresh_Health::stale_places()) === 1, 'a place 3 days old is not flagged');
    check(Refresh_Health::problems() && strpos(Refresh_Health::problems()[0][0], 'Not refreshed') !== false, 'stale place not reported');
    update_option('rsgp_freq_revs_upd', 'weekly');
    check(!Refresh_Health::stale_places(), 'a weekly schedule flagged a place after 3 days');
    update_option('rsgp_freq_revs_upd', 'daily');
    $wpdb->query('UPDATE ' . table(Database::BUSINESS_TABLE) . ' SET refresh = 0');
    check(!Refresh_Health::stale_places(), 'a place with refresh switched off was flagged');
    $wpdb->query('UPDATE ' . table(Database::BUSINESS_TABLE) . ' SET refresh = NULL, updated = ' . (time() * 1000));
    check(!Refresh_Health::problems(), 'fresh place reported');

    wp_clear_scheduled_hook('rsgp_revupd_schedule');
    check(Refresh_Health::problems() && strpos(Refresh_Health::problems()[0][0], 'not scheduled') !== false, 'missing schedule not reported');
    wp_schedule_event(time() - 7 * HOUR_IN_SECONDS, 'daily', 'rsgp_revupd_schedule');
    check(Refresh_Health::problems() && strpos(Refresh_Health::problems()[0][0], 'overdue') !== false, 'overdue schedule not reported');
    wp_clear_scheduled_hook('rsgp_revupd_schedule');
    wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'rsgp_revupd_schedule');
    check(!Refresh_Health::problems(), 'a restored schedule is still reported');
});

test('publishing and trashing widgets keeps the registry whole, whatever the stored copy says', function () {
    $types = new \RSGP\Includes\Post_Types();
    $make = function () { return wp_insert_post(array('post_type' => \RSGP\Includes\Post_Types::FEED_POST_TYPE, 'post_status' => 'publish', 'post_title' => 'w', 'post_content' => '{}')); };
    $a = $make();
    $b = $make();
    // A request that read the list before another one changed it holds a copy missing $b.
    update_option('rsgp_feed_ids', (string) $a);
    $types->publish($b);
    $types->publish($b);
    check(get_option('rsgp_feed_ids') === $a . ',' . $b, 'publish lost an id: ' . get_option('rsgp_feed_ids'));
    $types->trash($a);
    check(get_option('rsgp_feed_ids') === (string) $b, 'trash kept or lost the wrong id: ' . get_option('rsgp_feed_ids'));
});

test('async stylesheets keep a no-JavaScript fallback, and a block rendered early still registers its styles', function () {
    $assets = new \RSGP\Includes\Assets('http://example.org/', '1', false);
    $tag = "<link rel='stylesheet' id='rsgp-public-main-css' href='x.css' media='all' />";
    $out = $assets->style_async($tag, 'rsgp-public-main-css');
    check(strpos($out, "rel='preload'") !== false, 'stylesheet was not made async');
    check(strpos($out, '<noscript>' . $tag . '</noscript>') !== false, 'no noscript fallback');
    check($assets->style_async($tag, 'other-css') === $tag, 'an unrelated stylesheet was changed');
    wp_deregister_style('rsgp-public-main-css');
    $assets->enqueue_public_styles();
    check(wp_style_is('rsgp-public-main-css', 'registered'), 'styles were not registered on early render');
});

test('the page holding a widget is found whatever attributes its shortcode carries', function () {
    $page_of = new ReflectionMethod(\RSGP\Includes\Plugin_Step_Page::class, 'page_of');
    $page_of->setAccessible(true);
    $made = array();
    $make = function ($content) use (&$made) { return $made[] = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'p' . wp_rand(), 'post_content' => $content)); };
    $make('[rsgp_reviews id=90000225]');
    check($page_of->invoke(null, 9000022) === null, 'id 9000022 matched a page that holds id 90000225');
    $with_keyword = $make('[rsgp_reviews id=9000022 keyword="blocked drain, sewer"]');
    $found = $page_of->invoke(null, 9000022);
    check($found && $found['title'] === get_the_title($with_keyword), 'a shortcode with a keyword was not found');
    $quoted = $make('[rsgp_reviews keyword="x" id="9000023"]');
    $found = $page_of->invoke(null, 9000023);
    check($found && $found['title'] === get_the_title($quoted), 'a quoted id was not found');
    $make('[rsgp_reviews data-id=9000024 keyword="x id=9000024" id=90000225]');
    check($page_of->invoke(null, 9000024) === null, 'an id inside another attribute was taken for the id');
    $block = $make('<!-- wp:reviews-showcase-google-places/reviews {"id":"9000025"} /-->');
    $found = $page_of->invoke(null, 9000025);
    check($found && $found['title'] === get_the_title($block), 'the current block was not found');
    // The pages are the integration run's own; the security run shares this database and must not find them.
    foreach ($made as $id) wp_delete_post($id, true);
});

test('the administrator is emailed once about a failing refresh, and told again only about a new problem', function () {
    $sent = array();
    $collector = function ($pre, $atts) use (&$sent) { $sent[] = $atts; return true; };
    add_filter('pre_wp_mail', $collector, 10, 2);
    try {
    connect();
    widget();
    delete_option(Refresh_Health::OPTION);
    update_option('rsgp_test_google', 'timeout');
    do_action('rsgp_revupd_schedule');
    check(count($sent) === 1, 'a failing refresh sent ' . count($sent) . ' emails');
    check(isset($sent[0]['to']) && $sent[0]['to'] === get_option('admin_email'), 'the email did not go to the administrator');
    check(strpos($sent[0]['message'], 'getting older') !== false && strpos($sent[0]['message'], 'grw_tab=google') !== false, 'the email lacks the problem or the link');
    Refresh_Health::notify();
    check(count($sent) === 1, 'the same problem was emailed twice');
    update_option('rsgp_test_google', 'normal');
    connect();
    do_action('rsgp_revupd_schedule');
    check(count($sent) === 1 && !Refresh_Health::problems(), 'recovery sent an email or left a problem');
    update_option('rsgp_test_google', 'timeout');
    do_action('rsgp_revupd_schedule');
    check(count($sent) === 2, 'a new failure after recovery was not emailed');
    update_option('rsgp_test_google', 'normal');
    connect();
    } finally {
        // Only this test's collector: the test environment's own mail blocker stays.
        remove_filter('pre_wp_mail', $collector, 10);
    }
});

test('the failing refresh shows on every admin screen until dismissed, and in Site Health', function () {
    connect();
    widget();
    delete_option(Refresh_Health::OPTION);
    wp_set_current_user(1);
    $health = Refresh_Health::site_health_test();
    check($health['status'] === 'good' && $health['test'] === 'rsgp_refresh', 'a healthy site is not good in Site Health: ' . $health['status']);
    ob_start(); Refresh_Health::admin_notice(); check(ob_get_clean() === '', 'a healthy site shows a notice');
    update_option('rsgp_test_google', 'timeout');
    do_action('rsgp_revupd_schedule');
    $health = Refresh_Health::site_health_test();
    check($health['status'] === 'critical', 'a failing refresh is not critical in Site Health: ' . $health['status']);
    check(isset(Refresh_Health::site_health_tests(array())['direct']['rsgp_refresh']), 'the Site Health test is not registered');
    ob_start(); Refresh_Health::admin_notice(); $html = ob_get_clean();
    check(strpos($html, 'Reviews Showcase:') !== false && strpos($html, 'rsgp_dismiss_health') !== false, 'the notice or its dismiss link is missing outside the plugin screens');
    update_user_meta(1, Refresh_Health::DISMISSED, Refresh_Health::fingerprint(Refresh_Health::problems()));
    ob_start(); Refresh_Health::admin_notice(); check(ob_get_clean() === '', 'a dismissed notice came back');
    wp_set_current_user(0);
    ob_start(); Refresh_Health::admin_notice(); check(ob_get_clean() === '', 'a visitor sees the notice');
    delete_user_meta(1, Refresh_Health::DISMISSED);
    update_option('rsgp_test_google', 'normal');
    connect();
});

test('a reviewer is found, exported and erased with their photo, text and the cached widget', function () {
    global $wpdb;
    connect();
    $id  = widget();
    $dao = new Google_Dao(new Connect_Helper());
    $privacy = new RSGP\Includes\Privacy($dao);
    $uid = wp_insert_user(array('user_login' => 'privacy_user_9000', 'user_pass' => 'x', 'user_email' => 'privacy9000@example.com', 'display_name' => 'Sam Sample'));
    $reviews = table(Database::REVIEW_TABLE);
    $texts   = table(Database::TEXT_TABLE);
    $total   = (int) $wpdb->get_var("SELECT COUNT(*) FROM $reviews");
    check($total >= 3, 'the fixture has fewer than three reviews');
    check(strpos(render($id), 'Sam Sample') !== false, 'the reviewer is not on the widget to begin with');

    $none = $privacy->export('nobody9000@example.com');
    check($none['data'] === array() && $none['done'] === true, 'an email that is nobody found data');
    $out = $privacy->export('privacy9000@example.com');
    check(count($out['data']) === 1 && $out['done'] === true, 'the account name found ' . count($out['data']) . ' reviews');
    $flat = wp_json_encode($out['data']);
    check(strpos($flat, 'Sam Sample') !== false && strpos($flat, 'short wait') !== false, 'the export lacks the reviewer or what they wrote: ' . substr($flat, 0, 600));

    $alex = $wpdb->get_row("SELECT * FROM $reviews WHERE author_name = 'Alex Example'");
    $add  = function ($ids) use ($alex) { $ids['urls'][] = $alex->author_url; return $ids; };
    add_filter('rsgp_privacy_identifiers', $add);
    check(count($privacy->export('privacy9000@example.com')['data']) === 2, 'a profile link added by a filter was not exported');
    remove_filter('rsgp_privacy_identifiers', $add);

    // A photo two reviews share stays while one of them does, and a copy cached by an older version goes.
    $up     = wp_upload_dir();
    $name   = '/ChIJfakeTestPlace000000001_img_' . md5('shared') . '.jpg';
    $shared = $up['basedir'] . $name;
    file_put_contents($shared, 'x');
    $wpdb->query($wpdb->prepare("UPDATE $reviews SET images = %s", $up['baseurl'] . $name));
    // The same file by the site's old address, and a picture of the site itself that an import may point at.
    $old    = 'http://old-address.example' . wp_parse_url($up['baseurl'], PHP_URL_PATH);
    $team   = '/team_' . md5('team') . '.jpg';
    $media  = $up['basedir'] . $team;
    file_put_contents($media, 'x');
    $wpdb->query($wpdb->prepare("UPDATE $reviews SET images = %s WHERE author_name = 'Sam Sample'", $old . $name . ';https://external.example' . wp_parse_url($up['baseurl'], PHP_URL_PATH) . $team));
    set_transient('rsgp_feed_1.2.1_' . $id . '_reviews', 'Sam Sample', HOUR_IN_SECONDS);

    // A stored photo file goes with the review, also one saved when the site had another address.
    $up   = wp_upload_dir();
    $name = '/ChIJfakeTestPlace000000001_' . md5('privacy') . '.jpg';
    $file = $up['basedir'] . $name;
    file_put_contents($file, 'x');
    $sam = $wpdb->get_row("SELECT * FROM $reviews WHERE author_name = 'Sam Sample'");
    $wpdb->update($reviews, array('profile_photo_url' => $old . $name), array('id' => $sam->id));
    $wpdb->insert($texts, array('review_id' => $sam->review_id, 'lang' => 'fr', 'text' => 'translated'));

    $res = $privacy->erase('privacy9000@example.com');
    check($res['items_removed'] === 1 && $res['items_retained'] === false && $res['done'] === true, 'the eraser answered ' . wp_json_encode($res));
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM $reviews") === $total - 1, 'the review row is still there');
    check((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $texts WHERE review_id = %s", $sam->review_id)) === 0, 'the review texts are still there');
    check(!file_exists($file), 'the photo file is still there');
    check(file_exists($shared), 'a photo another review still shows was deleted');
    check(get_transient('rsgp_feed_1.2.1_' . $id . '_reviews') === false, 'a copy cached by an older version still holds the reviewer');
    $wpdb->query("UPDATE $reviews SET images = NULL");
    check(file_exists($media), 'a picture this plugin did not save was deleted');
    unlink($shared);
    unlink($media);
    check(strpos(render($id), 'Sam Sample') === false, 'the widget still shows the erased reviewer');
    check(count($privacy->export('privacy9000@example.com')['data']) === 0, 'the erased reviewer is still found');

    // The site owner's exact removal, by name or by profile link.
    $rows = $privacy->find(array('names' => array($alex->author_url), 'urls' => array($alex->author_url)));
    check(count($rows) >= 1 && $rows[0]->author_name === 'Alex Example', 'a profile link did not find the reviewer');
    check($privacy->find(array('names' => array('Alex'), 'urls' => array('Alex'))) === array(), 'a part of a name matched');
    check($privacy->find(array('names' => array('alex example'), 'urls' => array())) === array(), 'a name in other letter case matched');
    $gone = $privacy->remove($rows);
    check($gone['removed'] === count($rows) && $gone['failed'] === 0, 'the removal reported ' . wp_json_encode($gone));
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM $reviews WHERE author_name = 'Alex Example'") === 0, 'the removed reviewer is still stored');

    wp_delete_user($uid);
    connect();
});

test('the settings say when WordPress does not run scheduled tasks, and give the system cron line', function () {
    // The test environment sets DISABLE_WP_CRON, so this is the switched off case.
    check(Refresh_Health::cron_disabled() === true, 'the test site does not have WP-Cron switched off');
    ob_start(); Refresh_Health::render(); $html = ob_get_clean();
    check(strpos($html, 'switched off') !== false && strpos($html, 'wp-cron.php?doing_wp_cron') !== false, 'the settings do not tell a site with WP-Cron off what to add');
    $line = Refresh_Health::system_cron_line();
    check(strpos($line, site_url('wp-cron.php')) !== false && substr($line, 0, 13) === '*/15 * * * * ', 'the cron line does not call this site: ' . $line);
    $filter = function () { return 'https://example.com/client%20site'; };
    add_filter('site_url', $filter);
    check(strpos(Refresh_Health::system_cron_line(), 'client\\%20site') !== false, 'a percent sign in the address is not escaped for cron');
    remove_filter('site_url', $filter);
});

test('reviews Google stopped returning go after the owners retention period, and nothing else does', function () {
    global $wpdb;
    $reviews  = table(Database::REVIEW_TABLE);
    $business = table(Database::BUSINESS_TABLE);
    $dao      = new Google_Dao(new Connect_Helper());
    $r        = new RSGP\Includes\Retention();
    delete_option(RSGP\Includes\Retention::OPTION);
    check(RSGP\Includes\Retention::months() === 0 && $r->expired() === array(), 'retention is on by default');
    update_option(RSGP\Includes\Retention::OPTION, '2');
    check(RSGP\Includes\Retention::months() === 0, 'a period under three months was accepted');
    update_option(RSGP\Includes\Retention::OPTION, '6');
    connect();
    check(RSGP\Includes\Retention::ready() && in_array('seen', $wpdb->get_col("SHOW COLUMNS FROM $reviews", 0), true), 'the seen column was not added');
    $total = review_count();
    check($total >= 3 && (int) $wpdb->get_var("SELECT COUNT(*) FROM $reviews WHERE seen IS NULL") === 0, 'reviews have no seen time');
    check($r->expired() === array(), 'a review seen just now is due for removal');

    // One review not returned for eight months, but the place was not fetched lately: nothing goes.
    $old = time() - 8 * 30 * DAY_IN_SECONDS;
    $id  = (int) $wpdb->get_var("SELECT id FROM $reviews WHERE author_name = 'Jordan Test'");
    $wpdb->update($reviews, array('seen' => $old), array('id' => $id));
    $wpdb->query("UPDATE $business SET updated = " . ((time() - 30 * DAY_IN_SECONDS) * 1000));
    check($r->expired() === array(), 'a review went although the places were not fetched lately');

    // A review Google returns again is seen again.
    connect();
    check((int) $wpdb->get_var("SELECT seen FROM $reviews WHERE id = $id") > time() - 300, 'a returned review was not stamped seen again');

    // Not returned for eight months, places fetched lately: it goes, the others stay.
    $wpdb->update($reviews, array('seen' => $old), array('id' => $id));
    $due = $r->expired();
    check(count($due) === 1 && (int) $due[0]->id === $id, 'the due review was not found: ' . count($due));
    check($r->prune($dao) === 1 && review_count() === $total - 1, 'the due review was not removed alone');
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM $reviews WHERE id = $id") === 0, 'the removed review is still stored');
    delete_option(RSGP\Includes\Retention::OPTION);
    connect();
});

test('the Google key is shown masked, dated, and warned about when old or from another site', function () {
    $K = 'RSGP\\Includes\\Google_Key';
    $secret = 'AIzaSyTESTKEY1234567890abcdefghijklmn';
    $keep = get_option('rsgp_google_api_key');
    $K::save($secret);
    ob_start(); $K::render_field(); $html = ob_get_clean();
    check(strpos($html, $secret) === false && strpos($html, 'AIza') !== false && strpos($html, 'klmn') !== false, 'the key is printed in full or the mask is missing');
    check(strpos($html, 'value=""') !== false, 'the key input is not empty');
    check(strpos($html, 'over a year old') === false && strpos($html, 'not on this site') === false, 'a fresh key from this site is warned about');
    update_option($K::SAVED, (string) (time() - 400 * DAY_IN_SECONDS));
    ob_start(); $K::render_field(); $html = ob_get_clean();
    check(strpos($html, 'over a year old') !== false, 'an old key is not warned about');
    update_option($K::SITE, 'production.example.org');
    ob_start(); $K::render_field(); $html = ob_get_clean();
    check(strpos($html, 'production.example.org') !== false && strpos($html, 'not on this site') !== false, 'a key from another site is not warned about');
    // A key saved before dating existed is dated from the first look.
    delete_option($K::SAVED); delete_option($K::SITE);
    $K::stamp();
    check((int) get_option($K::SAVED) > time() - 60 && $K::other_site() === '', 'an undated key was not dated');
    update_option($K::SAVED, (string) (time() - 400 * DAY_IN_SECONDS));
    $K::save($secret);
    check($K::age_days() >= 399, 'pasting the same key again reset its age');
    $K::remove();
    check(get_option('rsgp_google_api_key') === '' && !get_option($K::SAVED), 'the key was not removed');
    update_option('rsgp_google_api_key', $keep);
    delete_option($K::SAVED); delete_option($K::SITE);
});

test('a large review history is read with a SQL limit, gives the same reviews and is faster', function () {
    global $wpdb;
    $reviews  = table(Database::REVIEW_TABLE);
    $business = table(Database::BUSINESS_TABLE);
    connect();
    $place = (int) $wpdb->get_var("SELECT id FROM $business WHERE place_id = '" . PID . "'");
    $before = review_count();
    // 4000 more reviews by 4000 different authors, with a spread of times, some hidden.
    $rows = array();
    for ($i = 1; $i <= 4000; $i++) {
        $rows[] = $wpdb->prepare('(%d, %s, %d, %s, %d, %s, %s, %s, %s)', $place, 'perf9000_' . $i, 1 + $i % 5, 'Review number ' . $i . ' with some words in it', 1700000000 + $i * 997 % 86400000, 'https://www.google.com/maps/contrib/perf9000' . $i, 'Perf Reviewer ' . $i, 'en', $i % 37 === 0 ? 'x' : '');
        if ($i % 500 === 0) {
            $wpdb->query("INSERT INTO $reviews (google_place_id, review_id, rating, text, time, author_url, author_name, language, hide) VALUES " . implode(',', $rows));
            $rows = array();
        }
    }
    $core = new Core();
    $feed = function ($opts) { return (object) array('connections' => array((object) array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google')), 'options' => (object) $opts); };
    $ids  = function ($d) { return array_map(function ($r) { return (int) $r->id; }, $d['reviews']); };
    $run  = function ($opts, $limit_on) use ($core, $feed, $ids) {
        $f = function () use ($limit_on) { return $limit_on; };
        add_filter('rsgp_render_sql_limit', $f);
        $t = microtime(true);
        $d = $core->get_data($feed($opts));
        $ms = (microtime(true) - $t) * 1000;
        remove_filter('rsgp_render_sql_limit', $f);
        return array($ids($d), $ms);
    };

    foreach (array(10, 50) as $n) {
        list($with, $t_with)       = $run(array('reviews_limit' => $n), true);
        list($without, $t_without) = $run(array('reviews_limit' => $n), false);
        check(count($with) === $n && $with === $without, "a limit of $n gave other reviews with the SQL limit");
        echo sprintf("NOTE %d stored reviews, limit %d: %.0f ms with the SQL limit, %.0f ms without\n", $before + 4000, $n, $t_with, $t_without);
    }
    list($with, $t_with)       = $run(array(), true);
    list($without, $t_without) = $run(array(), false);
    check(count($with) === Core::RENDER_CAP && $with === array_slice($without, 0, Core::RENDER_CAP), 'no limit did not give the newest ' . Core::RENDER_CAP);
    check(count($without) > Core::RENDER_CAP, 'the reference run did not read the whole history');
    echo sprintf("NOTE no limit: %d reviews in %.0f ms with the cap, %d in %.0f ms without\n", count($with), $t_with, count($without), $t_without);
    check($t_with < 1000, 'a widget with no limit took ' . round($t_with) . ' ms on a large history');

    // A minimum text length is applied in PHP afterwards, so it must see every row.
    list($a, ) = $run(array('min_letter' => 20), true);
    list($b, ) = $run(array('min_letter' => 20), false);
    check($a === $b && count($a) > Core::RENDER_CAP, 'a minimum text length was cut short by the SQL limit');
    // The admin list is never limited.
    check(count($core->get_data($feed(array()), true)['reviews']) === review_count(), 'the admin list was limited');

    // One row per author and place: a second one is refused by the table, and a row without a profile link is not shown.
    $put = function ($rid, $url, $author, $lang) use ($wpdb, $reviews, $place) {
        return $wpdb->insert($reviews, array('google_place_id' => $place, 'review_id' => $rid, 'rating' => 5, 'text' => $author . ' text', 'time' => 1900000001, 'author_url' => $url, 'author_name' => $author, 'language' => $lang, 'hide' => ''));
    };
    $url = 'https://www.google.com/maps/contrib/perf9000dup';
    check($put('perf9000_one', $url, 'Dup Author', 'en') === 1, 'the test row was not stored');
    $wpdb->suppress_errors(true);
    check($put('perf9000_two', $url, 'Dup Author', 'fr') === false, 'a second row for one author at one place was stored');
    $wpdb->suppress_errors(false);
    check($put('perf9000_anon', null, 'No Link', 'en') === 1, 'the row without a profile link was not stored');
    $names = array_map(function ($r) { return $r->author_name; }, $core->get_data($feed(array('reviews_limit' => 10)))['reviews']);
    check(in_array('Dup Author', $names, true) && !in_array('No Link', $names, true), 'wrong authors shown: ' . implode(', ', array_slice($names, 0, 6)));

    $wpdb->query("DELETE FROM $reviews WHERE review_id LIKE 'perf9000\\_%'");
    check(review_count() === $before, 'the seeded reviews were not removed');
});

test('the own tables of the plugin are filled from the old ones with the same ids, and the old ones are left alone', function () {
    global $wpdb;
    $T = 'RSGP\\Includes\\Table_Migration';
    connect();
    widget();
    $pairs = $T::legacy();
    $new_total = review_count();
    check($new_total >= 3 && $T::done(), 'no reviews to copy, or the copy is not marked done');
    // An older install: the old tables hold the data, without the seen column, and the plugin's own are empty.
    foreach ($pairs as $new => $old) {
        $wpdb->query("DROP TABLE IF EXISTS " . table($old));
        $wpdb->query("CREATE TABLE " . table($old) . " LIKE " . table($new));
        $wpdb->query("INSERT INTO " . table($old) . " SELECT * FROM " . table($new));
    }
    $wpdb->query("ALTER TABLE " . table('grp_google_review') . " DROP COLUMN seen");
    $old_rows = array();
    foreach ($pairs as $new => $old) {
        $old_rows[$old] = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . table($old));
        $wpdb->query("DELETE FROM " . table($new));
    }
    delete_option($T::DONE);
    check($T::legacy_exists(), 'the old tables are not seen');
    check($T::run() === true && $T::done(), 'the copy failed: ' . wp_json_encode(get_option($T::ERROR)));
    foreach ($pairs as $new => $old) {
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM " . table($new)) === $old_rows[$old], "rows of $new were lost or added");
        check((int) $wpdb->get_var("SELECT COUNT(*) FROM " . table($old)) === $old_rows[$old], "the old table $old was changed");
    }
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM " . table('rsgp_review') . " r JOIN " . table('grp_google_review') . " o ON o.id = r.id AND o.review_id = r.review_id AND o.author_url = r.author_url AND o.time = r.time") === $old_rows['grp_google_review'], 'a copied review changed its id or content');
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM " . table('rsgp_review') . " WHERE seen IS NULL") === 0, 'copied reviews have no seen time');
    // A copy run again does not add to it.
    delete_option($T::DONE);
    check($T::run() === true && (int) $wpdb->get_var("SELECT COUNT(*) FROM " . table('rsgp_review')) === $old_rows['grp_google_review'], 'a second copy changed the rows');
    // Nothing is removed unless asked, and not while the original plugin is installed.
    $dropped = $T::drop_legacy();
    check($dropped === (RSGP\Includes\Migration::original_installed() ? 0 : 4), 'the old tables were dropped when they should not be, or not when they could be: ' . $dropped);
    foreach ($pairs as $old) {
        $wpdb->query("DROP TABLE IF EXISTS " . table($old));
    }
    check(!$T::legacy_exists() && $T::done() && review_count() === $new_total, 'the plugin lost its reviews with the old tables');
});

test('the copy keeps one row per author, the newest, with the other rows\' languages in the text table', function () {
    global $wpdb;
    $T = 'RSGP\\Includes\\Table_Migration';
    connect();
    $id      = widget();
    $reviews = table(Database::REVIEW_TABLE);
    $texts   = table(Database::TEXT_TABLE);
    $pairs   = $T::legacy();
    foreach ($pairs as $new => $old) {
        $wpdb->query("DROP TABLE IF EXISTS " . table($old));
        $wpdb->query("CREATE TABLE " . table($old) . " LIKE " . table($new));
        $wpdb->query("INSERT INTO " . table($old) . " SELECT * FROM " . table($new));
    }
    $before = render($id);
    $total  = review_count();
    // The original allowed a row per language: an older German one for an author, one with its words in the row and one in the text table.
    $from = table('grp_google_review');
    $wpdb->query("ALTER TABLE $from DROP INDEX rsgp_place_author");
    $alex = $wpdb->get_row("SELECT * FROM $from WHERE author_name = 'Alex Example'", ARRAY_A);
    foreach (array('de' => 'Sehr gut', 'fr' => null) as $lang => $text) {
        $row = array('id' => null, 'review_id' => 'old-' . $lang, 'language' => $lang, 'text' => $text, 'time' => $alex['time'] - 1000) + $alex;
        check($wpdb->insert($from, $row) === 1, "the older $lang row was not stored");
    }
    $wpdb->insert(table('grp_google_review_text'), array('review_id' => 'old-fr', 'lang' => 'fr', 'text' => 'Tres bien'));

    delete_option($T::DONE);
    check($T::run() === true, 'the copy failed: ' . wp_json_encode(get_option($T::ERROR)));
    check(review_count() === $total, 'the older rows were copied: ' . review_count() . ' of ' . $total);
    check((int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $reviews WHERE author_url = %s", $alex['author_url'])) === (int) $alex['id'], 'the newest row was not the one kept');
    foreach (array('de' => 'Sehr gut', 'fr' => 'Tres bien') as $lang => $text) {
        check($wpdb->get_var($wpdb->prepare("SELECT text FROM $texts WHERE review_id = %s AND lang = %s", $alex['review_id'], $lang)) === $text, "the $lang words were not kept under the kept row");
    }
    RSGP\Includes\Core\Core::clear_feed_cache();
    check(render($id) === $before, 'the widget changed after the copy');

    // A table from before review ids: the kept rows get one, and the other language still goes under it.
    $wpdb->query("ALTER TABLE $from DROP COLUMN review_id");
    delete_option($T::DONE);
    check($T::run() === true, 'the copy of a table without review ids failed: ' . wp_json_encode(get_option($T::ERROR)));
    $rid = $wpdb->get_var($wpdb->prepare("SELECT review_id FROM $reviews WHERE author_url = %s", $alex['author_url']));
    check(strlen((string) $rid) === 32 && $wpdb->get_var($wpdb->prepare("SELECT text FROM $texts WHERE review_id = %s AND lang = 'de'", $rid)) === 'Sehr gut', 'the German words were lost without review ids');
    foreach ($pairs as $old) {
        $wpdb->query("DROP TABLE IF EXISTS " . table($old));
    }
    connect();
});

test('the table copy works on a database without GET_LOCK, and never twice at once', function () {
    global $wpdb;
    $T = 'RSGP\\Includes\\Table_Migration';
    $row = function () use ($wpdb, $T) { return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $T::LOCK)); };
    $put = function ($ago) use ($wpdb, $T) { $wpdb->replace($wpdb->options, array('option_name' => $T::LOCK, 'option_value' => sprintf('%.0f', (microtime(true) - $ago) * 1000000), 'autoload' => 'no')); };
    add_filter('rsgp_tables_database_lock', '__return_false');
    delete_option($T::DONE);
    $put(5);
    check($T::run() === false && !$T::done(), 'it ran while another request held the lock');
    check($row() !== null, 'it released the lock of another request');
    $put($T::LOCK_SECONDS + 60);
    check($T::run() === true && $T::done(), 'a lock left behind was not taken over');
    check($row() === null, 'the lock was not released');
    delete_option($T::DONE);
    check($T::run() === true && $T::done() && $row() === null, 'it did not run without a lock in the way');
    remove_filter('rsgp_tables_database_lock', '__return_false');
});

test('exported reviews come back on an empty site, and importing twice changes nothing', function () {
    global $wpdb;
    $t = new RSGP\Includes\Transfer();
    connect();
    $id      = widget();
    $reviews = table(Database::REVIEW_TABLE);
    $texts   = table(Database::TEXT_TABLE);
    $alex    = $wpdb->get_row("SELECT * FROM $reviews WHERE author_name = 'Alex Example'");
    $wpdb->insert($texts, array('review_id' => $alex->review_id, 'lang' => 'de', 'text' => "Sehr gut \xF0\x9F\x98\x80"));
    $wpdb->query("UPDATE $reviews SET hide = 'y' WHERE author_name = 'Jordan Test'");
    $wpdb->query("UPDATE $reviews SET profile_photo_url = 'https://maps.googleapis.com/photo?key=TEST_KEY' WHERE author_name = 'Jordan Test'");
    $before = render($id);
    // Everything that has no row number in it.
    $all = function () use ($wpdb, $reviews, $texts) {
        $out = array();
        $out[] = $wpdb->get_results("SELECT r.review_id, r.rating, r.text, r.time, r.url, r.language, r.author_name, r.author_url, r.provider, r.images, r.reply, r.reply_time, r.hide, p.place_id FROM $reviews r JOIN " . table(Database::BUSINESS_TABLE) . " p ON p.id = r.google_place_id ORDER BY r.review_id", ARRAY_A);
        $out[] = $wpdb->get_results("SELECT review_id, lang, text FROM $texts ORDER BY review_id, lang", ARRAY_A);
        $out[] = $wpdb->get_results("SELECT place_id, name, photo, address, rating, url, map_url, website, review_count, updated, refresh, local_img, custom_photo FROM " . table(Database::BUSINESS_TABLE), ARRAY_A);
        $out[] = $wpdb->get_results("SELECT time, rating, review_count FROM " . table(Database::STATS_TABLE) . " ORDER BY time", ARRAY_A);
        return $out;
    };
    $was  = $all();
    $json = wp_json_encode($t->export());
    check(strpos($json, 'TEST_KEY') === false, 'the Google key is in the file');
    $total = review_count();

    foreach (array(Database::BUSINESS_TABLE, Database::REVIEW_TABLE, Database::TEXT_TABLE, Database::STATS_TABLE) as $table) {
        $wpdb->query('DELETE FROM ' . table($table));
    }
    $done = $t->import(json_decode($json, true));
    check(!is_wp_error($done) && $done['added'] === $total && $done['places'] === 1 && $done['skipped'] === 0, 'the import answered ' . wp_json_encode($done));
    check($all() == $was, 'what came back is not what was exported');
    RSGP\Includes\Core\Core::clear_feed_cache();
    check(render($id) === $before, 'the widget is different after the import');

    $done = $t->import(json_decode($json, true));
    check(!is_wp_error($done) && $done['added'] === 0 && $done['kept'] === $total && $done['places'] === 0 && $all() == $was, 'a second import changed something: ' . wp_json_encode($done));

    // What the site decided since stays, and a refresh finds the imported rows instead of adding its own.
    $wpdb->query("UPDATE $reviews SET hide = '' WHERE author_name = 'Jordan Test'");
    $t->import(json_decode($json, true));
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM $reviews WHERE author_name = 'Jordan Test' AND hide = ''") === 1, 'the import hid a review the site shows');
    connect();
    check(review_count() === $total, 'a refresh after the import added reviews twice');
});

test('an export that cannot read everything stops', function () {
    global $wpdb;
    $t = new RSGP\Includes\Transfer();
    connect();
    $stopped = function () use ($t) { try { $t->export(); } catch (RuntimeException $e) { return true; } return false; };
    check(!$stopped(), 'a good export stopped');
    foreach (array(Database::BUSINESS_TABLE, Database::REVIEW_TABLE, Database::TEXT_TABLE, Database::STATS_TABLE) as $name) {
        $fail = function ($sql) use ($name) { return strpos($sql, 'FROM ' . table($name) . ' ORDER') !== false ? 'SELECT * FROM no_such_table_9000' : $sql; };
        add_filter('query', $fail);
        $quiet = $wpdb->suppress_errors(true);
        check($stopped(), "a failed read of $name gave a file");
        $wpdb->suppress_errors($quiet);
        remove_filter('query', $fail);
    }
    $flag = RSGP\Includes\Table_Migration::DONE;
    delete_option($flag);
    check($stopped(), 'a file was made before the tables were copied');
    update_option($flag, '1');
});

test('a wrong or broken reviews file changes nothing it should not', function () {
    global $wpdb;
    $t = new RSGP\Includes\Transfer();
    foreach (array(null, 'text', array(), array('format' => 'other', 'version' => 1, 'places' => array()), array('format' => 'rsgp-reviews', 'version' => 2, 'places' => array()), array('format' => 'rsgp-reviews', 'version' => 1, 'places' => 'x')) as $bad) {
        check(is_wp_error($t->import($bad)), 'accepted: ' . wp_json_encode($bad));
    }
    $good = array('review_id' => 'r1', 'rating' => 5, 'time' => 1700000000, 'author_name' => 'A', 'author_url' => 'https://example.com/a');
    $file = function ($reviews) { return array('format' => 'rsgp-reviews', 'version' => 1, 'places' => array('junk', array('place_id' => "x' OR 1", 'name' => 'Bad', 'reviews' => array(1, 2)), array('place_id' => 'ChIJimport1', 'name' => 'Imported', 'website' => 'javascript:alert(1)', 'stats' => array('x', array('time' => 5)), 'reviews' => $reviews))); };
    $done = $t->import($file(array(
        $good,
        array('review_id' => 'r2', 'author_url' => 'https://example.com/A') + $good,
        array('review_id' => 'r3', 'author_url' => 'javascript:alert(1)') + $good,
        array('review_id' => 'r4', 'author_url' => 'https://example.com/4', 'rating' => 9) + $good,
        array('review_id' => array('x'), 'author_url' => 'https://example.com/5') + $good,
        array('review_id' => 'r6', 'author_url' => 'https://example.com/6', 'author_name' => str_repeat('n', 400), 'images' => 'javascript:x;https://example.com/i.jpg', 'texts' => array('en' => 'ok', 'no such language' => 'x', 'fr' => array('x'))) + $good,
        'junk',
    )));
    check($done === array('places' => 1, 'added' => 2, 'kept' => 1, 'skipped' => 6), 'the import answered ' . wp_json_encode($done));
    $row = $wpdb->get_row("SELECT * FROM " . table(Database::REVIEW_TABLE) . " WHERE review_id = 'r6'");
    check(strlen($row->author_name) === 255 && $row->images === 'https://example.com/i.jpg', 'the values were not cleaned: ' . wp_json_encode($row));
    check((int) $wpdb->get_var("SELECT COUNT(*) FROM " . table(Database::TEXT_TABLE)) === 1, 'a bad text was stored');
    check($wpdb->get_var("SELECT website FROM " . table(Database::BUSINESS_TABLE)) === null, 'a script address was stored');

    // A row the database refuses undoes the whole file.
    $fail = function ($sql) { return strpos($sql, "'r8'") !== false && strpos($sql, 'INSERT') === 0 ? 'INSERT INTO no_such_table_9000 VALUES (1)' : $sql; };
    add_filter('query', $fail);
    $quiet = $wpdb->suppress_errors(true);
    $res = $t->import($file(array(array('review_id' => 'r7', 'author_url' => 'https://example.com/7') + $good, array('review_id' => 'r8', 'author_url' => 'https://example.com/8') + $good)));
    $wpdb->suppress_errors($quiet);
    remove_filter('query', $fail);
    check(is_wp_error($res) && review_count() === 2, 'half a file was imported');
});

// Runs $fn while every query $match recognises is replaced by one the database refuses.
function with_broken_queries(callable $match, callable $fn) {
    global $wpdb;
    $break = function ($sql) use ($match) { return $match($sql) ? 'SELECT broken FROM' : $sql; };
    $shown = $wpdb->suppress_errors(true);
    add_filter('query', $break);
    try {
        return $fn();
    } finally {
        remove_filter('query', $break);
        $wpdb->suppress_errors($shown);
        $wpdb->last_error = '';
    }
}

test('a place or review the database refuses is reported, and the place is not marked as refreshed', function () {
    global $wpdb;
    $place = table(Database::BUSINESS_TABLE);
    $res = with_broken_queries(function ($sql) use ($place) { return strpos($sql, 'INSERT INTO `' . $place) === 0; }, 'connect');
    check($res['status'] === 'failed' && strpos($res['result']['error_message'], 'could not be saved') !== false, 'a place that was not saved counts as connected: ' . wp_json_encode($res));
    check(review_count() === 0, 'reviews were saved for a place that is not there');

    $review = table(Database::REVIEW_TABLE);
    $res = with_broken_queries(function ($sql) use ($review) { return strpos($sql, 'INSERT INTO `' . $review) === 0; }, 'connect');
    check($res['status'] === 'failed', 'reviews that were not saved count as saved');
    check(!$wpdb->get_var("SELECT updated FROM $place"), 'the place was marked as refreshed without its reviews');

    $wpdb->query('TRUNCATE TABLE ' . table(Database::STATS_TABLE));
    $res = with_broken_queries(function ($sql) { return strpos($sql, 'INSERT INTO `' . table(Database::STATS_TABLE)) === 0; }, 'connect');
    check($res['status'] === 'failed', 'rating history that was not saved counts as saved');

    $res = connect();
    check($res['status'] === 'success' && review_count() === 3 && $wpdb->get_var("SELECT updated FROM $place") > 0, 'the next try did not put it right');
    check(Refresh_Health::explain('The reviews could not be saved: The table is full.')[0] === 'database', 'the reason is not put in plain words');
});

test('two requests saving the same new place at once end up with one place and no double reviews', function () {
    global $wpdb;
    connect();
    // This request looks before the other one has written, so it finds neither the place nor any review.
    $blind = array();
    $hide = function ($sql) use (&$blind) {
        // The review is looked up twice, by its id and by its author.
        foreach (array(Database::BUSINESS_TABLE => 1, Database::REVIEW_TABLE => 2) as $name => $times) {
            if (strpos($sql, 'SELECT id FROM ' . table($name)) === 0 && (!isset($blind[$name]) || $blind[$name] < $times)) {
                $blind[$name] = isset($blind[$name]) ? $blind[$name] + 1 : 1;
                return 'SELECT NULL';
            }
        }
        return $sql;
    };
    $shown = $wpdb->suppress_errors(true);
    add_filter('query', $hide);
    $res = connect();
    remove_filter('query', $hide);
    $wpdb->suppress_errors($shown);
    check(array_sum($blind) === 3, 'the test did not hide what it should: ' . wp_json_encode($blind));
    check($res['status'] === 'success', 'the second request failed: ' . wp_json_encode($res['result']));
    check((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . table(Database::BUSINESS_TABLE)) === 1 && review_count() === 3, 'the place or its reviews are there twice');
    check((int) $wpdb->get_var('SELECT COUNT(*) FROM ' . table(Database::REVIEW_TABLE) . ' WHERE google_place_id NOT IN (SELECT id FROM ' . table(Database::BUSINESS_TABLE) . ')') === 0, 'a review belongs to no place');
});

test('a new photo replaces the old one only when it is complete', function () {
    $helper = new Connect_Helper();
    $url = 'https://lh3.googleusercontent.com/replace.jpg';
    $dir = wp_upload_dir();
    $file = $dir['path'] . '/rsgp-replace.jpg';
    file_put_contents($file, 'the old photo');
    $refuse = function () { return 'disk full'; };
    add_filter('wp_upload_bits', $refuse);
    $got = $helper->upload_image($url, 'rsgp-replace');
    remove_filter('wp_upload_bits', $refuse);
    check(file_exists($file) && file_get_contents($file) === 'the old photo', 'the old photo is gone although the new one could not be written');
    check($got === $dir['url'] . '/rsgp-replace.jpg', 'the old photo is no longer used: ' . $got);

    $got = $helper->upload_image($url, 'rsgp-replace');
    check($got === $dir['url'] . '/rsgp-replace.jpg' && file_get_contents($file) !== 'the old photo', 'the photo was not replaced: ' . $got);
    check(!glob($dir['path'] . '/rsgp-replace_new*'), 'the temporary file was left behind');
    unlink($file);
});

test('when only the newest reviews cannot be fetched, the place is connected and the admin is told', function () {
    $refuse = function ($pre, $args, $url) { return strpos($url, 'reviews_sort=newest') !== false ? new WP_Error('http_request_failed', 'Operation timed out') : $pre; };
    add_filter('pre_http_request', $refuse, 20, 3);
    $res = connect();
    remove_filter('pre_http_request', $refuse, 20);
    check($res['status'] === 'success' && review_count() === 3, 'a place whose reviews were saved counts as not connected');
    check(isset($res['result']['partial']) && strpos($res['result']['partial'], 'newest reviews') !== false, 'the missing half is not mentioned');
    check(!isset(connect()['result']['partial']), 'a complete connection is called partial');
});

test('one language that fails does not make a refresh that worked in another look like a failed one', function () {
    connect();
    $id = widget();
    wp_update_post(array('ID' => $id, 'post_content' => wp_slash(wp_json_encode(array('connections' => array(
        array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google', 'lang' => 'en'),
        array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google', 'lang' => 'fr'),
    ))))));
    $refuse = function ($pre, $args, $url) { return strpos($url, 'language=fr') !== false || strpos($url, 'languageCode=fr') !== false ? new WP_Error('http_request_failed', 'Operation timed out') : $pre; };
    add_filter('pre_http_request', $refuse, 20, 3);
    do_action('rsgp_revupd_schedule');
    remove_filter('pre_http_request', $refuse, 20);
    check(!Refresh_Health::backing_off(), 'the whole refresh is held off');
    check((bool) Refresh_Health::problems(), 'the failed language is not reported');
    // Looking up some other place says nothing about the failed one.
    google()->call('place', PID, null, 'TEST_KEY');
    check((bool) Refresh_Health::problems(), 'a search for a place cleared the report');
});

test('a review without text in the page language shows the words it does have', function () {
    global $wpdb;
    connect();
    $review = table(Database::REVIEW_TABLE);
    $text = table(Database::TEXT_TABLE);
    $wpdb->query("UPDATE $review SET text = NULL");
    $wpdb->query("UPDATE $text SET lang = 'sv'");
    $core = new Core();
    $feed = function ($options, $lang = null) {
        $conn = array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google') + ($lang ? array('lang' => $lang) : array());
        return json_decode(wp_json_encode(array('connections' => array($conn), 'options' => (object) $options)));
    };
    $with = count(array_filter($core->get_data($feed(array()))['reviews'], function ($r) { return !empty($r->text); }));
    check($with === (int) $wpdb->get_var("SELECT COUNT(DISTINCT review_id) FROM $text"), 'reviews lost their text: ' . $with);

    // The editor keeps what was hidden, whatever the widget's own limits, or it could not be shown again.
    $ids = array_map('intval', $wpdb->get_col("SELECT id FROM $review ORDER BY time DESC"));
    $wpdb->query("UPDATE $review SET hide = 'y' WHERE id = " . end($ids));
    $seen = wp_list_pluck($core->get_data($feed(array('reviews_limit' => 1, 'min_letter' => 5000)), true)['reviews'], 'id');
    check(array_map('intval', $seen) === array(end($ids)), 'with a limit and a minimum length the editor should hold the hidden review only: ' . wp_json_encode($seen));
    $seen = $core->get_data($feed(array('reviews_limit' => 1)), true)['reviews'];
    check(count($seen) === 2, 'the editor should show one review as a visitor would, and the hidden one: ' . count($seen));
});

test('an upgrade that fails is not recorded as done, and the next one finishes it without losing newer translations', function () {
    global $wpdb;
    connect();
    $text = table(Database::TEXT_TABLE);
    $review = table(Database::REVIEW_TABLE);
    $row = $wpdb->get_row("SELECT review_id, lang FROM $text LIMIT 1");
    $wpdb->update($text, array('text' => 'The newer words'), array('review_id' => $row->review_id, 'lang' => $row->lang));
    $wpdb->update($review, array('text' => 'The old words', 'language' => $row->lang), array('review_id' => $row->review_id));

    $activator = new RSGP\Includes\Activator(new Database());
    update_option('rsgp_version', '6.9.6');
    $ok = with_broken_queries(function ($sql) { return strpos($sql, 'ALTER TABLE') === 0; }, function () use ($activator) { return $activator->activate(false); });
    check($ok === false && get_option('rsgp_version') === '6.9.6', 'a failed upgrade was recorded as done');
    check(strpos((string) get_option('rsgp_last_error'), 'syntax') !== false, 'the reason was not kept: ' . get_option('rsgp_last_error'));

    check($activator->activate(false) === true && get_option('rsgp_version') === RSGP_SCHEMA_VERSION, 'the second try did not finish: ' . get_option('rsgp_last_error'));
    check($wpdb->get_var($wpdb->prepare("SELECT text FROM $text WHERE review_id = %s AND lang = %s", $row->review_id, $row->lang)) === 'The newer words', 'the upgrade put an old text over a newer one');

    // Nothing says the old tables were dealt with when the new ones could not even be removed.
    $done = RSGP\Includes\Table_Migration::DONE;
    $was = get_option($done);
    delete_option($done);
    $ok = with_broken_queries(function ($sql) { return strpos($sql, 'DROP TABLE') === 0; }, function () use ($activator) { return $activator->drop_db(false); });
    check($ok === false && review_count() === 3, 'tables that could not be removed count as removed');
    check(get_option($done) === false, 'a failed removal marked the copy of the old tables as done');
    update_option($done, $was);

    // The hold of a deactivation survives an upgrade that a page still loading notices, and ends when somebody activates the plugin.
    $hold = RSGP\Includes\Migration::HOLD;
    update_option($hold, time());
    update_option('rsgp_version', '6.9.6');
    delete_option('rsgp_upgrade_tried');
    $activator->check_version();
    check(get_option('rsgp_version') === RSGP_SCHEMA_VERSION && get_option($hold) !== false, 'an automatic upgrade ended the hold');
    $activator->activate(false);
    check(get_option($hold) === false, 'activating did not end the hold');
});

test('two refreshes never run at once, with or without a database lock', function () {
    connect();
    widget();
    $table = 'RSGP\\Includes\\Table_Migration';
    // Another connection holds it: the same connection could take its own lock twice.
    $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    $name = $GLOBALS['wpdb']->prefix . 'rsgp_refresh';
    check($other->get_var("SELECT GET_LOCK('$name', 1)") === '1', 'the test could not take the lock');
    $GLOBALS['rsgp_fake_calls'] = array();
    do_action('rsgp_revupd_schedule');
    check(!$GLOBALS['rsgp_fake_calls'], 'refreshed while another refresh was running');
    $other->query("SELECT RELEASE_LOCK('$name')");

    add_filter('rsgp_tables_database_lock', '__return_false');
    $lock = $table::take('rsgp_refresh', 'rsgp_refresh_lock', 0);
    do_action('rsgp_revupd_schedule');
    check($lock !== '' && !$GLOBALS['rsgp_fake_calls'], 'refreshed while another refresh was running, without database locks');
    $table::unlock($lock);
    do_action('rsgp_revupd_schedule');
    check(count($GLOBALS['rsgp_fake_calls']) > 0, 'the lock was not given back');
    remove_filter('rsgp_tables_database_lock', '__return_false');
    check((int) $GLOBALS['wpdb']->get_var("SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'rsgp_refresh_lock'") === 0, 'the lock row was left behind');
});

test('changes to the key are logged with who made them, never with the key', function () {
    $log = 'RSGP\\Includes\\Activity_Log';
    delete_option($log::OPTION);
    wp_set_current_user(1);
    RSGP\Includes\Google_Key::save('SECRET_KEY_9000');
    RSGP\Includes\Google_Key::save('SECRET_KEY_9000');
    wp_set_current_user(0);
    $all = $log::all();
    check(count($all) === 1 && $all[0]['user'] === 'admin' && strpos($all[0]['what'], 'key') !== false, 'the log holds ' . wp_json_encode($all));
    check(strpos(wp_json_encode($all), 'SECRET') === false, 'the key is in the log');
    for ($i = 0; $i < 60; $i++) $log::add('Entry <b>' . $i . '</b>');
    check(count($log::all()) === $log::KEEP && $log::all()[0]['what'] === 'Entry <b>59</b>', 'the log does not keep the newest entries only');
    ob_start();
    $log::render();
    $html = ob_get_clean();
    check(strpos($html, 'Entry &lt;b&gt;59') !== false, 'the log prints an entry as markup');
});

test('the Places page knows which reviewer photos still load from Google', function () {
    global $wpdb;
    connect();
    $review = table(Database::REVIEW_TABLE);
    $wpdb->query("UPDATE $review SET profile_photo_url = 'https://example.org/.googleusercontent./a.jpg'");
    $dao = new Google_Dao(new Connect_Helper());
    check((int) $dao->get_places()[0]->remote_photos === 0, 'photos on this site count as Google\'s');
    $wpdb->query("UPDATE $review SET profile_photo_url = 'https://lh3.googleusercontent.com/a/x=s128' LIMIT 2");
    check((int) $dao->get_places()[0]->remote_photos === 2, 'photos on Google\'s servers are not counted');
});

test('a widget stays within its budget, also with 10,000 reviews and 100 places', function () {
    global $wpdb;
    $budget = json_decode(file_get_contents('/var/www/rsgp-tests/budgets.json'), true)['render'];
    connect();
    $id = widget();
    $queries = function ($fn) use ($wpdb) { $before = $wpdb->num_queries; $fn(); return $wpdb->num_queries - $before; };
    wp_cache_flush();
    $cold = $queries(function () use ($id) { render($id); });
    wp_cache_flush();
    $warm = $queries(function () use ($id) { render($id); });
    check($cold <= $budget['cold_queries'], "the first view takes $cold queries");
    check($warm <= $budget['warm_queries'], "a later view takes $warm queries");

    $place = (int) $wpdb->get_var('SELECT id FROM ' . table(Database::BUSINESS_TABLE));
    foreach (array_chunk(range(1, 10000), 1000) as $chunk) {
        $rows = array();
        foreach ($chunk as $i) $rows[] = "($place, 'big$i', 5, " . (1700000000 + $i) . ", 'https://example.com/u/$i', 'en', 'Reviewer $i', 'A review of ordinary length, number $i, with a few words in it.')";
        check($wpdb->query('INSERT INTO ' . table(Database::REVIEW_TABLE) . ' (google_place_id, review_id, rating, time, author_url, language, author_name, text) VALUES ' . implode(',', $rows)) === count($rows), 'the large data was not written: ' . $wpdb->last_error);
    }
    for ($i = 1; $i < 100; $i++) $wpdb->insert(table(Database::BUSINESS_TABLE), array('place_id' => 'big' . $i, 'name' => 'Place ' . $i));
    $post = get_post($id);
    $content = json_decode($post->post_content, true);
    $content['options']['reviews_limit'] = 50;
    wp_update_post(array('ID' => $id, 'post_content' => wp_slash(wp_json_encode($content))));
    RSGP\Includes\Core\Core::clear_feed_cache();
    $from = memory_get_usage();
    if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
    $start = microtime(true);
    $html = render($id);
    $seconds = microtime(true) - $start;
    $megabytes = (memory_get_peak_usage() - $from) / MB_IN_BYTES;
    check(strpos($html, 'Reviewer ') !== false, 'the large widget shows nothing');
    check($seconds <= $budget['large_seconds'], sprintf('10,000 reviews take %.2f seconds', $seconds));
    check(!function_exists('memory_reset_peak_usage') || $megabytes <= $budget['large_megabytes'], sprintf('10,000 reviews take %.0f MB', $megabytes));
    $dao = new Google_Dao(new Connect_Helper());
    $start = microtime(true);
    $places = $queries(function () use ($dao) { check(count($dao->get_places()) === 100, 'not all places are listed'); });
    $list = microtime(true) - $start;
    check($places <= $budget['places_queries'] && $list <= $budget['large_seconds'], "listing 100 places takes $places queries and $list seconds");
    printf("  queries: first view %d, later view %d; 10,000 reviews: %.2f s, %.0f MB; 100 places: %d queries, %.2f s\n", $cold, $warm, $seconds, $megabytes, $places, $list);
});

test('the scheduled refresh updates places and keeps reviews when Google fails', function () {
    connect();
    widget();
    do_action('rsgp_revupd_schedule');
    check(count($GLOBALS['rsgp_fake_calls']) > 0, 'cron made no request');
    check(strpos((string) get_option('rsgp_revupd_cron_log'), 'Executed at') === 0, 'cron left no log');
    update_option('rsgp_test_google', 'billing');
    do_action('rsgp_revupd_schedule');
    check(review_count() === 3, 'reviews were lost');
    check((bool) get_option('rsgp_google_api_error'), 'cron failure was not recorded');
});

// Signed in as a manager of the test place, without the browser part (tests/security/run.py goes through that).
function manage_business($mode = '') {
    Business_Profile::save_client('TEST_CLIENT', 'TEST_SECRET');
    $seal = new ReflectionMethod(Business_Profile::class, 'seal');
    if (PHP_VERSION_ID < 80100) $seal->setAccessible(true);
    update_option(Business_Profile::TOKEN, $seal->invoke(null, 'TEST_REFRESH'));
    update_option(Business_Profile::SITE, RSGP\Includes\Google_Key::host());
    update_option('rsgp_test_business', '');
    list($message, $bad) = (new Business_Profile(new Google_Dao(new Connect_Helper())))->link_again();
    check(!$bad && strpos($message, '1 place') !== false, 'the place was not found in the account: ' . $message);
    update_option('rsgp_test_business', $mode);
    // What is stored was stored a while ago, not in this very second.
    global $wpdb;
    RSGP\Includes\Retention::ready();
    $wpdb->query('UPDATE ' . table(Database::REVIEW_TABLE) . ' SET seen = ' . (time() - 60));
}

// A new Google_Utils each time, as each request has.
function refresh_business($local_img = false) {
    return google()->call('refresh', PID, 'en', '', $local_img);
}

function by_author() {
    global $wpdb;
    return $wpdb->get_results('SELECT author_name, r.* FROM ' . table(Database::REVIEW_TABLE) . ' r ORDER BY id', OBJECT_K);
}

test('a managed business is read in full, over the reviews the Places API brought', function () {
    global $wpdb;
    connect();
    $id = widget();
    $was = by_author();
    $wpdb->update(table(Database::REVIEW_TABLE), array('hide' => 'y'), array('id' => $was['Alex Example']->id));
    $wpdb->insert(table(Database::TEXT_TABLE), array('review_id' => $was['Alex Example']->review_id, 'lang' => 'de', 'text' => 'Sehr nett.'));
    $wpdb->insert(table(Database::TEXT_TABLE), array('review_id' => $was['Sam Sample']->review_id, 'lang' => 'de', 'text' => 'Gutes Essen.'));
    manage_business();
    $GLOBALS['rsgp_fake_calls'] = array();
    $res = refresh_business();
    check($res['status'] === 'success', 'refused: ' . wp_json_encode($res));
    check(!preg_grep('/(maps|places)\.googleapis/', wp_list_pluck($GLOBALS['rsgp_fake_calls'], 'url')), 'the Places API was asked too');
    $now = by_author();
    check(array_keys($now) === array('Alex Example', 'Sam Sample', 'Casey Invented', 'Robin Made Up'), 'stored: ' . implode(', ', array_keys($now)));
    check($now['Alex Example']->id === $was['Alex Example']->id && $now['Sam Sample']->id === $was['Sam Sample']->id, 'a known review got a new row');
    check($now['Alex Example']->hide === 'y', 'a hidden review came back');
    check($now['Alex Example']->author_url === $was['Alex Example']->author_url, 'the link to the reviewer was lost');
    check($now['Alex Example']->reply === 'Thank you, Alex!' && !$now['Casey Invented']->reply, 'the replies are not the approved ones');
    check((int) $now['Sam Sample']->rating === 2 && (int) $now['Sam Sample']->time === strtotime('2026-06-15T03:00:00Z'), 'an edited review was not updated');
    $texts = $wpdb->get_results('SELECT CONCAT(review_id, lang) AS k, text FROM ' . table(Database::TEXT_TABLE), OBJECT_K);
    check($texts[$now['Alex Example']->review_id . 'de']->text === 'Sehr nett.', 'a translation did not move along');
    check(!isset($texts[$now['Sam Sample']->review_id . 'de']), 'the translation of words that were edited stayed');
    check($texts[$now['Robin Made Up']->review_id . 'en']->text === 'Sehr gut!', 'not the original words');
    check(count($texts) === 4, count($texts) . ' texts are stored');
    $html = render($id);
    check(strpos($html, 'Robin Made Up') !== false && strpos($html, 'Casey Invented') !== false, 'a review without a profile link is not shown');
    check(strpos($html, 'Alex Example') === false && strpos($html, 'Jordan Test') === false, 'a hidden or deleted review is shown');

    refresh_business();
    check(array_keys(by_author()) === array_keys($now) && by_author()['Robin Made Up']->id === $now['Robin Made Up']->id, 'the second refresh changed the rows');
    $place = $wpdb->get_row('SELECT * FROM ' . table(Database::BUSINESS_TABLE));
    check((int) $place->review_count === 4 && (float) $place->rating === 4.0, 'the rating and count are not the ones of the Business Profile');
});

test('an answer that is cut short, empty or refused removes nothing', function () {
    connect();
    foreach (array('broken' => 'failed', 'cut' => 'success', 'empty' => 'failed', 'revoked' => 'failed') as $mode => $status) {
        manage_business($mode);
        $res = refresh_business();
        check($res['status'] === $status, "$mode: " . wp_json_encode($res));
        check(isset(by_author()['Jordan Test']), "$mode: a review was removed");
    }
    check(strpos($res['result']['error_message'], 'Connect again') !== false, 'the ended access is not explained: ' . $res['result']['error_message']);
    $why = Refresh_Health::explain($res['result']['error_message']);
    check($why[0] === 'business', 'reported as ' . $why[0]);
});

test('reviews of a Business Profile go when Google has not confirmed them for 30 days', function () {
    global $wpdb;
    connect();
    manage_business('cut');
    refresh_business();
    $reviews = table(Database::REVIEW_TABLE);
    $wpdb->query($wpdb->prepare("UPDATE $reviews SET seen = %d", time() - 29 * DAY_IN_SECONDS));
    do_action('wp_scheduled_delete');
    check(review_count() === 4, 'removed too early');
    Business_Profile::disconnect();
    $wpdb->query($wpdb->prepare("UPDATE $reviews SET seen = %d", time() - 31 * DAY_IN_SECONDS));
    do_action('wp_scheduled_delete');
    check(array_keys(by_author()) === array('Jordan Test'), 'left: ' . implode(', ', array_keys(by_author())));
});

test('after a disconnect the Places API goes on with the same reviews', function () {
    connect();
    manage_business();
    refresh_business();
    $was = by_author();
    Business_Profile::disconnect();
    check(!get_option(Business_Profile::TOKEN) && Business_Profile::location(PID) === '', 'still connected');
    connect();
    $now = by_author();
    check($now['Alex Example']->id === $was['Alex Example']->id && strpos($now['Alex Example']->review_id, Business_Profile::PREFIX) !== 0, 'the review was not taken over');
    check(count($now) === count(array_unique(wp_list_pluck($now, 'id'))) && review_count() === 5, review_count() . ' reviews are stored');
});

test('a refresh that started earlier does not remove what a later one stored', function () {
    global $wpdb;
    connect();
    manage_business();
    $wpdb->query('UPDATE ' . table(Database::REVIEW_TABLE) . " SET seen = " . (time() + 60) . " WHERE author_name = 'Jordan Test'");
    refresh_business();
    check(isset(by_author()['Jordan Test']), 'removed');
});

test('a review chosen for removal and sent again in the meantime stays', function () {
    global $wpdb;
    connect();
    manage_business();
    $dao  = new Google_Dao(new Connect_Helper());
    $rows = $dao->review_rows($wpdb->get_var('SELECT id FROM ' . table(Database::BUSINESS_TABLE)));
    $wpdb->query('UPDATE ' . table(Database::REVIEW_TABLE) . " SET seen = " . time() . " WHERE author_name = 'Jordan Test'");
    check($dao->delete_reviews($rows) === 2 && array_keys(by_author()) === array('Jordan Test'), 'left: ' . implode(', ', array_keys(by_author())));
});

test('a reviewer removed on request does not come back with the next full refresh', function () {
    global $wpdb;
    connect();
    manage_business();
    $privacy = new RSGP\Includes\Privacy(new Google_Dao(new Connect_Helper()));
    $privacy->remove($privacy->find(array('names' => array('Alex Example'))), true);
    refresh_business();
    check(!isset(by_author()['Alex Example']) && isset(by_author()['Robin Made Up']), 'a review removed before the full read came back');
    $privacy->remove($privacy->find(array('names' => array('Robin Made Up'))), true);
    refresh_business();
    check(!isset(by_author()['Robin Made Up']), 'a review removed after it came back');
    // The Places API sends the same review of Alex, with a profile link.
    Business_Profile::disconnect();
    connect();
    check(!isset(by_author()['Alex Example']) && isset(by_author()['Jordan Test']), 'the Places API brought a removed review back');
});

test('the scheduled refresh reads a managed business without a Places key, and not on a copy of the site', function () {
    connect();
    widget();
    manage_business();
    update_option('rsgp_google_api_key', '');
    do_action('rsgp_revupd_schedule');
    check(isset(by_author()['Robin Made Up']), 'not refreshed');
    check(!in_array('nokey', array_column(Refresh_Health::problems(), 2), true), 'a key is asked for');
    global $wpdb;
    $wpdb->insert(table(Database::BUSINESS_TABLE), array('place_id' => 'unmanaged', 'name' => 'Not managed', 'refresh' => 1));
    check(in_array('nokey', array_column(Refresh_Health::problems(), 2), true), 'a place that does need the key goes unnoticed');
    update_option(Business_Profile::SITE, 'other.example.com');
    check(Business_Profile::location(PID) === '', 'a copy of the site uses the access');
    $GLOBALS['rsgp_fake_calls'] = array();
    list(, $bad) = (new Business_Profile(new Google_Dao(new Connect_Helper())))->link_again();
    check($bad && !$GLOBALS['rsgp_fake_calls'], 'a copy of the site can still list the businesses');
    update_option(Business_Profile::SITE, RSGP\Includes\Google_Key::host());
    update_option('rsgp_test_business', 'off');
    check(Business_Profile::location(PID) === '', 'the switch does not switch it off');
});

test('photos of reviewers are copied to the site once, and reviews of a Business Profile stay out of the export', function () {
    connect();
    manage_business();
    refresh_business(true);
    $photo = by_author()['Alex Example']->profile_photo_url;
    check(strpos($photo, '/uploads/') !== false, 'not copied: ' . $photo);
    $GLOBALS['rsgp_fake_calls'] = array();
    refresh_business(true);
    check(!preg_grep('/lh3\.googleusercontent/', wp_list_pluck($GLOBALS['rsgp_fake_calls'], 'url')), 'copied again');
    check(by_author()['Alex Example']->profile_photo_url === $photo, 'the photo changed');
    check(strpos(wp_json_encode((new RSGP\Includes\Transfer())->export()), 'Robin Made Up') === false, 'exported');
});

test('the saved secrets cannot be read in the database or the debug information', function () {
    connect();
    manage_business();
    check(strpos(get_option(Business_Profile::SECRET) . hex2bin(get_option(Business_Profile::SECRET)), 'TEST_SECRET') === false, 'the client secret is readable');
    check(strpos(get_option(Business_Profile::TOKEN) . hex2bin(get_option(Business_Profile::TOKEN)), 'TEST_REFRESH') === false, 'the access is readable');
    $saved = get_option(Business_Profile::SECRET);
    Business_Profile::save_client('TEST_CLIENT', '');
    check(get_option(Business_Profile::SECRET) === $saved, 'an empty box removed the secret');
});

// The security tests that follow start from a site with one place and a widget that is on no page.
reset_state();
connect();
widget();

if ($GLOBALS['failures']) {
    echo "\n" . count($GLOBALS['failures']) . " failure(s):\n  " . implode("\n  ", $GLOBALS['failures']) . "\n";
    exit(1);
}
echo "\nAll integration tests passed.\n";
