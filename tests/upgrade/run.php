<?php
// A site running an earlier release of this plugin, given this code. Up to 1.3.2 the plugin had another name, so this one is installed
// next to it and activated; from 1.4.0 on a WordPress update replaces the files and nothing is activated. Run with: scripts/ci upgrade. One phase per call, because the plugin's files change between them.

const PID = 'ChIJfakeTestPlace000000001';
const LAYOUTS = array('list', 'grid', 'slider', 'rating', 'badge');

$GLOBALS['failures'] = array();

function check($cond, $message) {
    if (!$cond) $GLOBALS['failures'][] = $message;
}

// Everything a visitor can see of the saved widgets: each layout by shortcode, a page with a shortcode and the block, a sidebar widget.
function snapshot() {
    $seed = get_option('upg_test_seed');
    $out = array();
    foreach ($seed['widgets'] as $layout => $id) {
        $out[$layout] = (string) do_shortcode('[rsgp_reviews id=' . $id . ']');
    }
    $out['page'] = do_shortcode(do_blocks(get_post($seed['page'])->post_content));
    ob_start();
    dynamic_sidebar('rsgp-test-sidebar');
    $out['sidebar'] = ob_get_clean();
    // Expected differences only: the version and the folder on asset addresses, and the badge shuffles its phrases on every load.
    return array_map(function ($html) {
        $html = preg_replace('#<div class="rpi-badge-feed">.*?</div>#s', '<div class="rpi-badge-feed">PHRASE</div>', $html);
        $html = preg_replace_callback('/"phrases":(\[[^\]]*\])/', function ($m) {
            $phrases = json_decode($m[1], true);
            sort($phrases);
            return '"phrases":' . wp_json_encode($phrases);
        }, htmlspecialchars_decode($html, ENT_QUOTES));
        return trim(preg_replace(array('/\?ver=[0-9.]+/', '/>\s+</', '#/plugins/reviews-showcase-google-places/#'), array('', '><', '/plugins/appsunder-reviews-for-google-places/'), $html));
    }, $out);
}

function compare_with_before() {
    $before = get_option('upg_test_before');
    foreach (snapshot() as $name => $html) {
        $was = $before[$name];
        if ($html === $was) continue;
        $at = strspn($html ^ $was, "\0");
        $from = max(0, $at - 60);
        check(false, $name . ' differs from the previous release at byte ' . $at . "\n      was: " . substr($was, $from, 200) . "\n      now: " . substr($html, $from, 200));
    }
}

// Every row of a table, in id order, for the columns the previous release had.
function rows($name, $columns = '*') {
    global $wpdb;
    return $wpdb->get_results("SELECT $columns FROM {$wpdb->prefix}$name ORDER BY id", ARRAY_A);
}

function settings() {
    global $wpdb;
    $out = array();
    foreach (array('rsgp_google_api_key', 'rsgp_demand_assets', 'rsgp_freq_revs_upd', 'rsgp_feed_ids', 'rsgp_language') as $name) {
        $out[$name] = get_option($name);
    }
    $out['feeds'] = $wpdb->get_results("SELECT ID, post_status, post_title, post_content FROM {$wpdb->posts} WHERE post_type = 'rsgp_feed' ORDER BY ID", ARRAY_A);
    return $out;
}

// The tables of the release that was installed: grp_google_* up to 1.2.x, rsgp_* afterwards.
function old_tables() {
    return get_option('upg_test_tables');
}

// Runs on the previous release.
function phase_seed() {
    global $wpdb;
    $ns = 'RSGP\\Includes\\Core\\';
    update_option('rsgp_google_api_key', 'TEST_KEY');
    update_option('rsgp_demand_assets', 'true');
    update_option('rsgp_freq_revs_upd', 'weekly');
    update_option('rsgp_remove_data', '1');

    $helper = new ReflectionClass($ns . 'Connect_Helper');
    $helper = $helper->newInstance();
    $dao_class = $ns . 'Google_Dao';
    $dao = new $dao_class($helper);
    $old = $ns . 'Google_Api_Old';
    $new = $ns . 'Google_Api_New';
    $utils = $ns . 'Google_Utils';
    $res = (new $utils(new $old($dao, $helper), new $new($dao, $helper), $dao))->call('connect', PID, null, 'TEST_KEY', false);
    check($res['status'] === 'success', 'the previous release could not connect the place: ' . wp_json_encode($res));

    $tables = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'rsgp_review')))
        ? array('rsgp_place', 'rsgp_review', 'rsgp_review_text', 'rsgp_stats')
        : array('grp_google_place', 'grp_google_review', 'grp_google_review_text', 'grp_google_stats');
    update_option('upg_test_tables', $tables, false);
    $wpdb->query("UPDATE {$wpdb->prefix}{$tables[1]} SET hide = 'y' ORDER BY id DESC LIMIT 1");

    $widgets = array();
    foreach (LAYOUTS as $layout) {
        $widgets[$layout] = wp_insert_post(array(
            'post_type'    => 'rsgp_feed',
            'post_status'  => 'publish',
            'post_title'   => 'Widget ' . $layout,
            'post_content' => wp_slash(wp_json_encode(array(
                'connections' => array(array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google')),
                'options'     => array('view_mode' => $layout),
            ))),
        ));
    }
    update_option('rsgp_feed_ids', implode(',', $widgets));

    $page = wp_insert_post(array(
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_title'   => 'Reviews',
        'post_content' => "<!-- wp:shortcode -->[grw id={$widgets['list']}]<!-- /wp:shortcode -->\n\n<!-- wp:reviews-showcase-google-places/reviews {\"id\":\"{$widgets['grid']}\"} /-->",
    ));
    update_option('widget_grw_widget', array(2 => array('title' => 'Our reviews', 'feed_id' => (string) $widgets['list']), '_multiwidget' => 1));
    update_option('sidebars_widgets', array('rsgp-test-sidebar' => array('grw_widget-2'), 'array_version' => 3));

    update_option('upg_test_seed', array('widgets' => $widgets, 'page' => $page), false);
}

// A second request after seeding, so the sidebar and widgets are registered the way a visitor's request has them.
function phase_before() {
    $shot = snapshot();
    foreach ($shot as $name => $html) {
        check($name === 'rating' || strpos($html, 'wp-gr') !== false, 'the previous release shows nothing for ' . $name);
    }
    check(strpos($shot['list'], 'Alex Example') !== false, 'the previous release does not show the review');
    $data = array();
    foreach (old_tables() as $name) {
        $data[$name] = rows($name);
        check($data[$name] || $name === old_tables()[3], "nothing was seeded in $name");
    }
    update_option('upg_test_before', $shot, false);
    update_option('upg_test_data', $data, false);
    update_option('upg_test_settings', settings(), false);
    update_option('upg_test_version', RSGP_VERSION, false);
}

// The first load after the files were replaced.
function phase_upgraded() {
    check(class_exists('RSGP\Includes\Table_Migration'), 'the files of this version are not the ones running');
    check(\RSGP\Includes\Table_Migration::done(), 'the reviews were not copied to the plugin\'s own tables: ' . wp_json_encode(get_option('rsgp_tables_error')));
    check(settings() == get_option('upg_test_settings'), 'a setting or a saved widget changed');
    $data = get_option('upg_test_data');
    $legacy = \RSGP\Includes\Table_Migration::legacy();
    foreach ($data as $name => $was) {
        $new = isset($legacy[str_replace('grp_google', 'rsgp', $name)]) || strpos($name, 'rsgp_') === 0 ? str_replace('grp_google', 'rsgp', $name) : $name;
        $columns = $was ? '`' . implode('`, `', array_keys($was[0])) . '`' : '*';
        check(rows($new, $columns) == $was, "rows of $name are not all in $new as they were");
        check(rows($name, $columns) == $was, "the previous release's table $name was changed");
    }
    check((bool) wp_next_scheduled('rsgp_revupd_schedule'), 'the refresh is not scheduled');
    compare_with_before();
}

// The scheduled refresh on the upgraded site: the same answers from Google add nothing and hide nothing new.
function phase_refresh() {
    global $wpdb;
    $table = $wpdb->prefix . 'rsgp_review';
    $count = count(rows('rsgp_review'));
    $hidden = $wpdb->get_col("SELECT id FROM $table WHERE hide <> ''");
    // One review taken away: only a refresh that reads Google's answer and stores it brings it back.
    $gone = $wpdb->get_row("SELECT id, author_url FROM $table WHERE hide = '' ORDER BY id LIMIT 1");
    $wpdb->delete($table, array('id' => $gone->id));
    do_action('rsgp_revupd_schedule');
    check((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE author_url = %s", $gone->author_url)) === 1, 'the scheduled refresh did not store what Google answered');
    check(count(rows('rsgp_review')) === $count, 'a refresh after the upgrade changed the number of reviews');
    check($wpdb->get_col("SELECT id FROM $table WHERE hide <> ''") === $hidden && count($hidden) === 1, 'a different review is hidden after the refresh');
    check(!get_option('rsgp_google_api_error'), 'the refresh reported an error: ' . get_option('rsgp_google_api_error'));
}

const EARLIER = 'reviews-showcase-google-places/grw.php';
const THIS_ONE = 'appsunder-reviews-for-google-places/grw.php';

// Activating this plugin switched the one from before the rename off, and left its schedule alone.
function phase_switched() {
    $active = get_option('active_plugins');
    check(in_array(THIS_ONE, $active, true) && !in_array(EARLIER, $active, true), 'active plugins after the switch: ' . wp_json_encode($active));
    check(defined('RSGP_PLUGIN_FILE') && plugin_basename(RSGP_PLUGIN_FILE) === THIS_ONE, 'this plugin is not the one running');
    check((bool) wp_next_scheduled('rsgp_revupd_schedule'), 'the refresh is not scheduled after the switch');
}

function phase_force_both() {
    update_option('active_plugins', array(THIS_ONE, EARLIER));
}

// What an admin page does first.
function phase_sort_out() {
    check(plugin_basename(RSGP_PLUGIN_FILE) === EARLIER, 'with both active the earlier one should be the one running');
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    foreach ($GLOBALS['wp_filter']['admin_init']->callbacks[10] as $callback) {
        $from = $callback['function'] instanceof Closure ? (new ReflectionFunction($callback['function']))->getFileName() : '';
        if ($from === WP_PLUGIN_DIR . '/' . THIS_ONE) call_user_func($callback['function']);
    }
}

// The earlier one is gone, and its clean-up did not touch what both use, also with the setting to remove everything on.
function phase_earlier_deleted() {
    check(!file_exists(WP_PLUGIN_DIR . '/' . EARLIER), 'the earlier plugin is still there');
    check(get_option('rsgp_remove_data') === '1', 'the setting to remove everything was not on, so this proves nothing');
    check(settings() == get_option('upg_test_settings'), 'deleting the earlier plugin changed a setting or a widget');
    check(count(rows('rsgp_review')) === count(get_option('upg_test_data')[old_tables()[1]]), 'deleting the earlier plugin removed reviews');
    compare_with_before();
}

function phase_this_deleted() {
    define('WP_UNINSTALL_PLUGIN', THIS_ONE);
    check(get_option('rsgp_remove_data') === '1' && plugin_basename(RSGP_PLUGIN_FILE) === EARLIER, 'not the state to test');
    (function () { include WP_PLUGIN_DIR . '/appsunder-reviews-for-google-places/uninstall.php'; })();
    check(settings() == get_option('upg_test_settings'), 'deleting this plugin took the settings of the earlier one');
    compare_with_before();
}

// The earlier plugin in a folder with another name is switched off all the same.
function phase_renamed_switched() {
    check(get_option('active_plugins') === array(THIS_ONE), 'active plugins after the switch: ' . wp_json_encode(get_option('active_plugins')));
    check(plugin_basename(RSGP_PLUGIN_FILE) === THIS_ONE, 'this plugin is not the one running');
}

// On a network, deleted from a site that does not run this plugin: only the missing clean-up file protects the first site's data.
function phase_network_deleted() {
    check(is_multisite() && get_option('rsgp_remove_data') === '1', 'not the state to test');
    check(!glob(WP_PLUGIN_DIR . '/reviews-showcase-google-places*'), 'the earlier plugin is still there');
    check(settings() == get_option('upg_test_settings'), 'deleting the earlier plugin on a network changed a setting or a widget');
    check(count(rows('rsgp_review')) === count(get_option('upg_test_data')[old_tables()[1]]), 'deleting the earlier plugin on a network removed reviews');
}

// The previous release put back.
function phase_rolledback() {
    check(RSGP_VERSION === get_option('upg_test_version'), 'the previous release is not the one running');
    check(settings() == get_option('upg_test_settings'), 'a setting or a saved widget changed');
    compare_with_before();
}

$phase = $args[0];
call_user_func('phase_' . $phase);

if ($GLOBALS['failures']) {
    echo "FAIL $phase\n  " . implode("\n  ", $GLOBALS['failures']) . "\n";
    exit(1);
}
echo "PASS $phase\n";
