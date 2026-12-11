<?php

/**
 * Scan Initializer Class
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Scanner
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Scanner;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Admin\Includes\Scanner\VerifierManager;
use Exception; // Potentially needed if error handling uses it directly, though Logger likely handles it

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Handles pre-scan initialization and setup.
 */
class ScanInitializer {

    /**
     * Verifier Manager instance.
     * @var VerifierManager
     */
    private $verifier_manager;

    /**
     * Constructor.
     *
     * @param \RemoveUnusedMediaPro\Admin\Includes\Scanner\VerifierManager $verifier_manager Instance of VerifierManager.
     */
    public function __construct(VerifierManager $verifier_manager) {
        $this->verifier_manager = $verifier_manager;
    }

    /**
     * Performs the initial setup and checks required before starting a scan.
     * Calls VerifierManager to handle verifier setup.
     *
     * @return bool True if initialization is successful, false otherwise.
     */
    public function initialize_scan(): bool {
        // Check for stale scan transients first
        $this->cleanup_stale_scan_state();

        // Clean up all transients and options to ensure a fresh start
        self::clear_all_plugin_scan_data(); // Keeping static as it uses static Logger

        // Check database/table readiness (replaces filesystem check)
        if (!$this->check_db_tables_before_scan()) {
            return false;
        }

        // Clear all logs before starting a new scan
        Logger::clear_logs();

        // Initialize and Populate Verifier Index Tables via VerifierManager
        return $this->verifier_manager->initialize_and_populate_verifiers();
    }

    /**
     * Check for and clean up stale transients and options.
     * Ensures no old scan data interferes with a new scan.
     */
    private function cleanup_stale_scan_state() {
        // Check the main scan state option
        $scan_state = get_option('rump_scan_state', null);
        if ($scan_state && isset($scan_state['start_time']) && isset($scan_state['status'])) {
            // If scan is marked 'in_progress' but started > 2 hours ago, consider it stale
            if ($scan_state['status'] === 'in_progress' && (time() - $scan_state['start_time'] > HOUR_IN_SECONDS * 2)) {
                delete_option('rump_scan_state');
            }
        }

        // The rump_scan_results transient is mainly for backward compat or quick display.
        // It should be cleared by Results::reset_results, but we can clear it here too for safety.
        delete_transient('rump_scan_results');
    }

    /**
     * Clears all known transients and options used by the Remove Unused Media Pro plugin scan/results.
     * Kept static as it doesn't rely on instance state and uses static Logger.
     *
     * @return void
     */
    public static function clear_all_plugin_scan_data() {
        // Delete the main state option
        delete_option('rump_scan_state');

        // Delete the verifier index status option (not a transient)
        delete_option('rump_index_status');

        $transients_to_delete = [
            'rump_media_usage_stats', // Separate stats cache
            'rump_remaining_verifiers', // Indexing status
        ];

        foreach ($transients_to_delete as $transient_name) {
            if (delete_transient($transient_name)) {
            } else {
                // This is not necessarily an error, the transient might just not exist.
            }
        }
    }

    /**
     * Check if the database tables are ready before starting a scan
     * Uses VerifierManager to handle table initialization
     *
     * @return boolean True if database tables are ready, false otherwise
     */
    private function check_db_tables_before_scan() {
        // Delegate to the VerifierManager to ensure the UnusedVerifier's table exists
        try {
            // We'll use VerifierManager since that's the proper way to handle verifiers
            $setup_success = $this->verifier_manager->ensure_verifier_tables_exist();

            if (!$setup_success) {
                return false;
            }

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}
