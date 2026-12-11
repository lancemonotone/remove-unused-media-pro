<?php

/**
 * Example Third-Party Extension
 *
 * This file demonstrates how third-party developers can use the new
 * hooks-based system to extend RUMP with custom premium features.
 *
 * @package    Example
 */

// This file is for documentation purposes only and should not be loaded in production
if (!defined('RUMP_LOAD_EXAMPLES')) {
    return;
}

/**
 * Example: Adding a Custom Pre-Scan Detector
 *
 * This example shows how to register a custom detector that finds
 * orphaned attachments from a hypothetical "Events Pro" plugin.
 */
add_action('rump_register_pre_scan_detectors', function ($pre_scan_service) {
    // Check if your plugin is active and premium features are enabled
    if (!class_exists('Events_Pro_Plugin') || !your_license_check()) {
        return;
    }

    // Create and register your detector
    $detector = new Your_Custom_Orphan_Detector($GLOBALS['wpdb']);
    $pre_scan_service->register_detector($detector->get_key(), $detector);
});

/**
 * Example: Adding a Custom Index Validator
 *
 * This example shows how to register a custom validator that excludes
 * specific items from being marked as unused.
 */
add_action('rump_register_index_validators', function ($validator_registry_class) {
    // Check if your validation feature should be enabled
    if (!your_custom_validation_enabled()) {
        return;
    }

    // Register your validator using the registry
    $validator_registry_class::register_validator(
        'your_custom_filter',
        'Your_Custom_Validator_Class'
    );
});

/**
 * Example: Filtering Scan Results
 *
 * This example shows how to modify scan results after they're generated.
 */
add_filter('rump_scan_results', function ($scan_results, $scan_args) {
    // Add custom metadata to results
    $scan_results['custom_data'] = [
        'plugin_version' => '1.0.0',
        'custom_exclusions' => count_custom_exclusions()
    ];

    return $scan_results;
}, 10, 2);

/**
 * Example: Before Scan Hook
 *
 * This example shows how to execute custom logic before a scan starts.
 */
add_action('rump_before_scan_execution', function ($scan_args) {
    // Log custom scan information
    error_log('[Custom Extension] Starting scan with custom parameters');

    // Perform any pre-scan setup
    setup_custom_scan_environment();
});

/**
 * Example: After Scan Hook
 *
 * This example shows how to execute custom logic after a scan completes.
 */
add_action('rump_after_scan_execution', function ($scan_results) {
    // Send custom notifications
    notify_custom_systems($scan_results);

    // Update custom statistics
    update_custom_scan_stats($scan_results);
});

/**
 * Example Custom Detector Class
 *
 * Your detector must implement the Pre_Scan_Detector_Interface
 */
class Your_Custom_Orphan_Detector implements \RemoveUnusedMediaPro\Admin\Includes\Premium\Pre_Scan_Detector_Interface {

    private $wpdb;

    public function __construct($wpdb) {
        $this->wpdb = $wpdb;
    }

    public function get_name(): string {
        return 'Custom Plugin Orphan Detector';
    }

    public function get_key(): string {
        return 'custom_plugin_orphans';
    }

    public function get_description(): string {
        return 'Detects orphaned attachments from Custom Plugin events';
    }

    public function should_run(): bool {
        return class_exists('Custom_Plugin') && custom_plugin_table_exists();
    }

    public function detect_orphaned_attachments(): array {
        // Your custom detection logic here
        $query = "SELECT attachment_id FROM your_custom_table WHERE orphaned = 1";
        $results = $this->wpdb->get_col($query);
        return array_map('intval', $results);
    }
}

/**
 * Example Custom Validator Class
 *
 * Your validator must implement the Index_Validation_Interface
 */
class Your_Custom_Validator implements \RemoveUnusedMediaPro\Admin\Includes\Scanner\Index_Validation_Interface {

    public function should_exclude_from_index($raw_item_from_db, array $extracted_index_data, string $verifier_slug, \wpdb $wpdb): bool {
        // Your custom validation logic here
        // $raw_item_from_db contains the database row data
        // $extracted_index_data contains parsed attachment/post data
        // $verifier_slug identifies which verifier is asking
        // $wpdb provides database access

        return your_custom_exclusion_check($raw_item_from_db, $extracted_index_data, $verifier_slug);
    }

    public function get_exclusion_reason(int $attachment_id, string $verifier_key): string {
        return 'Excluded by custom validation logic';
    }
}

// Helper functions (implement these according to your needs)
function your_license_check(): bool {
    return true;
}
function your_custom_validation_enabled(): bool {
    return true;
}
function count_custom_exclusions(): int {
    return 0;
}
function setup_custom_scan_environment(): void {
}
function notify_custom_systems($results): void {
}
function update_custom_scan_stats($results): void {
}
function custom_plugin_table_exists(): bool {
    return true;
}
function your_custom_exclusion_check($raw_item, $extracted_data, $verifier_slug): bool {
    return false;
}
