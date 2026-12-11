<?php

/**
 * Orphan Image File Manager Class
 *
 * @package    RemoveUnusedMediaPro\Includes\OrphanCleaner
 */

namespace RemoveUnusedMediaPro\Includes\OrphanCleaner;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Backup_Manager;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class Orphan_File_Manager
 * 
 * Handles backup and cleanup operations for orphaned image files
 * using existing RUMP backup patterns with chunked processing support.
 */
class Orphan_File_Manager {

    /**
     * Option keys for operation state management
     */
    const CLEANUP_STATE_OPTION_KEY = 'rump_orphan_cleanup_state';
    const RESTORE_STATE_OPTION_KEY = 'rump_orphan_restore_state';

    /**
     * Maximum execution time per chunk (25 seconds to stay under 30s limit)
     */
    private $max_execution_time = 25;

    /**
     * Backup manager instance
     */
    private $backup_manager;

    /**
     * Constructor
     */
    public function __construct() {
        $this->backup_manager = Backup_Manager::get_instance();
    }

    /**
     * Clean orphaned files with backup
     * 
     * Preserves original directory structure in backup to enable accurate restoration.
     *
     * @param array $orphaned_files Array of orphaned file data
     * @return array Cleanup results
     */
    public function clean_orphaned_files($orphaned_files) {
        if (empty($orphaned_files)) {
            Logger::info('[Orphan File Manager] No files to clean');
            return ['success' => true, 'deleted' => 0, 'backed_up' => 0];
        }

        Logger::info('[Orphan File Manager] Starting cleanup', [
            'file_count' => count($orphaned_files)
        ]);

        $backup_result = $this->create_backup_with_zip($orphaned_files);
        $backup_dir = $backup_result['directory'];
        $backup_zip = $backup_result['zip'];
        $deleted_count = 0;
        $backed_up_count = 0;
        $errors = [];

        $uploads_dir = wp_upload_dir()['basedir'];

        foreach ($orphaned_files as $file_data) {
            try {
                // Preserve directory structure in backup
                $relative_path = str_replace($uploads_dir, '', $file_data['path'] ?? '');
                $relative_path = ltrim($relative_path, '/\\'); // Remove leading slashes
                $backup_path = $backup_dir . '/' . $relative_path;

                // Create backup directory structure if needed
                $backup_dir_path = dirname($backup_path);
                if (!is_dir($backup_dir_path)) {
                    wp_mkdir_p($backup_dir_path);
                }

                if (copy($file_data['path'], $backup_path)) {
                    $backed_up_count++;

                    // Delete original
                    if (unlink($file_data['path'])) {
                        $deleted_count++;
                        Logger::debug('[Orphan File Manager] File deleted', [
                            'file' => $file_data['path'],
                            'backup' => $backup_path,
                            'relative_path' => $relative_path,
                            'size' => $file_data['size']
                        ]);
                    } else {
                        $errors[] = sprintf('Failed to delete file: %s', $file_data['path']);
                    }
                } else {
                    $errors[] = sprintf('Failed to backup file: %s', $file_data['path']);
                }
            } catch (\Exception $e) {
                $error_msg = sprintf('Error processing file %s: %s', $file_data['path'], $e->getMessage());
                $errors[] = $error_msg;
                Logger::error('[Orphan File Manager] File processing error', [
                    'file' => $file_data['path'],
                    'error' => $e->getMessage()
                ]);
            }
        }

        Logger::info('[Orphan File Manager] Cleanup completed', [
            'deleted' => $deleted_count,
            'backed_up' => $backed_up_count,
            'errors' => count($errors)
        ]);

        return [
            'success' => true,
            'deleted' => $deleted_count,
            'backed_up' => $backed_up_count,
            'backup_dir' => $backup_dir,
            'backup_zip' => $backup_zip,
            'backup_created' => $backup_zip ? true : false,
            'errors' => $errors
        ];
    }

    /**
     * Create backup directory and ZIP file for orphaned files
     * 
     * Creates both directory backup and compressed ZIP file like Node.js version.
     * Includes manifest.json with metadata for restoration.
     *
     * @param array $orphaned_files Array of orphaned file data
     * @return array Backup paths (directory and ZIP)
     */
    private function create_backup_with_zip($orphaned_files) {
        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';
        $timestamp = date('Y-m-d-H-i-s');
        $backup_dir = $backup_base . '/orphan-images-' . $timestamp;
        $backup_zip = $backup_base . '/orphan-images-' . $timestamp . '.zip';

        // Ensure backup base directory exists
        if (!file_exists($backup_base)) {
            wp_mkdir_p($backup_base);
            file_put_contents($backup_base . '/index.php', '<?php // Silence is golden');
        }

        // Create temporary backup directory
        if (!file_exists($backup_dir)) {
            wp_mkdir_p($backup_dir);
            file_put_contents($backup_dir . '/index.php', '<?php // Silence is golden');
        }

        // Create manifest like Node.js version
        $manifest = [
            'created' => current_time('c'),
            'totalFiles' => count($orphaned_files),
            'totalSize' => array_sum(array_column($orphaned_files, 'size')),
            'version' => 'RUMP-OIC-1.0',
            'source' => 'WordPress RUMP Plugin',
            'files' => array_map(function ($file) {
                $uploads_dir = wp_upload_dir()['basedir'];
                return [
                    'path' => $file['relative_path'] ?? ltrim(str_replace($uploads_dir, '', $file['path'] ?? ''), '/\\'),
                    'size' => $file['size'],
                    'baseName' => $file['base_name'] ?? '',
                    'dimensions' => $file['dimensions'] ?? '',
                    'type' => $file['type'] ?? ''
                ];
            }, $orphaned_files)
        ];

        file_put_contents($backup_dir . '/manifest.json', wp_json_encode($manifest, JSON_PRETTY_PRINT));

        // Copy files to backup directory maintaining structure
        $uploads_dir = $upload_dir['basedir'];
        foreach ($orphaned_files as $file_data) {
            $relative_path = $file_data['relative_path'] ?? ltrim(str_replace($uploads_dir, '', $file_data['path'] ?? ''), '/\\');
            $backup_file_path = $backup_dir . '/' . $relative_path;

            // Create backup directory structure
            $backup_file_dir = dirname($backup_file_path);
            if (!is_dir($backup_file_dir)) {
                wp_mkdir_p($backup_file_dir);
            }

            // Copy file to backup
            if (isset($file_data['path']) && file_exists($file_data['path'])) {
                copy($file_data['path'], $backup_file_path);
            }
        }

        // Create ZIP file
        $zip_created = false;
        $zip_error = null;

        if (!class_exists('ZipArchive')) {
            $zip_error = 'ZipArchive extension not available';
            Logger::warning('[Orphan File Manager] ZipArchive not available, directory backup only');
        } else {
            $zip = new \ZipArchive();
            $result = $zip->open($backup_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

            if ($result === TRUE) {
                try {
                    // Add all files from backup directory
                    $files = $this->get_files_recursively($backup_dir);
                    foreach ($files as $file) {
                        $relative_path = str_replace($backup_dir . '/', '', $file);
                        $relative_path = str_replace($backup_dir . '\\', '', $relative_path);
                        $zip->addFile($file, $relative_path);
                    }

                    if ($zip->close()) {
                        $zip_created = true;
                        $zip_size = file_exists($backup_zip) ? filesize($backup_zip) : 0;

                        Logger::info('[Orphan File Manager] ZIP backup created successfully', [
                            'zip_path' => $backup_zip,
                            'backup_dir' => $backup_dir,
                            'files_count' => count($orphaned_files),
                            'zip_size' => $zip_size
                        ]);

                        // Clean up temporary directory to save disk space (like Node.js version)
                        try {
                            $this->remove_directory_recursively($backup_dir);
                            Logger::info('[Orphan File Manager] Temporary backup directory cleaned up to save space', [
                                'temp_dir' => $backup_dir,
                                'zip_file' => basename($backup_zip)
                            ]);
                        } catch (\Exception $e) {
                            Logger::warning('[Orphan File Manager] Could not clean up temporary directory', [
                                'temp_dir' => $backup_dir,
                                'error' => $e->getMessage()
                            ]);
                        }
                    } else {
                        $zip_error = 'Failed to close ZIP file - possibly out of disk space';
                        Logger::error('[Orphan File Manager] Failed to close ZIP backup', [
                            'zip_path' => $backup_zip,
                            'error' => 'ZIP close failed'
                        ]);
                    }
                } catch (\Exception $e) {
                    $zip_error = 'Exception during ZIP creation: ' . $e->getMessage();
                    Logger::error('[Orphan File Manager] Exception during ZIP creation', [
                        'zip_path' => $backup_zip,
                        'error' => $e->getMessage()
                    ]);
                }
            } else {
                $zip_error = 'Failed to open ZIP file for writing (error code: ' . $result . ')';
                Logger::warning('[Orphan File Manager] Failed to create ZIP backup', [
                    'zip_path' => $backup_zip,
                    'error_code' => $result
                ]);
            }
        }

        // If ZIP creation failed but we have a directory backup, log the issue
        if (!$zip_created && $zip_error) {
            Logger::warning('[Orphan File Manager] ZIP backup failed, keeping directory backup', [
                'error' => $zip_error,
                'backup_dir' => $backup_dir
            ]);
        }

        return [
            'directory' => $zip_created ? null : $backup_dir, // Only return directory if ZIP failed
            'zip' => $zip_created ? $backup_zip : null,
            'manifest' => $manifest,
            'zip_error' => $zip_error
        ];
    }

    /**
     * Get available backup ZIP files
     *
     * @return array List of backup ZIP files
     */
    public function get_backup_directories() {
        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';

        if (!is_dir($backup_base)) {
            return [];
        }

        $backups = [];
        $files = scandir($backup_base);

        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || is_dir($backup_base . '/' . $file)) {
                continue;
            }

            // Look for ZIP files with orphan-images prefix
            if (strpos($file, 'orphan-images-') === 0 && pathinfo($file, PATHINFO_EXTENSION) === 'zip') {
                $zip_path = $backup_base . '/' . $file;
                $manifest = $this->get_backup_manifest($zip_path);
                $restoration_status = $this->get_backup_restoration_status($zip_path);

                $backups[] = [
                    'name' => $file,
                    'path' => $zip_path,
                    'created' => filemtime($zip_path),
                    'size' => filesize($zip_path),
                    'file_count' => $manifest['totalFiles'] ?? 0,
                    'type' => 'zip',
                    'restored' => $restoration_status !== null,
                    'restored_at' => $restoration_status['restored_at'] ?? null,
                    'restored_count' => $restoration_status['restored_files_count'] ?? 0
                ];
            }
        }

        // Also include legacy directory backups for backward compatibility
        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || !is_dir($backup_base . '/' . $file)) {
                continue;
            }

            if (strpos($file, 'orphan-images-') === 0) {
                $dir_path = $backup_base . '/' . $file;
                $restoration_status = $this->get_backup_restoration_status($dir_path);

                $backups[] = [
                    'name' => $file,
                    'path' => $dir_path,
                    'created' => filemtime($dir_path),
                    'size' => $this->get_directory_size($dir_path),
                    'file_count' => count($this->get_files_recursively($dir_path)),
                    'type' => 'directory',
                    'restored' => $restoration_status !== null,
                    'restored_at' => $restoration_status['restored_at'] ?? null,
                    'restored_count' => $restoration_status['restored_files_count'] ?? 0
                ];
            }
        }

        // Sort by creation time, newest first
        usort($backups, function ($a, $b) {
            return $b['created'] - $a['created'];
        });

        return $backups;
    }

    /**
     * Get manifest from backup ZIP file
     *
     * @param string $zip_path Path to ZIP file
     * @return array Manifest data
     */
    private function get_backup_manifest($zip_path) {
        if (!class_exists('ZipArchive') || !file_exists($zip_path)) {
            return [];
        }

        $zip = new \ZipArchive();
        if ($zip->open($zip_path) === TRUE) {
            $manifest_content = $zip->getFromName('manifest.json');
            $zip->close();

            if ($manifest_content !== false) {
                return json_decode($manifest_content, true) ?? [];
            }
        }

        return [];
    }

    /**
     * Restore files from backup (ZIP file or directory)
     *
     * @param string $backup_name Backup ZIP file name or directory name
     * @return array Restore results
     */
    public function restore_from_backup($backup_name) {
        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';
        $backup_path = $backup_base . '/' . $backup_name;

        // Check if it's a ZIP file or directory
        if (pathinfo($backup_name, PATHINFO_EXTENSION) === 'zip') {
            return $this->restore_from_zip($backup_path);
        } else {
            return $this->restore_from_directory($backup_path);
        }
    }

    /**
     * Restore files from backup ZIP file
     *
     * @param string $zip_path Path to backup ZIP file
     * @return array Restore results
     */
    private function restore_from_zip($zip_path) {
        if (!file_exists($zip_path)) {
            throw new \Exception('Backup ZIP file not found: ' . basename($zip_path));
        }

        if (!class_exists('ZipArchive')) {
            throw new \Exception('ZipArchive class not available');
        }

        Logger::info('[Orphan File Manager] Starting ZIP restore', ['zip' => basename($zip_path)]);

        $restored_count = 0;
        $errors = [];
        $uploads_dir = wp_upload_dir()['basedir'];

        // Create temporary extraction directory
        $temp_dir = $uploads_dir . '/rump-restore-temp-' . time();
        wp_mkdir_p($temp_dir);

        try {
            // Extract ZIP file
            $zip = new \ZipArchive();
            if ($zip->open($zip_path) === TRUE) {
                $zip->extractTo($temp_dir);
                $zip->close();

                // Read manifest if available
                $manifest_path = $temp_dir . '/manifest.json';
                $manifest = [];
                if (file_exists($manifest_path)) {
                    $manifest_content = file_get_contents($manifest_path);
                    $manifest = json_decode($manifest_content, true) ?? [];
                }

                // Get all files to restore (exclude manifest and index files)
                $files = $this->get_files_recursively($temp_dir);

                foreach ($files as $temp_file) {
                    if (basename($temp_file) === 'manifest.json' || basename($temp_file) === 'index.php') {
                        continue;
                    }

                    try {
                        // Determine original location
                        $relative_path = str_replace($temp_dir, '', $temp_file);
                        $relative_path = ltrim($relative_path, '/\\');
                        $original_path = $uploads_dir . '/' . str_replace('\\', '/', $relative_path);

                        // Create directory if needed
                        $original_dir = dirname($original_path);
                        if (!is_dir($original_dir)) {
                            wp_mkdir_p($original_dir);
                        }

                        // Restore file
                        if (copy($temp_file, $original_path)) {
                            $restored_count++;
                            Logger::debug('[Orphan File Manager] File restored from ZIP', [
                                'temp_file' => $temp_file,
                                'original' => $original_path,
                                'relative_path' => $relative_path
                            ]);
                        } else {
                            $errors[] = sprintf('Failed to restore file: %s', $relative_path);
                        }
                    } catch (\Exception $e) {
                        $error_msg = sprintf('Error restoring file %s: %s', basename($temp_file), $e->getMessage());
                        $errors[] = $error_msg;
                        Logger::error('[Orphan File Manager] ZIP restore error', [
                            'file' => $temp_file,
                            'error' => $e->getMessage()
                        ]);
                    }
                }
            } else {
                throw new \Exception('Could not open ZIP file');
            }
        } finally {
            // Clean up temporary directory
            if (is_dir($temp_dir)) {
                $this->remove_directory_recursively($temp_dir);
            }
        }

        Logger::info('[Orphan File Manager] ZIP restore completed', [
            'restored' => $restored_count,
            'errors' => count($errors)
        ]);

        // Mark backup as restored
        $this->mark_backup_as_restored($zip_path, $restored_count);

        return [
            'success' => true,
            'restored' => $restored_count,
            'errors' => $errors
        ];
    }

    /**
     * Restore files from backup directory (legacy support)
     *
     * @param string $backup_path Path to backup directory
     * @return array Restore results
     */
    private function restore_from_directory($backup_path) {
        if (!is_dir($backup_path)) {
            throw new \Exception('Backup directory not found: ' . basename($backup_path));
        }

        Logger::info('[Orphan File Manager] Starting directory restore', ['backup' => basename($backup_path)]);

        $restored_count = 0;
        $errors = [];
        $uploads_dir = wp_upload_dir()['basedir'];

        $files = $this->get_files_recursively($backup_path);

        foreach ($files as $backup_file) {
            try {
                // Determine original location - handle both forward and backward slashes
                $relative_path = str_replace($backup_path, '', $backup_file);
                $relative_path = ltrim($relative_path, '/\\'); // Remove leading slashes
                $original_path = $uploads_dir . '/' . str_replace('\\', '/', $relative_path);

                // Create directory if needed
                $original_dir = dirname($original_path);
                if (!is_dir($original_dir)) {
                    wp_mkdir_p($original_dir);
                }

                // Restore file
                if (copy($backup_file, $original_path)) {
                    $restored_count++;
                    Logger::debug('[Orphan File Manager] File restored from directory', [
                        'backup' => $backup_file,
                        'original' => $original_path,
                        'relative_path' => $relative_path
                    ]);
                } else {
                    $errors[] = sprintf('Failed to restore file: %s', $relative_path);
                }
            } catch (\Exception $e) {
                $error_msg = sprintf('Error restoring file %s: %s', basename($backup_file), $e->getMessage());
                $errors[] = $error_msg;
                Logger::error('[Orphan File Manager] Directory restore error', [
                    'file' => $backup_file,
                    'error' => $e->getMessage()
                ]);
            }
        }

        Logger::info('[Orphan File Manager] Directory restore completed', [
            'restored' => $restored_count,
            'errors' => count($errors)
        ]);

        // Mark directory backup as restored
        $this->mark_backup_as_restored($backup_path, $restored_count);

        return [
            'success' => true,
            'restored' => $restored_count,
            'errors' => $errors
        ];
    }

    /**
     * Remove directory recursively
     *
     * @param string $dir_path Directory to remove
     */
    private function remove_directory_recursively($dir_path) {
        if (!is_dir($dir_path)) {
            return;
        }

        $files = array_diff(scandir($dir_path), ['.', '..']);
        foreach ($files as $file) {
            $file_path = $dir_path . '/' . $file;
            if (is_dir($file_path)) {
                $this->remove_directory_recursively($file_path);
            } else {
                unlink($file_path);
            }
        }
        rmdir($dir_path);
    }

    /**
     * Mark a backup as restored
     *
     * @param string $zip_path Path to the backup ZIP file
     * @param int $restored_count Number of files restored
     */
    private function mark_backup_as_restored($zip_path, $restored_count) {
        $restored_file = $zip_path . '.restored';

        $restore_data = [
            'restored_at' => current_time('c'),
            'restored_files_count' => $restored_count,
            'user_id' => get_current_user_id(),
            'zip_file' => basename($zip_path)
        ];

        file_put_contents($restored_file, wp_json_encode($restore_data, JSON_PRETTY_PRINT));

        Logger::info('[Orphan File Manager] Backup marked as restored', [
            'zip_file' => basename($zip_path),
            'restored_count' => $restored_count,
            'status_file' => $restored_file
        ]);
    }

    /**
     * Check if a backup has been restored
     *
     * @param string $zip_path Path to the backup ZIP file
     * @return array|null Restoration data or null if not restored
     */
    private function get_backup_restoration_status($zip_path) {
        $restored_file = $zip_path . '.restored';

        if (file_exists($restored_file)) {
            $restore_data = file_get_contents($restored_file);
            return json_decode($restore_data, true) ?? [];
        }

        return null;
    }

    /**
     * Delete a backup ZIP file and its restoration status
     *
     * @param string $backup_name Backup ZIP file name
     * @return array Delete results
     */
    public function delete_backup_zip($backup_name) {
        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';
        $zip_path = $backup_base . '/' . $backup_name;
        $restored_file = $zip_path . '.restored';

        if (!file_exists($zip_path)) {
            throw new \Exception('Backup ZIP file not found: ' . $backup_name);
        }

        Logger::info('[Orphan File Manager] Deleting backup ZIP', ['backup' => $backup_name]);

        try {
            // Delete ZIP file
            if (unlink($zip_path)) {
                // Clean up restoration status file if it exists
                if (file_exists($restored_file)) {
                    unlink($restored_file);
                    Logger::debug('[Orphan File Manager] Restoration status file deleted', [
                        'status_file' => $restored_file
                    ]);
                }

                Logger::info('[Orphan File Manager] Backup ZIP deleted successfully', [
                    'backup' => $backup_name
                ]);

                return [
                    'success' => true,
                    'deleted' => $backup_name
                ];
            } else {
                throw new \Exception('Failed to delete ZIP file');
            }
        } catch (\Exception $e) {
            Logger::error('[Orphan File Manager] Failed to delete backup ZIP', [
                'backup' => $backup_name,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Get directory size recursively
     *
     * @param string $dir_path Directory path
     * @return int Size in bytes
     */
    private function get_directory_size($dir_path) {
        $size = 0;
        $files = $this->get_files_recursively($dir_path);

        foreach ($files as $file) {
            if (is_file($file)) {
                $size += filesize($file);
            }
        }

        return $size;
    }

    /**
     * Get all files in directory recursively
     *
     * @param string $dir_path Directory path
     * @return array Array of file paths
     */
    private function get_files_recursively($dir_path) {
        $files = [];

        if (!is_dir($dir_path)) {
            return $files;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir_path, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getFilename() !== 'index.php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * Clean orphaned files permanently without backup (clean:delete)
     *
     * @param array $orphaned_files Array of orphaned file data
     * @return array Cleanup results
     */
    public function clean_orphaned_files_permanently($orphaned_files) {
        if (empty($orphaned_files)) {
            Logger::info('[Orphan File Manager] No files to clean permanently');
            return ['success' => true, 'deleted' => 0];
        }

        Logger::info('[Orphan File Manager] Starting permanent cleanup (no backup)', [
            'file_count' => count($orphaned_files)
        ]);

        $deleted_count = 0;
        $errors = [];

        foreach ($orphaned_files as $file_data) {
            try {
                // Delete file permanently without backup
                if (unlink($file_data['path'])) {
                    $deleted_count++;
                    Logger::debug('[Orphan File Manager] File permanently deleted', [
                        'file' => $file_data['path'],
                        'size' => $file_data['size']
                    ]);
                } else {
                    $errors[] = sprintf('Failed to delete file: %s', $file_data['path']);
                }
            } catch (\Exception $e) {
                $error_msg = sprintf('Error deleting file %s: %s', $file_data['path'], $e->getMessage());
                $errors[] = $error_msg;
                Logger::error('[Orphan File Manager] File deletion error', [
                    'file' => $file_data['path'],
                    'error' => $e->getMessage()
                ]);
            }
        }

        Logger::info('[Orphan File Manager] Permanent cleanup completed', [
            'deleted' => $deleted_count,
            'errors' => count($errors)
        ]);

        return [
            'success' => true,
            'deleted' => $deleted_count,
            'errors' => $errors
        ];
    }

    /**
     * Restore files from backup and delete backup directory (restore:delete)
     *
     * @param string $backup_dir_name Backup directory name
     * @return array Restore results
     */
    public function restore_and_delete_backup($backup_dir_name) {
        // First restore the files
        $restore_result = $this->restore_from_backup($backup_dir_name);

        if (!$restore_result['success']) {
            return $restore_result;
        }

        // Then delete the backup directory
        try {
            $delete_result = $this->delete_backup_directory($backup_dir_name);

            return [
                'success' => true,
                'restored' => $restore_result['restored'],
                'backup_deleted' => $delete_result['deleted'],
                'errors' => array_merge($restore_result['errors'], $delete_result['errors'])
            ];
        } catch (\Exception $e) {
            Logger::error('[Orphan File Manager] Failed to delete backup after restore', [
                'backup' => $backup_dir_name,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => true, // Restore succeeded
                'restored' => $restore_result['restored'],
                'backup_deleted' => false,
                'errors' => array_merge($restore_result['errors'], ['Failed to delete backup: ' . $e->getMessage()])
            ];
        }
    }

    /**
     * Delete a backup directory
     *
     * @param string $backup_dir_name Backup directory name
     * @return array Delete results
     */
    public function delete_backup_directory($backup_dir_name) {
        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';
        $backup_path = $backup_base . '/' . $backup_dir_name;

        if (!is_dir($backup_path)) {
            throw new \Exception('Backup directory not found: ' . $backup_dir_name);
        }

        Logger::info('[Orphan File Manager] Deleting backup directory', ['backup' => $backup_dir_name]);

        $deleted_files = 0;
        $errors = [];

        try {
            // Delete all files recursively
            $files = $this->get_files_recursively($backup_path);

            foreach ($files as $file) {
                if (unlink($file)) {
                    $deleted_files++;
                } else {
                    $errors[] = sprintf('Failed to delete file: %s', basename($file));
                }
            }

            // Remove empty directories
            $this->remove_empty_directories($backup_path);

            // Remove the main backup directory
            if (rmdir($backup_path)) {
                Logger::info('[Orphan File Manager] Backup directory deleted', [
                    'backup' => $backup_dir_name,
                    'files_deleted' => $deleted_files
                ]);
            } else {
                $errors[] = 'Failed to remove backup directory';
            }
        } catch (\Exception $e) {
            $errors[] = 'Error deleting backup: ' . $e->getMessage();
            Logger::error('[Orphan File Manager] Backup deletion error', [
                'backup' => $backup_dir_name,
                'error' => $e->getMessage()
            ]);
        }

        return [
            'success' => empty($errors),
            'deleted' => count($errors) === 0,
            'files_deleted' => $deleted_files,
            'errors' => $errors
        ];
    }

    /**
     * Remove empty directories recursively
     *
     * @param string $dir_path Directory path
     */
    private function remove_empty_directories($dir_path) {
        if (!is_dir($dir_path)) {
            return;
        }

        $files = scandir($dir_path);
        $files = array_diff($files, ['.', '..']);

        foreach ($files as $file) {
            $file_path = $dir_path . '/' . $file;
            if (is_dir($file_path)) {
                $this->remove_empty_directories($file_path);
                // Try to remove if empty
                @rmdir($file_path);
            }
        }
    }

    /**
     * Initialize chunked cleanup operation with backup
     *
     * @param array $orphaned_files Array of orphaned file data
     * @param bool $permanent Whether this is permanent cleanup (no backup)
     * @return array Initial cleanup state
     */
    public function initialize_cleanup($orphaned_files, $permanent = false): array {
        if (empty($orphaned_files)) {
            return [
                'error' => __('No files provided for cleanup.', 'remove-unused-media-pro')
            ];
        }

        Logger::info('[Orphan File Manager] Initializing chunked cleanup', [
            'file_count' => count($orphaned_files),
            'permanent' => $permanent
        ]);

        $backup_result = null;
        if (!$permanent) {
            // Create backup structure first
            try {
                $backup_result = $this->create_backup_structure($orphaned_files);
            } catch (\Exception $e) {
                Logger::error('[Orphan File Manager] Backup structure creation failed', [
                    'error' => $e->getMessage()
                ]);
                return [
                    'error' => 'Failed to create backup structure: ' . $e->getMessage()
                ];
            }
        }

        $cleanup_state = [
            'status' => 'cleaning',
            'permanent' => $permanent,
            'total_files' => count($orphaned_files),
            'processed_files' => 0,
            'current_file_index' => 0,
            'files_queue' => $orphaned_files,
            'deleted_count' => 0,
            'backed_up_count' => 0,
            'backup_dir' => $backup_result['directory'] ?? null,
            'backup_zip' => null, // Will be created after all files processed
            'backup_created' => false,
            'start_time' => time(),
            'last_updated' => time(),
            'error_count' => 0,
            'errors' => [],
            'completed_at' => null,
            'duration' => 0
        ];

        update_option(self::CLEANUP_STATE_OPTION_KEY, $cleanup_state, false);

        Logger::info('[Orphan File Manager] Cleanup initialized', [
            'total_files' => count($orphaned_files),
            'permanent' => $permanent,
            'backup_dir' => $backup_result['directory'] ?? 'none'
        ]);

        return $cleanup_state;
    }

    /**
     * Process next chunk of files for cleanup
     *
     * @return array Progress information
     */
    public function process_cleanup_chunk(): array {
        $cleanup_state = get_option(self::CLEANUP_STATE_OPTION_KEY, null);

        if (!$cleanup_state || $cleanup_state['status'] !== 'cleaning') {
            return [
                'error' => __('No active cleanup found or cleanup not in progress.', 'remove-unused-media-pro')
            ];
        }

        $start_time = time();
        Logger::info('[Orphan File Manager] Processing cleanup chunk', [
            'file_index' => $cleanup_state['current_file_index'],
            'total_files' => $cleanup_state['total_files'],
            'permanent' => $cleanup_state['permanent']
        ]);

        $chunk_files_processed = 0;
        $uploads_dir = wp_upload_dir()['basedir'];

        // Process files until timeout or completion
        while ($cleanup_state['current_file_index'] < $cleanup_state['total_files']) {
            // Check for timeout prevention
            if (time() - $start_time > $this->max_execution_time) {
                Logger::info('[Orphan File Manager] Cleanup chunk timeout reached, saving progress');
                break;
            }

            $file_data = $cleanup_state['files_queue'][$cleanup_state['current_file_index']];

            try {
                if ($cleanup_state['permanent']) {
                    // Permanent deletion
                    if (unlink($file_data['path'])) {
                        $cleanup_state['deleted_count']++;
                        Logger::debug('[Orphan File Manager] File permanently deleted', [
                            'file' => $file_data['path'],
                            'size' => $file_data['size']
                        ]);
                    } else {
                        $cleanup_state['errors'][] = sprintf('Failed to delete file: %s', $file_data['path']);
                        $cleanup_state['error_count']++;
                    }
                } else {
                    // Cleanup with backup
                    $relative_path = str_replace($uploads_dir, '', $file_data['path'] ?? '');
                    $relative_path = ltrim($relative_path, '/\\');
                    $backup_path = $cleanup_state['backup_dir'] . '/' . $relative_path;

                    // Create backup directory structure if needed
                    $backup_dir_path = dirname($backup_path);
                    if (!is_dir($backup_dir_path)) {
                        wp_mkdir_p($backup_dir_path);
                    }

                    // Copy to backup first
                    if (copy($file_data['path'], $backup_path)) {
                        $cleanup_state['backed_up_count']++;

                        // Then delete original
                        if (unlink($file_data['path'])) {
                            $cleanup_state['deleted_count']++;
                            Logger::debug('[Orphan File Manager] File backed up and deleted', [
                                'file' => $file_data['path'],
                                'backup' => $backup_path,
                                'size' => $file_data['size']
                            ]);
                        } else {
                            $cleanup_state['errors'][] = sprintf('Failed to delete file after backup: %s', $file_data['path']);
                            $cleanup_state['error_count']++;
                        }
                    } else {
                        $cleanup_state['errors'][] = sprintf('Failed to backup file: %s', $file_data['path']);
                        $cleanup_state['error_count']++;
                    }
                }

                $cleanup_state['processed_files']++;
                $cleanup_state['current_file_index']++;
                $chunk_files_processed++;
            } catch (\Exception $e) {
                $cleanup_state['error_count']++;
                $cleanup_state['errors'][] = [
                    'type' => 'file_processing_error',
                    'file' => $file_data['path'],
                    'message' => $e->getMessage(),
                    'timestamp' => time()
                ];

                Logger::error('[Orphan File Manager] File processing error', [
                    'file' => $file_data['path'],
                    'error' => $e->getMessage()
                ]);

                // Continue to next file
                $cleanup_state['current_file_index']++;
            }
        }

        // Check if cleanup is complete
        if ($cleanup_state['current_file_index'] >= $cleanup_state['total_files']) {
            $cleanup_state['status'] = 'complete';
            $cleanup_state['completed_at'] = time();
            $cleanup_state['duration'] = $cleanup_state['completed_at'] - $cleanup_state['start_time'];

            // Create ZIP backup if not permanent cleanup
            if (!$cleanup_state['permanent'] && $cleanup_state['backup_dir'] && $cleanup_state['backed_up_count'] > 0) {
                try {
                    $zip_result = $this->create_zip_from_backup_directory($cleanup_state['backup_dir']);
                    $cleanup_state['backup_zip'] = $zip_result['zip_path'];
                    $cleanup_state['backup_created'] = $zip_result['success'];

                    if ($zip_result['success']) {
                        // Clean up temporary directory to save space
                        $this->remove_directory_recursively($cleanup_state['backup_dir']);
                        Logger::info('[Orphan File Manager] ZIP backup created and temp directory cleaned', [
                            'zip' => basename($cleanup_state['backup_zip'])
                        ]);
                    }
                } catch (\Exception $e) {
                    $cleanup_state['errors'][] = 'ZIP creation failed: ' . $e->getMessage();
                    Logger::warning('[Orphan File Manager] ZIP backup creation failed', [
                        'error' => $e->getMessage()
                    ]);
                }
            }

            Logger::info('[Orphan File Manager] Cleanup completed', [
                'total_files' => $cleanup_state['total_files'],
                'deleted' => $cleanup_state['deleted_count'],
                'backed_up' => $cleanup_state['backed_up_count'],
                'errors' => $cleanup_state['error_count'],
                'duration' => $cleanup_state['duration']
            ]);
        }

        $cleanup_state['last_updated'] = time();
        update_option(self::CLEANUP_STATE_OPTION_KEY, $cleanup_state, false);

        return [
            'status' => $cleanup_state['status'],
            'processed_files' => $cleanup_state['processed_files'],
            'total_files' => $cleanup_state['total_files'],
            'deleted_count' => $cleanup_state['deleted_count'],
            'backed_up_count' => $cleanup_state['backed_up_count'],
            'chunk_files_processed' => $chunk_files_processed,
            'error_count' => $cleanup_state['error_count'],
            'last_updated' => $cleanup_state['last_updated'],
            'duration' => time() - $cleanup_state['start_time'],
            'backup_zip' => $cleanup_state['backup_zip'],
            'backup_created' => $cleanup_state['backup_created']
        ];
    }

    /**
     * Get current cleanup state
     *
     * @return array|null Cleanup state or null if no active cleanup
     */
    public function get_cleanup_state(): ?array {
        return get_option(self::CLEANUP_STATE_OPTION_KEY, null);
    }

    /**
     * Cancel active cleanup
     *
     * @return bool Success status
     */
    public function cancel_cleanup(): bool {
        $cleanup_state = get_option(self::CLEANUP_STATE_OPTION_KEY, null);

        if (!$cleanup_state) {
            return false;
        }

        $cleanup_state['status'] = 'cancelled';
        $cleanup_state['cancelled_at'] = time();
        update_option(self::CLEANUP_STATE_OPTION_KEY, $cleanup_state, false);

        Logger::info('[Orphan File Manager] Cleanup cancelled by user');
        return true;
    }

    /**
     * Create backup directory structure (without ZIP creation)
     *
     * @param array $orphaned_files Array of orphaned file data
     * @return array Backup directory info
     */
    private function create_backup_structure($orphaned_files): array {
        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';
        $timestamp = date('Y-m-d-H-i-s');
        $backup_dir = $backup_base . '/orphan-images-' . $timestamp;

        // Ensure backup base directory exists
        if (!file_exists($backup_base)) {
            wp_mkdir_p($backup_base);
            file_put_contents($backup_base . '/index.php', '<?php // Silence is golden');
        }

        // Create backup directory
        if (!file_exists($backup_dir)) {
            wp_mkdir_p($backup_dir);
            file_put_contents($backup_dir . '/index.php', '<?php // Silence is golden');
        }

        // Create manifest
        $manifest = [
            'created' => current_time('c'),
            'totalFiles' => count($orphaned_files),
            'totalSize' => array_sum(array_column($orphaned_files, 'size')),
            'version' => 'RUMP-OIC-1.0',
            'source' => 'WordPress RUMP Plugin (Chunked)',
            'files' => array_map(function ($file) {
                $uploads_dir = wp_upload_dir()['basedir'];
                return [
                    'path' => $file['relative_path'] ?? ltrim(str_replace($uploads_dir, '', $file['path'] ?? ''), '/\\'),
                    'size' => $file['size'],
                    'baseName' => $file['base_name'] ?? '',
                    'dimensions' => $file['dimensions'] ?? '',
                    'type' => $file['type'] ?? ''
                ];
            }, $orphaned_files)
        ];

        file_put_contents($backup_dir . '/manifest.json', wp_json_encode($manifest, JSON_PRETTY_PRINT));

        return [
            'directory' => $backup_dir,
            'manifest' => $manifest
        ];
    }

    /**
     * Create ZIP from backup directory
     *
     * @param string $backup_dir Backup directory path
     * @return array ZIP creation result
     */
    private function create_zip_from_backup_directory($backup_dir): array {
        $backup_zip = $backup_dir . '.zip';

        if (!class_exists('ZipArchive')) {
            return [
                'success' => false,
                'error' => 'ZipArchive extension not available',
                'zip_path' => null
            ];
        }

        $zip = new \ZipArchive();
        $result = $zip->open($backup_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        if ($result === TRUE) {
            try {
                // Add all files from backup directory
                $files = $this->get_files_recursively($backup_dir);
                foreach ($files as $file) {
                    $relative_path = str_replace($backup_dir . '/', '', $file);
                    $relative_path = str_replace($backup_dir . '\\', '', $relative_path);
                    $zip->addFile($file, $relative_path);
                }

                if ($zip->close()) {
                    Logger::info('[Orphan File Manager] ZIP backup created successfully', [
                        'zip_path' => $backup_zip,
                        'backup_dir' => $backup_dir
                    ]);

                    return [
                        'success' => true,
                        'zip_path' => $backup_zip,
                        'error' => null
                    ];
                } else {
                    return [
                        'success' => false,
                        'error' => 'Failed to close ZIP file',
                        'zip_path' => null
                    ];
                }
            } catch (\Exception $e) {
                return [
                    'success' => false,
                    'error' => 'Exception during ZIP creation: ' . $e->getMessage(),
                    'zip_path' => null
                ];
            }
        } else {
            return [
                'success' => false,
                'error' => 'Failed to create ZIP file',
                'zip_path' => null
            ];
        }
    }

    /**
     * Initialize chunked restore operation
     *
     * @param string $backup_name Backup name (ZIP or directory)
     * @param bool $delete_backup Whether to delete backup after restore
     * @return array Initial restore state
     */
    public function initialize_restore($backup_name, $delete_backup = false): array {
        Logger::info('[Orphan File Manager] Initializing chunked restore', [
            'backup' => $backup_name,
            'delete_after' => $delete_backup
        ]);

        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';
        $zip_path = $backup_base . '/' . $backup_name;
        $dir_path = $backup_base . '/' . str_replace('.zip', '', $backup_name);

        $files_to_restore = [];
        $backup_type = '';
        $temp_dir = null;

        // Determine backup type and extract file list
        if (file_exists($zip_path) && str_ends_with($backup_name, '.zip')) {
            // ZIP backup
            $backup_type = 'zip';
            try {
                // Create temporary extraction directory
                $temp_dir = $upload_dir['basedir'] . '/rump-restore-temp-' . time();
                wp_mkdir_p($temp_dir);

                // Extract ZIP file
                if (!class_exists('ZipArchive')) {
                    return [
                        'error' => 'ZipArchive class not available'
                    ];
                }

                $zip = new \ZipArchive();
                if ($zip->open($zip_path) === TRUE) {
                    $zip->extractTo($temp_dir);
                    $zip->close();

                    // Get files from extracted directory
                    $files_to_restore = $this->get_files_recursively($temp_dir);

                    // Filter out manifest and index files
                    $files_to_restore = array_filter($files_to_restore, function ($file) {
                        $basename = basename($file);
                        return $basename !== 'manifest.json' && $basename !== 'index.php';
                    });
                } else {
                    return [
                        'error' => 'Could not open ZIP file'
                    ];
                }
            } catch (\Exception $e) {
                return [
                    'error' => 'ZIP extraction failed: ' . $e->getMessage()
                ];
            }
        } elseif (is_dir($dir_path)) {
            // Directory backup
            $backup_type = 'directory';
            $files_to_restore = $this->get_files_recursively($dir_path);

            // Filter out manifest and index files
            $files_to_restore = array_filter($files_to_restore, function ($file) {
                $basename = basename($file);
                return $basename !== 'manifest.json' && $basename !== 'index.php';
            });
        } else {
            return [
                'error' => 'Backup not found: ' . $backup_name
            ];
        }

        $restore_state = [
            'status' => 'restoring',
            'backup_name' => $backup_name,
            'backup_type' => $backup_type,
            'backup_path' => $backup_type === 'zip' ? $zip_path : $dir_path,
            'temp_dir' => $temp_dir,
            'delete_backup' => $delete_backup,
            'total_files' => count($files_to_restore),
            'processed_files' => 0,
            'current_file_index' => 0,
            'files_queue' => array_values($files_to_restore), // Reindex array
            'restored_count' => 0,
            'start_time' => time(),
            'last_updated' => time(),
            'error_count' => 0,
            'errors' => [],
            'completed_at' => null,
            'duration' => 0
        ];

        update_option(self::RESTORE_STATE_OPTION_KEY, $restore_state, false);

        Logger::info('[Orphan File Manager] Restore initialized', [
            'backup' => $backup_name,
            'backup_type' => $backup_type,
            'total_files' => count($files_to_restore),
            'delete_after' => $delete_backup
        ]);

        return $restore_state;
    }

    /**
     * Process next chunk of files for restore
     *
     * @return array Progress information
     */
    public function process_restore_chunk(): array {
        $restore_state = get_option(self::RESTORE_STATE_OPTION_KEY, null);

        if (!$restore_state || $restore_state['status'] !== 'restoring') {
            return [
                'error' => __('No active restore found or restore not in progress.', 'remove-unused-media-pro')
            ];
        }

        $start_time = time();
        Logger::info('[Orphan File Manager] Processing restore chunk', [
            'file_index' => $restore_state['current_file_index'],
            'total_files' => $restore_state['total_files'],
            'backup_type' => $restore_state['backup_type']
        ]);

        $chunk_files_processed = 0;
        $uploads_dir = wp_upload_dir()['basedir'];

        // Process files until timeout or completion
        while ($restore_state['current_file_index'] < $restore_state['total_files']) {
            // Check for timeout prevention
            if (time() - $start_time > $this->max_execution_time) {
                Logger::info('[Orphan File Manager] Restore chunk timeout reached, saving progress');
                break;
            }

            $backup_file = $restore_state['files_queue'][$restore_state['current_file_index']];

            try {
                // Determine original location
                if ($restore_state['backup_type'] === 'zip') {
                    $relative_path = str_replace($restore_state['temp_dir'], '', $backup_file);
                } else {
                    $relative_path = str_replace($restore_state['backup_path'], '', $backup_file);
                }

                $relative_path = ltrim($relative_path, '/\\');
                $original_path = $uploads_dir . '/' . str_replace('\\', '/', $relative_path);

                // Create directory if needed
                $original_dir = dirname($original_path);
                if (!is_dir($original_dir)) {
                    wp_mkdir_p($original_dir);
                }

                // Restore file
                if (copy($backup_file, $original_path)) {
                    $restore_state['restored_count']++;
                    Logger::debug('[Orphan File Manager] File restored', [
                        'backup_file' => $backup_file,
                        'original' => $original_path,
                        'relative_path' => $relative_path
                    ]);
                } else {
                    $restore_state['errors'][] = sprintf('Failed to restore file: %s', $relative_path);
                    $restore_state['error_count']++;
                }

                $restore_state['processed_files']++;
                $restore_state['current_file_index']++;
                $chunk_files_processed++;
            } catch (\Exception $e) {
                $restore_state['error_count']++;
                $restore_state['errors'][] = [
                    'type' => 'file_restore_error',
                    'file' => basename($backup_file),
                    'message' => $e->getMessage(),
                    'timestamp' => time()
                ];

                Logger::error('[Orphan File Manager] File restore error', [
                    'file' => $backup_file,
                    'error' => $e->getMessage()
                ]);

                // Continue to next file
                $restore_state['current_file_index']++;
            }
        }

        // Check if restore is complete
        if ($restore_state['current_file_index'] >= $restore_state['total_files']) {
            $restore_state['status'] = 'complete';
            $restore_state['completed_at'] = time();
            $restore_state['duration'] = $restore_state['completed_at'] - $restore_state['start_time'];

            // Clean up temporary directory if it exists
            if ($restore_state['temp_dir'] && is_dir($restore_state['temp_dir'])) {
                $this->remove_directory_recursively($restore_state['temp_dir']);
                Logger::info('[Orphan File Manager] Temporary restore directory cleaned up');
            }

            // Mark backup as restored
            $this->mark_backup_as_restored($restore_state['backup_path'], $restore_state['restored_count']);

            // Delete backup if requested
            if ($restore_state['delete_backup']) {
                try {
                    if ($restore_state['backup_type'] === 'zip') {
                        $this->delete_backup_zip(basename($restore_state['backup_path']));
                    } else {
                        $this->delete_backup_directory(basename($restore_state['backup_path']));
                    }
                    Logger::info('[Orphan File Manager] Backup deleted after restore', [
                        'backup' => $restore_state['backup_name']
                    ]);
                } catch (\Exception $e) {
                    $restore_state['errors'][] = 'Failed to delete backup: ' . $e->getMessage();
                    Logger::warning('[Orphan File Manager] Failed to delete backup after restore', [
                        'backup' => $restore_state['backup_name'],
                        'error' => $e->getMessage()
                    ]);
                }
            }

            Logger::info('[Orphan File Manager] Restore completed', [
                'backup' => $restore_state['backup_name'],
                'total_files' => $restore_state['total_files'],
                'restored' => $restore_state['restored_count'],
                'errors' => $restore_state['error_count'],
                'duration' => $restore_state['duration']
            ]);
        }

        $restore_state['last_updated'] = time();
        update_option(self::RESTORE_STATE_OPTION_KEY, $restore_state, false);

        return [
            'status' => $restore_state['status'],
            'processed_files' => $restore_state['processed_files'],
            'total_files' => $restore_state['total_files'],
            'restored_count' => $restore_state['restored_count'],
            'chunk_files_processed' => $chunk_files_processed,
            'error_count' => $restore_state['error_count'],
            'last_updated' => $restore_state['last_updated'],
            'duration' => time() - $restore_state['start_time'],
            'backup_name' => $restore_state['backup_name']
        ];
    }

    /**
     * Get current restore state
     *
     * @return array|null Restore state or null if no active restore
     */
    public function get_restore_state(): ?array {
        return get_option(self::RESTORE_STATE_OPTION_KEY, null);
    }

    /**
     * Cancel active restore
     *
     * @return bool Success status
     */
    public function cancel_restore(): bool {
        $restore_state = get_option(self::RESTORE_STATE_OPTION_KEY, null);

        if (!$restore_state) {
            return false;
        }

        // Clean up temporary directory if it exists
        if ($restore_state['temp_dir'] && is_dir($restore_state['temp_dir'])) {
            $this->remove_directory_recursively($restore_state['temp_dir']);
        }

        $restore_state['status'] = 'cancelled';
        $restore_state['cancelled_at'] = time();
        update_option(self::RESTORE_STATE_OPTION_KEY, $restore_state, false);

        Logger::info('[Orphan File Manager] Restore cancelled by user');
        return true;
    }
}
