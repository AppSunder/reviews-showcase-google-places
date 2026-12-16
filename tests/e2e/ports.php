<?php
// Data for tests/e2e/ports.mjs: a page for every design, a fast slider, and a widget with settings of its own.
use RSGP\Includes\Themes;

$pid = 'ChIJfakeTestPlace000000001';
$ids = array();
$make = function ($options, $name = 'Example Test Cafe') use ($pid, &$ids) {
    $feed = wp_insert_post(array('post_type' => 'rsgp_feed', 'post_status' => 'publish', 'post_title' => 'ports',
        'post_content' => wp_slash(wp_json_encode(array('connections' => array(array('id' => $pid, 'name' => $name, 'platform' => 'google')), 'options' => $options)))));
    $ids[] = $feed;
    $page = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'ports ' . $feed, 'post_content' => '[rsgp_reviews id=' . $feed . ']'));
    return array('feed' => $feed, 'path' => '/?page_id=' . $page);
};

$designs = array();
foreach (Themes::all() as $theme) {
    if ($theme['opts']['view_mode'] === 'badge') continue;
    $designs[] = $make(Themes::options($theme)) + array('design' => $theme['id']);
}
// Header above, beside and below the reviews, with a business name of ordinary length and a long one.
foreach (array('1', '2', '3') as $pos) {
    foreach (array('slider', 'grid', 'list') as $mode) {
        foreach (array('Example Test Cafe', 'Clean and Clear Plumbing and Drainage Services') as $name) {
            $designs[] = $make(array('view_mode' => $mode, 'slider_head_pos' => $pos), $name) + array('design' => $mode . ' header ' . $pos . ' ' . strlen($name));
        }
    }
}
$corners = array();
foreach (array('left', 'right') as $side) {
    $corners[$side] = $make(array('view_mode' => 'badge', 'badge_pos' => $side, 'badge_width' => 'auto', 'rating_layout' => '{center}logo,based{short}|{center,band}grade+stars{nonum}'));
}
$slider = $make(array('view_mode' => 'slider', 'slider_speed' => '1'));
$settings = $make(array('view_mode' => 'slider', 'reviews_limit' => '2', 'nofollow_link' => false, 'open_link' => false, 'short_last_name' => true, 'aria_label' => 'Kept label'));
update_option('rsgp_feed_ids', get_option('rsgp_feed_ids') . ',' . implode(',', $ids));

// One slider twice, at two widths, with a photo in every review: Google sends none, older versions stored them.
global $wpdb;
foreach ($wpdb->get_col('SELECT id FROM ' . $wpdb->prefix . 'rsgp_review') as $rid) {
    $wpdb->update($wpdb->prefix . 'rsgp_review', array('images' => "https://lh3.googleusercontent.com/one$rid=s300;https://lh3.googleusercontent.com/two$rid=s300"), array('id' => $rid));
}
$two = $make(array('view_mode' => 'slider', 'media' => true, 'slider_breakpoints' => '500:1,3000:3', 'slider_head_pos' => '1'));
update_option('rsgp_feed_ids', get_option('rsgp_feed_ids') . ',' . $two['feed']);
$tag = '[rsgp_reviews id=' . $two['feed'] . ']';
$twice = '/?page_id=' . wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'twice',
    'post_content' => '<div style="width:1000px;max-width:none">' . $tag . '</div><div style="width:400px">' . $tag . '</div>'));
$layouts = array();
foreach (array('((name,text){band}){center}', '((name,text)){center}', '((name,text){band})', 'photo+(name,stars),text') as $src) {
    $layouts[$src] = RSGP\Includes\Card_Engine::serialize(RSGP\Includes\Card_Engine::parse($src));
}

echo wp_json_encode(array('twice' => $twice, 'layouts' => $layouts, 'designs' => $designs, 'slider' => $slider, 'settings' => $settings, 'corners' => $corners));
