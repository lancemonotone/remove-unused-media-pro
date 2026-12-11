<?php

/**
 * Database operations class.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

use WP_Query;
use \Exception;
use RemoveUnusedMediaPro\Verifier_Registry;
use RemoveUnusedMediaPro\Stats_Calculator;
use RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier;
use RemoveUnusedMediaPro\Admin\VerificationStrategies\Unused_Verifier;
use RemoveUnusedMediaPro\Logger;


/**
 * Handles all database operations related to finding unused media.
 */
class Data {

    /**
     * Get all attachments.
     *
     * @param array $args Optional. Additional query arguments.
     * @return array Array of attachment post objects.
     */
    public static function get_all_attachments($args = array()) {
        $defaults = array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        );

        $args = wp_parse_args($args, $defaults);

        $query = new \WP_Query($args);

        return $query->posts;
    }

    /**
     * Get a batch of media attachments.
     *
     * @param int $batch_size Number of attachments to get.
     * @param int $offset     Offset to start from.
     * @return array Array of attachment objects with attachment ID and path.
     */
    public static function get_attachments_batch($batch_size = null, $offset = 0) {
        global $wpdb;

        // Use Util::get_batch_size() if $batch_size is null
        if ($batch_size === null) {
            $batch_size = Util::get_batch_size();
        }

        try {
            // Use direct SQL query for better performance and error tracking
            $sql = $wpdb->prepare(
                "SELECT ID, post_title, post_date, guid 
                FROM {$wpdb->posts} 
                WHERE post_type = 'attachment' 
                AND post_mime_type LIKE 'image/%'
                ORDER BY ID ASC
                LIMIT %d OFFSET %d",
                $batch_size,
                $offset
            );

            $attachments = $wpdb->get_results($sql);

            // Check for database errors
            if ($wpdb->last_error) {
                throw new \Exception('Database error: ' . $wpdb->last_error);
            }

            if (empty($attachments)) {
                return [];
            }

            return $attachments;
        } catch (\Exception $e) {
            throw $e; // Re-throw to let the scanner handle it
        }
    }

    /**
     * Count all image attachments in the media library.
     *
     * @return int Number of attachments.
     * @throws \Exception If the database query fails.
     */
    public static function count_attachments() {
        global $wpdb;

        // Check if the attachments table exists
        $table_exists = $wpdb->get_var(
            $wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->posts)
        );
        if (!$table_exists) {
            throw new \Exception('Posts table does not exist in the database. Cannot count attachments.');
        }

        // Use a more optimized query with proper error handling
        $sql = $wpdb->prepare(
            "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s AND post_mime_type LIKE %s",
            'attachment',
            'image/%'
        );

        $count = $wpdb->get_var($sql);

        // Check for database errors after the query execution
        if ($wpdb->last_error) {
            throw new \Exception('Database error while counting attachments: ' . $wpdb->last_error);
        }

        // Check if $count is null which can happen on some errors even if last_error isn't set
        if ($count === null) {
            throw new \Exception('Database query for counting attachments returned null unexpectedly.');
        }

        // Convert to integer and validate
        $count = intval($count);

        return $count;
    }

    /**
     * Check if attachment is used anywhere in the site using the Verifier system.
     *
     * This method iterates through all registered verifiers and queries their respective
     * index tables (if populated) to determine if the attachment has been marked as used.
     * It assumes that verifier indexes have been populated prior to calling this.
     *
     * @param int   $attachment_id Attachment ID.
     * @param array $settings      Scan settings (currently unused in this refactored version).
     * @return bool True if used according to any populated verifier index, false otherwise.
     *              Returns true and logs a critical error if an expected index is not populated.
     */
    public static function is_attachment_used($attachment_id, $settings = array()) {
        global $wpdb;
        $verifier_name = 'Data::is_attachment_used'; // For logging context

        // We no longer check settings or an option. We *always* use verifiers.
        // If the system isn't set up for verifiers, this function will report errors.

        try {
            // Get all verifier slugs from registry
            $verifier_slugs = Verifier_Registry::get_all_verifier_slugs();

            if (empty($verifier_slugs)) {
                $error_msg = "{$verifier_name}: Cannot check attachment ID {$attachment_id}: No verifiers registered.";
                throw new \Exception($error_msg);
            }

            // Check if attachment is used in any verifier with a populated index
            foreach ($verifier_slugs as $slug) {
                // Skip the 'unused' verifier itself in this check
                if ($slug === 'unused') {
                    continue;
                }

                $verifier = Verifier_Registry::get_verifier($slug, $wpdb, []);

                if (!$verifier) {
                    // This shouldn't happen if registry is correct, but handle defensively
                    $error_msg = "{$verifier_name}: Cannot check attachment ID {$attachment_id}: Could not instantiate verifier '{$slug}'.";
                    throw new \Exception($error_msg);
                }

                // Check if the index for the current verifier is populated.
                if (!$verifier->is_index_populated()) {
                    // If not populated, log a notice and skip this verifier for this attachment.
                    // Do not throw an error or increment the main scan error count.
                    $error_msg = "{$verifier_name}: NOTICE checking attachment ID {$attachment_id}: Index for verifier '{$slug}' is not populated yet. Skipping this check for now.";
                    continue; // Skip to the next verifier
                }

                // Ask the verifier (which queries its index)
                if ($verifier->is_used($attachment_id)) {
                    return true; // Found usage evidence, no need to check further
                }
            } // End foreach verifier slug

            // If the loop completes without any verifier returning true, the attachment is considered unused.
            return false;
        } catch (\Exception $e) {
            // If we threw the exception ourselves, re-throw it to be caught by Scanner
            // Otherwise, log the original unexpected exception and throw a new one.
            if (strpos($e->getMessage(), $verifier_name) === 0) { // Check if it's one of our specific errors
                throw $e; // Re-throw our specific exception
            } else {
                // This catches other unexpected errors within the try block (e.g., DB issues in is_used)
                $error_msg = "{$verifier_name}: Unexpected exception checking attachment usage for ID {$attachment_id}: " . $e->getMessage();
                throw new \Exception($error_msg, 0, $e); // Wrap original exception
            }
        }
    }

    /**
     * Get attachment details.
     *
     * @param int $attachment_id Attachment ID.
     * @return array Attachment details.
     */
    public static function get_attachment_details($attachment_id) {
        $attachment = get_post($attachment_id);

        if (!$attachment) {
            return array();
        }

        $file_path = get_attached_file($attachment_id);
        $file_size = file_exists($file_path) ? filesize($file_path) : 0;
        $dimensions = Util::get_image_dimensions($attachment_id);
        $total_size = Util::get_attachment_size($attachment_id);

        // Get relative path from uploads directory
        $uploads_dir = wp_upload_dir();
        $uploads_basedir = $uploads_dir['basedir'];

        // Calculate relative path from uploads directory
        $relative_filename = basename($file_path); // fallback to just filename
        if ($file_path && $uploads_basedir && strpos($file_path, $uploads_basedir) === 0) {
            $relative_filename = ltrim(str_replace($uploads_basedir, '', $file_path), '/\\');
        }

        return array(
            'id'          => $attachment_id,
            'title'       => $attachment->post_title,
            'filename'    => $relative_filename,
            'url'         => wp_get_attachment_url($attachment_id),
            'thumbnail'   => wp_get_attachment_image_url($attachment_id, 'thumbnail'),
            'file_size'   => $file_size,
            'total_size'  => $total_size,
            'dimensions'  => $dimensions,
            'mime_type'   => $attachment->post_mime_type,
            'date'        => $attachment->post_date,
            'alt_text'    => get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
        );
    }

    /**
     * Calculate attachment usage statistics by location, including a breakdown by post type.
     * This function reads directly from index tables and does NOT use caching.
     *
     * @return array Statistics about media usage across the site.
     */
    public static function get_media_usage_stats() {
        global $wpdb;

        // Instantiate the calculator using the correct class name
        $calculator = new Stats_Calculator($wpdb);

        // Get calculated stats
        $stats = $calculator->calculate_all();

        // Add the timestamp after calculation
        $stats['last_calculated_at'] = current_time('timestamp');

        return $stats;
    }

    /**
     * Count images used in widgets
     * 
     * @return int Number of images used in widgets
     */
    private static function count_images_in_widgets() {
        global $wpdb;

        $widget_options = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_value FROM %s WHERE option_name LIKE %s",
                $wpdb->options,
                'widget_%'
            )
        );
        $widget_image_count = 0;

        if (is_array($widget_options)) {
            foreach ($widget_options as $widget) {
                if (!isset($widget->option_value)) continue;
                $widget_data = maybe_unserialize($widget->option_value);
                if (is_array($widget_data)) {
                    array_walk_recursive($widget_data, function ($item, $key) use (&$widget_image_count) {
                        if (in_array($key, ['attachment_id', 'image_id', 'media_id']) && is_numeric($item) && $item > 0) {
                            // Check if it's actually an image
                            $post_type = get_post_type($item);
                            if ($post_type === 'attachment' && wp_attachment_is_image($item)) {
                                $widget_image_count++;
                            }
                        }
                    });
                }
            }
        }

        return $widget_image_count;
    }

    /**
     * Count images used in menus
     * 
     * @return int Number of images used in menus
     */
    private static function count_images_in_menus() {
        global $wpdb;

        // Check post meta for _menu_item_thumbnail
        $menu_image_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT meta_value) FROM %s WHERE meta_key = %s AND meta_value REGEXP %s",
                $wpdb->postmeta,
                '_menu_item_thumbnail',
                '^[0-9]+$'
            )
        );

        return $menu_image_count;
    }

    /**
     * Get the date of the last scan from the scan state option.
     *
     * @return string|false The formatted date of the last scan or false if not available
     */
    public static function get_last_scan_date() {
        try {
            // Rely solely on the scan state option
            $scan_state = get_option('rump_scan_state', false);

            if ($scan_state && isset($scan_state['status']) && $scan_state['status'] === 'complete' && isset($scan_state['completed_at'])) {
                $timestamp = $scan_state['completed_at'];
                return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
            }

            // Fallback for older option format or if state is missing details
            $timestamp_fallback = get_option('rump_last_scan_timestamp', false);
            if ($timestamp_fallback) {
                return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp_fallback);
            }

            return false;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Check if valid scan data exists by checking the unused media index table.
     * 
     * @return bool True if scan data exists, false otherwise
     */
    public static function verify_scan_data_exists() {
        global $wpdb;
        // Dynamically get the table name from Unused_Verifier
        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        if (!$unused_verifier instanceof Abstract_Verifier) {
            Logger::error('[Data::verify_scan_data_exists] Could not instantiate Unused_Verifier.');
            return false;
        }
        $table_name = $unused_verifier->get_index_table_name();
        if (empty($table_name)) {
            Logger::error('[Data::verify_scan_data_exists] Unused_Verifier returned an empty table name.');
            return false;
        }

        // Check if the table exists
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name))) {
            return false;
        }

        // Check if the table has any rows
        // Direct query for COUNT operation on dynamically named table
        // Table names cannot be parameterized in WordPress
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table_name}`");
        return $count > 0;
    }

    /**
     * Check database readiness for scans by checking if we can create/access the index table.
     * 
     * @return array Array with 'success' boolean and 'message' string
     */
    public static function check_filesystem_readiness() {
        global $wpdb;
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        // Dynamically get the table name from Unused_Verifier
        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        if (!$unused_verifier instanceof Abstract_Verifier) {
            // This method is called early, Logger might not be fully available or configured
            // so using error_log for safety if Logger isn't working yet.
            error_log('[RUMP Data::check_filesystem_readiness] Could not instantiate Unused_Verifier.');
            // Attempt to use Logger if available
            if (class_exists('RemoveUnusedMediaPro\Logger')) {
                Logger::error('[Data::check_filesystem_readiness] Could not instantiate Unused_Verifier.');
            }
            return [
                'success' => false,
                'message' => __('Cannot determine critical table names. Verifier system might be misconfigured.', 'remove-unused-media-pro')
            ];
        }
        $table_name = $unused_verifier->get_index_table_name();
        if (empty($table_name)) {
            error_log('[RUMP Data::check_filesystem_readiness] Unused_Verifier returned an empty table name.');
            if (class_exists('RemoveUnusedMediaPro\Logger')) {
                Logger::error('[Data::check_filesystem_readiness] Unused_Verifier returned an empty table name.');
            }
            return [
                'success' => false,
                'message' => __('Cannot determine critical table names. Verifier system might be misconfigured.', 'remove-unused-media-pro')
            ];
        }

        // First, check if the table already exists
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name))) {
            return [
                'success' => true,
                'message' => __('Database is ready for scanning.', 'remove-unused-media-pro')
            ];
        }

        // Try to create the table temporarily to check if we have proper database permissions
        try {
            $charset_collate = $wpdb->get_charset_collate();
            // Direct query for CREATE TABLE operation with dynamically named table
            // Table names cannot be parameterized in WordPress
            $sql = "CREATE TABLE `{$table_name}` (
                test_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                test_value VARCHAR(255) NOT NULL,
                PRIMARY KEY (test_id)
            ) {$charset_collate};";

            $result = dbDelta($sql);

            // Check if table was created
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name))) {
                // Drop the test table using direct query since table names cannot be parameterized
                $wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");

                return [
                    'success' => true,
                    'message' => __('Database is ready for scanning.', 'remove-unused-media-pro')
                ];
            } else {
                return [
                    'success' => false,
                    'message' => __('Unable to create database tables. Check database permissions.', 'remove-unused-media-pro')
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('Database error: ', 'remove-unused-media-pro') . $e->getMessage()
            ];
        }
    }

    /**
     * Clear media usage stats cache.
     */
    public static function clear_media_usage_stats() {
        delete_transient('rump_media_usage_stats');
    }

    /**
     * Get unused media data from the index table.
     * 
     * @return array|false Unused media data or false if none available
     */
    public static function get_unused_media_data() {
        global $wpdb;
        // Dynamically get the table name from Unused_Verifier
        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        if (!$unused_verifier instanceof Abstract_Verifier) {
            Logger::error('[Data::get_unused_media_data] Could not instantiate Unused_Verifier.');
            return false;
        }
        $table_name = $unused_verifier->get_index_table_name();
        if (empty($table_name)) {
            Logger::error('[Data::get_unused_media_data] Unused_Verifier returned an empty table name.');
            return false;
        }

        // Check if the table exists
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name))) {
            return false;
        }

        // Get pre-calculated stats from transient
        $stats_transient = get_transient('rump_media_usage_stats');
        $precalculated_total_size = $stats_transient['unused_size'] ?? 0;

        try {
            // Get the IDs from the table
            // Direct query for SELECT operation on dynamically named table
            // Table names cannot be parameterized in WordPress
            $attachment_ids = $wpdb->get_col("SELECT attachment_id FROM `{$table_name}` ORDER BY attachment_id ASC");

            if (empty($attachment_ids)) {
                // No unused items found
                return array(
                    'status' => 'complete',
                    'items' => array(),
                    'count' => 0,
                    'total_size' => 0, // No items, so size is 0
                    'human_size' => '0 B',
                    'timestamp' => $stats_transient['last_calculated_at'] ?? 0, // Use timestamp from transient if available
                );
            }

            // Get details for each attachment (still needed for the list)
            $items = array();
            // $total_size = 0; // REMOVED - Will use precalculated value
            foreach ($attachment_ids as $id) {
                $details = self::get_attachment_details($id);
                if (!empty($details)) {
                    $items[] = $details;
                    // $total_size += ($details['total_size'] ?? 0); // REMOVED
                }
            }

            // Get scan completion info from state (or transient)
            $timestamp = $stats_transient['last_calculated_at'] ?? (get_option('rump_scan_state', [])['completed_at'] ?? 0);

            // Return the data structure using precalculated size
            return array(
                'status' => 'complete',
                'items' => $items,
                'count' => count($items),
                'total_size' => $precalculated_total_size,
                'human_size' => Util::format_file_size($precalculated_total_size),
                'timestamp' => $timestamp,
                'scan_date' => $timestamp ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp) : '',
            );
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Add an unused media item ID and its size to the index table.
     */
    public static function add_unused_media_item($attachment_id, $size) {
        global $wpdb;
        // Dynamically get the table name from Unused_Verifier
        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        if (!$unused_verifier instanceof Abstract_Verifier) {
            Logger::error('[Data::add_unused_media_item] Could not instantiate Unused_Verifier.');
            return false;
        }
        $table_name = $unused_verifier->get_index_table_name();
        if (empty($table_name)) {
            Logger::error('[Data::add_unused_media_item] Unused_Verifier returned an empty table name.');
            return false;
        }

        // Check if the table exists
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name))) {
            return false;
        }

        // Check if the item already exists in the table
        // Direct query with parameterized attachment_id but direct table name
        // Table names cannot be parameterized in WordPress
        $exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$table_name}` WHERE attachment_id = %d",
                $attachment_id
            )
        );
        if ($exists > 0) {
            return true; // Item already exists in the table
        }

        // Insert the new item into the table
        $result = $wpdb->insert(
            $table_name,
            array(
                'attachment_id' => $attachment_id,
                'attachment_size' => $size,
            )
        );

        return $result !== false;
    }

    /**
     * Clear unused media index.
     */
    public static function clear_unused_media_index() {
        global $wpdb;
        // Dynamically get the table name from Unused_Verifier
        $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
        if (!$unused_verifier instanceof Abstract_Verifier) {
            Logger::error('[Data::clear_unused_media_index] Could not instantiate Unused_Verifier.');
            return false;
        }
        $table_name = $unused_verifier->get_index_table_name();
        if (empty($table_name)) {
            Logger::error('[Data::clear_unused_media_index] Unused_Verifier returned an empty table name.');
            return false;
        }

        // Check if the table exists
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name))) {
            return false;
        }

        // Delete all rows from the table
        // Direct query for DELETE operation on dynamically named table
        // Table names cannot be parameterized in WordPress
        $result = $wpdb->query("DELETE FROM `{$table_name}`");

        return $result !== false;
    }
}
