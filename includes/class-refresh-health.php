<?php
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- the plugin's own table: the only text put into the query is a table name made from $wpdb->prefix and a constant, and the value goes through a placeholder

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Database;
use RSGP\Includes\Core\Place_Settings;

if (!defined('ABSPATH')) {
    exit;
}

// What the scheduled refresh has been doing, in words an owner can act on.
//
// Visitors are never told: a failed refresh leaves the saved reviews as they were. Only the admin screens of the plugin show
// this, and a failing key is retried less and less often so it neither hammers Google nor burns quota.
class Refresh_Health {

    const OPTION = 'rsgp_refresh_health';

    // The retry has a hook of its own: WordPress refuses a single event within ten minutes of another on the same hook.
    const RETRY = 'rsgp_revupd_retry';

    // A place that has not refreshed for 2 days is flagged, or for two rounds of the schedule when that is longer than a day.
    public static function stale_after() {
        $schedules = wp_get_schedules();
        $freq      = get_option('rsgp_freq_revs_upd', 'daily');
        $interval  = isset($schedules[$freq]['interval']) ? (int) $schedules[$freq]['interval'] : DAY_IN_SECONDS;
        return max(2 * DAY_IN_SECONDS, 2 * $interval);
    }

    private static function state() {
        $state = get_option(self::OPTION);
        $base  = array('run' => 0, 'ok' => 0, 'fails' => 0, 'error' => '', 'next' => 0, 'mailed' => '');
        return is_array($state) ? array_merge($base, $state) : $base;
    }

    // After one run of the schedule: $ok places refreshed, $failed not, $error what Google said about the last one that failed.
    public static function record_run($ok, $failed, $error = '') {
        $state = self::state();
        $state['run'] = time();
        if ($ok > 0) {
            $state['ok'] = time();
        }
        // What went wrong stays reported until a run has nothing to report; only a run where nothing worked slows the retries.
        $state['error'] = $failed > 0 ? (string) $error : '';
        $state['part']  = $failed > 0 && $ok > 0;
        if ($ok > 0 || $failed === 0) {
            $state['fails'] = 0;
            $state['next']  = 0;
        } else {
            $state['fails'] = $state['fails'] + 1;
            // 1 hour, then 2, 4, 8 and at most a day between tries.
            $state['next']  = time() + HOUR_IN_SECONDS * min(24, pow(2, min(5, $state['fails'] - 1)));
            // The schedule's own next run may be a week away; this one is the retry.
            wp_clear_scheduled_hook(self::RETRY);
            if (wp_schedule_single_event($state['next'], self::RETRY) === false) {
                // Nothing would come back to try again, so the next run of the schedule must not be held off either.
                $state['next'] = 0;
            }
        }
        update_option(self::OPTION, $state, false);
        self::notify();
    }

    // The first thing wrong, by its cause and not by its wording: the headline counts the failed tries, which must not look like a new
    // problem to the email or to a dismissed notice.
    public static function fingerprint($problems) {
        return $problems ? md5($problems[0][2]) : '';
    }

    // Email the administrator once per problem. Runs after each scheduled refresh; a problem that is still the same next time is
    // not sent again, and a clean run forgets it so the next failure is told again.
    public static function notify() {
        $problems = self::problems();
        $state    = self::state();
        $print    = self::fingerprint($problems);
        if ($state['mailed'] === $print) {
            return;
        }
        if (!$problems) {
            $state['mailed'] = '';
            update_option(self::OPTION, $state, false);
            return;
        }
        $to = apply_filters('rsgp_health_email_to', get_option('admin_email'));
        if (!$to) {
            return;
        }
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $body = "The Google reviews on " . home_url('/') . " need attention.\n\n";
        foreach ($problems as $p) {
            $body .= $p[0] . "\n" . $p[1] . "\n\n";
        }
        $body .= "Details: " . admin_url('admin.php?page=grw-settings&grw_tab=google') . "\n\n";
        $body .= "The reviews already saved keep showing to your visitors. You get this email once for each problem, and again if a different one appears later.";
        // Remembered only once it went out, so a mail server that was down gets another try on the next run.
        if (wp_mail($to, '[' . $site . '] Google reviews need attention', $body)) {
            $state['mailed'] = $print;
            update_option(self::OPTION, $state, false);
        }
    }

    // True while a refresh is failing, as opposed to merely late.
    public static function failing() {
        $state = self::state();
        return $state['fails'] > 0 || $state['error'] !== '';
    }

    // True while a failing key is being left alone.
    public static function backing_off() {
        $state = self::state();
        return $state['next'] > time();
    }

    // A new key, or a person pressing connect, deserves an immediate try. $all false: only the key was seen to work, as by a search for a
    // place, which says nothing about the place whose refresh failed.
    public static function reset($all = true) {
        $state = self::state();
        if (!$all && !empty($state['part'])) return;
        if ($state['fails'] === 0 && $state['next'] === 0 && $state['error'] === '') return;
        $state['fails'] = 0;
        $state['error'] = '';
        $state['next']  = 0;
        update_option(self::OPTION, $state, false);
    }

    // Which of the usual causes an error text is, and what to do about it.
    public static function explain($error) {
        $e = strtolower((string) $error);
        if (strpos($e, 'could not be saved') !== false) {
            return array('database', 'Google answered, but this site\'s database refused to store it: ' . $error . ' Ask your host whether the database is full or read only.');
        }
        if (strpos($e, 'business profile') === 0) {
            return array('business', (string) $error . ' The reviews already shown stay for ' . Business_Profile::KEEP_DAYS . ' days after they were last read.');
        }
        if (strpos($e, 'billing') !== false) {
            return array('billing', 'Billing is not switched on for the Google Cloud project that owns this key. In the Google Cloud Console open Billing, link a billing account to that project, then save the key again here to test it.');
        }
        if (preg_match('/referer|referrer/', $e)) {
            return array('referrer', 'The key is restricted to certain websites and this one is not on its list. In the Google Cloud Console open Credentials, edit the key and under Website restrictions add ' . wp_parse_url(home_url('/'), PHP_URL_HOST) . '/*');
        }
        if (preg_match('/quota|over_query_limit|resource_exhausted|rate limit/', $e)) {
            return array('quota', 'Google says the usage limit for this key is used up. It resets by itself; check the usage in the Google Cloud Console, or raise the limit there.');
        }
        if (preg_match('/api key|api_key|key not valid|invalid key|unauthenticated|not authorized|permission/', $e)) {
            return array('key', 'Google does not accept this key. Check it was pasted in full and that the Places API (New) is enabled for its project in the Google Cloud Console.');
        }
        if (preg_match('/timed out|curl error|http [0-9]|empty or broken|could not connect|could not resolve|connection/', $e)) {
            return array('network', 'This site could not reach Google, or Google did not answer properly. That is usually temporary and the refresh tries again by itself. If it lasts, ask your host to allow outgoing connections to places.googleapis.com and maps.googleapis.com.');
        }
        return array('other', 'Check the key under Settings, Google, and save it again to test it.');
    }

    // Places whose last good refresh is older than STALE: array of name => timestamp.
    public static function stale_places() {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}" . Database::BUSINESS_TABLE . ' WHERE updated < %d', (time() - self::stale_after()) * 1000));
        // Only places the schedule is meant to refresh: one switched off, or on no widget, is not "late".
        $widgets = Core::place_connections();
        $stale   = array();
        foreach ((array) $rows as $row) {
            $conns = isset($widgets[$row->place_id]['conns']) ? $widgets[$row->place_id]['conns'] : array();
            if (Place_Settings::refresh($row, $conns)) {
                $stale[$row->name] = (int) floor($row->updated / 1000);
            }
        }
        return $stale;
    }

    // Without a connected Business Profile always, with one only for a place to refresh that is not read through it.
    private static function needs_key() {
        global $wpdb;
        if (!Business_Profile::connected()) {
            return true;
        }
        $widgets = Core::place_connections();
        foreach ((array) $wpdb->get_results("SELECT * FROM {$wpdb->prefix}" . Database::BUSINESS_TABLE) as $row) {
            if (Business_Profile::location($row->place_id) === '' && Place_Settings::refresh($row, isset($widgets[$row->place_id]['conns']) ? $widgets[$row->place_id]['conns'] : array())) {
                return true;
            }
        }
        return false;
    }

    // Everything wrong right now, as a list of array(headline, what to do). Empty when all is well.
    public static function problems() {
        $problems = array();
        $state    = self::state();
        $key      = get_option('rsgp_google_api_key');
        $enabled  = get_option('rsgp_revupd_cron') !== '0';

        if ($moving = Table_Migration::problem()) {
            $problems[] = array('The reviews could not be moved to the plugin\'s own tables, so widgets show none yet.', $moving . ' It is tried again every few minutes; if it keeps failing, ask your host whether the database user may create tables.', 'tables');
            return $problems;
        }

        if (!$key && self::needs_key()) {
            $problems[] = array('No Google key is saved, so reviews are not being refreshed.', 'Add one under Settings, Google. The reviews already saved keep showing.', 'nokey');
            return $problems;
        }

        if ($state['fails'] > 0 || $state['error'] !== '') {
            $why = self::explain($state['error'] !== '' ? $state['error'] : 'The last refresh failed.');
            $problems[] = array(
                $state['fails'] > 0
                    ? 'Google did not accept the last ' . ($state['fails'] > 1 ? $state['fails'] . ' refreshes' : 'refresh') . ', so the reviews on your site are getting older.'
                    : 'The last refresh worked for some places but not all, so some reviews on your site are getting older.',
                $why[1],
                ($state['fails'] > 0 ? 'fail:' : 'partial:') . $why[0],
            );
        } elseif ($error = get_option('rsgp_google_api_error')) {
            $why = self::explain($error);
            $problems[] = array('Google rejected the key when it was last used.', $why[1], 'rejected:' . $why[0]);
        }

        if (!$enabled) {
            $problems[] = array('The automatic refresh is switched off.', 'Reviews are only updated when you connect a place by hand. Switch it on under Settings, Advance.', 'off');
        } else {
            $next = wp_next_scheduled('rsgp_revupd_schedule');
            if (!$next) {
                $problems[] = array('The refresh is not scheduled.', 'Deactivate and activate the plugin to schedule it again.', 'unscheduled');
            } elseif ($next < time() - 6 * HOUR_IN_SECONDS) {
                $problems[] = array('The refresh is overdue, so WordPress is not running its scheduled tasks.', defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'WP-Cron is switched off in wp-config.php, so a real cron job must call wp-cron.php regularly. Ask your host.' : 'Visit the site, or ask your host to check that WordPress scheduled tasks can run.', 'overdue');
            }
        }

        $stale = self::stale_places();
        if ($stale && empty($problems)) {
            $names = array_keys($stale);
            $problems[] = array('Not refreshed on schedule: ' . implode(', ', array_slice($names, 0, 5)) . (count($names) > 5 ? ' and ' . (count($names) - 5) . ' more' : '') . '.', 'The reviews shown are the last ones Google gave. They refresh with the next scheduled run.', 'stale');
        }
        return $problems;
    }

    // The health block for an admin screen: problems with their next step, and when each place last refreshed.
    public static function render() {
        $problems = self::problems();
        $state    = self::state();
        echo '<div class="grw-refresh-health">';
        if ($problems) {
            foreach ($problems as $p) {
                echo '<div class="notice notice-error inline"><p><b>' . esc_html($p[0]) . '</b><br>' . esc_html($p[1]) . '</p></div>';
            }
        } else {
            echo '<p>Reviews are refreshing normally.</p>';
        }
        if ($state['ok']) {
            echo '<p>Last good refresh: ' . esc_html(wp_date('j M Y, g:i a', $state['ok'])) . '.</p>';
        }
        if (self::backing_off()) {
            echo '<p>The next try is after ' . esc_html(wp_date('j M Y, g:i a', $state['next'])) . '.</p>';
        }
        self::render_scheduler();
        echo '</div>';
    }

    // Whether WordPress runs its scheduled tasks by itself. Switched off in wp-config.php, nothing refreshes unless the host calls wp-cron.php.
    public static function cron_disabled() {
        return defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
    }

    // The line to put in the host's crontab when WordPress's own scheduler is off.
    public static function system_cron_line() {
        // Cron treats a percent sign as a line break, before the shell sees the command, even inside quotes.
        return '*/15 * * * * curl -fsS ' . str_replace('%', '\\%', escapeshellarg(site_url('wp-cron.php?doing_wp_cron'))) . ' > /dev/null';
    }

    private static function render_scheduler() {
        if (!self::cron_disabled()) {
            echo '<p>Scheduled tasks: WordPress runs them when someone visits the site.</p>';
            return;
        }
        echo '<p><b>Scheduled tasks: switched off</b> (DISABLE_WP_CRON is set in wp-config.php). Reviews only refresh if your host calls WordPress\'s task runner itself. If you manage the server, add this line to its crontab:</p>';
        echo '<p><code>' . esc_html(self::system_cron_line()) . '</code></p>';
    }

    const DISMISSED = 'rsgp_health_dismissed';

    // A short notice for administrators on every admin screen. On the plugin's own screens it stays; elsewhere it can be dismissed,
    // until a different problem appears.
    public static function admin_notice() {
        if (!current_user_can('manage_options')) return;
        $problems = self::problems();
        if (!$problems) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $own    = $screen && \RSGP\Includes\Admin\Admin_Menu::is_plugin_screen($screen->id);
        $print  = self::fingerprint($problems);
        if (!$own && get_user_meta(get_current_user_id(), self::DISMISSED, true) === $print) return;
        echo '<div class="notice notice-error"><p><b>Reviews Showcase: ' . esc_html($problems[0][0]) . '</b><br>' . esc_html($problems[0][1]) . ' <a href="' . esc_url(admin_url('admin.php?page=grw-settings&grw_tab=google')) . '">Details</a>';
        if (!$own) {
            echo ' <a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=rsgp_dismiss_health&print=' . $print), 'rsgp_dismiss_health')) . '">Dismiss</a>';
        }
        echo '</p></div>';
    }

    public static function dismiss() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do that.', '', array('response' => 403));
        check_admin_referer('rsgp_dismiss_health');
        $print = isset($_GET['print']) ? preg_replace('/[^a-f0-9]/', '', sanitize_text_field(wp_unslash($_GET['print']))) : '';
        update_user_meta(get_current_user_id(), self::DISMISSED, $print);
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    // The WordPress Site Health screen: its own line for the refresh.
    public static function site_health_tests($tests) {
        $tests['direct']['rsgp_refresh'] = array('label' => 'Google reviews refresh', 'test' => array(__CLASS__, 'site_health_test'));
        return $tests;
    }

    public static function site_health_test() {
        $problems = self::problems();
        $result   = array(
            'label'       => 'Google reviews are refreshing',
            'status'      => 'good',
            'badge'       => array('label' => 'Reviews', 'color' => 'blue'),
            'description' => '<p>The scheduled refresh of the Google reviews is working.</p>',
            'actions'     => '',
            'test'        => 'rsgp_refresh',
        );
        if ($problems) {
            $result['label']       = 'Google reviews are not refreshing';
            $result['status']      = self::failing() ? 'critical' : 'recommended';
            $result['description'] = '<p>' . esc_html($problems[0][0]) . '</p><p>' . esc_html($problems[0][1]) . '</p>';
            $result['actions']     = '<p><a href="' . esc_url(admin_url('admin.php?page=grw-settings&grw_tab=google')) . '">Open the Google settings</a></p>';
        }
        return $result;
    }
}

// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
