<?php

/**
 * Utility functions for the plugin.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

/**
 * Utility functions used throughout the plugin.
 */
class Util {

    /**
     * Get all registered post types that can have attachments.
     *
     * @return array Array of post type objects.
     */
    public static function get_post_types() {
        $args = array(
            'public'   => true,
            'show_ui'  => true
        );
        $post_types = get_post_types($args, 'objects');

        // Remove 'attachment' from the list
        if (isset($post_types['attachment'])) {
            unset($post_types['attachment']);
        }

        // Add slug as a property to each post type object
        foreach ($post_types as $slug => $post_type) {
            $post_type->slug = $slug;
        }

        return $post_types;
    }

    /**
     * Get all registered taxonomies that might have image attachments.
     *
     * @return array Array of taxonomy objects.
     */
    public static function get_taxonomies() {
        $args = array(
            'public'   => true,
            'show_ui'  => true
        );
        $taxonomies = get_taxonomies($args, 'objects');

        // Add slug as a property to each taxonomy object
        foreach ($taxonomies as $slug => $taxonomy) {
            $taxonomy->slug = $slug;
        }

        return $taxonomies;
    }

    /**
     * Format file size into a human-readable string.
     *
     * @param int $bytes File size in bytes.
     * @param int $precision Precision of the result.
     * @return string Formatted file size.
     */
    public static function format_file_size($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Format seconds to human-readable time duration.
     *
     * @param int $seconds Number of seconds.
     * @return string Human-readable time duration.
     */
    public static function format_time_duration($seconds) {
        $seconds = intval($seconds);

        if ($seconds < 1) {
            return __('less than a second', 'remove-unused-media-pro');
        }

        $minutes = floor($seconds / 60);
        $hours = floor($minutes / 60);
        $days = floor($hours / 24);

        $parts = array();

        if ($days > 0) {
            $parts[] = sprintf(_n('%d day', '%d days', $days, 'remove-unused-media-pro'), $days);
            $hours %= 24;
        }

        if ($hours > 0) {
            $parts[] = sprintf(_n('%d hour', '%d hours', $hours, 'remove-unused-media-pro'), $hours);
            $minutes %= 60;
        }

        if ($minutes > 0) {
            $parts[] = sprintf(_n('%d minute', '%d minutes', $minutes, 'remove-unused-media-pro'), $minutes);
            $seconds %= 60;
        }

        if ($seconds > 0 && count($parts) < 2) {
            $parts[] = sprintf(_n('%d second', '%d seconds', $seconds, 'remove-unused-media-pro'), $seconds);
        }

        return implode(' ', $parts);
    }

    /**
     * Sanitize an array of values.
     *
     * @param array $array Array to sanitize.
     * @param string $type Type of sanitization to apply.
     * @return array Sanitized array.
     */
    public static function sanitize_array($array, $type = 'text') {
        if (!is_array($array)) {
            return array();
        }

        $sanitized = array();
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $sanitized[$key] = self::sanitize_array($value, $type);
            } else {
                switch ($type) {
                    case 'int':
                        $sanitized[$key] = intval($value);
                        break;
                    case 'float':
                        $sanitized[$key] = floatval($value);
                        break;
                    case 'url':
                        $sanitized[$key] = esc_url_raw($value);
                        break;
                    case 'email':
                        $sanitized[$key] = sanitize_email($value);
                        break;
                    case 'text':
                    default:
                        $sanitized[$key] = sanitize_text_field($value);
                        break;
                }
            }
        }

        return $sanitized;
    }

    /**
     * Get all plugin settings.
     *
     * @return array Plugin settings.
     */
    public static function get_settings() {
        // Get the settings from the database
        $settings = get_option('rump_settings');

        // Check if settings exist
        if (!$settings) {
            // Define default settings
            $settings = array(
                'move_to_trash' => true,
                'scan_post_types' => array('post', 'page'),
                'scan_taxonomies' => array('category', 'post_tag'),
                'exclude_before_date' => '',
                'batch_size' => 20,
                'backup_before_delete' => true,
                'scan_meta_fields' => true,
                'scan_content' => true,
                'debug_mode' => false,
                'sql_backup' => true,
                'trash_auto_empty_days' => 30,
                'meta_exclusion_patterns' => 'zip, postal, code, phone, number, count, price, cost',
                'quick_scan_mode' => false,
                'enable_tec_orphan_filtering' => true
            );
        }

        return $settings;
    }

    /**
     * Check if current user has required capabilities.
     *
     * @return bool True if user has permission, false otherwise.
     */
    public static function current_user_can_manage() {
        return current_user_can('manage_unused_media') || current_user_can('manage_options');
    }

    /**
     * Check if debug mode is enabled for this plugin.
     *
     * @return bool True if debug mode is enabled, false otherwise.
     */
    public static function is_debug_enabled() {
        // First check if RUMP_DEBUG constant is defined
        if (defined('RUMP_DEBUG')) {
            return RUMP_DEBUG;
        }

        // If not defined, check plugin settings
        $settings = self::get_settings();

        // Only use plugin setting without falling back to WP_DEBUG
        if (isset($settings['debug_mode'])) {
            define('RUMP_DEBUG', $settings['debug_mode']);
        }

        return isset($settings['debug_mode']) ? (bool)$settings['debug_mode'] : false;
    }

    /**
     * Get image dimensions.
     *
     * @param int $attachment_id Attachment ID.
     * @return array Array with width and height.
     */
    public static function get_image_dimensions($attachment_id) {
        $metadata = wp_get_attachment_metadata($attachment_id);

        if (!is_array($metadata) || !isset($metadata['width']) || !isset($metadata['height'])) {
            return array('width' => 0, 'height' => 0);
        }

        return array(
            'width' => $metadata['width'],
            'height' => $metadata['height']
        );
    }

    /**
     * Get all image sizes for an attachment.
     *
     * @param int $attachment_id Attachment ID.
     * @return array Array of file paths.
     */
    public static function get_attachment_file_paths($attachment_id) {
        $metadata = wp_get_attachment_metadata($attachment_id);
        $upload_dir = wp_upload_dir();
        $paths = array();

        // Get the original file
        $file = get_attached_file($attachment_id);
        if (file_exists($file)) {
            $paths[] = $file;
        }

        // Get all sizes
        if (isset($metadata['sizes']) && is_array($metadata['sizes'])) {
            $base_dir = dirname($file) . '/';

            foreach ($metadata['sizes'] as $size => $size_info) {
                if (isset($size_info['file'])) {
                    $size_file = $base_dir . $size_info['file'];
                    if (file_exists($size_file)) {
                        $paths[] = $size_file;
                    }
                }
            }
        }

        return $paths;
    }

    /**
     * Calculate total disk space used by an attachment.
     *
     * @param int $attachment_id Attachment ID.
     * @return int Total file size in bytes.
     */
    public static function get_attachment_size($attachment_id) {
        $paths = self::get_attachment_file_paths($attachment_id);
        $total_size = 0;

        foreach ($paths as $path) {
            if (file_exists($path)) {
                $total_size += filesize($path);
            }
        }

        return $total_size;
    }

    /**
     * Get the batch size from settings
     *
     * @throws \Exception If batch size setting is missing or invalid
     * @return int Batch size value from plugin settings
     */
    public static function get_batch_size() {
        $settings = self::get_settings();
        if (!isset($settings['batch_size'])) {
            throw new \Exception('Batch size setting is not configured');
        }
        $batch_size = (int)$settings['batch_size'];
        if ($batch_size <= 0) {
            throw new \Exception('Batch size must be a positive integer');
        }
        return $batch_size;
    }

    /**
     * Get the item limit for quick scan operations.
     * This is the maximum number of items a verifier aims to index,
     * or the main scanner aims to process, during a quick scan.
     *
     * @todo Make this configurable via plugin settings.
     * @return int The item limit for quick scans.
     */
    public static function get_quick_scan_item_limit(): int {
        // Currently hardcoded, aligned with previous quick scan verifier behavior.
        // This can be changed to fetch from $settings['quick_scan_item_limit']
        return 5;
    }

    /**
     * Extracts all numeric IDs from a string, potentially unserializing or JSON decoding it.
     *
     * This function attempts to parse a string that might contain attachment IDs in various formats:
     * - A single numeric ID (e.g., "123")
     * - Comma-separated numeric IDs (e.g., "123,456,789")
     * - A serialized PHP array or object containing numeric IDs.
     * - A JSON string representing an array or object containing numeric IDs.
     * - As a fallback, it uses regex to find any sequence of digits.
     *
     * @param string|mixed $string_to_parse The string or data to parse.
     * @return array An array of unique, positive integer IDs found.
     */
    public static function extract_attachment_ids_from_string($string_to_parse): array {
        $found_ids = [];

        if (empty($string_to_parse)) {
            return [];
        }

        // If it's already an array or object, directly try to extract from it.
        if (is_array($string_to_parse) || is_object($string_to_parse)) {
            self::recursively_extract_ids_from_array($string_to_parse, $found_ids);
            return array_values(array_unique(array_filter($found_ids, function ($id) {
                return is_int($id) && $id > 0;
            })));
        }

        if (!is_string($string_to_parse)) {
            return [];
        }

        $trimmed_string = trim($string_to_parse);

        // 1. Check if it's a simple numeric ID
        if (is_numeric($trimmed_string)) {
            $id = (int)$trimmed_string;
            if ($id > 0) {
                $found_ids[] = $id;
            }
        }

        // 2. Check for comma-separated IDs (even if only one, is_numeric would catch it first if purely numeric)
        if (strpos($trimmed_string, ',') !== false) {
            $potential_ids = explode(',', $trimmed_string);
            foreach ($potential_ids as $p_id) {
                $p_id_trimmed = trim($p_id);
                if (is_numeric($p_id_trimmed)) {
                    $id = (int)$p_id_trimmed;
                    if ($id > 0) {
                        $found_ids[] = $id;
                    }
                }
            }
        }

        // 3. Attempt to unserialize (if it looks like a serialized string)
        // Test if string is serialized
        // Test if string is serialized (simplified check)
        if ($trimmed_string !== 'b:0;' && $trimmed_string !== 'N;' && preg_match('/^[aOs]:[0-9]+:.*[;}s]$/', $trimmed_string)) {
            // The @ is to suppress errors from invalid serialized strings
            $unserialized_data = @unserialize($trimmed_string);
            if ($unserialized_data !== false) {
                self::recursively_extract_ids_from_array($unserialized_data, $found_ids);
            }
        }

        // 4. Attempt to JSON decode (if it looks like a JSON string)
        if (is_string($trimmed_string) && (
            (strpos($trimmed_string, '{') === 0 || strpos($trimmed_string, '[') === 0) &&
            (substr($trimmed_string, -1) === '}' || substr($trimmed_string, -1) === ']')
        )) {
            $decoded_data = json_decode($trimmed_string, true); // true for associative array
            if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded_data) || is_object($decoded_data))) {
                self::recursively_extract_ids_from_array($decoded_data, $found_ids);
            }
        }

        // 5. Fallback: Regex to find any standalone numbers in the string
        // This is a bit broad but can catch IDs in simple custom formats or embedded in text
        if (preg_match_all('/\\b(\\d+)\\b/', $trimmed_string, $matches)) {
            foreach ($matches[1] as $numeric_string) {
                $id = (int)$numeric_string;
                if ($id > 0) {
                    $found_ids[] = $id;
                }
            }
        }

        // Remove duplicates and ensure all are positive integers
        return array_values(array_unique(array_filter($found_ids, function ($id) {
            return is_int($id) && $id > 0;
        })));
    }

    /**
     * Helper function to recursively search for integer IDs in an array or object.
     *
     * @param mixed $data The array or object to search.
     * @param array &$found_ids Pass by reference: an array to accumulate found IDs.
     */
    private static function recursively_extract_ids_from_array($data, array &$found_ids) {
        if (is_array($data) || is_object($data)) {
            foreach ($data as $key => $value) {
                if (is_numeric($value) && !is_string($value)) { // Check for numeric values that are not strings themselves
                    $id = (int)$value;
                    if ($id > 0) {
                        $found_ids[] = $id;
                    }
                } elseif (is_array($value) || is_object($value)) {
                    self::recursively_extract_ids_from_array($value, $found_ids);
                } elseif (is_string($value)) {
                    // If a string value is found, it might be a simple ID or comma-separated IDs
                    // or even a nested serialized/JSON string, but avoid infinite recursion here.
                    // Basic check for numeric string / comma separated
                    if (is_numeric($value)) {
                        $id = (int)$value;
                        if ($id > 0) $found_ids[] = $id;
                    } elseif (strpos($value, ',') !== false) {
                        $potential_ids = explode(',', $value);
                        foreach ($potential_ids as $p_id) {
                            $p_id_trimmed = trim($p_id);
                            if (is_numeric($p_id_trimmed)) {
                                $id = (int)$p_id_trimmed;
                                if ($id > 0) $found_ids[] = $id;
                            }
                        }
                    }
                    // Deeper parsing of nested strings (JSON/serialized within an array element) can be added if necessary
                    // but adds complexity. For now, focusing on direct numeric values and top-level string parsing.
                }
            }
        }
    }
}
