<?php
// The plugin on a network of sites. Run by: scripts/ci multisite, one phase per request, as a site would see them.
use RSGP\Includes\Core\Connect_Helper;
use RSGP\Includes\Core\Google_Api_New;
use RSGP\Includes\Core\Google_Api_Old;
use RSGP\Includes\Core\Google_Dao;
use RSGP\Includes\Core\Google_Utils;

const PID = 'ChIJfakeTestPlace000000001';
$failures = array();
$check = function ($ok, $message) use (&$failures) { if (!$ok) $failures[] = $message; };
$tables = function () {
    global $wpdb;
    return count($wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'rsgp_') . '%')));
};
$rows = function () {
    global $wpdb;
    return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rsgp_review");
};
$sites = get_sites(array('fields' => 'ids', 'number' => 0));

switch ($args[0]) {
    case 'activated':
        foreach ($sites as $id) {
            switch_to_blog($id);
            $check($tables() === 4, "site $id has " . $tables() . ' of the 4 tables');
            restore_current_blog();
        }
        break;

    // Each site keeps its own key, places and widgets. Called once for every site, with its address.
    case 'site':
        update_option('rsgp_google_api_key', 'TEST_KEY');
        $check($tables() === 4, 'a site made after the activation has ' . $tables() . ' of the 4 tables');
        $check((bool) wp_next_scheduled('rsgp_revupd_schedule'), 'no refresh is scheduled');
        $check($rows() === 0, 'the site starts with reviews of another');
        $helper = new Connect_Helper();
        $dao = new Google_Dao($helper);
        $res = (new Google_Utils(new Google_Api_Old($dao, $helper), new Google_Api_New($dao, $helper), $dao))->call('connect', PID, null, 'TEST_KEY', false);
        $check($res['status'] === 'success' && $rows() === 3, 'the place did not connect: ' . wp_json_encode($res));
        $feed = wp_insert_post(array('post_type' => 'rsgp_feed', 'post_status' => 'publish', 'post_title' => 'w', 'post_content' => wp_slash(wp_json_encode(array(
            'connections' => array(array('id' => PID, 'name' => 'Example Test Cafe', 'platform' => 'google')), 'options' => array('view_mode' => 'list'))))));
        $check(strpos(do_shortcode('[rsgp_reviews id=' . $feed . ']'), 'Alex Example') !== false, 'the widget shows no reviews');
        break;

    // The first site asked for its data to go with the plugin, the others did not.
    case 'flag':
        update_option('rsgp_remove_data', '1');
        break;

    case 'deleted':
        global $wpdb;
        foreach ($sites as $i => $id) {
            switch_to_blog($id);
            $options = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'rsgp\\_%' AND option_name <> 'rsgp_test_google'");
            $posts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'rsgp_feed'");
            if ($i === 0) {
                $check($tables() === 0 && $options === 0 && $posts === 0, "site $id asked for its data to be removed, and keeps {$tables()} tables, $options settings and $posts widgets");
            } else {
                $check($tables() === 4 && $rows() === 3 && $options > 0 && $posts === 1, "site $id did not ask for anything to be removed, and has {$tables()} tables, $options settings and $posts widgets left");
            }
            restore_current_blog();
        }
        break;
}

if ($failures) {
    echo "FAIL $args[0]\n  " . implode("\n  ", $failures) . "\n";
    exit(1);
}
echo "PASS $args[0]\n";
