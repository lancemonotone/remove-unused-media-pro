<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro\Admin;

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Backup_Manager;
use RemoveUnusedMediaPro\Trash_Manager;
use RemoveUnusedMediaPro\Verifier_Registry;
use RemoveUnusedMediaPro\Admin\Scanner;
use RemoveUnusedMediaPro\Data;
use RemoveUnusedMediaPro\Admin\Includes\Results\ResultsHandler;
use RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier;
use RemoveUnusedMediaPro\Premium_License_Manager;
use WP_Post;
use WP_Term;
use WP_Error;

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and admin-specific hooks and functionality.
 */
class Admin {

    /**
     * Singleton instance of the class
     *
     * @var Admin
     */
    private static ?Admin $instance = null;

    /**
     * Scanner instance.
     * @var Scanner
     */
    private Scanner $scanner;

    /**
     * Gets the singleton instance of this class
     *
     * @return Admin The singleton instance
     */
    public static function get_instance(): Admin {
        if (self::$instance === null) {
            // $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
            // $caller = isset($backtrace[1]['file']) ? $backtrace[1]['file'] . ':' . $backtrace[1]['line'] : 'unknown';
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the class and set its properties.
     */
    private function __construct() {
        // Add menu items
        add_action('admin_menu', array($this, 'add_plugin_menu'));

        // Register settings
        add_action('admin_init', array($this, 'register_settings'));

        // Plugin action links
        add_filter('plugin_action_links_' . RUMP_PLUGIN_BASENAME, array($this, 'add_action_links'));

        // Initialize sub-components (this will instantiate Scanner -> AjaxHandler)
        $this->init_components();

        // AJAX handler registration
        $this->register_ajax_handlers();

        // Instantiate and register hooks for ResultsHandler (NEW)
        $results_handler = new ResultsHandler();
        $results_handler->register_ajax_hooks();
    }

    /**
     * Add plugin admin menu items.
     */
    public function add_plugin_menu(): void {
        if (!Util::current_user_can_manage()) {
            return;
        }

        // Main menu
        add_menu_page(
            __('Remove Unused Media Pro', 'remove-unused-media-pro'),
            __('Unused Media', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro',
            array($this, 'display_dashboard_page'),
            'dashicons-trash',
            30
        );

        // Dashboard page
        add_submenu_page(
            'remove-unused-media-pro',
            __('Dashboard', 'remove-unused-media-pro'),
            __('Dashboard', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro',
            array($this, 'display_dashboard_page')
        );

        // Media Breakdown page (new)
        add_submenu_page(
            'remove-unused-media-pro',
            __('Media Breakdown', 'remove-unused-media-pro'),
            __('Media Breakdown', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro-breakdown',
            array($this, 'display_breakdown_page')
        );

        // Scan results page
        add_submenu_page(
            'remove-unused-media-pro',
            __('Scan Results', 'remove-unused-media-pro'),
            __('Scan Results', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro-results',
            array($this, 'display_results_page')
        );

        // Trash page
        add_submenu_page(
            'remove-unused-media-pro',
            __('Trash', 'remove-unused-media-pro'),
            __('Trash', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro-trash',
            array($this, 'display_trash_page')
        );

        // Backups page
        add_submenu_page(
            'remove-unused-media-pro',
            __('Backups', 'remove-unused-media-pro'),
            __('Backups', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro-backups',
            array($this, 'display_backups_page')
        );



        // Settings page
        add_submenu_page(
            'remove-unused-media-pro',
            __('Settings', 'remove-unused-media-pro'),
            __('Settings', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro-settings',
            array($this, 'display_settings_page')
        );

        // Logs page
        add_submenu_page(
            'remove-unused-media-pro',
            __('Logs', 'remove-unused-media-pro'),
            __('Logs', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro-logs',
            array($this, 'display_logs_page')
        );
    }

    /**
     * Register settings for the plugin.
     */
    public function register_settings(): void {
        register_setting(
            'rump_settings_group',
            'rump_settings',
            array(
                'sanitize_callback' => array($this, 'sanitize_settings'),
                'default' => array(
                    'move_to_trash' => true,
                    'scan_post_types' => array('post', 'page'),
                    'scan_taxonomies' => array('category', 'post_tag'),
                    'exclude_before_date' => '',
                    'batch_size' => 50,
                    'backup_before_delete' => true,
                    'scan_meta_fields' => true,
                    'scan_content' => true,
                    'quick_scan_mode' => false,
                    'trash_auto_empty_days' => 30,
                    'meta_exclusion_patterns' => 'zip, postal, code, phone, number, count, price, cost',
                    'enable_tec_orphan_filtering' => true,
                    'log_levels' => [
                        'error' => true,
                        'warning' => true,
                        'notice' => false,
                        'info' => false,
                        'debug' => false,
                    ],
                )
            )
        );
    }

    /**
     * Sanitize settings before saving.
     *
     * @param array $input The input array to sanitize.
     * @return array The sanitized input.
     */
    public function sanitize_settings($input) {
        $sanitized = array();
        $defaults = Util::get_settings();

        // Booleans
        $bool_settings = ['move_to_trash', 'backup_before_delete', 'scan_meta_fields', 'scan_content', 'debug_mode', 'sql_backup', 'quick_scan_mode', 'enable_tec_orphan_filtering'];
        foreach ($bool_settings as $key) {
            $sanitized[$key] = isset($input[$key]) ? (bool)$input[$key] : false;
        }

        // Log Levels
        $known_levels = ['error', 'warning', 'notice', 'info', 'debug']; // Define expected levels
        $sanitized['log_levels'] = $defaults['log_levels'] ?? []; // Initialize with current/default values

        if (isset($input['log_levels']) && is_array($input['log_levels'])) {
            // Case 1: At least one log level checkbox was submitted (checked)
            $submitted_levels = $input['log_levels'];
            // Ensure we only save known levels
            foreach ($known_levels as $level) {
                // If the level was submitted, set to true, otherwise set to false
                $sanitized['log_levels'][$level] = isset($submitted_levels[$level]);
            }
        } else {
            // Case 2: No 'log_levels' key in $input - means ALL were unchecked
            // Set all known levels to false
            foreach ($known_levels as $level) {
                // Make sure the key exists before setting to false, respecting No Implicit Fallbacks rule
                // However, the expectation IS that $sanitized['log_levels'] was initialized correctly from defaults.
                // So, setting directly to false here aligns with handling the 'all unchecked' state explicitly.
                $sanitized['log_levels'][$level] = false;
            }
        }

        // Arrays (Post Types, Taxonomies)
        $sanitized['scan_post_types'] = isset($input['scan_post_types']) && is_array($input['scan_post_types'])
            ? Util::sanitize_array($input['scan_post_types'])
            : ($defaults['scan_post_types'] ?? ['post', 'page']);
        $sanitized['scan_taxonomies'] = isset($input['scan_taxonomies']) && is_array($input['scan_taxonomies'])
            ? Util::sanitize_array($input['scan_taxonomies'])
            : ($defaults['scan_taxonomies'] ?? ['category', 'post_tag']);

        // Integers (Batch Size, Trash Days)
        $sanitized['batch_size'] = isset($input['batch_size']) ? absint($input['batch_size']) : ($defaults['batch_size'] ?? 50);
        if ($sanitized['batch_size'] < 10) $sanitized['batch_size'] = 10;
        if ($sanitized['batch_size'] > 500) $sanitized['batch_size'] = 500;

        $sanitized['trash_auto_empty_days'] = isset($input['trash_auto_empty_days']) ? absint($input['trash_auto_empty_days']) : ($defaults['trash_auto_empty_days'] ?? 30);
        if ($sanitized['trash_auto_empty_days'] < 0) $sanitized['trash_auto_empty_days'] = 0;

        // Strings (Date, Exclusions)
        $sanitized['exclude_before_date'] = isset($input['exclude_before_date']) ? sanitize_text_field($input['exclude_before_date']) : ($defaults['exclude_before_date'] ?? '');
        $sanitized['meta_exclusion_patterns'] = isset($input['meta_exclusion_patterns']) ? sanitize_textarea_field($input['meta_exclusion_patterns']) : ($defaults['meta_exclusion_patterns'] ?? '');

        // Premium License Key
        if (isset($input['premium_license_key'])) {
            $license_key = sanitize_text_field($input['premium_license_key']);

            if (!empty($license_key)) {
                // Use the License Manager to validate and save the key
                $result = Premium_License_Manager::save_license_key($license_key);

                if ($result['success']) {
                    add_settings_error(
                        'rump_settings',
                        'license_saved',
                        $result['message'],
                        'updated'
                    );
                } else {
                    add_settings_error(
                        'rump_settings',
                        'license_error',
                        $result['message'],
                        'error'
                    );
                }
            } else {
                // Clear license if empty
                Premium_License_Manager::clear_license_key();
                add_settings_error(
                    'rump_settings',
                    'license_cleared',
                    __('License key cleared.', 'remove-unused-media-pro'),
                    'updated'
                );
            }
        }

        return $sanitized;
    }

    /**
     * Display the dashboard page.
     */
    public function display_dashboard_page(): void {
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        // --- NEW: Prepare data for the dashboard view ---
        $scan_state = get_option('rump_scan_state', []);
        $stats_transient = get_transient('rump_media_usage_stats');

        $view_data = [
            'display_mode' => 'no_data', // Default state
            'status_message' => '',
            'stats_data' => null,
            'scan_progress_data' => null,
            'is_scanning' => false,
            'total_attachments' => Data::count_attachments(), // Still need total count regardless of scan state
            'batch_size' => Util::get_batch_size(), // For the scan form
        ];

        if ($scan_state && isset($scan_state['status'])) {
            if ($scan_state['status'] === 'in_progress') {
                $view_data['display_mode'] = 'in_progress';
                $view_data['is_scanning'] = true;
                $view_data['scan_progress_data'] = $scan_state;
            } elseif ($scan_state['status'] === 'error') {
                $view_data['display_mode'] = 'error';
                $error_detail = isset($scan_state['error_message']) ? esc_html($scan_state['error_message']) : __('Unknown error.', 'remove-unused-media-pro');
                $view_data['status_message'] = sprintf(
                    __('The last scan failed: %s Please check the logs and try running a new scan.', 'remove-unused-media-pro'),
                    $error_detail
                );
            }
        }

        // If not in progress or error, check if transient exists
        // Scan could also be 'complete', 'stopped', 'idle', or state non-existent
        if (in_array($view_data['display_mode'], ['no_data', 'error'])) { // Only check transient if not in progress
            if ($stats_transient !== false) {
                // We have stats from a previous successful scan
                $view_data['display_mode'] = 'show_stats';
                $view_data['stats_data'] = $stats_transient;
            } else {
                // No stats transient exists, and not in error/progress state
                $view_data['display_mode'] = 'no_data';
                $view_data['status_message'] = __('No scan data available. Please run a scan.', 'remove-unused-media-pro');
            }
        }
        // --- END NEW DATA PREPARATION ---

        // Pass data to the view
        include_once RUMP_ADMIN_DIR . 'views/dashboard/main.php';
    }

    /**
     * Display the scan results page.
     */
    public function display_results_page(): void {
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        include_once RUMP_ADMIN_DIR . 'views/results/main.php';
    }

    /**
     * Display the settings page.
     */
    public function display_settings_page(): void {
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        include_once RUMP_ADMIN_DIR . 'views/settings.php';
    }

    /**
     * Display the logs page.
     */
    public function display_logs_page(): void {
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        // Get logs for display
        $logs_per_page = 50;
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($current_page - 1) * $logs_per_page;

        // Get filter level if set
        $filter_level = null;
        if (isset($_GET['level']) && !empty($_GET['level']) && $_GET['level'] !== 'all') {
            $filter_level = sanitize_text_field($_GET['level']);
        }

        // These are used in the view
        $logs = Logger::get_logs($logs_per_page, $filter_level, $offset);
        $total_logs = Logger::count_logs($filter_level);

        include_once RUMP_ADMIN_DIR . 'views/logs.php';
    }

    /**
     * Display the backups page.
     */
    public function display_backups_page(): void {
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        $backup_manager = Backup_Manager::get_instance();

        // Check if tables exist and handle table creation if requested
        $tables_exist = method_exists($backup_manager, 'tables_exist') ?
            $backup_manager->tables_exist() : false;

        if (
            !$tables_exist && isset($_GET['action']) && $_GET['action'] === 'create_tables' &&
            isset($_GET['nonce']) && wp_verify_nonce($_GET['nonce'], 'rump_create_backup_tables')
        ) {

            // Create tables
            $backup_manager->create_tables();

            // Check if tables were created successfully
            $tables_exist = method_exists($backup_manager, 'tables_exist') ?
                $backup_manager->tables_exist() : false;

            if ($tables_exist) {
                add_settings_error(
                    'remove_unused_media_pro_backups',
                    'tables_created',
                    __('Backup tables created successfully.', 'remove-unused-media-pro'),
                    'updated'
                );
            } else {
                add_settings_error(
                    'remove_unused_media_pro_backups',
                    'tables_create_failed',
                    __('Failed to create backup tables. Please check your database permissions.', 'remove-unused-media-pro'),
                    'error'
                );
            }
        }

        // If tables don't exist, show message and exit early
        if (!$tables_exist) {
            // Set variables for the view
            $tables_exist = false;
            $create_tables_url = add_query_arg(
                array(
                    'action' => 'create_tables',
                    'nonce' => wp_create_nonce('rump_create_backup_tables')
                ),
                admin_url('admin.php?page=remove-unused-media-pro-backups')
            );

            include_once RUMP_ADMIN_DIR . 'views/backups.php';
            return;
        }

        // Handle backup deletion if requested
        if (isset($_GET['action']) && $_GET['action'] === 'delete_backup' && isset($_GET['backup_id']) && isset($_GET['nonce'])) {
            if (wp_verify_nonce($_GET['nonce'], 'rump_delete_backup_' . $_GET['backup_id'])) {
                $deleted = $backup_manager->delete_backup_session(intval($_GET['backup_id']));

                if ($deleted) {
                    add_settings_error(
                        'remove_unused_media_pro_backups',
                        'backup_deleted',
                        __('Backup deleted successfully.', 'remove-unused-media-pro'),
                        'updated'
                    );
                } else {
                    add_settings_error(
                        'remove_unused_media_pro_backups',
                        'backup_delete_failed',
                        __('Failed to delete backup.', 'remove-unused-media-pro'),
                        'error'
                    );
                }
            }
        }

        // Get backups for display
        $backups_per_page = 10;
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $offset = ($current_page - 1) * $backups_per_page;

        $backups = $backup_manager->get_backup_sessions($backups_per_page, $offset);
        $total_backups = $backup_manager->count_backup_sessions();

        // Validate backup integrity for each backup
        $backup_integrity = [];
        foreach ($backups as $backup) {
            $backup_integrity[$backup->backup_id] = $backup_manager->validate_backup_integrity($backup->backup_id);
        }

        // Set variable for the view
        $tables_exist = true;

        include_once RUMP_ADMIN_DIR . 'views/backups.php';
    }



    /**
     * AJAX handler for restoring a backup
     */
    public function ajax_restore_backup(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_backup_action', 'nonce');

        // Check for required parameters
        if (!isset($_POST['backup_id'])) {
            wp_send_json_error(array('message' => __('Missing required parameters.', 'remove-unused-media-pro')));
        }

        $backup_id = intval($_POST['backup_id']);
        $attachment_ids = isset($_POST['attachment_ids']) ? array_map('intval', (array) $_POST['attachment_ids']) : array();

        $backup_manager = Backup_Manager::get_instance();

        // Validate backup integrity first
        $integrity = $backup_manager->validate_backup_integrity($backup_id);

        if (!$integrity['is_valid']) {
            $errors = [];
            if (!$integrity['directory_exists']) $errors[] = __('Backup directory is missing', 'remove-unused-media-pro');
            if (!$integrity['sql_exists']) $errors[] = __('SQL backup file is missing', 'remove-unused-media-pro');
            if (!$integrity['files_exist']) $errors[] = sprintf(__('%d backup files are missing', 'remove-unused-media-pro'), count($integrity['missing_files']));

            wp_send_json_error(array(
                'message' => __('Cannot restore backup: ', 'remove-unused-media-pro') . implode(', ', $errors) . '. ' . __('The backup files may have been manually deleted.', 'remove-unused-media-pro')
            ));
        }

        $restored = $backup_manager->restore_backup($backup_id, $attachment_ids);

        if ($restored) {
            wp_send_json_success(array(
                'message' => __('Backup restored successfully.', 'remove-unused-media-pro')
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Failed to restore backup. Check the logs for more details.', 'remove-unused-media-pro')
            ));
        }
    }

    /**
     * AJAX handler for deleting a backup
     */
    public function ajax_delete_backup(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_backup_action', 'nonce');

        // Check for required parameters
        if (!isset($_POST['backup_id'])) {
            wp_send_json_error(array('message' => __('Missing required parameters.', 'remove-unused-media-pro')));
        }

        $backup_id = intval($_POST['backup_id']);

        $backup_manager = Backup_Manager::get_instance();

        $deleted = $backup_manager->delete_backup_session($backup_id);

        if ($deleted) {
            wp_send_json_success(array(
                'message' => __('Backup deleted successfully.', 'remove-unused-media-pro')
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Failed to delete backup.', 'remove-unused-media-pro')
            ));
        }
    }

    /**
     * Handle AJAX request to verify a statistic.
     */
    public function ajax_verify_statistic(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_verify_statistic', 'nonce');

        if (!isset($_POST['stat_type'])) {
            wp_send_json_error(array('message' => __('Invalid statistic type.', 'remove-unused-media-pro')));
        }

        $stat_type = sanitize_key($_POST['stat_type']);
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 20; // Default limit

        global $wpdb;
        $samples = [];
        $query_info = '';
        $confidence = 0;
        $has_more = false;
        $total_count = 0;
        $formatted_samples = [];

        try {
            if ($stat_type === 'unused') {
                // Get unused media data from JSON file
                $unused_data = Data::get_unused_media_data();
                if (!$unused_data || !isset($unused_data['items']) || empty($unused_data['items'])) {
                    wp_send_json_error(array('message' => __('No scan data available. Please run a scan first.', 'remove-unused-media-pro')));
                }

                // Use the unused files data from JSON file
                $all_unused = $unused_data['items'];
                $total_count = count($all_unused);

                // Get formatted scan date
                $scan_date = isset($unused_data['timestamp'])
                    ? date('m/d/Y H:i', $unused_data['timestamp'])
                    : __('Unknown date', 'remove-unused-media-pro');

                // Apply offset and limit for pagination
                $samples_slice = array_slice($all_unused, $offset, $limit);
                $has_more = ($offset + count($samples_slice)) < $total_count;

                // Explicitly format the 'unused' samples for consistency
                $formatted_samples = []; // Initialize here
                foreach ($samples_slice as $item) {
                    $usage_details = isset($item['verification']) ? (array)$item['verification'] : [];
                    $formatted_samples[] = [
                        'id' => $item['id'],
                        'title' => $item['title'],
                        'thumbnailUrl' => $item['thumbnail'],
                        'editUrl' => admin_url('upload.php?item=' . $item['id']),
                        'usageLabel' => __('Verification Checks:', 'remove-unused-media-pro'),
                        'usageItems' => $usage_details, // Keep verification details separate
                    ];
                }

                // Get the actual SQL query from the unused verifier for technical details
                $unused_verifier = Verifier_Registry::get_verifier('unused', $wpdb, []);
                if ($unused_verifier instanceof Abstract_Verifier) {
                    $verifier_result = $unused_verifier->get_samples($offset, $limit);
                    $query_info = $verifier_result['query_info'];
                    $confidence = $verifier_result['confidence'];
                } else {
                    // Fallback to scan completion message if verifier not available
                    $query_info = sprintf(
                        __('Data from scan completed on %s.', 'remove-unused-media-pro'),
                        $scan_date
                    );
                    $confidence = 95; // High but not 100%
                }
            } else {
                // Get the verifier from the registry
                $verifier = Verifier_Registry::get_verifier($stat_type, $wpdb, []);

                if (!$verifier instanceof Abstract_Verifier) {
                    wp_send_json_error(array('message' => __('Unknown statistic type or verifier not found.', 'remove-unused-media-pro')));
                }

                $result = $verifier->get_samples($offset, $limit);
                $samples = $result['samples'];
                $query_info = $result['query_info'];
                $confidence = $result['confidence'];
                $has_more = $result['has_more'];
                $total_count = $result['total_count'];

                // Use the samples directly from the verifier as they are already formatted
                $formatted_samples = $samples;
            }

            // Return the samples and metadata in a standardized format
            wp_send_json_success(array(
                'samples' => $formatted_samples,
                'query_info' => $query_info,
                'confidence' => $confidence,
                'has_more' => $has_more,
                'total_count' => $total_count,
                'next_offset' => $offset + count($formatted_samples),
            ));
        } catch (\Exception $e) {
            wp_send_json_error(array(
                'message' => __('Error verifying statistic:', 'remove-unused-media-pro') . ' ' . $e->getMessage()
            ));
        }
    }

    /**
     * Handle AJAX request to export verification report.
     */
    public function ajax_export_verification_report(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_export_verification_report', 'nonce');

        if (!Util::current_user_can_manage()) {
            wp_send_json_error(['message' => __('Permission denied.', 'remove-unused-media-pro')]);
        }
        if (!isset($_POST['stat_type'])) {
            wp_send_json_error(['message' => __('Missing required parameters.', 'remove-unused-media-pro')]);
        }

        $stat_type = sanitize_text_field($_POST['stat_type']);

        // Generate and export the report
        $this->generate_verification_report($stat_type);
        exit; // Stop script execution after sending file
    }

    /**
     * Generate and send a verification report as a CSV file.
     *
     * @param string $stat_type The type of statistic to generate a report for
     */
    private function generate_verification_report(string $stat_type): void {
        global $wpdb;

        $filename = sprintf('verification-report-%s-%s.csv', $stat_type, date('Y-m-d'));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        if (!$output) {
            // Cannot send JSON error here as headers are already sent
            wp_die("Failed to open output stream for CSV.");
        }

        // Add BOM for UTF-8 Excel compatibility
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

        fputcsv($output, [
            'ID',
            'Title',
            'Thumbnail URL',
            'Date Uploaded',
            'Usage Details'
        ]);

        $samples = [];
        $total_to_fetch = 500; // Limit report size

        try {
            if ($stat_type === 'unused') {
                $unused_data = Data::get_unused_media_data();
                if ($unused_data && isset($unused_data['items'])) {
                    $all_unused = $unused_data['items'];
                    $samples_slice = array_slice($all_unused, 0, $total_to_fetch);

                    foreach ($samples_slice as $item) {
                        $verification_details = [];
                        if (!empty($item['verification'])) {
                            foreach ($item['verification'] as $check => $result) {
                                $verification_details[] = $check . ': ' . ($result ? 'Yes' : 'No');
                            }
                        }
                        $attachment = get_post($item['id']);
                        $date = $attachment instanceof WP_Post ? $attachment->post_date : '';
                        $samples[] = [
                            'id' => $item['id'],
                            'title' => $item['title'],
                            'thumbnail_url' => $item['thumbnail'],
                            'date' => $date,
                            'usage_details' => 'Verification checks: ' . implode(', ', $verification_details)
                        ];
                    }
                }
            } else {
                $verifier = Verifier_Registry::get_verifier($stat_type, $wpdb, []);
                if ($verifier instanceof Abstract_Verifier) {
                    $result = $verifier->get_samples(0, $total_to_fetch);
                    $raw_samples = $result['samples'];
                    $samples = []; // Re-initialize samples for formatted output

                    // Format samples for CSV
                    foreach ($raw_samples as $sample) {
                        $usage_details_str = '';
                        $formatted_usage_items = [];

                        // Directly use the pre-formatted data from the $sample array
                        if (!empty($sample['usageItems'])) { // Use $sample directly
                            foreach ($sample['usageItems'] as $usage_item) { // Use $sample directly
                                $formatted_usage_items[] = sprintf(
                                    '%s (Type: %s, ID: %s)',
                                    $usage_item['title'] ?? 'N/A',
                                    $usage_item['type'] ?? 'N/A',
                                    isset($usage_item['id']) ? $usage_item['id'] : 'N/A' // Use ID if present
                                );
                            }
                        }
                        $usage_details_str = ($sample['usageLabel'] ?? 'Used in:') . ' ' . implode('; ', $formatted_usage_items);

                        $attachment = get_post($sample['id']);
                        $date = $attachment instanceof WP_Post ? $attachment->post_date : '';

                        $samples[] = [
                            'id' => $sample['id'],
                            'title' => $sample['title'] ?? 'N/A',
                            'thumbnail_url' => $sample['thumbnailUrl'] ?? $sample['thumbnail_url'] ?? null,
                            'date' => $date,
                            'usage_details' => $usage_details_str
                        ];
                    }
                } else {
                }
            }

            // Write samples to CSV
            if (!empty($samples)) {
                foreach ($samples as $sample_row) {
                    fputcsv($output, [
                        $sample_row['id'] ?? '',
                        $sample_row['title'] ?? '',
                        $sample_row['thumbnail_url'] ?? '',
                        $sample_row['date'] ?? '',
                        $sample_row['usage_details'] ?? ''
                    ]);
                }
            }
        } catch (\Exception $e) {
            // Output an error message in the CSV
            fputcsv($output, ['Error generating report: ' . $e->getMessage()]);
        }

        // Close the output handle
        fclose($output);
    }

    /**
     * Display the Media Breakdown page.
     */
    public function display_breakdown_page(): void {
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        // Force refresh of stats when loading this page
        $stats = Data::get_media_usage_stats();

        include_once RUMP_ADMIN_DIR . 'views/media-breakdown/main.php';
    }

    /**
     * Display the trash page.
     */
    public function display_trash_page(): void {
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        // Pagination settings - same options as scan results
        $allowed_per_page = array(100, 500, 1000);
        $default_per_page = 100;

        // Get pagination parameters from URL
        $per_page = isset($_GET['per_page']) && in_array((int) $_GET['per_page'], $allowed_per_page)
            ? (int) $_GET['per_page']
            : $default_per_page;
        $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;

        // Get total count first
        $trash_manager = Trash_Manager::get_instance();
        $total_items = $trash_manager->count_trashed_items();

        // Calculate pagination
        $total_pages = ceil($total_items / $per_page);
        $current_page = min($current_page, max(1, $total_pages));
        $offset = ($current_page - 1) * $per_page;

        // Get trashed items for display
        $trashed_items = $trash_manager->get_trashed_items($per_page, $offset);

        // Get settings for trash auto-empty days
        $settings = Util::get_settings();
        $auto_empty_days = isset($settings['trash_auto_empty_days']) ? (int) $settings['trash_auto_empty_days'] : 30;

        include_once RUMP_ADMIN_DIR . 'views/trash.php';
    }

    /**
     * AJAX handler for restoring from trash
     */
    public function ajax_restore_from_trash(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_trash_action', 'nonce');

        // Check for required parameters
        if ((!isset($_POST['attachment_ids']) || empty($_POST['attachment_ids'])) &&
            !isset($_POST['attachment_id'])
        ) {
            wp_send_json_error(array('message' => __('No items selected for restoration.', 'remove-unused-media-pro')));
        }

        $trash_manager = Trash_Manager::get_instance();

        // Single restore
        if (isset($_POST['attachment_id'])) {
            $attachment_id = intval($_POST['attachment_id']);
            $restored = $trash_manager->restore_attachment($attachment_id);

            if ($restored) {
                wp_send_json_success(array(
                    'message' => __('Item restored successfully.', 'remove-unused-media-pro')
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Failed to restore item.', 'remove-unused-media-pro')
                ));
            }
        }
        // Bulk restore
        else {
            $attachment_ids = array_map('intval', (array) $_POST['attachment_ids']);
            $results = $trash_manager->bulk_restore_attachments($attachment_ids);

            if ($results['success'] > 0) {
                wp_send_json_success(array(
                    'message' => sprintf(
                        __('Restored %d items successfully. %d failed.', 'remove-unused-media-pro'),
                        $results['success'],
                        $results['failed']
                    )
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Failed to restore any items.', 'remove-unused-media-pro')
                ));
            }
        }
    }

    /**
     * AJAX handler for emptying trash
     */
    public function ajax_empty_trash(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_trash_action', 'nonce');

        $trash_manager = Trash_Manager::get_instance();

        // Empty specific age
        if (isset($_POST['older_than']) && intval($_POST['older_than']) > 0) {
            $days = intval($_POST['older_than']);
            $results = $trash_manager->empty_trash_older_than($days);

            if ($results['success'] > 0) {
                wp_send_json_success(array(
                    'message' => sprintf(
                        __('Permanently deleted %d items older than %d days. %d failed.', 'remove-unused-media-pro'),
                        $results['success'],
                        $days,
                        $results['failed']
                    )
                ));
            } else {
                wp_send_json_error(array(
                    'message' => sprintf(
                        __('No items found older than %d days or deletion failed.', 'remove-unused-media-pro'),
                        $days
                    )
                ));
            }
        }
        // Empty all
        else {
            $results = $trash_manager->empty_trash();

            if ($results['success'] > 0) {
                wp_send_json_success(array(
                    'message' => sprintf(
                        __('Trash emptied. %d items permanently deleted. %d failed.', 'remove-unused-media-pro'),
                        $results['success'],
                        $results['failed']
                    )
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('No items in trash or deletion failed.', 'remove-unused-media-pro')
                ));
            }
        }
    }

    /**
     * AJAX handler for deleting from trash
     */
    public function ajax_delete_from_trash(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_trash_action', 'nonce');

        // Check for required parameters
        if ((!isset($_POST['attachment_ids']) || empty($_POST['attachment_ids'])) &&
            !isset($_POST['attachment_id'])
        ) {
            wp_send_json_error(array('message' => __('No items selected for deletion.', 'remove-unused-media-pro')));
        }

        $trash_manager = Trash_Manager::get_instance();

        // Single delete
        if (isset($_POST['attachment_id'])) {
            $attachment_id = intval($_POST['attachment_id']);
            $deleted = $trash_manager->delete_trashed_attachment($attachment_id);

            if ($deleted) {
                wp_send_json_success(array(
                    'message' => __('Item permanently deleted.', 'remove-unused-media-pro')
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Failed to delete item.', 'remove-unused-media-pro')
                ));
            }
        }
        // Bulk delete
        else {
            $attachment_ids = array_map('intval', (array) $_POST['attachment_ids']);
            $results = $trash_manager->bulk_delete_trashed_attachments($attachment_ids);

            if ($results['success'] > 0) {
                wp_send_json_success(array(
                    'message' => sprintf(
                        __('Permanently deleted %d items. %d failed.', 'remove-unused-media-pro'),
                        $results['success'],
                        $results['failed']
                    )
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Failed to delete any items.', 'remove-unused-media-pro')
                ));
            }
        }
    }

    /**
     * AJAX handler for updating plugin settings
     */
    public function ajax_update_setting(): void {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'rump_update_setting')) {
            wp_send_json_error(array('message' => __('Security check failed.', 'remove-unused-media-pro')));
        }

        // Verify user capabilities
        if (!Util::current_user_can_manage()) {
            wp_send_json_error(array('message' => __('You do not have permission to update settings.', 'remove-unused-media-pro')));
        }

        // Get setting name and value
        if (!isset($_POST['setting']) || !isset($_POST['value'])) {
            wp_send_json_error(array('message' => __('Missing required parameters.', 'remove-unused-media-pro')));
        }

        $setting_name = sanitize_text_field($_POST['setting']);
        $setting_value = intval($_POST['value']) ? 1 : 0;

        // Get current settings
        $settings = Util::get_settings();

        // Update setting
        $settings[$setting_name] = $setting_value;

        // Save settings
        update_option('rump_settings', $settings);

        // If trash auto-delete is enabled, schedule/reschedule the cleanup task
        if ($setting_name === 'trash_auto_empty_days') {
            // Check if auto-delete is enabled in the updated settings
            if (!empty($settings['trash_auto_empty_days'])) {
                // Schedule the event (once daily)
                $hook_name = 'rump_trash_auto_cleanup';
                wp_clear_scheduled_hook($hook_name); // Clear existing schedule
                wp_schedule_event(time(), 'daily', $hook_name);
            } else {
                // If auto-delete was disabled, clear any scheduled events
                wp_clear_scheduled_hook('rump_trash_auto_cleanup');
            }
        }

        wp_send_json_success(array(
            'message' => __('Setting updated successfully.', 'remove-unused-media-pro'),
            'setting' => $setting_name,
            'value' => $setting_value
        ));
    }

    /**
     * AJAX handler for clearing logs
     */
    public function ajax_clear_logs(): void {
        // Check the correct nonce for this specific action
        check_ajax_referer('rump_clear_logs', 'nonce');

        $cleared = Logger::clear_logs();

        if ($cleared) {
            wp_send_json_success(array(
                'message' => __('Logs cleared successfully.', 'remove-unused-media-pro')
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Failed to clear logs.', 'remove-unused-media-pro')
            ));
        }
    }

    /**
     * Register AJAX handlers.
     * @deprecated Most AJAX handlers are now registered in AjaxHandler.
     * Review remaining handlers here.
     */
    public function register_ajax_handlers(): void {
        // Scan/progress AJAX is handled by ScannerHandler.
        // Results page actions (bulk delete/trash) are handled by ResultsHandler.
        $ajax_actions = [
            'rump_verify_statistic' => 'ajax_verify_statistic',
            'rump_export_verification_report' => 'ajax_export_verification_report',
            'rump_restore_backup' => 'ajax_restore_backup',
            'rump_delete_backup' => 'ajax_delete_backup',
            'rump_restore_from_trash' => 'ajax_restore_from_trash',
            'rump_empty_trash' => 'ajax_empty_trash',
            'rump_delete_from_trash' => 'ajax_delete_from_trash',
            'rump_update_setting' => 'ajax_update_setting',
            'rump_clear_logs' => 'ajax_clear_logs',
            // New bulk actions handlers
            'rump_process_all_items' => 'ajax_process_all_items',
            'rump_bulk_progress' => 'ajax_bulk_progress',
            'rump_cancel_bulk' => 'ajax_cancel_bulk',
        ];

        foreach ($ajax_actions as $action => $method) {
            if (method_exists($this, $method)) {
                add_action('wp_ajax_' . $action, [$this, $method]);
            }
        }
    }

    /**
     * Initialize plugin components.
     */
    private function init_components(): void {
        // Initialize Scanner (which initializes AjaxHandler)
        $this->scanner = Scanner::get_instance();
    }

    /**
     * Add action links to the plugin page.
     */
    public function add_action_links(array $links): array {
        $new_links = [
            'dashboard' => sprintf('<a href="%s">%s</a>', admin_url('admin.php?page=remove-unused-media-pro'), esc_html__('Dashboard', 'remove-unused-media-pro')),
            'settings' => sprintf('<a href="%s">%s</a>', admin_url('admin.php?page=remove-unused-media-pro-settings'), esc_html__('Settings', 'remove-unused-media-pro')),
            'logs' => sprintf('<a href="%s">%s</a>', admin_url('admin.php?page=remove-unused-media-pro-logs'), esc_html__('Logs', 'remove-unused-media-pro')),
        ];
        // array_merge prepends new links, let's append them
        return array_merge($new_links, $links);
    }

    // /**
    //  * [DEBUG] Log AJAX request details early during admin_init.
    //  */
    // /* // Comment out the entire debug function
    // public function debug_ajax_request_early() {
    //     if (wp_doing_ajax()) {
    //         error_log('[RUMP AJAX Debug - admin_init] Detected AJAX request.');
    //         error_log('[RUMP AJAX Debug - admin_init] REQUEST Data: ' . print_r($_REQUEST, true));
    //     }
    // }
    // */

    /**
     * Handle processing all items (trash or delete)
     */
    public function ajax_process_all_items(): void {
        check_ajax_referer('rump_nonce', 'nonce');

        if (!Util::current_user_can_manage()) {
            wp_send_json_error(['message' => 'Insufficient permissions']);
        }

        $action_type = sanitize_text_field($_POST['action_type'] ?? ''); // 'trash_all' or 'delete_all'
        $batch_size = 25; // Process in smaller batches for safety

        // Validate action type
        if (!in_array($action_type, ['trash_all', 'delete_all'])) {
            wp_send_json_error(['message' => 'Invalid action type']);
        }

        // Get all unused items from current scan results
        $unused_data = Data::get_unused_media_data();
        if (!$unused_data || empty($unused_data['items'])) {
            wp_send_json_error(['message' => 'No scan data available. Please run a scan first.']);
        }

        $total_items = count($unused_data['items']);
        if ($total_items === 0) {
            wp_send_json_error(['message' => 'No unused items found to process.']);
        }

        // Create batch processing session
        $batch_id = wp_generate_uuid4();
        $progress_data = [
            'total' => $total_items,
            'processed' => 0,
            'action' => $action_type,
            'status' => 'running',
            'batch_size' => $batch_size,
            'items' => array_column($unused_data['items'], 'id'), // Store just IDs
            'errors' => [],
            'started_at' => time()
        ];

        set_transient("rump_bulk_progress_{$batch_id}", $progress_data, 2 * HOUR_IN_SECONDS);

        wp_send_json_success([
            'batch_id' => $batch_id,
            'total' => $total_items,
            'action' => $action_type
        ]);
    }

    /**
     * Handle batch progress and processing
     */
    public function ajax_bulk_progress(): void {
        check_ajax_referer('rump_nonce', 'nonce');

        $batch_id = sanitize_text_field($_POST['batch_id'] ?? '');
        if (empty($batch_id)) {
            wp_send_json_error(['message' => 'Invalid batch ID']);
        }

        $progress = get_transient("rump_bulk_progress_{$batch_id}");
        if (!$progress) {
            wp_send_json_error(['message' => 'Batch session expired or not found']);
        }

        // Check if cancelled
        if ($progress['status'] === 'cancelled') {
            wp_send_json_success($progress);
            return;
        }

        // Process next batch if still running
        if ($progress['status'] === 'running' && $progress['processed'] < $progress['total']) {
            $this->process_next_batch($batch_id, $progress);
            $progress = get_transient("rump_bulk_progress_{$batch_id}"); // Get updated progress
        }

        wp_send_json_success($progress);
    }

    /**
     * Process the next batch of items
     */
    private function process_next_batch($batch_id, &$progress): void {
        $batch_size = $progress['batch_size'];
        $start_index = $progress['processed'];
        $items_to_process = array_slice($progress['items'], $start_index, $batch_size);

        $processed_in_batch = 0;

        foreach ($items_to_process as $attachment_id) {
            try {
                $result = false;

                if ($progress['action'] === 'trash_all') {
                    $trash_manager = Trash_Manager::get_instance();
                    $result = $trash_manager->trash_attachment($attachment_id);
                } else {
                    $result = wp_delete_attachment($attachment_id, true);
                }

                if (!$result) {
                    $progress['errors'][] = "Failed to process attachment {$attachment_id}";
                }
            } catch (\Exception $e) {
                $progress['errors'][] = "Error processing attachment {$attachment_id}: " . $e->getMessage();
            }

            $processed_in_batch++;
            $progress['processed']++;

            // Prevent timeout on large operations
            if (time() - $progress['started_at'] > 25) { // Stop before 30s limit
                break;
            }
        }

        // Update status
        if ($progress['processed'] >= $progress['total']) {
            $progress['status'] = 'complete';
            $progress['completed_at'] = time();
        }

        // Save updated progress
        set_transient("rump_bulk_progress_{$batch_id}", $progress, 2 * HOUR_IN_SECONDS);
    }

    /**
     * Cancel bulk processing
     */
    public function ajax_cancel_bulk(): void {
        check_ajax_referer('rump_nonce', 'nonce');

        $batch_id = sanitize_text_field($_POST['batch_id'] ?? '');
        if (empty($batch_id)) {
            wp_send_json_error(['message' => 'Invalid batch ID']);
        }

        $progress = get_transient("rump_bulk_progress_{$batch_id}");
        if (!$progress) {
            wp_send_json_error(['message' => 'Batch not found']);
        }

        $progress['status'] = 'cancelled';
        $progress['cancelled_at'] = time();

        set_transient("rump_bulk_progress_{$batch_id}", $progress, 2 * HOUR_IN_SECONDS);

        wp_send_json_success(['message' => 'Operation cancelled successfully']);
    }
}
