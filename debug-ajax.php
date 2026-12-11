<?php

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Util;

/**
 * Debug AJAX Handler for Remove Unused Media Pro
 *
 * This file adds debugging information to AJAX requests.
 * To use it, add ?debug_ajax=1 to your AJAX request.
 */

// Only run if debug mode is enabled and debug_ajax parameter is set
if (!Util::is_debug_enabled() || !isset($_GET['debug_ajax']) || $_GET['debug_ajax'] != 1) {
    return;
}

// Set up error handling
ini_set('display_errors', 1);
// Suppress deprecation warnings but keep other errors
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

// Convert errors to exceptions
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        // This error code is not included in error_reporting
        return;
    }
    $error_string = sprintf("Error [%d]: %s in %s on line %d", $severity, $message, $file, $line);
    // error_log('DEBUG AJAX: ' . $error_string);
    Logger::error($error_string);
    // Optionally throw an exception if you want to handle errors differently
    // throw new ErrorException($message, 0, $severity, $file, $line);
});

// Register shutdown function to catch fatal errors
function rump_debug_shutdown_function() {
    $error = error_get_last();
    if ($error && ($error['type'] == E_ERROR || $error['type'] == E_PARSE || $error['type'] == E_COMPILE_ERROR)) {
        $error_string = sprintf("Fatal Error: %s in %s on line %d", $error['message'], $error['file'], $error['line']);
        // error_log('DEBUG AJAX FATAL: ' . $error_string);
        Logger::critical('AJAX Fatal Error', [
            'error_details' => $error
        ]);
        // You might want to output a user-friendly message here
    }
}

register_shutdown_function('rump_debug_shutdown_function');

// Log when we're done
add_action('shutdown', function () {
    // error_log('DEBUG AJAX: Request completed - ' . date('Y-m-d H:i:s'));
    Logger::debug('AJAX Request Completed');
    // Restore original handlers
    restore_error_handler();
    restore_exception_handler();
});

function rump_debug_ajax_start() {
    if (Util::is_debug_enabled()) {
        // error_log('DEBUG AJAX: Request received - ' . date('Y-m-d H:i:s'));
        // error_log('DEBUG AJAX: GET params: ' . print_r($_GET, true));
        // error_log('DEBUG AJAX: POST params: ' . print_r($_POST, true));
        // error_log('DEBUG AJAX: SERVER info: ' . print_r($_SERVER, true));
        Logger::debug('AJAX Request Received', [
            'GET' => $_GET,
            'POST' => $_POST,
            'SERVER' => $_SERVER // Be cautious logging server info
        ]);
    }
}

function rump_debug_ajax_fatal_error() {
    if (Util::is_debug_enabled()) {
        $error = error_get_last();
        if ($error && ($error['type'] == E_ERROR || $error['type'] == E_PARSE || $error['type'] == E_COMPILE_ERROR)) {
            $error_string = sprintf("Fatal Error: %s in %s on line %d", $error['message'], $error['file'], $error['line']);
            Logger::critical('AJAX Fatal Error', [
                'error_details' => $error
            ]);
            // You might want to output a user-friendly message here
        }
    }
}

// Continue with normal processing
// (This file should be included early in AJAX processing)

/**
 * Diagnostic function to check scan state and transient data
 */
function rump_diagnostic_check_scan_status() {
    // Verify nonce
    check_ajax_referer('rump_nonce', 'nonce');

    // Check permissions
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Permission denied'));
    }

    $diagnostic_data = array(
        'rump_scan_state_option' => get_option('rump_scan_state'), // Check new state option
        'attachment_count' => wp_count_posts('attachment')->inherit,
        'settings' => get_option('rump_settings'),
        'memory_limit' => ini_get('memory_limit'),
        'max_execution_time' => ini_get('max_execution_time'),
        // Add scan progress data if available
        'scan_state_option' => get_option('rump_scan_state'), // Get the current state option
    );

    // Clear the scan state option if requested (use with caution)
    if (isset($_POST['clear_scan_state']) && $_POST['clear_scan_state']) {
        delete_option('rump_scan_state');
        $diagnostic_data['action_taken'] = 'Cleared rump_scan_state option';
    }

    error_log(print_r($diagnostic_data, true));

    wp_send_json_success($diagnostic_data);
}
add_action('wp_ajax_rump_diagnostic_check_scan_status', 'rump_diagnostic_check_scan_status');

/**
 * Debug function to test scan stop functionality and check cron jobs
 */
function rump_debug_test_scan_stop() {
    // Verify nonce
    check_ajax_referer('rump_nonce', 'nonce');

    // Check permissions
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Permission denied'));
    }

    $action = sanitize_text_field($_POST['debug_action'] ?? '');
    $result = array();

    switch ($action) {
        case 'check_cron_jobs':
            $result = rump_debug_get_scheduled_cron_jobs();
            break;

        case 'check_scan_state':
            $result = rump_debug_get_scan_state();
            break;

        case 'test_stop_transient':
            set_transient('rump_scan_stop_request', 'true', MINUTE_IN_SECONDS);
            $result = array(
                'message' => 'Stop transient set',
                'transient_value' => get_transient('rump_scan_stop_request'),
                'expires_in' => 'Will expire in 60 seconds'
            );
            break;

        case 'clear_stop_transient':
            delete_transient('rump_scan_stop_request');
            $result = array(
                'message' => 'Stop transient cleared',
                'transient_value' => get_transient('rump_scan_stop_request')
            );
            break;

        case 'force_clear_cron':
            $result = rump_debug_force_clear_verifier_crons();
            break;

        default:
            wp_send_json_error(array('message' => 'Invalid debug action'));
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_rump_debug_test_scan_stop', 'rump_debug_test_scan_stop');

/**
 * Get all scheduled RUMP-related cron jobs
 */
function rump_debug_get_scheduled_cron_jobs() {
    $crons = _get_cron_array();
    $rump_crons = array();

    if (!empty($crons) && is_array($crons)) {
        foreach ($crons as $timestamp => $hooks) {
            foreach ($hooks as $hook => $events) {
                if (strpos($hook, 'rump_') === 0) {
                    $rump_crons[$timestamp][$hook] = $events;
                }
            }
        }
    }

    return array(
        'message' => 'RUMP cron jobs found',
        'scheduled_crons' => $rump_crons,
        'total_rump_jobs' => count($rump_crons),
        'current_time' => time(),
        'formatted_time' => date('Y-m-d H:i:s')
    );
}

/**
 * Get current scan state and related options
 */
function rump_debug_get_scan_state() {
    return array(
        'scan_state' => get_option('rump_scan_state'),
        'index_status' => get_option('rump_index_status'),
        'stop_transient' => get_transient('rump_scan_stop_request'),
        'current_time' => time(),
        'formatted_time' => date('Y-m-d H:i:s')
    );
}

/**
 * Force clear all verifier cron jobs (for testing)
 */
function rump_debug_force_clear_verifier_crons() {
    $verifier_slugs = \RemoveUnusedMediaPro\Verifier_Registry::get_all_verifier_slugs();
    $cleared_jobs = array();

    foreach ($verifier_slugs as $slug) {
        $cleared = wp_clear_scheduled_hook('rump_populate_single_verifier_index', [$slug]);
        $cleared_jobs[$slug] = $cleared;
    }

    // Also clear legacy hooks
    $legacy_cleared = array(
        'rump_populate_index_table' => wp_clear_scheduled_hook('rump_populate_index_table'),
        'rump_populate_index_tables' => wp_clear_scheduled_hook('rump_populate_index_tables')
    );

    return array(
        'message' => 'Verifier cron jobs cleared',
        'cleared_verifier_jobs' => $cleared_jobs,
        'cleared_legacy_jobs' => $legacy_cleared,
        'remaining_crons' => rump_debug_get_scheduled_cron_jobs()
    );
}
