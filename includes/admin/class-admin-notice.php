<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- the GET value only picks a fixed notice text to display

namespace RSGP\Includes\Admin;

class Admin_Notice {

    private $notice_id;

    private static $plugin_notices = array(
        'settings_active_0'      => 'Plugin disabled successfully.',
        'settings_active_1'      => 'Plugin enabled successfully.',
        'settings_save'          => 'Settings saved successfully.',
        'settings_create_db'     => 'Database re-created successfully.',
        'settings_install'       => 'Plugin installed from scratch successfully.',
        'settings_reset_all'     => 'All data including settings and reviews deleted successfully.',
        'settings_debug_mode_0'  => 'Debug mode disabled successfully.',
        'settings_debug_mode_1'  => 'Debug mode enabled successfully.',
        'settings_update_db'     => 'Database updated successfully.',
        'settings_revupd_cron_0' => 'Reviews update daily schedule disabled successfully.',
        'settings_revupd_cron_1' => 'Reviews update daily schedule enabled successfully.',
        'settings_del_dup_revs'  => 'Duplicate reviews removed',
        'settings_remove_data_0' => 'Your data will be kept if the plugin is deleted.',
        'settings_remove_data_1' => 'Your settings, widgets and reviews will be removed if the plugin is deleted.',
    );

    public function register() {
        add_filter('removable_query_args', array($this, 'remove_query_args'));
        add_action('admin_notices', array($this, 'parse_notices_from_url'));
        add_action('admin_notices', array($this, 'render_notices'));
    }

    public function remove_query_args($args) {
        return array_merge($args, array('grw_notice'));
    }

    public function parse_notices_from_url() {
        if (!isset($_GET['grw_notice'])) {
            return;
        }

        $this->notice_id = sanitize_text_field(wp_unslash($_GET['grw_notice']));
    }

    public function render_notices() {
        if (empty($this->notice_id) || !$this->is_valid_screen()) {
            return;
        }

        // The code arrives from the URL, so it can be anything.
        if ($this->notice_id !== 'custom_msg' && !isset(self::$plugin_notices[$this->notice_id])) {
            $this->notice_id = '';
            return;
        }

        if (doing_action('admin_notices') && $this->needs_repositioned()) {
            add_action('rsgp_admin_notices', array($this, 'render_notices'));
            return;
        }

        ?>
        <div class="notice notice-<?php echo esc_attr(get_option('rsgp_notice_type')); ?> is-dismissible">
            <p><?php echo $this->notice_id != 'custom_msg' ? wp_kses_post(self::$plugin_notices[$this->notice_id]) : esc_html(get_option('rsgp_notice_msg')); ?></p>
        </div>
        <?php

        $this->notice_id = '';
    }

    protected function is_valid_screen($screen_id = '') {
        if ($screen_id === '') {
            $screen = get_current_screen();
            $screen_id = $screen->id;
        }

        return $screen_id === 'dashboard' || $screen_id === 'plugins' || Admin_Menu::is_plugin_screen($screen_id);
    }

    protected function needs_repositioned($screen_id = '') {
        if ($screen_id === '') {
            $screen = get_current_screen();
            $screen_id = $screen->id;
        }

        $screen_ids = array('google-reviews_page_grw-settings');
        return in_array($screen_id, $screen_ids) ? true : false;
    }

}

// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
