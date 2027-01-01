<?php
// Moving a site from the original plugin to this one and back again, on a real database. Run with: scripts/ci migration
// One phase per call, because which plugins are active changes between them: wp eval-file run.php <phase>

const PID = 'ChIJfakeTestPlace000000001';
const BULK = 10000;
// badge_left is how a badge was saved before badges had their own layout; sites still have it.
const LAYOUTS = array('list', 'grid', 'slider', 'rating', 'badge', 'badge_left');

$GLOBALS['failures'] = array();

function check($cond, $message) {
    if (!$cond) $GLOBALS['failures'][] = $message;
}

// Everything a visitor can see of the saved widgets: each layout by shortcode, a page with the old shortcode and block, a sidebar widget.
function snapshot() {
    $seed = get_option('mig_test_seed');
    $out = array();
    foreach ($seed['widgets'] as $layout => $id) {
        $out[$layout] = (string) do_shortcode('[grw id=' . $id . ']');
    }
    $out['page'] = do_shortcode(do_blocks(get_post($seed['page'])->post_content));
    ob_start();
    dynamic_sidebar('rsgp-test-sidebar');
    $out['sidebar'] = ob_get_clean();
    // Expected differences only: the two plugins serve files from different folders, one script function was renamed, and the
    // badge shuffles its phrases on every load.
    return array_map(function ($html) {
        $html = str_replace(
            array('widget-google-reviews/assets', 'appsunder-reviews-for-google-places/assets', 'rplg_leave_review_window', 'rsgp_leave_review_window'),
            array('PLUGIN/assets', 'PLUGIN/assets', 'leave_review_window', 'leave_review_window'),
            $html
        );
        // How the original 7.3.3 differs from 7.2 in markup only: where the broken image fallback and the popup address live, a slider
        // setting added later that is off unless chosen, and (below) an id on each review.
        $html = preg_replace('/ (data-fallback|onerror|data-reviews)(="[^"]*")?/', '', $html);
        $html = str_replace('&quot;loop&quot;:false,', '', $html);
        // 7.3.3 marks each review with its row id, for a "read more" popup it added.
        $html = preg_replace('/(class="[^"]*(?:wp-google-review|grw-review)[^"]*") data-id="[0-9]+"/', '$1', $html);
        $html = preg_replace('#<div class="rpi-badge-feed">.*?</div>#s', '<div class="rpi-badge-feed">PHRASE</div>', $html);
        $html = preg_replace_callback('/"phrases":(\[[^\]]*\])/', function ($m) {
            $phrases = json_decode($m[1], true);
            sort($phrases);
            return '"phrases":' . wp_json_encode($phrases);
        }, htmlspecialchars_decode($html, ENT_QUOTES));
        return trim(preg_replace(array('/\?ver=[0-9.]+/', '/>\s+</'), array('', '><'), $html));
    }, $out);
}

function compare_with_original() {
    $before = get_option('mig_test_before');
    foreach (snapshot() as $name => $html) {
        $was = $before[$name];
        if ($html === $was) continue;
        $at = strspn($html ^ $was, "\0");
        $from = max(0, $at - 60);
        check(false, $name . ' differs from the original at byte ' . $at . "\n      was: " . substr($was, $from, 200) . "\n      now: " . substr($html, $from, 200));
    }
}

function count_rows($sql) {
    global $wpdb;
    return (int) $wpdb->get_var(str_replace('{p}', $wpdb->prefix, $sql));
}

function posts_of($type) {
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", $type));
}

// Runs with only the original plugin active.
function phase_seed() {
    global $wpdb;
    $ns = 'WP_Rplg_Google_Reviews\\Includes\\Core\\';
    update_option('grw_google_api_key', 'TEST_KEY');
    $helper = new ReflectionClass($ns . 'Connect_Helper');
    $helper = $helper->newInstance();
    $dao_class = $ns . 'Google_Dao';
    $dao = new $dao_class($helper);
    $old = $ns . 'Google_Api_Old';
    $new = $ns . 'Google_Api_New';
    $utils = $ns . 'Google_Utils';
    $res = (new $utils(new $old($dao, $helper), new $new($dao, $helper), $dao))->call('connect', PID, null, 'TEST_KEY', false);
    check($res['status'] === 'success', 'the original plugin could not connect the place: ' . wp_json_encode($res));
    $wpdb->query("UPDATE {$wpdb->prefix}grp_google_review SET hide = 'y' ORDER BY id DESC LIMIT 1");

    $widgets = array();
    foreach (LAYOUTS as $layout) {
        $widgets[$layout] = wp_insert_post(array(
            'post_type'    => 'grw_feed',
            'post_status'  => 'publish',
            'post_title'   => 'Widget ' . $layout,
            'post_content' => wp_slash(wp_json_encode(array(
                'connections' => array(array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google')),
                'options'     => array('view_mode' => $layout),
            ))),
        ));
    }
    update_option('grw_feed_ids', implode(',', $widgets));

    $page = wp_insert_post(array(
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_title'   => 'Reviews',
        'post_content' => "<!-- wp:shortcode -->[grw id={$widgets['list']}]<!-- /wp:shortcode -->\n\n<!-- wp:widget-google-reviews/reviews {\"id\":\"{$widgets['grid']}\"} /-->",
    ));
    update_option('widget_grw_widget', array(2 => array('title' => 'Our reviews', 'feed_id' => (string) $widgets['list']), '_multiwidget' => 1));
    update_option('sidebars_widgets', array('rsgp-test-sidebar' => array('grw_widget-2'), 'array_version' => 3));

    update_option('grw_demand_assets', 'true');
    update_option('grw_freq_revs_upd', 'weekly');
    delete_option('grw_revupd_cron_log');
    add_option('grw_revupd_cron_log', str_repeat('line ', 200), '', 'no');
    update_option('grw_some_later_setting', array('a' => 1, 'b' => array('c' => 'd')));

    // A long review history on a second place, which no widget shows.
    $wpdb->query("INSERT INTO {$wpdb->prefix}grp_google_place (place_id, name) VALUES ('ChIJfakeBulkPlace000000002', 'Bulk Place')");
    $bulk = (int) $wpdb->insert_id;
    foreach (array_chunk(range(1, BULK), 500) as $chunk) {
        $rows = array();
        foreach ($chunk as $i) {
            $rows[] = "($bulk, 'bulk$i', 5, 1700000000, 'https://example.com/u/$i', 'en')";
        }
        $written = $wpdb->query("INSERT INTO {$wpdb->prefix}grp_google_review (google_place_id, review_id, rating, time, author_url, language) VALUES " . implode(',', $rows));
        if ($written !== count($rows)) {
            fwrite(STDERR, 'FAIL seeding wrote ' . var_export($written, true) . ' of ' . count($rows) . " rows: " . $wpdb->last_error . "\n");
            exit(1);
        }
    }

    update_option('mig_test_seed', array('widgets' => $widgets, 'page' => $page, 'reviews' => count_rows('SELECT COUNT(*) FROM {p}grp_google_review')), false);
}

// A second request after seeding, so the sidebar and widgets are registered the way a visitor's request has them.
function phase_before() {
    $shot = snapshot();
    foreach ($shot as $name => $html) {
        check($name === 'rating' || strpos($html, 'wp-gr') !== false, 'the original plugin shows nothing for ' . $name);
    }
    check(strpos($shot['list'], 'Alex Example') !== false, 'the original plugin does not show the review');
    update_option('mig_test_before', $shot, false);
}

// The moment during an install when ours is activated and the original is not yet switched off.
function phase_both() {
    check(defined('GRW_VERSION') && defined('RSGP_VERSION'), 'both plugins should be active');
    compare_with_original();
}

// The original gone without being switched off, as when its folder is deleted: nothing clears its schedule, and only the next request
// notices. Further down it is switched off the ordinary way.
function phase_vanish() {
    update_option('active_plugins', array_values(array_diff(get_option('active_plugins'), array('widget-google-reviews/grw.php'))));
    wp_schedule_event(time() + DAY_IN_SECONDS, 'weekly', 'grw_revupd_schedule');
    wp_schedule_single_event(time() + 2 * DAY_IN_SECONDS, 'grw_revupd_schedule');
    check((bool) wp_next_scheduled('grw_revupd_schedule'), 'the old schedule was not planted');
    check(get_option('rsgp_prefix_migrated') === false, 'the migration is marked done while the original runs');
}

// Only ours.
function phase_upgraded() {
    $seed = get_option('mig_test_seed');
    check(!defined('GRW_VERSION') && defined('RSGP_VERSION'), 'only this plugin should be active');
    check((bool) get_option('rsgp_prefix_migrated'), 'the migration did not run');
    check(posts_of('rsgp_feed') === count($seed['widgets']) && posts_of('grw_feed') === 0, 'the widgets were not moved');
    foreach (array('google_api_key', 'demand_assets', 'freq_revs_upd', 'feed_ids', 'some_later_setting', 'revupd_cron_log') as $name) {
        check(get_option('rsgp_' . $name) == get_option('grw_' . $name), 'setting not carried over: ' . $name);
        check(get_option('grw_' . $name) !== false, 'original setting removed: ' . $name);
    }
    check(count_rows("SELECT COUNT(*) FROM {p}options WHERE option_name = 'rsgp_revupd_cron_log' AND autoload IN ('no','off')") === 1, 'the log is now autoloaded');
    // The plugin's own tables hold a copy, with the same ids; the original's tables are as they were.
    check(\RSGP\Includes\Table_Migration::done(), 'the reviews were not copied to the plugin\'s own tables');
    check(count_rows('SELECT COUNT(*) FROM {p}rsgp_review') === $seed['reviews'], 'reviews were lost or duplicated in the copy');
    check(count_rows('SELECT COUNT(*) FROM {p}grp_google_review') === $seed['reviews'], 'the original plugin\'s reviews table was changed');
    check(count_rows("SELECT COUNT(*) FROM {p}rsgp_review WHERE hide <> ''") === 1, 'the hidden review is no longer hidden');
    check(count_rows('SELECT COUNT(*) FROM {p}rsgp_place') === count_rows('SELECT COUNT(*) FROM {p}grp_google_place'), 'places were lost in the copy');
    check(count_rows('SELECT COUNT(*) FROM {p}rsgp_review r JOIN {p}grp_google_review o ON o.id = r.id AND o.review_id = r.review_id AND o.author_url = r.author_url AND o.rating = r.rating AND o.time = r.time') === $seed['reviews'], 'a copied review does not match its original by id');
    check(count_rows('SELECT COUNT(*) FROM {p}rsgp_review_text') === count_rows('SELECT COUNT(*) FROM {p}grp_google_review_text'), 'review texts were lost in the copy');
    check(count_rows('SELECT COUNT(*) FROM {p}rsgp_review WHERE seen IS NULL') === 0, 'copied reviews have no seen time');
    check(wp_get_schedule('rsgp_revupd_schedule') === 'weekly', 'the refresh is scheduled ' . var_export(wp_get_schedule('rsgp_revupd_schedule'), true) . ', not weekly as it was');
    check(!wp_next_scheduled('grw_revupd_schedule'), 'the old refresh is still scheduled');
    compare_with_original();
}

// Running it again, or after it was interrupted, changes nothing that exists.
function phase_repeat() {
    $report = \RSGP\Includes\Migration::run();
    check($report['options'] === 0 && $report['widgets'] === 0, 'a second run changed something: ' . wp_json_encode($report));

    // The copy of the tables, run again with the flag off, gives the same rows and does not add to them.
    $before = count_rows('SELECT COUNT(*) FROM {p}rsgp_review');
    delete_option(\RSGP\Includes\Table_Migration::DONE);
    $start = microtime(true);
    check(\RSGP\Includes\Table_Migration::run() === true, 'running the table copy again failed');
    printf("table copy of %d reviews: %.3fs\n", $before, microtime(true) - $start);
    check(count_rows('SELECT COUNT(*) FROM {p}rsgp_review') === $before, 'a second table copy changed the number of reviews');

    delete_option('rsgp_prefix_migrated');
    $language = get_option('rsgp_language');
    update_option('rsgp_freq_revs_upd', 'monthly');
    delete_option('rsgp_demand_assets');
    $start = microtime(true);
    \RSGP\Includes\Migration::maybe_run();
    printf("migration with %d reviews: %.3fs\n", BULK, microtime(true) - $start);
    check(get_option('rsgp_freq_revs_upd') === 'monthly', 'a newer setting was overwritten');
    check(get_option('rsgp_demand_assets') === 'true', 'a missing setting was not restored');
    check(get_option('rsgp_language') === $language, 'language changed');
    update_option('rsgp_freq_revs_upd', 'weekly');
}

// Ours switched off and the original back on: the rollback.
function phase_rolledback() {
    $seed = get_option('mig_test_seed');
    check(defined('GRW_VERSION') && !defined('RSGP_VERSION'), 'only the original plugin should be active');
    check(posts_of('grw_feed') === count($seed['widgets']), 'the original plugin cannot see its widgets');
    compare_with_original();
}

$phase = $args[0];
call_user_func('phase_' . $phase);

if ($GLOBALS['failures']) {
    echo "FAIL $phase\n  " . implode("\n  ", $GLOBALS['failures']) . "\n";
    exit(1);
}
echo "PASS $phase\n";
