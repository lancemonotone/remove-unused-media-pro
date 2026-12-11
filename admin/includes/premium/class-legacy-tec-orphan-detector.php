<?php

/**
 * Legacy TEC Orphan Detector
 *
 * Detects orphaned attachments from legacy TEC post types that are no longer 
 * registered in WordPress (event, venue, organizer post types).
 * These posts exist in the database but are unreachable since WordPress 
 * doesn't recognize the post types anymore.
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
 * Class Legacy_TEC_Orphan_Detector
 * 
 * Implements pre-scan detection of orphaned attachments from legacy TEC post types.
 */
class Legacy_TEC_Orphan_Detector implements Pre_Scan_Detector_Interface {

    /**
     * WordPress database object.
     *
     * @var \wpdb
     */
    private \wpdb $wpdb;

    /**
     * Legacy TEC post types that are no longer registered.
     *
     * @var array
     */
    private array $legacy_post_types = ['event', 'venue', 'organizer'];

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
        return __('Legacy TEC Orphan Detector', 'remove-unused-media-pro');
    }

    /**
     * Get the unique key/slug for this detector.
     *
     * @return string The detector key for caching and identification.
     */
    public function get_key(): string {
        return 'legacy_tec_orphan';
    }

    /**
     * Get a description of what this detector does.
     *
     * @return string Description of the detector's purpose.
     */
    public function get_description(): string {
        return __('Detects attachments from legacy TEC post types (event, venue, organizer) that are no longer registered in WordPress', 'remove-unused-media-pro');
    }

    /**
     * Check if this detector should run.
     *
     * @return bool True if the detector should run, false otherwise.
     */
    public function should_run(): bool {
        // Check if premium license is valid
        if (!Premium_License_Manager::is_tec_orphan_filtering_enabled()) {
            Logger::debug('[Legacy_TEC_Orphan_Detector] Premium license not valid or TEC orphan filtering disabled.');
            return false;
        }

        // Check if any legacy post types exist in database but are not registered
        if (!$this->has_legacy_posts()) {
            Logger::debug('[Legacy_TEC_Orphan_Detector] No legacy TEC posts found in database.');
            return false;
        }

        return true;
    }

    /**
     * Detect all orphaned attachments from legacy TEC post types.
     *
     * @return array Array of attachment IDs that are orphaned.
     */
    public function detect_orphaned_attachments(): array {
        if (!$this->should_run()) {
            Logger::debug('[Legacy_TEC_Orphan_Detector] Detector should not run, returning empty array.');
            return [];
        }

        $start_time = microtime(true);
        $orphaned_attachment_ids = [];

        try {
            $query = $this->build_orphan_detection_query();
            Logger::debug('[Legacy_TEC_Orphan_Detector] Executing orphan detection query: ' . $query);

            $results = $this->wpdb->get_col($query);

            if ($results === null) {
                Logger::error('[Legacy_TEC_Orphan_Detector] Database error during orphan detection: ' . $this->wpdb->last_error);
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
                '[Legacy_TEC_Orphan_Detector] Found %d orphaned attachment(s) from legacy TEC post types in %.2f seconds.',
                $count,
                $duration
            ));

            if ($count > 0) {
                Logger::debug('[Legacy_TEC_Orphan_Detector] Orphaned attachment IDs: ' . implode(', ', array_slice($orphaned_attachment_ids, 0, 10)) . ($count > 10 ? '...' : ''));
            }

            // Log breakdown by post type for debugging
            $this->log_breakdown_by_post_type();
        } catch (\Exception $e) {
            Logger::error('[Legacy_TEC_Orphan_Detector] Exception during orphan detection: ' . $e->getMessage());
            return [];
        }

        return $orphaned_attachment_ids;
    }

    /**
     * Check if any legacy TEC posts exist in database.
     *
     * @return bool True if legacy posts exist, false otherwise.
     */
    private function has_legacy_posts(): bool {
        $post_types_placeholders = implode(',', array_fill(0, count($this->legacy_post_types), '%s'));

        $query = $this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->wpdb->posts} WHERE post_type IN ($post_types_placeholders)",
            ...$this->legacy_post_types
        );

        $count = $this->wpdb->get_var($query);

        Logger::debug('[Legacy_TEC_Orphan_Detector] Found ' . $count . ' legacy TEC posts in database.');

        return $count > 0;
    }

    /**
     * Build the SQL query to detect orphaned legacy TEC attachments.
     *
     * @return string The SQL query.
     */
    private function build_orphan_detection_query(): string {
        $posts_table = $this->wpdb->posts;
        $postmeta_table = $this->wpdb->postmeta;

        // Create placeholders for post types
        $post_types_placeholders = implode(',', array_fill(0, count($this->legacy_post_types), '%s'));

        // Query to find all attachments from legacy TEC post types
        // Since these post types are not registered in WordPress, 
        // ALL their attachments are considered orphaned
        $query = $this->wpdb->prepare("
            SELECT DISTINCT pm.meta_value as attachment_id
            FROM {$postmeta_table} pm
            JOIN {$posts_table} p ON pm.post_id = p.ID
            WHERE pm.meta_key IN ('_thumbnail_id', '_custom_field_image', '_event_image', '_venue_image')
            AND p.post_type IN ($post_types_placeholders)
            AND pm.meta_value REGEXP '^[0-9]+$'
            AND pm.meta_value > 0
            AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
        ", ...$this->legacy_post_types);

        return $query;
    }

    /**
     * Log breakdown of attachments by legacy post type for debugging.
     *
     * @return void
     */
    private function log_breakdown_by_post_type(): void {
        foreach ($this->legacy_post_types as $post_type) {
            // Only check if the post type is not registered
            if (post_type_exists($post_type)) {
                Logger::debug("[Legacy_TEC_Orphan_Detector] Post type '$post_type' is registered, skipping.");
                continue;
            }

            $query = $this->wpdb->prepare("
                SELECT COUNT(DISTINCT pm.meta_value) as attachment_count,
                       COUNT(DISTINCT p.ID) as post_count
                FROM {$this->wpdb->postmeta} pm
                JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
                WHERE pm.meta_key IN ('_thumbnail_id', '_custom_field_image', '_event_image', '_venue_image')
                AND p.post_type = %s
                AND pm.meta_value REGEXP '^[0-9]+$'
                AND pm.meta_value > 0
                AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
            ", $post_type);

            $result = $this->wpdb->get_row($query);

            if ($result) {
                Logger::debug(sprintf(
                    '[Legacy_TEC_Orphan_Detector] Post type "%s": %d posts with %d attachments',
                    $post_type,
                    $result->post_count,
                    $result->attachment_count
                ));
            }
        }
    }

    /**
     * Get the legacy post types handled by this detector.
     *
     * @return array Array of legacy post type names.
     */
    public function get_legacy_post_types(): array {
        return $this->legacy_post_types;
    }
}
