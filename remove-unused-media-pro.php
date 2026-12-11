<?php

/**
 * Remove Unused Media Pro
 *
 * @package           RemoveUnusedMediaPro
 * @author            Rus Miller
 * @copyright         2025 Rus Miller
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Remove Unused Media Pro
 * Description:       Safely identifies and deletes images that are not attached to any posts, pages, or taxonomy terms.
 * Version:           1.0.0
 * Requires at least: 5.0
 * Requires PHP:      7.2
 * Author:            Rus Miller
 * Author URI:        https://rusmiller.com
 * Text Domain:       remove-unused-media-pro
 * License:           GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Update URI:        https://rusmiller.com/remove-unused-media-pro/
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

// Define the main plugin file path first, as others depend on it.
define('RUMP_PLUGIN_FILE', __FILE__);

// Load plugin constants
require_once plugin_dir_path(__FILE__) . 'constants.php'; // Updated path

// TEMPORARY CODE: Programmatically deactivate this plugin
/* if (!function_exists('deactivate_plugins')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
deactivate_plugins(plugin_basename(__FILE__));
if (isset($_SERVER['REQUEST_URI'])) {
    // Redirect to plugins page with deactivation message
    wp_redirect(admin_url('plugins.php?deactivate=true'));
    exit;
} */

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Backup_Manager;
use RemoveUnusedMediaPro\Trash_Manager;
use RemoveUnusedMediaPro\Loader;
use RemoveUnusedMediaPro\Activator;
use RemoveUnusedMediaPro\Deactivator;

// Global flag to prevent running the plugin initialization multiple times in a single page load
global $rump_has_run;

// === Reordered Includes ===
// Load core utility classes first
require_once RUMP_INCLUDES_DIR . 'class-util.php';
// Load other foundational classes
require_once RUMP_INCLUDES_DIR . 'class-logger.php';
require_once RUMP_INCLUDES_DIR . 'class-data.php'; // For table creation

// Load settings using Util class (requires class-util.php)
$settings = Util::get_settings();

// Check if settings were loaded correctly
if (empty($settings) || !is_array($settings)) {
    error_log('RUMP FATAL ERROR: Plugin settings could not be loaded correctly. Debug mode verification will fail.');
    exit('Remove Unused Media Pro: Critical error - Plugin settings could not be loaded. Check error logs for details.');
}

// Load optional debug tools (conditional on settings & context)
if (Util::is_debug_enabled() && is_admin()) {
    include_once plugin_dir_path(__FILE__) . 'ajax-debug-hook.php';
}

/**
 * Ensure all core tables exist
 * This is run on plugins_loaded to create DB tables without requiring an activation event
 */
function rump_ensure_core_tables_exist() {
    // Check option to avoid running this frequently instead of using a transient
    $table_status = get_option('rump_tables_status', []);
    $check_interval = 5 * MINUTE_IN_SECONDS; // Same as the previous transient expiration

    if (
        !empty($table_status['core_tables_created']) &&
        isset($table_status['last_checked']) &&
        (time() - $table_status['last_checked'] < $check_interval)
    ) {
        return;
    }

    try {
        // Generate a simple request ID for logging
        $request_id = substr(md5(microtime(true) . mt_rand()), 0, 6);

        // Check where this is being called from
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        $caller = isset($backtrace[1]['function']) ? $backtrace[1]['function'] : 'unknown';

        // Load required files
        require_once RUMP_INCLUDES_DIR . 'class-activator.php';

        require_once RUMP_INCLUDES_DIR . 'class-logger.php';

        require_once RUMP_INCLUDES_DIR . 'class-backup-manager.php';

        require_once RUMP_INCLUDES_DIR . 'class-trash-manager.php';

        // Create necessary tables if they don't exist
        global $wpdb;

        // Use static methods to ensure tables exist
        Backup_Manager::ensure_tables_exist();
        Trash_Manager::ensure_tables_exist();

        // Store status in option instead of transient
        if (!is_array($table_status)) {
            $table_status = [];
        }

        $table_status['core_tables_created'] = true;
        $table_status['last_checked'] = time();

        update_option('rump_tables_status', $table_status, false); // Don't autoload
    } catch (\Exception $e) {
        // Handle PHP exceptions (e.g., database connection issues, etc.)
        error_log("Remove Unused Media Pro - Core Table Error: " . $e->getMessage());
    } catch (\Error $e) {
        // Handle PHP errors (e.g., syntax errors, etc.)
        error_log("Remove Unused Media Pro - Core Table Error: " . $e->getMessage());
    }
}

// Run table creation on plugin load to prevent race conditions
add_action('plugins_loaded', 'rump_ensure_core_tables_exist', 5);

// Hook for DB updates, calling the static method in Activator class
add_action('plugins_loaded', ['RemoveUnusedMediaPro\Activator', 'handle_db_updates'], 7);

// Autoload classes
spl_autoload_register(function ($class_name) {
    // Check if the class name starts with our namespace
    if (strpos($class_name, 'RemoveUnusedMediaPro\\') === 0) {
        // Get the relative class name (e.g., Admin/Scanner or Includes/Verifier_Manager)
        $relative_class_path = substr($class_name, strlen('RemoveUnusedMediaPro\\'));
        $relative_class_path = str_replace('\\', '/', $relative_class_path);

        $file_path = '';

        if (strpos($relative_class_path, 'Admin/') === 0) {
            // Class is in the Admin namespace (e.g., RemoveUnusedMediaPro\Admin\Scanner)
            // $relative_class_path will be Admin/Scanner
            // We need Scanner part: class-scanner.php
            $class_file_name_part = substr($relative_class_path, strlen('Admin/'));
            $file_path = RUMP_ADMIN_DIR . 'class-' . strtolower(str_replace('_', '-', $class_file_name_part)) . '.php';
        } elseif (strpos($relative_class_path, 'Includes/') === 0) {
            // $relative_class_path will be Includes/Verifier_Manager
            // We need Verifier_Manager part: class-verifier-manager.php
            $class_file_name_part = substr($relative_class_path, strlen('Includes/'));
            $file_path = RUMP_INCLUDES_DIR . 'class-' . strtolower(str_replace('_', '-', $class_file_name_part)) . '.php';
        } else {
            // Class is directly under the RemoveUnusedMediaPro namespace (e.g., RemoveUnusedMediaPro\Loader)
            // $relative_class_path will be Loader
            // We need Loader part: class-loader.php
            $file_path = RUMP_INCLUDES_DIR . 'class-' . strtolower(str_replace('_', '-', $relative_class_path)) . '.php';
        }

        // Check if file exists and include it
        if (file_exists($file_path)) {
            require_once $file_path;
        } else {
            // Optional: Log if a file for a class in our namespace is not found by the autoloader
            // error_log("Autoloader: Could not find file for class {$class_name} at expected path {$file_path}");
        }
    }
});

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 */
function run_remove_unused_media_pro() {
    global $rump_has_run;
    // Check if plugin has already been initialized in this page load
    if (!empty($rump_has_run)) {
        return;
    }

    // Skip initialization if this is a WordPress heartbeat request
    if (isset($_POST['action']) && $_POST['action'] === 'heartbeat') {
        return;
    }

    // Set the flag to prevent running again
    $rump_has_run = true;

    // Load the plugin loader
    require_once RUMP_INCLUDES_DIR . 'class-loader.php';
    $loader = Loader::get_instance();
    $loader->run();
}

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-activator.php
 */
function activate_remove_unused_media_pro() {
    // Ensure Activator class is available
    require_once RUMP_INCLUDES_DIR . 'class-activator.php';

    // Call the DB update check on activation as well.
    \RemoveUnusedMediaPro\Activator::handle_db_updates();

    // Existing activation code from Activator class
    \RemoveUnusedMediaPro\Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-deactivator.php
 */
function deactivate_remove_unused_media_pro() {
    require_once RUMP_INCLUDES_DIR . 'class-deactivator.php';
    Deactivator::deactivate();
}

register_activation_hook(RUMP_PLUGIN_FILE, 'activate_remove_unused_media_pro');
register_deactivation_hook(RUMP_PLUGIN_FILE, 'deactivate_remove_unused_media_pro');

// Run the plugin
run_remove_unused_media_pro();
