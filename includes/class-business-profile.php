<?php

namespace RSGP\Includes;

use RSGP\Includes\Core\Business_Api;
use RSGP\Includes\Core\Connect_Helper;
use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Google_Dao;
use RSGP\Includes\Core\Place_Settings;

if (!defined('ABSPATH')) {
    exit;
}

// All reviews of a business, read as somebody who manages its Google Business Profile, instead of the 5 the Places API sends.
//
// Switched off unless RSGP_BUSINESS_PROFILE is defined as true in wp-config.php: Google has to approve the Cloud project first.
//
// Google allows these reviews to be kept for 30 days at most. So each refresh reads every one of them again, removes those Google no
// longer has, and what has not been read again for 30 days is removed as well (expire).
class Business_Profile {

    const CLIENT = 'rsgp_business_client_id';

    const SECRET = 'rsgp_business_client_secret';

    const TOKEN = 'rsgp_business_token';

    // The site the access was given on: a copy of the site must not go on reading with it.
    const SITE = 'rsgp_business_site';

    // place ID => location name at Google. Kept, empty, after a disconnect: reviews read this way may still have to expire.
    const PLACES = 'rsgp_business_places';

    // Fingerprints of reviews removed on request, so the next refresh does not bring them back.
    const REMOVED = 'rsgp_business_removed';

    // What the id of a review read this way starts with.
    const PREFIX = 'google:bp-';

    const KEEP_DAYS = 30;

    // New reviewer photos copied to this site per refresh. The rest show from Google until their turn.
    const PHOTOS = 25;

    private $dao;
    private $read = array();

    public function __construct(Google_Dao $dao) {
        $this->dao = $dao;
    }

    public static function available() {
        return (bool) apply_filters('rsgp_business_profile', defined('RSGP_BUSINESS_PROFILE') && constant('RSGP_BUSINESS_PROFILE'));
    }

    public function register() {
        add_action('admin_post_rsgp_business_connect', array($this, 'connect'));
        add_action('admin_post_rsgp_business_callback', array($this, 'callback'));
        // WordPress's own daily clean-up, which also runs while the refresh is switched off or held back.
        add_action('wp_scheduled_delete', array($this, 'expire'));
    }

    // The business at Google behind a place, or '' when its reviews come from the Places API.
    public static function location($place_id) {
        $places = get_option(self::PLACES);
        return self::connected() && isset($places[$place_id]) ? $places[$place_id] : '';
    }

    public static function connected() {
        return self::available() && get_option(self::TOKEN) && get_option(self::SITE) === Google_Key::host();
    }

    // WordPress brings its own version for a PHP without the extension, but does not always load it.
    private static function sodium() {
        if (!function_exists('sodium_crypto_secretbox')) {
            require_once ABSPATH . 'wp-includes/sodium_compat/autoload.php';
        }
    }

    // Secrets are stored encrypted with the keys in wp-config.php: a copy of the database alone does not open a Business Profile.
    private static function seal($plain) {
        self::sodium();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return bin2hex($nonce . sodium_crypto_secretbox($plain, $nonce, hash('sha256', wp_salt('auth'), true)));
    }

    private static function open($sealed) {
        self::sodium();
        $raw = ctype_xdigit((string) $sealed) ? hex2bin($sealed) : '';
        if (strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, hash('sha256', wp_salt('auth'), true));
        return $plain === false ? '' : $plain;
    }

    private static function api() {
        return new Business_Api((string) get_option(self::CLIENT), self::open(get_option(self::SECRET)));
    }

    // Signed in, with the stored access unless another is given. Throws when the stored access is of no use here.
    private static function signed_in($token = '') {
        if ($token === '' && self::connected()) {
            $token = self::open(get_option(self::TOKEN));
        }
        if ($token === '') {
            throw new \RuntimeException('Business Profile: the saved access can no longer be read. Connect again under Settings, Google.');
        }
        $api = self::api();
        $api->use_token($token);
        return $api;
    }

    public static function save_client($id, $secret) {
        // An empty secret box keeps the saved one.
        if ($secret !== '') {
            update_option(self::SECRET, self::seal($secret), false);
        }
        update_option(self::CLIENT, $id, false);
    }

    private static function back_url() {
        return admin_url('admin-post.php?action=rsgp_business_callback');
    }

    // Only for who may change the settings, with a form or an answer of their own.
    private function expired_unless($valid) {
        if (!$valid || !current_user_can('manage_options') || !self::available()) {
            wp_die('This link has expired. Open Settings, Google and try again.', '', array('response' => 403));
        }
    }

    public function connect() {
        $this->expired_unless(isset($_POST['rsgp_nonce']) && wp_verify_nonce(sanitize_key(wp_unslash($_POST['rsgp_nonce'])), 'rsgp_business'));
        if (!get_option(self::CLIENT) || !get_option(self::SECRET)) {
            $this->done('Save the client ID and the client secret first.', true);
        }
        add_filter('allowed_redirect_hosts', function ($hosts) {
            $hosts[] = 'accounts.google.com';
            return $hosts;
        });
        // The nonce comes back as the state, which ties Google's answer to the person who asked.
        wp_safe_redirect(self::api()->sign_in_url(self::back_url(), wp_create_nonce('rsgp_business')));
        exit;
    }

    public function callback() {
        $this->expired_unless(isset($_REQUEST['state']) && wp_verify_nonce(sanitize_key(wp_unslash($_REQUEST['state'])), 'rsgp_business'));
        $code = isset($_REQUEST['code']) ? sanitize_text_field(wp_unslash($_REQUEST['code'])) : '';
        if ($code === '') {
            $this->done('Google did not give access, so nothing was changed.', true);
        }
        $linked = 0;
        try {
            $token = self::api()->exchange($code, self::back_url());
            // The places first: if that fails, the connection there was stays whole.
            $linked = $this->link($token);
            update_option(self::TOKEN, self::seal($token), false);
            update_option(self::SITE, Google_Key::host(), false);
        } catch (\RuntimeException $e) {
            $this->done($e->getMessage(), true);
        }
        Activity_Log::add('Connected a Google Business Profile');
        Refresh_Health::reset();
        // Planned again on the next page view, which starts a refresh soon after and keeps within the 30 days.
        wp_clear_scheduled_hook('rsgp_revupd_schedule');
        $this->done(self::linked_message($linked), $linked === 0);
    }

    private static function linked_message($linked) {
        return $linked === 0
            ? 'Connected, but this Google account manages none of the places on this site. Add it as a manager of the Business Profile, or connect with another account.'
            : 'Connected. All reviews of ' . $linked . ($linked === 1 ? ' place' : ' places') . ' are read at the next refresh, or now with Update on the Places page.';
    }

    // Matches the places on this site to the businesses of the account by their place ID. How many there are.
    public function link($token = '') {
        $locations = self::signed_in($token)->locations();
        $linked = array();
        foreach ($this->dao->get_places() as $place) {
            if (isset($locations[$place->place_id])) {
                $linked[$place->place_id] = $locations[$place->place_id];
            }
        }
        update_option(self::PLACES, $linked, false);
        return count($linked);
    }

    // For the settings form: the message, and whether it is bad news.
    public function link_again() {
        try {
            $linked = $this->link();
            return array(self::linked_message($linked), $linked === 0);
        } catch (\RuntimeException $e) {
            return array($e->getMessage(), true);
        }
    }

    public static function disconnect() {
        $token = self::open(get_option(self::TOKEN));
        // A copy of the site must not end the access of the original.
        if ($token !== '' && self::connected()) {
            self::api()->revoke($token);
        }
        delete_option(self::TOKEN);
        delete_option(self::SITE);
        update_option(self::PLACES, array(), false);
        Activity_Log::add('Disconnected the Google Business Profile');
        Refresh_Health::reset();
    }

    private function done($message, $bad) {
        update_option('rsgp_notice_msg', $message);
        update_option('rsgp_notice_type', $bad ? 'error' : 'success');
        wp_safe_redirect(admin_url('admin.php?page=grw-settings&grw_tab=google&grw_notice=custom_msg'));
        exit;
    }

    // Reads all reviews of a place again, in the form the other refreshes answer in. $lang is the language their text is stored under:
    // Google does not say which one a review is in.
    public function refresh($place, $lang, $local_img) {
        // The comparison with what is stored needs to know when each review was last sent.
        if (!Retention::ready()) {
            return self::failed('The reviews could not be saved: the database could not be prepared.');
        }
        try {
            if (!isset($this->read[$place->place_id])) {
                $asked = time();
                $this->read[$place->place_id] = self::signed_in()->reviews(self::location($place->place_id));
                $this->read[$place->place_id]->asked = $asked;
            }
            $answer = $this->read[$place->place_id];
            if (!$answer->reviews) {
                throw new \RuntimeException('Business Profile: Google sent no reviews. It does that for a business that is not verified.');
            }
        } catch (\RuntimeException $e) {
            return self::failed($e->getMessage());
        }

        $reviews = $this->convert($place, $answer->reviews, $lang ? $lang : $this->dao->place_lang($place), Place_Settings::on($local_img));
        $saved   = $this->dao->save((object) array(
            'place_id'           => $place->place_id,
            'rating'             => $answer->rating,
            'user_ratings_total' => $answer->total,
            'reviews'            => $reviews,
            // The address of a photo at Google stops working after a while and is not renewed this way, so the photo is copied here once.
            'business_photo'     => preg_match('#^https?://([a-z0-9-]+\.)*(googleusercontent|ggpht)\.com/#i', (string) $place->photo) ? $place->photo : null,
        ), true);
        if (!$saved) {
            return self::failed('The reviews could not be saved: ' . $this->dao->problem() . '.');
        }
        // Only against the whole list: a missing page must not look like deleted reviews.
        if ($answer->complete && !$this->drop_gone($place, $answer)) {
            return self::failed('Business Profile: reviews that were deleted at Google could not be removed here. It is tried again at the next refresh.');
        }
        return array('status' => 'success', 'result' => array(
            'id'                 => $place->place_id,
            'name'               => $place->name,
            'rating'             => $answer->rating,
            'user_ratings_total' => $answer->total,
            'photo'              => Place_Settings::photo($place),
            'reviews'            => null,
        ));
    }

    private static function failed($message) {
        return array('status' => 'failed', 'result' => array('error_message' => $message, 'denied' => false));
    }

    // Google's id is longer than the column and nobody needs it, so a fingerprint stands in.
    private static function id($review) {
        return 'bp-' . sha1($review->reviewId);
    }

    private function convert($place, $reviews, $lang, $local_img) {
        $photos  = wp_list_pluck((array) $this->dao->review_rows($place->id), 'profile_photo_url', 'review_id');
        $copies  = 0;
        $out     = array();
        foreach ($reviews as $r) {
            $name    = isset($r->reviewer->displayName) ? $r->reviewer->displayName : '';
            $created = isset($r->createTime) ? (int) strtotime($r->createTime) : 0;
            $time    = isset($r->updateTime) ? (int) strtotime($r->updateTime) : $created;
            $review = (object) array(
                'provider'    => 'google',
                'id'          => self::id($r),
                'rating'      => (int) $r->starRating,
                'text'        => self::original(isset($r->comment) ? $r->comment : ''),
                'time'        => $time,
                'created'     => $created,
                'language'    => $lang,
                'author_name' => $name,
                'local_img'   => false,
            );
            if (!empty($r->reviewer->profilePhotoUri)) {
                $url = $r->reviewer->profilePhotoUri;
                $row = isset($photos['google:' . $review->id]) ? $photos['google:' . $review->id] : '';
                // The copy on this site is named after the address it came from: the same address needs no second copy.
                if (!$local_img || strpos($row, md5($url)) === false) {
                    $review->profile_photo_url = $url;
                    $review->local_img = $local_img && $copies++ < self::PHOTOS;
                }
            }
            // A reply Google has not approved is not public.
            if (!empty($r->reviewReply->comment) && (!isset($r->reviewReply->reviewReplyState) || $r->reviewReply->reviewReplyState === 'APPROVED')) {
                $review->reply = self::original($r->reviewReply->comment);
                $review->reply_time = isset($r->reviewReply->updateTime) ? (int) strtotime($r->reviewReply->updateTime) : null;
            }
            $out[] = $review;
        }
        return $out;
    }

    // Google adds a translation to the words, before them or after them. Only what the reviewer wrote is kept.
    public static function original($text) {
        if (preg_match('/^\(Translated by Google\).*?\(Original\)\s*(.+)$/s', $text, $m)) {
            return trim($m[1]);
        }
        return trim((string) preg_replace('/\s*\(Translated by Google\).*$/s', '', $text));
    }

    // Removes what is stored and no longer at Google. Whether all of it went.
    private function drop_gone($place, $answer) {
        foreach (array_chunk((array) $this->gone($place, $answer), 100) as $batch) {
            $this->dao->delete_reviews($batch);
        }
        return $this->gone($place, $answer) === array();
    }

    // Null when the database could not say.
    private function gone($place, $answer) {
        $rows = $this->dao->review_rows($place->id);
        if ($rows === null) {
            return null;
        }
        $there = array();
        foreach ($answer->reviews as $r) {
            $there['google:' . self::id($r)] = true;
        }
        return array_values(array_filter($rows, function ($row) use ($there, $answer) {
            // Only those not stored again since Google was asked: a refresh that started later knows better.
            return !isset($there[$row->review_id]) && (int) $row->seen < $answer->asked;
        }));
    }

    // Every day: what Google has not confirmed for 30 days goes, whether the access ended or the place was disconnected.
    public function expire() {
        if (get_option(self::PLACES) === false || !Retention::ready()) {
            return 0;
        }
        $rows = $this->dao->unseen_since(self::PREFIX, time() - self::KEEP_DAYS * DAY_IN_SECONDS);
        $gone = 0;
        foreach (array_chunk($rows, 100) as $batch) {
            $gone += $this->dao->delete_reviews($batch);
        }
        if ($gone > 0) {
            Core::clear_feed_cache();
            Page_Cache::purge();
        }
        return $gone;
    }

    // Everything one review can be known by later: its id, the reviewer's profile link, or their name with the time.
    private static function marks($place, $review_id, $link, $name, $times) {
        $marks = strpos((string) $review_id, self::PREFIX) === 0 ? array($review_id) : array();
        if ($link) {
            $marks[] = sha1((int) $place . '|' . $link);
        }
        foreach (array_filter($times) as $time) {
            $marks[] = sha1((int) $place . '|' . $name . '|' . (int) $time);
        }
        return $marks;
    }

    // Reviews removed on request, by their rows.
    public static function forget($rows) {
        // Two removals at once would each write the list without the other's. Only a database without named locks needs more than one try.
        for ($i = 0; ($lock = Table_Migration::take('rsgp_removed', 'rsgp_removed_lock', 5)) === '' && $i < 20; $i++) {
            usleep(100000);
        }
        wp_cache_delete(self::REMOVED, 'options');
        wp_cache_delete('notoptions', 'options');
        $removed = (array) get_option(self::REMOVED, array());
        foreach ($rows as $row) {
            $removed = array_merge($removed, self::marks($row->google_place_id, $row->review_id, $row->author_url, (string) $row->author_name, array($row->time)));
        }
        update_option(self::REMOVED, array_values(array_unique($removed)), false);
        Table_Migration::unlock($lock);
    }

    // Whether a review Google sent, either way of reading, was removed on request.
    public static function forgotten($place_id, $review, $review_id, $time) {
        $removed = get_option(self::REMOVED);
        return $removed && array_intersect(self::marks(
            $place_id, $review_id, empty($review->author_url) ? '' : $review->author_url, empty($review->author_name) ? '' : $review->author_name,
            array($time, empty($review->created) ? 0 : $review->created)
        ), $removed);
    }

    public static function render() {
        if (!self::available()) {
            return;
        }
        $action = admin_url('admin-post.php?action=grw_settings_save&grw_tab=google');
        $places = (array) get_option(self::PLACES, array());
        ?>
        <h3>Google Business Profile</h3>
        <p>The Places API sends 5 reviews at most. Somebody who manages the Business Profile can let this site read all of them.</p>
        <form method="post" action="<?php echo esc_url($action); ?>">
            <?php wp_nonce_field('grw-wpnonce_save_business', 'grw-form_nonce_save_business'); ?>
            <div class="grw-field">
                <div class="grw-field-label"><label for="rsgp_business_client_id">Client ID</label></div>
                <div class="wp-review-field-option"><input type="text" id="rsgp_business_client_id" name="rsgp_business_client_id" class="regular-text" autocomplete="off" value="<?php echo esc_attr((string) get_option(self::CLIENT)); ?>"></div>
            </div>
            <div class="grw-field">
                <div class="grw-field-label"><label for="rsgp_business_client_secret">Client secret</label></div>
                <div class="wp-review-field-option">
                    <input type="password" id="rsgp_business_client_secret" name="rsgp_business_client_secret" class="regular-text" autocomplete="new-password" value="" placeholder="<?php echo get_option(self::SECRET) ? 'Saved. Type a new one to replace it' : ''; ?>">
                    <p>From the OAuth client (type: web application) of the Google Cloud project Google approved. Add this address to its authorised redirect URIs:<br><code><?php echo esc_html(self::back_url()); ?></code></p>
                    <input type="submit" value="Save" name="save_business" class="button">
                </div>
            </div>
        </form>
        <div class="grw-field">
            <div class="grw-field-label"><label>Access</label></div>
            <div class="wp-review-field-option">
                <?php if (get_option(self::TOKEN) && !self::connected()) { ?>
                <div class="grw-warn">The access was given on another site, so this copy does not use it.</div>
                <?php } elseif (self::connected()) { ?>
                <p>Connected. Reviews are read for: <?php echo esc_html($places ? implode(', ', self::names($places)) : 'no place on this site'); ?>. Reviews not read again within <?php echo (int) self::KEEP_DAYS; ?> days are removed, as Google asks.</p>
                <?php } ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php?action=rsgp_business_connect')); ?>" style="display:inline">
                    <?php wp_nonce_field('rsgp_business', 'rsgp_nonce'); ?>
                    <input type="submit" value="<?php echo self::connected() ? 'Connect again' : 'Connect with Google'; ?>" class="button">
                </form>
                <?php if (get_option(self::TOKEN)) { ?>
                <form method="post" action="<?php echo esc_url($action); ?>" style="display:inline">
                    <?php wp_nonce_field('grw-wpnonce_business_access', 'grw-form_nonce_business_access'); ?>
                    <?php if (self::connected()) { ?><input type="submit" value="Look for new places" name="business_link" class="button"><?php } ?>
                    <input type="submit" value="Disconnect" name="business_disconnect" class="button" onclick="return confirm('Disconnect? Reviews read this way are removed after <?php echo (int) self::KEEP_DAYS; ?> days.')">
                </form>
                <?php } ?>
            </div>
        </div>
        <?php
    }

    // The names of the linked places.
    private static function names($places) {
        $names = array();
        foreach ((new Google_Dao(new Connect_Helper()))->get_places() as $place) {
            if (isset($places[$place->place_id])) {
                $names[] = $place->name;
            }
        }
        return $names;
    }
}
