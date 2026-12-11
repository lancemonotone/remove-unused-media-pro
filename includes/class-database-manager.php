<?php

/**
 * Database table management class.
 *
 * @package    RemoveUnusedMediaPro\Includes
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Logger;

if (!defined('WPINC')) {
    die;
}

/**
 * Handles all database table operations.
 */
class Database_Manager {

    /**
     * Creates a table with the given name and definition
     *
     * @param string $table_name The name of the table
     * @param string $table_definition The SQL definition of the table
     * @return void
     */
    public static function create_table(string $table_name, string $table_definition): void {
        global $wpdb;
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        // $table_definition should include the full CREATE TABLE statement with charset/collate
        dbDelta($table_definition);
    }


    /**
     * Truncates a table with the given name
     *
     * @param string $table_name The name of the table
     * @return void
     */
    public static function truncate_table(string $table_name): void {
        global $wpdb;
        $result = $wpdb->query("TRUNCATE TABLE `{$table_name}`");
        Logger::debug("Attempted to truncate table {$table_name}: " . $result);
        if ($result === false) {
            Logger::error("Failed to truncate table {$table_name}: " . $wpdb->last_error);
        }
    }


    /**
     * Drops a table with the given name
     *
     * @param string $table_name The name of the table
     * @return void
     */
    public static function drop_table(string $table_name): void {
        global $wpdb;
        $wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");
    }

    /**
     * Checks if a table exists
     *
     * @param string $table_name The name of the table
     * @return bool
     */
    public static function table_exists(string $table_name): bool {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
    }

    /**
     * Get a safely escaped table name for use in SQL queries.
     * Automatically adds the WordPress table prefix.
     *
     * @param string $table_name The table name without prefix
     * @return string The escaped table name with prefix
     */
    public static function get_safe_table_name(string $table_name): string {
        global $wpdb;
        return $wpdb->prefix . $table_name;
    }
}
