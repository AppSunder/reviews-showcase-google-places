<?php
namespace RSGP\Includes\Core;

class Connect_Helper {

    public function upload_image($url, $name) {

        // The URL comes from a Google API answer, so only Google's own hosts are asked, and never for more than a photo needs.
        if (!preg_match('#^https?://([a-z0-9-]+\.)*(googleapis|googleusercontent|ggpht|gstatic|google)\.com(:443)?/#i', $url)) {
            $this->log_error('remote_get refused, not a Google address: ' . strtok($url, '?'));
            return $url;
        }
        $res = wp_safe_remote_get($url, Google_Http::args(array('timeout' => 8, 'limit_response_size' => 5 * MB_IN_BYTES)));
        if (is_wp_error($res)) {
            $this->log_error('remote_get: ' . $res->get_error_message());
            return $url;
        }

        $code = wp_remote_retrieve_response_code($res);
        if ($code !== 200) {
            $this->log_error('remote_get http ' . $code . ' for ' . strtok($url, '?'));
            return $url;
        }

        $bits = wp_remote_retrieve_body($res);
        if (empty($bits)) {
            $this->log_error('remote_get empty body for ' . strtok($url, '?'));
            return $url;
        }

        // Saved as .jpg in uploads, so keep only real images.
        if (!getimagesizefromstring($bits)) {
            $this->log_error('remote_get not an image for ' . strtok($url, '?'));
            return $url;
        }

        $upload_dir = wp_upload_dir(null, true);
        if (!empty($upload_dir['error'])) {
            $this->log_error('upload_dir: ' . $upload_dir['error']);
            return $url;
        }

        $filename = $name . '.jpg';
        $full_filepath = trailingslashit($upload_dir['path']) . $filename;
        $old = file_exists($full_filepath);
        if ($old && md5_file($full_filepath) === md5($bits)) {
            return trailingslashit($upload_dir['url']) . $filename;
        }

        // The photo there now stays until the new one is complete: written beside it, then moved over it.
        $upload = wp_upload_bits($old ? $name . '_new.jpg' : $filename, null, $bits);
        // WordPress may store it under another name, so the file to check, and to clean up, is the one it reports and never the old photo.
        $written = !empty($upload['file']) ? $upload['file'] : '';
        if (!empty($upload['error']) || $written === '' || !file_exists($written) || filesize($written) !== strlen($bits)) {
            if ($written !== '' && file_exists($written)) {
                wp_delete_file($written);
            }
            $this->log_error('upload_bits: ' . (!empty($upload['error']) ? $upload['error'] : 'Incomplete write'));
            return $old ? trailingslashit($upload_dir['url']) . $filename : $url;
        }

        if ($old) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- within uploads; WP_Filesystem may ask for FTP details, and a failure is handled
            if (!@rename($written, $full_filepath)) {
                wp_delete_file($written);
                $this->log_error('the new photo could not replace the old one');
            }
            return trailingslashit($upload_dir['url']) . $filename;
        }

        return isset($upload['url']) ? $upload['url'] : $url;
    }

    // What failed when a request brought no place back; never a word about the place, which may well have a rating.
    public static function failed($res, $json = null) {
        if (is_wp_error($res)) {
            $reason = $res->get_error_message();
        } else if (isset($json->error_message) || isset($json->status)) {
            $reason = isset($json->error_message) ? $json->error_message : $json->status;
        } else if (isset($json->error->message)) {
            $reason = $json->error->message;
        } else {
            $code = wp_remote_retrieve_response_code($res);
            $reason = $code == 200 ? 'the answer was empty or broken' : 'HTTP ' . trim($code . ' ' . wp_remote_retrieve_response_message($res));
        }
        // A wrong or deleted Place ID: trying again would not help.
        $later = in_array($reason, array('NOT_FOUND', 'INVALID_REQUEST'), true) ? '' : ' Try again in a few minutes.';
        return 'Could not connect: ' . rtrim($reason, '. ') . '.' . $later;
    }

    private function log_error($message) {
        $opt = get_option('rsgp_last_error', '');
        if (empty($opt)) {
            $opt = floor(microtime(true) * 1000) . ': ';
        }
        update_option('rsgp_last_error', $opt . $message . '; ');
    }
}