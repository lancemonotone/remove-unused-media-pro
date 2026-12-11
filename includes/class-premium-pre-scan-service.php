<?php

/**
 * Premium Pre-Scan Service
 *
 * Orchestrates all registered pre-scan detectors and caches results
 * for verifier consumption during indexing phase.
 *
 * @package    RemoveUnusedMediaPro\Includes
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Admin\Includes\Premium\Pre_Scan_Detector_Interface;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class Premium_Pre_Scan_Service
 * 
 * Manages the pre-scan phase that detects orphaned attachments before verifier execution.
 */
class Premium_Pre_Scan_Service {

    /**
     * Singleton instance of the class
     *
     * @var Premium_Pre_Scan_Service
     */
    private static ?Premium_Pre_Scan_Service $instance = null;

    /**
     * WordPress database object.
     *
     * @var \wpdb
     */
    private \wpdb $wpdb;

    /**
     * Registered detectors.
     *
     * @var array<string, Pre_Scan_Detector_Interface>
     */
    private array $detectors = [];

    /**
     * Cache key for storing orphaned attachment IDs.
     */
    const ORPHAN_CACHE_KEY = 'rump_orphaned_attachments_cache';

    /**
     * Cache key for storing pre-scan results metadata.
     */
    const PRESCAN_RESULTS_KEY = 'rump_prescan_results';

    /**
     * Cache expiration time (24 hours).
     */
    const CACHE_EXPIRATION = 24 * HOUR_IN_SECONDS;

    /**
     * Gets the singleton instance of this class
     *
     * @return Premium_Pre_Scan_Service The singleton instance.
     */
    public static function get_instance(): Premium_Pre_Scan_Service {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the class and set its properties.
     */
    private function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /**
     * Register a detector with the service.
     *
     * @param string $key The unique key for the detector.
     * @param Pre_Scan_Detector_Interface $detector The detector instance.
     * @return bool True if registered successfully, false otherwise.
     */
    public function register_detector(string $key, Pre_Scan_Detector_Interface $detector): bool {
        if (empty($key)) {
            Logger::error('[Premium_Pre_Scan_Service] Cannot register detector with empty key.');
            return false;
        }

        if (isset($this->detectors[$key])) {
            Logger::warning(sprintf('[Premium_Pre_Scan_Service] Detector with key "%s" already registered, overwriting.', $key));
        }

        $this->detectors[$key] = $detector;
        Logger::debug(sprintf('[Premium_Pre_Scan_Service] Detector "%s" registered successfully.', $key));

        return true;
    }

    /**
     * Unregister a detector from the service.
     *
     * @param string $key The unique key for the detector.
     * @return bool True if unregistered successfully, false if not found.
     */
    public function unregister_detector(string $key): bool {
        if (!isset($this->detectors[$key])) {
            Logger::debug(sprintf('[Premium_Pre_Scan_Service] Detector with key "%s" not found for unregistration.', $key));
            return false;
        }

        unset($this->detectors[$key]);
        Logger::debug(sprintf('[Premium_Pre_Scan_Service] Detector "%s" unregistered successfully.', $key));

        return true;
    }

    /**
     * Get all registered detectors.
     *
     * @return array<string, Pre_Scan_Detector_Interface> Array of registered detectors.
     */
    public function get_registered_detectors(): array {
        return $this->detectors;
    }

    /**
     * Execute the pre-scan phase with all registered detectors.
     *
     * @param bool $force_refresh Whether to force refresh of cached results.
     * @return array Pre-scan results with consolidated orphaned attachment IDs.
     */
    public function execute_pre_scan(bool $force_refresh = false): array {
        $start_time = microtime(true);

        Logger::info('[Premium_Pre_Scan_Service] Starting pre-scan phase.');

        // Check if we have cached results and don't need to refresh
        if (!$force_refresh) {
            $cached_results = $this->get_cached_results();
            if ($cached_results !== null) {
                Logger::info('[Premium_Pre_Scan_Service] Using cached pre-scan results.');
                return $cached_results;
            }
        }

        // Clear any existing cache
        $this->clear_cache();

        $detector_results = [];
        $all_orphaned_attachment_ids = [];
        $total_orphaned_count = 0;
        $successful_detectors = 0;
        $failed_detectors = 0;

        // Check if premium features are enabled
        if (!Premium_License_Manager::is_premium_enabled()) {
            Logger::info('[Premium_Pre_Scan_Service] Premium license not valid, skipping pre-scan phase.');
            return $this->create_empty_results('Premium license not valid');
        }

        // Check if we have any detectors registered
        if (empty($this->detectors)) {
            Logger::info('[Premium_Pre_Scan_Service] No detectors registered, skipping pre-scan phase.');
            return $this->create_empty_results('No detectors registered');
        }

        Logger::info(sprintf('[Premium_Pre_Scan_Service] Executing %d detector(s).', count($this->detectors)));

        // Execute each detector
        foreach ($this->detectors as $detector_key => $detector) {
            $detector_start_time = microtime(true);

            try {
                Logger::debug(sprintf('[Premium_Pre_Scan_Service] Executing detector: %s (%s)', $detector->get_name(), $detector_key));

                if (!$detector->should_run()) {
                    Logger::debug(sprintf('[Premium_Pre_Scan_Service] Detector "%s" should not run, skipping.', $detector_key));
                    $detector_results[$detector_key] = [
                        'name' => $detector->get_name(),
                        'status' => 'skipped',
                        'reason' => 'Detector prerequisites not met',
                        'orphaned_count' => 0,
                        'duration' => 0,
                        'orphaned_attachment_ids' => []
                    ];
                    continue;
                }

                $orphaned_ids = $detector->detect_orphaned_attachments();
                $detector_duration = microtime(true) - $detector_start_time;
                $detector_count = count($orphaned_ids);

                // Merge with overall results
                $all_orphaned_attachment_ids = array_merge($all_orphaned_attachment_ids, $orphaned_ids);
                $total_orphaned_count += $detector_count;
                $successful_detectors++;

                $detector_results[$detector_key] = [
                    'name' => $detector->get_name(),
                    'status' => 'success',
                    'orphaned_count' => $detector_count,
                    'duration' => round($detector_duration, 2),
                    'orphaned_attachment_ids' => $orphaned_ids
                ];

                Logger::info(sprintf(
                    '[Premium_Pre_Scan_Service] Detector "%s" completed: %d orphaned attachment(s) found in %.2f seconds.',
                    $detector_key,
                    $detector_count,
                    $detector_duration
                ));
            } catch (\Exception $e) {
                $detector_duration = microtime(true) - $detector_start_time;
                $failed_detectors++;

                $detector_results[$detector_key] = [
                    'name' => $detector->get_name(),
                    'status' => 'error',
                    'error' => $e->getMessage(),
                    'orphaned_count' => 0,
                    'duration' => round($detector_duration, 2),
                    'orphaned_attachment_ids' => []
                ];

                Logger::error(sprintf(
                    '[Premium_Pre_Scan_Service] Detector "%s" failed: %s',
                    $detector_key,
                    $e->getMessage()
                ));
            }
        }

        // Remove duplicates and ensure all IDs are integers
        $all_orphaned_attachment_ids = array_unique(array_map('intval', $all_orphaned_attachment_ids));
        $final_orphaned_count = count($all_orphaned_attachment_ids);

        $total_duration = microtime(true) - $start_time;

        $results = [
            'status' => 'completed',
            'total_detectors' => count($this->detectors),
            'successful_detectors' => $successful_detectors,
            'failed_detectors' => $failed_detectors,
            'total_orphaned_count' => $final_orphaned_count,
            'orphaned_attachment_ids' => $all_orphaned_attachment_ids,
            'duration' => round($total_duration, 2),
            'timestamp' => time(),
            'detector_results' => $detector_results
        ];

        // Cache the results
        $this->cache_results($results);

        Logger::info(sprintf(
            '[Premium_Pre_Scan_Service] Pre-scan phase completed: %d total orphaned attachment(s) found from %d detector(s) in %.2f seconds.',
            $final_orphaned_count,
            $successful_detectors,
            $total_duration
        ));

        return $results;
    }

    /**
     * Get cached orphaned attachment IDs for fast lookup by verifiers.
     *
     * @return array Array of orphaned attachment IDs, or empty array if no cache.
     */
    public function get_cached_orphaned_attachment_ids(): array {
        $cached_ids = get_transient(self::ORPHAN_CACHE_KEY);

        if ($cached_ids === false) {
            Logger::debug('[Premium_Pre_Scan_Service] No cached orphaned attachment IDs found.');
            return [];
        }

        if (!is_array($cached_ids)) {
            Logger::warning('[Premium_Pre_Scan_Service] Cached orphaned attachment IDs is not an array, clearing cache.');
            $this->clear_cache();
            return [];
        }

        return $cached_ids;
    }

    /**
     * Check if an attachment ID is in the orphaned cache.
     *
     * @param int $attachment_id The attachment ID to check.
     * @return bool True if the attachment is orphaned, false otherwise.
     */
    public function is_attachment_orphaned(int $attachment_id): bool {
        $cached_ids = $this->get_cached_orphaned_attachment_ids();
        return in_array($attachment_id, $cached_ids, true);
    }

    /**
     * Get cached pre-scan results.
     *
     * @return array|null Cached results or null if no cache.
     */
    private function get_cached_results(): ?array {
        $cached_results = get_transient(self::PRESCAN_RESULTS_KEY);

        if ($cached_results === false) {
            return null;
        }

        if (!is_array($cached_results) || !isset($cached_results['timestamp'])) {
            Logger::warning('[Premium_Pre_Scan_Service] Invalid cached results format, clearing cache.');
            $this->clear_cache();
            return null;
        }

        return $cached_results;
    }

    /**
     * Cache the pre-scan results.
     *
     * @param array $results The results to cache.
     * @return bool True if cached successfully, false otherwise.
     */
    private function cache_results(array $results): bool {
        // Cache the full results
        $results_cached = set_transient(self::PRESCAN_RESULTS_KEY, $results, self::CACHE_EXPIRATION);

        // Cache just the orphaned attachment IDs for fast lookup
        $ids_cached = set_transient(self::ORPHAN_CACHE_KEY, $results['orphaned_attachment_ids'], self::CACHE_EXPIRATION);

        if (!$results_cached || !$ids_cached) {
            Logger::warning('[Premium_Pre_Scan_Service] Failed to cache pre-scan results.');
            return false;
        }

        Logger::debug('[Premium_Pre_Scan_Service] Pre-scan results cached successfully.');
        return true;
    }

    /**
     * Clear all cached pre-scan data.
     *
     * @return bool True if cleared successfully, false otherwise.
     */
    public function clear_cache(): bool {
        $results_cleared = delete_transient(self::PRESCAN_RESULTS_KEY);
        $ids_cleared = delete_transient(self::ORPHAN_CACHE_KEY);

        if ($results_cleared || $ids_cleared) {
            Logger::debug('[Premium_Pre_Scan_Service] Pre-scan cache cleared.');
        }

        return true;
    }

    /**
     * Create empty results structure.
     *
     * @param string $reason The reason for empty results.
     * @return array Empty results structure.
     */
    private function create_empty_results(string $reason): array {
        return [
            'status' => 'skipped',
            'reason' => $reason,
            'total_detectors' => 0,
            'successful_detectors' => 0,
            'failed_detectors' => 0,
            'total_orphaned_count' => 0,
            'orphaned_attachment_ids' => [],
            'duration' => 0,
            'timestamp' => time(),
            'detector_results' => []
        ];
    }

    /**
     * Get pre-scan status information.
     *
     * @return array Status information about the pre-scan service.
     */
    public function get_status(): array {
        $cached_results = $this->get_cached_results();

        return [
            'has_cached_results' => $cached_results !== null,
            'cache_timestamp' => $cached_results['timestamp'] ?? null,
            'cached_orphaned_count' => $cached_results['total_orphaned_count'] ?? 0,
            'registered_detectors_count' => count($this->detectors),
            'registered_detector_keys' => array_keys($this->detectors),
            'premium_enabled' => Premium_License_Manager::is_premium_enabled()
        ];
    }
}
