<?php

namespace RSGP\Includes\Core;

if (!defined('ABSPATH')) {
    exit;
}

// Google only lets a key with an HTTP referrer restriction through when the request names a referrer.
// Server-side requests send none by default, so every Places call goes out with the site address as Referer.
class Google_Http {

    public static function args($extra = []) {
        $args = array_merge(array('timeout' => 15, 'limit_response_size' => MB_IN_BYTES), $extra);
        $args['headers'] = array_merge(
            array('Referer' => trailingslashit(home_url('/'))),
            isset($extra['headers']) ? $extra['headers'] : array()
        );
        return $args;
    }
}
