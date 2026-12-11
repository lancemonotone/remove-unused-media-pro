<?php

/**
 * Fired during plugin activation.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Admin\Includes\Scanner\VerifierManager;
use RemoveUnusedMediaPro\Database_Manager;
use RemoveUnusedMediaPro\Util;

if (!defined('WPINC')) {
    die;
}

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 */
class Activator {

    /**
     * Short Description. (use period)
     *
     * Long Description.
     */
    public static function activate() {
        global $wpdb;

        // Get current plugin version from code
        $target_code_version = defined('RUMP_PRO_CODE_VERSION') ? RUMP_PRO_CODE_VERSION : '2.0.0';

        // Get stored DB version
        $stored_db_version = get_option(RUMP_PRO_DB_VERSION_OPTION_KEY, '0.0.0');

        // If stored version is different from code version, run updates
        if (version_compare($stored_db_version, $target_code_version, '<')) {
            // Create/update verifier tables using VerifierManager
            try {
                VerifierManager::ensure_verifier_tables_exist();
            } catch (\Exception $e) {
                error_log("Remove Unused Media Pro: Error creating verifier tables: " . $e->getMessage());
            }

            // Create other operational tables
            self::create_logs_table();
            self::create_backup_tables();
            self::create_trash_table();

            update_option(RUMP_PRO_DB_VERSION_OPTION_KEY, $target_code_version);
        }

        // Set default plugin options if they don't exist
        if (!get_option('rump_settings')) {
            $default_settings = Util::get_settings();
            update_option('rump_settings', $default_settings);
        }

        // Add capabilities to administrator
        $role = get_role('administrator');
        if ($role) {
            $role->add_cap('manage_unused_media');
        }
    }

    /**
     * Create the logs table.
     */
    private static function create_logs_table(): void {
        global $wpdb;
        $table_name = Database_Manager::get_safe_table_name('rump_logs');
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            timestamp DATETIME NOT NULL,
            level VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            context TEXT NULL,
            PRIMARY KEY (id),
            KEY timestamp (timestamp),
            KEY level (level)
        ) {$charset_collate};";

        try {
            Database_Manager::create_table($table_name, $sql);
        } catch (\LogicException $e) {
            error_log("Remove Unused Media Pro: Error creating logs table: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Create backup-related tables.
     */
    private static function create_backup_tables(): void {
        global $wpdb;

        // Backup sessions table
        $sessions_table = Database_Manager::get_safe_table_name('rump_backup_sessions');
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$sessions_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL,
            completed_at DATETIME NULL,
            status VARCHAR(50) NOT NULL,
            total_items INT UNSIGNED DEFAULT 0,
            processed_items INT UNSIGNED DEFAULT 0,
            notes TEXT NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        try {
            Database_Manager::create_table($sessions_table, $sql);
        } catch (\LogicException $e) {
            error_log("Remove Unused Media Pro: Error creating backup sessions table: " . $e->getMessage());
            throw $e;
        }

        // Backup attachments table
        $attachments_table = Database_Manager::get_safe_table_name('rump_backup_attachments');

        $sql = "CREATE TABLE {$attachments_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id BIGINT UNSIGNED NOT NULL,
            attachment_id BIGINT UNSIGNED NOT NULL,
            file_path VARCHAR(1024) NOT NULL,
            backup_path VARCHAR(1024) NOT NULL,
            status VARCHAR(50) NOT NULL,
            created_at DATETIME NOT NULL,
            restored_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY session_id (session_id),
            KEY attachment_id (attachment_id),
            KEY status (status)
        ) {$charset_collate};";

        try {
            Database_Manager::create_table($attachments_table, $sql);
        } catch (\LogicException $e) {
            error_log("Remove Unused Media Pro: Error creating backup attachments table: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Create the trash items table.
     */
    private static function create_trash_table(): void {
        global $wpdb;
        $table_name = Database_Manager::get_safe_table_name('rump_trash_items');
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            attachment_id BIGINT UNSIGNED NOT NULL,
            file_path VARCHAR(1024) NOT NULL,
            trashed_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            restored_at DATETIME NULL,
            permanently_deleted_at DATETIME NULL,
            status VARCHAR(50) NOT NULL,
            PRIMARY KEY (id),
            KEY attachment_id (attachment_id),
            KEY status (status),
            KEY expires_at (expires_at)
        ) {$charset_collate};";

        try {
            Database_Manager::create_table($table_name, $sql);
        } catch (\LogicException $e) {
            error_log("Remove Unused Media Pro: Error creating trash items table: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Check and update database schema if necessary.
     * Ensures all plugin-specific tables are up-to-date.
     */
    public static function handle_db_updates() {
        // RUMP_PRO_CODE_VERSION is defined in constants.php
        $target_code_version = RUMP_PRO_CODE_VERSION;
        $current_db_version = get_option(RUMP_PRO_DB_VERSION_OPTION_KEY);

        if (version_compare((string)$current_db_version, $target_code_version, '<')) {
            try {
                // Use VerifierManager to ensure all tables exist
                VerifierManager::ensure_verifier_tables_exist();

                // Update version after successful table creation
                update_option(RUMP_PRO_DB_VERSION_OPTION_KEY, $target_code_version);
            } catch (\Exception $e) {
                error_log('Remove Unused Media Pro: Error during DB update: ' . $e->getMessage());
                throw $e; // Re-throw to ensure failure is visible
            }
        }
    }
}
