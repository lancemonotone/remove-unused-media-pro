<?php

/**
 * Fired during plugin deactivation.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 */
class Deactivator {

    /**
     * Actions to perform during plugin deactivation.
     */
    public static function deactivate() {
        global $wpdb;

        // Clear any scheduled hooks
        wp_clear_scheduled_hook('remove_unused_media_pro_scheduled_scan');
        wp_clear_scheduled_hook('rump_process_sql_backup'); // Clear backup hook
        wp_clear_scheduled_hook('rump_trash_auto_cleanup'); // Clear trash cleanup hook

        // Clear transients (keep the stats transient removal as it relates to scan state)
        delete_transient('rump_media_usage_stats');

        // Remove capabilities from administrator (this seems safe to keep)
        /* // Let's not remove caps on deactivation, only on uninstall
        $role = get_role('administrator');
        if ($role) {
            $role->remove_cap('manage_unused_media');
        }
        */

        // Drop plugin tables
        self::_drop_plugin_tables($wpdb);

        // Note: Plugin options like 'rump_settings', 'rump_scan_state', 'rump_index_status' are intentionally kept.
    }

    /**
     * Drop all custom tables created by the plugin.
     *
     * @param \wpdb $wpdb WordPress database object.
     */
    private static function _drop_plugin_tables(\wpdb $wpdb) {
        // Dynamically get verifier index tables
        if (class_exists('RemoveUnusedMediaPro\Verifier_Registry')) {
            $verifier_slugs = Verifier_Registry::get_all_verifier_slugs();
            if (!empty($verifier_slugs)) {
                foreach ($verifier_slugs as $slug) {
                    // All verifier tables now follow the rump_index_<slug> pattern
                    $table_name = Database_Manager::get_safe_table_name('rump_index_' . $slug);
                    $wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");
                }
            } else {
                // Log if no slugs were found, but Verifier_Registry class exists.
                if (class_exists('RemoveUnusedMediaPro\Logger')) {
                    Logger::warning('RUMP Deactivator: Verifier_Registry class exists but returned no slugs. No verifier tables were dynamically dropped.');
                } else {
                    error_log('RUMP Deactivator: Verifier_Registry class exists but returned no slugs. No verifier tables were dynamically dropped. (Logger unavailable)');
                }
            }
        } else {
            // Log that Verifier_Registry was not found. No verifier tables will be dropped by this dynamic method.
            if (class_exists('RemoveUnusedMediaPro\Logger')) {
                Logger::error('RUMP Deactivator: Verifier_Registry class not found. Verifier tables cannot be dynamically dropped.');
            } else {
                error_log('RUMP Deactivator: Verifier_Registry class not found. Verifier tables cannot be dynamically dropped. (Logger unavailable)');
            }
        }

        // Drop other operational tables (non-verifier specific)
        $other_plugin_table_suffixes = [
            'rump_logs',
            'rump_backup_sessions',
            'rump_backup_attachments',
            'rump_trash_items'
            // Note: The old hardcoded list of verifier tables is now handled above dynamically.
        ];

        foreach ($other_plugin_table_suffixes as $suffix) {
            $table_name = $wpdb->prefix . $suffix;
            $sql = "DROP TABLE IF EXISTS `{$table_name}`;";
            $result = $wpdb->query($sql);
        }
    }
}
