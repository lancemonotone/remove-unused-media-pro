<?php

/**
 * Pre-Scan Detector Interface
 *
 * Defines the contract for all premium pre-scan detectors that identify
 * orphaned attachments before verifier execution.
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Premium
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Premium;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Interface Pre_Scan_Detector_Interface
 * 
 * Contract for all pre-scan detectors that identify orphaned attachments.
 * These detectors run before verifier indexing to cache orphaned attachment IDs.
 */
interface Pre_Scan_Detector_Interface {

    /**
     * Get the human-readable name of this detector.
     *
     * @return string The detector name for display purposes.
     */
    public function get_name(): string;

    /**
     * Get the unique key/slug for this detector.
     *
     * @return string The detector key for caching and identification.
     */
    public function get_key(): string;

    /**
     * Detect all orphaned attachments handled by this detector.
     *
     * This method should perform bulk detection of orphaned attachments
     * using efficient database queries. The results will be cached for
     * use by verifiers during indexing.
     *
     * @return array Array of attachment IDs that are orphaned.
     */
    public function detect_orphaned_attachments(): array;

    /**
     * Check if this detector should run.
     *
     * This method should verify prerequisites like plugin availability,
     * database table existence, and any other requirements.
     *
     * @return bool True if the detector should run, false otherwise.
     */
    public function should_run(): bool;

    /**
     * Get a description of what this detector does.
     *
     * @return string Description of the detector's purpose.
     */
    public function get_description(): string;
}
