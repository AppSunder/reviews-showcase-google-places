<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- the GET value only chooses which tab of the support screen to show

namespace RSGP\Includes;

class Plugin_Support {

    private $debug_info;

    public function __construct($debug_info) {
        $this->debug_info = $debug_info;
    }

    public function register() {
        add_action('rsgp_admin_page_grw-support', array($this, 'init'));
        add_action('rsgp_admin_page_grw-support', array($this, 'render'));
    }

    public function init() {

    }

    public function render() {

        $tab = isset($_GET['grw_tab']) ? sanitize_text_field(wp_unslash($_GET['grw_tab'])) : '';
        if ($tab === '') $tab = 'welcome';

        $rsgp_google_api_key = get_option('rsgp_google_api_key');

        ?>
        <div class="grw-page-title">
            Help and troubleshooting
        </div>

        <div class="grw-support-workspace">

            <div data-nav-tabs="">

                <div class="nav-tab-wrapper">
                    <a href="#welcome" class="nav-tab<?php if ($tab == 'welcome') { ?> nav-tab-active<?php } ?>">
                        <?php echo esc_html__('Start here', 'reviews-showcase-google-places'); ?>
                    </a>
                    <a href="#fig" class="nav-tab<?php if ($tab == 'fig') { ?> nav-tab-active<?php } ?>">
                        <?php echo esc_html__('Setup guide', 'reviews-showcase-google-places'); ?>
                    </a>
                    <a href="#support" class="nav-tab<?php if ($tab == 'support') { ?> nav-tab-active<?php } ?>">
                        <?php echo esc_html__('Common questions', 'reviews-showcase-google-places'); ?>
                    </a>
                    <a href="#advance" class="nav-tab<?php if ($tab == 'advance') { ?> nav-tab-active<?php } ?>">
                        <?php echo esc_html__('Maintenance', 'reviews-showcase-google-places'); ?>
                    </a>
                </div>

                <div id="welcome" class="tab-content" style="display:<?php echo $tab == 'welcome' ? 'block' : 'none'?>;">
                    <h3>Show your Google reviews on your site</h3>
                    <p>The plugin fetches your business's rating and reviews from Google, stores them on your site and displays them as a slider, grid, list or badge. Visitors' browsers never have to ask Google for them.</p>
                    <ol>
                        <li><a href="<?php echo esc_url(admin_url('admin.php?page=grw-support&grw_tab=fig')); ?>">Create a Google API key</a> and save it in the settings.</li>
                        <li><a href="<?php echo esc_url(admin_url('admin.php?page=grw-widget')); ?>">Create a widget</a> and connect your business.</li>
                        <li>Place the widget on a page with its shortcode or block.</li>
                    </ol>
                    <h4>Show only some reviews on a page</h4>
                    <p>Add <code>keyword</code> to the shortcode to show the reviews that mention a word, for example <code>[rsgp_reviews id=22 keyword="blocked drain, sewer"]</code> on a drains page. Separate several keywords with commas. A keyword matches words that start with it, in any case, so <code>drain</code> also finds <code>drains</code>.</p>
                    <p>If fewer than 3 reviews match, every review is shown instead. Change that with <code>min</code>: <code>min=1</code> shows even a single match, and <code>min=0</code> never falls back. The business rating and review count stay those of the whole business.</p>
                </div>

                <div id="fig" class="tab-content" style="display:<?php echo $tab == 'fig' ? 'block' : 'none'?>;">
                    <h3>Setup guide</h3>
                    <?php include_once(dirname(RSGP_PLUGIN_FILE) . '/includes/page-setting-fig.php'); ?>
                </div>

                <div id="support" class="tab-content" style="display:<?php echo $tab == 'support' ? 'block' : 'none'?>;">
                    <h3>Common questions</h3>
                    <?php include_once(dirname(RSGP_PLUGIN_FILE) . '/includes/page-setting-support.php'); ?>
                </div>

                <div id="advance" class="tab-content" style="display:<?php echo $tab == 'advance' ? 'block' : 'none'?>;">
                    <h3>Maintenance</h3>
                    <?php include_once(dirname(RSGP_PLUGIN_FILE) . '/includes/page-setting-advance.php'); ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php?action=grw_settings_save&grw_tab=advance')); ?>">
                        <?php wp_nonce_field('grw-wpnonce_save', 'grw-form_nonce_save'); ?>
                        <div class="grw-field">
                            <div class="grw-field-label">
                                <label>Google Places API key</label>
                            </div>
                            <div class="wp-review-field-option">
                                <input type="text" id="rsgp_google_api_key" name="rsgp_google_api_key" class="regular-text" value="<?php echo esc_attr($rsgp_google_api_key); ?>">
                                <div style="padding-top:15px">
                                    <input type="submit" value="Save" name="save" class="button" />
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

            </div>
        </div>
        <?php
    }
}

// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
