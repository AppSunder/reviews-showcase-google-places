<?php
// Constants the analysis cannot work out: one is computed when WordPress loads, the other belongs to the original plugin.
define('RSGP_PLUGIN_PATH', dirname(__DIR__, 2) . '/');
define('GRW_VERSION', rand() ? '7.2' : '7.3.3');
