<?php

namespace RemoveUnusedMediaPro;

use WP_Screen;

/**
 * Handles plugin assets registration and localization.
 */
class Assets {
    private string $plugin_url;
    private string $plugin_path;
    private string $assets_version;

    public function __construct() {
        $this->plugin_url = plugin_dir_url(dirname(__FILE__));
        $this->plugin_path = plugin_dir_path(dirname(__FILE__));
        $this->assets_version = defined('RUMP_VERSION') ? RUMP_VERSION : '1.0.0';

        // Hook into admin scripts enqueue
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts_and_styles']);

        // Note: Build process logic (like maybe_build_assets) would go here if implemented
    }

    /**
     * Enqueues the main admin scripts and styles for RUMP pages.
     *
     * @param string $hook_suffix The current admin page hook.
     */
    public function enqueue_admin_scripts_and_styles(string $hook_suffix): void {
        $screen = get_current_screen();

        if (!$screen instanceof WP_Screen) {
            return;
        }

        // Define the screen IDs for this plugin's pages
        $rump_screen_ids = [
            'toplevel_page_remove-unused-media-pro',
            'unused-media_page_remove-unused-media-pro',
            'unused-media_page_remove-unused-media-pro-breakdown',
            'unused-media_page_remove-unused-media-pro-results',
            'unused-media_page_remove-unused-media-pro-trash',
            'unused-media_page_remove-unused-media-pro-backups',
            'unused-media_page_remove-unused-media-pro-settings',
            'unused-media_page_remove-unused-media-pro-logs',
        ];

        // Only load on RUMP plugin pages
        if (!in_array($screen->id, $rump_screen_ids, true)) {
            return;
        }

        // --- Enqueue Styles ---
        $css_file_path = $this->plugin_path . 'admin/css/admin-styles.css';
        if (file_exists($css_file_path)) {
            wp_enqueue_style(
                'rump-admin-styles',
                $this->plugin_url . 'admin/css/admin-styles.css',
                [],
                $this->assets_version,
                'all'
            );
        }

        // --- Enqueue Scripts ---
        $js_file_path = $this->plugin_path . 'admin/js/admin.js';
        if (file_exists($js_file_path)) {
            wp_enqueue_script(
                'rump-admin-script', // Single handle for main admin JS
                $this->plugin_url . 'admin/js/admin.js',
                ['wp-i18n'], // Add other WP script dependencies if needed (e.g., jquery?)
                $this->assets_version,
                true // Load in footer
            );

            // Localize the main script
            $this->localize_script('rump-admin-script', $screen->id);
        }

        // Enqueue page-specific scripts and their dependencies
        $this->enqueue_page_specific_scripts($screen);
    }

    /**
     * Enqueues scripts specific to certain admin pages.
     *
     * @param WP_Screen $screen The current admin screen object.
     */
    private function enqueue_page_specific_scripts(WP_Screen $screen): void {
        // Breakdown Page: Chart.js and stats-display.js
        if ($screen->id === 'unused-media_page_remove-unused-media-pro-breakdown') {
            $this->enqueue_chart_js();
            $this->enqueue_stats_display_script();
        }

        // Results Page: results-actions.js
        if ($screen->id === 'unused-media_page_remove-unused-media-pro-results') {
            $this->enqueue_results_actions_script();
            $this->enqueue_results_search_script();
        }

        // Logs Page: logs-actions.js
        if ($screen->id === 'unused-media_page_remove-unused-media-pro-logs') {
            $this->enqueue_logs_actions_script();
        }

        // Dashboard Page: scan-controls.js
        if ($screen->id === 'toplevel_page_remove-unused-media-pro') {
            $this->enqueue_scan_controls_script();
        }

        // Add other page-specific scripts here...
        // e.g., trash page, settings page etc.
    }

    /**
     * Enqueues Chart.js library.
     */
    private function enqueue_chart_js(): void {
        wp_enqueue_script(
            'rump-chartjs',
            'https://cdn.jsdelivr.net/npm/chart.js@2.9.4/dist/Chart.min.js', // Consider self-hosting or using WP bundled if available
            [], // No WP dependencies for Chart.js itself
            '2.9.4',
            true
        );
    }

    /**
     * Enqueues the script for the Media Breakdown page (stats display & verification).
     */
    private function enqueue_stats_display_script(): void {
        // Register the UnusedMediaHandler as a module
        $unused_handler_path = $this->plugin_path . 'admin/js/media-breakdown/unused-media-handler.js';
        if (file_exists($unused_handler_path)) {
            wp_register_script_module(
                '@rump/unused-media-handler', // New module ID
                $this->plugin_url . 'admin/js/media-breakdown/unused-media-handler.js',
                [], // No module dependencies for this one
                $this->assets_version
            );
        }

        // Enqueue stats-display.js as a module that depends on @rump/unused-media-handler
        $stats_display_path = $this->plugin_path . 'admin/js/media-breakdown/stats-display.js';
        if (file_exists($stats_display_path)) {
            wp_enqueue_script_module(
                '@rump/stats-display', // New module ID
                $this->plugin_url . 'admin/js/media-breakdown/stats-display.js',
                ['@rump/unused-media-handler'], // Module dependency
                $this->assets_version
            );
            // Note: Classic script dependencies like 'rump-admin-script' and 'rump-chartjs'
            // are enqueued separately as regular scripts and should be available.
            // wp_set_script_translations might have issues with modules (see dev notes for WP 6.5).
            // We keep it for now; if translations break, strings may need to move to rumpLocalizedData.
            wp_set_script_translations('@rump/stats-display', 'remove-unused-media-pro');
        }
    }

    /**
     * Enqueues the script for the Results page search.
     */
    private function enqueue_results_search_script(): void {
        $js_file_path = $this->plugin_path . 'admin/js/results/results-search.js';
        if (file_exists($js_file_path)) {
            wp_enqueue_script(
                'rump-results-search',
                $this->plugin_url . 'admin/js/results/results-search.js',
                ['rump-admin-script', 'wp-i18n'],
                $this->assets_version,
                true
            );
            wp_set_script_translations('rump-results-search', 'remove-unused-media-pro');
        }
    }

    /**
     * Enqueues the script for the Results page actions.
     */
    private function enqueue_results_actions_script(): void {
        $js_file_path = $this->plugin_path . 'admin/js/results/results-actions.js';
        if (file_exists($js_file_path)) {
            wp_enqueue_script(
                'rump-results-actions',
                $this->plugin_url . 'admin/js/results/results-actions.js',
                ['rump-admin-script', 'wp-i18n'], // Depends on main script (for localized data) and i18n
                $this->assets_version,
                true
            );
            wp_set_script_translations('rump-results-actions', 'remove-unused-media-pro');
        }
    }

    /**
     * Enqueues the script for the Logs page actions.
     */
    private function enqueue_logs_actions_script(): void {
        $js_file_path = $this->plugin_path . 'admin/js/logs/logs-actions.js';
        if (file_exists($js_file_path)) {
            wp_enqueue_script(
                'rump-logs-actions',
                $this->plugin_url . 'admin/js/logs/logs-actions.js',
                ['rump-admin-script', 'wp-i18n'], // Depends on main script (for localized data) and i18n
                $this->assets_version,
                true
            );
            wp_set_script_translations('rump-logs-actions', 'remove-unused-media-pro');
        }
    }

    /**
     * Enqueues the script for the Dashboard scan controls.
     */
    private function enqueue_scan_controls_script(): void {
        $js_file_path = $this->plugin_path . 'admin/js/dashboard/scan-controls.js';
        if (file_exists($js_file_path)) {
            wp_enqueue_script(
                'rump-scan-controls',
                $this->plugin_url . 'admin/js/dashboard/scan-controls.js',
                ['rump-admin-script', 'wp-i18n'], // Depends on main script (for localized data) and i18n
                $this->assets_version,
                true
            );
            wp_set_script_translations('rump-scan-controls', 'remove-unused-media-pro');
        }
    }

    /**
     * Localizes the main admin script with common data.
     *
     * @param string $handle The script handle to attach data to.
     * @param string $current_screen_id The ID of the current admin screen.
     */
    private function localize_script(string $handle, string $current_screen_id): void {
        // Check if Util class exists before calling get_batch_size
        $batch_size = 50;
        if (class_exists('RemoveUnusedMediaPro\\Util')) {
            $batch_size = Util::get_batch_size();
        }

        $localized_data = [
            'ajax_url' => admin_url('admin-ajax.php'),
            'current_screen_id' => $current_screen_id, // Pass screen ID to JS
            'nonces' => [
                'general' => wp_create_nonce('rump_nonce'),
                'updateSetting' => wp_create_nonce('rump_update_setting'),
                'deleteMedia' => wp_create_nonce('rump_delete_media'),
                'verifyStatistic' => wp_create_nonce('rump_verify_statistic'),
                'exportReport' => wp_create_nonce('rump_export_verification_report'),
                'clearLogs' => wp_create_nonce('rump_clear_logs'),
                'scanControl' => wp_create_nonce('rump_scan_control'),
                // Add other specific nonces here
                'trashAction' => wp_create_nonce('rump_trash_action'),
                'backupAction' => wp_create_nonce('rump_backup_action'),
                'searchResults' => wp_create_nonce('rump_search_results'),
            ],
            'strings' => [
                // Consolidated list of strings needed across different JS files
                'confirmDelete' => __('Are you sure you want to delete these files? This action cannot be undone.', 'remove-unused-media-pro'),
                'confirmSingleDelete' => __('Are you sure you want to delete this file? This action cannot be undone.', 'remove-unused-media-pro'),
                'confirmTrash' => __('Are you sure you want to move these files to trash?', 'remove-unused-media-pro'),
                'confirmSingleTrash' => __('Are you sure you want to move this file to trash?', 'remove-unused-media-pro'),
                'processing' => __('Processing...', 'remove-unused-media-pro'),
                'success' => __('Success!', 'remove-unused-media-pro'),
                'error' => __('Error!', 'remove-unused-media-pro'),
                'deleteText' => __('Delete', 'remove-unused-media-pro'),
                'moveToTrashText' => __('Move to Trash', 'remove-unused-media-pro'),
                'viewText' => __('View', 'remove-unused-media-pro'),
                'reloadPage' => __('Reload Page', 'remove-unused-media-pro'),
                'ajaxError' => __('Error communicating with the server. Please try again.', 'remove-unused-media-pro'),
                'viewResults' => __('View Results', 'remove-unused-media-pro'),
                'confirmStartScan' => __('This will start a new full scan, which can take some time. Are you sure?', 'remove-unused-media-pro'),
                'resumeScanMessage' => __('A previous scan was interrupted. Would you like to resume from where it left off?', 'remove-unused-media-pro'),
                'resumingScan' => __('Resuming scan...', 'remove-unused-media-pro'),
                'processingBatchMessage' => __('Processing batch...', 'remove-unused-media-pro'),
                'scanComplete' => __('Scan complete!', 'remove-unused-media-pro'),
                'scanError' => __('An error occurred during the scan.', 'remove-unused-media-pro'),
                'tryAgain' => __('Try Again', 'remove-unused-media-pro'),
                'resumeScan' => __('Resume Scan', 'remove-unused-media-pro'),
                'stopScanConfirm' => __('Are you sure you want to stop the current scan?', 'remove-unused-media-pro'),
                'noItemsSelected' => __('Please select at least one item.', 'remove-unused-media-pro'),
                'confirmBulkDelete' => __('Are you sure you want to delete all selected files? This action cannot be undone.', 'remove-unused-media-pro'),
                'viewOnSite' => __('View on Site', 'remove-unused-media-pro'),
                'confirmClearLogs' => __('Are you sure you want to clear all logs? This cannot be undone.', 'remove-unused-media-pro'),
                'noLogsFound' => __('No logs found.', 'remove-unused-media-pro'),
                'closeModal' => __('Close', 'remove-unused-media-pro'),
                'verifyError' => __('Could not load verification data.', 'remove-unused-media-pro'),
                'loadingData' => __('Loading data...', 'remove-unused-media-pro'),
                'loadMore' => __('Load More', 'remove-unused-media-pro'),
                'confidenceLabel' => __('Confidence:', 'remove-unused-media-pro'),
                'totalFoundLabel' => __('Total Found:', 'remove-unused-media-pro'),
                // Add any other commonly needed strings
            ],
            'batch_size' => $batch_size,
            'results_url' => admin_url('admin.php?page=remove-unused-media-pro-results'),
            'home_url' => home_url(),
            'chartConfig' => [], // Placeholder, will be populated on breakdown page if needed
            'stats' => [], // Placeholder
        ];

        // Add breakdown-specific data if on that page
        if ($current_screen_id === 'unused-media_page_remove-unused-media-pro-breakdown' && class_exists('RemoveUnusedMediaPro\\Data')) {
            $breakdown_data = $this->get_breakdown_localization_data();
            $localized_data['chartConfig'] = $breakdown_data['chartConfig'];
            $localized_data['stats'] = $breakdown_data['stats'];
            // Add specific strings needed only by stats-display.js
            $localized_data['strings']['verifyingTitle'] = __('Verifying', 'remove-unused-media-pro');
            $localized_data['strings']['clickToVerify'] = __('Click to verify', 'remove-unused-media-pro');
            $localized_data['strings']['featuredImagesLabel'] = __('Featured Images', 'remove-unused-media-pro');
            $localized_data['strings']['embeddedInContentLabel'] = __('Embedded in Content', 'remove-unused-media-pro');
            $localized_data['strings']['attachedToContentLabel'] = __('Attached to Content', 'remove-unused-media-pro');
            $localized_data['strings']['inCustomFieldsLabel'] = __('In Custom Fields', 'remove-unused-media-pro');
            $localized_data['strings']['acfImagesLabel'] = __('In ACF Fields', 'remove-unused-media-pro');
            $localized_data['strings']['inTaxonomiesLabel'] = __('In Taxonomies', 'remove-unused-media-pro');
            $localized_data['strings']['inWidgetsLabel'] = __('In Widgets', 'remove-unused-media-pro');
            $localized_data['strings']['inMenusLabel'] = __('In Menus', 'remove-unused-media-pro');
            $localized_data['strings']['unusedLabel'] = __('Unused', 'remove-unused-media-pro');
            $localized_data['strings']['exportReportTitle'] = __('Export Verification Report', 'remove-unused-media-pro');
            $localized_data['strings']['noSamplesFound'] = __('No samples found for this category.', 'remove-unused-media-pro');
            $localized_data['strings']['viewInMediaLibrary'] = __('View in Media Library', 'remove-unused-media-pro');
            $localized_data['strings']['viewOnSite'] = __('View on Site', 'remove-unused-media-pro'); // Already exists, but ensure consistency
            $localized_data['strings']['editPost'] = __('Edit Post', 'remove-unused-media-pro');
            $localized_data['strings']['editTerm'] = __('Edit Term', 'remove-unused-media-pro');
            $localized_data['strings']['editWidgetArea'] = __('Edit Widget Area', 'remove-unused-media-pro'); // Placeholder if needed
            $localized_data['strings']['editMenu'] = __('Edit Menu', 'remove-unused-media-pro'); // Placeholder if needed
            $localized_data['strings']['usedInPost'] = __('Used in Post:', 'remove-unused-media-pro');
            $localized_data['strings']['usedInTerm'] = __('Used in Term:', 'remove-unused-media-pro');
            $localized_data['strings']['usedInWidget'] = __('Used in Widget:', 'remove-unused-media-pro');
            $localized_data['strings']['usedInMenu'] = __('Used in Menu:', 'remove-unused-media-pro');
            $localized_data['strings']['usedAsFeatured'] = __('Used as Featured Image:', 'remove-unused-media-pro');
            $localized_data['strings']['usedInField'] = __('Used in Field:', 'remove-unused-media-pro');
        }

        if ($current_screen_id === 'unused-media_page_remove-unused-media-pro-results') {
            $localized_data['strings']['searching'] = __('Searching…', 'remove-unused-media-pro');
            $localized_data['strings']['searchError'] = __('Search failed. Please try again.', 'remove-unused-media-pro');
            $localized_data['strings']['searchNoResults'] = __('No matching unused media found.', 'remove-unused-media-pro');
            $localized_data['strings']['itemsCount'] = __('%d items', 'remove-unused-media-pro');
            $localized_data['strings']['searchResultSingular'] = __('%d result', 'remove-unused-media-pro');
            $localized_data['strings']['searchResultPlural'] = __('%d results', 'remove-unused-media-pro');
            $localized_data['strings']['searchStatusFound'] = __('Found %1$d of %2$d unused files matching your search.', 'remove-unused-media-pro');
        }

        wp_localize_script($handle, 'rumpLocalizedData', $localized_data);
        wp_set_script_translations($handle, 'remove-unused-media-pro');
    }

    /**
     * Prepares localization data specifically for the Media Breakdown page.
     *
     * @return array Associative array containing 'chartConfig' and 'stats'.
     */
    private function get_breakdown_localization_data(): array {
        $stats_data = get_transient('rump_media_usage_stats');

        // Default structure in case transient fails
        $default_stats = [
            'total' => null,
            'featured_images' => null,
            'embedded_in_content' => null,
            'attached_to_content' => null,
            'in_custom_fields' => null,
            'acf_images' => null,
            'in_taxonomies' => null,
            'in_widgets' => null,
            'in_menus' => null,
            'unused' => null,
            // 'taxonomies_detailed' => [], // No need to localize detailed term data for the chart
            // 'by_post_type' => [],      // No need to localize post type data for the chart
        ];

        // Use transient if available and is an array, otherwise use defaults
        $stats = (is_array($stats_data) && isset($stats_data['total'])) ? $stats_data : $default_stats;

        // Prepare data specifically for the chart
        $chart_labels = [];
        $chart_values = [];
        $label_map = [
            'featured_images' => __('Featured Images', 'remove-unused-media-pro'),
            'embedded_in_content' => __('Embedded in Content', 'remove-unused-media-pro'),
            'attached_to_content' => __('Attached to Content', 'remove-unused-media-pro'),
            'in_custom_fields' => __('In Custom Fields', 'remove-unused-media-pro'),
            'acf_images' => __('In ACF Fields', 'remove-unused-media-pro'),
            'in_taxonomies' => __('In Taxonomies', 'remove-unused-media-pro'),
            'in_widgets' => __('In Widgets', 'remove-unused-media-pro'),
            'in_menus' => __('In Menus', 'remove-unused-media-pro'),
            'unused' => __('Unused', 'remove-unused-media-pro'),
        ];

        foreach ($label_map as $key => $label) {
            // Only include categories present in the stats data and have a non-null value
            if (isset($stats[$key]) && $stats[$key] !== null) {
                $chart_labels[] = $label;
                // Ensure value is numeric, default to 0 if not
                $chart_values[] = is_numeric($stats[$key]) ? (int) $stats[$key] : 0;
            }
        }

        return [
            // Keep the full stats array for displaying numbers in the overview boxes
            'stats' => $stats,
            // Provide structured data specifically for the chart JS
            'chartConfig' => [
                'labels' => $chart_labels,
                'data' => $chart_values,
            ]
        ];
    }

    // Potential placeholder for build process integration
    /*
    public function maybe_build_assets() {
        // Logic to check if assets need building (e.g., based on filemtime or a flag)
        // If needed, trigger a build process (e.g., WP-CLI command, external script)
    }
    */
}

// Removed instantiation: new Assets(); - This should happen in the loader
