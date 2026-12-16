<?php
// A page made in Elementor with a widget in it, as its Shortcode element stores it. Adds it to the pages of seed.php, read from stdin.
$pages = json_decode(stream_get_contents(STDIN), true);
$feed = (int) explode(',', get_option('rsgp_feed_ids'))[1];
$page = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Elementor', 'post_content' => ''));
update_post_meta($page, '_elementor_edit_mode', 'builder');
update_post_meta($page, '_elementor_template_type', 'wp-page');
update_post_meta($page, '_elementor_version', ELEMENTOR_VERSION);
update_post_meta($page, '_elementor_data', wp_slash(wp_json_encode(array(array(
    'id' => 'aaaaaa1', 'elType' => 'container', 'settings' => array(), 'isInner' => false,
    'elements' => array(array('id' => 'aaaaaa2', 'elType' => 'widget', 'widgetType' => 'shortcode', 'settings' => array('shortcode' => '[rsgp_reviews id=' . $feed . ']'), 'elements' => array())),
)))));
$pages[] = array('layout' => 'grid', 'path' => '/?page_id=' . $page);
echo wp_json_encode($pages);
