<?php
// Browser test data: one place from the saved responses, and a page for each widget layout. Prints the pages as JSON.

use RSGP\Includes\Core\Connect_Helper;
use RSGP\Includes\Core\Google_Api_New;
use RSGP\Includes\Core\Google_Api_Old;
use RSGP\Includes\Core\Google_Dao;
use RSGP\Includes\Core\Google_Utils;

$pid = 'ChIJfakeTestPlace000000001';
update_option('rsgp_google_api_key', 'TEST_KEY');
$helper = new Connect_Helper();
$dao = new Google_Dao($helper);
$google = new Google_Utils(new Google_Api_Old($dao, $helper), new Google_Api_New($dao, $helper), $dao);
$google->call('connect', $pid, null, 'TEST_KEY', false);

$pages = array();
$ids = array();
foreach (array('list', 'grid', 'slider', 'rating', 'badge') as $layout) {
    $feed = wp_insert_post(array(
        'post_type'    => 'rsgp_feed',
        'post_status'  => 'publish',
        'post_title'   => $layout . ' widget',
        'post_content' => wp_slash(wp_json_encode(array(
            'connections' => array(array('id' => $pid, 'name' => 'Example Test Cafe', 'platform' => 'google')),
            'options'     => array('view_mode' => $layout),
        ))),
    ));
    $ids[] = $feed;
    $page = wp_insert_post(array(
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_title'   => 'Test ' . $layout,
        'post_content' => '[rsgp_reviews id=' . $feed . ']',
    ));
    $pages[] = array('layout' => $layout, 'path' => '/?page_id=' . $page);
}
update_option('rsgp_feed_ids', implode(',', $ids));

echo wp_json_encode($pages);
