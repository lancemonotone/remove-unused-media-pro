<?php

/**
 * Verification strategy for featured images.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Logger;

// Ensure the base class is available
require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php';

/**
 * Verifies attachments used as featured images using an index table.
 */
class Featured_Images_Verifier extends Abstract_Verifier {

    /**
     * Initialize the verifier with database access and stats.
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
            'description' => 'Featured Images Verifier Index'
        ];
    }

    /**
     * Retrieves raw data for featured image usage.
     *
     * Queries the postmeta table to find all posts with a featured image (_thumbnail_id).
     *
     * @return array|null An array of objects containing attachment_id, object_id, and sub_context,
     *                    or null if an error occurs, or an empty array if no data is found.
     */
    protected function get_data_source(): ?array {
        $sql = "SELECT pm.meta_value as attachment_id, p.ID as object_id, p.post_type as sub_context
                FROM {$this->wpdb->postmeta} pm
                JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
                WHERE pm.meta_key = '_thumbnail_id'
                AND pm.meta_value REGEXP '^[0-9]+$' -- Ensure meta_value is numeric
                AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')"; // Consider relevant post statuses

        $results = $this->wpdb->get_results($sql);

        if ($this->wpdb->last_error) {
            return null; // Critical error
        }

        if (empty($results)) {
            return []; // No data found
        }

        return $results;
    }

    /**
     * Checks if a specific attachment ID is used as a featured image using the index table.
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
     * Defines the data sources this verifier handles.
     *
     * @return array Configuration of data sources.
     */
    protected function get_data_sources_config(): array {
        return [
            'featured_images' => [
                'total_count_callback' => [$this, 'get_total_post_count'],
                'object_type' => 'post',
                'context' => 'featured_image'
                // fetch_callback is implicitly fetch_data_batch by Abstract_Verifier
            ],
        ];
    }

    /**
     * Fetches a batch of raw data for the specified data source.
     *
     * @param string $data_source_name The name of the data source (e.g., 'featured_images').
     * @param array  $args Configuration arguments for this data source, which should include 'offset' and 'limit'.
     * @return array|null An array of raw data items, or null/empty if no more data or error.
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        if ($data_source_name !== 'featured_images') {
            return [];
        }

        $limit = $args['limit'] ?? $this->batch_size;
        $offset = $args['offset'] ?? 0;

        $sql = $this->wpdb->prepare(
            "SELECT pm.meta_value as attachment_id, p.ID as object_id, p.post_type as sub_context
             FROM {$this->wpdb->postmeta} pm
             JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
             WHERE pm.meta_key = '_thumbnail_id'
             AND pm.meta_value REGEXP '^[0-9]+$'
             AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
             ORDER BY p.ID ASC 
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        );

        $results = $this->wpdb->get_results($sql);

        if ($this->wpdb->last_error) {
            Logger::error("Featured_Images_Verifier: Database error in fetch_data_batch - " . $this->wpdb->last_error);
            return null;
        }

        return $results;
    }

    /**
     * Extracts structured data for a single item to be inserted into the index.
     *
     * @param object $item A single raw data item (DB row object) from fetch_data_batch.
     * @param string $data_source_name The name of the data source.
     * @param array  $fetch_args The arguments that were passed to fetch_data_batch.
     * @return array|null A structured associative array for the index, or null to skip.
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if (!isset($item->attachment_id) || !is_numeric($item->attachment_id) || $item->attachment_id <= 0) {
            return null;
        }

        // Get context and object_type from the data source config stored during get_data_sources_config()
        $source_config = $this->data_sources_config[$data_source_name] ?? [];

        $index_row_data = [
            'attachment_id' => (int) $item->attachment_id,
            'object_id'     => (int) $item->object_id,
            'object_type'   => $source_config['object_type'] ?? 'post',
            'context'       => $source_config['context'] ?? 'featured_image',
            'sub_context'   => $item->sub_context, // e.g., the post_type of the post having the featured image
        ];

        return [$index_row_data]; // Wrap the single row in an array
    }

    /**
     * Inserts a batch of structured items into the index table.
     *
     * @param array $items_to_insert An array of structured data items (output from extract_data_for_index).
     * @param string $data_source_name The name of the data source being processed.
     * @return int The number of rows successfully inserted.
     */
    protected function insert_batch_into_index(array $items_to_insert, string $data_source_name): int {
        if (empty($items_to_insert)) {
            return 0;
        }

        $columns = ['attachment_id', 'object_id', 'object_type', 'context', 'sub_context'];
        $formats = ['%d', '%d', '%s', '%s', '%s'];

        return $this->batch_insert($items_to_insert, $columns, $formats);
    }

    /**
     * Get verification samples for featured images using the index table.
     *
     * @param int $offset The offset for pagination.
     * @param int $limit Maximum number of samples to return.
     * @return array Verification samples and metadata in the standardized format.
     */
    public function get_samples(int $offset, int $limit): array {
        $samples = array();
        $query_info = '';
        $confidence = 98; // Confidence is higher now we use a dedicated index
        $has_more = false;

        // Get total distinct count from index
        $total_count_sql = "SELECT COUNT(DISTINCT attachment_id) FROM {$this->index_table_name}";
        $total_count = (int) $this->wpdb->get_var($total_count_sql);

        if ($total_count == 0) {
            return array(
                'samples' => array(),
                'query_info' => __('Index table is empty. No featured images found.', 'remove-unused-media-pro'),
                'confidence' => 100,
                'has_more' => false,
                'total_count' => 0,
            );
        }

        // Check if offset is beyond total count
        if ($offset >= $total_count) {
            return array(
                'samples' => array(),
                'query_info' => sprintf(
                    __('Requested offset (%d) is beyond the total count (%d). All %d items have been displayed.', 'remove-unused-media-pro'),
                    $offset,
                    $total_count,
                    $total_count
                ),
                'confidence' => 100,
                'has_more' => false,
                'total_count' => $total_count,
            );
        }

        // Query to get all featured image relationships directly (like Embedded Content verifier)
        $sql = $this->wpdb->prepare(
            "SELECT 
                att.ID as attachment_id,
                att.post_title as attachment_title,
                att.post_name as attachment_slug,
                att.post_mime_type as attachment_mime_type,
                att_meta.meta_value as attachment_file,
                idx.attachment_id,
                idx.object_id,
                idx.object_type,
                idx.context,
                idx.sub_context,
                p.post_title as parent_title,
                p.post_type as parent_type,
                p.post_status as parent_status,
                p.post_date as parent_date,
                'featured_image' as relationship_type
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
            return array(
                'samples' => array(),
                'query_info' => 'Error retrieving samples: ' . $this->wpdb->last_error,
                'confidence' => 0,
                'has_more' => false,
                'total_count' => $total_count
            );
        }

        // Check for empty results with a specific message
        if (empty($raw_samples)) {
            return array(
                'samples' => array(),
                'query_info' => sprintf(
                    __('No samples found at offset %d. Total available items: %d.', 'remove-unused-media-pro'),
                    $offset,
                    $total_count
                ),
                'confidence' => 100,
                'has_more' => false,
                'total_count' => $total_count
            );
        }

        // Determine if there are more results for pagination
        $has_more = (count($raw_samples) === $limit) && (($offset + $limit) < $total_count);

        // Group samples by attachment_id to create the expected structure
        $samples_by_attachment = [];
        foreach ($raw_samples as $sample) {
            $attachment_id = (int)$sample->attachment_id;

            if (!isset($samples_by_attachment[$attachment_id])) {
                $attachment = get_post($attachment_id);
                if (!$attachment instanceof \WP_Post) {
                    continue;
                }

                $samples_by_attachment[$attachment_id] = [
                    'attachment' => $attachment,
                    'usage_items' => []
                ];
            }

            // Add this usage to the attachment's usage items
            $post_id = (int) $sample->object_id;
            $post_object = get_post($post_id);
            if ($post_object instanceof \WP_Post) {
                $post_type_obj = get_post_type_object($post_object->post_type);
                $type_label = $post_type_obj ? $post_type_obj->labels->singular_name : $post_object->post_type;

                // Get edit URL - allow null for graceful degradation
                $edit_url = get_edit_post_link($post_id, '');
                if (!$edit_url) {
                    Logger::warning(sprintf(
                        'Featured_Images_Verifier: Cannot generate edit URL for post ID %d (type: %s). This may indicate an orphaned post or unsupported post type.',
                        $post_id,
                        $post_object->post_type
                    ));
                    $edit_url = null;
                }

                $samples_by_attachment[$attachment_id]['usage_items'][] = [
                    'id' => $post_id,
                    'title' => $post_object->post_title ?: sprintf(__('Post #%d', 'remove-unused-media-pro'), $post_id),
                    'permalink' => get_permalink($post_id),
                    'edit_url' => $edit_url,
                    'type' => $type_label,
                    'type_slug' => $post_object->post_type,
                    'status' => $sample->parent_status,
                    'context_info' => sprintf(__('Featured image for %s', 'remove-unused-media-pro'), $type_label),
                ];
            }
        }

        // Convert grouped data to samples format
        $samples = [];
        foreach ($samples_by_attachment as $attachment_id => $attachment_data) {
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Featured Image In', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Used as featured image in %d location.', 'Used as featured image in %d locations.', count($attachment_data['usage_items']), 'remove-unused-media-pro'), count($attachment_data['usage_items'])),
                'usageItems' => $attachment_data['usage_items']
            ];

            $samples[] = $this->format_sample(
                $attachment_id,
                $attachment_data['attachment'],
                $sample_usage_details_for_formatter
            );
        }

        // Return the structured data
        return array(
            'samples' => $samples,
            'query_info' => $comprehensive_query,
            'confidence' => $confidence,
            'has_more' => $has_more,
            'total_count' => $total_count
        );
    }
}
