<?php

/**
 * Scan Results Management Class
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Scanner
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Scanner;

use RemoveUnusedMediaPro\Data;
use RemoveUnusedMediaPro\Util;
use Exception;
use RemoveUnusedMediaPro\Logger;

use \RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier;
use \RemoveUnusedMediaPro\Verifier_Registry;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Manages storing, retrieving, and finalizing scan results.
 * Accumulates unused items during the scan and handles interaction with the unused media index table.
 */
class Results {

    /**
     * Key for the option storing the main scan state.
     * @var string
     */
    public const SCAN_STATE_OPTION_KEY = 'rump_scan_state';

    /**
     * Reset or initialize the results storage at the start of a new scan.
     * Clears the unused media index table and related caches/options.
     */
    public function reset_results(): void {

        // Restore calls to clear caches/options
        delete_transient('rump_media_usage_stats');
        delete_option('rump_index_status');

        // Clear the unused media index table at the start of a new scan.
        Data::clear_unused_media_index();
    }

    /**
     * Add a found unused item ID to the index table and update scan state counts.
     *
     * @param int|array $item_id_or_details Either the ID of the unused attachment or an array of details containing an 'id' field.
     * @param array     $item_details      Optional. Only used if first param is an ID. Details of the unused attachment (for size calculation).
     * @return bool True if successfully added, false otherwise.
     */
    public function add_unused_item(int|array $item_id_or_details, array $item_details = []): bool {
        // Handle the case where an array of details is passed as the first parameter
        if (is_array($item_id_or_details) && isset($item_id_or_details['id'])) {
            $item_id = $item_id_or_details['id'];
            $details = $item_id_or_details;
        } else if (is_numeric($item_id_or_details)) {
            // Handle the case where an ID is passed as the first parameter
            $item_id = (int)$item_id_or_details;
            $details = $item_details;
        } else {
            return false;
        }

        if (empty($details)) {
            // If no details provided, try to retrieve them
            $details = Data::get_attachment_details($item_id);
            if (empty($details)) {
                // Add the ID to the table anyway, just without size tracking
                $details = ['total_size' => 0];
            }
        }

        // Add the ID to the database index table
        $added_to_db = Data::add_unused_media_item($item_id, ($details['total_size'] ?? 0));

        return $added_to_db;
    }

    /**
     * Finalizes the scan results when the scan completes.
     * Retrieves final counts from the database table and prepares a summary.
     *
     * @param array $final_scan_state The final scan state array from Scanner.
     * @return array Summary of the final results (count, size, etc.).
     */
    public function finalize_and_save_results(array $final_scan_state): array {
        global $wpdb;

        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        $unused_table = null;
        if ($unused_verifier instanceof Abstract_Verifier) {
            $unused_table = $unused_verifier->get_index_table_name();
        }

        if (empty($unused_table)) {
            Logger::error('[Results::finalize_and_save_results] Could not determine unused media index table name from Unused_Verifier.');
            $db_error = true; // Consider this a DB error scenario for result handling
        } else {
            Logger::info(sprintf('[Results::finalize_and_save_results] Using table name for unused index: %s', $unused_table));
        }

        $final_unused_count = null; // Initialize as null
        $total_size = 0; // Initialize
        $db_error = false;

        try {
            // Get the definitive count directly from the database table
            Logger::info(sprintf('[Results::finalize_and_save_results] About to check existence of table: %s', $unused_table));

            // Only proceed if $unused_table is set and not previously errored
            if ($unused_table && !$db_error) {
                $table_exists_check = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $unused_table));
                Logger::info(sprintf('[Results::finalize_and_save_results] Result of SHOW TABLES LIKE for %s: %s', $unused_table, var_export($table_exists_check, true)));

                if ($table_exists_check) { // Check if it's not null/false
                    // Direct queries for COUNT and SUM operations on dynamically named tables
                    // Table names cannot be parameterized in WordPress, so we use direct queries
                    // but ensure the table name is already validated and escaped
                    $final_unused_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$unused_table}`");
                    $total_size = (int) $wpdb->get_var("SELECT SUM(attachment_size) FROM `{$unused_table}`");
                } else {
                    $db_error = true;
                }
            } else {
                // If $unused_table was not determined, ensure $db_error is true
                $db_error = true;
            }
        } catch (\Exception $e) {
            $db_error = true;
        }

        // Prepare summary data to return
        $summary = [
            'status'         => 'complete',
            'processed'      => $final_scan_state['processed'],
            'total'          => $final_scan_state['total'],
            'unused_count'   => $final_unused_count, // Use count from DB (will be null on error)
            'total_size'     => $total_size, // Use size from state
            'human_size'     => Util::format_file_size($total_size),
            'start_time'     => $final_scan_state['start_time'] ?? 0,
            'completed_at'   => $final_scan_state['completed_at'] ?? 0,
            'duration'       => $final_scan_state['duration'] ?? 0,
            'human_duration' => Util::format_time_duration($final_scan_state['duration'] ?? 0),
            'timestamp'      => $final_scan_state['completed_at'] ?? 0,
            'save_successful' => !$db_error && ($final_unused_count !== null) // Consider save successful only if DB count was retrieved ok
        ];

        // Calculate and cache stats on successful completion
        if (!$db_error && $final_unused_count !== null) {
            try {
                // Call the refactored function to get stats (including post type breakdown)
                $calculated_stats = Data::get_media_usage_stats();
                // Cache the results indefinitely
                set_transient('rump_media_usage_stats', $calculated_stats, 0);

                // Fetch all unused items for the main results transient
                $unused_items_data = Data::get_unused_media_data(); // Retrieves from the dynamically named unused media index

                $results_for_transient = [
                    'unused'     => $unused_items_data['items'] ?? [], // The list of unused items
                    'count'      => $unused_items_data['count'] ?? 0,  // Corresponds to $final_unused_count
                    'total_size' => $unused_items_data['total_size'] ?? 0, // Corresponds to $total_size from scan state
                    // Include other relevant parts from $summary that Cleaner might expect or find useful
                    'processed'      => $summary['processed'],
                    'total'          => $summary['total'],
                    'timestamp'      => $summary['timestamp'], // Scan completion timestamp
                    // Add any other fields that might be present if Cleaner was updating an existing transient
                ];
                set_transient('remove_unused_media_pro_scan_results', $results_for_transient, DAY_IN_SECONDS);
            } catch (\Exception $e) {
                // Don't cache potentially bad data
                delete_transient('rump_media_usage_stats'); // Ensure no partial/bad cache
                // Also ensure the main results transient isn't set with potentially bad/incomplete data
                delete_transient('remove_unused_media_pro_scan_results');
            }
        } else {
            // Ensure any potentially stale cache is removed if the scan completed but count was bad
            delete_transient('rump_media_usage_stats');
            // Also ensure the main results transient is cleared if the scan wasn't successful
            delete_transient('remove_unused_media_pro_scan_results');
        }

        /**
         * Fires after scan execution completes.
         *
         * Allows third-party developers to execute custom logic after a scan finishes.
         *
         * @since 1.0.0
         *
         * @param array $summary The scan results summary.
         */
        do_action('rump_after_scan_execution', $summary);

        /**
         * Filters the scan results summary before it is returned.
         *
         * Allows third-party developers to modify or enhance scan results.
         *
         * @since 1.0.0
         *
         * @param array $summary The scan results summary.
         * @param array $final_scan_state The final scan state from the scanner.
         */
        $summary = apply_filters('rump_scan_results', $summary, $final_scan_state);

        return $summary;
    }

    /**
     * Get a summary of the final results of the last completed scan.
     * Reads data primarily from the scan state option and the DB table count.
     *
     * @return array Summary array with default values if no results found.
     */
    public function get_final_results_summary(): array {
        $scan_state = get_option(self::SCAN_STATE_OPTION_KEY, []);

        // Default values for when no completed scan is found
        $default_summary = [
            'status'         => 'idle',
            'processed'      => 0,
            'total'          => 0,
            'unused_count'   => 0,
            'total_size'     => 0,
            'human_size'     => Util::format_file_size(0),
            'timestamp'      => 0,
            'scan_date'      => 'N/A',
            'duration'       => 0,
            'human_duration' => Util::format_time_duration(0),
            'start_time'     => 0,
        ];

        // Check if the last scan completed successfully
        if (is_array($scan_state) && isset($scan_state['status']) && $scan_state['status'] === 'complete') {
            global $wpdb;

            $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
            $unused_table = null;
            if ($unused_verifier instanceof Abstract_Verifier) {
                $unused_table = $unused_verifier->get_index_table_name();
            }

            if (empty($unused_table)) {
                Logger::error('[Results::get_final_results_summary] Could not determine unused media index table name from Unused_Verifier.');
                // Return default summary or a summary indicating an error
                // For now, falling through will result in $unused_count being null, handled below.
            }

            $unused_count = null; // Initialize as null
            $db_count_ok = false;
            $total_size = 0;

            // Get the count from the DB table
            try {
                if ($unused_table && $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $unused_table))) {
                    // Direct queries for COUNT and SUM operations on dynamically named tables
                    // Table names cannot be parameterized in WordPress, so we use direct queries
                    // but ensure the table name is already validated and escaped
                    $unused_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$unused_table}`");
                    $total_size = (int) $wpdb->get_var("SELECT SUM(attachment_size) FROM `{$unused_table}`");
                    $db_count_ok = true;
                }
            } catch (\Exception $e) {
                // Log error if getting unused count fails
            }

            $duration = $scan_state['duration'] ?? 0;
            $start_time = $scan_state['start_time'] ?? 0;
            $completed_at = $scan_state['completed_at'] ?? 0;

            $summary = [
                'status'         => 'complete', // Indicate these are final results
                'processed'      => $scan_state['processed'] ?? 0,
                'total'          => $scan_state['total'] ?? 0,
                'unused_count'   => $unused_count, // Use count from DB (will be null on error)
                'total_size'     => $total_size,
                'human_size'     => Util::format_file_size($total_size),
                'timestamp'      => $completed_at,
                'scan_date'      => $completed_at ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $completed_at) : 'N/A', // Formatted date
                'duration'       => $duration,
                'human_duration' => Util::format_time_duration($duration),
                'start_time'     => $start_time,
                'db_count_reliable' => $db_count_ok // Explicitly state if count is from DB
            ];

            return $summary;
        } else {
            return $default_summary;
        }
    }

    /**
     * Checks if the unused media index table exists and has data.
     * The table (e.g., {$wpdb->prefix}rump_index_unused) is now created by VerifierManager
     * and populated by the Unused_Verifier.
     *
     * @return bool True if the table exists and has data, false otherwise.
     */
    public function is_unused_media_index_table_exists(): bool {
        global $wpdb;
        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        $unused_table = null;
        if ($unused_verifier instanceof Abstract_Verifier) {
            $unused_table = $unused_verifier->get_index_table_name();
        }

        if (empty($unused_table)) {
            return false;
        }

        $table_exists_check = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $unused_table));
        return $table_exists_check !== null && $table_exists_check !== false;
    }
}
