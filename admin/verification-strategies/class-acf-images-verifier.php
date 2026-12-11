<?php

/**
 * Verification strategy for ACF image fields.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Util;
// Ensure the base class is available
require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php';

/**
 * Verifies attachments used in Advanced Custom Fields using an index table.
 */
class ACF_Images_Verifier extends Abstract_Verifier {

    /**
     * Flag to indicate if ACF is active.
     *
     * @var bool|null Null until checked.
     */
    private $is_acf_active = null;

    /**
     * Initialize the verifier with database access and stats.
     *
     * @param string $slug The verifier's slug.
     * @param \wpdb $wpdb WordPress database object.
     * @param array $media_stats Pre-calculated media usage statistics.
     */
    public function __construct(string $slug, \wpdb $wpdb, array $media_stats) {
        parent::__construct($slug, $wpdb, $media_stats);
        $this->is_acf_active = function_exists('acf_get_field_groups');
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
            meta_id BIGINT UNSIGNED NOT NULL,
            field_name VARCHAR(255) NOT NULL,
            object_id BIGINT UNSIGNED NOT NULL,
            sub_field_name VARCHAR(255) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY unique_usage (attachment_id, meta_id, field_name(191), object_id),
            KEY idx_attachment_id (attachment_id),
            KEY idx_object_id (object_id),
            KEY idx_field_name (field_name(191))
        ) {$this->wpdb->get_charset_collate()};",
            'description' => 'ACF Images Verifier Index'
        ];
    }

    /**
     * Defines the data sources this verifier handles.
     *
     * @return array Configuration of data sources.
     */
    protected function get_data_sources_config(): array {
        if (!$this->is_acf_active) {
            return [];
        }
        return [
            'acf_fields' => [
                'fetch_callback'       => [$this, 'fetch_data_batch'],
                'total_count_callback' => [$this, 'get_total_acf_fields_count'],
                'label'                => __('ACF Fields', 'remove-unused-media-pro'),
            ],
        ];
    }

    /**
     * Fetches a batch of items where each item represents a potential attachment usage in an ACF field.
     *
     * This method queries postmeta for ACF fields that might contain attachment IDs.
     * It then expands these: if a single meta_value contains multiple attachment IDs,
     * multiple items are returned, one for each attachment_id, meta_row combination.
     * The `offset` and `limit` apply to the query for `postmeta` rows.
     *
     * @param string $data_source_name The name of the data source.
     * @param array  $args Arguments including 'offset' and 'limit' for postmeta query.
     * @return array|null An array of items, where each item is an associative array:
     *                    ['attachment_id' => int, 'meta_id' => int, 'post_id' => int, 'meta_key' => string],
     *                    or null on error, or empty array if no more data.
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        if (!$this->is_acf_active || $data_source_name !== 'acf_fields') {
            return [];
        }

        $limit = $args['limit'] ?? $this->batch_size;
        $offset = $args['offset'] ?? 0;

        $field_types_to_check = apply_filters('rump_acf_field_types_to_check', ['image', 'file', 'gallery', 'wysiwyg', 'repeater', 'flexible_content', 'group']);
        $field_keys_to_check = [];
        $meta_key_likes = [];

        $field_groups = acf_get_field_groups();
        if (empty($field_groups)) {
            Logger::info('ACF_Images_Verifier: No ACF field groups found.');
            return [];
        }

        foreach ($field_groups as $field_group) {
            $fields = acf_get_fields($field_group['key']);
            if (empty($fields)) {
                continue;
            }
            foreach ($fields as $field) {
                if (isset($field['type']) && in_array($field['type'], $field_types_to_check)) {
                    if (isset($field['name'])) $field_keys_to_check[] = $field['name'];
                    if (isset($field['key'])) $field_keys_to_check[] = $field['key'];
                    if (isset($field['name'])) $meta_key_likes[] = $this->wpdb->esc_like($field['name']) . '_%';
                    if (isset($field['key'])) $meta_key_likes[] = $this->wpdb->esc_like($field['key']) . '_%';
                }
            }
        }

        $field_keys_to_check = array_unique(array_filter($field_keys_to_check));
        $meta_key_likes = array_unique(array_filter($meta_key_likes));

        if (empty($field_keys_to_check) && empty($meta_key_likes)) {
            Logger::info('ACF_Images_Verifier: No relevant ACF field keys or LIKE patterns found to query against postmeta.');
            return [];
        }

        $where_clauses = [];
        if (!empty($field_keys_to_check)) {
            $placeholders = implode(', ', array_fill(0, count($field_keys_to_check), '%s'));
            $where_clauses[] = $this->wpdb->prepare("pm.meta_key IN ({$placeholders})", $field_keys_to_check);
        }
        foreach ($meta_key_likes as $like) {
            $where_clauses[] = $this->wpdb->prepare("pm.meta_key LIKE %s", $like);
        }

        $sql = $this->wpdb->prepare(
            "SELECT pm.meta_id, pm.post_id, pm.meta_key, pm.meta_value
             FROM {$this->wpdb->postmeta} pm
             WHERE (" . implode(' OR ', $where_clauses) . ")
             AND pm.meta_value IS NOT NULL AND pm.meta_value != ''
             ORDER BY pm.meta_id ASC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        );

        $meta_rows = $this->wpdb->get_results($sql);

        if ($this->wpdb->last_error) {
            Logger::error("ACF_Images_Verifier: Database error in fetch_data_batch - " . $this->wpdb->last_error);
            return null;
        }

        if (empty($meta_rows)) {
            return [];
        }

        $results_batch = [];
        foreach ($meta_rows as $meta_row) {
            // Ensure meta_value is a string before passing to extract_attachment_ids_from_string
            $meta_value_str = is_string($meta_row->meta_value) ? $meta_row->meta_value : maybe_serialize($meta_row->meta_value);
            if (empty($meta_value_str)) continue;

            // Call with fully qualified namespace to be explicit
            $attachment_ids = Util::extract_attachment_ids_from_string($meta_value_str);
            if (!empty($attachment_ids)) {
                foreach ($attachment_ids as $att_id) {
                    if (is_numeric($att_id) && $att_id > 0) {
                        $results_batch[] = [
                            'attachment_id' => (int) $att_id,
                            'meta_id'       => (int) $meta_row->meta_id,
                            'post_id'       => (int) $meta_row->post_id,
                            'meta_key'      => $meta_row->meta_key,
                        ];
                    }
                }
            }
        }
        return $results_batch;
    }

    /**
     * Gets the total count of distinct postmeta entries that match ACF field criteria.
     * This count is used by Abstract_Verifier to estimate progress for items fetched by fetch_data_batch.
     *
     * @param string $data_source_name The name of the data source.
     * @param array  $args Optional arguments.
     * @return int Total count of distinct meta_id entries.
     */
    protected function get_total_acf_fields_count(string $data_source_name, array $args = []): int {
        if (!$this->is_acf_active) {
            return 0;
        }

        $field_types_to_check = apply_filters('rump_acf_field_types_to_check', ['image', 'file', 'gallery', 'wysiwyg', 'repeater', 'flexible_content', 'group']);
        $field_keys_to_check = [];
        $meta_key_likes = [];

        $field_groups = acf_get_field_groups();
        if (empty($field_groups)) return 0;

        foreach ($field_groups as $field_group) {
            $fields = acf_get_fields($field_group['key']);
            if (empty($fields)) continue;
            foreach ($fields as $field) {
                if (isset($field['type']) && in_array($field['type'], $field_types_to_check)) {
                    if (isset($field['name'])) $field_keys_to_check[] = $field['name'];
                    if (isset($field['key'])) $field_keys_to_check[] = $field['key'];
                    if (isset($field['name'])) $meta_key_likes[] = $this->wpdb->esc_like($field['name']) . '_%';
                    if (isset($field['key'])) $meta_key_likes[] = $this->wpdb->esc_like($field['key']) . '_%';
                }
            }
        }

        $field_keys_to_check = array_unique(array_filter($field_keys_to_check));
        $meta_key_likes = array_unique(array_filter($meta_key_likes));

        if (empty($field_keys_to_check) && empty($meta_key_likes)) return 0;

        $where_clauses = [];
        if (!empty($field_keys_to_check)) {
            $placeholders = implode(', ', array_fill(0, count($field_keys_to_check), '%s'));
            $where_clauses[] = $this->wpdb->prepare("pm.meta_key IN ({$placeholders})", $field_keys_to_check);
        }
        foreach ($meta_key_likes as $like) {
            $where_clauses[] = $this->wpdb->prepare("pm.meta_key LIKE %s", $like);
        }

        $sql = "SELECT COUNT(DISTINCT pm.meta_id) 
                FROM {$this->wpdb->postmeta} pm 
                WHERE (" . implode(' OR ', $where_clauses) . ")
                AND pm.meta_value IS NOT NULL AND pm.meta_value != ''";

        $count = (int) $this->wpdb->get_var($sql);
        Logger::debug(sprintf('ACF_Images_Verifier: get_total_acf_fields_count SQL: %s, Count: %d', $sql, $count));
        return $count;
    }

    /**
     * Extracts structured data for a single item to be inserted into the ACF index.
     *
     * The $item is expected to be an associative array containing:
     * 'attachment_id', 'meta_id', 'post_id', 'meta_key'.
     *
     * @param array  $item A single data item from fetch_data_batch.
     * @param string $data_source_name The name of the data source.
     * @param array  $fetch_args The arguments passed to fetch_data_batch.
     * @return ?array<array<string, mixed>> An array containing a single associative array for the index row, or null/empty.
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if (empty($item) || !isset($item['attachment_id'], $item['meta_id'], $item['post_id'], $item['meta_key'])) {
            Logger::debug('ACF_Images_Verifier: extract_data_for_index received invalid item.', ['item' => $item]);
            return null;
        }

        $index_row_data = [
            'attachment_id'  => (int) $item['attachment_id'],
            'meta_id'        => (int) $item['meta_id'],
            'field_name'     => $item['meta_key'], // Storing the raw meta_key as field_name
            'object_id'      => (int) $item['post_id'],
            'sub_field_name' => null, // Keep null for now; parsing meta_key for sub_field can be complex.
        ];

        return [$index_row_data]; // Return as an array of rows (containing one row)
    }

    /**
     * Inserts a batch of structured items into the ACF index table.
     *
     * @param array $items_to_insert An array of structured data items.
     * @param string $data_source_name The name of the data source.
     * @return int The number of rows successfully inserted.
     */
    protected function insert_batch_into_index(array $items_to_insert, string $data_source_name): int {
        if (empty($items_to_insert) || !$this->is_acf_active) {
            return 0;
        }

        $columns = ['attachment_id', 'meta_id', 'field_name', 'object_id', 'sub_field_name'];
        $formats = ['%d', '%d', '%s', '%d', '%s'];

        // Use the batch_insert helper from Abstract_Verifier
        return $this->batch_insert($items_to_insert, $columns, $formats);
    }

    /**
     * Checks if a specific attachment ID is used according to this verifier's strategy.
     *
     * @param int $attachment_id The ID of the attachment to check.
     * @return bool True if the attachment is used, false otherwise.
     */
    public function is_used(int $attachment_id): bool {
        if (!$this->is_acf_active) {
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
     * Get usage details for an attachment.
     *
     * @param int $attachment_id Attachment ID.
     * @return array Usage details.
     */
    public function get_usage_details(int $attachment_id): array {
        if (!$this->is_acf_active) {
            return [];
        }

        $usages = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->index_table_name} WHERE attachment_id = %d",
                $attachment_id
            )
        );

        $details = [];
        foreach ($usages as $usage) {
            $field_label = $usage->field_name; // Raw meta_key
            $post_id = (int) $usage->object_id;
            $post_object = get_post($post_id);

            if ($post_object instanceof \WP_Post) {
                $object_title = $post_object->post_title ?: sprintf(__('Post #%d', 'remove-unused-media-pro'), $post_id);
                $post_type_obj = get_post_type_object($post_object->post_type);
                $object_type_label = $post_type_obj ? $post_type_obj->labels->singular_name : $post_object->post_type;
                $permalink = get_permalink($post_id);
                $edit_url = get_edit_post_link($post_id, '');

                $details[] = [
                    'id' => $post_id,
                    'title' => $object_title,
                    'permalink' => $permalink,
                    'edit_url' => $edit_url,
                    'type' => $object_type_label,
                    'type_slug' => $post_object->post_type,
                    'context_info' => sprintf(__('Field: %s', 'remove-unused-media-pro'), esc_html($field_label)),
                ];
            } else {
                // Handle cases where object_id might not be a post (e.g. user, term, option)
                // For now, we'll create a simpler entry if it's not a WP_Post
                $details[] = [
                    'id' => $post_id,
                    'title' => sprintf(__('Object ID %d (Type Unknown)', 'remove-unused-media-pro'), $post_id),
                    'permalink' => '',
                    'edit_url' => '', // No generic edit URL for non-posts
                    'type' => __('Unknown Type', 'remove-unused-media-pro'),
                    'type_slug' => 'unknown',
                    'context_info' => sprintf(__('Field: %s on Object ID: %d', 'remove-unused-media-pro'), esc_html($field_label), $post_id),
                ];
            }
        }
        return $details;
    }

    /**
     * Define admin columns for displaying usage details.
     *
     * @return array
     */
    public function get_admin_columns(): array {
        return [
            'rump_acf_field' => __('ACF Field', 'remove-unused-media-pro'),
            'rump_acf_object' => __('Used On (ACF)', 'remove-unused-media-pro'),
        ];
    }

    /**
     * Get the value for a specific admin column.
     *
     * @param string $column_name Column name.
     * @param object $usage_raw Raw usage data from index for one specific attachment.
     * @return string
     */
    public function get_admin_column_value(string $column_name, object $usage_raw): string {
        $output = '';
        switch ($column_name) {
            case 'rump_acf_field':
                $field_display = '<code>' . esc_html($usage_raw->field_name) . '</code>';
                $output = $field_display;
                break;
            case 'rump_acf_object':
                $post_title = get_the_title($usage_raw->object_id);
                $edit_link = get_edit_post_link($usage_raw->object_id);
                if ($edit_link) {
                    $output = sprintf('<a href="%s" target="_blank">%s (ID: %d)</a>', esc_url($edit_link), esc_html($post_title), $usage_raw->object_id);
                } else {
                    $output = sprintf('%s (ID: %d)', esc_html($post_title), $usage_raw->object_id);
                }
                break;
        }
        return $output;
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
            $results['query_info'] = 'No items found in the ACF images index.';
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
        $results['confidence'] = $index_populated ? 95 : 50; // High confidence for ACF field detection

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
                "SELECT object_id, object_type, context, sub_context 
                 FROM {$this->index_table_name} 
                 WHERE attachment_id = %d LIMIT 10", // ACF fields can have multiple usages
                $sample->attachment_id
            );
            $usages = $this->wpdb->get_results($usage_details_sql, ARRAY_A);

            $usage_items_for_js = [];
            if (!empty($usages)) {
                foreach ($usages as $usage) {
                    $post_id = (int) $usage['object_id'];
                    $post_object = get_post($post_id);

                    if ($post_object instanceof \WP_Post) {
                        $post_type_obj = get_post_type_object($post_object->post_type);
                        $type_label = $post_type_obj ? $post_type_obj->labels->singular_name : $post_object->post_type;

                        // Get edit URL - allow null for graceful degradation
                        $edit_url = get_edit_post_link($post_id, '');
                        if (!$edit_url) {
                            // Log this as a potential data quality issue
                            Logger::warning(sprintf(
                                'ACF_Images_Verifier: Cannot generate edit URL for post ID %d (type: %s). This may indicate an orphaned post or unsupported post type.',
                                $post_id,
                                $post_object->post_type
                            ));
                            // Set to null for graceful handling in JavaScript
                            $edit_url = null;
                        }

                        $usage_items_for_js[] = [
                            'id' => $post_id,
                            'title' => $post_object->post_title ?: sprintf(__('Post #%d', 'remove-unused-media-pro'), $post_id),
                            'permalink' => get_permalink($post_id),
                            'edit_url' => $edit_url, // May be null - JavaScript will handle gracefully
                            'type' => $type_label, // User-friendly type label
                            'type_slug' => $post_object->post_type, // Raw post type slug for banner
                            'context_info' => sprintf(__('ACF Field: %s', 'remove-unused-media-pro'), $usage['sub_context']), // Show the ACF field name
                        ];
                    }
                }
            }

            // Prepare the $sample_usage_details argument for $this->format_sample()
            // This structure aligns with what Abstract_Verifier::format_sample expects
            // and how the JS `createSampleElement` will consume `usageItems`.
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Used in ACF Fields', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Used in %d ACF field.', 'Used in %d ACF fields.', count($usage_items_for_js), 'remove-unused-media-pro'), count($usage_items_for_js)),
                'usageItems' => $usage_items_for_js // This is the array our JS will iterate over
            ];

            $results['samples'][] = $this->format_sample((int)$sample->attachment_id, $attachment, $sample_usage_details_for_formatter);
        }

        $results['query_info'] = $this->wpdb->last_query;
        return $results;
    }
}
