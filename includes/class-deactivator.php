<?php

namespace RSGP\Includes;

class Deactivator {

    private $reviews_cron;

    public function __construct(Reviews_Cron $reviews_cron) {
        $this->reviews_cron = $reviews_cron;
    }

    public function deactivate($network_wide = false) {
        if (!is_multisite() || !$network_wide) {
            $this->deactivate_site();
            return;
        }
        foreach (get_sites(array('network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 0)) as $site_id) {
            switch_to_blog($site_id);
            try {
                $this->deactivate_site();
            } finally {
                restore_current_blog();
            }
        }
    }

    private function deactivate_site() {
        $this->reviews_cron->deactivate();
        Migration::restore();
    }

}
