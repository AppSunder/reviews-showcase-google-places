<?php

namespace RSGP\Includes;

if (!defined('ABSPATH')) {
    exit;
}

// Pages kept by a caching plugin still show the old reviews after a refresh, so each one that is installed is asked to drop them.
class Page_Cache {

    public static function purge() {
        // SiteGround Speed Optimizer.
        if (function_exists('sg_cachepress_purge_cache')) {
            sg_cachepress_purge_cache();
        }
        // WP Rocket.
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }
        // LiteSpeed Cache listens for this; without it nothing happens.
        do_action('litespeed_purge_all'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook
    }
}
