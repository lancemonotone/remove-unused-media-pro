<?php

/**
 * SQL Backup Manager for Remove Unused Media Pro
 *
 * Handles creation and restoration of SQL backups for deleted attachments.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Database_Manager;

/**
 * Class Backup_Manager
 * 
 * Manages SQL backups for attachment records before they're deleted,
 * allowing for complete restoration alongside file backups.
 */
class Backup_Manager {

    /**
     * Singleton instance of the class
     *
     * @var Backup_Manager
     */
    private static $instance = null;

    /**
     * The table name for backup sessions
     *
     * @var string
     */
    private $sessions_table;

    /**
     * The table name for backup attachments
     *
     * @var string
     */
    private $attachments_table;

    /**
     * Base directory for backups
     *
     * @var string
     */
    private $backup_dir;

    /**
     * Gets the singleton instance of this class
     *
     * @return Backup_Manager The singleton instance
     */
    public static function get_instance() {
        // $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        // $caller = isset($backtrace[1]['file']) ? $backtrace[1]['file'] . ':' . $backtrace[1]['line'] : 'unknown';

        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the class
     */
    private function __construct() {
        global $wpdb;
        $this->sessions_table = Database_Manager::get_safe_table_name('rump_backup_sessions');
        $this->attachments_table = Database_Manager::get_safe_table_name('rump_backup_attachments');

        // Define backup directory
        $upload_dir = wp_upload_dir();
        $this->backup_dir = $upload_dir['basedir'] . '/rump-backups';

        // Create backup directory if it doesn't exist
        if (!file_exists($this->backup_dir)) {
            wp_mkdir_p($this->backup_dir);

            // Create an empty index.php file for security
            $index_file = $this->backup_dir . '/index.php';
            if (!file_exists($index_file)) {
                file_put_contents($index_file, '<?php // Silence is golden');
            }

            // Create SQL directory
            wp_mkdir_p($this->backup_dir . '/sql');
            file_put_contents($this->backup_dir . '/sql/index.php', '<?php // Silence is golden');
        }

        // Auto-create backup tables if they don't exist
        if (!self::tables_exist()) {
            self::create_tables();
        }
    }

    /**
     * Create the backup tables if they don't exist
     * 
     * @return bool True if tables were created successfully
     */
    public static function create_tables(): bool {
        global $wpdb;
        $sessions_table = Database_Manager::get_safe_table_name('rump_backup_sessions');
        $attachments_table = Database_Manager::get_safe_table_name('rump_backup_attachments');

        $charset_collate = $wpdb->get_charset_collate();

        // Create sessions table
        $sessions_sql = "CREATE TABLE {$sessions_table} (
            backup_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            date_created datetime NOT NULL,
            file_count int unsigned NOT NULL,
            backup_dir_path varchar(255) NOT NULL,
            sql_file_path varchar(255) NOT NULL,
            status varchar(20) NOT NULL, 
            PRIMARY KEY  (backup_id)
        ) $charset_collate;";

        // Create attachments table
        $attachments_sql = "CREATE TABLE {$attachments_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            backup_id bigint(20) unsigned NOT NULL,
            attachment_id bigint(20) unsigned NOT NULL,
            original_path varchar(255) NOT NULL,
            backup_path varchar(255) NOT NULL,
            PRIMARY KEY  (id),
            KEY backup_id (backup_id),
            KEY attachment_id (attachment_id)
        ) $charset_collate;";

        try {
            Database_Manager::create_table($sessions_table, $sessions_sql);
            Database_Manager::create_table($attachments_table, $attachments_sql);
            return true;
        } catch (\LogicException $e) {
            Logger::error('Failed to create backup tables: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Create a new backup session
     *
     * @param array $attachment_ids Array of attachment IDs to back up
     * @return int|false Backup session ID on success, false on failure
     */
    public function create_backup_session($attachment_ids) {
        if (empty($attachment_ids) || !is_array($attachment_ids)) {
            return false;
        }

        global $wpdb;

        // Create unique directory for this backup
        $backup_timestamp = current_time('timestamp');
        $backup_dir_name = 'backup-' . $backup_timestamp;
        $backup_dir_path = $this->backup_dir . '/' . $backup_dir_name;
        $sql_file_path = $this->backup_dir . '/sql/' . $backup_dir_name . '.sql';

        // Create directory
        if (!wp_mkdir_p($backup_dir_path)) {
            return false;
        }

        // Insert backup session record
        $wpdb->insert(
            $this->sessions_table,
            array(
                'date_created' => current_time('mysql'),
                'file_count' => count($attachment_ids),
                'backup_dir_path' => $backup_dir_path,
                'sql_file_path' => $sql_file_path,
                'status' => 'pending'
            )
        );

        $backup_id = $wpdb->insert_id;

        if (!$backup_id) {
            return false;
        }

        // Schedule the SQL backup creation
        $this->schedule_sql_backup($backup_id, $attachment_ids);

        return $backup_id;
    }

    /**
     * Schedule SQL backup to run in the background
     *
     * @param int   $backup_id      Backup session ID
     * @param array $attachment_ids Array of attachment IDs to back up
     */
    private function schedule_sql_backup($backup_id, $attachment_ids) {
        // Store attachment IDs temporarily
        update_option('rump_pending_backup_' . $backup_id, $attachment_ids, false);

        // Schedule immediate background processing
        if (!wp_next_scheduled('rump_process_sql_backup', array($backup_id))) {
            wp_schedule_single_event(time(), 'rump_process_sql_backup', array($backup_id));
        }
    }

    /**
     * Process SQL backup in the background
     *
     * @param int $backup_id Backup session ID
     */
    public function process_sql_backup($backup_id) {
        global $wpdb;

        // Get session data
        $session = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->sessions_table} WHERE backup_id = %d",
            $backup_id
        ));

        if (!$session) {
            return;
        }

        // Update status to processing
        $wpdb->update(
            $this->sessions_table,
            array('status' => 'processing'),
            array('backup_id' => $backup_id)
        );

        // Get attachment IDs
        $attachment_ids = get_option('rump_pending_backup_' . $backup_id, array());

        if (empty($attachment_ids)) {
            return;
        }

        // Generate SQL backup
        $success = $this->generate_sql_backup($attachment_ids, $session);

        // Update status
        $wpdb->update(
            $this->sessions_table,
            array('status' => $success ? 'completed' : 'failed'),
            array('backup_id' => $backup_id)
        );

        // Clean up temporary option
        delete_option('rump_pending_backup_' . $backup_id);
    }

    /**
     * Generate SQL backup for attachments
     *
     * @param array  $attachment_ids Array of attachment IDs
     * @param object $session        Backup session object
     * @return bool Success or failure
     */
    private function generate_sql_backup($attachment_ids, $session) {
        global $wpdb;

        // Batch size to avoid memory issues
        $settings = Util::get_settings();
        $batch_size = Util::get_batch_size();
        $batches = array_chunk($attachment_ids, $batch_size);

        try {
            $sql_file = fopen($session->sql_file_path, 'w');

            if (!$sql_file) {
                return false;
            }

            // Write header
            fwrite($sql_file, "-- Remove Unused Media Pro Backup\n");
            fwrite($sql_file, "-- Date: " . date('Y-m-d H:i:s') . "\n");
            fwrite($sql_file, "-- Backup ID: " . $session->backup_id . "\n\n");
            fwrite($sql_file, "START TRANSACTION;\n\n");

            // Process each batch
            foreach ($batches as $batch) {
                // Get posts
                $placeholders = implode(',', array_fill(0, count($batch), '%d'));
                $posts = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM %s WHERE ID IN ($placeholders)",
                        array_merge([$wpdb->posts], $batch)
                    ),
                    ARRAY_A
                );

                // Get post meta
                $post_meta = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM %s WHERE post_id IN ($placeholders)",
                        array_merge([$wpdb->postmeta], $batch)
                    ),
                    ARRAY_A
                );

                // Write posts SQL
                foreach ($posts as $post) {
                    $insert = $this->generate_insert_statement($wpdb->posts, $post);
                    fwrite($sql_file, $insert . ";\n");
                }

                // Write post meta SQL
                foreach ($post_meta as $meta) {
                    $insert = $this->generate_insert_statement($wpdb->postmeta, $meta);
                    fwrite($sql_file, $insert . ";\n");
                }

                // Add a small gap between batches
                fwrite($sql_file, "\n");
            }

            // Write footer
            fwrite($sql_file, "COMMIT;\n");
            fclose($sql_file);

            // Generate information file
            $info = array(
                'backup_id' => $session->backup_id,
                'date_created' => $session->date_created,
                'file_count' => $session->file_count,
                'attachment_ids' => $attachment_ids
            );

            $info_path = dirname($session->sql_file_path) . '/' . basename($session->sql_file_path, '.sql') . '-info.json';
            file_put_contents($info_path, wp_json_encode($info));

            return true;
        } catch (\Exception $e) {
            if (isset($sql_file) && is_resource($sql_file)) {
                fclose($sql_file);
            }
            return false;
        }
    }

    /**
     * Generate an INSERT statement for a database row
     *
     * @param string $table Table name
     * @param array  $data  Row data
     * @return string INSERT statement
     */
    private function generate_insert_statement($table, $data) {
        global $wpdb;

        $columns = array();
        $values = array();

        foreach ($data as $column => $value) {
            $columns[] = "`$column`";

            if (is_null($value)) {
                $values[] = 'NULL';
            } else {
                $values[] = "'" . esc_sql($value) . "'";
            }
        }

        $columns_str = implode(', ', $columns);
        $values_str = implode(', ', $values);

        return "INSERT IGNORE INTO `$table` ($columns_str) VALUES ($values_str)";
    }

    /**
     * Record a backed up attachment
     *
     * @param int    $backup_id     Backup session ID
     * @param int    $attachment_id Attachment ID
     * @param string $original_path Original file path
     * @param string $backup_path   Backup file path
     * @return bool Success or failure
     */
    public function record_attachment_backup($backup_id, $attachment_id, $original_path, $backup_path) {
        global $wpdb;

        return $wpdb->insert(
            $this->attachments_table,
            array(
                'backup_id' => $backup_id,
                'attachment_id' => $attachment_id,
                'original_path' => $original_path,
                'backup_path' => $backup_path
            )
        );
    }

    /**
     * Get all backup sessions
     *
     * @param int $limit  Optional. Number of sessions to retrieve.
     * @param int $offset Optional. Offset for pagination.
     * @return array Array of backup sessions
     */
    public function get_backup_sessions($limit = 20, $offset = 0) {
        global $wpdb;

        $sql = $wpdb->prepare(
            "SELECT * FROM {$this->sessions_table} WHERE 1=%d ORDER BY date_created DESC",
            1
        );

        if ($limit > 0) {
            $sql = $wpdb->prepare($sql . " LIMIT %d OFFSET %d", $limit, $offset);
        }

        return $wpdb->get_results($sql);
    }

    /**
     * Get a specific backup session
     *
     * @param int $backup_id Backup session ID
     * @return object|null Backup session object or null if not found
     */
    public function get_backup_session($backup_id) {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->sessions_table} WHERE backup_id = %d",
            $backup_id
        ));
    }

    /**
     * Count all backup sessions
     *
     * @return int Number of backup sessions
     */
    public function count_backup_sessions() {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->sessions_table} WHERE 1=%d",
            1
        ));
    }

    /**
     * Get attachments for a backup session
     *
     * @param int $backup_id Backup session ID
     * @return array Array of attachment records
     */
    public function get_backup_attachments($backup_id) {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->attachments_table} WHERE backup_id = %d",
            $backup_id
        ));
    }

    /**
     * Delete a backup session and its files
     *
     * @param int $backup_id Backup session ID
     * @return bool Success or failure
     */
    public function delete_backup_session($backup_id) {
        global $wpdb;

        // Get session data
        $session = $this->get_backup_session($backup_id);

        if (!$session) {
            return false;
        }

        // Delete SQL file
        if (file_exists($session->sql_file_path)) {
            @unlink($session->sql_file_path);

            // Delete info file if it exists
            $info_path = dirname($session->sql_file_path) . '/' . basename($session->sql_file_path, '.sql') . '-info.json';
            if (file_exists($info_path)) {
                @unlink($info_path);
            }
        }

        // Delete backup directory and files
        if (file_exists($session->backup_dir_path)) {
            $this->recursive_delete_directory($session->backup_dir_path);
        }

        // Delete attachments records
        $wpdb->delete(
            $this->attachments_table,
            array('backup_id' => $backup_id)
        );

        // Delete session record
        return $wpdb->delete(
            $this->sessions_table,
            array('backup_id' => $backup_id)
        );
    }

    /**
     * Recursively delete a directory
     *
     * @param string $dir_path Directory path
     * @return bool Success or failure
     */
    private function recursive_delete_directory($dir_path) {
        if (!is_dir($dir_path)) {
            return false;
        }

        $files = array_diff(scandir($dir_path), array('.', '..'));

        foreach ($files as $file) {
            $path = $dir_path . '/' . $file;

            if (is_dir($path)) {
                $this->recursive_delete_directory($path);
            } else {
                @unlink($path);
            }
        }

        return @rmdir($dir_path);
    }

    /**
     * Restore files from a backup
     *
     * @param int   $backup_id      Backup session ID
     * @param array $attachment_ids Optional. Specific attachment IDs to restore.
     * @return bool Success or failure
     */
    public function restore_files($backup_id, $attachment_ids = array()) {
        // Get session data
        $session = $this->get_backup_session($backup_id);

        if (!$session) {
            return false;
        }

        // Get attachments
        $attachments = $this->get_backup_attachments($backup_id);

        if (empty($attachments)) {
            return false;
        }

        // Filter by attachment IDs if specified
        if (!empty($attachment_ids)) {
            $attachments = array_filter($attachments, function ($attachment) use ($attachment_ids) {
                return in_array($attachment->attachment_id, $attachment_ids);
            });
        }

        $success = true;

        // Restore each file
        foreach ($attachments as $attachment) {
            $backup_path = $attachment->backup_path;
            $original_path = $attachment->original_path;

            // Skip if backup file doesn't exist
            if (!file_exists($backup_path)) {
                $success = false;
                continue;
            }

            // Create directory if it doesn't exist
            $original_dir = dirname($original_path);
            if (!file_exists($original_dir)) {
                wp_mkdir_p($original_dir);
            }

            // Copy file back to original location
            if (!copy($backup_path, $original_path)) {
                $success = false;
            }
        }

        return $success;
    }

    /**
     * Restore database records from a backup
     *
     * @param int   $backup_id      Backup session ID
     * @param array $attachment_ids Optional. Specific attachment IDs to restore.
     * @return bool Success or failure
     */
    public function restore_database($backup_id, $attachment_ids = array()) {
        global $wpdb;

        // Get session data
        $session = $this->get_backup_session($backup_id);

        if (!$session || !file_exists($session->sql_file_path)) {
            return false;
        }

        try {
            // Read SQL file
            $sql = file_get_contents($session->sql_file_path);

            // If specific attachment IDs provided, filter SQL
            if (!empty($attachment_ids)) {
                // This is a simplistic approach - a more robust solution would parse the SQL properly
                $filtered_sql = "START TRANSACTION;\n";
                $statements = explode(";\n", $sql);

                foreach ($statements as $statement) {
                    foreach ($attachment_ids as $attachment_id) {
                        // Match statements for this attachment
                        if (
                            strpos($statement, "post_id = '{$attachment_id}'") !== false ||
                            strpos($statement, "ID = '{$attachment_id}'") !== false
                        ) {
                            $filtered_sql .= $statement . ";\n";
                            break;
                        }
                    }
                }

                $filtered_sql .= "COMMIT;\n";
                $sql = $filtered_sql;
            }

            // Execute SQL
            $result = $wpdb->query($sql);

            return $result !== false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Restore both files and database from a backup
     *
     * @param int   $backup_id      Backup session ID
     * @param array $attachment_ids Optional. Specific attachment IDs to restore.
     * @return bool Success or failure
     */
    public function restore_backup($backup_id, $attachment_ids = array()) {
        // Validate backup integrity first
        $integrity = $this->validate_backup_integrity($backup_id);

        if (!$integrity['is_valid']) {
            $errors = [];
            if (!$integrity['directory_exists']) $errors[] = 'Backup directory missing';
            if (!$integrity['sql_exists']) $errors[] = 'SQL backup file missing';
            if (!$integrity['files_exist']) $errors[] = 'Some backup files missing';

            Logger::error('Backup restoration failed - integrity check failed', [
                'backup_id' => $backup_id,
                'errors' => $errors,
                'integrity' => $integrity
            ]);

            return false;
        }

        // First restore files
        $files_restored = $this->restore_files($backup_id, $attachment_ids);

        // Then restore database
        $db_restored = $this->restore_database($backup_id, $attachment_ids);

        return $files_restored && $db_restored;
    }

    /**
     * Validate backup integrity by checking if files actually exist
     *
     * @param int $backup_id Backup session ID
     * @return array Integrity status with details
     */
    public function validate_backup_integrity($backup_id) {
        $session = $this->get_backup_session($backup_id);
        if (!$session) {
            return [
                'directory_exists' => false,
                'sql_exists' => false,
                'files_exist' => false,
                'is_valid' => false,
                'error' => 'Backup session not found'
            ];
        }

        // Check if backup directory exists
        $dir_exists = file_exists($session->backup_dir_path) && is_dir($session->backup_dir_path);

        // Check if SQL file exists  
        $sql_exists = file_exists($session->sql_file_path);

        // Check if individual backup files exist
        $attachments = $this->get_backup_attachments($backup_id);
        $files_exist = true;
        $missing_files = [];

        foreach ($attachments as $attachment) {
            if (!file_exists($attachment->backup_path)) {
                $files_exist = false;
                $missing_files[] = $attachment->backup_path;
            }
        }

        return [
            'directory_exists' => $dir_exists,
            'sql_exists' => $sql_exists,
            'files_exist' => $files_exist,
            'is_valid' => $dir_exists && $sql_exists && $files_exist,
            'missing_files' => $missing_files,
            'total_files' => count($attachments)
        ];
    }

    /**
     * Check if backup tables exist in the database
     *
     * @return bool True if tables exist, false otherwise
     */
    public static function tables_exist() {
        global $wpdb;
        $sessions_table = Database_Manager::get_safe_table_name('rump_backup_sessions');
        $attachments_table = Database_Manager::get_safe_table_name('rump_backup_attachments');

        return Database_Manager::table_exists($sessions_table) &&
            Database_Manager::table_exists($attachments_table);
    }

    /**
     * Static method to ensure tables exist without creating an instance
     * 
     * @return bool True if tables exist or were created successfully
     */
    public static function ensure_tables_exist() {
        if (!self::tables_exist()) {
            return self::create_tables();
        }
        return true;
    }
}
