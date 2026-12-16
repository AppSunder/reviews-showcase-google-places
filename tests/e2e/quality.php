<?php
// Data for tests/e2e/quality.mjs: every layout on a light and a dark page of its own, and a page without a widget. Run after seed.php.
global $wpdb;

// The same distance from today on every run, so "2 months ago" is always the same words.
foreach ($wpdb->get_col("SELECT id FROM {$wpdb->prefix}rsgp_review ORDER BY id") as $i => $id) {
    $wpdb->update($wpdb->prefix . 'rsgp_review', array('time' => time() - ($i + 1) * 65 * DAY_IN_SECONDS), array('id' => $id));
}
$pages = array();
$ids = array();
foreach (array('list', 'grid', 'slider', 'rating', 'badge') as $layout) {
    // A badge has tones of its own instead of the dark look.
    foreach ($layout === 'badge' ? array('light') : array('light', 'dark') as $look) {
        $feed = wp_insert_post(array('post_type' => 'rsgp_feed', 'post_status' => 'publish', 'post_title' => "$layout $look", 'post_content' => wp_slash(wp_json_encode(array(
            'connections' => array(array('id' => 'ChIJfakeTestPlace000000001', 'name' => 'Example Test Cafe', 'platform' => 'google')),
            'options'     => array('view_mode' => $layout, 'dark_theme' => $look === 'dark', 'slider_autoplay' => false),
        )))));
        $ids[] = $feed;
        $style = $look === 'dark' ? 'background:#1d2327;padding:20px' : 'background:#fff;padding:20px';
        $page = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => "quality $layout $look",
            'post_content' => '<div style="' . $style . '">[rsgp_reviews id=' . $feed . ']</div>'));
        $pages[] = array('layout' => $layout, 'look' => $look, 'path' => '/?page_id=' . $page);
    }
}
update_option('rsgp_feed_ids', get_option('rsgp_feed_ids') . ',' . implode(',', $ids));
// The setting that loads scripts and styles only where a widget is. The other browser tests run without it, as new sites do.
update_option('rsgp_demand_assets', 'true');
$plain = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'plain', 'post_content' => 'No widget here.'));

echo wp_json_encode(array('pages' => $pages, 'plain' => '/?page_id=' . $plain));
