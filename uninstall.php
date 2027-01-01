<?php

// Runs when the plugin is deleted from the Plugins screen. All the work, and the reasons it usually does nothing, are in Uninstaller.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (!defined('ABSPATH')) {
    exit;
}

// The plugin from before the rename is the one running, with the same data and the same class names: nothing is this one's to remove.
if (defined('RSGP_PLUGIN_FILE') && dirname(RSGP_PLUGIN_FILE) !== __DIR__) {
    return;
}

// The photo cleanup needs the data classes; WordPress includes this file without loading the plugin.
require_once __DIR__ . '/autoloader.php';
require_once __DIR__ . '/includes/class-migration.php';
require_once __DIR__ . '/includes/core/class-database.php';
require_once __DIR__ . '/includes/class-uninstaller.php';

RSGP\Includes\Uninstaller::run();
