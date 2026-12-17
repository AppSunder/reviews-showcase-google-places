<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- the plugin's own tables: the only text put into a query is a table name made from $wpdb->prefix and fixed constants, and every value goes through a placeholder

namespace RSGP\Includes\Core;

class Google_Connect {

    private $api_old;
    private $utils;

    public function __construct(Google_Api_Old $api_old, Google_Utils $utils) {
        $this->api_old = $api_old;
        $this->utils = $utils;

        add_action('wp_ajax_grw_hide_review', array($this, 'hide_review'));
        add_action('wp_ajax_grw_connect_google', array($this, 'connect_google'));
        add_action('wp_ajax_grw_place_autocomplete', array($this, 'place_autocomplete'));
        add_action('wp_ajax_grw_get_place', array($this, 'get_place'));
    }

    public function hide_review() {
        global $wpdb;

        if (current_user_can('manage_options')) {
            if (isset($_POST['grw_wpnonce']) === false) {
                $error = __('Unable to call request. Make sure you are accessing this page from the Wordpress dashboard.', 'reviews-showcase-google-places');
                $response = compact('error');
            } else {
                check_admin_referer('grw_wpnonce', 'grw_wpnonce');

                $review_id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

                $review = $review_id ? $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM " . $wpdb->prefix . Database::REVIEW_TABLE .
                        " WHERE id = %d", $review_id
                    )
                ) : null;

                if (!$review) {
                    header('Content-type: text/javascript');
                    echo wp_json_encode(array('error' => __('Review not found.', 'reviews-showcase-google-places')));
                    die();
                }

                // The caller says which state it wants ('y' hidden, 'n' shown), so a stale page cannot flip a review the wrong way;
                // without it the stored state is reversed, as before.
                $want = isset($_POST['hide']) ? sanitize_key(wp_unslash($_POST['hide'])) : '';
                $hide = $want === 'y' ? 'y' : ($want === 'n' ? '' : ($review->hide == '' ? 'y' : ''));
                if ($wpdb->update($wpdb->prefix . Database::REVIEW_TABLE, array('hide' => $hide), array('id' => $review_id)) === false) {
                    $response = array('error' => __('Unable to update review.', 'reviews-showcase-google-places'));
                } else {
                    Core::clear_feed_cache(isset($_POST['feed_id']) ? absint(wp_unslash($_POST['feed_id'])) : null);
                    \RSGP\Includes\Page_Cache::purge();

                    $response = array('hide' => $hide);
                }
            }
            header('Content-type: text/javascript');
            echo wp_json_encode($response);
            die();
        }
    }

    public function connect_google() {
        if (current_user_can('manage_options')) {

            $response = null;

            if (isset($_POST['grw_wpnonce']) === false) {
                $error = __('Unable to call request. Make sure you are accessing this page from the Wordpress dashboard.', 'reviews-showcase-google-places');
                $response = compact('error');
            } else {
                check_admin_referer('grw_wpnonce', 'grw_wpnonce');

                if (isset($_POST['key'])) {
                    $key = sanitize_text_field(wp_unslash($_POST['key']));
                    if (strlen($key) > 0) {
                        \RSGP\Includes\Google_Key::save($key);
                    }
                }

                $lang = empty($_POST['lang']) ? null : sanitize_text_field(wp_unslash($_POST['lang']));
                $pid = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
                $local_img = $this->utils->local_img($pid, isset($_POST['local_img']) ? filter_var(wp_unslash($_POST['local_img']), FILTER_VALIDATE_BOOLEAN) : true);
                $key = get_option('rsgp_google_api_key');

                if (($key && strlen($key) > 0) || \RSGP\Includes\Business_Profile::location($pid) !== '') {

                    $response = $this->utils->call('connect', $pid, $lang, $key, $local_img);

                } else {

                    $response = array('error_message' => __('Enter your Google Places API key first.', 'reviews-showcase-google-places'));
                }

                Core::clear_feed_cache(isset($_POST['feed_id']) ? absint(wp_unslash($_POST['feed_id'])) : null);
                // A connect writes new rating, reviews and links, which cached pages would keep showing.
                \RSGP\Includes\Page_Cache::purge();
            }

            header('Content-type: text/javascript');
            echo wp_json_encode($response);
            die();
        }
    }

     public function place_autocomplete() {
        if (current_user_can('manage_options')) {
            $result = null;
            if (isset($_POST['grw_nonce']) === false) {
                $error = __('Unable to call request. Make sure you are accessing this page from the Wordpress dashboard.', 'reviews-showcase-google-places');
                $result = compact('error');
            } else {
                check_admin_referer('grw_wpnonce', 'grw_nonce');

                $key = get_option('rsgp_google_api_key');
                if (!empty($key)) {
                    $input = isset($_POST['input']) ? sanitize_text_field(wp_unslash($_POST['input'])) : '';
                    $url = add_query_arg(
                        array(
                            'input' => rawurlencode($input),
                            'types' => 'establishment',
                            'key'   => $key,
                        ),
                        RSGP_GOOGLE_PLACE_API . 'autocomplete/json'
                    );
                    $res = wp_remote_get($url, Google_Http::args());
                    $body = wp_remote_retrieve_body($res);
                    $result = json_decode($body);
                    $status = isset($result->status) ? $result->status : '';
                    // Google projects created after March 2025 cannot enable the legacy API
                    if ($status == 'REQUEST_DENIED') {
                        $res = wp_remote_post('https://places.googleapis.com/v1/places:autocomplete', Google_Http::args(array(
                            'headers' => array('Content-Type' => 'application/json', 'X-Goog-Api-Key' => $key),
                            'body'    => wp_json_encode(array('input' => $input)),
                        )));
                        $result = json_decode(wp_remote_retrieve_body($res));
                        $status = isset($result->error->status) ? $result->error->status : (is_object($result) ? 'OK' : '');
                        if ($status == 'OK') {
                            $predictions = array();
                            foreach (isset($result->suggestions) ? $result->suggestions : array() as $s) {
                                // Without the primary-type restriction the list can hold addresses and regions, which have no reviews to show.
                                $types = isset($s->placePrediction->types) ? (array) $s->placePrediction->types : array();
                                if ($types && !array_intersect($types, array('establishment', 'point_of_interest'))) continue;
                                $f = $s->placePrediction->structuredFormat;
                                $predictions[] = array(
                                    'place_id'              => $s->placePrediction->placeId,
                                    'structured_formatting' => array('main_text' => $f->mainText->text, 'secondary_text' => isset($f->secondaryText) ? $f->secondaryText->text : ''),
                                );
                            }
                            $result = array('predictions' => $predictions);
                        }
                    }
                    if (in_array($status, array('REQUEST_DENIED', 'OVER_QUERY_LIMIT', 'INVALID_ARGUMENT', 'PERMISSION_DENIED', 'RESOURCE_EXHAUSTED'), true)) {
                        $reason = isset($result->error->message) ? $result->error->message : (isset($result->error_message) ? $result->error_message : $status);
                        $result = array('error_message' => 'Google rejected your API key: ' . rtrim($reason, '. ') . '. Check Settings → Google.');
                    } else if (!in_array($status, array('OK', 'ZERO_RESULTS'), true)) {
                        $result = array('error_message' => Connect_Helper::failed($res, $result));
                    }
                }
            }
            header('Content-type: text/json');
            echo wp_json_encode($result);
            wp_die();
        }
    }

    public function get_place() {
        if (current_user_can('manage_options')) {

            $response = null;

            if (isset($_POST['grw_nonce']) === false) {
                $error = __('Unable to call request. Make sure you are accessing this page from the Wordpress dashboard.', 'reviews-showcase-google-places');
                $response = compact('error');
            } else {
                check_admin_referer('grw_wpnonce', 'grw_nonce');

                $lang = empty($_POST['lang']) ? null : sanitize_text_field(wp_unslash($_POST['lang']));
                $key = get_option('rsgp_google_api_key');

                if ($key && strlen($key) > 0) {

                    $pid = isset($_POST['pid']) ? sanitize_text_field(wp_unslash($_POST['pid'])) : '';
                    $response = $this->utils->call('place', $pid, $lang, $key);

                } else {

                    $response = array('error_message' => __('Enter your Google Places API key first.', 'reviews-showcase-google-places'));
                }
            }

            header('Content-type: text/json');
            echo wp_json_encode($response);
            wp_die();
        }
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
