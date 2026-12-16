<?php
// Puts markup breakouts and script links into everything a place, a review, a widget or a setting can hold, as if Google or a
// careless admin had sent them. Anything named zzx that turns into a real element or handler is a hole.
global $wpdb;

$text = '"\'><zzx></textarea></script><zzx2 x=\' " onzzx="1';
$url  = 'javascript:zzx()';
$p    = $wpdb->prefix;

update_option('rsgp_google_api_key', 'SECRETKEY_zz91');
update_option('rsgp_google_api_error', $text);
update_option('rsgp_revupd_cron_log', $text);
update_option('rsgp_last_error', $text);

$wpdb->query($wpdb->prepare("UPDATE {$p}rsgp_place SET name = %s, photo = %s, url = %s, website = %s, address = %s, map_url = %s", $text, $url, $url, $url, $text, $url));
$wpdb->query($wpdb->prepare("UPDATE {$p}rsgp_review SET author_name = %s, text = %s, reply = %s, images = %s, url = %s, profile_photo_url = %s", $text, $text, $text, $text, $url, $url));
$wpdb->query($wpdb->prepare("UPDATE {$p}rsgp_review SET author_url = CONCAT(%s, id)", $url));
$wpdb->query($wpdb->prepare("UPDATE {$p}rsgp_review_text SET text = %s", $text));

$core = new RSGP\Includes\Core\Core();
foreach (get_posts(array('post_type' => 'rsgp_feed', 'numberposts' => -1)) as $post) {
    $content = json_decode($post->post_content, true);
    $mode = $content['options']['view_mode'];
    // Every option that holds text. The on/off ones stay as they are, or one of them would hide the very reviews being checked.
    foreach ((array) $core->get_reviews($post)['options'] as $key => $value) {
        if (!is_bool($value) && !is_array($value)) $content['options'][$key] = $text;
    }
    $content['options']['view_mode'] = $mode;
    // A broken card layout falls back to the plain cards; a valid one sends the same data through the card engine too.
    if ($mode === 'grid' || $mode === 'slider') $content['options']['card_layout'] = 'photo+(name,time)+logo|stars|text';
    foreach ($content['connections'] as &$connection) {
        $connection['name'] = $text;
        $connection['photo'] = $url;
    }
    unset($connection);
    // Straight into the table: WordPress would clean the title and content on the way in, and an old or imported row has not been.
    $wpdb->update($wpdb->posts, array('post_title' => $text, 'post_content' => wp_json_encode($content)), array('ID' => $post->ID));
    clean_post_cache($post->ID);
}
RSGP\Includes\Core\Core::clear_feed_cache();
