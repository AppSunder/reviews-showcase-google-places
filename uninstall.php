<?php

// Runs when the plugin is deleted from the Plugins screen. All the work, and the reasons it usually does nothing, are in Uninstaller.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (!defined('ABSPATH')) {
    exit;
}

// The photo cleanup needs the data classes; WordPress includes this file without loading the plugin.
require_once __DIR__ . '/autoloader.php';
require_once __DIR__ . '/includes/class-migration.php';
require_once __DIR__ . '/includes/core/class-database.php';
require_once __DIR__ . '/includes/class-uninstaller.php';

RSGP\Includes\Uninstaller::run();
