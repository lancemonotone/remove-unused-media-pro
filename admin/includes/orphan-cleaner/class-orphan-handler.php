<?php

/**
 * Orphan Image Cleaner AJAX Handler Class
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\OrphanCleaner
 */

namespace RemoveUnusedMediaPro\Admin\Includes\OrphanCleaner;

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Premium_License_Manager;
use RemoveUnusedMediaPro\Includes\OrphanCleaner\Orphan_Scanner;
use RemoveUnusedMediaPro\Includes\OrphanCleaner\Orphan_File_Manager;
use WP_Error;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Handles AJAX requests related to the Orphan Image Cleaner functionality.
 */
class OrphanHandler {

    /**
     * Constructor.
     */
    public function __construct() {
        // Hooks are registered via the register_ajax_hooks method called from the Admin class
    }

    /**
     * Register AJAX hooks for the orphan cleaner actions.
     */
    public function register_ajax_hooks(): void {
        add_action('wp_ajax_rump_orphan_scan', [$this, 'handle_orphan_scan']);
        add_action('wp_ajax_rump_orphan_scan_chunked_init', [$this, 'handle_orphan_scan_chunked_init']);
        add_action('wp_ajax_rump_orphan_scan_chunked_continue', [$this, 'handle_orphan_scan_chunked_continue']);
        add_action('wp_ajax_rump_orphan_scan_chunked_cancel', [$this, 'handle_orphan_scan_chunked_cancel']);
        add_action('wp_ajax_rump_orphan_progress', [$this, 'handle_orphan_progress']);
        add_action('wp_ajax_rump_orphan_cleanup', [$this, 'handle_orphan_cleanup']);
        add_action('wp_ajax_rump_orphan_cleanup_chunked_init', [$this, 'handle_orphan_cleanup_chunked_init']);
        add_action('wp_ajax_rump_orphan_cleanup_chunked_continue', [$this, 'handle_orphan_cleanup_chunked_continue']);
        add_action('wp_ajax_rump_orphan_cleanup_chunked_cancel', [$this, 'handle_orphan_cleanup_chunked_cancel']);
        add_action('wp_ajax_rump_orphan_cleanup_permanent', [$this, 'handle_orphan_cleanup_permanent']);
        add_action('wp_ajax_rump_orphan_cleanup_permanent_chunked_init', [$this, 'handle_orphan_cleanup_permanent_chunked_init']);
        add_action('wp_ajax_rump_orphan_cleanup_permanent_chunked_continue', [$this, 'handle_orphan_cleanup_permanent_chunked_continue']);
        add_action('wp_ajax_rump_orphan_restore', [$this, 'handle_orphan_restore']);
        add_action('wp_ajax_rump_orphan_restore_chunked_init', [$this, 'handle_orphan_restore_chunked_init']);
        add_action('wp_ajax_rump_orphan_restore_chunked_continue', [$this, 'handle_orphan_restore_chunked_continue']);
        add_action('wp_ajax_rump_orphan_restore_chunked_cancel', [$this, 'handle_orphan_restore_chunked_cancel']);
        add_action('wp_ajax_rump_orphan_restore_and_delete', [$this, 'handle_orphan_restore_and_delete']);
        add_action('wp_ajax_rump_orphan_get_backups', [$this, 'handle_orphan_get_backups']);
        add_action('wp_ajax_rump_orphan_get_results', [$this, 'handle_orphan_get_results']);
        add_action('wp_ajax_rump_orphan_delete_backup', [$this, 'handle_orphan_delete_backup']);
    }

    /**
     * Shared AJAX validation (nonce, permissions, premium license).
     *
     * @param string $nonce_action The expected nonce action name.
     * @return bool|WP_Error True if validation passes, WP_Error otherwise.
     */
    private function validate_ajax_request(string $nonce_action = 'rump_nonce'): bool|WP_Error {
        // Premium license check FIRST
        if (!Premium_License_Manager::is_premium_enabled()) {
            return new WP_Error('premium_required', __('Premium license required.', 'remove-unused-media-pro'));
        }

        // Permission Check
        if (!Util::current_user_can_manage()) {
            return new WP_Error('permission_denied', __('You do not have sufficient permissions.', 'remove-unused-media-pro'));
        }

        // Nonce Check
        $nonce = $_POST['nonce'] ?? '';
        if (empty($nonce) || !wp_verify_nonce(sanitize_text_field($nonce), $nonce_action)) {
            return new WP_Error('nonce_invalid', __('Security check failed.', 'remove-unused-media-pro'));
        }

        return true;
    }

    /**
     * Handle AJAX request to scan for orphaned image files.
     */
    public function handle_orphan_scan(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Starting orphan scan');

            // Get dry run parameter
            $dry_run = isset($_POST['dry_run']) && $_POST['dry_run'] === 'true';

            // Initialize PHP scanner
            $scanner = new Orphan_Scanner();
            $results = $scanner->scan($dry_run);

            wp_send_json_success([
                'message' => sprintf(
                    __('Found %d orphaned files (%s total)', 'remove-unused-media-pro'),
                    count($results['orphaned_files']),
                    size_format($results['total_size'])
                ),
                'orphaned_files' => $results['orphaned_files'],
                'total_scanned' => $results['total_scanned'],
                'total_size' => $results['total_size'],
                'duration' => $results['duration']
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Scan failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to initialize chunked orphan scan.
     */
    public function handle_orphan_scan_chunked_init(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Initializing chunked orphan scan');

            // Get dry run parameter
            $dry_run = isset($_POST['dry_run']) && $_POST['dry_run'] === 'true';

            // Initialize PHP scanner
            $scanner = new Orphan_Scanner();
            $scan_state = $scanner->initialize_scan($dry_run);

            wp_send_json_success([
                'message' => sprintf(
                    __('Scan initialized. Found %d directories to process.', 'remove-unused-media-pro'),
                    $scan_state['total_directories']
                ),
                'scan_state' => [
                    'status' => $scan_state['status'],
                    'total_directories' => $scan_state['total_directories'],
                    'processed_directories' => $scan_state['processed_directories'],
                    'total_files_scanned' => $scan_state['total_files_scanned'],
                    'orphaned_files_count' => count($scan_state['orphaned_files']),
                    'total_orphaned_size' => $scan_state['total_orphaned_size'],
                    'start_time' => $scan_state['start_time']
                ]
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked scan initialization failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to continue chunked orphan scan.
     */
    public function handle_orphan_scan_chunked_continue(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Continuing chunked orphan scan');

            $scanner = new Orphan_Scanner();
            $result = $scanner->process_chunk();

            if (isset($result['error'])) {
                wp_send_json_error(['message' => $result['error']]);
                return;
            }

            $response_data = [
                'status' => $result['status'],
                'processed_directories' => $result['processed_directories'],
                'total_directories' => $result['total_directories'],
                'total_files_scanned' => $result['total_files_scanned'],
                'orphaned_files_count' => $result['orphaned_files_count'],
                'total_orphaned_size' => $result['total_orphaned_size'],
                'chunk_files_processed' => $result['chunk_files_processed'],
                'chunk_orphans_found' => $result['chunk_orphans_found'],
                'error_count' => $result['error_count'],
                'duration' => $result['duration'],
                'performance_metrics' => $result['performance_metrics'] ?? null
            ];

            if ($result['status'] === 'complete') {
                $response_data['message'] = sprintf(
                    __('Scan completed! Found %d orphaned files (%s total) in %d directories.', 'remove-unused-media-pro'),
                    $result['orphaned_files_count'],
                    size_format($result['total_orphaned_size']),
                    $result['total_directories']
                );
            } else {
                $response_data['message'] = sprintf(
                    __('Processing... %d/%d directories (%d files in this chunk, %s total scanned)', 'remove-unused-media-pro'),
                    $result['processed_directories'],
                    $result['total_directories'],
                    $result['chunk_files_processed'],
                    number_format($result['total_files_scanned'])
                );
            }

            wp_send_json_success($response_data);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked scan continuation failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to cancel chunked orphan scan.
     */
    public function handle_orphan_scan_chunked_cancel(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Cancelling chunked orphan scan');

            $scanner = new Orphan_Scanner();
            $success = $scanner->cancel_scan();

            if ($success) {
                wp_send_json_success([
                    'message' => __('Scan cancelled successfully.', 'remove-unused-media-pro')
                ]);
            } else {
                wp_send_json_error([
                    'message' => __('No active scan found to cancel.', 'remove-unused-media-pro')
                ]);
            }
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked scan cancellation failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to get orphan scan progress.
     */
    public function handle_orphan_progress(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        $file_manager = new Orphan_File_Manager();

        // Check for chunked scan progress first
        $scanner = new Orphan_Scanner();
        $scan_state = $scanner->get_scan_state();

        if ($scan_state && in_array($scan_state['status'], ['scanning', 'complete', 'cancelled'])) {
            // Return chunked scan progress
            wp_send_json_success([
                'type' => 'scan',
                'status' => $scan_state['status'],
                'processed_directories' => $scan_state['processed_directories'],
                'total_directories' => $scan_state['total_directories'],
                'orphaned_files' => count($scan_state['orphaned_files'] ?? []),
                'current_directory' => $scan_state['current_directory'] ?? '',
                'last_updated' => $scan_state['last_updated'],
                'duration' => time() - $scan_state['start_time'],
                'completed_at' => $scan_state['completed_at'] ?? null
            ]);
        }

        // Check for chunked cleanup progress
        $cleanup_state = $file_manager->get_cleanup_state();

        if ($cleanup_state && in_array($cleanup_state['status'], ['cleaning', 'complete', 'cancelled'])) {
            // Return chunked cleanup progress
            wp_send_json_success([
                'type' => 'cleanup',
                'status' => $cleanup_state['status'],
                'processed_files' => $cleanup_state['processed_files'],
                'total_files' => $cleanup_state['total_files'],
                'deleted_count' => $cleanup_state['deleted_count'],
                'backed_up_count' => $cleanup_state['backed_up_count'],
                'permanent' => $cleanup_state['permanent'],
                'error_count' => $cleanup_state['error_count'],
                'last_updated' => $cleanup_state['last_updated'],
                'duration' => time() - $cleanup_state['start_time'],
                'completed_at' => $cleanup_state['completed_at'] ?? null,
                'backup_zip' => $cleanup_state['backup_zip'] ?? null,
                'backup_created' => $cleanup_state['backup_created'] ?? false
            ]);
        }

        // Check for chunked restore progress
        $restore_state = $file_manager->get_restore_state();

        if ($restore_state && in_array($restore_state['status'], ['restoring', 'complete', 'cancelled'])) {
            // Return chunked restore progress
            wp_send_json_success([
                'type' => 'restore',
                'status' => $restore_state['status'],
                'processed_files' => $restore_state['processed_files'],
                'total_files' => $restore_state['total_files'],
                'restored_count' => $restore_state['restored_count'],
                'backup_name' => $restore_state['backup_name'],
                'error_count' => $restore_state['error_count'],
                'last_updated' => $restore_state['last_updated'],
                'duration' => time() - $restore_state['start_time'],
                'completed_at' => $restore_state['completed_at'] ?? null
            ]);
        }

        // Legacy transient-based progress for backward compatibility
        $progress = get_transient('rump_orphan_scan_progress');
        if ($progress !== false) {
            wp_send_json_success([
                'type' => 'legacy',
                'status' => $progress['status'] ?? 'scanning',
                'message' => $progress['message'] ?? 'Processing...',
                'current' => $progress['current'] ?? 0,
                'total' => $progress['total'] ?? 0,
                'details' => $progress['details'] ?? ''
            ]);
        }

        // No active operations found
        wp_send_json_success([
            'type' => 'none',
            'status' => 'idle',
            'message' => 'No active operations'
        ]);
    }

    /**
     * Handle AJAX request to cleanup orphaned files.
     */
    public function handle_orphan_cleanup(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Starting orphan cleanup');

            // Get orphaned files data from POST
            $orphaned_files = isset($_POST['orphaned_files']) ?
                json_decode(stripslashes($_POST['orphaned_files']), true) : [];

            if (empty($orphaned_files)) {
                wp_send_json_error(['message' => __('No files selected for cleanup.', 'remove-unused-media-pro')]);
            }

            // Initialize PHP file manager and perform cleanup
            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->clean_orphaned_files($orphaned_files);

            wp_send_json_success([
                'message' => sprintf(
                    __('Cleanup completed. Deleted %d files, backed up %d files.', 'remove-unused-media-pro'),
                    $result['deleted'],
                    $result['backed_up']
                ),
                'deleted' => $result['deleted'],
                'backed_up' => $result['backed_up'],
                'backup_dir' => basename($result['backup_dir']),
                'errors' => $result['errors']
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Cleanup failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to restore from backup.
     */
    public function handle_orphan_restore(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Starting orphan restore');

            $backup_dir_name = isset($_POST['backup_dir']) ? sanitize_text_field($_POST['backup_dir']) : '';

            if (empty($backup_dir_name)) {
                wp_send_json_error(['message' => __('No backup directory specified.', 'remove-unused-media-pro')]);
            }

            // Initialize PHP file manager and perform restore
            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->restore_from_backup($backup_dir_name);

            wp_send_json_success([
                'message' => sprintf(
                    __('Restore completed. Restored %d files.', 'remove-unused-media-pro'),
                    $result['restored']
                ),
                'restored' => $result['restored'],
                'errors' => $result['errors']
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Restore failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Get available backups for restore.
     */
    public function handle_orphan_get_backups(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            $file_manager = new Orphan_File_Manager();
            $backups = $file_manager->get_backup_directories();

            wp_send_json_success([
                'backups' => $backups
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Failed to get backups', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle permanent orphan cleanup (no backup)
     */
    public function handle_orphan_cleanup_permanent(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Starting permanent orphan cleanup');

            // Get orphaned files data from POST
            $orphaned_files = isset($_POST['orphaned_files']) ?
                json_decode(stripslashes($_POST['orphaned_files']), true) : [];

            if (empty($orphaned_files)) {
                wp_send_json_error(['message' => __('No files selected for cleanup.', 'remove-unused-media-pro')]);
            }

            // Initialize PHP file manager and perform permanent cleanup
            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->clean_orphaned_files_permanently($orphaned_files);

            wp_send_json_success([
                'message' => sprintf(
                    __('Permanent cleanup completed. Deleted %d files.', 'remove-unused-media-pro'),
                    $result['deleted']
                ),
                'deleted' => $result['deleted'],
                'errors' => $result['errors']
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Permanent cleanup failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle restore from backup and delete backup
     */
    public function handle_orphan_restore_and_delete(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            Logger::info('[Orphan Handler] Starting orphan restore and delete');

            $backup_dir_name = isset($_POST['backup_dir']) ? sanitize_text_field($_POST['backup_dir']) : '';

            if (empty($backup_dir_name)) {
                wp_send_json_error(['message' => __('No backup directory specified.', 'remove-unused-media-pro')]);
            }

            // Initialize PHP file manager and perform restore and delete
            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->restore_and_delete_backup($backup_dir_name);

            wp_send_json_success([
                'message' => sprintf(
                    __('Restore and delete completed. Restored %d files. Backup deleted: %s', 'remove-unused-media-pro'),
                    $result['restored'],
                    $result['backup_deleted'] ? 'Yes' : 'No'
                ),
                'restored' => $result['restored'],
                'backup_deleted' => $result['backup_deleted'],
                'errors' => $result['errors']
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Restore and delete failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle getting orphan scan results
     */
    public function handle_orphan_get_results(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            // Get scan results from transient
            $scan_results = get_transient('rump_orphan_scan_results');

            if ($scan_results === false) {
                wp_send_json_error(['message' => __('No scan results available. Please run a scan first.', 'remove-unused-media-pro')]);
            }

            wp_send_json_success([
                'results' => $scan_results,
                'total_files' => count($scan_results),
                'total_size' => array_sum(array_column($scan_results, 'size'))
            ]);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Get results error', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle deleting a backup ZIP file
     */
    public function handle_orphan_delete_backup(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            $backup_name = isset($_POST['backup_name']) ? sanitize_text_field($_POST['backup_name']) : '';

            if (empty($backup_name)) {
                wp_send_json_error(['message' => __('No backup specified.', 'remove-unused-media-pro')]);
            }

            Logger::info('[Orphan Handler] Deleting backup', ['backup_name' => $backup_name]);

            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->delete_backup_zip($backup_name);

            if ($result['success']) {
                wp_send_json_success([
                    'message' => sprintf(
                        __('Backup "%s" deleted successfully.', 'remove-unused-media-pro'),
                        $backup_name
                    ),
                    'deleted_backup' => $result['deleted']
                ]);
            } else {
                wp_send_json_error([
                    'message' => __('Failed to delete backup: ', 'remove-unused-media-pro') . $result['error']
                ]);
            }
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Delete backup error', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => __('Error deleting backup: ', 'remove-unused-media-pro') . $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to initialize chunked cleanup with backup
     */
    public function handle_orphan_cleanup_chunked_init(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            // Get orphaned files from the most recent scan state instead of POST data
            $scanner = new Orphan_Scanner();
            $scan_state = $scanner->get_scan_state();

            if (!$scan_state || $scan_state['status'] !== 'complete') {
                wp_send_json_error(['message' => 'No completed scan found. Please run a scan first.']);
                return;
            }

            $orphaned_files = $scan_state['orphaned_files'] ?? [];
            if (empty($orphaned_files)) {
                wp_send_json_error(['message' => 'No orphaned files found in scan results.']);
                return;
            }

            Logger::info('[Orphan Handler] Starting chunked cleanup with backup', [
                'file_count' => count($orphaned_files),
                'source' => 'scan_state'
            ]);

            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->initialize_cleanup($orphaned_files, false);

            if (isset($result['error'])) {
                wp_send_json_error(['message' => $result['error']]);
                return;
            }

            wp_send_json_success($result);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked cleanup init failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => 'Cleanup initialization failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to continue chunked cleanup
     */
    public function handle_orphan_cleanup_chunked_continue(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->process_cleanup_chunk();

            if (isset($result['error'])) {
                wp_send_json_error(['message' => $result['error']]);
                return;
            }

            wp_send_json_success($result);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked cleanup continue failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => 'Cleanup process failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to cancel chunked cleanup
     */
    public function handle_orphan_cleanup_chunked_cancel(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        $file_manager = new Orphan_File_Manager();
        $result = $file_manager->cancel_cleanup();

        if ($result) {
            Logger::info('[Orphan Handler] Chunked cleanup cancelled');
            wp_send_json_success(['status' => 'cancelled']);
        } else {
            wp_send_json_error(['message' => 'No active cleanup to cancel']);
        }
    }

    /**
     * Handle AJAX request to initialize chunked permanent cleanup
     */
    public function handle_orphan_cleanup_permanent_chunked_init(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            // Get orphaned files from the most recent scan state instead of POST data
            $scanner = new Orphan_Scanner();
            $scan_state = $scanner->get_scan_state();

            if (!$scan_state || $scan_state['status'] !== 'complete') {
                wp_send_json_error(['message' => 'No completed scan found. Please run a scan first.']);
                return;
            }

            $orphaned_files = $scan_state['orphaned_files'] ?? [];
            if (empty($orphaned_files)) {
                wp_send_json_error(['message' => 'No orphaned files found in scan results.']);
                return;
            }

            Logger::info('[Orphan Handler] Starting chunked permanent cleanup', [
                'file_count' => count($orphaned_files),
                'source' => 'scan_state'
            ]);

            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->initialize_cleanup($orphaned_files, true);

            if (isset($result['error'])) {
                wp_send_json_error(['message' => $result['error']]);
                return;
            }

            wp_send_json_success($result);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked permanent cleanup init failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => 'Permanent cleanup initialization failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to continue chunked permanent cleanup
     */
    public function handle_orphan_cleanup_permanent_chunked_continue(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->process_cleanup_chunk();

            if (isset($result['error'])) {
                wp_send_json_error(['message' => $result['error']]);
                return;
            }

            wp_send_json_success($result);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked permanent cleanup continue failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => 'Permanent cleanup process failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to initialize chunked restore
     */
    public function handle_orphan_restore_chunked_init(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            $backup_name = isset($_POST['backup_name']) ? sanitize_text_field($_POST['backup_name']) : '';
            $delete_backup = isset($_POST['delete_backup']) && $_POST['delete_backup'] === 'true';

            if (empty($backup_name)) {
                wp_send_json_error(['message' => 'Backup name is required']);
                return;
            }

            Logger::info('[Orphan Handler] Starting chunked restore', [
                'backup' => $backup_name,
                'delete_after' => $delete_backup
            ]);

            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->initialize_restore($backup_name, $delete_backup);

            if (isset($result['error'])) {
                wp_send_json_error(['message' => $result['error']]);
                return;
            }

            wp_send_json_success($result);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked restore init failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => 'Restore initialization failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to continue chunked restore
     */
    public function handle_orphan_restore_chunked_continue(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        try {
            $file_manager = new Orphan_File_Manager();
            $result = $file_manager->process_restore_chunk();

            if (isset($result['error'])) {
                wp_send_json_error(['message' => $result['error']]);
                return;
            }

            wp_send_json_success($result);
        } catch (\Exception $e) {
            Logger::error('[Orphan Handler] Chunked restore continue failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => 'Restore process failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Handle AJAX request to cancel chunked restore
     */
    public function handle_orphan_restore_chunked_cancel(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message()]);
        }

        $file_manager = new Orphan_File_Manager();
        $result = $file_manager->cancel_restore();

        if ($result) {
            Logger::info('[Orphan Handler] Chunked restore cancelled');
            wp_send_json_success(['status' => 'cancelled']);
        } else {
            wp_send_json_error(['message' => 'No active restore to cancel']);
        }
    }
}
