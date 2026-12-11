<?php

/**
 * Verification strategy for media used in WordPress Customizer settings.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

// Ensure the base class is available
require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php';

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Util;

/**
 * Verifies media usage in WordPress Customizer settings including theme mods,
 * header images, background images, logos, and other customizer options.
 */
class In_Customizer_Verifier extends Abstract_Verifier {

    /**
     * Constructor
     *
     * @param string $slug The verifier's slug.
     * @param \wpdb $wpdb WordPress database object.
     * @param array $media_stats Pre-calculated media usage statistics.
     */
    public function __construct(string $slug, \wpdb $wpdb, array $media_stats) {
        parent::__construct($slug, $wpdb, $media_stats);
    }

    /**
     * Returns the table definition for this verifier.
     *
     * @return array Table definition with name, schema, and description
     */
    public function get_table_definition(): array {
        return [
            'name' => $this->index_table_name,
            'schema' => "CREATE TABLE {$this->index_table_name} (
                `attachment_id` BIGINT(20) UNSIGNED NOT NULL,
                `object_id` BIGINT(20) UNSIGNED NOT NULL,
                `object_type` VARCHAR(30) NOT NULL DEFAULT 'customizer',
                `context` VARCHAR(100) NOT NULL,
                `sub_context` VARCHAR(250) DEFAULT NULL,
                INDEX `attachment_id` (`attachment_id`),
                INDEX `object_id` (`object_id`),
                INDEX `context` (`context`)
            ) {$this->wpdb->get_charset_collate()};",
            'description' => 'Customizer Media Usage Index'
        ];
    }

    /**
     * Configures data sources for customizer options.
     *
     * @return array Data source configuration
     */
    protected function get_data_sources_config(): array {
        return [
            'customizer_options' => [
                'description' => 'WordPress Customizer and theme mod options',
                'count_method' => 'get_total_customizer_option_count',
                'batch_method' => 'fetch_data_batch',
            ],
            'customizer_postmeta' => [
                'description' => 'WordPress Customizer post meta fields',
                'count_method' => 'get_total_customizer_postmeta_count',
                'batch_method' => 'fetch_data_batch',
            ]
        ];
    }

    /**
     * Gets the total count of customizer-related options.
     *
     * @param string $data_source_name The data source name.
     * @param array $args Additional arguments.
     * @return int Total count of customizer options.
     */
    protected function get_total_customizer_option_count(string $data_source_name, array $args = []): int {
        $query = "SELECT COUNT(option_id) FROM {$this->wpdb->options} 
                  WHERE option_name LIKE 'theme_mods_%' 
                  OR option_name IN ('header_image', 'header_image_data', 'background_image', 'custom_logo', 'site_icon')
                  OR option_name LIKE '%customizer%'
                  OR option_name LIKE '%_customize_%'";

        $total_count = (int) $this->wpdb->get_var($query);
        Logger::debug(sprintf('%s: Total customizer options to scan for %s: %d', $this->get_verifier_name(), $data_source_name, $total_count));
        return $total_count;
    }

    /**
     * Gets the total count of customizer-related post meta.
     *
     * @param string $data_source_name The data source name.
     * @param array $args Additional arguments.
     * @return int Total count of customizer post meta.
     */
    protected function get_total_customizer_postmeta_count(string $data_source_name, array $args = []): int {
        $query = "SELECT COUNT(meta_id) FROM {$this->wpdb->postmeta} 
                  WHERE meta_key = '_wp_attachment_is_custom_header'
                  OR meta_key = '_wp_attachment_is_custom_background'
                  OR meta_key LIKE '_wp_attachment_custom_header_last_used_%'
                  OR meta_key LIKE '_wp_attachment_custom_background_last_used_%'";

        $total_count = (int) $this->wpdb->get_var($query);
        Logger::debug(sprintf('%s: Total customizer post meta to scan for %s: %d', $this->get_verifier_name(), $data_source_name, $total_count));
        return $total_count;
    }

    /**
     * {@inheritdoc}
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        if ($data_source_name === 'customizer_options') {
            return $this->fetch_customizer_options_batch($args);
        } elseif ($data_source_name === 'customizer_postmeta') {
            return $this->fetch_customizer_postmeta_batch($data_source_name, $args);
        }

        Logger::error(sprintf('%s: Unknown data source in fetch_data_batch: %s', $this->get_verifier_name(), $data_source_name));
        return null;
    }

    /**
     * Fetches a batch of customizer options data.
     *
     * @param array $args Arguments including offset and limit.
     * @return array|null Array of options data or null on error.
     */
    private function fetch_customizer_options_batch(array $args): ?array {
        $offset = $args['offset'] ?? 0;
        $limit = $args['limit'] ?? $this->batch_size;

        $query = $this->wpdb->prepare("
            SELECT option_id, option_name, option_value 
            FROM {$this->wpdb->options}
            WHERE (option_name LIKE 'theme_mods_%' 
                   OR option_name IN ('header_image', 'header_image_data', 'background_image', 'custom_logo', 'site_icon')
                   OR option_name LIKE '%customizer%'
                   OR option_name LIKE '%_customize_%')
            AND option_value != ''
            ORDER BY option_id ASC
            LIMIT %d OFFSET %d
        ", $limit, $offset);

        $batch_data = $this->wpdb->get_results($query, ARRAY_A);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error fetching customizer options batch: %s', $this->get_verifier_name(), $this->wpdb->last_error));
            return null;
        }

        Logger::debug(sprintf('%s: Fetched %d customizer options (offset: %d, limit: %d)', $this->get_verifier_name(), count($batch_data), $offset, $limit));
        return $batch_data ?: [];
    }

    /**
     * Fetches a batch of customizer post meta data.
     *
     * @param string $data_source_name The data source name.
     * @param array $args Arguments including offset and limit.
     * @return array|null Array of post meta data or null on error.
     */
    protected function fetch_customizer_postmeta_batch(string $data_source_name, array $args): ?array {
        $offset = $args['offset'] ?? 0;
        $limit = $args['limit'] ?? $this->batch_size;

        $query = $this->wpdb->prepare("
            SELECT meta_id, post_id, meta_key, meta_value 
            FROM {$this->wpdb->postmeta}
            WHERE (meta_key = '_wp_attachment_is_custom_header'
                   OR meta_key = '_wp_attachment_is_custom_background'
                   OR meta_key LIKE '_wp_attachment_custom_header_last_used_%'
                   OR meta_key LIKE '_wp_attachment_custom_background_last_used_%')
            AND meta_value != ''
            ORDER BY meta_id ASC
            LIMIT %d OFFSET %d
        ", $limit, $offset);

        $batch_data = $this->wpdb->get_results($query, ARRAY_A);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error fetching customizer post meta batch for %s: %s', $this->get_verifier_name(), $data_source_name, $this->wpdb->last_error));
            return null;
        }

        Logger::debug(sprintf('%s: Fetched %d customizer post meta records for %s (offset: %d, limit: %d)', $this->get_verifier_name(), count($batch_data), $data_source_name, $offset, $limit));
        return $batch_data ?: [];
    }

    /**
     * Recursively searches customizer data for attachment IDs.
     *
     * @param mixed  $data        The customizer data array or object.
     * @param string $current_path Internal path tracking for sub_context.
     * @return array Found attachment IDs with their paths: [['id' => id, 'path' => path], ...]
     */
    private function recursive_find_ids_in_customizer_data($data, string $current_path = ''): array {
        $found_ids_with_paths = [];

        if (!is_array($data) && !is_object($data)) {
            return $found_ids_with_paths;
        }

        // Common keys used in customizer for attachment IDs
        $id_keys = [
            'header_image',
            'header_image_data',
            'background_image',
            'background_image_url',
            'custom_logo',
            'site_icon',
            'attachment_id',
            'image_id',
            'media_id',
            'id',
            'logo_id',
            'icon_id',
            'favicon_id',
            'banner_image',
            'hero_image'
        ];

        foreach ($data as $key => $value) {
            $new_path_segment = is_numeric($key) ? strval($key) : strval($key);
            $new_path = $current_path ? ($current_path . '.' . $new_path_segment) : $new_path_segment;

            // Check for direct attachment ID values
            if (in_array(strtolower(strval($key)), $id_keys) && is_numeric($value) && $value > 0) {
                $attachment_id = (int) $value;
                if (get_post_type($attachment_id) === 'attachment') {
                    $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path];
                }
            }

            // Check for numeric strings that might be attachment IDs
            if (is_string($value) && is_numeric($value) && (int)$value > 0) {
                $attachment_id = (int) $value;
                if (get_post_type($attachment_id) === 'attachment') {
                    $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path . '(string_id)'];
                }
            }

            // Check for URLs in customizer data
            if (is_string($value) && strlen($value) > 10) {
                // Look for upload URLs
                if (preg_match_all('/(https?:[^\s"\']+)/i', $value, $matches_url)) {
                    foreach ($matches_url[1] as $url) {
                        if (strpos($url, 'wp-content/uploads') !== false) {
                            $attachment_id = attachment_url_to_postid(esc_url_raw($url));
                            if ($attachment_id > 0 && get_post_type($attachment_id) === 'attachment') {
                                $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path . '(url)'];
                            }
                        }
                    }
                }

                // Look for wp-image CSS classes
                if (preg_match_all('/wp-image-(\d+)/i', $value, $matches_class)) {
                    foreach ($matches_class[1] as $match_id) {
                        $attachment_id = (int)$match_id;
                        if ($attachment_id > 0 && get_post_type($attachment_id) === 'attachment') {
                            $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path . '(css_class)'];
                        }
                    }
                }
            }

            // Recursively search nested arrays/objects
            if (is_array($value) || is_object($value)) {
                $found_ids_with_paths = array_merge($found_ids_with_paths, $this->recursive_find_ids_in_customizer_data($value, $new_path));
            }
        }

        // Deduplicate results
        $unique_found = [];
        foreach ($found_ids_with_paths as $found_item) {
            $unique_key = $found_item['id'] . '_' . $found_item['path'];
            if (!isset($unique_found[$unique_key])) {
                $unique_found[$unique_key] = $found_item;
            }
        }

        return array_values($unique_found);
    }

    /**
     * {@inheritdoc}
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if ($data_source_name === 'customizer_options') {
            return $this->extract_customizer_options_data($item);
        } elseif ($data_source_name === 'customizer_postmeta') {
            return $this->extract_customizer_postmeta_data($item);
        }

        Logger::warning(sprintf('%s: Unknown data source: %s', $this->get_verifier_name(), $data_source_name));
        return null;
    }

    /**
     * Extracts data from customizer options.
     *
     * @param array $item The option item from the database.
     * @return array|null Index rows or null if none found.
     */
    private function extract_customizer_options_data(array $item): ?array {
        if (!is_array($item) || !array_key_exists('option_id', $item) || !array_key_exists('option_name', $item) || !array_key_exists('option_value', $item) || trim($item['option_name']) === '') {
            Logger::warning(sprintf('%s: Invalid item structure for customizer option processing.', $this->get_verifier_name()), ['item' => $item]);
            return null;
        }

        $option_id = (int) $item['option_id'];
        $option_name = $item['option_name'];
        $option_value = $item['option_value'];

        // Pre-validation
        if (empty($option_value) || !is_string($option_value)) {
            return null;
        }

        $index_rows = [];
        $found_attachment_details = [];

        // Handle serialized data (theme_mods are typically serialized)
        if ($this->is_likely_serialized($option_value)) {
            $customizer_data = @unserialize($option_value);

            if (false === $customizer_data && $option_value !== serialize(false)) {
                Logger::debug(sprintf('%s: Failed to unserialize customizer data for option_id %d (%s)', $this->get_verifier_name(), $option_id, $option_name));
                return null;
            }

            if (is_array($customizer_data) || is_object($customizer_data)) {
                $found_attachment_details = $this->recursive_find_ids_in_customizer_data($customizer_data);
            }
        } else {
            // Handle non-serialized data (direct values)
            if (is_numeric($option_value) && (int)$option_value > 0) {
                $potential_id = (int)$option_value;
                if (get_post_type($potential_id) === 'attachment') {
                    $found_attachment_details[] = ['id' => $potential_id, 'path' => 'direct_value'];
                }
            } elseif (is_string($option_value)) {
                // Check for URLs or other string-based references
                $temp_data = [$option_name => $option_value];
                $found_attachment_details = $this->recursive_find_ids_in_customizer_data($temp_data);
            }
        }

        if (empty($found_attachment_details)) {
            return null;
        }

        // Determine context based on option name
        $context = $this->determine_customizer_context($option_name);

        $unique_ids_in_option = [];
        foreach ($found_attachment_details as $detail) {
            $attachment_id = $detail['id'];
            $path = $detail['path'];

            if (isset($unique_ids_in_option[$attachment_id])) continue;

            $index_rows[] = [
                'attachment_id' => $attachment_id,
                'object_id'     => $option_id,
                'object_type'   => 'customizer',
                'context'       => $context,
                'sub_context'   => substr($path, 0, 250),
            ];
            $unique_ids_in_option[$attachment_id] = true;
        }

        if (!empty($index_rows)) {
            Logger::debug(sprintf('%s: Extracted %d unique index rows for customizer option_id %d (%s)', $this->get_verifier_name(), count($index_rows), $option_id, $option_name));
        }

        return $index_rows ?: null;
    }

    /**
     * Extracts data from customizer post meta.
     *
     * @param array $item The post meta item from the database.
     * @return array|null Index rows or null if none found.
     */
    private function extract_customizer_postmeta_data(array $item): ?array {
        if (!is_array($item) || !array_key_exists('meta_id', $item) || !array_key_exists('post_id', $item) || !array_key_exists('meta_key', $item) || trim($item['meta_key']) === '') {
            Logger::warning(sprintf('%s: Invalid item structure for customizer post meta processing.', $this->get_verifier_name()), ['item' => $item]);
            return null;
        }

        $meta_id = (int) $item['meta_id'];
        $post_id = (int) $item['post_id'];
        $meta_key = $item['meta_key'];
        $meta_value = $item['meta_value'] ?? '';

        // Verify this is actually an attachment
        if (get_post_type($post_id) !== 'attachment') {
            return null;
        }

        // Determine context based on meta key
        $context = $this->determine_customizer_meta_context($meta_key);

        $index_row = [
            'attachment_id' => $post_id,
            'object_id'     => $meta_id,
            'object_type'   => 'customizer_meta',
            'context'       => $context,
            'sub_context'   => $meta_key,
        ];

        Logger::debug(sprintf('%s: Extracted customizer meta for attachment %d (meta_key: %s)', $this->get_verifier_name(), $post_id, $meta_key));

        return [$index_row];
    }

    /**
     * Determines the context for a customizer option based on its name.
     *
     * @param string $option_name The option name.
     * @return string The context label.
     */
    private function determine_customizer_context(string $option_name): string {
        if (strpos($option_name, 'theme_mods_') === 0) {
            $theme_name = substr($option_name, 11); // Remove 'theme_mods_' prefix
            return 'theme_mods_' . $theme_name;
        }

        switch ($option_name) {
            case 'header_image':
            case 'header_image_data':
                return 'header_image';
            case 'background_image':
                return 'background_image';
            case 'custom_logo':
                return 'custom_logo';
            case 'site_icon':
                return 'site_icon';
            default:
                if (strpos($option_name, 'customizer') !== false) {
                    return 'customizer_general';
                }
                return 'other_theme_option';
        }
    }

    /**
     * Determines the context for a customizer meta key.
     *
     * @param string $meta_key The meta key.
     * @return string The context label.
     */
    private function determine_customizer_meta_context(string $meta_key): string {
        switch ($meta_key) {
            case '_wp_attachment_is_custom_header':
                return 'custom_header_attachment';
            case '_wp_attachment_is_custom_background':
                return 'custom_background_attachment';
            default:
                if (strpos($meta_key, '_wp_attachment_custom_header_last_used_') === 0) {
                    $theme_name = substr($meta_key, strlen('_wp_attachment_custom_header_last_used_'));
                    return 'custom_header_theme_' . $theme_name;
                } elseif (strpos($meta_key, '_wp_attachment_custom_background_last_used_') === 0) {
                    $theme_name = substr($meta_key, strlen('_wp_attachment_custom_background_last_used_'));
                    return 'custom_background_theme_' . $theme_name;
                }
                return 'customizer_meta_other';
        }
    }

    /**
     * Checks if a string looks like serialized data.
     *
     * @param string $data The data to check.
     * @return bool True if it looks serialized.
     */
    private function is_likely_serialized(string $data): bool {
        $data = trim($data);
        if (empty($data)) {
            return false;
        }

        // Check for common serialization patterns
        return (
            substr($data, 0, 2) === 'a:' ||  // array
            substr($data, 0, 2) === 'O:' ||  // object
            substr($data, 0, 2) === 's:' ||  // string
            substr($data, 0, 2) === 'i:' ||  // integer
            substr($data, 0, 2) === 'd:' ||  // double
            substr($data, 0, 2) === 'b:' ||  // boolean
            substr($data, 0, 2) === 'N;'     // null
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function insert_batch_into_index(array $items_to_insert, string $data_source_name): int {
        if (empty($items_to_insert)) {
            return 0;
        }

        $columns = ['attachment_id', 'object_id', 'object_type', 'context', 'sub_context'];
        $formats = ['%d', '%d', '%s', '%s', '%s'];

        $inserted_count = $this->batch_insert($items_to_insert, $columns, $formats);

        if ($inserted_count > 0) {
            Logger::debug(sprintf('%s: Inserted %d rows into %s for data source %s.', $this->get_verifier_name(), $inserted_count, $this->index_table_name, $data_source_name));
        } elseif ($inserted_count < 0) {
            Logger::error(sprintf('%s: Error inserting batch into %s. DB error: %s', $this->get_verifier_name(), $this->index_table_name, $this->wpdb->last_error));
            return 0;
        }

        return $inserted_count;
    }

    /**
     * {@inheritdoc}
     */
    public function is_used(int $attachment_id): bool {
        if (empty($attachment_id) || !is_numeric($attachment_id)) {
            return false;
        }

        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->index_table_name} WHERE attachment_id = %d",
                $attachment_id
            )
        );

        return (int) $count > 0;
    }

    /**
     * {@inheritdoc}
     */
    public function get_samples(int $offset, int $limit): array {
        $query_info = '';
        $confidence = 95; // High confidence for customizer data
        $samples = [];
        $total_count = 0;
        $has_more = false;

        try {
            // Get total count
            $total_count = (int) $this->wpdb->get_var("SELECT COUNT(DISTINCT attachment_id) FROM {$this->index_table_name}");

            if ($total_count > 0) {
                // Get sample data with attachment info
                $sql = $this->wpdb->prepare("
                    SELECT DISTINCT 
                        i.attachment_id,
                        i.context,
                        i.sub_context,
                        p.post_title,
                        p.post_date
                    FROM {$this->index_table_name} i
                    JOIN {$this->wpdb->posts} p ON i.attachment_id = p.ID
                    WHERE p.post_type = 'attachment'
                    ORDER BY i.attachment_id ASC
                    LIMIT %d OFFSET %d
                ", $limit, $offset);

                $results = $this->wpdb->get_results($sql);
                $query_info = $this->wpdb->last_query;

                if ($this->wpdb->last_error) {
                    throw new \Exception('Database error: ' . $this->wpdb->last_error);
                }

                foreach ($results as $row) {
                    $attachment_id = (int) $row->attachment_id;
                    $attachment = get_post($attachment_id);

                    if ($attachment instanceof \WP_Post) {
                        $usage_details = [
                            'usage_context' => sprintf(__('Used in %s', 'remove-unused-media-pro'), ucfirst(str_replace('_', ' ', $row->context))),
                            'description' => sprintf(__('This media is used in WordPress Customizer (%s).', 'remove-unused-media-pro'), $row->context),
                            'usageItems' => [
                                [
                                    'title' => sprintf(__('Customizer Setting: %s', 'remove-unused-media-pro'), $row->context),
                                    'type' => 'customizer',
                                    'id' => null,
                                    'edit_url' => admin_url('customize.php'),
                                    'permalink' => null
                                ]
                            ],
                            'banner_text' => 'CUSTOMIZER'
                        ];

                        $samples[] = $this->format_sample($attachment_id, $attachment, $usage_details);
                    }
                }

                $has_more = ($offset + count($samples)) < $total_count;
            } else {
                $query_info = __('No media found in customizer settings.', 'remove-unused-media-pro');
            }
        } catch (\Exception $e) {
            $query_info = __('Error fetching samples: ', 'remove-unused-media-pro') . $e->getMessage();
            Logger::error("In_Customizer_Verifier Error: {$e->getMessage()}");
            $confidence = 0;
        }

        return [
            'samples' => $samples,
            'query_info' => $query_info,
            'confidence' => $confidence,
            'has_more' => $has_more,
            'total_count' => $total_count
        ];
    }
}
