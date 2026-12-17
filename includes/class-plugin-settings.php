<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- the GET value only chooses which tab of the settings screen to show

namespace RSGP\Includes;

class Plugin_Settings {

    private $debug_info;

    public function __construct($debug_info) {
        $this->debug_info = $debug_info;
    }

    public function register() {
        add_action('rsgp_admin_page_grw-settings', array($this, 'init'));
        add_action('rsgp_admin_page_grw-settings', array($this, 'render'));
    }

    public function init() {

    }

    public function render() {

        $tab = isset($_GET['grw_tab']) ? sanitize_text_field(wp_unslash($_GET['grw_tab'])) : '';
        if ($tab === '') $tab = 'active';

        $grw_enabled         = get_option('rsgp_active') == '1';
        $async_css           = get_option('rsgp_async_css');
        $rsgp_demand_assets   = get_option('rsgp_demand_assets');
        $rsgp_rucss_safelist  = get_option('rsgp_rucss_safelist');
        $rsgp_inlinecss       = get_option('rsgp_inlinecss');
        $rsgp_freq_revs_upd   = get_option('rsgp_freq_revs_upd');
        $rsgp_google_api_error = get_option('rsgp_google_api_error');
        $rsgp_google_api_key  = get_option('rsgp_google_api_key');
        ?>

        <div class="grw-page-title">
            Settings
        </div>

        <?php do_action('rsgp_admin_notices'); ?>

        <div class="grw-settings-workspace">

            <div data-nav-tabs="">

                <div class="nav-tab-wrapper">
                    <a href="#grw-general"  class="nav-tab<?php if ($tab == 'active')   { ?> nav-tab-active<?php } ?>">General</a>
                    <a href="#grw-google"   class="nav-tab<?php if ($tab == 'google')   { ?> nav-tab-active<?php } ?>">Google</a>
                    <a href="#grw-advance"  class="nav-tab<?php if ($tab == 'advance')  { ?> nav-tab-active<?php } ?>">Advance</a>
                </div>

                <div id="grw-general" class="tab-content" style="display:<?php echo $tab == 'active' ? 'block' : 'none'?>;">
                    <h3>General Settings</h3>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php?action=grw_settings_save&grw_tab=active&active=' . (string)((int)($grw_enabled != true)))); ?>">
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label>Google Reviews plugin is currently <b><?php echo $grw_enabled ? 'enabled' : 'disabled' ?></b></label>
                            </div>
                            <div class="wp-review-field-option">
                                <?php wp_nonce_field('grw-wpnonce_active', 'grw-form_nonce_active'); ?>
                                <?php wp_nonce_field('grw-wpnonce_save', 'grw-form_nonce_save', false); ?>
                                <input type="submit" name="active" class="button" value="<?php echo $grw_enabled ? 'Disable' : 'Enable'; ?>" />
                            </div>
                        </div>
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label>Async CSS assets</label>
                            </div>
                            <div class="wp-review-field-option">
                                <label>
                                    <input type="hidden" name="rsgp_async_css" value="false">
                                    <input type="checkbox" id="rsgp_async_css" name="rsgp_async_css" value="true" <?php checked('true', $async_css); ?>>
                                    Asynchronous CSS loads in the background
                                </label>
                            </div>
                        </div>
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label>Load assets on demand</label>
                            </div>
                            <div class="wp-review-field-option">
                                <label>
                                    <input type="hidden" name="rsgp_demand_assets" value="false">
                                    <input type="checkbox" id="rsgp_demand_assets" name="rsgp_demand_assets" value="true" <?php checked('true', $rsgp_demand_assets); ?>>
                                    Load static assets (JS/CSS) only on pages where reviews are showing
                                </label>
                            </div>
                        </div>
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label>Enable inline CSS</label>
                            </div>
                            <div class="wp-review-field-option">
                                <label>
                                    <input type="hidden" name="rsgp_inlinecss" value="false">
                                    <input type="checkbox" id="rsgp_inlinecss" name="rsgp_inlinecss" value="true" <?php checked('true', $rsgp_inlinecss); ?>>
                                    Output the plugin’s inline CSS styles.<br>
                                    It helps to avoid issues with broken styles after plugin's update.
                                </label>
                            </div>
                        </div>
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label>Disable RUCSS safelist</label>
                            </div>
                            <div class="wp-review-field-option">
                                <label>
                                    <input type="hidden" name="rsgp_rucss_safelist" value="false">
                                    <input type="checkbox" id="rsgp_rucss_safelist" name="rsgp_rucss_safelist" value="true" <?php checked('true', $rsgp_rucss_safelist); ?>>
                                    Disables automatic addition of the main CSS file to the safelist<br>
                                    to prevent possible style issues with optimization plugins such as NitroPack or WP Rocket
                                </label>
                                <div style="padding-top:15px">
                                    <input type="submit" value="Save" name="save" class="button" />
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <div id="grw-google" class="tab-content" style="display:<?php echo $tab == 'google' ? 'block' : 'none'?>;">
                    <h3>Google</h3>
                    <?php \RSGP\Includes\Refresh_Health::render(); ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php?action=grw_settings_save&grw_tab=google')); ?>">
                        <?php wp_nonce_field('grw-wpnonce_save', 'grw-form_nonce_save'); ?>
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label for="rsgp_freq_revs_upd">Frequency of review updates</label>
                            </div>
                            <div class="wp-review-field-option">
                                <select id="rsgp_freq_revs_upd" name="rsgp_freq_revs_upd">
                                    <option value="daily" <?php selected('daily', $rsgp_freq_revs_upd); ?>>Daily</option>
                                    <option value="weekly" <?php selected('weekly', $rsgp_freq_revs_upd); ?>>Once weekly</option>
                                    <option value="fortnightly" <?php selected('fortnightly', $rsgp_freq_revs_upd); ?>>Every two weeks </option>
                                    <option value="monthly" <?php selected('monthly', $rsgp_freq_revs_upd); ?>>Once monthly</option>
                                </select>
                            </div>
                        </div>
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label>Google Places API key</label>
                            </div>
                            <div class="wp-review-field-option">
                                <?php \RSGP\Includes\Google_Key::render_field(); ?>
                                <?php if ($rsgp_google_api_error) { ?>
                                <div class="grw-warn">Google rejected the last request with this key:<br><?php echo nl2br(esc_html($rsgp_google_api_error)); ?></div>
                                <?php } ?>
                                <?php if (!$rsgp_google_api_key) { ?>
                                <div class="grw-warn">No Google Places API key is saved, so places cannot be connected and reviews are not refreshed.<br>Create your own Google API key and save it here.</div>
                                <?php } ?>
                                <p>A Google Places API key is required to connect places and to refresh their reviews on the schedule above.</p>
                                <p>Google asks for a billing account before it issues a Places API key. Requests are billed per use, with a free monthly allowance, so refreshing a few places daily normally costs little. Check your usage and the current pricing in the Google Cloud Console.</p>
                                <p>Here is a complete guide on <a href="<?php echo esc_url(admin_url('admin.php?page=grw-support&grw_tab=fig#fig_api_key')); ?>" target="_blank">how to create your own API key</a>.</p>
                                <div style="padding-top:15px">
                                    <input type="submit" value="Save" name="save" class="button" /> <?php \RSGP\Includes\Google_Key::render_remove(); ?>
                                </div>
                            </div>
                        </div>
                    </form>
                    <?php Business_Profile::render(); ?>
                </div>

                <div id="grw-advance" class="tab-content" style="display:<?php echo $tab == 'advance' ? 'block' : 'none'?>;">
                    <h3>Advance</h3>
                    <?php include_once(dirname(RSGP_PLUGIN_FILE) . '/includes/page-setting-advance.php'); ?>
                </div>

            </div>

        </div>
        <?php
    }

}

// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
