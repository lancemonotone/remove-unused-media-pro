<?php

/**
 * Fired when the plugin is uninstalled.
 *
 * @package RemoveUnusedMediaPro
 */

use RemoveUnusedMediaPro\Verifier_Registry;
use RemoveUnusedMediaPro\Database_Manager;
use RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier;

// if uninstall.php is not called by WordPress, die
if (!defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

// Define plugin constants if not already defined (e.g., path for includes)
if (!defined('RUMP_PLUGIN_DIR')) {
    define('RUMP_PLUGIN_DIR', plugin_dir_path(__FILE__));
}
if (!defined('RUMP_INCLUDES_DIR')) {
    define('RUMP_INCLUDES_DIR', RUMP_PLUGIN_DIR . 'includes/');
}

// Manually include Verifier_Registry as autoloading might not be active during uninstall
if (file_exists(RUMP_INCLUDES_DIR . 'class-verifier-registry.php')) {
    require_once RUMP_INCLUDES_DIR . 'class-verifier-registry.php';
}

// The Data and Backup_Manager classes are not used since their calls are commented out.
// use RemoveUnusedMediaPro\Data;
// use RemoveUnusedMediaPro\Backup_Manager;

// Delete plugin options
delete_option('rump_settings');
delete_option('rump_scan_state'); // Main state option
delete_option('rump_last_scan_timestamp'); // Older timestamp option
delete_option('rump_tables_status'); // New tables status option
delete_option('rump_verifier_tables_status'); // New verifier tables status option

// Delete plugin transients
$transients_to_delete = [
    'rump_media_usage_stats',
    'rump_index_status',
    'rump_remaining_verifiers',
    // Core transients that might be related/affected
    'health-check-site-status-result', // Site health checks
];

foreach ($transients_to_delete as $transient_name) {
    delete_transient($transient_name);
}

// Delete site transients (often used for caching)
delete_site_transient('update_plugins'); // Clear plugin update cache

// Drop custom tables
global $wpdb;

// Dynamically get verifier index tables
if (class_exists('Verifier_Registry')) {
    $verifier_slugs = Verifier_Registry::get_all_verifier_slugs();
    if (!empty($verifier_slugs)) {
        foreach ($verifier_slugs as $slug) {
            $verifier = Verifier_Registry::get_verifier($slug, $wpdb, []);
            if ($verifier instanceof Abstract_Verifier) {
                $table_name = $verifier->get_index_table_name();
                $wpdb->query("DROP TABLE IF EXISTS {$table_name}");
            }
        }
    } else {
        // Log if no slugs were found, but Verifier_Registry class exists.
        // This indicates an issue with the registry itself or its population.
        error_log('RUMP Uninstall: Verifier_Registry class exists but returned no slugs. No verifier tables were dynamically dropped.');
    }
} else {
    // Log that Verifier_Registry was not found. No verifier tables will be dropped by this dynamic method.
    // The system relies on Verifier_Registry being available for this operation.
    error_log('RUMP Uninstall: Verifier_Registry class not found. Verifier tables cannot be dynamically dropped.');
}

// Drop other operational tables (non-verifier specific)
$other_plugin_table_suffixes = [
    'rump_logs',
    'rump_backup_sessions',
    'rump_backup_attachments',
    'rump_trash_items'
];
foreach ($other_plugin_table_suffixes as $table_suffix) {
    $table_name = Database_Manager::get_safe_table_name($table_suffix);
    $wpdb->query("DROP TABLE IF EXISTS {$table_name}");
}


// Clear scheduled cron events
wp_clear_scheduled_hook('rump_process_sql_backup');
wp_clear_scheduled_hook('rump_trash_auto_cleanup');
wp_clear_scheduled_hook('rump_populate_index_table');
// Clear old cron hook
wp_clear_scheduled_hook('remove_unused_media_pro_scheduled_scan');

// Optionally remove log files, JSON results, backups, etc.
// Note: Direct file operations in uninstall.php can be risky.
/*
    Data::delete_unused_media_data();
    Backup_Manager::delete_all_backups();
*/