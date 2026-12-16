<?php

namespace RSGP\Includes;

if (!defined('ABSPATH')) {
    exit;
}

// Who changed what that cannot be seen afterwards: the key, the settings, and data that was removed or imported. The newest entries only,
// on this site only. An entry never holds the key itself or the name of a reviewer.
class Activity_Log {

    const OPTION = 'rsgp_activity';

    const KEEP = 50;

    public static function add($what) {
        // Two requests at once would each write the list without the other's entry. Without the lock the entry is still better written.
        $lock = Table_Migration::take('rsgp_activity', 'rsgp_activity_lock', 2);
        wp_cache_delete(self::OPTION, 'options');
        wp_cache_delete('notoptions', 'options');
        $log  = self::all();
        $user = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        array_unshift($log, array('time' => time(), 'user' => $user && $user->exists() ? $user->user_login : '', 'what' => (string) $what));
        update_option(self::OPTION, array_slice($log, 0, self::KEEP), false);
        Table_Migration::unlock($lock);
    }

    // Newest first.
    public static function all() {
        $log = get_option(self::OPTION);
        return is_array($log) ? $log : array();
    }

    public static function render() {
        $log = self::all();
        if (!$log) {
            echo '<p>' . esc_html('Nothing yet.') . '</p>';
            return;
        }
        echo '<div style="max-height:250px;overflow:auto"><table class="widefat striped"><thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">What</th></tr></thead><tbody>';
        foreach ($log as $entry) {
            echo '<tr><td>' . esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $entry['time'])) . '</td>' .
                '<td>' . esc_html($entry['user'] === '' ? 'WordPress' : $entry['user']) . '</td><td>' . esc_html($entry['what']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
