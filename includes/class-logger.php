<?php

/**
 * Logger class for the plugin.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Database_Manager;

/**
 * Logger class used to log plugin activity.
 */
class Logger {

    /**
     * Log levels.
     *
     * @var array<string, int>
     */
    protected static array $levels = array(
        'emergency' => 0,
        'alert'     => 1,
        'critical'  => 2,
        'error'     => 3,
        'warning'   => 4,
        'notice'    => 5,
        'info'      => 6,
        'debug'     => 7,
    );

    /**
     * Track initialization
     * 
     * @var bool
     */
    private static bool $initialized = false;

    /**
     * Unique request ID to track related log entries
     * 
     * @var ?string
     */
    private static ?string $request_id = null;

    /**
     * Track if logs table exists in current request
     * 
     * @var bool
     */
    private static bool $logs_table_verified = false;

    /**
     * Flag to prevent recursive table creation
     * 
     * @var bool
     */
    private static bool $in_table_creation = false;

    /**
     * Flag to prevent recursive database writes
     * 
     * @var bool
     */
    private static bool $in_database_write = false;

    /**
     * Initialize the logger (will be called on first use)
     */
    public static function init(): void {
        if (!self::$initialized) {
            // Generate a unique request ID for tracking log entries
            if (self::$request_id === null) {
                // Use first 6 chars of md5 of microtime+random - enough to identify a request without being too long
                self::$request_id = substr(md5((string) microtime(true) . mt_rand()), 0, 6);
            }

            self::$initialized = true;
        }
    }

    /**
     * Log an emergency message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function emergency(string $message, array $context = array()): void {
        self::init();
        self::log('emergency', $message, $context);
    }

    /**
     * Log an alert message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function alert(string $message, array $context = array()): void {
        self::init();
        self::log('alert', $message, $context);
    }

    /**
     * Log a critical message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function critical(string $message, array $context = array()): void {
        self::init();
        self::log('critical', $message, $context);
    }

    /**
     * Log an error message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function error(string $message, array $context = array()): void {
        self::init();
        self::log('error', $message, $context);
    }

    /**
     * Log a warning message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function warning(string $message, array $context = array()): void {
        self::init();
        self::log('warning', $message, $context);
    }

    /**
     * Log a notice message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function notice(string $message, array $context = array()): void {
        self::init();
        self::log('notice', $message, $context);
    }

    /**
     * Log an info message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function info(string $message, array $context = array()): void {
        self::init();
        self::log('info', $message, $context);
    }

    /**
     * Log a debug message.
     *
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function debug(string $message, array $context = array()): void {
        self::init();
        self::log('debug', $message, $context);
    }

    /**
     * Get the calling class name.
     * 
     * @return string The class name of the caller
     */
    private static function get_caller_class(): string {
        // Increase depth to capture more of the stack
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);

        // Look for the first non-Logger class or function in the backtrace
        foreach ($backtrace as $trace) {
            // Skip entries that are part of the Logger class
            if (isset($trace['class']) && $trace['class'] === __CLASS__) {
                continue;
            }

            // If we have a class, use it
            if (isset($trace['class'])) {
                $class_name = $trace['class'];

                // Return full class name with namespace instead of just the short name
                return $class_name;
            }

            // If we have a function but no class, use the function name
            if (isset($trace['function']) && !isset($trace['class'])) {
                return $trace['function'];
            }
        }

        // If we still can't determine the caller, try to get file info
        foreach ($backtrace as $trace) {
            if (isset($trace['file']) && !strpos($trace['file'], 'class-logger.php')) {
                $file = basename($trace['file']);
                // Ensure str_replace returns a string
                return (string) str_replace(['.php', 'class-', '-'], ['', '', '_'], $file);
            }
        }

        return 'Unknown';
    }

    /**
     * Log a message.
     *
     * @param string $level   The log level.
     * @param string $message The log message.
     * @param array<string, mixed>  $context Optional. Additional information for log handlers.
     */
    public static function log(string $level, string $message, array $context = array()): void {
        self::init();

        // Get the calling class
        // $caller_class = self::get_caller_class();

        // If debug mode is off, don't log anything
        $settings = Util::get_settings();
        if (!isset($settings['debug_mode']) || !$settings['debug_mode']) {
            return;
        }

        // Get current WordPress hook if available
        $current_hook = '';
        if (function_exists('current_action')) {
            $current_hook = current_action();
        }

        // Force level to lowercase for standardization
        $level = strtolower($level);

        // Validate log level
        if (!array_key_exists($level, self::$levels)) {
            $level = 'debug';
        }

        // Check if this log level is enabled in settings
        if (isset($settings['log_levels']) && is_array($settings['log_levels'])) {
            // Only log if this level is explicitly enabled in settings
            if (!isset($settings['log_levels'][$level]) || $settings['log_levels'][$level] === false) {
                return;
            }
        }

        // Save to database only if we're not in table creation mode
        if (!self::$in_table_creation) {
            self::write_to_database($level, $message, $context);
        }

        // Add class name to the log message
        // $log_message = '[RUMP ' . strtoupper($level) . '] [' . $caller_class . ']';
        $log_message = '[RUMP ' . strtoupper($level) . ']';

        // Add the current hook information if available
        if (!empty($current_hook)) {
            $log_message .= ' [Hook: ' . $current_hook . ']';
        } else {
            $log_message .= ' [No Hook]';
        }

        $log_message .= ' ' . $message;

        if (!empty($context)) {
            // Don't include full context in error_log to keep logs cleaner
            $context_summary = [];
            foreach ($context as $key => $value) {
                if (is_string($value) || is_numeric($value) || is_bool($value)) {
                    $context_summary[$key] = $value;
                } else {
                    $context_summary[$key] = gettype($value); // Just the type for complex values
                }
            }
            $log_message .= ' Context: ' . json_encode($context_summary);
        }
        error_log($log_message);
    }

    /**
     * Write log to database.
     *
     * @param string $level   The log level.
     * @param string $message The log message.
     * @param array  $context Optional. Additional information for log handlers.
     */
    protected static function write_to_database(string $level, string $message, array $context = array()): void {
        // Prevent recursive database writes during table creation
        if (self::$in_table_creation || self::$in_database_write) {
            return;
        }

        // Set recursion flag
        self::$in_database_write = true;

        global $wpdb;

        $table_name = Database_Manager::get_safe_table_name('rump_logs');

        // Ensure the log table exists
        self::ensure_log_table_exists($table_name);

        // Format the context as JSON
        $context_json = '';
        if (!empty($context)) {
            $context_json = wp_json_encode($context);
        }

        // Extract attachment ID if available
        $attachment_id = null;
        if (isset($context['attachment_id'])) {
            $attachment_id = intval($context['attachment_id']);
        }

        $data = array(
            'time'          => current_time('mysql'),
            'level'         => $level,
            'message'       => $message,
            'context'       => $context_json,
            'attachment_id' => $attachment_id,
        );

        $wpdb->insert($table_name, $data);

        // Reset recursion flag
        self::$in_database_write = false;
    }

    /**
     * Ensures the log table exists, creating it if needed.
     * This is the ONLY place in the plugin where the logs table should be created.
     *
     * @param ?string $table_name The name of the log table (optional, will use standard name if not provided).
     * @return bool True if table exists or was created, false on failure
     */
    public static function ensure_log_table_exists(?string $table_name = null): bool {
        // Make sure we're initialized to get a request ID
        self::init();

        // If we've already verified the table exists in this request, skip the check
        if (self::$logs_table_verified) {
            return true;
        }

        // Guard against recursion
        if (self::$in_table_creation) {
            return false;
        }

        // Set recursion flag
        self::$in_table_creation = true;

        try {
            // Set table name if not provided
            if ($table_name === null) {
                global $wpdb;
                $table_name = Database_Manager::get_safe_table_name('rump_logs');
            }

            // Create the table if it doesn't exist
            if (!Database_Manager::table_exists($table_name)) {
                global $wpdb;
                $charset_collate = $wpdb->get_charset_collate();
                $sql = "CREATE TABLE $table_name (
                    id bigint(20) NOT NULL AUTO_INCREMENT,
                    time datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
                    level varchar(20) NOT NULL,
                    message text NOT NULL,
                    context text,
                    attachment_id bigint(20),
                    PRIMARY KEY  (id)
                ) $charset_collate;";

                Database_Manager::create_table($table_name, $sql);
            }

            // Mark logs table as verified for this request
            self::$logs_table_verified = true;

            // Reset recursion flag
            self::$in_table_creation = false;

            return true;
        } catch (\LogicException $e) {
            // For the logs table specifically, we need to use error_log directly
            // because Logger::debug() wouldn't work without the logs table
            if (Util::is_debug_enabled()) {
                error_log('[RUMP:' . self::$request_id . '] Failed to create logs table: ' . $e->getMessage());
            }

            // Reset recursion flag
            self::$in_table_creation = false;

            return false;
        }
    }

    /**
     * Get logs from database.
     *
     * @param int    $limit  Number of logs to retrieve.
     * @param ?string $level  Optional. Filter logs by level.
     * @param int    $offset Optional. Number of logs to skip.
     * @return array<int, array<string, mixed>> Array of log entries.
     */
    public static function get_logs(int $limit = 100, ?string $level = null, int $offset = 0): array {
        self::init();
        global $wpdb;

        $table_name = Database_Manager::get_safe_table_name('rump_logs');

        $sql = "SELECT * FROM {$table_name}";
        $args = array();

        if ($level && array_key_exists($level, self::$levels)) {
            $sql .= " WHERE level = %s";
            $args[] = $level;
        }

        $sql .= " ORDER BY time DESC LIMIT %d OFFSET %d";
        $args[] = $limit;
        $args[] = $offset;

        if (!empty($args)) {
            $sql = $wpdb->prepare($sql, $args);
        }

        $results = $wpdb->get_results($sql, ARRAY_A);

        return $results ?: array();
    }

    /**
     * Count logs in database.
     *
     * @param ?string $level Optional. Filter logs by level.
     * @return int Number of logs.
     */
    public static function count_logs(?string $level = null): int {
        self::init();
        global $wpdb;

        $table_name = Database_Manager::get_safe_table_name('rump_logs');

        $sql = "SELECT COUNT(*) FROM {$table_name}";
        $args = array();

        if ($level && array_key_exists($level, self::$levels)) {
            $sql .= " WHERE level = %s";
            $args[] = $level;
        }

        if (!empty($args)) {
            $sql = $wpdb->prepare($sql, $args);
        }

        return (int) $wpdb->get_var($sql);
    }

    /**
     * Clear logs from database.
     *
     * @param ?string $level Optional. Filter logs by level.
     * @return int|false Number of rows affected or false on error.
     */
    public static function clear_logs(?string $level = null): int|false {
        self::init();
        global $wpdb;

        $table_name = Database_Manager::get_safe_table_name('rump_logs');

        $sql = "DELETE FROM {$table_name}";
        $args = array();

        if ($level && array_key_exists($level, self::$levels)) {
            $sql .= " WHERE level = %s";
            $args[] = $level;
        }

        if (!empty($args)) {
            $sql = $wpdb->prepare($sql, $args);
        }

        return $wpdb->query($sql);
    }

    /**
     * Log an AJAX error that can be read by JavaScript
     * 
     * @param string $message Error message to log
     * @param array<string, mixed> $context Additional context data
     * @return bool True if logged successfully, false otherwise
     */
    public static function ajax_error(string $message, array $context = array()): bool {
        self::init();
        // Create a structured error object
        $error = array(
            'timestamp' => current_time('timestamp'),
            'message' => $message,
            'context' => $context
        );

        // Get plugin uploads directory
        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/remove-unused-media-pro/logs';

        // Create directory if it doesn't exist
        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
        }

        // Create an index.php file to prevent directory listing
        if (!file_exists($log_dir . '/index.php')) {
            file_put_contents($log_dir . '/index.php', '<?php // Silence is golden');
        }

        // Create .htaccess to protect logs
        if (!file_exists($log_dir . '/.htaccess')) {
            file_put_contents($log_dir . '/.htaccess', 'deny from all');
        }

        // Create or append to the ajax_errors.json file
        $log_file = $log_dir . '/ajax_errors.json';

        // Get existing errors
        $errors = array();
        if (file_exists($log_file)) {
            $content = file_get_contents($log_file);
            if (!empty($content)) {
                $errors = json_decode($content, true);
                if (!is_array($errors)) {
                    $errors = array();
                }
            }
        }

        // Add the new error
        $errors[] = $error;

        // Keep only the last 100 errors
        if (count($errors) > 100) {
            $errors = array_slice($errors, -100);
        }

        // Save the file
        $result = file_put_contents($log_file, json_encode($errors, JSON_PRETTY_PRINT));

        // Also log to the regular debug log
        self::error($message, $context);

        return $result !== false;
    }
}
