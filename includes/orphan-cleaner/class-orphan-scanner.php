<?php

/**
 * Orphan Image Scanner Class
 *
 * @package    RemoveUnusedMediaPro\Includes\OrphanCleaner
 */

namespace RemoveUnusedMediaPro\Includes\OrphanCleaner;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Util;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class Orphan_Scanner
 * 
 * Scans WordPress uploads directory for orphaned image files using chunked processing
 * to prevent timeouts on large media libraries.
 */
class Orphan_Scanner {

    /**
     * Option key for orphan scan state
     */
    const SCAN_STATE_OPTION_KEY = 'rump_orphan_scan_state';

    /**
     * SIZE VARIANT patterns - thumbnails and other generated sizes
     */
    private static $size_patterns = [
        '/^(.+)-(\d+)x(\d+)(\.(jpg|jpeg|png|gif|webp))$/i', // Standard sizes: image-150x150.jpg
        '/^(.+)-(\d+)x(\d+)(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP versions: image-150x150.jpg.webp
        '/^(.+)-e\d+-(\d+)x(\d+)(\.(jpg|jpeg|png|gif|webp))$/i', // Timestamp + sizes: image-e1234567890-150x150.jpg
        '/^(.+)-e\d+-(\d+)x(\d+)(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP timestamp + sizes: image-e1234567890-150x150.jpg.webp
    ];

    /**
     * PARENT FILE patterns - files that should have original parents but might be orphaned
     */
    private static $parent_patterns = [
        '/^(.+)-scaled(\.(jpg|jpeg|png|gif|webp))$/i', // Scaled parents: image-scaled.jpg
        '/^(.+)-scaled(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP of scaled parents
        '/^(.+)-e\d+(\.(jpg|jpeg|png|gif|webp))$/i', // Edited parents: image-e1234567890.jpg
        '/^(.+)-e\d+(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP of edited parents
        '/^(.+)-scaled-e\d+(\.(jpg|jpeg|png|gif|webp))$/i', // Scaled+edited parents
        '/^(.+)-scaled-e\d+(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP of scaled+edited parents
    ];

    /**
     * WordPress uploads directory
     */
    private $uploads_dir;

    /**
     * Maximum execution time per chunk (20 seconds to stay well under 30s limit)
     */
    private $max_execution_time = 20;

    /**
     * Maximum files to process per chunk (reduced due to database checks)
     */
    private $max_files_per_chunk = 200;

    /**
     * Constructor
     */
    public function __construct() {
        $upload_dir = wp_upload_dir();
        $this->uploads_dir = $upload_dir['basedir'];
    }

    /**
     * Initialize orphan scan with chunked processing
     *
     * @param bool $dry_run Whether this is a dry run (scan only)
     * @return array Initial scan state
     */
    public function initialize_scan($dry_run = true): array {
        Logger::info('[Orphan Scanner] Initializing chunked scan', ['dry_run' => $dry_run]);

        // Get all directories to scan
        $directories_to_scan = $this->get_scan_directories();

        $scan_state = [
            'status' => 'scanning',
            'dry_run' => $dry_run,
            'total_directories' => count($directories_to_scan),
            'processed_directories' => 0,
            'current_directory_index' => 0,
            'current_file_index_in_directory' => 0,
            'current_directory_files' => [],
            'directories_queue' => $directories_to_scan,
            'total_files_scanned' => 0,
            'orphaned_files' => [],
            'total_orphaned_size' => 0,
            'start_time' => microtime(true),
            'last_updated' => time(),
            'error_count' => 0,
            'errors' => [],
            'completed_at' => null,
            'duration' => 0,
            // Enhanced timing metrics
            'performance_metrics' => [
                'average_time_per_file' => 0.0,
                'files_per_second' => 0.0,
                'estimated_completion_time' => null,
                'time_remaining_seconds' => null,
                'current_chunk_start_time' => microtime(true),
                'fastest_file_time' => null,
                'slowest_file_time' => null,
                'database_check_time_total' => 0.0,
                'database_checks_count' => 0
            ]
        ];

        update_option(self::SCAN_STATE_OPTION_KEY, $scan_state, false);

        Logger::info('[Orphan Scanner] Scan initialized', [
            'total_directories' => count($directories_to_scan),
            'dry_run' => $dry_run,
            'max_files_per_chunk' => $this->max_files_per_chunk
        ]);

        return $scan_state;
    }

    /**
     * Process next chunk of directories
     *
     * @return array Progress information
     */
    public function process_chunk(): array {
        $scan_state = get_option(self::SCAN_STATE_OPTION_KEY, null);

        if (!$scan_state || $scan_state['status'] !== 'scanning') {
            return [
                'error' => __('No active scan found or scan not in progress.', 'remove-unused-media-pro')
            ];
        }

        $chunk_start_time = microtime(true);
        $scan_state['performance_metrics']['current_chunk_start_time'] = $chunk_start_time;

        Logger::info('[Orphan Scanner] Processing chunk', [
            'directory_index' => $scan_state['current_directory_index'],
            'file_index_in_directory' => $scan_state['current_file_index_in_directory'],
            'total_directories' => $scan_state['total_directories'],
            'elapsed_time' => round($chunk_start_time - $scan_state['start_time'], 2) . 's',
            'files_scanned_so_far' => $scan_state['total_files_scanned']
        ]);

        $chunk_files_processed = 0;
        $chunk_orphans_found = 0;

        // Process files until timeout, file limit, or completion
        while (
            $scan_state['current_directory_index'] < $scan_state['total_directories'] &&
            $chunk_files_processed < $this->max_files_per_chunk
        ) {

            // Check for timeout prevention
            if ((microtime(true) - $chunk_start_time) > $this->max_execution_time) {
                Logger::info('[Orphan Scanner] Chunk timeout reached, saving progress');
                break;
            }

            $directory_path = $scan_state['directories_queue'][$scan_state['current_directory_index']];

            try {
                // Get or cache directory files if not already cached
                if (empty($scan_state['current_directory_files']) || $scan_state['current_file_index_in_directory'] === 0) {
                    $scan_state['current_directory_files'] = $this->get_directory_files($directory_path);
                    $scan_state['current_file_index_in_directory'] = 0;

                    Logger::debug('[Orphan Scanner] Loaded directory files', [
                        'directory' => basename($directory_path),
                        'file_count' => count($scan_state['current_directory_files'])
                    ]);
                }

                // Process files in this directory
                $directory_result = $this->scan_directory_files_chunk(
                    $directory_path,
                    $scan_state['current_directory_files'],
                    $scan_state['current_file_index_in_directory'],
                    $this->max_files_per_chunk - $chunk_files_processed,
                    $scan_state['dry_run']
                );

                // Update totals
                $scan_state['total_files_scanned'] += $directory_result['files_processed'];
                $scan_state['orphaned_files'] = array_merge($scan_state['orphaned_files'], $directory_result['orphaned_files']);
                $scan_state['total_orphaned_size'] += $directory_result['total_size'];

                $chunk_files_processed += $directory_result['files_processed'];
                $chunk_orphans_found += count($directory_result['orphaned_files']);

                // Update file position in directory
                $scan_state['current_file_index_in_directory'] += $directory_result['files_processed'];

                // Check if directory is complete
                if ($scan_state['current_file_index_in_directory'] >= count($scan_state['current_directory_files'])) {
                    // Directory complete, move to next
                    $scan_state['processed_directories']++;
                    $scan_state['current_directory_index']++;
                    $scan_state['current_file_index_in_directory'] = 0;
                    $scan_state['current_directory_files'] = []; // Clear cache

                    Logger::debug('[Orphan Scanner] Directory completed', [
                        'directory' => basename($directory_path),
                        'files_processed' => $directory_result['files_processed'],
                        'orphans_found' => count($directory_result['orphaned_files'])
                    ]);
                }
            } catch (\Exception $e) {
                $scan_state['error_count']++;
                $scan_state['errors'][] = [
                    'type' => 'directory_scan_error',
                    'directory' => $directory_path,
                    'message' => $e->getMessage(),
                    'timestamp' => time()
                ];

                Logger::error('[Orphan Scanner] Directory scan error', [
                    'directory' => $directory_path,
                    'error' => $e->getMessage()
                ]);

                // Skip to next directory on error
                $scan_state['processed_directories']++;
                $scan_state['current_directory_index']++;
                $scan_state['current_file_index_in_directory'] = 0;
                $scan_state['current_directory_files'] = [];
            }
        }

        // Calculate performance metrics
        $current_time = microtime(true);
        $elapsed_time = $current_time - $scan_state['start_time'];

        if ($scan_state['total_files_scanned'] > 0) {
            $scan_state['performance_metrics']['average_time_per_file'] = $elapsed_time / $scan_state['total_files_scanned'];
            $scan_state['performance_metrics']['files_per_second'] = $scan_state['total_files_scanned'] / $elapsed_time;

            // Estimate completion time if we have enough data
            if ($scan_state['total_files_scanned'] > 50) { // Need reasonable sample size
                $estimated_total_files = $this->estimate_total_files($scan_state);
                if ($estimated_total_files > 0) {
                    $estimated_total_time = $estimated_total_files * $scan_state['performance_metrics']['average_time_per_file'];
                    $scan_state['performance_metrics']['estimated_completion_time'] = $scan_state['start_time'] + $estimated_total_time;
                    $scan_state['performance_metrics']['time_remaining_seconds'] = max(0, $estimated_total_time - $elapsed_time);
                }
            }
        }

        // Check if scan is complete
        if ($scan_state['current_directory_index'] >= $scan_state['total_directories']) {
            $scan_state['status'] = 'complete';
            $scan_state['completed_at'] = microtime(true);
            $scan_state['duration'] = $scan_state['completed_at'] - $scan_state['start_time'];

            // Save results to transient for UI retrieval
            set_transient('rump_orphan_scan_results', $scan_state['orphaned_files'], HOUR_IN_SECONDS);

            Logger::info('[Orphan Scanner] Scan completed', [
                'total_directories' => $scan_state['total_directories'],
                'total_files_scanned' => $scan_state['total_files_scanned'],
                'orphaned_files' => count($scan_state['orphaned_files']),
                'total_size' => $scan_state['total_orphaned_size'],
                'duration' => round($scan_state['duration'], 2) . ' seconds',
                'average_time_per_file' => round($scan_state['performance_metrics']['average_time_per_file'] * 1000, 2) . ' ms',
                'files_per_second' => round($scan_state['performance_metrics']['files_per_second'], 2)
            ]);
        }

        $scan_state['last_updated'] = time();

        // RACE CONDITION FIX: Reload database metrics before saving
        // The database metrics may have been updated during chunk processing
        $current_state = get_option(self::SCAN_STATE_OPTION_KEY, null);
        if ($current_state && isset($current_state['performance_metrics'])) {
            // Preserve database metrics that were updated during processing
            $scan_state['performance_metrics']['database_check_time_total'] =
                $current_state['performance_metrics']['database_check_time_total'] ?? 0.0;
            $scan_state['performance_metrics']['database_checks_count'] =
                $current_state['performance_metrics']['database_checks_count'] ?? 0;
        }

        update_option(self::SCAN_STATE_OPTION_KEY, $scan_state, false);

        return [
            'status' => $scan_state['status'],
            'processed_directories' => $scan_state['processed_directories'],
            'total_directories' => $scan_state['total_directories'],
            'total_files_scanned' => $scan_state['total_files_scanned'],
            'orphaned_files_count' => count($scan_state['orphaned_files']),
            'total_orphaned_size' => $scan_state['total_orphaned_size'],
            'chunk_files_processed' => $chunk_files_processed,
            'chunk_orphans_found' => $chunk_orphans_found,
            'error_count' => $scan_state['error_count'],
            'last_updated' => $scan_state['last_updated'],
            'duration' => microtime(true) - $scan_state['start_time'],
            'performance_metrics' => $scan_state['performance_metrics']
        ];
    }

    /**
     * Get current scan state
     *
     * @return array|null Scan state or null if no active scan
     */
    public function get_scan_state(): ?array {
        return get_option(self::SCAN_STATE_OPTION_KEY, null);
    }

    /**
     * Estimate total files based on processed directories
     *
     * @param array $scan_state Current scan state
     * @return int Estimated total files
     */
    private function estimate_total_files($scan_state): int {
        if ($scan_state['processed_directories'] <= 0) {
            return 0;
        }

        // Calculate average files per processed directory
        $average_files_per_directory = $scan_state['total_files_scanned'] / $scan_state['processed_directories'];

        // Estimate total files for all directories
        $estimated_total = $average_files_per_directory * $scan_state['total_directories'];

        return (int) round($estimated_total);
    }

    /**
     * Cancel active scan
     *
     * @return bool Success status
     */
    public function cancel_scan(): bool {
        $scan_state = get_option(self::SCAN_STATE_OPTION_KEY, null);

        if (!$scan_state) {
            return false;
        }

        $scan_state['status'] = 'cancelled';
        $scan_state['cancelled_at'] = time();
        update_option(self::SCAN_STATE_OPTION_KEY, $scan_state, false);

        Logger::info('[Orphan Scanner] Scan cancelled by user');
        return true;
    }

    /**
     * Get final scan results
     *
     * @return array|null Orphaned files array or null if no results
     */
    public function get_scan_results(): ?array {
        $scan_state = get_option(self::SCAN_STATE_OPTION_KEY, null);

        if (!$scan_state || $scan_state['status'] !== 'complete') {
            return null;
        }

        return $scan_state['orphaned_files'];
    }

    /**
     * Get all directories that need to be scanned
     *
     * @return array List of directory paths
     */
    private function get_scan_directories(): array {
        $directories = [];

        if (!is_dir($this->uploads_dir)) {
            return $directories;
        }

        // Get year directories (2020, 2021, etc.)
        $year_dirs = scandir($this->uploads_dir);
        if ($year_dirs === false) {
            return $directories;
        }

        foreach ($year_dirs as $year_dir) {
            if ($year_dir === '.' || $year_dir === '..' || !is_dir($this->uploads_dir . '/' . $year_dir)) {
                continue;
            }

            // Only process WordPress year structure
            if (preg_match('/^20\d{2}$/', $year_dir)) {
                $year_path = $this->uploads_dir . '/' . $year_dir;

                // Get month directories within year
                $month_dirs = scandir($year_path);
                if ($month_dirs === false) {
                    continue;
                }

                foreach ($month_dirs as $month_dir) {
                    if ($month_dir === '.' || $month_dir === '..' || !is_dir($year_path . '/' . $month_dir)) {
                        continue;
                    }

                    // Only process month structure (01-12)
                    if (preg_match('/^(0[1-9]|1[0-2])$/', $month_dir)) {
                        $directories[] = $year_path . '/' . $month_dir;
                    }
                }
            }
        }

        return $directories;
    }

    /**
     * Get all image files in a directory
     *
     * @param string $directory_path Directory to scan
     * @return array Array of image file names
     */
    private function get_directory_files($directory_path): array {
        $image_files = [];

        if (!is_dir($directory_path)) {
            return $image_files;
        }

        $files = scandir($directory_path);
        if ($files === false) {
            return $image_files;
        }

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $file_path = $directory_path . '/' . $file;

            if (is_file($file_path) && $this->is_image_file($file)) {
                $image_files[] = $file;
            }
        }

        return $image_files;
    }

    /**
     * Scan a subset of files within a directory for orphaned files
     *
     * @param string $directory_path Directory being scanned
     * @param array $all_files All image files in the directory
     * @param int $start_index Starting file index
     * @param int $max_files Maximum files to process in this chunk
     * @param bool $dry_run Whether this is a dry run
     * @return array Scan results for this file chunk
     */
    private function scan_directory_files_chunk($directory_path, $all_files, $start_index, $max_files, $dry_run): array {
        $orphaned_files = [];
        $files_processed = 0;
        $total_size = 0;
        $chunk_start_time = time();

        $end_index = min($start_index + $max_files, count($all_files));

        Logger::debug('[Orphan Scanner] Processing file chunk', [
            'directory' => basename($directory_path),
            'total_files_in_dir' => count($all_files),
            'start_index' => $start_index,
            'end_index' => $end_index,
            'files_to_process' => $end_index - $start_index,
            'max_files_requested' => $max_files
        ]);

        for ($i = $start_index; $i < $end_index; $i++) {
            // Add timeout check every 10 files to prevent 504 errors
            if ($files_processed % 10 === 0 && (time() - $chunk_start_time) > 15) {
                Logger::info('[Orphan Scanner] File chunk timeout reached, breaking early', [
                    'files_processed' => $files_processed,
                    'elapsed_time' => time() - $chunk_start_time
                ]);
                break;
            }

            $file = $all_files[$i];
            $file_path = $directory_path . '/' . $file;

            if (!is_file($file_path)) {
                continue;
            }

            $files_processed++;

            $orphan_data = $this->check_if_orphaned($file_path, $file);
            if ($orphan_data) {
                $orphaned_files[] = $orphan_data;
                $total_size += $orphan_data['size'];
            }
        }

        Logger::debug('[Orphan Scanner] File chunk completed', [
            'directory' => basename($directory_path),
            'files_processed' => $files_processed,
            'orphans_found' => count($orphaned_files),
            'total_size' => $total_size
        ]);

        return [
            'files_processed' => $files_processed,
            'orphaned_files' => $orphaned_files,
            'total_size' => $total_size
        ];
    }

    /**
     * Check if file is an image file
     *
     * @param string $filename File name
     * @return bool
     */
    private function is_image_file($filename) {
        $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        // Handle .jpg.webp style extensions
        if (preg_match('/\.(jpg|jpeg|png|gif)\.webp$/i', strtolower($filename))) {
            return true;
        }

        return in_array($ext, $extensions);
    }

    /**
     * Check if a file is orphaned
     *
     * @param string $file_path Full file path
     * @param string $filename File name
     * @return array|null Orphan data if orphaned, null otherwise
     */
    private function check_if_orphaned($file_path, $filename) {
        $directory = dirname($file_path);

        // Check SIZE VARIANTS first
        foreach (self::$size_patterns as $pattern) {
            if (preg_match($pattern, $filename, $matches)) {
                $base_name = $matches[1];
                $extension = $matches[4];

                if (!$this->parent_exists($directory, $base_name, $extension)) {
                    // 🔍 CRITICAL: Check database before marking as orphaned!
                    if ($this->is_file_referenced_in_database($file_path)) {
                        return null; // File is in use, not orphaned
                    }

                    return [
                        'path' => $file_path,
                        'filename' => $filename,
                        'size' => filesize($file_path),
                        'base_name' => $base_name,
                        'dimensions' => $matches[2] . 'x' . $matches[3],
                        'type' => 'size_variant',
                        'relative_path' => str_replace($this->uploads_dir, '', $file_path)
                    ];
                }
                return null; // Has parent, not orphaned
            }
        }

        // Check PARENT FILES (scaled, edited, etc.)
        foreach (self::$parent_patterns as $pattern) {
            if (preg_match($pattern, $filename, $matches)) {
                $base_name = $matches[1];
                $extension = $matches[2];

                if (!$this->parent_exists($directory, $base_name, $extension)) {
                    // 🔍 CRITICAL: Check database before marking as orphaned!
                    if ($this->is_file_referenced_in_database($file_path)) {
                        return null; // File is in use, not orphaned
                    }

                    return [
                        'path' => $file_path,
                        'filename' => $filename,
                        'size' => filesize($file_path),
                        'base_name' => $base_name,
                        'dimensions' => 'parent',
                        'type' => 'parent_file',
                        'relative_path' => str_replace($this->uploads_dir, '', $file_path)
                    ];
                }
                return null; // Has parent, not orphaned
            }
        }

        return null; // Not a recognized pattern
    }

    /**
     * Check if parent file exists
     *
     * @param string $directory Directory to check
     * @param string $base_name Base file name
     * @param string $extension File extension
     * @return bool
     */
    private function parent_exists($directory, $base_name, $extension) {
        $files = scandir($directory);
        if ($files === false) {
            return false;
        }

        foreach ($files as $file) {
            if (strpos($file, $base_name) !== 0) {
                continue;
            }

            // Skip size variants and parent patterns
            if ($this->matches_any_pattern($file, self::$size_patterns)) {
                continue;
            }
            if ($this->matches_any_pattern($file, self::$parent_patterns)) {
                continue;
            }

            // Check for original parent
            $is_webp_extension = strpos($extension, '.webp') !== false;
            if ($is_webp_extension) {
                $original_extension = str_replace('.webp', '', $extension);
                if ($file === $base_name . $original_extension || $file === $base_name . $extension) {
                    return true;
                }
            } else {
                if ($file === $base_name . $extension) {
                    return true;
                }
            }
        }

        // Fallback: Check if base file itself exists and is referenced in database
        $potential_parent = $base_name . $extension;
        if (in_array($potential_parent, $files) && $this->is_file_referenced_in_database($directory . '/' . $potential_parent)) {
            return true;
        }

        return false;
    }

    /**
     * Check if filename matches any pattern
     *
     * @param string $filename File name
     * @param array $patterns Array of regex patterns
     * @return bool
     */
    private function matches_any_pattern($filename, $patterns) {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $filename)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if file is referenced in WordPress database
     *
     * @param string $file_path Full file path
     * @return bool True if file is referenced in database
     */
    private function is_file_referenced_in_database($file_path) {
        global $wpdb;

        $db_check_start = microtime(true);

        // Just use the filename for faster, more reliable searching
        $filename = basename($file_path);

        // OPTIMIZED: Single combined query searching only filename
        $combined_query = $wpdb->prepare(
            "
            SELECT 1 FROM (
                SELECT 1 FROM {$wpdb->posts} 
                WHERE post_content LIKE %s
                UNION ALL
                SELECT 1 FROM {$wpdb->postmeta} 
                WHERE meta_value LIKE %s
                UNION ALL
                SELECT 1 FROM {$wpdb->options} 
                WHERE option_value LIKE %s
            ) AS combined_results
            LIMIT 1
        ",
            '%' . $wpdb->esc_like($filename) . '%',
            '%' . $wpdb->esc_like($filename) . '%',
            '%' . $wpdb->esc_like($filename) . '%'
        );

        $result = $wpdb->get_var($combined_query) !== null;

        // Track database performance
        $db_check_time = microtime(true) - $db_check_start;
        $this->update_database_performance_metrics($db_check_time);

        return $result;
    }

    /**
     * Update database performance metrics
     *
     * @param float $query_time Time taken for the database query
     */
    private function update_database_performance_metrics($query_time) {
        $scan_state = get_option(self::SCAN_STATE_OPTION_KEY, null);
        if ($scan_state) {
            $scan_state['performance_metrics']['database_check_time_total'] += $query_time;
            $scan_state['performance_metrics']['database_checks_count']++;
            update_option(self::SCAN_STATE_OPTION_KEY, $scan_state, false);
        }
    }

    /**
     * Legacy scan method for backward compatibility
     * Now initializes chunked scan and processes all chunks
     *
     * @param bool $dry_run Whether this is a dry run (scan only)
     * @return array Scan results
     */
    public function scan($dry_run = true) {
        Logger::info('[Orphan Scanner] Starting legacy scan (will use chunked processing)', ['dry_run' => $dry_run]);

        // Initialize scan
        $this->initialize_scan($dry_run);

        $start_time = microtime(true);

        // Process all chunks
        do {
            $chunk_result = $this->process_chunk();

            if (isset($chunk_result['error'])) {
                throw new \Exception($chunk_result['error']);
            }
        } while ($chunk_result['status'] === 'scanning');

        $end_time = microtime(true);
        $duration = $end_time - $start_time;

        $final_state = $this->get_scan_state();

        Logger::info('[Orphan Scanner] Legacy scan completed', [
            'total_scanned' => $final_state['total_files_scanned'],
            'orphaned_files' => count($final_state['orphaned_files']),
            'total_size' => $final_state['total_orphaned_size'],
            'duration' => round($duration, 2) . ' seconds'
        ]);

        // Save results to transient for UI retrieval
        set_transient('rump_orphan_scan_results', $final_state['orphaned_files'], HOUR_IN_SECONDS);

        return [
            'orphaned_files' => $final_state['orphaned_files'],
            'total_scanned' => $final_state['total_files_scanned'],
            'total_size' => $final_state['total_orphaned_size'],
            'duration' => $duration
        ];
    }
}
