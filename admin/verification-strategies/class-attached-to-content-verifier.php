<?php

/**
 * Verification strategy for media attached to posts.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Logger; // Use Logger

// Ensure the base class is available
require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php';

/**
 * Verifies attachments used as direct children of posts using an index table.
 */
class Attached_To_Content_Verifier extends Abstract_Verifier {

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
            UNIQUE KEY unique_usage (attachment_id, object_id),
            KEY idx_attachment_id (attachment_id),
            KEY idx_object_id (object_id)
        ) {$this->wpdb->get_charset_collate()};",
            'description' => 'Attached To Content Verifier Index'
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function get_data_sources_config(): array {
        return [
            'attached_media' => [
                'total_count_callback' => [$this, 'get_total_attached_media_count'],
            ],
        ];
    }

    /**
     * Gets the total count of media items attached to posts/pages.
     *
     * @param string $data_source_name The name of the data source.
     * @param array  $args Optional arguments.
     * @return int The total count.
     */
    protected function get_total_attached_media_count(string $data_source_name, array $args = []): int {
        if ($data_source_name !== 'attached_media') {
            return 0;
        }
        $sql = "SELECT COUNT(p_attach.ID)
                FROM {$this->wpdb->posts} p_attach
                JOIN {$this->wpdb->posts} p_parent ON p_attach.post_parent = p_parent.ID
                WHERE p_attach.post_type = 'attachment'
                AND p_attach.post_parent > 0
                AND p_parent.post_type != 'attachment'";
        $total_count = (int) $this->wpdb->get_var($sql);
        Logger::debug(sprintf('%s: Total items for %s: %d', $this->get_verifier_name(), $data_source_name, $total_count));
        return $total_count;
    }

    /**
     * {@inheritdoc}
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        if ($data_source_name !== 'attached_media') {
            Logger::warning(sprintf('%s: Unknown data source %s in fetch_data_batch', $this->get_verifier_name(), $data_source_name));
            return null;
        }

        $offset = $args['offset'] ?? 0;
        $limit = $args['limit'] ?? $this->batch_size;

        $sql = $this->wpdb->prepare(
            "SELECT p_attach.ID as attachment_id, p_attach.post_parent as object_id, p_parent.post_type as object_type
             FROM {$this->wpdb->posts} p_attach
             JOIN {$this->wpdb->posts} p_parent ON p_attach.post_parent = p_parent.ID
             WHERE p_attach.post_type = 'attachment'
             AND p_attach.post_parent > 0
             AND p_parent.post_type != 'attachment'
             ORDER BY p_attach.ID ASC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        );

        $results = $this->wpdb->get_results($sql, ARRAY_A);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error fetching attached media batch for %s: %s', $this->get_verifier_name(), $data_source_name, $this->wpdb->last_error));
            return null;
        }
        Logger::debug(sprintf('%s: Fetched %d items for %s (offset: %d, limit: %d)', $this->get_verifier_name(), count($results), $data_source_name, $offset, $limit));
        return $results ?: [];
    }

    /**
     * {@inheritdoc}
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if ($data_source_name !== 'attached_media') {
            return null;
        }

        if (
            empty($item['attachment_id']) || !is_numeric($item['attachment_id']) || $item['attachment_id'] <= 0 ||
            empty($item['object_id']) || !is_numeric($item['object_id']) || $item['object_id'] <= 0 ||
            empty($item['object_type'])
        ) {
            Logger::warning(sprintf('%s: Invalid item structure for attached media processing in extract_data_for_index.', $this->get_verifier_name()), ['item' => $item]);
            return null;
        }

        $index_row = [
            'attachment_id' => (int) $item['attachment_id'],
            'object_id'     => (int) $item['object_id'],
            'object_type'   => $item['object_type'],
            'context'       => 'attached_parent',
            'sub_context'   => $item['object_type'],
        ];

        return [$index_row]; // Return as an array of rows
    }

    /**
     * {@inheritdoc}
     */
    protected function insert_batch_into_index(array $items_to_insert, string $data_source_name): int {
        if (empty($items_to_insert) || $data_source_name !== 'attached_media') {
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
     * Checks if a specific attachment ID is attached to content using the index table.
     *
     * @param int $attachment_id The ID of the attachment to check.
     * @return bool True if the attachment is used, false otherwise.
     */
    public function is_used(int $attachment_id): bool {
        $count = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->index_table_name} WHERE attachment_id = %d",
                $attachment_id
            )
        );
        $is_used = (int)$count > 0;
        return $is_used;
    }

    /**
     * Get verification samples for attachments linked via post_parent using the index table.
     *
     * @param int $offset The offset for pagination.
     * @param int $limit Maximum number of samples to return.
     * @return array Verification samples and metadata in the standardized format.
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
            $results['query_info'] = 'No items found in the attached-to-content index.';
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
        $results['confidence'] = $index_populated ? 99 : 50; // High confidence for direct parent relationship

        $sql = $this->wpdb->prepare(
            "SELECT 
                att.ID as attachment_id,
                att.post_title as attachment_title,
                att.post_name as attachment_slug,
                att.post_mime_type as attachment_mime_type,
                att_meta.meta_value as attachment_file,
                idx.object_id,
                p.post_title as parent_title,
                p.post_type as parent_type,
                p.post_status as parent_status,
                p.post_date as parent_date,
                'attached_to_post' as relationship_type
             FROM {$this->index_table_name} idx
             JOIN {$this->wpdb->posts} att ON idx.attachment_id = att.ID
             JOIN {$this->wpdb->posts} p ON idx.object_id = p.ID
             LEFT JOIN {$this->wpdb->postmeta} att_meta ON att.ID = att_meta.post_id AND att_meta.meta_key = '_wp_attached_file'
             WHERE att.post_type = 'attachment'
             ORDER BY idx.attachment_id DESC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        );
        $raw_samples = $this->wpdb->get_results($sql);

        // Capture the main query immediately for technical details display
        $comprehensive_query = $this->wpdb->last_query;

        if (null === $raw_samples) {
            $results['query_info'] = 'Error retrieving samples: ' . $this->wpdb->last_error;
            Logger::error(sprintf('%s: Error retrieving samples: %s', $this->get_verifier_name(), $this->wpdb->last_error));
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
                 WHERE attachment_id = %d LIMIT 5", // Typically one parent, but limit for safety
                $sample->attachment_id
            );
            $usages = $this->wpdb->get_results($usage_details_sql, ARRAY_A);

            // Use the comprehensive query from the main sample selection for technical details
            $usage_items_for_js = [];
            if (!empty($usages)) {
                foreach ($usages as $usage) {
                    $post_id = (int) $usage['object_id'];
                    $parent_post = get_post($post_id);

                    if ($parent_post instanceof \WP_Post) {
                        $post_type_obj = get_post_type_object($parent_post->post_type);
                        $type_label = $post_type_obj ? $post_type_obj->labels->singular_name : $parent_post->post_type;

                        // Get edit URL - allow null for graceful degradation
                        $edit_url = get_edit_post_link($post_id, '');
                        if (!$edit_url) {
                            // Log this as a potential data quality issue
                            Logger::warning(sprintf(
                                'Attached_To_Content_Verifier: Cannot generate edit URL for post ID %d (type: %s). This may indicate an orphaned post or unsupported post type.',
                                $post_id,
                                $parent_post->post_type
                            ));
                            // Set to null for graceful handling in JavaScript
                            $edit_url = null;
                        }

                        $usage_items_for_js[] = [
                            'id' => $post_id,
                            'title' => $parent_post->post_title ?: sprintf(__('Post #%d', 'remove-unused-media-pro'), $post_id),
                            'permalink' => get_permalink($post_id),
                            'edit_url' => $edit_url, // May be null - JavaScript will handle gracefully
                            'type' => $type_label, // User-friendly type label
                            'type_slug' => $parent_post->post_type, // Raw post type slug for banner
                            'context_info' => $usage['context'], // Should be 'attached_parent'
                        ];
                    }
                }
            }

            // Prepare the $sample_usage_details argument for $this->format_sample()
            // This structure aligns with what Abstract_Verifier::format_sample expects
            // and how the JS `createSampleElement` will consume `usageItems`.
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Attached To', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Attached to %d parent.', 'Attached to %d parents.', count($usage_items_for_js), 'remove-unused-media-pro'), count($usage_items_for_js)),
                'usageItems' => $usage_items_for_js // This is the array our JS will iterate over
            ];

            $results['samples'][] = $this->format_sample((int)$sample->attachment_id, $attachment, $sample_usage_details_for_formatter);
        }

        $results['query_info'] = $comprehensive_query;
        Logger::debug(sprintf('%s: Get samples query: %s', $this->get_verifier_name(), $comprehensive_query));
        return $results;
    }
}
