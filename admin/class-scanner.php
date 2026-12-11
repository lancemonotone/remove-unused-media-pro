<?php

/**
 * Scanner class for the plugin.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro\Admin;

use RemoveUnusedMediaPro\Data;
use RemoveUnusedMediaPro\Util;
use Exception;
use RemoveUnusedMediaPro\Admin\Includes\Scanner\ScanInitializer;
use RemoveUnusedMediaPro\Admin\Includes\Scanner\Results;
use RemoveUnusedMediaPro\Admin\Includes\Scanner\ScannerHandler;
use RemoveUnusedMediaPro\Admin\Includes\Scanner\VerifierManager;
use RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier;
use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Verifier_Registry;
use WP_Error;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Scanner class to handle scanning for unused media.
 */
class Scanner {

    /**
     * Singleton instance of the class
     *
     * @var Scanner
     */
    private static ?Scanner $instance = null;

    /**
     * Scan Initializer instance.
     * @var ScanInitializer
     */
    private ScanInitializer $scan_initializer;

    /**
     * Verifier Manager instance.
     * @var VerifierManager
     */
    private VerifierManager $verifier_manager;

    /**
     * Scan Results manager instance.
     * @var Results
     */
    private Results $scan_results;

    /**
     * AJAX Handler instance.
     * @var ScannerHandler
     */
    private ScannerHandler $ajax_handler;

    // private $scan_options = []; // Example: Declare if used like $this->scan_options

    /**
     * Gets the singleton instance of this class
     *
     * @return Scanner The singleton instance.
     */
    public static function get_instance(): Scanner {
        if (self::$instance === null) {
            // $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
            // $caller = isset($backtrace[1]['file']) ? $backtrace[1]['file'] . ':' . $backtrace[1]['line'] : 'unknown';
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the class and set its properties.
     */
    private function __construct() {
        // Instantiate necessary helper classes
        $this->verifier_manager = VerifierManager::get_instance();
        $this->scan_initializer = new ScanInitializer($this->verifier_manager);
        $this->scan_results = new Results();

        // Create AJAX handler and pass this instance to it
        $this->ajax_handler = new ScannerHandler($this, $this->scan_results);
    }

    /**
     * Initiate the scan process.
     * Sets up the initial scan state.
     * Called by AjaxHandler after verification.
     *
     * @return array|WP_Error Array with total count on success, WP_Error on failure.
     */
    public function initiate_scan(array $settings = []): array {
        global $wpdb;

        Logger::info('Scan initiated with settings: ' . wp_json_encode($settings));

        // Prepare scan arguments for hooks
        $scan_args = [
            'settings' => $settings,
            'total_attachments' => null, // Will be populated after count
            'is_quick_scan' => !empty(Util::get_settings()['quick_scan_mode']),
            'start_time' => time()
        ];

        /**
         * Fires before scan execution starts.
         *
         * Allows third-party developers to execute custom logic before a scan begins.
         *
         * @since 1.0.0
         *
         * @param array $scan_args The scan configuration arguments.
         */
        do_action('rump_before_scan_execution', $scan_args);

        // Initialize scan: clear previous data, set up verifiers
        $init_success = $this->scan_initializer->initialize_scan();

        if (!$init_success) {
            $error_message = 'Critical error during scan initialization: Failed to ensure all verifier database tables are ready. Check plugin logs for details.';
            Logger::critical($error_message); // Use critical for this type of error
            $error_state = [
                'status' => 'error',
                'message' => __($error_message, 'remove-unused-media-pro'),
                'error_code' => 'verifier_table_init_failed',
                'timestamp' => time(),
            ];
            update_option(Results::SCAN_STATE_OPTION_KEY, $error_state);
            return $error_state; // Return the error state directly
        }

        // Execute premium pre-scan phase (Phase 0)
        $this->execute_pre_scan_phase();

        // Schedule verifiers to populate their indexes and initialize rump_index_status
        // This method is expected to exist in Verifier_Manager as per the plan.
        // It will set up WP-Cron jobs and mark verifiers as not populated.
        $this->verifier_manager->initialize_and_populate_verifiers();

        delete_option('rump_scan_error');
        delete_transient('rump_scan_stop_request');

        // Fetch all plugin settings to get UI settings like quick_scan_mode
        $all_plugin_settings = Util::get_settings();
        $is_quick_scan_mode = !empty($all_plugin_settings['quick_scan_mode']);

        // Use wpdb::prepare() for the post_type parameter only (table names cannot be parameterized)
        $total_attachments = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_mime_type LIKE %s", 'attachment', 'image/%'));
        if ($total_attachments === null) {
            Logger::error('Error: Could not retrieve total attachment count.');
            update_option('rump_scan_error', 'Could not retrieve total attachment count.');
            return ['error' => 'Could not retrieve total attachment count.'];
        }

        $scan_state = array(
            'status'            => 'indexing_verifiers',
            'total'             => $total_attachments,
            'processed'         => 0,
            'last_offset'       => 0,
            'last_processed_id' => 0,
            'batch_size'        => Util::get_batch_size($is_quick_scan_mode),
            'settings'          => $settings, // User-provided overrides for this specific scan
            'is_quick_scan'     => $is_quick_scan_mode, // From general plugin settings
            'start_time'        => time(),
            'last_updated'      => time(),
            'error_count'       => 0,
            'errors'            => [],
            'duration'          => 0,
            'completed_at'      => null,
        );

        update_option(Results::SCAN_STATE_OPTION_KEY, $scan_state);

        // Clear any previous results and initialize results handling
        // $this->scan_results needs to be an instance of the Results class.
        if ($this->scan_results) {
            $this->scan_results->reset_results();
        } else {
            Logger::warning('Scan Results object not initialized in Scanner.');
        }

        Logger::info('Scan state initialized: ' . wp_json_encode($scan_state));
        return $scan_state;
    }

    /**
     * Process the next batch of attachments in the scan.
     * Called by AjaxHandler to advance the scan. Checks status before running.
     *
     * @return array|WP_Error Scan progress details ('in_progress') or WP_Error on failure, completion ('scan_complete'), or stop ('scan_not_active', 'scan_stopped_mid_batch').
     */
    public function process_next_batch(): array|WP_Error {
        $scan_key = Results::SCAN_STATE_OPTION_KEY; // Use the constant
        $scan_state = get_option($scan_key, null);

        // --- State Check ---
        if (!$scan_state || !isset($scan_state['status'])) {
            return new WP_Error('no_scan_state', __('Scan state not found. Cannot process batch.', 'remove-unused-media-pro'));
        }

        // --- Handle 'indexing_verifiers' state ---
        if ($scan_state['status'] === 'indexing_verifiers') {
            $index_population_status = $this->are_all_verifier_indexes_populated();

            // Check for critical verifier errors first
            if (!empty($index_population_status['has_critical_verifier_error'])) {
                $error_message_detail = $index_population_status['first_verifier_error_message'] ?? __('An unspecified verifier failed during indexing.', 'remove-unused-media-pro');
                $full_error_message = __('Critical error during verifier indexing: ', 'remove-unused-media-pro') . $error_message_detail . __(' Please check plugin logs. Scan cannot continue.', 'remove-unused-media-pro');

                Logger::critical($full_error_message); // Log the critical error

                $scan_state['status'] = 'error';
                $scan_state['error_message'] = $full_error_message; // Set the main error message
                $scan_state['completed_at'] = time();
                $scan_state['last_updated'] = time();
                if (isset($scan_state['start_time'])) {
                    $scan_state['duration'] = $scan_state['completed_at'] - $scan_state['start_time'];
                }
                update_option($scan_key, $scan_state, false); // Persist the error state

                // Return the updated progress, which will reflect the error state
                return $this->get_current_progress();
            }

            if ($index_population_status['all_done']) {
                Logger::info('All verifier indexes are populated. Transitioning to in_progress state.');
                $scan_state['status'] = 'in_progress';
                $scan_state['last_updated'] = time();
                // Potentially add a note about when indexing finished
                $scan_state['verifier_indexing_completed_at'] = time();
                update_option($scan_key, $scan_state, false);
                // Fall through to 'in_progress' logic below to process the first batch of attachments
            } else {
                Logger::info('Verifier indexing in progress: ' . $index_population_status['indexed_count'] . '/' . $index_population_status['total_count']);
                // Return progress to the client
                $message = sprintf(
                    __('Phase 1 of 2: Indexing data sources... (%d/%d completed)', 'remove-unused-media-pro'),
                    $index_population_status['indexed_count'],
                    $index_population_status['total_count']
                );
                if (!empty($index_population_status['currently_processing_verifier'])) {
                    $message = sprintf(
                        __('Phase 1 of 2: Indexing %s... (%d/%d overall)', 'remove-unused-media-pro'),
                        "'" . esc_html($index_population_status['currently_processing_verifier']) . "'",
                        $index_population_status['indexed_count'],
                        $index_population_status['total_count']
                    );
                }

                return [
                    'status' => 'indexing_verifiers',
                    'indexed_verifiers_count' => $index_population_status['indexed_count'],
                    'total_verifiers_count' => $index_population_status['total_count'],
                    'pending_verifiers' => $index_population_status['pending_verifiers'],
                    'currently_processing_verifier' => $index_population_status['currently_processing_verifier'],
                    'message' => $message
                ];
            }
        }
        // --- End Handle 'indexing_verifiers' state ---


        // --- Existing 'in_progress' State Check (and now also fallthrough from 'indexing_verifiers') ---
        if ($scan_state['status'] !== 'in_progress') {
            // Return specific error code based on status if needed, e.g., 'scan_complete', 'scan_stopped'
            $error_code = 'scan_not_active';
            if (in_array($scan_state['status'], ['complete', 'stopped', 'error'])) {
                $error_code = 'scan_' . $scan_state['status'];
            }
            // If it was 'indexing_verifiers' but didn't transition, something is wrong, but the above block should have returned.
            // This primarily catches states like 'complete', 'stopped', 'error'.
            return new WP_Error($error_code, sprintf(__('Scan is not active (Status: %s).', 'remove-unused-media-pro'), $scan_state['status']), ['status' => $scan_state['status']]);
        }
        // --- End State Check ---

        // --- Quick Scan: Check if one batch is already complete ---
        if (!empty($scan_state['is_quick_scan']) && isset($scan_state['last_offset']) && $scan_state['last_offset'] > 0) {
            // If it's a quick scan and we've already processed one batch (last_offset is set from the first batch completion)
            // then finalize immediately.

            // Ensure verifier indexing is complete before allowing quick scan to complete
            // This check is important if a scan was resumed in quick_scan mode while still indexing.
            if (isset($scan_state['verifier_indexing_completed_at']) || $this->are_all_verifier_indexes_populated()['all_done']) {
                $scan_state['status'] = 'complete';
                $scan_state['completed_at'] = time();
                if (isset($scan_state['start_time'])) { // Ensure start_time exists before calculating duration
                    $scan_state['duration'] = $scan_state['completed_at'] - $scan_state['start_time'];
                } else {
                    $scan_state['duration'] = 0; // Or handle as an error/default if start_time is unexpectedly missing
                }
                // last_offset remains as it was after the first batch.

                $final_results_data = $this->scan_results->finalize_and_save_results($scan_state);
                update_option($scan_key, $scan_state, false);
                Logger::info('Quick scan completed. Final scan state: ' . wp_json_encode($scan_state));
                return new WP_Error(
                    'scan_complete',
                    __('Quick scan finished after one batch.', 'remove-unused-media-pro'),
                    ['status' => 'complete', 'results' => $final_results_data]
                );
            } else {
                // Still indexing, quick scan cannot complete yet.
                // This scenario should ideally be handled by the 'indexing_verifiers' block earlier,
                // but this is a safeguard.
                Logger::info('Quick scan deferred: Verifier indexing not yet complete.');
                $index_population_status = $this->are_all_verifier_indexes_populated();
                $message = __('Quick scan pending: Indexing verifier data sources...', 'remove-unused-media-pro');
                if (!empty($index_population_status['currently_processing_verifier'])) {
                    $message = sprintf(
                        __('Quick scan pending: Indexing %s... (%d/%d overall)', 'remove-unused-media-pro'),
                        "'" . esc_html($index_population_status['currently_processing_verifier']) . "'",
                        $index_population_status['indexed_count'],
                        $index_population_status['total_count']
                    );
                }
                return [
                    'status' => 'indexing_verifiers', // Report indexing status
                    'indexed_verifiers_count' => $index_population_status['indexed_count'],
                    'total_verifiers_count' => $index_population_status['total_count'],
                    'pending_verifiers' => $index_population_status['pending_verifiers'],
                    'currently_processing_verifier' => $index_population_status['currently_processing_verifier'],
                    'message' => $message
                ];
            }
        }
        // --- End Quick Scan Check ---

        // Temporarily suppress deprecation warnings & set time limit
        // $original_error_level = error_reporting();
        // error_reporting($original_error_level & ~E_DEPRECATED & ~E_USER_DEPRECATED);
        // $original_time_limit = ini_get('max_execution_time');
        // set_time_limit(120); // 2 minutes

        try {
            $batch_size = isset($scan_state['batch_size']) && $scan_state['batch_size'] > 0
                ? $scan_state['batch_size']
                : Util::get_batch_size();
            $offset = $scan_state['last_offset'];

            // --- Get Batch ---
            try {
                $batch = Data::get_attachments_batch($batch_size, $offset);
            } catch (Exception $e) {
                $scan_state['error_count'] = ($scan_state['error_count'] ?? 0) + 1;
                $scan_state['errors'][] = ['type' => 'batch_fetch', 'message' => $e->getMessage(), 'timestamp' => time()];
                $scan_state['last_updated'] = time();
                update_option($scan_key, $scan_state, false);
                return new WP_Error('batch_fetch_error', __('Error fetching attachments batch: ', 'remove-unused-media-pro') . $e->getMessage());
            }

            // --- Check Completion Condition ---
            if (empty($batch)) {
                // Double check processed count against total, in case batch fetch failed near the end
                if ((int)$scan_state['processed'] >= (int)$scan_state['total']) {
                    $scan_state['status'] = 'complete';
                    $scan_state['completed_at'] = time();
                    $scan_state['duration'] = $scan_state['completed_at'] - $scan_state['start_time'];
                    $scan_state['last_offset'] = $offset; // Record the final offset

                    // Trigger final result save via Results
                    $final_results_data = $this->scan_results->finalize_and_save_results($scan_state);

                    // Update state with completion details
                    update_option($scan_key, $scan_state, false);
                    Logger::info('Scan completed normally. Final scan state: ' . wp_json_encode($scan_state));

                    return new WP_Error('scan_complete', __('Scan finished.', 'remove-unused-media-pro'), ['status' => 'complete', 'results' => $final_results_data]);
                } else {
                    // We got an empty batch but haven't processed everything - potential issue or transient error
                    $scan_state['error_count'] = ($scan_state['error_count'] ?? 0) + 1;
                    $scan_state['errors'][] = ['type' => 'empty_batch_premature', 'offset' => $offset, 'processed' => $scan_state['processed'], 'total' => $scan_state['total'], 'timestamp' => time()];
                    $scan_state['last_updated'] = time();
                    update_option($scan_key, $scan_state, false);
                    // Return error but allow frontend to potentially retry
                    return new WP_Error('empty_batch_premature', __('Received empty batch unexpectedly. Please try again or check logs.', 'remove-unused-media-pro'), ['can_resume' => true]);
                }
            }

            // --- Process Batch Items ---
            $batch_processed_count = 0;
            $batch_error_count = 0;
            foreach ($batch as $attachment) {
                // Re-check state at the start of each item processing - allows for faster stop detection
                // Avoid hammering get_option on every item? Check maybe every N items or based on time elapsed?
                // For simplicity now, check every item. Optimize later if needed.
                $current_state_check = get_option($scan_key, null);
                if (!$current_state_check || $current_state_check['status'] !== 'in_progress') {
                    // Update state with last known progress before stopping
                    // Use the main $scan_state variable which holds accumulated changes for this batch run
                    $scan_state['last_offset'] = $offset + $batch_processed_count; // Record offset *before* the item that triggered the stop check
                    $scan_state['last_updated'] = time();
                    // Ensure the status reflects the one read that caused the stop
                    $scan_state['status'] = $current_state_check['status'] ?? 'stopped';
                    update_option($scan_key, $scan_state, false);
                    return new WP_Error('scan_stopped_mid_batch', __('Scan stopped.', 'remove-unused-media-pro'), ['status' => $scan_state['status']]);
                }

                if (!isset($attachment->ID) || !is_numeric($attachment->ID)) {
                    $scan_state['error_count'] = ($scan_state['error_count'] ?? 0) + 1;
                    $batch_error_count++;
                    $scan_state['errors'][] = ['type' => 'invalid_attachment', 'data' => $attachment, 'timestamp' => time()];
                    continue; // Skip this item
                }

                $current_item_id = (int)$attachment->ID;
                $scan_state['last_processed_id'] = $current_item_id; // Track for potential resume point

                try {
                    $is_used = Data::is_attachment_used($current_item_id, $scan_state['settings']);

                    if (!$is_used) {
                        $attachment_details = Data::get_attachment_details($current_item_id);
                        if ($attachment_details && is_array($attachment_details) && !empty($attachment_details)) {
                            $this->scan_results->add_unused_item($attachment_details); // Add via Results

                            // Check if we've reached the quick scan limit
                            if (!empty($scan_state['is_quick_scan'])) {
                                $quick_scan_limit = Util::get_quick_scan_item_limit();
                                $current_unused_count = $this->get_current_unused_count();

                                if ($current_unused_count >= $quick_scan_limit) {
                                    // We've found enough unused items for the quick scan, complete it
                                    Logger::info(sprintf('Quick scan limit reached: found %d unused items (limit: %d). Completing scan early.', $current_unused_count, $quick_scan_limit));

                                    // Update state with current progress
                                    $scan_state['processed'] = ($scan_state['processed'] ?? 0) + 1;
                                    $scan_state['last_offset'] = $offset + $batch_processed_count + 1;
                                    $scan_state['status'] = 'complete';
                                    $scan_state['completed_at'] = time();
                                    if (isset($scan_state['start_time'])) {
                                        $scan_state['duration'] = $scan_state['completed_at'] - $scan_state['start_time'];
                                    } else {
                                        $scan_state['duration'] = 0;
                                    }

                                    // Finalize results
                                    $final_results_data = $this->scan_results->finalize_and_save_results($scan_state);
                                    update_option($scan_key, $scan_state, false);

                                    return new WP_Error(
                                        'scan_complete',
                                        sprintf(__('Quick scan completed: found %d unused items.', 'remove-unused-media-pro'), $current_unused_count),
                                        ['status' => 'complete', 'results' => $final_results_data]
                                    );
                                }
                            }
                        }
                    }

                    // Increment counts *after* successful processing (or handled error) for this item
                    $scan_state['processed'] = ($scan_state['processed'] ?? 0) + 1;
                    $batch_processed_count++;
                } catch (Exception $e) {
                    $scan_state['error_count'] = ($scan_state['error_count'] ?? 0) + 1;
                    $batch_error_count++;
                    $scan_state['errors'][] = ['type' => 'attachment_error', 'id' => $current_item_id, 'message' => $e->getMessage(), 'timestamp' => time()];
                    // Decide whether to increment 'processed' on error.
                    // Incrementing ensures progress even if an item repeatedly fails, preventing infinite loops.
                    // Not incrementing means it might be retried next time if the offset logic allows.
                    // Let's increment to guarantee progress.
                    $scan_state['processed'] = ($scan_state['processed'] ?? 0) + 1;
                    $batch_processed_count++;
                }
            } // End foreach batch item

            // --- Update State After Batch ---
            $scan_state['last_offset'] = $offset + count($batch); // Update offset for the next run based on the size of the batch fetched
            $scan_state['last_updated'] = time();
            update_option($scan_key, $scan_state, false); // Save accumulated state changes for this batch

            // --- Return Progress ---
            // Ensure we don't report processed > total if errors caused over-incrementing or counts mismatch
            $processed_count = min((int)$scan_state['processed'], (int)$scan_state['total']);

            return [
                'status'       => 'in_progress',
                'processed'    => $processed_count,
                'total'        => (int)$scan_state['total'],
                'offset'       => (int)$scan_state['last_offset'],
                'error_count'  => (int)($scan_state['error_count'] ?? 0),
                'last_updated' => (int)$scan_state['last_updated'],
            ];
        } catch (Exception $e) {
            // Catch unexpected errors during the batch logic itself
            // Attempt to update state to 'error'
            $current_state = get_option($scan_key, []); // Re-fetch state in case it changed
            $current_state['status'] = 'error';
            $current_state['error_message'] = $e->getMessage();
            $current_state['last_updated'] = time();
            $current_state['errors'][] = ['type' => 'batch_exception', 'message' => $e->getMessage(), 'timestamp' => time()];
            update_option($scan_key, $current_state, false);
            // --- ADDED: Clear stats transient on error --- >
            delete_transient('rump_media_usage_stats');
            // --- END: Added logic --- <
            return new WP_Error('batch_exception', $e->getMessage());
        } finally {
            // Restore original PHP settings
            // set_time_limit($original_time_limit);
            // error_reporting($original_error_level);
        }
    }

    /**
     * Get current scan progress information directly from the state option.
     * Does not trigger processing. Designed to be called frequently for status checks.
     * Called by AjaxHandler.
     *
     * @return array Scan state details. If no scan state found, checks for saved results.
     *               Returns a minimal 'idle' status if nothing is found.
     */
    public function get_current_progress(): array {
        $scan_state = get_option(Results::SCAN_STATE_OPTION_KEY, null);

        if (!$scan_state) {
            return [
                'status' => 'idle',
                'message' => __('No scan is currently active or has been run yet.', 'remove-unused-media-pro'),
                'processed' => 0,
                'total' => 0,
                'unused_count' => 0,
                'percentage' => 0,
                'human_duration' => 'N/A',
                'timestamp' => time(), // Current time for idle state
                'error_count' => 0,
                'error_message' => null,
                // Add verifier indexing specific fields for idle state for consistency in UI
                'indexed_verifiers_count' => 0,
                'total_verifiers_count' => count(Verifier_Registry::get_all_verifier_slugs()), // Show total even if idle
                'pending_verifiers' => Verifier_Registry::get_all_verifier_slugs(),      // Show all as pending if idle
                'currently_processing_verifier' => null,
            ];
        }

        $status = $scan_state['status'] ?? 'unknown';
        $processed = (int)($scan_state['processed'] ?? 0);
        $total = (int)($scan_state['total'] ?? 0);
        $error_count = (int)($scan_state['error_count'] ?? 0);
        $error_message = $scan_state['error_message'] ?? null;
        $percentage = (($total > 0) ? round((min($processed, $total) / $total) * 100) : 0);

        $progress_data = [
            'status' => $status,
            'processed' => $processed,
            'total' => $total,
            'error_count' => $error_count,
            'error_message' => $error_message,
            'percentage' => $percentage,
            'human_duration' => Util::format_time_duration($scan_state['duration'] ?? 0),
            'timestamp' => time(),
            'indexed_verifiers_count' => 0,
            'total_verifiers_count' => 0,
            'pending_verifiers' => [],
            'currently_processing_verifier' => null,
            'message' => '',
        ];

        // Always fetch verifier population status if a scan state exists,
        // as this information is relevant for 'complete', 'stopped', 'error' states as well,
        // not just when 'indexing_verifiers' is active.
        $index_population_status = $this->are_all_verifier_indexes_populated();
        $progress_data['indexed_verifiers_count'] = $index_population_status['indexed_count'];
        $progress_data['total_verifiers_count'] = $index_population_status['total_count'];
        $progress_data['pending_verifiers'] = $index_population_status['pending_verifiers'];
        $progress_data['currently_processing_verifier'] = $index_population_status['currently_processing_verifier'];

        // If indexing, add specific progress details and message
        if ($status === 'indexing_verifiers') {
            // $index_population_status has already been fetched above
            $base_message = __('Phase 1 of 2: Indexing data sources... (%d/%d completed)', 'remove-unused-media-pro');
            $progress_data['message'] = sprintf(
                $base_message,
                $index_population_status['indexed_count'],
                $index_population_status['total_count']
            );
            if (!empty($index_population_status['currently_processing_verifier'])) {
                $active_verifier_message = __('Phase 1 of 2: Indexing %s... (%d/%d overall)', 'remove-unused-media-pro');
                $progress_data['message'] = sprintf(
                    $active_verifier_message,
                    "'" . esc_html($index_population_status['currently_processing_verifier']) . "'",
                    $index_population_status['indexed_count'],
                    $index_population_status['total_count']
                );
            }
        } elseif ($status === 'in_progress') {
            $progress_data['message'] = sprintf(
                __('Phase 2 of 2: Scanning attachments... %d%% (%d/%d)', 'remove-unused-media-pro'),
                $percentage,
                $processed,
                $total
            );
        } elseif ($status === 'complete') {
            $progress_data['message'] = __('Scan complete.', 'remove-unused-media-pro');
            // Ensure verifier counts are accurate for completed state as well
            // $index_population_status = $this->are_all_verifier_indexes_populated(); // Already fetched above
            // $progress_data['indexed_verifiers_count'] = $index_population_status['indexed_count'];
            // $progress_data['total_verifiers_count'] = $index_population_status['total_count'];
        } // Other statuses like 'stopped', 'error' will use their default message from scan_state or be overridden by JS
        // The verifier counts are now populated regardless of these specific statuses.

        return $progress_data;
    }

    /**
     * Stop the currently running scan.
     * Sets the status in the scan state option to 'stopped' and clears all scheduled verifier cron jobs.
     * Called by AjaxHandler.
     *
     * @return bool True on success, false otherwise.
     */
    public function stop_scan(): bool {
        Logger::info('Scan stop request received.');
        set_transient('rump_scan_stop_request', 'true', MINUTE_IN_SECONDS); // Set for 1 minute

        // Clear all scheduled verifier indexing cron jobs
        $this->clear_verifier_cron_jobs();

        // Update the main scan state to 'stopping' or similar
        $scan_state = get_option(Results::SCAN_STATE_OPTION_KEY);
        if (is_array($scan_state) && isset($scan_state['status']) && in_array($scan_state['status'], ['in_progress', 'indexing_verifiers'])) {
            $scan_state['status'] = 'stopped';
            $scan_state['last_updated'] = time();
            update_option(Results::SCAN_STATE_OPTION_KEY, $scan_state, false);
        }

        // Update verifier index status to reflect that processing should stop
        $index_status = get_option('rump_index_status', []);
        if (is_array($index_status)) {
            foreach ($index_status as $slug => &$status) {
                if (isset($status['is_processing']) && $status['is_processing'] === true) {
                    $status['is_processing'] = false;
                    $status['last_progress'] = 'Stopped by user request';
                    $status['status_updated_at'] = time();
                }
            }
            update_option('rump_index_status', $index_status);
        }

        Logger::info('Scan stopped: Updated scan state and cleared verifier cron jobs.');
        return true;
    }

    /**
     * Clear all scheduled WP-Cron jobs for verifier indexing.
     * This ensures that background verifier processing stops when a scan is cancelled.
     */
    private function clear_verifier_cron_jobs(): void {
        $verifier_slugs = \RemoveUnusedMediaPro\Verifier_Registry::get_all_verifier_slugs();

        foreach ($verifier_slugs as $slug) {
            // Clear any scheduled jobs for this specific verifier
            wp_clear_scheduled_hook('rump_populate_single_verifier_index', [$slug]);
            Logger::debug(sprintf('[Scanner] Cleared scheduled cron jobs for verifier: %s', $slug));
        }

        // Also clear any legacy hooks that might still be scheduled
        wp_clear_scheduled_hook('rump_populate_index_table');
        wp_clear_scheduled_hook('rump_populate_index_tables');

        Logger::info('[Scanner] All verifier cron jobs cleared.');
    }

    /**
     * Checks if all verifier indexes are populated.
     *
     * Reads the 'rump_index_status' option and compares it against
     * the list of all registered verifier slugs.
     *
     * @return array An array with keys: 'all_done' (bool), 'indexed_count' (int), 'total_count' (int), 'pending_verifiers' (array), 'currently_processing_verifier' (string or null).
     */
    public function are_all_verifier_indexes_populated(): array {
        // Attempt to clear WP object cache for the option first
        wp_cache_delete('rump_index_status', 'options');

        $index_status_from_db_raw = null;
        $index_status_from_db_unserialized = null;
        $used_db_direct_value = false;

        if (isset($GLOBALS['wpdb'])) {
            $index_status_from_db_raw = $GLOBALS['wpdb']->get_var(
                $GLOBALS['wpdb']->prepare(
                    "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s",
                    'rump_index_status'
                )
            );

            if (is_string($index_status_from_db_raw)) {
                $unserialized_check = maybe_unserialize($index_status_from_db_raw);
                if (is_array($unserialized_check)) {
                    $index_status_from_db_unserialized = $unserialized_check;
                    $used_db_direct_value = true;
                    Logger::debug('[Scanner::are_all_verifier_indexes_populated] Successfully used direct DB read for rump_index_status.');
                } else {
                    Logger::warning('[Scanner::are_all_verifier_indexes_populated] Direct DB read for rump_index_status did not unserialize to an array. Raw: ' . substr($index_status_from_db_raw, 0, 200));
                }
            } else {
                Logger::debug('[Scanner::are_all_verifier_indexes_populated] Direct DB read for rump_index_status did not return a string (or was null/false).');
            }
        } else {
            Logger::warning('[Scanner::are_all_verifier_indexes_populated] $wpdb global not available for direct DB read.');
        }

        // Fallback to get_option if direct DB read was not successful or not used
        $index_status_from_get_option = get_option('rump_index_status', []);
        if (!is_array($index_status_from_get_option)) {
            $index_status_from_get_option = [];
        }

        $index_status = $used_db_direct_value ? $index_status_from_db_unserialized : $index_status_from_get_option;

        // Extended logging
        Logger::debug(sprintf(
            '[Scanner::are_all_verifier_indexes_populated] Source for rump_index_status: %s. DB Raw (first 200 chars): %s. DB Unserialized type: %s. Get_option type: %s.',
            $used_db_direct_value ? 'Direct DB' : 'get_option',
            is_string($index_status_from_db_raw) ? substr($index_status_from_db_raw, 0, 200) . (strlen($index_status_from_db_raw) > 200 ? '...' : '') : '(not a string)',
            gettype($index_status_from_db_unserialized),
            gettype($index_status_from_get_option)
        ));
        Logger::debug('[Scanner::are_all_verifier_indexes_populated] Final rump_index_status value being used: ' . wp_json_encode($index_status));


        $all_slugs = Verifier_Registry::get_all_verifier_slugs();

        $active_verifiers_total = 0;
        $active_verifiers_indexed_count = 0;
        $pending_verifiers_for_ui = [];
        $currently_processing_verifier_slug = null;
        $all_done_excluding_unused = true;

        $has_critical_error = false;
        $first_error_message = null;

        foreach ($all_slugs as $slug) {
            if ($slug === 'unused') {
                continue; // Skip 'unused' for Phase 1 progress metrics
            }

            $active_verifiers_total++;

            if (isset($index_status[$slug]['populated']) && $index_status[$slug]['populated'] === true) {
                $active_verifiers_indexed_count++;
            } else {
                $all_done_excluding_unused = false; // At least one active verifier is not done
                // Add to pending only if not populated AND not currently processing (if that info is available)
                // Or if it's processing, still consider it pending for UI clarity.
                $pending_verifiers_for_ui[] = $slug;
            }

            // Check for currently processing verifier
            if (isset($index_status[$slug]['is_processing']) && $index_status[$slug]['is_processing'] === true) {
                $currently_processing_verifier_slug = $slug;
            }

            // Check for critical errors reported by any verifier
            if (!$has_critical_error && isset($index_status[$slug]['last_error']) && !empty($index_status[$slug]['last_error'])) {
                $has_critical_error = true;
                $first_error_message = sprintf(
                    __("Verifier '%s' reported an error: %s", 'remove-unused-media-pro'),
                    esc_html($slug),
                    esc_html($index_status[$slug]['last_error'])
                );
                // We'll report the first error encountered.
            }
        }

        // If a critical error occurred, 'all_done' should effectively be false for continuing the scan.
        if ($has_critical_error) {
            $all_done_excluding_unused = false;
        }

        // --- RUMP DEBUG LOG ---
        Logger::debug('[Scanner::are_all_verifier_indexes_populated] Determinations: ' . wp_json_encode([
            'all_done_excluding_unused' => $all_done_excluding_unused,
            'indexed_count' => $active_verifiers_indexed_count,
            'total_count' => $active_verifiers_total,
            'pending_verifiers' => $pending_verifiers_for_ui,
            'currently_processing_verifier' => $currently_processing_verifier_slug,
            'has_critical_verifier_error' => $has_critical_error,
            'first_error_message' => $first_error_message
        ]));
        // --- END RUMP DEBUG LOG ---

        return [
            'all_done'                      => $all_done_excluding_unused,
            'indexed_count'                 => $active_verifiers_indexed_count,
            'total_count'                   => $active_verifiers_total, // Total active verifiers for phase 1
            'pending_verifiers'             => $pending_verifiers_for_ui,
            'currently_processing_verifier' => $currently_processing_verifier_slug,
            'has_critical_verifier_error'   => $has_critical_error,
            'first_verifier_error_message'  => $first_error_message,
        ];
    }

    /**
     * Gets the current count of unused items from the database during an active scan.
     * Used for quick scan limit checking.
     *
     * @return int Current count of unused items in the database.
     */
    private function get_current_unused_count(): int {
        global $wpdb;

        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        if (!$unused_verifier instanceof Abstract_Verifier) {
            return 0;
        }

        $unused_table = $unused_verifier->get_index_table_name();
        if (empty($unused_table)) {
            return 0;
        }

        try {
            // Check if table exists first
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $unused_table));
            if (!$table_exists) {
                return 0;
            }

            // Get current count from the database
            // Direct query for COUNT operation on dynamically named table
            // Table names cannot be parameterized in WordPress
            $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$unused_table}`");
            return $count;
        } catch (\Exception $e) {
            Logger::warning(sprintf('[Scanner::get_current_unused_count] Error getting unused count: %s', $e->getMessage()));
            return 0;
        }
    }

    /**
     * Execute the premium pre-scan phase (Phase 0).
     * 
     * This phase runs before verifier indexing to detect orphaned attachments
     * and cache the results for fast lookup during verifier execution.
     *
     * @return void
     */
    private function execute_pre_scan_phase(): void {
        Logger::info('[Scanner] Starting pre-scan phase (Phase 0).');

        // Check if Premium_Pre_Scan_Service is available
        if (!class_exists('\RemoveUnusedMediaPro\Premium_Pre_Scan_Service')) {
            Logger::debug('[Scanner] Premium_Pre_Scan_Service not available, skipping pre-scan phase.');
            return;
        }

        try {
            $pre_scan_service = \RemoveUnusedMediaPro\Premium_Pre_Scan_Service::get_instance();

            // Execute pre-scan with force refresh to ensure fresh results for new scan
            $pre_scan_results = $pre_scan_service->execute_pre_scan(true);

            if ($pre_scan_results['status'] === 'completed') {
                Logger::info(sprintf(
                    '[Scanner] Pre-scan phase completed successfully: %d orphaned attachment(s) found from %d detector(s) in %.2f seconds.',
                    $pre_scan_results['total_orphaned_count'],
                    $pre_scan_results['successful_detectors'],
                    $pre_scan_results['duration']
                ));
            } elseif ($pre_scan_results['status'] === 'skipped') {
                Logger::info(sprintf(
                    '[Scanner] Pre-scan phase skipped: %s',
                    $pre_scan_results['reason'] ?? 'Unknown reason'
                ));
            } else {
                Logger::warning('[Scanner] Pre-scan phase completed with unexpected status: ' . $pre_scan_results['status']);
            }

            // Log detector-specific results for debugging
            if (!empty($pre_scan_results['detector_results'])) {
                foreach ($pre_scan_results['detector_results'] as $detector_key => $detector_result) {
                    if ($detector_result['status'] === 'success') {
                        Logger::debug(sprintf(
                            '[Scanner] Detector "%s": %d orphaned attachment(s) found in %.2f seconds.',
                            $detector_key,
                            $detector_result['orphaned_count'],
                            $detector_result['duration']
                        ));
                    } elseif ($detector_result['status'] === 'error') {
                        Logger::warning(sprintf(
                            '[Scanner] Detector "%s" failed: %s',
                            $detector_key,
                            $detector_result['error'] ?? 'Unknown error'
                        ));
                    } elseif ($detector_result['status'] === 'skipped') {
                        Logger::debug(sprintf(
                            '[Scanner] Detector "%s" skipped: %s',
                            $detector_key,
                            $detector_result['reason'] ?? 'Prerequisites not met'
                        ));
                    }
                }
            }
        } catch (\Exception $e) {
            Logger::error('[Scanner] Exception during pre-scan phase: ' . $e->getMessage());
            // Don't fail the entire scan if pre-scan fails - just continue without premium features
        }

        Logger::info('[Scanner] Pre-scan phase completed.');
    }
}
