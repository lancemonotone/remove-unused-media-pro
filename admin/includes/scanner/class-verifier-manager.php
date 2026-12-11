<?php

/**
 * Verifier Management Class
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Scanner
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Scanner;

use RemoveUnusedMediaPro\Verifier_Registry;
use RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier;
use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Admin\Includes\Scanner\Results;
use RemoveUnusedMediaPro\Database_Manager;
use RemoveUnusedMediaPro\Util;
use Exception;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Ensure the verifier registry is available
if (defined('RUMP_INCLUDES_DIR') && file_exists(RUMP_INCLUDES_DIR . 'class-verifier-registry.php')) {
    require_once RUMP_INCLUDES_DIR . 'class-verifier-registry.php';
}

/**
 * Manages verifier initialization and index population.
 */
class VerifierManager {

    /**
     * Singleton instance of the class
     *
     * @var VerifierManager
     */
    private static $instance = null;

    /**
     * Tracks tables that have been verified in this request
     * @var array<string, bool>
     */
    private static $verified_tables = [];

    /**
     * Option name to store the timestamp of the last verifier table check.
     */
    private const VERIFIER_TABLES_STATUS_OPTION = 'rump_verifier_tables_status';

    /**
     * Interval in seconds to re-check verifier tables.
     */
    private const VERIFIER_TABLES_CHECK_INTERVAL = 5 * MINUTE_IN_SECONDS;

    /**
     * Gets the singleton instance of this class
     *
     * @return VerifierManager The singleton instance
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        // Auto-ensure tables on instantiation
        self::ensure_verifier_tables_exist();

        // Hook into the admin_notices action to potentially show our notice
        // Only hook when in admin and when we might have index status to show
        if (is_admin() && get_option('rump_index_status', [])) {
            add_action('admin_notices', [$this, 'display_index_population_notice']);
        }
    }

    /**
     * Initializes the index status for all verifiers and schedules WP-Cron jobs
     * for each verifier to populate its index in the background using slugs.
     *
     * The `rump_index_status` option is updated with all verifiers marked as `populated: false`.
     *
     * @return bool True if all cron jobs were scheduled successfully, false otherwise.
     */
    public function initialize_and_populate_verifiers(): bool {
        Logger::info('[Admin VerifierManager] Initializing and scheduling population for all verifier indexes.');
        $all_slugs = Verifier_Registry::get_all_verifier_slugs();
        $index_status = [];
        $all_scheduled = true;

        if (empty($all_slugs)) {
            Logger::warning('[Admin VerifierManager] No verifiers registered. Skipping index population scheduling.');
            update_option('rump_index_status', []); // Ensure option is empty
            return true; // No verifiers to schedule.
        }

        // Clear any old cron hooks that might conflict
        wp_clear_scheduled_hook('rump_populate_index_tables'); // From old system in this file
        wp_clear_scheduled_hook('rump_populate_index_table');  // From old system in this file

        foreach ($all_slugs as $slug) {
            $index_status[$slug] = [
                'populated' => false,
                'is_processing' => false, // Ensure this is reset
                'last_error' => null,
                'scheduled_at' => time(),
                'status_updated_at' => time(),
                'last_progress' => 'Scheduled'
            ];

            if (!wp_next_scheduled('rump_populate_single_verifier_index', [$slug])) {
                if (wp_schedule_single_event(time(), 'rump_populate_single_verifier_index', [$slug]) === false) {
                    Logger::error(sprintf('[Admin VerifierManager] Failed to schedule WP-Cron job for verifier: %s', $slug));
                    $index_status[$slug]['last_error'] = 'Cron scheduling failed.';
                    $all_scheduled = false;
                } else {
                    Logger::info(sprintf('[Admin VerifierManager] WP-Cron job scheduled for verifier: %s', $slug));
                }
            } else {
                Logger::info(sprintf('[Admin VerifierManager] WP-Cron job already scheduled for verifier: %s. Ensuring status is reset for new scan.', $slug));
                // If already scheduled, it might be from a previous run.
                // ScanInitializer clears rump_index_status, but if this init is called again, reset state.
                $index_status[$slug]['populated'] = false;
                $index_status[$slug]['is_processing'] = false;
            }
        }

        update_option('rump_index_status', $index_status);
        Logger::info('[Admin VerifierManager] rump_index_status option updated: ' . wp_json_encode($index_status));

        if (!$all_scheduled) {
            Logger::warning('[Admin VerifierManager] One or more verifier cron jobs could not be scheduled.');
        }

        return $all_scheduled;
    }

    /**
     * Handles the population of a single verifier's index via WP-Cron.
     * This is called by the cron event 'rump_populate_single_verifier_index'.
     *
     * @param string $verifier_slug The slug of the verifier to populate.
     */
    public function handle_populate_single_verifier_via_cron(string $verifier_slug): void {
        global $wpdb;
        Logger::info(sprintf('[Admin VerifierManager Cron] Starting population for verifier: %s', $verifier_slug));

        // Check for scan stop request before processing
        if (get_transient('rump_scan_stop_request') === 'true') {
            Logger::info(sprintf('[Admin VerifierManager Cron] Scan stop request detected, skipping verifier: %s', $verifier_slug));
            return;
        }

        $index_status_option = get_option('rump_index_status', []);
        if (!is_array($index_status_option)) $index_status_option = [];

        $current_verifier_status = $index_status_option[$verifier_slug] ?? [];
        $current_verifier_status['is_processing'] = true;
        $current_verifier_status['last_progress'] = 'Cron job started population at ' . date('Y-m-d H:i:s');
        $current_verifier_status['status_updated_at'] = time();
        unset($current_verifier_status['quick_scan_processed_one_batch'], $current_verifier_status['notes']); // Clear old flags

        $index_status_option[$verifier_slug] = $current_verifier_status;
        update_option('rump_index_status', $index_status_option);

        $verifier_instance = Verifier_Registry::get_verifier($verifier_slug, $wpdb, []);

        if ($verifier_instance instanceof Abstract_Verifier) {
            try {
                $main_scan_state = get_option(Results::SCAN_STATE_OPTION_KEY, []);
                $is_quick_scan_mode_for_verifier = !empty($main_scan_state['is_quick_scan']);

                Logger::info(sprintf('[Admin VerifierManager Cron] Calling populate_index for %s. Quick scan mode: %s', $verifier_slug, $is_quick_scan_mode_for_verifier ? 'yes' : 'no'));
                $result = $verifier_instance->populate_index(['is_quick_scan' => $is_quick_scan_mode_for_verifier]);

                if (isset($result['error'])) {
                    throw new Exception($result['error']);
                }

                // Success: Re-read index_status to preserve other verifiers' updates
                $index_status_on_success = get_option('rump_index_status', []);
                if (!is_array($index_status_on_success)) $index_status_on_success = [];

                $current_verifier_status_on_success = $index_status_on_success[$verifier_slug] ?? [];
                $current_verifier_status_on_success['populated'] = true;
                $current_verifier_status_on_success['is_processing'] = false;
                $current_verifier_status_on_success['last_error'] = null;
                $current_verifier_status_on_success['last_progress'] = sprintf('Population completed. Processed: %d, Skipped: %d, Batches: %d', $result['processed_items'] ?? 0, $result['skipped_items'] ?? 0, $result['batches_processed'] ?? 0);

                if ($is_quick_scan_mode_for_verifier) {
                    $current_verifier_status_on_success['quick_scan_processed_one_batch'] = true;
                    $current_verifier_status_on_success['notes'] = 'Population limited by quick scan mode.';
                    $current_verifier_status_on_success['last_progress'] .= ' (Quick Scan)';
                }
                $current_verifier_status_on_success['status_updated_at'] = time();
                $index_status_on_success[$verifier_slug] = $current_verifier_status_on_success;
                update_option('rump_index_status', $index_status_on_success);

                Logger::info(sprintf('[Admin VerifierManager Cron] Successfully populated index for %s. Details: %s', $verifier_slug, $current_verifier_status_on_success['last_progress']));
            } catch (Exception $e) {
                Logger::error(sprintf('[Admin VerifierManager Cron] Exception populating index for %s: %s', $verifier_slug, $e->getMessage()));

                // Re-read index_status to preserve other verifiers' updates before updating this one's error
                $index_status_on_error = get_option('rump_index_status', []);
                if (!is_array($index_status_on_error)) $index_status_on_error = [];

                $current_verifier_status_on_error = $index_status_on_error[$verifier_slug] ?? [];
                $current_verifier_status_on_error['populated'] = false;
                $current_verifier_status_on_error['is_processing'] = false;
                $current_verifier_status_on_error['last_error'] = $e->getMessage();
                $current_verifier_status_on_error['last_progress'] = 'Population failed: ' . $e->getLine() . ': ' . $e->getMessage();
                $current_verifier_status_on_error['status_updated_at'] = time();
                $index_status_on_error[$verifier_slug] = $current_verifier_status_on_error;
                update_option('rump_index_status', $index_status_on_error);
            }
        } else {
            $error_msg = $verifier_instance === null ? 'Verifier instance could not be created.' : 'Verifier is not a valid Abstract_Verifier type.';
            Logger::error(sprintf('[Admin VerifierManager Cron] Failed to process verifier %s: %s', $verifier_slug, $error_msg));

            // Re-read index_status to preserve other verifiers' updates
            $index_status_on_instance_fail = get_option('rump_index_status', []);
            if (!is_array($index_status_on_instance_fail)) $index_status_on_instance_fail = [];

            $current_verifier_status_instance_fail = $index_status_on_instance_fail[$verifier_slug] ?? [];
            $current_verifier_status_instance_fail['populated'] = false;
            $current_verifier_status_instance_fail['is_processing'] = false;
            $current_verifier_status_instance_fail['last_error'] = $error_msg;
            $current_verifier_status_instance_fail['last_progress'] = 'Failed: ' . $error_msg;
            $current_verifier_status_instance_fail['status_updated_at'] = time();
            $index_status_on_instance_fail[$verifier_slug] = $current_verifier_status_instance_fail;
            update_option('rump_index_status', $index_status_on_instance_fail);
        }
    }

    /**
     * Registers WP-Cron hooks for verifier processing.
     * This should be called once, e.g., from a main plugin hooks file.
     */
    public static function register_cron_hooks() {
        // Remove the old hook if it was registered elsewhere
        remove_action('rump_populate_index_table', [__CLASS__, 'populate_verifier_index_static_handler_if_it_existed']);

        // Add the new hook for single verifier processing
        add_action('rump_populate_single_verifier_index', [__CLASS__, 'cron_event_handler_for_single_verifier'], 10, 1);
    }

    /**
     * Static handler for the cron event to call the instance method.
     */
    public static function cron_event_handler_for_single_verifier(string $verifier_slug) {
        Logger::info(sprintf('[Admin VerifierManager Cron Runner] Received cron event for verifier: %s', $verifier_slug));
        // Get instance internally if this class is responsible for its own cron handling
        $instance = self::get_instance();
        $instance->handle_populate_single_verifier_via_cron($verifier_slug);
    }

    /**
     * Display a notice about background index population.
     */
    public function display_index_population_notice() {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'media_page_remove-unused-media-pro') {
            return;
        }

        $index_status = get_option('rump_index_status', []);
        // $remaining_verifiers = get_option('rump_remaining_verifiers', []); // This option might be obsolete now

        if (empty($index_status) || !is_array($index_status)) {
            return;
        }

        $total_verifiers = count(Verifier_Registry::get_all_verifier_slugs()); // Get total from registry
        $completed_verifiers = 0;
        $processing_verifiers = 0;
        $currently_processing_slug = null;

        foreach ($index_status as $slug => $data) {
            if (!empty($data['populated']) && $data['populated'] === true) {
                $completed_verifiers++;
            }
            if (!empty($data['is_processing']) && $data['is_processing'] === true) {
                $processing_verifiers++;
                $currently_processing_slug = $slug; // Show the one currently marked as processing
            }
        }

        if ($completed_verifiers < $total_verifiers) {
            $percent = $total_verifiers > 0 ? round(($completed_verifiers / $total_verifiers) * 100) : 0;
            $message = sprintf(
                '<strong>%s</strong> %d %s %d %s (%d%%).',
                __('Index Population In Progress:', 'remove-unused-media-pro'),
                $completed_verifiers,
                __('of', 'remove-unused-media-pro'),
                $total_verifiers,
                __('verifiers completed', 'remove-unused-media-pro'),
                $percent
            );

            if ($processing_verifiers > 0 && $currently_processing_slug) {
                $message .= sprintf(' Currently processing: %s.', esc_html($currently_processing_slug));
            } else if ($processing_verifiers === 0 && $completed_verifiers < $total_verifiers) {
                $message .= __(" Waiting for next scheduled task.", 'remove-unused-media-pro');
            }


            echo '<div class="notice notice-info is-dismissible">';
            echo '<p>' . $message . '</p>';
            echo '<p>' . __('Your scan may run with preliminary checks while index tables are populated in the background.', 'remove-unused-media-pro') . '</p>';
            echo '<p>' . __('This process can take several minutes for large sites. Results become more accurate as indexes complete.', 'remove-unused-media-pro') . '</p>';
            echo '</div>';
        } elseif ($completed_verifiers >= $total_verifiers && $total_verifiers > 0) { // Check >= and total > 0
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p><strong>' . __('Index Population Complete:', 'remove-unused-media-pro') . '</strong> ' . __('All verifier indexes have been populated successfully.', 'remove-unused-media-pro') . '</p>';
            echo '</div>';
            // Consider clearing 'rump_index_status' or marking a global "all_done" flag if needed,
            // or let it persist for informational purposes.
            // For now, we don't clear it, so the notice can be seen until dismissed.
        }
    }

    /**
     * Ensures that all registered verifiers have their database tables created.
     *
     * This is the single source of truth for table creation and verification.
     * It iterates through all verifiers defined in the Verifier_Registry,
     * gets their table definitions, and ensures the tables exist.
     *
     * @global \wpdb $wpdb WordPress database object.
     * @return bool True if all tables were created or already exist, false if any creation failed.
     * @throws \RuntimeException If table creation fails
     */
    public static function ensure_verifier_tables_exist(): bool {
        // Request-level caching
        if (!empty(self::$verified_tables)) {
            Logger::debug('[Admin VerifierManager] Tables already verified in this request.');
            return true;
        }

        global $wpdb;
        $errors = [];

        Logger::info('[Admin VerifierManager] Ensuring all verifier index tables exist.');

        $verifier_slugs = Verifier_Registry::get_all_verifier_slugs();

        if (empty($verifier_slugs)) {
            throw new \RuntimeException('[Admin VerifierManager] No verifier slugs found in registry.');
        }

        // Check if tables were verified recently unless debug mode is enabled. We don't care about this in debug mode.
        $settings = Util::get_settings();
        if (!isset($settings['debug_mode']) || !$settings['debug_mode']) {
            $verifier_status = get_option(self::VERIFIER_TABLES_STATUS_OPTION, []);
            if (
                isset($verifier_status['last_full_verification']) &&
                (time() - $verifier_status['last_full_verification'] < self::VERIFIER_TABLES_CHECK_INTERVAL)
            ) {
                Logger::debug('[Admin VerifierManager] Tables were verified recently, skipping verification.');
                return true;
            }
        }

        foreach ($verifier_slugs as $slug) {
            $verifier_instance = Verifier_Registry::get_verifier($slug, $wpdb, []);

            if (!($verifier_instance instanceof Abstract_Verifier)) {
                $errors[] = sprintf('Invalid verifier instance for slug: %s', $slug);
                continue;
            }

            try {
                $definition = $verifier_instance->get_table_definition();

                // Validate table definition
                foreach (['name', 'schema', 'description'] as $required) {
                    if (empty($definition[$required])) {
                        throw new \InvalidArgumentException(
                            sprintf('Missing required table definition field: %s', $required)
                        );
                    }
                }

                if (!self::create_table($definition)) {
                    $errors[] = sprintf('Failed to create table for %s', $slug);
                }
            } catch (\Exception $e) {
                $errors[] = sprintf('Error creating table for %s: %s', $slug, $e->getMessage());
                Logger::error(sprintf('[Admin VerifierManager] %s', end($errors)));
            }
        }

        if (!empty($errors)) {
            throw new \RuntimeException(
                sprintf(
                    '[Admin VerifierManager] Table verification failed:\n%s',
                    implode("\n", $errors)
                )
            );
        }

        // Update verification timestamp
        $verifier_status['last_full_verification'] = time();
        update_option(self::VERIFIER_TABLES_STATUS_OPTION, $verifier_status, false);
        Logger::info('[Admin VerifierManager] All tables verified successfully.');

        return true;
    }

    /**
     * Creates or verifies a table exists with the correct schema
     * 
     * @param array $definition Table definition array with name, schema, and description
     * @return bool True if table exists and matches schema
     * @throws \RuntimeException If table creation fails
     */
    public static function create_table(array $definition): bool {
        if (isset(self::$verified_tables[$definition['name']])) {
            return true;
        }

        try {
            Database_Manager::create_table($definition['name'], $definition['schema']);
            self::$verified_tables[$definition['name']] = true;
            Logger::debug(sprintf('[Admin VerifierManager] Table %s verified', $definition['name']));
            return true;
        } catch (\LogicException $e) {
            throw new \RuntimeException(sprintf('Failed to create table %s: %s', $definition['name'], $e->getMessage()));
        }
    }
}
