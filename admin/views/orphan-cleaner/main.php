<?php

/**
 * Orphan Cleaner Main Admin View
 */

// Ensure this file is being included by a parent file
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Premium_License_Manager;

if (!Util::current_user_can_manage()) {
    wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
}

if (!Premium_License_Manager::is_premium_enabled()) {
    wp_die(__('This feature requires a premium license.', 'remove-unused-media-pro'));
}

?>

<div class="wrap">
    <h1><?php echo esc_html__('Orphan Image Cleaner', 'remove-unused-media-pro'); ?></h1>

    <!-- Primary Action Section -->
    <div class="rump-orphan-primary-actions">
        <div class="rump-scan-controls">
            <button id="rump-orphan-scan" class="button button-primary">
                <span class="dashicons dashicons-search"></span>
                <?php echo esc_html__('Scan for Orphaned Files', 'remove-unused-media-pro'); ?>
            </button>
            <button id="rump-orphan-cancel" class="button button-secondary" style="display: none;">
                <span class="dashicons dashicons-dismiss"></span>
                <?php echo esc_html__('Cancel Scan', 'remove-unused-media-pro'); ?>
            </button>
        </div>

        <!-- Clean Options (shown after scan) -->
        <div id="rump-orphan-clean-options" class="rump-action-group" style="display: none;">
            <h3><?php echo esc_html__('Cleanup Options', 'remove-unused-media-pro'); ?></h3>
            <div class="rump-button-group">
                <button id="rump-orphan-clean-backup" class="button button-secondary">
                    <span class="dashicons dashicons-backup"></span>
                    <?php echo esc_html__('Clean with Backup', 'remove-unused-media-pro'); ?>
                </button>
                <button id="rump-orphan-clean-permanent" class="button button-danger">
                    <span class="dashicons dashicons-trash"></span>
                    <?php echo esc_html__('Clean Permanently (No Backup)', 'remove-unused-media-pro'); ?>
                </button>
            </div>
            <p class="description">
                <?php echo esc_html__('Choose whether to create backups before deleting orphaned files.', 'remove-unused-media-pro'); ?>
            </p>
        </div>
    </div>

    <!-- Progress Container -->
    <div id="rump-orphan-progress-container" class="rump-scan-status" style="display: none;">
        <div class="rump-progress-header">
            <span class="rump-progress-text"></span>
            <span class="rump-progress-spinner">
                <span class="dashicons dashicons-update spin"></span>
            </span>
        </div>
        <div class="rump-progress">
            <div class="rump-progress-bar" style="width: 0%"></div>
        </div>
        <p class="rump-scan-details"></p>

        <!-- 🚀 FLASHY PERFORMANCE METRICS -->
        <div id="rump-performance-metrics" class="rump-performance-dashboard" style="display: none;">
            <div class="rump-metrics-grid">
                <div class="rump-metric-card pulse-glow">
                    <div class="metric-icon">⚡</div>
                    <div class="metric-value" id="rump-files-per-second">--</div>
                    <div class="metric-label">Files/Second</div>
                </div>

                <div class="rump-metric-card bounce-fade">
                    <div class="metric-icon">⏱️</div>
                    <div class="metric-value" id="rump-avg-time-per-file">--</div>
                    <div class="metric-label">Avg Time/File</div>
                </div>

                <div class="rump-metric-card slide-up">
                    <div class="metric-icon">⏰</div>
                    <div class="metric-value" id="rump-time-remaining">--</div>
                    <div class="metric-label">Time Remaining</div>
                </div>

                <div class="rump-metric-card rotate-in">
                    <div class="metric-icon">🗄️</div>
                    <div class="metric-value" id="rump-db-performance">--</div>
                    <div class="metric-label">DB Queries</div>
                </div>
            </div>

            <div class="rump-performance-bar">
                <div class="performance-indicator" id="rump-speed-indicator">
                    <span class="speed-label">Performance: </span>
                    <span class="speed-badge" id="rump-speed-badge">Initializing...</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Results Container -->
    <div id="rump-orphan-results" class="rump-section" style="display: none;">
        <h2><?php echo esc_html__('Scan Results', 'remove-unused-media-pro'); ?></h2>
        <div id="rump-orphan-results-summary" class="rump-summary-box"></div>
        <div id="rump-orphan-results-content"></div>
    </div>

    <!-- Backup Management Section -->
    <div id="rump-orphan-backup-section" class="rump-section" style="display: none;">
        <h2><?php echo esc_html__('Backup Management', 'remove-unused-media-pro'); ?></h2>
        <div id="rump-orphan-backup-list" class="rump-backup-list"></div>
        <div class="rump-backup-actions" id="rump-backup-actions" style="display: none;">
            <div class="rump-button-group">
                <button id="rump-orphan-restore" class="button button-primary">
                    <span class="dashicons dashicons-undo"></span>
                    <?php echo esc_html__('Restore from Backup', 'remove-unused-media-pro'); ?>
                </button>
                <button id="rump-orphan-restore-delete" class="button button-secondary">
                    <span class="dashicons dashicons-undo"></span>
                    <?php echo esc_html__('Restore & Delete Backup', 'remove-unused-media-pro'); ?>
                </button>
            </div>
            <p class="description">
                <?php echo esc_html__('Select a backup to restore orphaned files.', 'remove-unused-media-pro'); ?>
            </p>
        </div>
    </div>
</div>

<style>
    .rump-orphan-primary-actions {
        margin: 20px 0;
        padding: 20px;
        background: #fff;
        border: 1px solid #ccd0d4;
        border-radius: 4px;
    }

    .rump-action-group {
        margin-top: 20px;
        padding-top: 20px;
        border-top: 1px solid #ddd;
    }

    .rump-button-group {
        display: flex;
        gap: 10px;
        margin: 10px 0;
    }

    .rump-button-group .button {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .rump-scan-controls {
        display: flex;
        gap: 10px;
        align-items: center;
    }

    .rump-scan-controls .button {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .button-danger {
        background: #dc3232;
        border-color: #ba281e;
        color: #fff;
    }

    .button-danger:hover {
        background: #ba281e;
        border-color: #a02622;
        color: #fff;
    }

    .rump-section {
        margin: 20px 0;
        padding: 20px;
        background: #fff;
        border: 1px solid #ccd0d4;
        border-radius: 4px;
    }

    .rump-summary-box {
        background: #f7f7f7;
        border: 1px solid #ddd;
        border-radius: 4px;
        padding: 15px;
        margin-bottom: 20px;
    }

    .rump-progress-header {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 10px;
    }

    .rump-progress-spinner .spin {
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        from {
            transform: rotate(0deg);
        }

        to {
            transform: rotate(360deg);
        }
    }

    .rump-backup-list {
        max-height: 300px;
        overflow-y: auto;
        border: 1px solid #ddd;
        border-radius: 4px;
        margin-bottom: 15px;
    }

    .rump-backup-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 10px 15px;
        border-bottom: 1px solid #eee;
        cursor: pointer;
    }

    .rump-backup-item:hover {
        background: #f7f7f7;
    }

    .rump-backup-item.selected {
        background: #e7f3ff;
        border-color: #007cba;
    }

    .rump-backup-info {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .rump-backup-date {
        font-weight: 600;
    }

    .rump-backup-details {
        font-size: 12px;
        color: #666;
    }

    .rump-backup-name {
        font-size: 11px;
        color: #888;
        font-family: monospace;
        margin-top: 2px;
    }

    .rump-backup-status {
        font-size: 12px;
        margin-top: 4px;
        padding: 2px 6px;
        border-radius: 3px;
        display: inline-block;
    }

    .rump-backup-status.restored {
        background: #e8f5e8;
        color: #2e7d32;
        border: 1px solid #a5d6a7;
    }

    .rump-backup-actions {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .rump-delete-backup {
        padding: 4px;
        border: none;
        background: transparent;
        color: #d63638;
        cursor: pointer;
        border-radius: 2px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .rump-delete-backup:hover {
        background: #f0f0f0;
        color: #a00;
    }

    .rump-delete-backup .dashicons {
        font-size: 16px;
        width: 16px;
        height: 16px;
    }

    .rump-table-container {
        overflow-x: auto;
        margin-top: 15px;
        border: 1px solid #ddd;
        border-radius: 4px;
    }

    .rump-orphan-results-table {
        width: 100%;
        min-width: 600px;
        border-collapse: collapse;
        margin: 0;
    }

    .rump-orphan-results-table th,
    .rump-orphan-results-table td {
        padding: 8px 12px;
        text-align: left;
        border-bottom: 1px solid #ddd;
        white-space: nowrap;
    }

    .rump-orphan-results-table th {
        background: #f7f7f7;
        font-weight: 600;
        position: sticky;
        top: 0;
        z-index: 1;
    }

    .rump-orphan-results-table tr:nth-child(even) {
        background: #f9f9f9;
    }

    /* Column-specific widths for better responsive behavior */
    .rump-orphan-results-table th:nth-child(1),
    .rump-orphan-results-table td:nth-child(1) {
        min-width: 200px;
        max-width: 300px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .rump-orphan-results-table th:nth-child(2),
    .rump-orphan-results-table td:nth-child(2) {
        min-width: 80px;
    }

    .rump-orphan-results-table th:nth-child(3),
    .rump-orphan-results-table td:nth-child(3) {
        min-width: 80px;
    }

    .rump-orphan-results-table th:nth-child(4),
    .rump-orphan-results-table td:nth-child(4) {
        min-width: 100px;
    }

    /* Add Location column styling */
    .rump-orphan-results-table th:nth-child(5),
    .rump-orphan-results-table td:nth-child(5) {
        min-width: 80px;
    }

    /* File Statistics Styling */
    .rump-file-statistics {
        background: #f9f9f9;
        border: 1px solid #ddd;
        border-radius: 4px;
        padding: 20px;
        margin-bottom: 20px;
    }

    .rump-file-statistics h3 {
        margin-top: 0;
        margin-bottom: 15px;
        color: #333;
    }

    .rump-stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
        margin-top: 15px;
    }

    .rump-stat-section h4 {
        margin: 0 0 10px 0;
        color: #333;
        border-bottom: 1px solid #ddd;
        padding-bottom: 5px;
        font-size: 14px;
        font-weight: 600;
    }

    .rump-stat-item {
        display: flex;
        justify-content: space-between;
        padding: 4px 0;
        border-bottom: 1px solid #eee;
        font-size: 13px;
    }

    .rump-stat-item:last-child {
        border-bottom: none;
    }

    .rump-stat-label {
        font-weight: 500;
        color: #555;
    }

    .rump-stat-value {
        color: #666;
        font-size: 0.9em;
    }

    /* Table Controls Styling */
    .rump-table-controls {
        margin: 15px 0;
    }

    .rump-table-controls .button {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* Fix dashicon alignment in all buttons */
    .button .dashicons,
    .rump-table-controls .button .dashicons,
    .rump-button-group .button .dashicons {
        vertical-align: middle;
        line-height: 1;
        margin-top: -2px;
        width: 16px;
        height: 16px;
        font-size: 16px;
    }

    /* Primary scan button specific alignment */
    #rump-orphan-scan .dashicons {
        vertical-align: middle;
        line-height: 1;
        margin-top: -2px;
    }

    #rump-orphan-table-container {
        transition: all 0.3s ease;
    }

    /* 🚀 FLASHY PERFORMANCE METRICS STYLES */
    .rump-performance-dashboard {
        margin-top: 20px;
        padding: 20px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border-radius: 12px;
        color: white;
        box-shadow: 0 8px 32px rgba(102, 126, 234, 0.3);
    }

    .rump-metrics-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin-bottom: 20px;
    }

    .rump-metric-card {
        background: rgba(255, 255, 255, 0.1);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.2);
        border-radius: 8px;
        padding: 15px;
        text-align: center;
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }

    .rump-metric-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
    }

    .metric-icon {
        font-size: 24px;
        margin-bottom: 8px;
        display: block;
    }

    .metric-value {
        font-size: 24px;
        font-weight: bold;
        margin-bottom: 5px;
        color: #fff;
        text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
    }

    .metric-label {
        font-size: 12px;
        opacity: 0.8;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    /* FLASHY ANIMATIONS */
    @keyframes pulse-glow {

        0%,
        100% {
            box-shadow: 0 0 5px rgba(255, 255, 255, 0.5);
            transform: scale(1);
        }

        50% {
            box-shadow: 0 0 20px rgba(255, 255, 255, 0.8);
            transform: scale(1.02);
        }
    }

    @keyframes bounce-fade {

        0%,
        100% {
            transform: translateY(0) scale(1);
            opacity: 1;
        }

        50% {
            transform: translateY(-3px) scale(1.05);
            opacity: 0.9;
        }
    }

    @keyframes slide-up {
        0% {
            transform: translateY(10px);
            opacity: 0.7;
        }

        100% {
            transform: translateY(0);
            opacity: 1;
        }
    }

    @keyframes rotate-in {
        0% {
            transform: rotate(-5deg) scale(0.95);
        }

        100% {
            transform: rotate(0deg) scale(1);
        }
    }

    .pulse-glow {
        animation: pulse-glow 2s ease-in-out infinite;
    }

    .bounce-fade {
        animation: bounce-fade 1.5s ease-in-out infinite;
    }

    .slide-up {
        animation: slide-up 0.8s ease-out infinite alternate;
    }

    .rotate-in {
        animation: rotate-in 1.2s ease-in-out infinite alternate;
    }

    /* Performance Indicator Bar */
    .rump-performance-bar {
        text-align: center;
        padding: 12px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 8px;
        backdrop-filter: blur(5px);
    }

    .performance-indicator {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
    }

    .speed-label {
        font-weight: bold;
        font-size: 16px;
    }

    .speed-badge {
        padding: 6px 15px;
        border-radius: 20px;
        font-weight: bold;
        font-size: 14px;
        text-transform: uppercase;
        letter-spacing: 1px;
        transition: all 0.3s ease;
        display: inline-block;
    }

    /* Speed Badge Colors */
    .speed-badge.blazing {
        background: linear-gradient(45deg, #ff6b6b, #ee5a24);
        color: white;
        animation: blazing-pulse 1s ease-in-out infinite;
    }

    .speed-badge.fast {
        background: linear-gradient(45deg, #2ecc71, #27ae60);
        color: white;
    }

    .speed-badge.normal {
        background: linear-gradient(45deg, #3498db, #2980b9);
        color: white;
    }

    .speed-badge.slow {
        background: linear-gradient(45deg, #f39c12, #e67e22);
        color: white;
    }

    .speed-badge.crawling {
        background: linear-gradient(45deg, #e74c3c, #c0392b);
        color: white;
        animation: crawling-blink 2s ease-in-out infinite;
    }

    @keyframes blazing-pulse {

        0%,
        100% {
            transform: scale(1);
            box-shadow: 0 0 10px rgba(255, 107, 107, 0.6);
        }

        50% {
            transform: scale(1.1);
            box-shadow: 0 0 20px rgba(255, 107, 107, 1);
        }
    }

    @keyframes crawling-blink {

        0%,
        50%,
        100% {
            opacity: 1;
        }

        25%,
        75% {
            opacity: 0.7;
        }
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .rump-metrics-grid {
            grid-template-columns: repeat(2, 1fr);
        }

        .metric-value {
            font-size: 20px;
        }

        .performance-indicator {
            flex-direction: column;
            gap: 5px;
        }
    }
</style>

<script>
    /**
     * Orphan Image Cleaner JavaScript Handler
     * Manages all orphan cleaning operations without jQuery dependencies
     */
    class OrphanImageCleaner {
        constructor() {
            this.nonce = '<?php echo wp_create_nonce('rump_nonce'); ?>';
            this.selectedBackupId = null;
            this.ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';

            this.init();
        }

        /**
         * Initialize event listeners and load initial state
         */
        init() {
            // Primary action buttons
            document.getElementById('rump-orphan-scan').addEventListener('click', () => this.handleScan());
            document.getElementById('rump-orphan-cancel').addEventListener('click', () => this.cancelScan());
            document.getElementById('rump-orphan-clean-backup').addEventListener('click', () => this.handleClean(false));
            document.getElementById('rump-orphan-clean-permanent').addEventListener('click', () => this.handleClean(true));

            // Backup management buttons
            document.getElementById('rump-orphan-restore').addEventListener('click', () => this.handleRestore(false));
            document.getElementById('rump-orphan-restore-delete').addEventListener('click', () => this.handleRestore(true));

            // Load existing backups on page load
            this.loadBackups();
        }

        /**
         * Handle orphan file scanning with chunked processing
         */
        async handleScan() {
            this.showProgress('Initializing scan...');
            this.hideSection('rump-orphan-clean-options');
            this.hideSection('rump-orphan-results');
            this.scanCancelled = false;

            // Show cancel button, hide scan button
            document.getElementById('rump-orphan-scan').style.display = 'none';
            document.getElementById('rump-orphan-cancel').style.display = 'inline-flex';

            try {
                // Initialize chunked scan
                const initResponse = await this.makeAjaxRequest('rump_orphan_scan_chunked_init', {});

                if (!initResponse.success) {
                    this.showError(initResponse.data || 'Failed to initialize scan');
                    return;
                }

                this.updateProgress('Starting scan...', 0, initResponse.data.scan_state.total_directories);

                // Process chunks until complete
                let scanComplete = false;
                let totalFilesScanned = 0;
                let totalOrphansFound = 0;
                let lastProgressTime = Date.now();

                while (!scanComplete && !this.scanCancelled) {
                    const chunkResponse = await this.makeAjaxRequest('rump_orphan_scan_chunked_continue', {});

                    if (!chunkResponse.success) {
                        this.showError(chunkResponse.data.message || 'Scan failed');
                        return;
                    }

                    const data = chunkResponse.data;
                    totalFilesScanned = data.total_files_scanned;
                    totalOrphansFound = data.orphaned_files_count;

                    // Update progress bar and status with more granular information
                    const progressPercent = Math.round((data.processed_directories / data.total_directories) * 100);
                    const progressText = `Scanning files... ${data.processed_directories}/${data.total_directories} directories`;

                    // Enhanced detail text showing chunk performance
                    let detailText = `${totalFilesScanned.toLocaleString()} files scanned, ${totalOrphansFound.toLocaleString()} orphans found`;

                    if (data.chunk_files_processed > 0) {
                        detailText += ` (${data.chunk_files_processed.toLocaleString()} files in this chunk)`;
                    }

                    this.updateProgress(progressText, data.processed_directories, data.total_directories, detailText);

                    // 🚀 UPDATE FLASHY PERFORMANCE METRICS
                    if (data.performance_metrics) {
                        this.updatePerformanceMetrics(data.performance_metrics, data.duration);
                    }

                    // Check if scan is complete
                    if (data.status === 'complete') {
                        scanComplete = true;

                        // Get final results for display
                        const resultsResponse = await this.makeAjaxRequest('rump_orphan_get_results', {});

                        if (resultsResponse.success) {
                            const orphanedFiles = resultsResponse.data.results;
                            this.displayScanResults({
                                orphaned_files: orphanedFiles,
                                total_size: data.total_orphaned_size,
                                message: data.message
                            });

                            if (orphanedFiles.length > 0) {
                                this.showSection('rump-orphan-clean-options');
                            }
                        }

                        this.showMessage(data.message, 'success');
                    } else {
                        // Brief pause between chunks to prevent overwhelming the server
                        await this.delay(100);
                    }

                    // Throttle progress updates to avoid excessive DOM manipulation
                    const now = Date.now();
                    if (now - lastProgressTime < 100) {
                        await this.delay(50);
                    }
                    lastProgressTime = now;
                }

                if (this.scanCancelled) {
                    this.showMessage('Scan cancelled by user.', 'warning');
                }

            } catch (error) {
                console.error('Scan error:', error);
                this.showError('An error occurred during scanning: ' + error.message);
            } finally {
                this.hideProgress();

                // Restore scan button, hide cancel button
                document.getElementById('rump-orphan-scan').style.display = 'inline-flex';
                document.getElementById('rump-orphan-cancel').style.display = 'none';
            }
        }

        /**
         * Cancel active operation (scan, cleanup, or restore)
         */
        async cancelScan() {
            // Determine which operation is active and cancel it
            try {
                const progressResponse = await this.makeAjaxRequest('rump_orphan_progress', {});

                if (progressResponse.success && progressResponse.data.type) {
                    const operationType = progressResponse.data.type;
                    let cancelAction = '';

                    switch (operationType) {
                        case 'scan':
                            cancelAction = 'rump_orphan_scan_chunked_cancel';
                            break;
                        case 'cleanup':
                            cancelAction = 'rump_orphan_cleanup_chunked_cancel';
                            break;
                        case 'restore':
                            cancelAction = 'rump_orphan_restore_chunked_cancel';
                            break;
                        default:
                            this.showMessage('No active operation to cancel.', 'warning');
                            return;
                    }

                    // Cancel the operation
                    const cancelResponse = await this.makeAjaxRequest(cancelAction, {});
                    this.scanCancelled = true;

                    const operationName = operationType.charAt(0).toUpperCase() + operationType.slice(1);
                    this.showMessage(`${operationName} operation cancelled.`, 'warning');
                }
            } catch (error) {
                console.error('Cancel operation error:', error);
                this.scanCancelled = true;
                this.showMessage('Operation cancelled.', 'warning');
            }
        }

        /**
         * Utility method for delays
         */
        delay(ms) {
            return new Promise(resolve => setTimeout(resolve, ms));
        }

        /**
         * Handle orphan file cleanup with backup
         */
        async handleClean(makePermanent = false) {
            // First check if a scan has been completed by checking server-side state
            try {
                const progressResponse = await this.makeAjaxRequest('rump_orphan_progress', {});

                if (!progressResponse.success ||
                    !progressResponse.data ||
                    progressResponse.data.type !== 'scan' ||
                    progressResponse.data.status !== 'complete' ||
                    progressResponse.data.orphaned_files === 0) {

                    this.showError('No completed scan found with orphaned files. Please run a scan first.');
                    return;
                }

                const fileCount = progressResponse.data.orphaned_files;
                const action = makePermanent ? 'permanent cleanup' : 'cleanup with backup';

                if (!confirm(`Are you sure you want to proceed with ${action} of ${fileCount} orphaned files?`)) {
                    return;
                }

            } catch (error) {
                console.error('Error checking scan status:', error);
                this.showError('Unable to verify scan status. Please run a scan first.');
                return;
            }

            this.showProgress(`Initializing ${makePermanent ? 'permanent cleanup' : 'cleanup with backup'}...`);
            this.hideSection('rump-orphan-clean-options');
            this.hideSection('rump-orphan-results');
            this.scanCancelled = false;

            // Show cancel button, hide action buttons
            this.toggleActionButtons(false);
            document.getElementById('rump-orphan-cancel').style.display = 'inline-flex';

            try {
                // Initialize chunked cleanup
                const initAction = makePermanent ?
                    'rump_orphan_cleanup_permanent_chunked_init' :
                    'rump_orphan_cleanup_chunked_init';

                const response = await this.makeAjaxRequest(initAction, {
                    // Files now retrieved from scan state server-side - no need to send them
                });

                if (!response.success) {
                    this.showError(response.data?.message || 'Cleanup initialization failed');
                    return;
                }

                // Start processing chunks
                await this.processCleanupChunks(makePermanent);

            } catch (error) {
                console.error('Cleanup error:', error);
                this.showError(`An error occurred during cleanup: ` + error.message);
            } finally {
                this.hideProgress();

                // Restore action buttons, hide cancel button
                this.toggleActionButtons(true);
                document.getElementById('rump-orphan-cancel').style.display = 'none';
            }
        }

        /**
         * Process cleanup chunks until completion
         */
        async processCleanupChunks(permanent = false) {
            let isComplete = false;

            while (!isComplete && !this.scanCancelled) {
                try {
                    const continueAction = permanent ?
                        'rump_orphan_cleanup_permanent_chunked_continue' :
                        'rump_orphan_cleanup_chunked_continue';

                    const response = await this.makeAjaxRequest(continueAction, {});

                    if (!response.success) {
                        this.showError(response.data?.message || 'Cleanup chunk processing failed');
                        break;
                    }

                    const progress = response.data;

                    // Update progress display
                    const percentage = progress.total_files > 0 ?
                        Math.round((progress.processed_files / progress.total_files) * 100) : 0;

                    const message = permanent ?
                        `Permanently deleting files... (${progress.processed_files}/${progress.total_files})` :
                        `Cleaning up with backup... (${progress.processed_files}/${progress.total_files})`;

                    const details = permanent ?
                        `Deleted: ${progress.deleted_count}, Errors: ${progress.error_count}` :
                        `Deleted: ${progress.deleted_count}, Backed up: ${progress.backed_up_count}, Errors: ${progress.error_count}`;

                    this.updateProgress(message, progress.processed_files, progress.total_files, details);

                    // Check if complete
                    if (progress.status === 'complete') {
                        isComplete = true;

                        // Show completion message
                        let successMessage = permanent ?
                            `Permanent cleanup completed! Deleted ${progress.deleted_count} files.` :
                            `Cleanup completed! Deleted ${progress.deleted_count} files, backed up ${progress.backed_up_count} files.`;

                        if (progress.backup_created && progress.backup_zip) {
                            successMessage += ` Backup saved as: ${progress.backup_zip}`;
                        }

                        if (progress.error_count > 0) {
                            successMessage += ` (${progress.error_count} errors encountered)`;
                        }

                        this.showMessage(successMessage, 'success');

                        // Refresh backups list
                        await this.loadBackups();

                    } else if (progress.status === 'cancelled') {
                        this.showMessage('Cleanup was cancelled.', 'warning');
                        break;
                    }

                    // Small delay to prevent overwhelming the server
                    await new Promise(resolve => setTimeout(resolve, 500));

                } catch (error) {
                    console.error('Cleanup chunk error:', error);
                    this.showError('Error processing cleanup chunk: ' + error.message);
                    break;
                }
            }
        }

        /**
         * Handle restore operations
         */
        async handleRestore(deleteBackup = false) {
            if (!this.selectedBackupId) {
                this.showError('Please select a backup to restore');
                return;
            }

            const action = deleteBackup ? 'restore and delete backup' : 'restore';
            if (!confirm(`Are you sure you want to ${action} from ${this.selectedBackupId}?`)) {
                return;
            }

            this.showProgress(`Initializing ${action}...`);
            this.scanCancelled = false;

            // Show cancel button, hide action buttons
            this.toggleActionButtons(false);
            document.getElementById('rump-orphan-cancel').style.display = 'inline-flex';

            try {
                // Initialize chunked restore
                const response = await this.makeAjaxRequest('rump_orphan_restore_chunked_init', {
                    backup_name: this.selectedBackupId,
                    delete_backup: deleteBackup ? 'true' : 'false'
                });

                if (!response.success) {
                    this.showError(response.data?.message || `${action} initialization failed`);
                    return;
                }

                // Start processing chunks
                await this.processRestoreChunks();

            } catch (error) {
                console.error('Restore error:', error);
                this.showError(`An error occurred during ${action}: ` + error.message);
            } finally {
                this.hideProgress();

                // Restore action buttons, hide cancel button
                this.toggleActionButtons(true);
                document.getElementById('rump-orphan-cancel').style.display = 'none';
            }
        }

        /**
         * Process restore chunks until completion
         */
        async processRestoreChunks() {
            let isComplete = false;

            while (!isComplete && !this.scanCancelled) {
                try {
                    const response = await this.makeAjaxRequest('rump_orphan_restore_chunked_continue', {});

                    if (!response.success) {
                        this.showError(response.data?.message || 'Restore chunk processing failed');
                        break;
                    }

                    const progress = response.data;

                    // Update progress display
                    const message = `Restoring files... (${progress.processed_files}/${progress.total_files})`;
                    const details = `Restored: ${progress.restored_count}, Errors: ${progress.error_count}`;

                    this.updateProgress(message, progress.processed_files, progress.total_files, details);

                    // Check if complete
                    if (progress.status === 'complete') {
                        isComplete = true;

                        // Show completion message
                        let successMessage = `Restore completed! Restored ${progress.restored_count} files from ${progress.backup_name}.`;

                        if (progress.error_count > 0) {
                            successMessage += ` (${progress.error_count} errors encountered)`;
                        }

                        this.showMessage(successMessage, 'success');

                        // Refresh backups list in case backup was deleted
                        await this.loadBackups();

                    } else if (progress.status === 'cancelled') {
                        this.showMessage('Restore was cancelled.', 'warning');
                        break;
                    }

                    // Small delay to prevent overwhelming the server
                    await new Promise(resolve => setTimeout(resolve, 500));

                } catch (error) {
                    console.error('Restore chunk error:', error);
                    this.showError('Error processing restore chunk: ' + error.message);
                    break;
                }
            }
        }

        /**
         * Display scan results with collapsible table and file statistics
         */
        displayScanResults(data) {
            const summaryContainer = document.getElementById('rump-orphan-results-summary');
            const contentContainer = document.getElementById('rump-orphan-results-content');

            if (data.orphaned_files.length === 0) {
                summaryContainer.innerHTML = `
                <div class="notice notice-success">
                    <p><strong>No orphaned files found!</strong> Your media library is clean.</p>
                </div>
            `;
                contentContainer.innerHTML = '';
            } else {
                // Generate file distribution statistics
                const stats = this.generateFileStatistics(data.orphaned_files);

                summaryContainer.innerHTML = `
                <div class="notice notice-warning">
                    <p><strong>Found ${data.orphaned_files.length} orphaned files</strong> totaling ${this.formatBytes(data.total_size)}</p>
                </div>
            `;

                let contentHtml = `
                <div class="rump-file-statistics">
                    <h3>File Distribution</h3>
                    <div class="rump-stats-grid">
                        ${this.renderFileStatistics(stats)}
                    </div>
                </div>
                
                <div class="rump-table-controls">
                    <button id="rump-toggle-table" class="button button-secondary" data-file-count="${data.orphaned_files.length}">
                        <span class="dashicons dashicons-arrow-down-alt2"></span>
                        Show File Details (${data.orphaned_files.length} files)
                    </button>
                </div>
                
                <div id="rump-orphan-table-container" class="rump-table-container" style="display: none;">
                    <table class="rump-orphan-results-table">
                        <thead>
                            <tr>
                                <th>Filename</th>
                                <th>Size</th>
                                <th>Type</th>
                                <th>Dimensions</th>
                                <th>Location</th>
                            </tr>
                        </thead>
                        <tbody>
                `;

                data.orphaned_files.forEach(file => {
                    const location = this.extractLocationFromPath(file.relative_path || file.path);
                    contentHtml += `
                        <tr>
                            <td title="${this.escapeHtml(file.filename)}">${this.escapeHtml(file.filename)}</td>
                            <td>${this.formatBytes(file.size)}</td>
                            <td>${this.escapeHtml(file.type)}</td>
                            <td>${this.escapeHtml(file.dimensions)}</td>
                            <td>${this.escapeHtml(location)}</td>
                        </tr>
                    `;
                });

                contentHtml += `
                        </tbody>
                    </table>
                </div>
            `;

                contentContainer.innerHTML = contentHtml;

                // Add toggle functionality
                this.initializeTableToggle();
            }

            this.showSection('rump-orphan-results');
        }

        /**
         * Generate file distribution statistics
         */
        generateFileStatistics(files) {
            const stats = {
                byYear: {},
                byYearMonth: {},
                byType: {},
                totalSize: 0
            };

            files.forEach(file => {
                const location = this.extractLocationFromPath(file.relative_path || file.path);
                const [year, month] = location.split('/');

                // By year
                if (year && year.match(/^20\d{2}$/)) {
                    if (!stats.byYear[year]) {
                        stats.byYear[year] = {
                            count: 0,
                            size: 0
                        };
                    }
                    stats.byYear[year].count++;
                    stats.byYear[year].size += file.size;

                    // By year/month
                    if (month) {
                        const yearMonth = `${year}/${month}`;
                        if (!stats.byYearMonth[yearMonth]) {
                            stats.byYearMonth[yearMonth] = {
                                count: 0,
                                size: 0
                            };
                        }
                        stats.byYearMonth[yearMonth].count++;
                        stats.byYearMonth[yearMonth].size += file.size;
                    }
                }

                // By type
                if (!stats.byType[file.type]) {
                    stats.byType[file.type] = {
                        count: 0,
                        size: 0
                    };
                }
                stats.byType[file.type].count++;
                stats.byType[file.type].size += file.size;

                stats.totalSize += file.size;
            });

            return stats;
        }

        /**
         * Render file statistics HTML
         */
        renderFileStatistics(stats) {
            let html = '<div class="rump-stat-section">';
            html += '<h4>By Year</h4>';

            // Sort years in descending order
            const sortedYears = Object.keys(stats.byYear).sort((a, b) => b.localeCompare(a));

            sortedYears.forEach(year => {
                const yearData = stats.byYear[year];
                html += `
                    <div class="rump-stat-item">
                        <span class="rump-stat-label">${year}:</span>
                        <span class="rump-stat-value">${yearData.count} files (${this.formatBytes(yearData.size)})</span>
                    </div>
                `;
            });

            html += '</div>';

            // Show top 10 year/month combinations
            const sortedYearMonths = Object.entries(stats.byYearMonth)
                .sort((a, b) => b[1].count - a[1].count)
                .slice(0, 10);

            if (sortedYearMonths.length > 0) {
                html += '<div class="rump-stat-section">';
                html += '<h4>Top Months</h4>';

                sortedYearMonths.forEach(([yearMonth, data]) => {
                    html += `
                        <div class="rump-stat-item">
                            <span class="rump-stat-label">${yearMonth}:</span>
                            <span class="rump-stat-value">${data.count} files (${this.formatBytes(data.size)})</span>
                        </div>
                    `;
                });

                html += '</div>';
            }

            // File types
            html += '<div class="rump-stat-section">';
            html += '<h4>By Type</h4>';

            const sortedTypes = Object.entries(stats.byType)
                .sort((a, b) => b[1].count - a[1].count);

            sortedTypes.forEach(([type, data]) => {
                html += `
                    <div class="rump-stat-item">
                        <span class="rump-stat-label">${type}:</span>
                        <span class="rump-stat-value">${data.count} files (${this.formatBytes(data.size)})</span>
                    </div>
                `;
            });

            html += '</div>';

            return html;
        }

        /**
         * Extract year/month location from file path
         */
        extractLocationFromPath(path) {
            // Extract WordPress year/month structure (e.g., "/2023/01/")
            const match = path.match(/\/(\d{4})\/(\d{2})\//);
            if (match) {
                return `${match[1]}/${match[2]}`;
            }

            // Fallback: try to extract just year
            const yearMatch = path.match(/\/(\d{4})\//);
            if (yearMatch) {
                return yearMatch[1];
            }

            return 'Unknown';
        }

        /**
         * Initialize table toggle functionality
         */
        initializeTableToggle() {
            const toggleButton = document.getElementById('rump-toggle-table');
            const tableContainer = document.getElementById('rump-orphan-table-container');

            if (toggleButton && tableContainer) {
                toggleButton.addEventListener('click', () => {
                    const isVisible = tableContainer.style.display !== 'none';

                    if (isVisible) {
                        tableContainer.style.display = 'none';
                        const fileCount = toggleButton.dataset.fileCount || '0';
                        toggleButton.innerHTML = `
                            <span class="dashicons dashicons-arrow-down-alt2"></span>
                            Show File Details (${fileCount} files)
                        `;
                    } else {
                        tableContainer.style.display = 'block';
                        toggleButton.innerHTML = `
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                            Hide File Details
                        `;
                    }
                });
            }
        }

        /**
         * Display cleanup results
         */
        displayCleanResults(data) {
            const summaryContainer = document.getElementById('rump-orphan-results-summary');

            let message;
            let noticeClass = 'notice-success';

            if (data.backed_up && data.backed_up > 0) {
                if (data.backup_zip) {
                    message = `Successfully deleted ${data.deleted} files and created ZIP backup (${data.backed_up} files backed up)`;
                } else if (data.zip_error) {
                    // ZIP creation failed, but directory backup exists
                    message = `Successfully deleted ${data.deleted} files and created directory backup. ZIP creation failed: ${data.zip_error}`;
                    noticeClass = 'notice-warning';
                } else {
                    message = `Successfully deleted ${data.deleted} files and created backup (${data.backed_up} files backed up)`;
                }
            } else {
                message = `Successfully deleted ${data.deleted} files permanently`;
            }

            // Add disk space warning if ZIP failed due to space issues
            if (data.zip_error && data.zip_error.includes('space')) {
                message += '<br><small><strong>Tip:</strong> Free up disk space and try again to create compressed ZIP backups.</small>';
            }

            summaryContainer.innerHTML = `
            <div class="notice ${noticeClass}">
                <p><strong>${message}</strong></p>
            </div>
        `;
        }

        /**
         * Display restore results
         */
        displayRestoreResults(data) {
            const summaryContainer = document.getElementById('rump-orphan-results-summary');

            summaryContainer.innerHTML = `
            <div class="notice notice-success">
                <p><strong>Successfully restored ${data.restored} files from backup</strong></p>
            </div>
        `;
        }

        /**
         * Handle backup deletion
         */
        async handleDeleteBackup(backupName) {
            if (!confirm(`Are you sure you want to delete the backup "${backupName}"?\n\nThis action cannot be undone.`)) {
                return;
            }

            this.showProgress('Deleting backup...');

            try {
                const response = await this.makeAjaxRequest('rump_orphan_delete_backup', {
                    backup_name: backupName
                });

                if (response.success) {
                    this.showSuccessMessage(`Backup "${backupName}" deleted successfully`);
                    this.loadBackups(); // Refresh backup list
                } else {
                    this.showError(response.data || 'Failed to delete backup');
                }
            } catch (error) {
                this.showError('An error occurred while deleting backup: ' + error.message);
            } finally {
                this.hideProgress();
            }
        }

        /**
         * Show success message
         */
        showSuccessMessage(message) {
            const summaryContainer = document.getElementById('rump-orphan-results-summary');
            summaryContainer.innerHTML = `
            <div class="notice notice-success">
                <p><strong>${this.escapeHtml(message)}</strong></p>
            </div>
        `;
            this.showSection('rump-orphan-results');
        }

        /**
         * Display backup list
         */
        displayBackupList(backups) {
            const backupListContainer = document.getElementById('rump-orphan-backup-list');

            let html = '';
            backups.forEach(backup => {
                const backupDate = new Date(backup.created * 1000).toLocaleString();
                const isZip = backup.type === 'zip';
                const icon = isZip ? 'dashicons-archive' : 'dashicons-backup';
                const typeLabel = isZip ? 'ZIP Backup' : 'Directory Backup';
                const fileCountText = backup.file_count ? ` • ${backup.file_count} files` : '';

                // Restoration status
                let restoredBadge = '';
                if (backup.restored && backup.restored_at) {
                    const restoredDate = new Date(backup.restored_at).toLocaleString();
                    restoredBadge = `<div class="rump-backup-status restored">✅ Restored on ${restoredDate}</div>`;
                }

                // Delete button (only for ZIP backups for now)
                const deleteButton = isZip ? `
                    <button class="rump-delete-backup button button-link-delete" 
                            data-backup-name="${backup.name}" 
                            title="Delete backup">
                        <span class="dashicons dashicons-trash"></span>
                    </button>
                ` : '';

                html += `
                <div class="rump-backup-item" data-backup-id="${backup.name}">
                    <div class="rump-backup-info">
                        <div class="rump-backup-date">${backupDate}</div>
                        <div class="rump-backup-details">${typeLabel}${fileCountText} • ${this.formatBytes(backup.size)}</div>
                        ${restoredBadge}
                        <div class="rump-backup-name">${backup.name}</div>
                    </div>
                    <div class="rump-backup-actions">
                        <span class="dashicons ${icon}"></span>
                        ${deleteButton}
                    </div>
                </div>
            `;
            });

            backupListContainer.innerHTML = html;

            // Add click handlers for backup selection
            backupListContainer.querySelectorAll('.rump-backup-item').forEach(item => {
                item.addEventListener('click', (e) => {
                    // Don't select if clicking delete button
                    if (e.target.closest('.rump-delete-backup')) {
                        return;
                    }

                    // Remove previous selection
                    backupListContainer.querySelectorAll('.rump-backup-item').forEach(el => {
                        el.classList.remove('selected');
                    });

                    // Select current item
                    item.classList.add('selected');
                    this.selectedBackupId = item.dataset.backupId;

                    // Show backup actions
                    this.showSection('rump-backup-actions');
                });
            });

            // Add click handlers for delete buttons
            backupListContainer.querySelectorAll('.rump-delete-backup').forEach(button => {
                button.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const backupName = button.dataset.backupName;
                    this.handleDeleteBackup(backupName);
                });
            });
        }

        /**
         * Show progress indicator
         */
        showProgress(message) {
            const progressContainer = document.getElementById('rump-orphan-progress-container');
            const progressText = progressContainer.querySelector('.rump-progress-text');

            progressText.textContent = message;
            progressContainer.style.display = 'block';
        }

        /**
         * Hide progress indicator
         */
        hideProgress() {
            document.getElementById('rump-orphan-progress-container').style.display = 'none';
            // Also hide performance metrics
            const metricsContainer = document.getElementById('rump-performance-metrics');
            if (metricsContainer) {
                metricsContainer.style.display = 'none';
            }
        }

        /**
         * Update progress indicator with detailed information
         */
        updateProgress(message, current = 0, total = 0, details = '') {
            const progressContainer = document.getElementById('rump-orphan-progress-container');
            const progressText = progressContainer.querySelector('.rump-progress-text');
            const progressBar = progressContainer.querySelector('.rump-progress-bar');
            const scanDetails = progressContainer.querySelector('.rump-scan-details');

            progressText.textContent = message;

            if (total > 0) {
                const percentage = Math.round((current / total) * 100);
                progressBar.style.width = percentage + '%';
            }

            if (details && scanDetails) {
                scanDetails.textContent = details;
            }

            progressContainer.style.display = 'block';
        }

        /**
         * 🚀 UPDATE FLASHY PERFORMANCE METRICS
         */
        updatePerformanceMetrics(metrics, duration) {
            const metricsContainer = document.getElementById('rump-performance-metrics');

            // Show the performance dashboard
            metricsContainer.style.display = 'block';

            // Update individual metrics
            this.updateMetricValue('rump-files-per-second',
                metrics.files_per_second ? metrics.files_per_second.toFixed(1) : '--');

            this.updateMetricValue('rump-avg-time-per-file',
                metrics.average_time_per_file ? (metrics.average_time_per_file * 1000).toFixed(1) + 'ms' : '--');

            this.updateMetricValue('rump-time-remaining',
                metrics.time_remaining_seconds ? this.formatTimeRemaining(metrics.time_remaining_seconds) : '--');

            // Database performance
            let dbText = '--';
            if (metrics.database_checks_count > 0) {
                const avgDbTime = (metrics.database_check_time_total / metrics.database_checks_count * 1000).toFixed(1);
                dbText = `${metrics.database_checks_count} (${avgDbTime}ms avg)`;
            }
            this.updateMetricValue('rump-db-performance', dbText);

            // Update performance indicator
            this.updateSpeedBadge(metrics.files_per_second);
        }

        /**
         * Update individual metric value with animation
         */
        updateMetricValue(elementId, value) {
            const element = document.getElementById(elementId);
            if (element && element.textContent !== value) {
                // Add flash effect
                element.style.transform = 'scale(1.2)';
                element.style.color = '#ffd700';

                setTimeout(() => {
                    element.textContent = value;
                    element.style.transform = 'scale(1)';
                    element.style.color = '#fff';
                }, 150);
            }
        }

        /**
         * Update speed badge based on performance
         */
        updateSpeedBadge(filesPerSecond) {
            const badge = document.getElementById('rump-speed-badge');
            if (!badge) return;

            // Remove all speed classes
            badge.className = 'speed-badge';

            let speedText = 'Initializing...';
            let speedClass = 'normal';

            if (filesPerSecond) {
                if (filesPerSecond >= 50) {
                    speedText = 'BLAZING FAST! 🔥';
                    speedClass = 'blazing';
                } else if (filesPerSecond >= 20) {
                    speedText = 'Fast 🚀';
                    speedClass = 'fast';
                } else if (filesPerSecond >= 10) {
                    speedText = 'Normal ⚡';
                    speedClass = 'normal';
                } else if (filesPerSecond >= 5) {
                    speedText = 'Slow 🐌';
                    speedClass = 'slow';
                } else {
                    speedText = 'Crawling 🐛';
                    speedClass = 'crawling';
                }
            }

            badge.textContent = speedText;
            badge.classList.add(speedClass);
        }

        /**
         * Format time remaining in human readable format
         */
        formatTimeRemaining(seconds) {
            if (seconds < 60) {
                return Math.round(seconds) + 's';
            } else if (seconds < 3600) {
                const minutes = Math.floor(seconds / 60);
                const remainingSeconds = Math.round(seconds % 60);
                return `${minutes}m ${remainingSeconds}s`;
            } else {
                const hours = Math.floor(seconds / 3600);
                const remainingMinutes = Math.floor((seconds % 3600) / 60);
                return `${hours}h ${remainingMinutes}m`;
            }
        }

        /**
         * Show message with different types (success, warning, error)
         */
        showMessage(message, type = 'info') {
            const summaryContainer = document.getElementById('rump-orphan-results-summary');
            let noticeClass = 'notice-info';

            switch (type) {
                case 'success':
                    noticeClass = 'notice-success';
                    break;
                case 'warning':
                    noticeClass = 'notice-warning';
                    break;
                case 'error':
                    noticeClass = 'notice-error';
                    break;
                default:
                    noticeClass = 'notice-info';
            }

            summaryContainer.innerHTML = `
                <div class="notice ${noticeClass}">
                    <p><strong>${this.escapeHtml(message)}</strong></p>
                </div>
            `;
            this.showSection('rump-orphan-results');
        }

        /**
         * Show section
         */
        showSection(sectionId) {
            document.getElementById(sectionId).style.display = 'block';
        }

        /**
         * Hide section
         */
        hideSection(sectionId) {
            document.getElementById(sectionId).style.display = 'none';
        }

        /**
         * Show error message
         */
        showError(message) {
            const summaryContainer = document.getElementById('rump-orphan-results-summary');
            summaryContainer.innerHTML = `
            <div class="notice notice-error">
                <p><strong>Error:</strong> ${this.escapeHtml(message)}</p>
            </div>
        `;
            this.showSection('rump-orphan-results');
        }

        /**
         * Make AJAX request
         */
        async makeAjaxRequest(action, data = {}) {
            const formData = new FormData();
            formData.append('action', action);
            formData.append('nonce', this.nonce);

            // Add additional data
            Object.keys(data).forEach(key => {
                formData.append(key, data[key]);
            });

            const response = await fetch(this.ajaxUrl, {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            return await response.json();
        }

        /**
         * Format bytes to human readable format
         */
        formatBytes(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        /**
         * Escape HTML to prevent XSS
         */
        escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        /**
         * Toggle action buttons
         */
        toggleActionButtons(show = true) {
            const buttons = [
                'rump-orphan-scan',
                'rump-orphan-clean-backup',
                'rump-orphan-clean-permanent'
            ];

            buttons.forEach(buttonId => {
                const button = document.getElementById(buttonId);
                if (button) {
                    button.style.display = show ? 'inline-flex' : 'none';
                }
            });
        }

        /**
         * Load backups for the backup list
         */
        async loadBackups() {
            try {
                const response = await this.makeAjaxRequest('rump_orphan_get_backups', {});

                if (response.success && response.data.backups.length > 0) {
                    this.displayBackupList(response.data.backups);
                    this.showSection('rump-orphan-backup-section');
                } else {
                    this.hideSection('rump-orphan-backup-section');
                }
            } catch (error) {
                console.error('Failed to load backup list:', error);
            }
        }
    }

    // Initialize when DOM is ready
    document.addEventListener('DOMContentLoaded', function() {
        new OrphanImageCleaner();
    });
</script>