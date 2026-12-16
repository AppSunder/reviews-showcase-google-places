<?php

namespace RSGP\Includes;

if (!defined('ABSPATH')) {
    exit;
}

// The Google key: saved with the day it was saved and the site it was saved on, shown back only masked.
class Google_Key {

    const KEY = 'rsgp_google_api_key';

    const SAVED = 'rsgp_google_key_saved';

    const SITE = 'rsgp_google_key_site';

    // Days after which the key is suggested for replacement.
    const OLD_DAYS = 365;

    public static function save($key) {
        // The same key pasted again is still the same old key.
        if ($key === get_option(self::KEY)) {
            self::stamp();
            return;
        }
        if (!update_option(self::KEY, $key)) {
            return;
        }
        update_option(self::SAVED, (string) time(), false);
        update_option(self::SITE, self::host(), false);
        Activity_Log::add('Saved a new Google API key');
    }

    public static function remove() {
        $had  = (string) get_option(self::KEY) !== '';
        $gone = update_option(self::KEY, '');
        delete_option(self::SAVED);
        delete_option(self::SITE);
        delete_option('rsgp_google_api_error');
        if ($had && $gone) {
            Activity_Log::add('Removed the Google API key');
        }
        Refresh_Health::reset();
    }

    // The site's address without the scheme: host and path, so two sites in folders of one domain are told apart.
    private static function host() {
        $u = wp_parse_url(home_url());
        return strtolower(isset($u['host']) ? $u['host'] : '') . (isset($u['path']) ? untrailingslashit($u['path']) : '');
    }

    // A key saved before this was tracked counts from the first time it is looked at.
    public static function stamp() {
        if (!get_option(self::KEY)) {
            return;
        }
        if (!get_option(self::SAVED)) {
            update_option(self::SAVED, (string) time(), false);
        }
        if (!get_option(self::SITE)) {
            update_option(self::SITE, self::host(), false);
        }
    }

    public static function masked($key) {
        $key = (string) $key;
        return strlen($key) > 10 ? substr($key, 0, 4) . str_repeat("\xE2\x80\xA2", 8) . substr($key, -4) : str_repeat("\xE2\x80\xA2", strlen($key));
    }

    public static function age_days() {
        $saved = (int) get_option(self::SAVED);
        return $saved ? (int) floor((time() - $saved) / DAY_IN_SECONDS) : 0;
    }

    // The site the key was saved on, when this is another one: a copy of a site (staging) carries the key with it and refreshes with it.
    public static function other_site() {
        $site = (string) get_option(self::SITE);
        // Host names ignore case, paths do not: the host is stored in lower case and the whole is compared as it is.
        return $site !== '' && $site !== self::host() ? $site : '';
    }

    // The key area of a settings form. Never prints the key: a new one is typed in, an empty box keeps the saved one.
    public static function render_field() {
        self::stamp();
        $key = get_option(self::KEY);
        if ($key) {
            echo '<p><code>' . esc_html(self::masked($key)) . '</code> saved ' . esc_html(wp_date('j M Y', (int) get_option(self::SAVED))) . ' (' . (int) self::age_days() . ' days ago)</p>';
            if (self::age_days() >= self::OLD_DAYS) {
                echo '<div class="grw-warn">This key is over a year old. Create a new one in the Google Cloud Console, paste it below and delete the old one there, so a key that leaked long ago stops working.</div>';
            }
            if (self::other_site()) {
                echo '<div class="grw-warn">This key was saved on ' . esc_html(self::other_site()) . ', not on this site. If this is a copy of that site, replace the key below with one of its own, or this copy spends the original site\'s allowance and may also refresh its reviews.</div>';
            }
        }
        echo '<input type="text" id="rsgp_google_api_key" name="rsgp_google_api_key" class="regular-text" autocomplete="off" value="" placeholder="' . esc_attr($key ? 'Paste a new key to replace this one' : 'Paste your Google Places API key') . '">';
    }

    // After the Save button, so Enter in the key box saves rather than removes.
    public static function render_remove() {
        if (get_option(self::KEY)) {
            wp_nonce_field('grw-wpnonce_remove_key', 'grw-form_nonce_remove_key');
            echo ' <input type="submit" value="Remove key" name="remove_key" class="button" onclick="return confirm(\'Remove the saved key? Reviews stop refreshing until you save another.\')" />';
        }
    }
}
