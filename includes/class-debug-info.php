<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.PHP.DevelopmentFunctions.error_log_print_r -- the plugin's own tables: the only text put into a query is a table name made from $wpdb->prefix and fixed constants, and every value goes through a placeholder. The output is plain-text diagnostics that page-setting-advance.php escapes with esc_textarea() as a whole

namespace RSGP\Includes;

use RSGP\Includes\Core\Database;

class Debug_Info {

    private $activator;
    private $feed_deserializer;

    public function __construct(Activator $activator, Feed_Deserializer $feed_deserializer) {
        $this->activator = $activator;
        $this->feed_deserializer = $feed_deserializer;
    }

    public function render() {
        global $wpdb;
        global $wp_version;

        ?>

URL: <?php echo esc_url(get_option('siteurl')); ?>

PHP Version: <?php echo esc_html(phpversion()); ?>

WP Version: <?php echo esc_html($wp_version); ?>

WP Language: <?php echo esc_html(get_locale()); ?>

Active Theme:
<?php
$theme = wp_get_theme();
echo esc_html($theme->get('Name') . ' ' . $theme->get('Version'));
?>


Plugin Version: <?php echo esc_html(RSGP_VERSION); ?>

Settings:
<?php foreach ($this->activator->options() as $opt) {
    // Who did what on this site is for its owner, not for a support email.
    if ($opt === Activity_Log::OPTION) continue;
    $val = get_option($opt);
    if (in_array($opt, array('rsgp_google_api_key', Business_Profile::SECRET, Business_Profile::TOKEN), true) && $val) {
        echo esc_html($opt . ': ' . 'saved' . "\n");
    } else {
        echo esc_html($opt . ': ' . (is_array($val) ? wp_json_encode($val) : $val) . "\n");
    }
}
?>

Widgets: <?php $widget = get_option('widget_grw_widget'); echo ($widget ? print_r($widget, true) : '')."\n"; ?>

Plugins:
<?php
foreach (get_plugins() as $key => $plugin) {
    $isactive = "";
    if (is_plugin_active($key)) {
        $isactive = "(active)";
    }
    echo esc_html($plugin['Name'].' '.$plugin['Version'].' '.$isactive."\n");
}
?>

------------ Feeds ------------

<?php
$feeds = $this->feed_deserializer->get_all_feeds();
if (is_array($feeds) || is_object($feeds)) {
    foreach ($feeds as $feed) {
        echo $feed->ID . " " . $feed->post_title . ": " . $feed->post_content . "\r\n\r\n";
    }
}
?>

<?php
$places        = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::BUSINESS_TABLE);
$places_error  = $wpdb->last_error;
$reviews       = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::REVIEW_TABLE);
$reviews_error = $wpdb->last_error;
$r_text        = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::TEXT_TABLE);
$r_text_error  = $wpdb->last_error;
$stats         = $wpdb->get_results("SELECT * FROM " . $wpdb->prefix . Database::STATS_TABLE);
$stats_error   = $wpdb->last_error; ?>

------------ Places ------------

<?php if (!empty($places_error)) { echo 'DB Places error: ' . $places_error; } ?>

<?php echo print_r($places, true); ?>


------------ Reviews ------------

<?php if (!empty($reviews_error)) { echo 'DB Reviews error: ' . $reviews_error; } ?>

<?php echo print_r($reviews, true); ?>

------------ Reviews Text ------------

<?php if (!empty($r_text_error)) { echo 'DB Reviews Text error: ' . $r_text_error; } ?>

<?php echo print_r($r_text, true); ?>

------------ Stats ------------

<?php if (!empty($stats_error)) { echo 'DB Stats error: ' . $stats_error; } ?>

<?php echo print_r($stats, true);

    }

}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.PHP.DevelopmentFunctions.error_log_print_r
