<?php
// Data for tests/e2e/ports.mjs: a page for every design, a fast slider, and a widget with settings of its own.
use RSGP\Includes\Themes;

global $wpdb;
$pid = 'ChIJfakeTestPlace000000001';
$ids = array();
$make = function ($options) use ($pid, &$ids) {
    $feed = wp_insert_post(array('post_type' => 'rsgp_feed', 'post_status' => 'publish', 'post_title' => 'ports',
        'post_content' => wp_slash(wp_json_encode(array('connections' => array(array('id' => $pid, 'name' => 'Example Test Cafe', 'platform' => 'google')), 'options' => $options)))));
    $ids[] = $feed;
    $page = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'ports ' . $feed, 'post_content' => '[rsgp_reviews id=' . $feed . ']'));
    return array('feed' => $feed, 'path' => '/?page_id=' . $page);
};

$designs = array();
foreach (Themes::all() as $theme) {
    if ($theme['opts']['view_mode'] === 'badge') continue;
    $designs[] = $make(Themes::options($theme)) + array('design' => $theme['id']);
}
// The header beside the reviews, and a business name of ordinary length.
foreach (array('', 'left', 'right', 'top', 'bottom') as $pos) {
    foreach (array('slider', 'grid', 'list') as $mode) {
        $designs[] = $make(array('view_mode' => $mode, 'slider_head_pos' => $pos)) + array('design' => $mode . ' header ' . ($pos ?: 'default'));
    }
}
$wpdb->query("UPDATE {$wpdb->prefix}grp_google_place SET name = 'Clean and Clear Plumbing and Drainage Services'");
$slider = $make(array('view_mode' => 'slider', 'slider_speed' => '1'));
$settings = $make(array('view_mode' => 'slider', 'reviews_limit' => '2', 'nofollow_link' => false, 'open_link' => false, 'short_last_name' => true, 'aria_label' => 'Kept label'));
update_option('rsgp_feed_ids', get_option('rsgp_feed_ids') . ',' . implode(',', $ids));

echo wp_json_encode(array('designs' => $designs, 'slider' => $slider, 'settings' => $settings));
