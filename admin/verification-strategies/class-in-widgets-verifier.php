<?php

/**
 * Verification strategy for media in widgets.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Logger;

/**
 * Verifies attachments used in widgets using an index table.
 */
class In_Widgets_Verifier extends Abstract_Verifier {

    /**
     * Initialize the verifier with database access and stats.
     *
     * @param string $slug The verifier's slug.
     * @param \wpdb $wpdb WordPress database object.
     * @param array $media_stats Pre-calculated media usage statistics.
     */
    public function __construct(string $slug, \wpdb $wpdb, array $media_stats) {
        parent::__construct($slug, $wpdb, $media_stats);
        // The index_table_name is now set in Abstract_Verifier based on the slug.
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
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            attachment_id BIGINT UNSIGNED NOT NULL,
            object_id BIGINT UNSIGNED NOT NULL,
            object_type VARCHAR(255) NOT NULL,
            context VARCHAR(255) NOT NULL,
            sub_context VARCHAR(255) NULL,
            PRIMARY KEY (id),
            UNIQUE KEY unique_usage (attachment_id, object_id, context(191), sub_context(191)),
            KEY idx_attachment_id (attachment_id),
            KEY idx_object_id (object_id)
        ) {$this->wpdb->get_charset_collate()};",
            'description' => 'Widgets Verifier Index'
        ];
    }



    /**
     * {@inheritdoc}
     */
    protected function get_data_sources_config(): array {
        return [
            'widget_options' => [
                'total_count_callback' => [$this, 'get_total_widget_option_count'],
                // fetch_callback is implicitly fetch_data_batch by Abstract_Verifier
            ],
        ];
    }

    /**
     * Gets the total count of widget options.
     */
    protected function get_total_widget_option_count(string $data_source_name, array $args = []): int {
        $query = "SELECT COUNT(option_id) FROM {$this->wpdb->options} WHERE option_name LIKE 'widget_%'";
        $total_count = (int) $this->wpdb->get_var($query);
        Logger::debug(sprintf('%s: Total widget options to scan for %s: %d', $this->get_verifier_name(), $data_source_name, $total_count));
        return $total_count;
    }

    /**
     * {@inheritdoc}
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        $offset = $args['offset'] ?? 0;
        $limit = $args['limit'] ?? $this->batch_size;

        $query = $this->wpdb->prepare("
            SELECT option_id, option_name, option_value 
            FROM {$this->wpdb->options}
            WHERE option_name LIKE 'widget_%'
            AND option_name NOT LIKE '%_version'
            AND option_name NOT LIKE '%_settings' 
            AND option_name NOT LIKE '%_config'
            AND option_name NOT LIKE '%_options'
            AND option_name REGEXP '^widget_[a-zA-Z0-9_-]+$'
            ORDER BY option_id ASC
            LIMIT %d OFFSET %d
        ", $limit, $offset);

        $batch_data = $this->wpdb->get_results($query, ARRAY_A);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error fetching widget options batch for %s: %s', $this->get_verifier_name(), $data_source_name, $this->wpdb->last_error));
            return null;
        }
        Logger::debug(sprintf('%s: Fetched %d widget options for %s (offset: %d, limit: %d)', $this->get_verifier_name(), count($batch_data), $data_source_name, $offset, $limit));
        return $batch_data ?: [];
    }

    /**
     * Recursively searches widget data for attachment IDs.
     *
     * @param mixed  $data        The widget data array or object.
     * @param string $current_path Internal path tracking for sub_context.
     * @return array Found attachment IDs with their paths: [['id' => id, 'path' => path], ...]
     */
    private function _recursive_find_ids_in_data($data, string $current_path = ''): array {
        $found_ids_with_paths = [];
        if (!is_array($data) && !is_object($data)) {
            return $found_ids_with_paths;
        }

        $id_keys = ['attachment_id', 'image_id', 'media_id', 'id', 'background_image_id', 'logo_id']; // Common keys

        foreach ($data as $key => $value) {
            $new_path_segment = is_numeric($key) ? strval($key) : strval($key); // Ensure key is string for path construction
            $new_path = $current_path ? ($current_path . '.' . $new_path_segment) : $new_path_segment;

            if (in_array(strtolower(strval($key)), $id_keys) && is_numeric($value) && $value > 0) {
                $attachment_id = (int) $value;
                if (get_post_type($attachment_id) === 'attachment') {
                    $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path];
                }
            }

            if (is_string($value) && is_numeric($value) && (int)$value > 0 && !in_array(strtolower(strval($key)), $id_keys)) {
                $attachment_id = (int) $value;
                if (get_post_type($attachment_id) === 'attachment') {
                    $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path . '(direct_value)'];
                }
            }

            if (is_string($value) && strlen($value) > 20) {
                if (preg_match_all('/wp-image-(\d+)/i', $value, $matches_class)) {
                    foreach ($matches_class[1] as $match_id) {
                        $attachment_id = (int)$match_id;
                        if ($attachment_id > 0 && get_post_type($attachment_id) === 'attachment') {
                            $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path . '(html_class)'];
                        }
                    }
                }
                if (preg_match_all('/(https?:[^\s"\']+)/i', $value, $matches_url)) {
                    foreach ($matches_url[1] as $url) {
                        if (strpos($url, 'wp-content/uploads') !== false) {
                            $attachment_id = attachment_url_to_postid(esc_url_raw($url));
                            if ($attachment_id > 0 && get_post_type($attachment_id) === 'attachment') {
                                $found_ids_with_paths[] = ['id' => $attachment_id, 'path' => $new_path . '(html_url)'];
                            }
                        }
                    }
                }
            }

            if (is_array($value) || is_object($value)) {
                $found_ids_with_paths = array_merge($found_ids_with_paths, $this->_recursive_find_ids_in_data($value, $new_path));
            }
        }
        // Deduplicate based on id and path to avoid issues if same ID found via different paths or methods within the same recursive call branch for a specific sub-array/object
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
        if (!is_array($item) || empty($item['option_id']) || empty($item['option_name']) || !isset($item['option_value'])) {
            Logger::warning(sprintf('%s: Invalid item structure for widget option processing.', $this->get_verifier_name()), ['item' => $item]);
            return null;
        }

        $option_id = (int) $item['option_id'];
        $option_name = $item['option_name'];
        $option_value = $item['option_value'];
        $widget_type = str_replace('widget_', '', $option_name);

        // Pre-validation before unserialization
        if (empty($option_value) || !is_string($option_value)) {
            return null;
        }

        // Check if it looks like serialized data
        if (!$this->is_likely_serialized($option_value)) {
            Logger::debug(sprintf('%s: Option %s does not contain serialized data, skipping.', $this->get_verifier_name(), $option_name));
            return null;
        }

        $widget_data = @unserialize($option_value);

        if (false === $widget_data && $option_value !== serialize(false)) {
            Logger::debug(sprintf('%s: Failed to unserialize widget data for option_id %d (%s) - likely corrupted data or plugin metadata.', $this->get_verifier_name(), $option_id, $option_name));
            return null;
        }

        $index_rows = [];
        $found_attachment_details = [];

        if (is_array($widget_data) || is_object($widget_data)) {
            $found_attachment_details = $this->_recursive_find_ids_in_data($widget_data);
        } elseif (is_string($widget_data) && is_numeric($widget_data) && (int)$widget_data > 0) {
            $potential_id = (int)$widget_data;
            if (get_post_type($potential_id) === 'attachment') {
                Logger::debug(sprintf('%s: Found direct attachment ID %d in widget option %s (ID: %d)', $this->get_verifier_name(), $potential_id, $option_name, $option_id));
                $found_attachment_details[] = ['id' => $potential_id, 'path' => 'direct_value'];
            }
        }

        if (empty($found_attachment_details)) {
            return null;
        }

        $unique_ids_in_option = []; // To ensure one attachment ID is indexed only once per widget option instance
        foreach ($found_attachment_details as $detail) {
            $attachment_id = $detail['id'];
            $path = $detail['path'];

            if (isset($unique_ids_in_option[$attachment_id])) continue;

            $index_rows[] = [
                'attachment_id' => $attachment_id,
                'object_id'     => $option_id,
                'object_type'   => 'widget',
                'context'       => $widget_type,
                'sub_context'   => substr($path, 0, 250),
            ];
            $unique_ids_in_option[$attachment_id] = true;
        }

        if (!empty($index_rows)) {
            Logger::debug(sprintf('%s: Extracted %d unique index rows for widget option_id %d (%s)', $this->get_verifier_name(), count($index_rows), $option_id, $option_name));
        }
        return $index_rows ?: null;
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
        return (int)$count > 0;
    }

    /**
     * {@inheritdoc}
     */
    public function get_samples(int $offset, int $limit): array {
        $results = [
            'samples'      => [],
            'query_info'   => '',
            'confidence'   => 0,
            'has_more'     => false,
            'total_count'  => 0,
        ];

        $total_indexed_sql = "SELECT COUNT(DISTINCT attachment_id) FROM {$this->index_table_name}";
        $total_indexed_items = (int) $this->wpdb->get_var($total_indexed_sql);
        $results['total_count'] = $total_indexed_items;

        if (0 === $total_indexed_items) {
            $results['query_info'] = 'No items found in the widgets index.';
            return $results;
        }

        // Check if offset is beyond total count
        if ($offset >= $total_indexed_items) {
            $results['query_info'] = sprintf(
                __('Requested offset (%d) is beyond the total count (%d). All %d items have been displayed.', 'remove-unused-media-pro'),
                $offset,
                $total_indexed_items,
                $total_indexed_items
            );
            $results['confidence'] = 100;
            return $results;
        }

        $index_populated = $this->is_index_populated();
        $results['confidence'] = $index_populated ? 85 : 40; // Lower confidence due to complex widget parsing

        $sql = $this->wpdb->prepare(
            "SELECT DISTINCT idx.attachment_id, p.post_title 
             FROM {$this->index_table_name} idx
             JOIN {$this->wpdb->posts} p ON idx.attachment_id = p.ID
             WHERE p.post_type = 'attachment'
             ORDER BY idx.attachment_id DESC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        );
        $raw_samples = $this->wpdb->get_results($sql);

        if (null === $raw_samples) {
            $results['query_info'] = 'Error retrieving samples: ' . $this->wpdb->last_error;
            Logger::error(sprintf('%s: Error retrieving samples for get_samples: %s', $this->get_verifier_name(), $this->wpdb->last_error));
            return $results;
        }

        // Check for empty results with a specific message
        if (empty($raw_samples)) {
            $results['query_info'] = sprintf(
                __('No samples found at offset %d. Total available items: %d.', 'remove-unused-media-pro'),
                $offset,
                $total_indexed_items
            );
            return $results;
        }

        $results['has_more'] = (count($raw_samples) === $limit) && (($offset + $limit) < $total_indexed_items);

        foreach ($raw_samples as $sample) {
            $attachment = get_post($sample->attachment_id);
            if (!$attachment) continue;

            $usage_details_sql = $this->wpdb->prepare(
                "SELECT object_id, context, sub_context 
                 FROM {$this->index_table_name} 
                 WHERE attachment_id = %d LIMIT 10", // Widgets can have multiple usages
                $sample->attachment_id
            );
            $usages = $this->wpdb->get_results($usage_details_sql, ARRAY_A);

            $usage_items_for_js = [];
            if (!empty($usages)) {
                foreach ($usages as $usage) {
                    // For widgets, the object_id is typically a widget instance ID
                    // and context/sub_context contain the widget type and sidebar info
                    $widget_id = $usage['object_id'];
                    $widget_type = $usage['context'];
                    $sidebar_info = $usage['sub_context'];

                    // Create a meaningful title for the widget usage
                    $widget_title = sprintf(__('Widget: %s', 'remove-unused-media-pro'), $widget_type);

                    // For widgets, edit URL goes to the widgets admin page
                    $edit_url = admin_url('widgets.php');

                    $usage_items_for_js[] = [
                        'id' => $widget_id, // Widget instance ID
                        'title' => $widget_title,
                        'permalink' => null, // Widgets don't have frontend permalinks
                        'edit_url' => $edit_url,
                        'type' => __('Widget', 'remove-unused-media-pro'), // User-friendly type label
                        'type_slug' => 'widget', // For banner styling
                        'context_info' => sprintf(__('Sidebar: %s', 'remove-unused-media-pro'), $sidebar_info), // Show which sidebar
                    ];
                }
            }

            // Prepare the $sample_usage_details argument for $this->format_sample()
            // This structure aligns with what Abstract_Verifier::format_sample expects
            // and how the JS `createSampleElement` will consume `usageItems`.
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Used in Widgets', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Used in %d widget.', 'Used in %d widgets.', count($usage_items_for_js), 'remove-unused-media-pro'), count($usage_items_for_js)),
                'usageItems' => $usage_items_for_js // This is the array our JS will iterate over
            ];

            $results['samples'][] = $this->format_sample((int)$sample->attachment_id, $attachment, $sample_usage_details_for_formatter);
        }

        $results['query_info'] = $this->wpdb->last_query;
        return $results;
    }

    // Add helper method for serialization detection
    private function is_likely_serialized(string $data): bool {
        if (empty($data) || strlen($data) < 4) {
            return false;
        }

        // Check for common serialized data patterns
        return (
            preg_match('/^[aOs]:[0-9]+:/', $data) ||  // Array, Object, string
            preg_match('/^[bdi]:[0-9.;]*/', $data) || // Boolean, double, integer
            $data === 'N;'                            // NULL
        );
    }
}
