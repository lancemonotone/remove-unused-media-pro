<?php

/**
 * Cleaner class for the plugin.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro\Admin;

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Data;
use RemoveUnusedMediaPro\Backup_Manager;
use RemoveUnusedMediaPro\Trash_Manager;

/**
 * Cleaner class to handle deletion of unused media.
 */
class Cleaner {

    /**
     * Singleton instance of the class
     *
     * @var Cleaner
     */
    private static $instance = null;

    /**
     * Gets the singleton instance of this class
     *
     * @return Cleaner The singleton instance
     */
    public static function get_instance(): self {
        // Debugging
        // $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        // $caller = isset($backtrace[1]['file']) ? $backtrace[1]['file'] . ':' . $backtrace[1]['line'] : 'unknown';

        if (self::$instance === null) {
            self::$instance = new self();
        } else {
        }
        return self::$instance;
    }

    /**
     * Private constructor for singleton pattern
     */
    private function __construct() {
        // No initialization needed
    }

    /**
     * Delete unused media via AJAX.
     *
     * @param array $attachment_ids Array of attachment IDs to delete.
     */
    public function delete_unused_media(array $attachment_ids): void {
        if (empty($attachment_ids)) {
            wp_send_json_error(array('message' => __('No attachments selected for deletion.', 'remove-unused-media-pro')));
        }

        // Check permissions
        if (!Util::current_user_can_manage()) {
            wp_send_json_error(array('message' => __('You do not have sufficient permissions to perform this action.', 'remove-unused-media-pro')));
        }

        // Get scan results
        $results = get_transient('remove_unused_media_pro_scan_results');

        if (!$results) {
            wp_send_json_error(array('message' => __('No scan results found. Please run a scan first.', 'remove-unused-media-pro')));
        }

        // Get settings
        $settings = Util::get_settings();

        // Check if we need to create a backup
        if (!empty($settings['backup_before_delete'])) {
            $backup_manager = Backup_Manager::get_instance();
            $this->backup_attachments($attachment_ids);
        }

        // Delete or trash attachments
        $deleted = 0;
        $failed = 0;
        $size_freed = 0;
        $use_trash = !empty($settings['move_to_trash']);
        $trash_manager = null;
        $successfully_processed_ids = [];

        if ($use_trash) {
            $trash_manager = Trash_Manager::get_instance();
        }

        foreach ($attachment_ids as $attachment_id) {
            // Get attachment details before deletion
            $attachment = get_post($attachment_id);

            if (!$attachment) {
                $failed++;
                continue;
            }

            // Get file size
            $file_size = Util::get_attachment_size($attachment_id);

            // Delete or trash the attachment
            $result = false;

            if ($use_trash) {
                $result = $trash_manager->trash_attachment($attachment_id);
            } else {
                $result = wp_delete_attachment($attachment_id, true);
            }

            if ($result) {
                $deleted++;
                $successfully_processed_ids[] = $attachment_id;

                // Only count size freed if actually deleted
                if (!$use_trash) {
                    $size_freed += $file_size;
                }
            } else {
                $failed++;
            }
        }

        // Update the scan results to remove deleted attachments
        if ($deleted > 0) {
            $updated_unused = array();

            foreach ($results['unused'] as $item) {
                if (!in_array($item['id'], $attachment_ids)) {
                    $updated_unused[] = $item;
                }
            }

            $results['unused'] = $updated_unused;
            set_transient('remove_unused_media_pro_scan_results', $results, DAY_IN_SECONDS);
        }

        // Send response
        $message = $use_trash ?
            sprintf(
                __('Moved %d attachments to trash. %d failed.', 'remove-unused-media-pro'),
                $deleted,
                $failed
            ) :
            sprintf(
                __('Deleted %d attachments (%s freed). %d failed.', 'remove-unused-media-pro'),
                $deleted,
                Util::format_file_size($size_freed),
                $failed
            );

        $response_data = array(
            'deleted' => $deleted,
            'failed' => $failed,
            'processed_ids' => $successfully_processed_ids,
            'size_freed' => $size_freed,
            'human_size' => Util::format_file_size($size_freed),
            'message' => $message,
            'used_trash' => $use_trash
        );

        // Apply filter to allow modification of response data (e.g., for pagination)
        $response_data = apply_filters('rump_delete_response_data', $response_data);

        wp_send_json_success($response_data);
    }

    /**
     * Delete a single attachment
     *
     * @param int $attachment_id The ID of the attachment to delete.
     */
    public function delete_single_media(int $attachment_id): void {
        if (empty($attachment_id)) {
            wp_send_json_error(array('message' => __('Invalid attachment ID.', 'remove-unused-media-pro')));
        }

        $attachment = get_post($attachment_id);

        if (!$attachment || $attachment->post_type !== 'attachment') {
            wp_send_json_error(array('message' => __('Invalid attachment.', 'remove-unused-media-pro')));
        }

        // Check permissions
        if (!Util::current_user_can_manage()) {
            wp_send_json_error(array('message' => __('You do not have permission to delete attachments.', 'remove-unused-media-pro')));
        }

        // Get settings
        $settings = Util::get_settings();
        $use_trash = !empty($settings['move_to_trash']);
        $create_backup = !empty($settings['backup_before_delete']);

        // Create backup if enabled
        if ($create_backup) {
            $backup_manager = Backup_Manager::get_instance();
            $this->backup_attachments(array($attachment_id));
        }

        // Delete or trash attachment
        $result = false;
        if ($use_trash) {
            $trash_manager = Trash_Manager::get_instance();
            $result = $trash_manager->trash_attachment($attachment_id);
        } else {
            $result = wp_delete_attachment($attachment_id, true);
        }

        if ($result) {
            // Clear the media usage stats transient
            Data::clear_media_usage_stats();

            $response_data = array(
                'message' => sprintf(
                    __('Successfully %s attachment.', 'remove-unused-media-pro'),
                    $use_trash ? 'moved to trash' : 'deleted'
                ),
                'deleted' => 1,
                'processed_ids' => array($attachment_id),
                'used_trash' => $use_trash
            );

            // Apply filter to allow modification of response data (e.g., for pagination)
            $response_data = apply_filters('rump_delete_single_response_data', $response_data);

            wp_send_json_success($response_data);
        } else {
            wp_send_json_error(array(
                'message' => sprintf(
                    __('Failed to %s attachment.', 'remove-unused-media-pro'),
                    $use_trash ? 'move to trash' : 'delete'
                )
            ));
        }
    }

    /**
     * Create backup of attachments before deletion.
     *
     * @param array $attachment_ids Array of attachment IDs.
     * @return bool True on success, false on failure.
     */
    private function backup_attachments(array $attachment_ids): bool {
        if (empty($attachment_ids)) {
            return false;
        }

        // Get plugin settings
        $settings = Util::get_settings();
        $create_sql_backup = !empty($settings['sql_backup']);

        // Create backup directory
        $upload_dir = wp_upload_dir();
        $backup_dir = $upload_dir['basedir'] . '/rump-backups';

        if (!file_exists($backup_dir)) {
            wp_mkdir_p($backup_dir);

            // Create .htaccess to protect directory
            $htaccess = "# Disable directory browsing\nOptions -Indexes\n\n# Deny access to all files\n<FilesMatch \".*\">\nOrder Allow,Deny\nDeny from all\n</FilesMatch>";
            file_put_contents($backup_dir . '/.htaccess', $htaccess);
        }

        // Create a timestamped backup directory
        $timestamp = date('Y-m-d-H-i-s');
        $backup_subdir = $backup_dir . '/' . $timestamp;
        wp_mkdir_p($backup_subdir);

        // Create log file
        $log_file = $backup_subdir . '/backup-log.txt';
        $log_content = "Backup created on " . date('Y-m-d H:i:s') . "\n";
        $log_content .= "Number of attachments: " . count($attachment_ids) . "\n\n";
        file_put_contents($log_file, $log_content);

        // Create SQL backup if enabled
        $backup_id = null;
        if ($create_sql_backup) {
            $backup_manager = Backup_Manager::get_instance();
            $backup_id = $backup_manager->create_backup_session($attachment_ids);

            if ($backup_id) {
                $log_content .= "SQL Backup ID: {$backup_id}\n\n";
                file_put_contents($log_file, $log_content);
            } else {
            }
        }

        // Copy files
        $success = true;

        foreach ($attachment_ids as $attachment_id) {
            $attachment = get_post($attachment_id);

            if (!$attachment) {
                continue;
            }

            // Get attachment paths
            $file_paths = Util::get_attachment_file_paths($attachment_id);

            // Log the attachment details
            $log_entry = "ID: {$attachment_id}\n";
            $log_entry .= "Title: {$attachment->post_title}\n";
            $log_entry .= "Files:\n";

            // Copy each file
            foreach ($file_paths as $path) {
                if (file_exists($path)) {
                    $filename = basename($path);
                    $attachment_backup_dir = $backup_subdir . '/' . $attachment_id;

                    if (!file_exists($attachment_backup_dir)) {
                        wp_mkdir_p($attachment_backup_dir);
                    }

                    $destination = $attachment_backup_dir . '/' . $filename;
                    $copy_result = copy($path, $destination);

                    if ($copy_result) {
                        $log_entry .= "  - {$filename} [BACKED UP]\n";

                        // Record the backup in the SQL backup system if enabled
                        if ($create_sql_backup && $backup_id) {
                            $backup_manager->record_attachment_backup(
                                $backup_id,
                                $attachment_id,
                                $path,
                                $destination
                            );
                        }
                    } else {
                        $log_entry .= "  - {$filename} [FAILED]\n";
                        $success = false;
                    }
                } else {
                    $log_entry .= "  - " . basename($path) . " [NOT FOUND]\n";
                }
            }

            // Add metadata
            $metadata = wp_get_attachment_metadata($attachment_id);
            if ($metadata) {
                $attachment_backup_dir = $backup_subdir . '/' . $attachment_id;
                file_put_contents($attachment_backup_dir . '/metadata.json', json_encode($metadata, JSON_PRETTY_PRINT));
                $log_entry .= "  - metadata.json [SAVED]\n";
            }

            $log_entry .= "\n";
            file_put_contents($log_file, $log_entry, FILE_APPEND);
        }

        return $success;
    }
}
