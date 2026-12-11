<?php

/**
 * TEC Orphan Detector
 *
 * Detects orphaned TEC event attachments using bulk database queries.
 * Orphaned events are those that exist in wp_posts as 'tribe_events' 
 * but have no corresponding entry in the tec_events table.
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Premium
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Premium;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Premium_License_Manager;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class TEC_Orphan_Detector
 * 
 * Implements pre-scan detection of orphaned TEC event attachments.
 */
class TEC_Orphan_Detector implements Pre_Scan_Detector_Interface {

    /**
     * WordPress database object.
     *
     * @var \wpdb
     */
    private \wpdb $wpdb;

    /**
     * Constructor.
     *
     * @param \wpdb $wpdb WordPress database object.
     */
    public function __construct(\wpdb $wpdb) {
        $this->wpdb = $wpdb;
    }

    /**
     * Get the human-readable name of this detector.
     *
     * @return string The detector name for display purposes.
     */
    public function get_name(): string {
        return __('TEC Orphan Events Detector', 'remove-unused-media-pro');
    }

    /**
     * Get the unique key/slug for this detector.
     *
     * @return string The detector key for caching and identification.
     */
    public function get_key(): string {
        return 'tec_orphan_events';
    }

    /**
     * Get a description of what this detector does.
     *
     * @return string Description of the detector's purpose.
     */
    public function get_description(): string {
        return __('Detects attachments from orphaned TEC events (events that exist in wp_posts but not in tec_events table)', 'remove-unused-media-pro');
    }

    /**
     * Check if this detector should run.
     *
     * @return bool True if the detector should run, false otherwise.
     */
    public function should_run(): bool {
        // Check if premium license is valid
        if (!Premium_License_Manager::is_tec_orphan_filtering_enabled()) {
            Logger::debug('[TEC_Orphan_Detector] Premium license not valid or TEC orphan filtering disabled.');
            return false;
        }

        // Check if TEC plugin is active
        if (!$this->is_tec_active()) {
            Logger::debug('[TEC_Orphan_Detector] TEC plugin not active.');
            return false;
        }

        // Check if TEC events table exists
        if (!$this->tec_events_table_exists()) {
            Logger::warning('[TEC_Orphan_Detector] TEC events table does not exist.');
            return false;
        }

        return true;
    }

    /**
     * Detect all orphaned attachments from TEC events.
     *
     * @return array Array of attachment IDs that are orphaned.
     */
    public function detect_orphaned_attachments(): array {
        if (!$this->should_run()) {
            Logger::debug('[TEC_Orphan_Detector] Detector should not run, returning empty array.');
            return [];
        }

        $start_time = microtime(true);
        $orphaned_attachment_ids = [];

        try {
            $query = $this->build_orphan_detection_query();
            Logger::debug('[TEC_Orphan_Detector] Executing orphan detection query: ' . $query);

            $results = $this->wpdb->get_col($query);

            if ($results === null) {
                Logger::error('[TEC_Orphan_Detector] Database error during orphan detection: ' . $this->wpdb->last_error);
                return [];
            }

            // Convert string results to integers and filter out invalid IDs
            $orphaned_attachment_ids = array_filter(
                array_map('intval', $results),
                function ($id) {
                    return $id > 0;
                }
            );

            $duration = microtime(true) - $start_time;
            $count = count($orphaned_attachment_ids);

            Logger::info(sprintf(
                '[TEC_Orphan_Detector] Found %d orphaned attachment(s) from TEC events in %.2f seconds.',
                $count,
                $duration
            ));

            if ($count > 0) {
                Logger::debug('[TEC_Orphan_Detector] Orphaned attachment IDs: ' . implode(', ', array_slice($orphaned_attachment_ids, 0, 10)) . ($count > 10 ? '...' : ''));
            }
        } catch (\Exception $e) {
            Logger::error('[TEC_Orphan_Detector] Exception during orphan detection: ' . $e->getMessage());
            return [];
        }

        return $orphaned_attachment_ids;
    }

    /**
     * Check if TEC plugin is active.
     *
     * @return bool True if TEC is active, false otherwise.
     */
    private function is_tec_active(): bool {
        return post_type_exists('tribe_events');
    }

    /**
     * Check if TEC events table exists.
     *
     * @return bool True if table exists, false otherwise.
     */
    private function tec_events_table_exists(): bool {
        $table_name = $this->wpdb->prefix . 'tec_events';
        $query = $this->wpdb->prepare("SHOW TABLES LIKE %s", $table_name);
        $result = $this->wpdb->get_var($query);
        return $result === $table_name;
    }

    /**
     * Build the SQL query to detect orphaned TEC event attachments.
     *
     * @return string The SQL query.
     */
    private function build_orphan_detection_query(): string {
        $posts_table = $this->wpdb->posts;
        $postmeta_table = $this->wpdb->postmeta;
        $tec_events_table = $this->wpdb->prefix . 'tec_events';

        // Query to find attachments from orphaned TEC events
        // An orphaned TEC event exists in wp_posts as 'tribe_events' but not in tec_events table
        $query = "
            SELECT DISTINCT pm.meta_value as attachment_id
            FROM {$postmeta_table} pm
            JOIN {$posts_table} p ON pm.post_id = p.ID
            LEFT JOIN {$tec_events_table} te ON p.ID = te.post_id
            WHERE pm.meta_key IN ('_thumbnail_id', '_custom_field_image', '_event_image')
            AND p.post_type IN ('tribe_events', 'event')
            AND te.post_id IS NULL
            AND pm.meta_value REGEXP '^[0-9]+$'
            AND pm.meta_value > 0
            AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
        ";

        return $query;
    }
}
