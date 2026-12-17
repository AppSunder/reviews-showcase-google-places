<?php

namespace RSGP\Includes\Core;

if (!defined('ABSPATH')) {
    exit;
}

// The requests to Google on behalf of somebody who manages the business: sign-in, the list of businesses, and all their reviews.
// Every method throws a RuntimeException with words for the owner when Google says no.
class Business_Api {

    const SCOPE = 'https://www.googleapis.com/auth/business.manage';

    const TOKEN = 'https://oauth2.googleapis.com/token';

    // Reviews per page (Google's limit), and pages at most: 5,000 reviews.
    const PAGE = 50;

    const PAGES = 100;

    private $client_id;
    private $secret;
    private $access = '';

    public function __construct($client_id, $secret) {
        $this->client_id = $client_id;
        $this->secret = $secret;
    }

    public function sign_in_url($back, $state) {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(array(
            'client_id'     => $this->client_id,
            'redirect_uri'  => $back,
            'response_type' => 'code',
            'scope'         => self::SCOPE,
            // Offline and consent: without both, Google leaves out the refresh token when the same person signs in a second time.
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => $state,
        ), '', '&');
    }

    // The long lived token for the code Google sent the browser back with.
    public function exchange($code, $back) {
        $json = $this->token(array('grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $back));
        if (empty($json->refresh_token)) {
            throw new \RuntimeException('Google did not give lasting access. Try to connect again.');
        }
        // Google lets people untick a permission on its consent screen.
        if (isset($json->scope) && !in_array(self::SCOPE, explode(' ', $json->scope), true)) {
            throw new \RuntimeException('The permission to see the Business Profile was not given. Connect again and leave its box ticked.');
        }
        return $json->refresh_token;
    }

    public function use_token($refresh_token) {
        $this->access = $this->token(array('grant_type' => 'refresh_token', 'refresh_token' => $refresh_token))->access_token;
    }

    public function revoke($refresh_token) {
        wp_remote_post('https://oauth2.googleapis.com/revoke', Google_Http::args(array('body' => array('token' => $refresh_token))));
    }

    // place ID => location name (locations/123), for every business this person manages.
    public function locations() {
        $found = array();
        $this->pages('https://mybusinessbusinessinformation.googleapis.com/v1/accounts/-/locations', array('readMask' => 'name,title,metadata', 'pageSize' => 100), function ($json) use (&$found) {
            foreach (isset($json->locations) ? $json->locations : array() as $location) {
                if (!empty($location->metadata->placeId) && !empty($location->name)) {
                    $found[$location->metadata->placeId] = $location->name;
                }
            }
        });
        return $found;
    }

    // Every review of a business, with Google's own total, so the caller can tell a complete answer from one cut short.
    public function reviews($location) {
        $base    = 'https://businessprofilereviews.googleapis.com/v1alpha/' . $location;
        $summary = $this->get($base . '/reviewSummary', array());
        $reviews = array();
        $total   = null;
        $whole   = $this->pages($base . '/reviews', array('pageSize' => self::PAGE), function ($json) use (&$reviews, &$total) {
            $total = isset($json->totalSize) ? max((int) $total, (int) $json->totalSize) : $total;
            foreach (isset($json->reviews) ? $json->reviews : array() as $review) {
                if (!empty($review->reviewId) && !empty($review->starRating)) {
                    $reviews[$review->reviewId] = $review;
                }
            }
        });
        return (object) array(
            'rating'   => isset($summary->averageRating) ? (float) $summary->averageRating : 0,
            'total'    => isset($summary->reviewCount) ? (int) $summary->reviewCount : (int) $total,
            'reviews'  => array_values($reviews),
            // Google's total has to be there and be met: reviews may be removed on the strength of this.
            'complete' => $whole && $total > 0 && count($reviews) >= $total,
        );
    }

    // Whether the last page was reached.
    private function pages($url, $query, callable $each) {
        for ($i = 0; $i < self::PAGES; $i++) {
            $json = $this->get($url, $query);
            $each($json);
            if (empty($json->nextPageToken)) {
                return true;
            }
            $query['pageToken'] = $json->nextPageToken;
        }
        return false;
    }

    private function token($fields) {
        $fields['client_id'] = $this->client_id;
        $fields['client_secret'] = $this->secret;
        return $this->answer(wp_remote_post(self::TOKEN, Google_Http::args(array('body' => $fields))), 'access_token');
    }

    private function get($url, $query) {
        $url .= $query ? '?' . http_build_query($query, '', '&') : '';
        return $this->answer(wp_remote_get($url, Google_Http::args(array('limit_response_size' => 5 * MB_IN_BYTES, 'headers' => array('Authorization' => 'Bearer ' . $this->access)))));
    }

    private function answer($res, $must_have = '') {
        $json = json_decode(wp_remote_retrieve_body($res));
        if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200 && is_object($json) && ($must_have === '' || !empty($json->$must_have))) {
            return $json;
        }
        // The sign-in server sends a word and a description, the others an object.
        if (isset($json->error) && is_string($json->error)) {
            if ($json->error === 'invalid_grant') {
                throw new \RuntimeException('Business Profile: Google ended the access. Connect again under Settings, Google.');
            }
            $error = new \RuntimeException('Business Profile: ' . (empty($json->error_description) ? $json->error : $json->error_description));
            throw $error;
        }
        $error = new \RuntimeException('Business Profile: ' . Connect_Helper::failed($res, $json));
        throw $error;
    }
}
