<?php

/**
 * Media Trash Manager for Remove Unused Media Pro
 *
 * Handles trashing, restoring, and permanent deletion of media files.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Database_Manager;

/**
 * Class Trash_Manager
 * 
 * Manages media trash system, allowing users to temporarily remove media without permanent deletion.
 */
class Trash_Manager {

    /**
     * Singleton instance of the class
     *
     * @var Trash_Manager
     */
    private static $instance = null;

    /**
     * The table name for trash items
     *
     * @var string
     */
    private $trash_table;

    /**
     * Gets the singleton instance of this class
     *
     * @return Trash_Manager The singleton instance
     */
    public static function get_instance() {
        // $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        // $caller = isset($backtrace[1]['file']) ? $backtrace[1]['file'] . ':' . $backtrace[1]['line'] : 'unknown';

        if (self::$instance === null) {
            self::$instance = new self();
        } else {
        }
        return self::$instance;
    }

    /**
     * Initialize the class
     */
    private function __construct() {
        global $wpdb;
        $this->trash_table = Database_Manager::get_safe_table_name('rump_trash_items');

        // Auto-create the table if it doesn't exist
        if (!self::tables_exist()) {
            self::create_tables();
        }
    }

    /**
     * Create trash tables if they don't exist
     * 
     * @return bool True if tables were created successfully
     */
    public static function create_tables(): bool {
        global $wpdb;
        $trash_table = Database_Manager::get_safe_table_name('rump_trash_items');

        $charset_collate = $wpdb->get_charset_collate();

        // Create trash items table
        $trash_sql = "CREATE TABLE {$trash_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            attachment_id bigint(20) unsigned NOT NULL,
            trashed_date datetime NOT NULL,
            original_post_data longtext NOT NULL,
            PRIMARY KEY  (id),
            KEY attachment_id (attachment_id)
        ) $charset_collate;";

        try {
            Database_Manager::create_table($trash_table, $trash_sql);
            return true;
        } catch (\LogicException $e) {
            Logger::error('Failed to create trash table: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check if trash table exists in the database
     *
     * @return bool True if table exists, false otherwise
     */
    public static function tables_exist(): bool {
        global $wpdb;
        $trash_table = Database_Manager::get_safe_table_name('rump_trash_items');
        return Database_Manager::table_exists($trash_table);
    }

    /**
     * Static method to ensure tables exist without creating an instance
     * 
     * @return bool True if tables exist or were created successfully
     */
    public static function ensure_tables_exist() {
        if (!self::tables_exist()) {
            return self::create_tables();
        }
        return true;
    }

    /**
     * Trash an attachment
     *
     * @param int $attachment_id Attachment ID to trash
     * @return bool Success or failure
     */
    public function trash_attachment($attachment_id) {
        // Get attachment data
        $attachment = get_post($attachment_id);
        if (!$attachment || $attachment->post_type !== 'attachment') {
            return false;
        }

        // Store in trash table
        global $wpdb;
        $inserted = $wpdb->insert(
            $this->trash_table,
            array(
                'attachment_id' => $attachment_id,
                'trashed_date' => current_time('mysql'),
                'original_post_data' => wp_json_encode($attachment)
            )
        );

        if (!$inserted) {
            return false;
        }

        // Set post status to 'trash'
        $updated = wp_update_post(array(
            'ID' => $attachment_id,
            'post_status' => 'trash'
        ));

        if (is_wp_error($updated)) {
            return false;
        }

        return true;
    }

    /**
     * Restore an attachment from trash
     *
     * @param int $attachment_id Attachment ID to restore
     * @return bool Success or failure
     */
    public function restore_attachment($attachment_id) {
        // Check if attachment exists
        $attachment = get_post($attachment_id);
        if (!$attachment) {
            return false;
        }

        // Update post status to 'inherit' (default for attachments)
        $updated = wp_update_post(array(
            'ID' => $attachment_id,
            'post_status' => 'inherit'
        ));

        if (is_wp_error($updated)) {
            return false;
        }

        // Remove from trash table
        global $wpdb;
        $deleted = $wpdb->delete(
            $this->trash_table,
            array('attachment_id' => $attachment_id)
        );

        if (!$deleted) {
        }

        return true;
    }

    /**
     * Bulk restore attachments from trash
     *
     * @param array $attachment_ids Array of attachment IDs to restore
     * @return array Results with 'success' and 'failed' counts
     */
    public function bulk_restore_attachments($attachment_ids) {
        if (empty($attachment_ids)) {
            return array(
                'success' => 0,
                'failed' => 0
            );
        }

        $success = 0;
        $failed = 0;

        foreach ($attachment_ids as $attachment_id) {
            $result = $this->restore_attachment($attachment_id);
            if ($result) {
                $success++;
            } else {
                $failed++;
            }
        }

        return array(
            'success' => $success,
            'failed' => $failed
        );
    }

    /**
     * Permanently delete an attachment from trash
     *
     * @param int $attachment_id Attachment ID to delete
     * @return bool Success or failure
     */
    public function delete_trashed_attachment($attachment_id) {
        // Check if attachment is in trash
        global $wpdb;
        $is_trashed = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->trash_table} WHERE attachment_id = %d",
            $attachment_id
        ));

        if (!$is_trashed) {
            return false;
        }

        // Delete the attachment permanently
        $deleted = wp_delete_attachment($attachment_id, true);

        if (!$deleted) {
            return false;
        }

        // Remove from trash table
        $wpdb->delete(
            $this->trash_table,
            array('attachment_id' => $attachment_id)
        );

        return true;
    }

    /**
     * Bulk delete attachments from trash
     *
     * @param array $attachment_ids Array of attachment IDs to delete
     * @return array Results with 'success' and 'failed' counts
     */
    public function bulk_delete_trashed_attachments($attachment_ids) {
        if (empty($attachment_ids)) {
            return array(
                'success' => 0,
                'failed' => 0
            );
        }

        $success = 0;
        $failed = 0;

        foreach ($attachment_ids as $attachment_id) {
            $result = $this->delete_trashed_attachment($attachment_id);
            if ($result) {
                $success++;
            } else {
                $failed++;
            }
        }

        return array(
            'success' => $success,
            'failed' => $failed
        );
    }

    /**
     * Empty trash completely
     *
     * @return array Results with 'success' and 'failed' counts
     */
    public function empty_trash() {
        global $wpdb;

        // Get all trashed attachments
        $trashed_items = $wpdb->get_col("SELECT attachment_id FROM {$this->trash_table}");

        if (empty($trashed_items)) {
            return array(
                'success' => 0,
                'failed' => 0
            );
        }

        return $this->bulk_delete_trashed_attachments($trashed_items);
    }

    /**
     * Empty trash for items older than specified days
     *
     * @param int $days Number of days
     * @return array Results with 'success' and 'failed' counts
     */
    public function empty_trash_older_than($days) {
        global $wpdb;

        $cutoff_date = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        // Get attachments trashed before cutoff date
        $trashed_items = $wpdb->get_col($wpdb->prepare(
            "SELECT attachment_id FROM {$this->trash_table} WHERE trashed_date < %s",
            $cutoff_date
        ));

        if (empty($trashed_items)) {
            return array(
                'success' => 0,
                'failed' => 0
            );
        }

        return $this->bulk_delete_trashed_attachments($trashed_items);
    }

    /**
     * Get all trashed items
     *
     * @param int $limit  Number of items to retrieve
     * @param int $offset Offset for pagination
     * @return array Array of trashed attachment data
     */
    public function get_trashed_items($limit = 20, $offset = 0) {
        global $wpdb;

        $query = "
            SELECT t.*, p.post_title, p.guid
            FROM {$this->trash_table} t
            LEFT JOIN {$wpdb->posts} p ON t.attachment_id = p.ID
            ORDER BY t.trashed_date DESC
        ";

        if ($limit > 0) {
            $query .= " LIMIT %d OFFSET %d";
            $items = $wpdb->get_results($wpdb->prepare($query, $limit, $offset));
        } else {
            $items = $wpdb->get_results($query);
        }

        return $items;
    }

    /**
     * Count all trashed items
     *
     * @return int Number of trashed items
     */
    public function count_trashed_items() {
        global $wpdb;

        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->trash_table}");
    }

    /**
     * Check if automatic trash cleanup should run
     * 
     * @return bool Whether cleanup should run
     */
    public function should_run_auto_cleanup() {
        $settings = Util::get_settings();
        $auto_empty_days = isset($settings['trash_auto_empty_days']) ? (int) $settings['trash_auto_empty_days'] : 30;

        // If auto empty is disabled (0), don't run cleanup
        if ($auto_empty_days <= 0) {
            return false;
        }

        // Check when we last ran cleanup
        $last_cleanup = get_option('rump_last_trash_cleanup');

        // If we've never run cleanup or it's been more than a day
        if (!$last_cleanup || (time() - $last_cleanup) > DAY_IN_SECONDS) {
            return true;
        }

        return false;
    }

    /**
     * Run automatic trash cleanup
     */
    public function run_auto_cleanup() {
        $settings = Util::get_settings();
        $auto_empty_days = isset($settings['trash_auto_empty_days']) ? (int) $settings['trash_auto_empty_days'] : 30;

        if ($auto_empty_days <= 0) {
            return;
        }

        $results = $this->empty_trash_older_than($auto_empty_days);

        if ($results['success'] > 0) {
        }

        // Update last cleanup time
        update_option('rump_last_trash_cleanup', time());
    }
}
