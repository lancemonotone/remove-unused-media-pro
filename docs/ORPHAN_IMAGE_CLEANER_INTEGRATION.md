# Orphan Image Cleaner Integration Plan - PHP Implementation

## Overview

This document outlines the strategy for implementing the orphan image cleaner functionality in PHP within the Remove Unused Media Pro (RUMP) WordPress plugin. The implementation replicates the Node.js orphan detection logic while leveraging existing RUMP architecture patterns.

## Goals

- **Premium Feature**: OIC is a premium-only feature requiring valid license
- **PHP Implementation**: Pure PHP solution - no Node.js dependencies
- **Architecture Reuse**: Leverage ALL existing RUMP patterns and infrastructure
- **Simple Logic**: Direct port of Node.js orphan detection patterns to PHP
- **Zero Impact**: Do not modify existing scanner/verifier system
- **Consistent UX**: Follow existing plugin UI/UX patterns exactly

## Core Orphan Detection Logic (From Node.js App)

### Image Size Patterns (PHP Regex)

```php
// SIZE VARIANTS (with dimensions) - look for original parent
private static $size_patterns = [
    '/^(.+)-(\d+)x(\d+)(\.(jpg|jpeg|png|gif|webp))$/i', // Standard: image-300x200.jpg
    '/^(.+)-scaled-(\d+)x(\d+)(\.(jpg|jpeg|png|gif|webp))$/i', // Scaled: image-scaled-300x200.jpg
    '/^(.+)-e\d+-(\d+)x(\d+)(\.(jpg|jpeg|png|gif|webp))$/i', // Edited: image-e1234567890-300x200.jpg
    '/^(.+)-scaled-e\d+-(\d+)x(\d+)(\.(jpg|jpeg|png|gif|webp))$/i', // Scaled+Edited
    '/^(.+)-(\d+)x(\d+)(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP copies: image-300x200.jpg.webp
    '/^(.+)-scaled-(\d+)x(\d+)(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP scaled
    '/^(.+)-e\d+-(\d+)x(\d+)(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP edited
    '/^(.+)-scaled-e\d+-(\d+)x(\d+)(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP scaled+edited
];

// PARENT FILE patterns - files that should have original parents but might be orphaned
private static $parent_patterns = [
    '/^(.+)-scaled(\.(jpg|jpeg|png|gif|webp))$/i', // Scaled parents: image-scaled.jpg
    '/^(.+)-scaled(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP of scaled parents
    '/^(.+)-e\d+(\.(jpg|jpeg|png|gif|webp))$/i', // Edited parents: image-e1234567890.jpg
    '/^(.+)-e\d+(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP of edited parents
    '/^(.+)-scaled-e\d+(\.(jpg|jpeg|png|gif|webp))$/i', // Scaled+edited parents
    '/^(.+)-scaled-e\d+(\.(jpg|jpeg|png|gif)\.webp)$/i', // WebP of scaled+edited parents
];
```

### Core Orphan Check Logic (PHP)

```php
private function check_if_orphaned($file_path, $filename) {
    $directory = dirname($file_path);

    // Check SIZE VARIANTS first
    foreach (self::$size_patterns as $pattern) {
        if (preg_match($pattern, $filename, $matches)) {
            $base_name = $matches[1];
            $extension = $matches[4];

            if (!$this->parent_exists($directory, $base_name, $extension)) {
                return [
                    'path' => $file_path,
                    'filename' => $filename,
                    'size' => filesize($file_path),
                    'base_name' => $base_name,
                    'dimensions' => $matches[2] . 'x' . $matches[3],
                    'type' => 'size_variant'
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
                return [
                    'path' => $file_path,
                    'filename' => $filename,
                    'size' => filesize($file_path),
                    'base_name' => $base_name,
                    'dimensions' => 'parent',
                    'type' => 'parent_file'
                ];
            }
            return null; // Has parent, not orphaned
        }
    }

    return null; // Not a recognized pattern
}

private function parent_exists($directory, $base_name, $extension) {
    $files = scandir($directory);
    foreach ($files as $file) {
        if (strpos($file, $base_name) !== 0) continue;

        // Skip size variants and parent patterns
        if ($this->matches_any_pattern($file, self::$size_patterns)) continue;
        if ($this->matches_any_pattern($file, self::$parent_patterns)) continue;

        // Check for original parent
        if ($file === $base_name . $extension) return true;
    }
    return false;
}
```

## Implementation Strategy - Leverage Existing RUMP Patterns

### Phase 1: Premium Integration Using Existing Infrastructure

#### 1.1 Extend Premium_License_Manager

**REUSE** existing premium feature system:

```php
// Add to existing get_premium_features_status() method
public static function get_premium_features_status(): array {
    $is_premium = self::is_premium_enabled();

    return [
        'tec_orphan_filtering' => [...], // existing
        'orphan_image_cleaner' => [      // ADD THIS
            'name' => __('Orphan Image Cleaner', 'remove-unused-media-pro'),
            'description' => __('Cleanup orphaned image size files (thumbnails without parents)', 'remove-unused-media-pro'),
            'enabled' => $is_premium,
            'requires_license' => true
        ]
    ];
}
```

#### 1.2 Extend Admin Class Menu Registration

**EXTEND** existing `add_plugin_menu()`:

```php
// In admin/class-admin.php add_plugin_menu() method
if (Premium_License_Manager::is_premium_enabled()) {
    add_submenu_page(
        'remove-unused-media-pro',
        __('Orphan Image Cleaner', 'remove-unused-media-pro'),
        __('Orphan Cleaner', 'remove-unused-media-pro'),
        'manage_options',
        'rump-orphan-cleaner',
        array($this, 'display_orphan_cleaner_page')
    );
}
```

### Phase 2: Core PHP Classes Using Existing Patterns

#### 2.1 Orphan Scanner Class

**COPY** scanner structure from existing RUMP scanners:

```php
// includes/orphan-cleaner/class-orphan-scanner.php
class Orphan_Scanner {
    private $orphaned_files = [];
    private $total_scanned = 0;
    private $total_size = 0;
    private $uploads_dir;

    public function __construct() {
        $upload_dir = wp_upload_dir();
        $this->uploads_dir = $upload_dir['basedir'];
    }

    public function scan($dry_run = true) {
        $this->orphaned_files = [];
        $this->total_scanned = 0;
        $this->total_size = 0;

        Logger::info('[Orphan Scanner] Starting scan', ['dry_run' => $dry_run]);

        $this->scan_directory($this->uploads_dir, $dry_run);

        Logger::info('[Orphan Scanner] Scan completed', [
            'total_scanned' => $this->total_scanned,
            'orphaned_files' => count($this->orphaned_files),
            'total_size' => $this->total_size
        ]);

        return [
            'orphaned_files' => $this->orphaned_files,
            'total_scanned' => $this->total_scanned,
            'total_size' => $this->total_size
        ];
    }

    private function scan_directory($dir_path, $dry_run) {
        if (!is_dir($dir_path)) return;

        $files = scandir($dir_path);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;

            $file_path = $dir_path . '/' . $file;

            if (is_dir($file_path)) {
                // Only scan WordPress year/month structure
                if ($this->should_scan_directory($dir_path, $file)) {
                    $this->scan_directory($file_path, $dry_run);
                }
            } elseif ($this->is_image_file($file)) {
                $this->total_scanned++;

                $orphan_data = $this->check_if_orphaned($file_path, $file);
                if ($orphan_data) {
                    $this->orphaned_files[] = $orphan_data;
                    $this->total_size += $orphan_data['size'];
                }

                // Update progress every 100 files
                if ($this->total_scanned % 100 === 0) {
                    $this->update_progress($dry_run);
                }
            }
        }
    }

    private function should_scan_directory($parent_path, $dir_name) {
        // Only scan WordPress year/month structure (2020, 2021, etc. and 01-12)
        if (preg_match('/^20\d{2}$/', $dir_name)) return true;
        if (preg_match('/^(0[1-9]|1[0-2])$/', $dir_name)) return true;
        return false;
    }

    private function is_image_file($filename) {
        $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($ext, $extensions) ||
               (str_ends_with(strtolower($filename), '.jpg.webp')) ||
               (str_ends_with(strtolower($filename), '.png.webp'));
    }

    private function update_progress($dry_run) {
        $operation = $dry_run ? 'scanning' : 'cleaning';
        set_transient('rump_orphan_progress', [
            'status' => $operation,
            'processed' => $this->total_scanned,
            'orphans_found' => count($this->orphaned_files),
            'total_size' => $this->total_size,
            'timestamp' => time()
        ], 300);
    }

    // Orphan detection methods here (from above)
    // ... check_if_orphaned(), parent_exists(), etc.
}
```

#### 2.2 Orphan Cleaner Class

**REUSE** existing backup patterns from Backup_Manager:

```php
// includes/orphan-cleaner/class-orphan-cleaner.php
class Orphan_Cleaner {
    private $backup_manager;

    public function __construct() {
        $this->backup_manager = Backup_Manager::get_instance();
    }

    public function clean_orphaned_files($orphaned_files) {
        if (empty($orphaned_files)) {
            Logger::info('[Orphan Cleaner] No files to clean');
            return ['success' => true, 'deleted' => 0, 'backed_up' => 0];
        }

        Logger::info('[Orphan Cleaner] Starting cleanup', [
            'file_count' => count($orphaned_files)
        ]);

        $backup_dir = $this->create_backup_directory();
        $deleted_count = 0;
        $backed_up_count = 0;

        foreach ($orphaned_files as $file_data) {
            try {
                // Create backup copy
                $backup_path = $backup_dir . '/' . basename($file_data['path']);
                if (copy($file_data['path'], $backup_path)) {
                    $backed_up_count++;

                    // Delete original
                    if (unlink($file_data['path'])) {
                        $deleted_count++;
                        Logger::debug('[Orphan Cleaner] File deleted', [
                            'file' => $file_data['path'],
                            'backup' => $backup_path
                        ]);
                    }
                }
            } catch (Exception $e) {
                Logger::error('[Orphan Cleaner] Failed to process file', [
                    'file' => $file_data['path'],
                    'error' => $e->getMessage()
                ]);
            }
        }

        Logger::info('[Orphan Cleaner] Cleanup completed', [
            'deleted' => $deleted_count,
            'backed_up' => $backed_up_count
        ]);

        return [
            'success' => true,
            'deleted' => $deleted_count,
            'backed_up' => $backed_up_count,
            'backup_dir' => $backup_dir
        ];
    }

    private function create_backup_directory() {
        $upload_dir = wp_upload_dir();
        $backup_base = $upload_dir['basedir'] . '/rump-backups';
        $backup_dir = $backup_base . '/orphan-images-' . date('Y-m-d-H-i-s');

        if (!file_exists($backup_dir)) {
            wp_mkdir_p($backup_dir); // Use existing RUMP pattern
        }

        return $backup_dir;
    }
}
```

### Phase 3: AJAX Integration Using Existing Handlers

#### 3.1 Orphan Handler (Copy Results Handler Pattern)

**COPY** structure from `admin/includes/results/class-results-handler.php`:

```php
// admin/includes/orphan-cleaner/class-orphan-handler.php
class Orphan_Handler {
    public function register_ajax_hooks(): void {
        add_action('wp_ajax_rump_orphan_scan', [$this, 'handle_orphan_scan']);
        add_action('wp_ajax_rump_orphan_progress', [$this, 'handle_orphan_progress']);
        add_action('wp_ajax_rump_orphan_cleanup', [$this, 'handle_orphan_cleanup']);
    }

    public function handle_orphan_scan(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error($validation->get_error_message());
        }

        $dry_run = isset($_POST['dry_run']) && $_POST['dry_run'] === 'true';

        try {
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
                'total_size' => $results['total_size']
            ]);
        } catch (Exception $e) {
            Logger::error('[Orphan Handler] Scan failed', ['error' => $e->getMessage()]);
            wp_send_json_error(__('Scan failed. Please check the logs.', 'remove-unused-media-pro'));
        }
    }

    public function handle_orphan_cleanup(): void {
        $validation = $this->validate_ajax_request();
        if (is_wp_error($validation)) {
            wp_send_json_error($validation->get_error_message());
        }

        $orphaned_files = isset($_POST['orphaned_files']) ?
            json_decode(stripslashes($_POST['orphaned_files']), true) : [];

        if (empty($orphaned_files)) {
            wp_send_json_error(__('No files to clean.', 'remove-unused-media-pro'));
        }

        try {
            $cleaner = new Orphan_Cleaner();
            $results = $cleaner->clean_orphaned_files($orphaned_files);

            wp_send_json_success([
                'message' => sprintf(
                    __('Deleted %d files (backed up %d)', 'remove-unused-media-pro'),
                    $results['deleted'],
                    $results['backed_up']
                ),
                'deleted' => $results['deleted'],
                'backed_up' => $results['backed_up']
            ]);
        } catch (Exception $e) {
            Logger::error('[Orphan Handler] Cleanup failed', ['error' => $e->getMessage()]);
            wp_send_json_error(__('Cleanup failed. Please check the logs.', 'remove-unused-media-pro'));
        }
    }

    private function validate_ajax_request(string $nonce_action = 'rump_nonce'): bool|WP_Error {
        // Check premium license FIRST
        if (!Premium_License_Manager::is_premium_enabled()) {
            return new WP_Error('premium_required', __('Premium license required.', 'remove-unused-media-pro'));
        }

        // COPY validation from existing handlers
        if (!Util::current_user_can_manage()) {
            return new WP_Error('permission_denied', __('You do not have sufficient permissions.', 'remove-unused-media-pro'));
        }

        $nonce = $_POST['nonce'] ?? '';
        if (empty($nonce) || !wp_verify_nonce(sanitize_text_field($nonce), $nonce_action)) {
            return new WP_Error('nonce_invalid', __('Security check failed.', 'remove-unused-media-pro'));
        }

        return true;
    }
}
```

### Phase 4: Frontend Views Using Existing Patterns

#### 4.1 Main Page View (Copy Dashboard Structure)

**COPY** structure from `admin/views/dashboard/main.php`:

```php
// admin/views/orphan-cleaner/main.php
if (!defined('ABSPATH')) exit;

// COPY permission check pattern from existing views
if (!Util::current_user_can_manage()) {
    wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
}

if (!Premium_License_Manager::is_premium_enabled()) {
    wp_die(__('This feature requires a premium license.', 'remove-unused-media-pro'));
}
?>

<div class="wrap">
    <h1><?php echo esc_html__('Orphan Image Cleaner', 'remove-unused-media-pro'); ?></h1>

    <div class="rump-orphan-controls">
        <button id="rump-orphan-scan" class="button button-primary">
            <?php echo esc_html__('Scan for Orphaned Files', 'remove-unused-media-pro'); ?>
        </button>
        <button id="rump-orphan-cleanup" class="button button-secondary" style="display: none;">
            <?php echo esc_html__('Clean Orphaned Files', 'remove-unused-media-pro'); ?>
        </button>
    </div>

    <!-- COPY progress container from dashboard -->
    <div id="rump-orphan-progress-container" class="rump-scan-status" style="display: none;">
        <p class="rump-progress-text"></p>
        <div class="rump-progress">
            <div class="rump-progress-bar" style="width: 0%"></div>
        </div>
        <p class="rump-scan-details"></p>
    </div>

    <div id="rump-orphan-results" style="display: none;">
        <h2><?php echo esc_html__('Orphaned Files Found', 'remove-unused-media-pro'); ?></h2>
        <div id="rump-orphan-results-content"></div>
    </div>
</div>

<script>
// COPY progress polling pattern from existing RUMP JavaScript
jQuery(document).ready(function($) {
    const nonce = '<?php echo wp_create_nonce('rump_nonce'); ?>';

    $('#rump-orphan-scan').on('click', function() {
        startOrphanScan();
    });

    $('#rump-orphan-cleanup').on('click', function() {
        startOrphanCleanup();
    });

    function startOrphanScan() {
        $('#rump-orphan-progress-container').show();
        $('.rump-progress-text').text('<?php echo esc_js(__('Scanning for orphaned files...', 'remove-unused-media-pro')); ?>');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'rump_orphan_scan',
                nonce: nonce,
                dry_run: 'true'
            },
            success: function(response) {
                if (response.success) {
                    displayOrphanResults(response.data);
                } else {
                    alert(response.data);
                }
                $('#rump-orphan-progress-container').hide();
            },
            error: function() {
                alert('<?php echo esc_js(__('An error occurred during scanning.', 'remove-unused-media-pro')); ?>');
                $('#rump-orphan-progress-container').hide();
            }
        });
    }

    function displayOrphanResults(data) {
        if (data.orphaned_files.length === 0) {
            $('#rump-orphan-results-content').html('<p><?php echo esc_js(__('No orphaned files found!', 'remove-unused-media-pro')); ?></p>');
        } else {
            let html = '<p>' + data.message + '</p>';
            html += '<table class="wp-list-table widefat fixed striped">';
            html += '<thead><tr><th>File</th><th>Size</th><th>Type</th></tr></thead><tbody>';

            data.orphaned_files.forEach(function(file) {
                html += '<tr>';
                html += '<td>' + file.filename + '</td>';
                html += '<td>' + formatBytes(file.size) + '</td>';
                html += '<td>' + file.dimensions + '</td>';
                html += '</tr>';
            });

            html += '</tbody></table>';
            $('#rump-orphan-results-content').html(html);
            $('#rump-orphan-cleanup').show().data('orphaned-files', data.orphaned_files);
        }
        $('#rump-orphan-results').show();
    }

    // COPY format bytes function from existing RUMP JavaScript
    function formatBytes(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }
});
</script>
```

## File Structure - PHP Implementation

```
wp-content/plugins/remove-unused-media-pro/
├── admin/
│   ├── class-admin.php                    # EXTEND add_plugin_menu()
│   ├── includes/orphan-cleaner/           # NEW
│   │   └── class-orphan-handler.php      # COPY ResultsHandler pattern
│   └── views/orphan-cleaner/              # NEW
│       └── main.php                       # COPY dashboard structure
├── includes/
│   ├── class-premium-license-manager.php # EXTEND get_premium_features_status()
│   └── orphan-cleaner/                    # NEW
│       ├── class-orphan-scanner.php      # Core scanning logic
│       └── class-orphan-cleaner.php      # File cleanup logic
```

## Success Criteria - Simple PHP Implementation

✅ **Pure PHP**: No Node.js dependencies or execution
✅ **Existing Patterns**: Uses all existing RUMP infrastructure
✅ **Simple Logic**: Direct port of Node.js regex patterns to PHP
✅ **Premium Integration**: Leverages existing premium license system
✅ **AJAX Security**: Uses existing validation patterns
✅ **File Operations**: Uses existing backup and file handling patterns
✅ **Logging**: Uses existing Logger class throughout
✅ **Progress Display**: Uses existing progress UI components

## Implementation Priority

1. **Create PHP Scanner Class** - Port Node.js orphan detection logic to PHP
2. **Create PHP Cleaner Class** - Use existing backup patterns for file operations
3. **Extend Premium License Manager** - Add OIC to existing features
4. **Extend Admin Class** - Add menu using existing patterns
5. **Create AJAX Handler** - Copy existing handler structure
6. **Create View Template** - Copy existing dashboard structure
7. **Test Integration** - Verify all existing patterns work correctly

**PHILOSOPHY**: Keep it simple - port the core logic from Node.js to PHP while reusing every possible existing RUMP pattern and infrastructure.
