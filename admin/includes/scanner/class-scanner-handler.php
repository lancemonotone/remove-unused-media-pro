<?php

/**
 * AJAX Handler Class
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Scanner
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Scanner;

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Admin\Scanner;
use RemoveUnusedMediaPro\Admin\Includes\Scanner\Results;
use Exception;
use WP_Error;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Handles AJAX requests related to the scanner.
 */
class ScannerHandler {

    /**
     * Scanner instance.
     * @var Scanner
     */
    private $scanner;

    /**
     * Results instance.
     * @var Results
     */
    private $scan_results;

    /**
     * Constructor.
     *
     * @param Scanner $scanner Scanner instance
     * @param Results $scan_results Results instance
     */
    public function __construct(Scanner $scanner, Results $scan_results) {
        $this->scanner = $scanner;
        $this->scan_results = $scan_results;

        // Hook all AJAX actions if we're in admin
        if (is_admin()) {
            $this->register_ajax_hooks();
        }
    }

    /**
     * Register all AJAX hooks for the scanner.
     */
    private function register_ajax_hooks(): void {
        add_action('wp_ajax_rump_initiate_scan', [$this, 'handle_initiate_scan']);
        add_action('wp_ajax_rump_process_next_batch', [$this, 'handle_process_next_batch']);
        add_action('wp_ajax_rump_get_current_progress', [$this, 'handle_get_current_progress']);
        add_action('wp_ajax_rump_stop_scan', [$this, 'handle_stop_scan']);
        add_action('wp_ajax_rump_get_final_results', [$this, 'handle_get_final_results']);
        add_action('wp_ajax_rump_get_fresh_stats', [$this, 'handle_get_fresh_stats']);
    }

    /**
     * Shared AJAX validation (nonce, permissions).
     *
     * @param string $nonce_action The expected nonce action name.
     * @return bool|WP_Error True if validation passes, WP_Error otherwise.
     */
    private function validate_ajax_request(string $nonce_action = 'rump_nonce'): bool|WP_Error {
        // Permission Check
        if (!Util::current_user_can_manage()) {
            return new WP_Error('permission_denied', __('You do not have sufficient permissions.', 'remove-unused-media-pro'));
        }

        // Nonce Check
        $nonce = $_POST['nonce'] ?? '';
        $is_nonce_valid = wp_verify_nonce(sanitize_text_field($nonce), $nonce_action);

        if (empty($nonce) || !$is_nonce_valid) {
            return new WP_Error('nonce_invalid', __('Security check failed.', 'remove-unused-media-pro'));
        }

        return true;
    }

    /**
     * Handle AJAX request to initiate a new scan.
     */
    public function handle_initiate_scan(): void {
        $validation = $this->validate_ajax_request('rump_scan_control');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        try {
            $result = $this->scanner->initiate_scan();

            if (is_wp_error($result)) {
                wp_send_json_error([
                    'message' => $result->get_error_message(),
                    'code' => $result->get_error_code()
                ]);
                return;
            }

            // Check if Scanner::initiate_scan() returned an array indicating an error state
            if (is_array($result) && isset($result['status']) && $result['status'] === 'error') {
                wp_send_json_error([
                    'message' => $result['message'] ?? __('Scan initialization failed.', 'remove-unused-media-pro'),
                    'code' => $result['error_code'] ?? 'init_failed_critical'
                ]);
                return;
            }

            // Success
            wp_send_json_success($result); // $result contains {total: X, message: Y}
        } catch (Exception $e) {
            wp_send_json_error(['message' => __('An unexpected error occurred while starting the scan.', 'remove-unused-media-pro'), 'code' => 'init_exception']);
        }
    }

    /**
     * Handle AJAX request to process the next batch of the scan.
     */
    public function handle_process_next_batch(): void {
        $validation = $this->validate_ajax_request('rump_scan_control');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        try {
            $result = $this->scanner->process_next_batch();

            if (is_wp_error($result)) {
                $error_code = $result->get_error_code();
                $error_message = $result->get_error_message();
                $error_data = $result->get_error_data();

                // Special handling for specific error codes
                if (in_array($error_code, ['scan_complete', 'scan_stopped', 'scan_error', 'scan_stopped_mid_batch', 'no_scan_state', 'scan_not_active'])) {
                    // These indicate the scan is no longer in a processable state.
                    // Send a success response but with the status indicating the end state.
                    $response_data = [
                        'status' => $error_data['status'] ?? str_replace('scan_', '', $error_code), // Extract status
                        'message' => $error_message,
                        'code' => $error_code,
                    ];
                    // If it was a completion error, include the final results summary
                    if ($error_code === 'scan_complete' && isset($error_data['results'])) {
                        $response_data = array_merge($response_data, $error_data['results']);
                        // Calculate percentage for completion
                        $response_data['percentage'] = 100;
                        $response_data['progress'] = 100; // Alias for consistency
                    }

                    wp_send_json_success($response_data); // Send success as the AJAX call itself worked, but the scan state changed
                } elseif ($error_code === 'empty_batch_premature' || $error_code === 'batch_fetch_error') {
                    // Errors that might be recoverable, send error but allow retry
                    wp_send_json_error([
                        'message' => $error_message,
                        'code' => $error_code,
                        'can_resume' => true // Hint to frontend
                    ]);
                } else {
                    // Other unexpected errors
                    wp_send_json_error([
                        'message' => $error_message,
                        'code' => $error_code
                    ]);
                }
                return;
            }

            // Success (batch processed, still in progress)
            if (is_array($result) && isset($result['status']) && $result['status'] === 'in_progress') {
                // Calculate percentage
                $percentage = ($result['total'] > 0) ? round(($result['processed'] / $result['total']) * 100) : 0;
                $response_data = array_merge($result, [
                    'percentage' => $percentage,
                    'progress' => $percentage, // Alias
                    'message' => sprintf(
                        __('Scan progressing: %d%% (%d/%d)', 'remove-unused-media-pro'),
                        $percentage,
                        $result['processed'],
                        $result['total']
                    )
                ]);
                wp_send_json_success($response_data);
            } elseif (is_array($result) && isset($result['status']) && $result['status'] === 'indexing_verifiers') {
                // Handle new indexing_verifiers state
                // No percentage calculation needed here, counts are absolute
                // Message is already in $result from Scanner::process_next_batch()
                wp_send_json_success($result);
            } else {
                // Should not happen if process_next_batch returns correctly
                wp_send_json_error([
                    'message' => __('Invalid scan results returned.', 'remove-unused-media-pro'),
                    'code' => 'invalid_batch_response'
                ]);
                return;
            }
        } catch (Exception $e) {
            wp_send_json_error(['message' => __('An unexpected error occurred while processing the scan.', 'remove-unused-media-pro'), 'code' => 'batch_exception']);
        }
    }

    /**
     * Handle AJAX request to get the current scan progress/state.
     * This reads the state but does NOT trigger processing.
     */
    public function handle_get_current_progress(): void {
        // Validate the request but don't log for this frequent operation
        $validation = $this->validate_ajax_request('rump_scan_control');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        try {
            $progress_data = $this->scanner->get_current_progress();

            // Ensure essential fields exist, especially for 'idle' state
            $defaults = [
                'status' => 'idle',
                'processed' => 0,
                'total' => 0,
                'unused_count' => 0,
                'percentage' => 0,
                'human_duration' => 'N/A',
                'timestamp' => 0,
                'error_count' => 0,
                'error_message' => null,
            ];
            $progress_data = array_merge($defaults, $progress_data);

            wp_send_json_success($progress_data);
        } catch (Exception $e) {
            // Log exception but not regular status checks
            wp_send_json_error(['message' => __('An unexpected error occurred while getting scan progress.', 'remove-unused-media-pro'), 'code' => 'progress_exception']);
        }
    }

    /**
     * Handle AJAX request to stop the current scan.
     */
    public function handle_stop_scan(): void {
        $validation = $this->validate_ajax_request('rump_scan_control');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        try {
            $stopped = $this->scanner->stop_scan();

            if ($stopped) {
                // Optionally get the final stopped state to return
                $final_state = $this->scanner->get_current_progress();
                wp_send_json_success([
                    'message' => __('Scan stopped successfully.', 'remove-unused-media-pro'),
                    'status' => 'stopped',
                    'final_state' => $final_state // Send the stopped state back
                ]);
            } else {
                // Check current state to provide a better message
                $current_state = $this->scanner->get_current_progress();
                $message = __('Could not stop scan. It might have already finished or stopped.', 'remove-unused-media-pro');
                if (isset($current_state['status']) && $current_state['status'] !== 'in_progress') {
                    $message = sprintf(__('Scan could not be stopped (Current status: %s).', 'remove-unused-media-pro'), $current_state['status']);
                }
                wp_send_json_error([
                    'message' => $message,
                    'code' => 'stop_failed',
                    'current_status' => $current_state['status'] ?? 'unknown'
                ]);
            }
        } catch (Exception $e) {
            wp_send_json_error(['message' => __('An unexpected error occurred while stopping the scan.', 'remove-unused-media-pro'), 'code' => 'stop_exception']);
        }
    }

    /**
     * Handle AJAX request to get the final results of the last completed scan.
     * Reads from the JSON file via Results.
     */
    public function handle_get_final_results(): void {
        $validation = $this->validate_ajax_request('rump_scan_control');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        try {
            $results_summary = $this->scan_results->get_final_results_summary();

            if (!$results_summary) {
                wp_send_json_error(['message' => __('No completed scan results found. Please run a scan first.', 'remove-unused-media-pro'), 'code' => 'no_results']);
                return;
            }

            wp_send_json_success($results_summary);
        } catch (Exception $e) {
            wp_send_json_error(['message' => __('An error occurred while retrieving scan results.', 'remove-unused-media-pro'), 'code' => 'results_exception']);
        }
    }

    /**
     * Handle AJAX request to get fresh media usage statistics.
     *
     * Reads stats from the cached transient (populated on scan completion).
     */
    public function handle_get_fresh_stats(): void {
        // Use the same nonce action as other scan-related actions for simplicity
        $validation = $this->validate_ajax_request('rump_scan_control');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        try {
            // Read from transient, do not force recalculation
            $stats = get_transient('rump_media_usage_stats');

            if ($stats === false) {
                // Transient doesn't exist or expired. This is a valid state on fresh install.
                // Send a success response, but indicate stats are not available.
                wp_send_json_success([
                    'stats_available' => false,
                    'message' => __('No completed scan data available to display statistics. Please run a scan.', 'remove-unused-media-pro'),
                    // Provide default/empty stats structure that JS expects
                    'total' => 0, // Assuming JS expects 'total' for total images
                    'unused' => 0, // Assuming JS expects 'unused' for unused count
                    'unused_size' => 0, // Assuming JS expects 'unused_size' for potential savings
                    // Add any other fields the JS might try to access from the stats object to prevent undefined errors
                ]);
                return;
            }

            // Add stats_available flag for consistency if stats ARE available
            if (is_array($stats)) {
                $stats['stats_available'] = true;
            }

            wp_send_json_success($stats); // Send the cached data
        } catch (Exception $e) {
            wp_send_json_error(['message' => __('An unexpected error occurred while fetching statistics.', 'remove-unused-media-pro'), 'code' => 'stats_exception']);
        }
    }
}
