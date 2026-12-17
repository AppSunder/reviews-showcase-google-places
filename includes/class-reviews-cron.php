<?php

namespace RSGP\Includes;

use RSGP\Includes\Core\Core;
use RSGP\Includes\Core\Google_Dao;
use RSGP\Includes\Core\Google_Utils;
use RSGP\Includes\Core\Place_Settings;

class Reviews_Cron {

    private $google_utils;
    private $dao;

    public function __construct(Google_Utils $google_utils, Google_Dao $dao) {
        $this->google_utils = $google_utils;
        $this->dao = $dao;
    }

    public function register() {
        add_filter('cron_schedules', array($this, 'add_schedules'));
        add_action('rsgp_revupd_schedule', array($this, 'update_schedule'));
        add_action(Refresh_Health::RETRY, array($this, 'retry'));

        $this->activate();
    }

    public function activate() {
        $revupd_cron = get_option('rsgp_revupd_cron');
        $next_cron_run = wp_next_scheduled('rsgp_revupd_schedule');

        if ($revupd_cron !== '0' && !$next_cron_run) {
            $start_at = wp_rand(0, 60 * 60 * 12);
            $freq = get_option('rsgp_freq_revs_upd', 'daily');
            // Reviews from a Business Profile may be kept for 30 days: once a month would be too late for them.
            $freq = $freq === 'monthly' && Business_Profile::connected() ? 'fortnightly' : $freq;
            wp_schedule_event(time(), $freq, 'rsgp_revupd_schedule');
        }
    }

    // After a run in which nothing worked, between the schedule's own runs.
    public function retry() {
        if (get_option('rsgp_revupd_cron') !== '0') {
            $this->update_schedule();
        }
    }

    // A new frequency replaces the recurring run only: a retry that is waiting still has to happen.
    public function reschedule() {
        wp_clear_scheduled_hook('rsgp_revupd_schedule');
        $this->activate();
    }

    public function add_schedules($schedules = array()) {
		$schedules['weekly'] = array(
			'interval' => 60 * 60 * 24 * 7,
			'display'  => 'Once Weekly'
		);
        $schedules['fortnightly'] = array(
			'interval' => 60 * 60 * 24 * 14,
			'display'  => 'Every two weeks'
		);
        $schedules['monthly'] = array(
			'interval' => 60 * 60 * 24 * 30,
			'display'  => 'Once Monthly'
		);
		return $schedules;
	}

    public function update_schedule() {
        // Some hosts start WordPress's scheduled tasks twice, and a retry can meet the schedule's own run: one of them is enough.
        $lock = Table_Migration::take('rsgp_refresh', 'rsgp_refresh_lock', 0);
        if ($lock === '') {
            return;
        }
        try {
            $this->run();
        } finally {
            Table_Migration::unlock($lock);
        }
    }

    private function run() {

        // A key Google keeps refusing is left alone for a while, so it does not hammer the API or burn quota.
        if (Refresh_Health::backing_off()) {
            return;
        }

        $start_time       = floor(microtime(true) * 1000);
        $end_time         = 0;
        $place_ids        = array();
        $denied           = '';
        $last             = 0;
        $ok               = 0;
        $failed           = 0;
        $why              = '';

        $widgets = Core::place_connections();
        $shown   = $this->dao->shown_fingerprint();

        // The places in id order, starting after the one the last run ended on; a denied answer stops the run before that place is marked, so it goes first next time.
        foreach ($this->dao->places_from((int) get_option('rsgp_revupd_cron_last')) as $place) {
            $own = isset($widgets[$place->place_id]) ? $widgets[$place->place_id] : array('feeds' => array(), 'conns' => array());

            if (Place_Settings::refresh($place, $own['conns'])) {
                $langs = array();
                foreach ($own['conns'] as $conn) {
                    $langs[isset($conn->lang) ? $conn->lang : ''] = true;
                }
                $local_img = function() use ($place, $own) {
                    $flags = array();
                    foreach ($own['conns'] as $conn) {
                        if (isset($conn->local_img)) $flags[] = Place_Settings::on($conn->local_img);
                    }
                    return $flags ? in_array(true, $flags, true) : $this->dao->has_local_images($place->id);
                };

                $res = null;
                $worked = false;
                foreach ($langs ? array_keys($langs) : array($this->dao->place_lang($place)) as $lang) {
                    // Whatever goes wrong with one place must not stop the others, or reach a visitor.
                    try {
                        $res = $this->google_utils->refresh($place, $lang, $local_img);
                    } catch (\Throwable $e) {
                        $res = array('status' => 'failed', 'result' => array('error_message' => 'Could not connect: ' . $e->getMessage()));
                    }
                    // No key. A place read through its Business Profile needs none, so the others still get their turn.
                    if ($res === null) break;
                    // One language of a place that came through is a place that still refreshes, whatever the others did.
                    if (isset($res['status']) && $res['status'] === 'success' && !$worked) {
                        $worked = true;
                        $ok++;
                    }
                    if (isset($res['status']) && $res['status'] !== 'success') {
                        $failed++;
                        $why = isset($res['result']['error_message']) ? (is_object($res['result']['error_message']) ? 'Google returned an error.' : (string) $res['result']['error_message']) : 'The last refresh failed.';
                    }
                    if (!empty($res['result']['denied'])) {
                        $denied = get_option('rsgp_google_api_error');
                        $why = $denied ? $denied : $why;
                        break 2;
                    }
                }
                if ($res !== null) {
                    array_push($place_ids, $place->id);
                    foreach ($own['feeds'] as $id) {
                        delete_transient('rsgp_feed_' . RSGP_VERSION . '_' . $id . '_reviews');
                    }
                }
            }

            $last = $place->id;

            $end_time = floor(microtime(true) * 1000) - $start_time;
            if ($end_time > 5000) {
                break;
            }
        }

        if ($last) update_option('rsgp_revupd_cron_last', $last);

        Refresh_Health::record_run($ok, $failed, $why);

        // Only after a run in which Google answered for every place it asked about.
        if ($ok > 0 && $failed === 0) {
            (new Retention())->prune($this->dao);
        }

        // A run stopped part way, by a denied answer or the time limit, may still have saved something.
        if ($this->dao->shown_fingerprint() !== $shown) {
            // The widgets' own stored copies first, those of a place the run did not finish included, or the page is rebuilt from them.
            Core::clear_feed_cache();
            Page_Cache::purge();
        }

        // Log information
        $now = floor(microtime(true) * 1000);
        if ($denied) {
            $last_error = get_option('rsgp_last_error', '');
            update_option('rsgp_last_error', ($last_error ? $last_error : $now . ': ') . 'Reviews cron stopped, Google ' . str_replace("\n", ', ', $denied) . '; ');
        }
        update_option('rsgp_revupd_cron_log', 'Executed at ' . $now . ' in ' . $end_time . 'ms for places: ' . implode(", ", $place_ids));
    }

    public function deactivate() {
        wp_clear_scheduled_hook('rsgp_revupd_schedule');
        wp_clear_scheduled_hook(Refresh_Health::RETRY);
        update_option('rsgp_revupd_cron_timeout', '');
    }
}