<?php

/**
 * AJAX Debug Hook for Remove Unused Media Pro
 *
 * This file hooks into WordPress to enable AJAX debugging
 * without modifying core files.
 */

use RemoveUnusedMediaPro\Util;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Only hook for AJAX requests and if debug mode is enabled
if (defined('DOING_AJAX') && DOING_AJAX && Util::is_debug_enabled()) {
    // Register initialization hook that runs early in AJAX processing
    add_action('plugins_loaded', 'rump_hook_ajax_debug', 1);
}

/**
 * Hook into AJAX processing to add debugging
 */
function rump_hook_ajax_debug() {
    // Include our debug handler file but only for our plugin's AJAX actions
    if (isset($_REQUEST['action']) && $_REQUEST['action'] === 'rump_run_scan') {
        // Set up our error handling
        include_once plugin_dir_path(__FILE__) . 'debug-ajax.php';
    }
}
