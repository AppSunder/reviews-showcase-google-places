<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- save_from_post_array() checks the capability, then check_nonce() verifies the nonce of each submitted action before any value is read; the GET values only choose a tab

namespace RSGP\Includes;

class Settings_Save {

    private $activator;
    private $reviews_cron;

    public function __construct(Activator $activator, Reviews_Cron $reviews_cron) {
        $this->activator = $activator;
        $this->reviews_cron = $reviews_cron;
    }

    public function register() {
        add_action('admin_post_grw_settings_save', array($this, 'save_from_post_array'));
    }

    public function save_from_post_array() {
        global $wpdb;

        if (!current_user_can('manage_options')) {
            die('The account you\'re logged in to doesn\'t have permission to access this page.');
        }

        if (!empty($_POST)) {
            $nonce_result_check = $this->check_nonce();
            if ($nonce_result_check === false) {
                die('Unable to save changes. Make sure you are accessing this page from the Wordpress dashboard.');
            }
        }

        $notice_code = null;
        update_option('rsgp_notice_type', 'success');

        if (isset($_POST['active']) && isset($_GET['active'])) {
            $active = $_GET['active'] == '1' ? '1' : '0';
            update_option('rsgp_active', $active);
            $notice_code = 'settings_active_' . $active;
        }

        if (isset($_POST['save'])) {
            $notice_code = 'settings_save';
            $fields = array(
                'rsgp_async_css',
                'rsgp_demand_assets',
                'rsgp_rucss_safelist',
                'rsgp_inlinecss',
                'rsgp_freq_revs_upd',
                'rsgp_google_api_key'
            );
            foreach ($fields as $field) {

                if (isset($_POST[$field])) {
                    $value = trim(sanitize_text_field(wp_unslash($_POST[$field])));
                    // The key field is never filled in with the saved key, so an empty box means keep it.
                    if ($field == 'rsgp_google_api_key') {
                        if ($value === '') {
                            continue;
                        }
                        Google_Key::save($value);
                    } else {
                        update_option($field, $value);
                    }

                    // If save Google API key automatically enable a reviews update cron
                    if ($field == 'rsgp_google_api_key' && strlen($value) > 0) {
                        update_option('rsgp_revupd_cron', '1');

                        delete_option('rsgp_google_api_error');
                        Refresh_Health::reset();

                        // Test Google API key
                        $res = wp_remote_get(RSGP_GOOGLE_PLACE_API . 'details/json?placeid=ChIJ3TH9CwFZwokRIvNO1SP0WLg&key=' . rawurlencode($value), \RSGP\Includes\Core\Google_Http::args());
                        $body_json = json_decode(wp_remote_retrieve_body($res));
                        $legacy_error = '';
                        if (isset($body_json->status) && $body_json->status == 'REQUEST_DENIED') {
                            $legacy_error = isset($body_json->error_message) ? $body_json->error_message : $body_json->status;
                            $res = wp_remote_get(RSGP_GOOGLE_PLACE_API_NEW . 'ChIJ3TH9CwFZwokRIvNO1SP0WLg?fields=rating&key=' . rawurlencode($value), \RSGP\Includes\Core\Google_Http::args());
                            $body_json = json_decode(wp_remote_retrieve_body($res));
                        }
                        $error = '';
                        if ($body_json) {
                            $error = isset($body_json->error) ? $body_json->error->message : (isset($body_json->error_message) ? $body_json->error_message : '');
                            if (!empty($error)) {
                                update_option('rsgp_google_api_error', $legacy_error ? 'Places API: ' . $legacy_error . "\nPlaces API (New): " . $error : $error);
                                update_option('rsgp_notice_msg', $error);
                                update_option('rsgp_notice_type', 'error');
                                $notice_code = 'custom_msg';
                            }
                        }
                        // No answer is not a yes: a status (legacy) or a rating (new) is.
                        if (empty($error) && !isset($body_json->status) && !isset($body_json->rating)) {
                            update_option('rsgp_notice_msg', 'The key was saved, but it could not be tested. ' . \RSGP\Includes\Core\Connect_Helper::failed($res, $body_json));
                            update_option('rsgp_notice_type', 'error');
                            $notice_code = 'custom_msg';
                        }
                    }

                    // Change reviews update cron frequency
                    if ($field == 'rsgp_freq_revs_upd' && strlen($value) > 0) {
                        $this->reviews_cron->reschedule();
                    }
                }
            }
        }

        if (isset($_POST['create_db'])) {
            $notice_code = $this->activator->create_db() ? 'settings_create_db' : $this->database_failed('Not every table could be created.');
        }

        // The tables are the plugin's own, so erasing them is safe beside the original plugin, which keeps its own.
        $erasing = isset($_POST['install']) || isset($_POST['reset_all']);
        $refusal = '';
        if ($erasing && !is_super_admin() && (!empty($_POST['install_multisite']) || !empty($_POST['reset_all_multisite']))) {
            // "For all sites" reaches every site of the network, so only a network administrator may ask for it.
            $refusal = 'Only a network administrator can erase the data of all sites.';
        }
        $shared = $refusal !== '';
        if ($shared) {
            update_option('rsgp_notice_msg', $refusal);
            update_option('rsgp_notice_type', 'error');
            $notice_code = 'custom_msg';
        }

        if (isset($_POST['install']) && !$shared) {
            $install_multisite = isset($_POST['install_multisite']) ? sanitize_text_field(wp_unslash($_POST['install_multisite'])) : null;
            // Settings and widgets go only once the reviews did, so a failure leaves something to try again with.
            if ($this->activator->drop_db($install_multisite)) {
                $this->activator->delete_all_options($install_multisite);
                $this->activator->delete_all_feeds($install_multisite);
                $this->reviews_cron->deactivate();
                $notice_code = $this->activator->activate() ? 'settings_install' : $this->database_failed('Everything was removed, but the tables could not be created again.');
            } else {
                $notice_code = $this->database_failed('The tables could not be removed, so nothing else was.');
            }
        }

        if (isset($_POST['reset_all']) && !$shared) {
            $reset_all_multisite = isset($_POST['reset_all_multisite']) ? sanitize_text_field(wp_unslash($_POST['reset_all_multisite'])) : false;
            if ($this->activator->drop_db($reset_all_multisite)) {
                $this->activator->delete_all_options($reset_all_multisite);
                $this->activator->delete_all_feeds($reset_all_multisite);
                $this->reviews_cron->deactivate();
                $notice_code = 'settings_reset_all';
            } else {
                $notice_code = $this->database_failed('The tables could not be removed, so nothing else was.');
            }
        }

        if (isset($_POST['debug_mode'])) {
            $debug_mode = $_POST['debug_mode'] == 'Enable' ? '1' : '0';
            update_option('rsgp_debug_mode', $debug_mode);
            $notice_code = 'settings_debug_mode_' . $debug_mode;
        }

        if (isset($_POST['update_db_ver']) && isset($_POST['update_db'])) {
            $update_db_ver = sanitize_text_field(wp_unslash($_POST['update_db_ver']));
            if (strlen($update_db_ver) > 0) {
                $notice_code = $this->activator->update_db($update_db_ver) ? 'settings_update_db' : $this->database_failed('Part of the upgrade failed. It can be run again.');
            }
        }

        if (isset($_POST['revupd_cron'])) {
            $revupd_cron = $_POST['revupd_cron'] == 'Enable' ? '1' : '0';
            if ($revupd_cron == '0') {
                $this->reviews_cron->deactivate();
            }
            update_option('rsgp_revupd_cron', $revupd_cron);
            $notice_code = 'settings_revupd_cron_' . $revupd_cron;
        }

        if (isset($_POST['remove_reviewer'])) {
            $who = isset($_POST['reviewer']) ? trim(sanitize_text_field(wp_unslash($_POST['reviewer']))) : '';
            $privacy = new Privacy(new \RSGP\Includes\Core\Google_Dao(new \RSGP\Includes\Core\Connect_Helper()));
            $rows = $who === '' ? array() : $privacy->find(array('names' => array($who), 'urls' => array($who)));
            if (!$rows) {
                $message = $who === '' ? 'Type the reviewer\'s name or the link to their Google profile.' : 'No stored review matches that name or link exactly.';
                update_option('rsgp_notice_type', 'error');
            } else {
                $res = $privacy->remove($rows, true);
                $message = 'Removed ' . $res['removed'] . ' review' . ($res['removed'] === 1 ? '' : 's') . ' by that reviewer, with their photos.' . ($res['failed'] ? ' ' . $res['failed'] . ' could not be removed; try again.' : '');
                update_option('rsgp_notice_type', $res['failed'] ? 'error' : 'success');
            }
            update_option('rsgp_notice_msg', $message);
            $notice_code = 'custom_msg';
        }

        if (isset($_POST['remove_key'])) {
            Google_Key::remove();
            update_option('rsgp_notice_type', 'success');
            update_option('rsgp_notice_msg', 'The Google key was removed. Reviews are not refreshed until you save another.');
            $notice_code = 'custom_msg';
        }

        if (isset($_POST['save_business']) && Business_Profile::available()) {
            Business_Profile::save_client(
                isset($_POST['rsgp_business_client_id']) ? trim(sanitize_text_field(wp_unslash($_POST['rsgp_business_client_id']))) : '',
                isset($_POST['rsgp_business_client_secret']) ? trim(sanitize_text_field(wp_unslash($_POST['rsgp_business_client_secret']))) : ''
            );
            $notice_code = 'settings_save';
        }

        if (isset($_POST['business_link']) && Business_Profile::available()) {
            list($message, $bad) = (new Business_Profile(new \RSGP\Includes\Core\Google_Dao(new \RSGP\Includes\Core\Connect_Helper())))->link_again();
            update_option('rsgp_notice_type', $bad ? 'error' : 'success');
            update_option('rsgp_notice_msg', $message);
            $notice_code = 'custom_msg';
        }

        if (isset($_POST['business_disconnect']) && Business_Profile::available()) {
            Business_Profile::disconnect();
            update_option('rsgp_notice_type', 'success');
            update_option('rsgp_notice_msg', 'Disconnected. Reviews are refreshed with the Google key again.');
            $notice_code = 'custom_msg';
        }

        if (isset($_POST['drop_legacy'])) {
            $dropped = Table_Migration::drop_legacy();
            update_option('rsgp_notice_type', $dropped ? 'success' : 'error');
            update_option('rsgp_notice_msg', $dropped ? 'The old tables were removed.' : 'Nothing was removed: the original plugin is installed, or the reviews have not been copied yet.');
            $notice_code = 'custom_msg';
        }

        if (isset($_POST['save_retention'])) {
            $months = isset($_POST['retention_months']) ? (int) $_POST['retention_months'] : 0;
            $months = $months < Retention::MIN_MONTHS ? 0 : min($months, Retention::MAX_MONTHS);
            update_option(Retention::OPTION, (string) $months);
            $notice_code = 'custom_msg';
            if ($months > 0 && !Retention::ready()) {
                update_option('rsgp_notice_type', 'error');
                update_option('rsgp_notice_msg', 'The setting was saved, but the database could not be prepared for it, so no review will be removed yet. Try saving again, or check Settings, Advance, Create tables.');
            } else {
                update_option('rsgp_notice_type', 'success');
                update_option('rsgp_notice_msg', $months > 0
                    ? 'Reviews Google has not returned for ' . $months . ' months will be removed after a refresh.'
                    : 'Old reviews are kept for as long as the plugin is installed.');
            }
        }

        if (isset($_POST['remove_data'])) {
            $remove_data = $_POST['remove_data'] == 'Enable' ? '1' : '0';
            update_option(Uninstaller::FLAG, $remove_data);
            $notice_code = 'settings_remove_data_' . $remove_data;
        }

        // Last, as erasing everything erases the log too. The key has an entry of its own.
        $names = array(
            'active' => 'Switched the plugin on or off', 'save' => 'Saved the settings', 'create_db' => 'Created the tables', 'install' => 'Reinstalled the plugin data',
            'reset_all' => 'Erased all data', 'debug_mode' => 'Switched debug mode', 'update_db' => 'Ran the database upgrade', 'revupd_cron' => 'Switched the daily refresh',
            'save_business' => 'Saved the Business Profile client', 'save_retention' => 'Changed how long old reviews are kept', 'remove_data' => 'Changed what deleting the plugin removes',
        );
        foreach ($names as $field => $what) {
            if (isset($_POST[$field])) {
                Activity_Log::add($what . (get_option('rsgp_notice_type') === 'error' ? ' (with a problem)' : ''));
            }
        }

        $this->redirect_to_tab($notice_code);
    }

    public function redirect_to_tab($notice_code = '') {
        if (empty($_GET['grw_tab'])) {
            wp_safe_redirect(wp_get_referer());
            exit;
        }

        $tab = sanitize_text_field(wp_unslash($_GET['grw_tab']));

        $query_args = array(
            'grw_tab' => $tab,
        );

        if (!empty($notice_code)) {
            $query_args['grw_notice'] = $notice_code;
        }

        wp_safe_redirect(add_query_arg($query_args, wp_get_referer()));
        exit;
    }

    private function database_failed($message) {
        global $wpdb;
        $why = $wpdb->last_error ? $wpdb->last_error : preg_replace('/^\d+: /', '', (string) get_option('rsgp_last_error', ''));
        update_option('rsgp_notice_msg', $message . ($why !== '' ? ' The database said: ' . $why : ''));
        update_option('rsgp_notice_type', 'error');
        return 'custom_msg';
    }

    // Each submitted action must come with the nonce its own form carries: a valid nonce for one form does not authorize another's action.
    private function check_nonce() {
        $nonce_actions = array(
            'active' => 'active', 'save' => 'save', 'create_db' => 'create_db', 'install' => 'create_db', 'reset_all' => 'reset_all',
            'debug_mode' => 'debug_mode', 'update_db' => 'update_db', 'revupd_cron' => 'revupd_cron',
            'remove_data' => 'remove_data', 'remove_reviewer' => 'remove_reviewer', 'save_retention' => 'save_retention', 'remove_key' => 'remove_key', 'drop_legacy' => 'drop_legacy',
            'save_business' => 'save_business', 'business_link' => 'business_access', 'business_disconnect' => 'business_access'
        );
        $checked = false;
        foreach ($nonce_actions as $field => $nonce) {
            if (isset($_POST[$field])) {
                check_admin_referer('grw-wpnonce_' . $nonce, 'grw-form_nonce_' . $nonce);
                $checked = true;
            }
        }
        return $checked;
    }

}

// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
