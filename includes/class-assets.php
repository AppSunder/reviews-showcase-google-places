<?php

namespace RSGP\Includes;

class Assets {

    private $url;
    private $version;
    private $debug;

    private $css_cache = array();

    private static $css_assets = array(
        'rsgp-admin-main-css'      => 'css/admin-main',
        'rsgp-public-main-css'     => 'css/public-main',
    );

    private static $js_assets = array(
        'rsgp-admin-main-js'       => 'js/admin-main',
        'rsgp-admin-model-js'      => 'js/admin-model',
        'rsgp-admin-steps-js'      => 'js/admin-steps',
        'rsgp-admin-badge-js'      => 'js/admin-badge',
        'rsgp-admin-themes-js'     => 'js/admin-themes',
        'rsgp-admin-apexcharts-js' => 'js/admin-apexcharts',
        'rsgp-public-main-js'      => 'js/public-main',
        'rsgp-rpi-admin-js'        => 'vendor/rpi-admin',
        'rsgp-rpi-public-js'       => 'vendor/rpi-public',
    );

    public function __construct($url, $version, $debug) {
        $this->url     = $url;
        $this->version = $version;
        $this->debug   = $debug;
    }

    public function register() {
        if (is_admin()) {
            add_action('admin_enqueue_scripts', array($this, 'register_styles'));
            add_action('admin_enqueue_scripts', array($this, 'register_scripts'));
            add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_styles'));
            add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        } else {
            add_action('wp_enqueue_scripts', array($this, 'register_styles'));
            add_action('wp_enqueue_scripts', array($this, 'register_scripts'));
            $rsgp_demand_assets = get_option('rsgp_demand_assets');
            if (!$rsgp_demand_assets || $rsgp_demand_assets != 'true') {
                add_action('wp_enqueue_scripts', array($this, 'enqueue_public_styles'));
                add_action('wp_enqueue_scripts', array($this, 'enqueue_public_scripts'));
            }
            add_filter('script_loader_tag', array($this, 'script_async'), 10, 2);

            $async_css = get_option('rsgp_async_css');
            if ($async_css === 'true') {
                add_filter('style_loader_tag', array($this, 'style_async'), 10, 2);
            }
        }

        $rsgp_rucss_safelist = get_option('rsgp_rucss_safelist');
        if (!$rsgp_rucss_safelist || $rsgp_rucss_safelist != 'true') {
            add_filter('get_rocket_option_remove_unused_css_safelist', array($this, 'rucss_safelist'));
        }
    }

    function script_async($tag, $handle) {
        $js_assets = array(
            'rsgp-admin-main-js'  => 'js/admin-main',
            'rsgp-public-main-js' => 'js/public-main',
        );
        if (isset($handle) && array_key_exists($handle, $js_assets)) {
            return str_replace(' src', ' defer="defer" src', $tag);
        }
        return $tag;
    }

    function style_async($tag, $handle) {
        $targets = array('rsgp-admin-main-css', 'rsgp-public-main-css');
        if (!in_array($handle, $targets, true)) return $tag;

        if (strpos($tag, 'rel=\'preload\'') !== false || strpos($tag, 'rel="preload"') !== false) return $tag;

        // The plain stylesheet stays in a noscript tag, so visitors without JavaScript still get styled.
        if (strpos($tag, "rel='stylesheet'") !== false) {
            return str_replace(
                "rel='stylesheet'",
                "rel='preload' as='style' onload='this.onload=null;this.rel=\"stylesheet\";window.dispatchEvent(new Event(\"resize\"))'",
                $tag
            ) . '<noscript>' . $tag . '</noscript>';
        }
        if (strpos($tag, 'rel="stylesheet"') !== false) {
            return str_replace(
                'rel="stylesheet"',
                'rel="preload" as="style" onload="this.onload=null;this.rel=\'stylesheet\';window.dispatchEvent(new Event(\'resize\'))"',
                $tag
            ) . '<noscript>' . $tag . '</noscript>';
        }
        return $tag;
    }

    function rucss_safelist($safelist) {
        $css_main = $this->get_public_css_url();
        if (array_search($css_main, $safelist, true) === false) {
            $safelist[] = $css_main;
        }
        return $safelist;
    }

    private function get_public_css_url() {
        $href = $this->get_css_asset('rsgp-public-main-css');
        if (is_rtl()) {
            $href = preg_replace('/\.css$/', '-rtl.css', $href);
        }
        return $href;
    }

    public function register_styles() {
        $styles = array(
            'rsgp-admin-main-css',
            'rsgp-public-main-css',
        );
        $this->register_styles_loop($styles);
    }

    public function register_scripts() {
        $scripts = array('rsgp-rpi-admin-js', 'rsgp-rpi-public-js', 'rsgp-admin-main-js', 'rsgp-public-main-js', 'rsgp-admin-apexcharts-js');
        if ($this->debug) {
            array_push($scripts, 'rsgp-admin-model-js');
            array_push($scripts, 'rsgp-admin-steps-js');
            array_push($scripts, 'rsgp-admin-badge-js');
            array_push($scripts, 'rsgp-admin-themes-js');
        }
        $this->register_scripts_loop($scripts);
    }

    public function enqueue_admin_styles() {
        wp_enqueue_style('wp-jquery-ui-dialog');
        wp_enqueue_style('rsgp-admin-main-css');
        wp_style_add_data('rsgp-admin-main-css', 'rtl', 'replace');
        $this->enqueue_public_styles();
    }

    public function enqueue_admin_scripts() {
        wp_enqueue_script('jquery');
        wp_enqueue_script('jquery-ui-core');
        wp_enqueue_script('jquery-ui-dialog');

        if ($this->debug) {
            wp_enqueue_script('rsgp-admin-model-js');
            wp_enqueue_script('rsgp-admin-steps-js');
            wp_enqueue_script('rsgp-admin-badge-js');
            wp_enqueue_script('rsgp-admin-themes-js');
        }
        wp_localize_script('rsgp-admin-main-js', 'RSGP_VARS', array('lang' => get_locale()));
        wp_enqueue_script('rsgp-rpi-admin-js');
        wp_enqueue_script('rsgp-admin-main-js');

        $this->enqueue_public_scripts();
    }

    public function enqueue_public_styles() {

        $handle = 'rsgp-public-main-css';
        // A block theme renders the block before wp_enqueue_scripts, so register now or the RTL data below is dropped.
        if (!wp_style_is($handle, 'registered')) {
            $this->register_styles();
        }
        $inlinecss = get_option('rsgp_inlinecss');
        if ($inlinecss === 'true') {
            $css = $this->get_css_content('public-main');
            if (!empty($css)) {
                wp_dequeue_style($handle);
                wp_deregister_style($handle);
                wp_register_style($handle, false, array(), $this->version);
                wp_enqueue_style($handle);
                wp_add_inline_style($handle, $css);
                return;
            }
        }

        wp_enqueue_style($handle);
        wp_style_add_data($handle, 'rtl', 'replace');
    }

    public function enqueue_public_scripts() {
        wp_enqueue_script('rsgp-rpi-public-js');
        wp_enqueue_script('rsgp-public-main-js');
    }

    private function register_styles_loop($styles) {
        foreach ($styles as $style) {
            wp_register_style($style, $this->get_css_asset($style), array(), $this->version);
        }
    }

    private function register_scripts_loop($scripts) {
        foreach ($scripts as $script) {
            wp_register_script($script, $this->get_js_asset($script), array(), $this->version, false);
        }
    }

    public function get_css_asset($asset) {
        $css = self::$css_assets[$asset];
        return $this->url . $this->css_dir() . $css . '.css';
    }

    // The build writes the right-to-left stylesheets only to dist, so an RTL page reads dist even in debug mode.
    private function css_dir() {
        return $this->debug && !is_rtl() ? 'src/' : 'dist/';
    }

    public function get_js_asset($asset) {
        $js = self::$js_assets[$asset];
        return $this->url . ($this->debug ? 'src/' : 'dist/') . $js . '.js';
    }

    public function version() {
        return $this->version;
    }

    private function get_css_content($name) {
        $key = $name . (is_rtl() ? '-rtl' : '');

        if (isset($this->css_cache[$key])) {
            return $this->css_cache[$key];
        }

        $file = RSGP_PLUGIN_PATH . '/assets/' . $this->css_dir() . 'css/' . $key . '.css';
        if (!file_exists($file) || !is_readable($file)) {
            return $this->css_cache[$key] = '';
        }
        $css = (string) file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file shipped with the plugin, read from disk, not a remote URL
        return $this->css_cache[$key] = $css;
    }
}