<?php

/**
 * Verification strategy for media in custom fields.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Logger;

// Ensure the base class is available
require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php';

/**
 * Verifies attachments potentially used within post custom fields (post meta) using an index table.
 */
class In_Custom_Fields_Verifier extends Abstract_Verifier {

    /**
     * Known core/internal meta keys to exclude during data retrieval by fetch_data_batch.
     *
     * @var array
     */
    private $fetch_excluded_keys = [
        '_thumbnail_id', // Handled by Featured_Images_Verifier
        '_wp_attached_file',
        '_wp_attachment_metadata', // Contains image dimensions that cause false positives
        '_wp_attachment_backup_sizes', // Contains backup image dimensions
        '_edit_lock',
        '_edit_last',
        '_searchwp_last_index', // SearchWP plugin meta
        'siteground_optimizer_original_filesize', // SiteGround optimizer meta
        '_TribeEventsPRO_RecurrenceQueue', // The Events Calendar data
        '_wp_old_slug',
        '_wp_page_template',
        '_yoast_wpseo_meta-robots-noindex',
        '_yoast_wpseo_meta-robots-nofollow',
        '_yoast_wpseo_meta-robots-adv',
        '_yoast_wpseo_bctitle',
        '_yoast_wpseo_title',
        '_yoast_wpseo_metadesc',
        '_yoast_wpseo_linkdex',
        '_yoast_wpseo_focuskw',
        '_yoast_wpseo_canonical',
        '_yoast_wpseo_opengraph-title',
        '_yoast_wpseo_opengraph-description',
        '_yoast_wpseo_twitter-title',
        '_yoast_wpseo_twitter-description',
        // Note: ACF fields are handled by ACF_Images_Verifier if active. 
        // Add other specific keys if this verifier should always ignore them during fetch.
    ];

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
                UNIQUE KEY unique_usage (attachment_id, object_id, context(191), sub_context(191)),
                KEY idx_attachment_id (attachment_id),
                KEY idx_object_id (object_id),
                KEY idx_context (context(191))
            ) {$this->wpdb->get_charset_collate()};",
            'description' => 'Custom Fields Verifier Index'
        ];
    }

    /**
     * Defines the data sources this verifier handles.
     *
     * @return array Configuration of data sources.
     */
    protected function get_data_sources_config(): array {
        return [
            'post_custom_fields' => [
                'fetch_callback'       => [$this, 'fetch_data_batch'],
                'total_count_callback' => [$this, 'get_total_count'],
                'label'               => __('Post Custom Fields', 'remove-unused-media-pro'),
                'object_type'         => 'post',
                'context'             => 'custom_field'
            ],
        ];
    }

    /**
     * Fetches a batch of postmeta rows that potentially contain attachment IDs.
     *
     * @param string $data_source_name The name of the data source.
     * @param array  $args Arguments including 'offset' and 'limit'.
     * @return array|null An array of postmeta row objects, or null on error / empty if no more data.
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        if ($data_source_name !== 'post_custom_fields') {
            return [];
        }

        $limit = $args['limit'] ?? $this->batch_size;
        $offset = $args['offset'] ?? 0;

        // Whitelist approach: only process meta_keys likely to contain attachment IDs
        $sql = $this->wpdb->prepare(
            "SELECT post_id, meta_key, meta_value
             FROM {$this->wpdb->postmeta}
             WHERE (
                 -- Direct numeric values
                 (meta_value REGEXP '^[0-9]+$')
                 -- Serialized arrays containing attachment references 
                 OR (meta_value LIKE 'a:%' AND meta_value REGEXP 'i:[0-9]+;')
                 -- JSON arrays with ID fields (likely attachment references)
                 OR (meta_value LIKE '{%' AND meta_value LIKE '%\\\"id\\\":%' AND meta_value REGEXP '\\\"id\\\":[0-9]+')
                 -- ACF relationship field format
                 OR (meta_value LIKE 'field_%' AND meta_value REGEXP '[0-9]+')
             )
             AND (
                 meta_key LIKE '%image%' 
                 OR meta_key LIKE '%photo%' 
                 OR meta_key LIKE '%gallery%'
                 OR meta_key LIKE '%attachment%'
                 OR meta_key LIKE '%file%'
                 OR meta_key LIKE '%media%'
                 OR meta_key LIKE '%upload%'
                 OR meta_key LIKE '%picture%'
                 OR meta_key LIKE '%banner%'
                 OR meta_key LIKE '%logo%'
                 OR meta_key LIKE '%icon%'
                 OR meta_key LIKE '%bg%'
                 OR meta_key LIKE '%background%'
                 OR meta_key LIKE '%featured%'
                 OR meta_key LIKE '%hero%'
                 OR meta_key LIKE '%slider%'
                 OR meta_key LIKE '%thumb%'
                 OR meta_key LIKE '%cover%'
             )
             AND meta_key NOT IN ('_thumbnail_id', 'siteground_optimizer_original_filesize')
             ORDER BY meta_id ASC
             LIMIT %d OFFSET %d",
            $limit,
            $offset
        );

        $results = $this->wpdb->get_results($sql);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error in fetch_data_batch - %s', $this->get_verifier_name(), $this->wpdb->last_error));
            return null;
        }

        return $results;
    }

    /**
     * Gets the total count of postmeta rows that match the criteria of fetch_data_batch.
     *
     * @param string $data_source_name The name of the data source.
     * @param array  $args Optional arguments (not used by this implementation).
     * @return int Total count of items.
     */
    protected function get_total_count(string $data_source_name, array $args = []): int {
        if ($data_source_name !== 'post_custom_fields') {
            return 0;
        }

        $sql = $this->wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$this->wpdb->postmeta}
             WHERE (
                 -- Direct numeric values
                 (meta_value REGEXP '^[0-9]+$')
                 -- Serialized arrays containing attachment references
                 OR (meta_value LIKE 'a:%' AND meta_value REGEXP 'i:[0-9]+;')
                 -- JSON arrays with ID fields (likely attachment references)
                 OR (meta_value LIKE '{%' AND meta_value LIKE '%\\\"id\\\":%' AND meta_value REGEXP '\\\"id\\\":[0-9]+')
                 -- ACF relationship field format
                 OR (meta_value LIKE 'field_%' AND meta_value REGEXP '[0-9]+')
             )
             AND (
                 meta_key LIKE '%image%' 
                 OR meta_key LIKE '%photo%' 
                 OR meta_key LIKE '%gallery%'
                 OR meta_key LIKE '%attachment%'
                 OR meta_key LIKE '%file%'
                 OR meta_key LIKE '%media%'
                 OR meta_key LIKE '%upload%'
                 OR meta_key LIKE '%picture%'
                 OR meta_key LIKE '%banner%'
                 OR meta_key LIKE '%logo%'
                 OR meta_key LIKE '%icon%'
                 OR meta_key LIKE '%bg%'
                 OR meta_key LIKE '%background%'
                 OR meta_key LIKE '%featured%'
                 OR meta_key LIKE '%hero%'
                 OR meta_key LIKE '%slider%'
                 OR meta_key LIKE '%thumb%'
                 OR meta_key LIKE '%cover%'
             )
             AND meta_key NOT IN ('_thumbnail_id', 'siteground_optimizer_original_filesize')",
            ''
        );

        return (int) $this->wpdb->get_var($sql);
    }

    /**
     * Extracts structured data for a single postmeta item to be inserted into the index.
     *
     * @param object $item A single raw postmeta item (DB row object) from fetch_data_batch.
     * @param string $data_source_name The name of the data source.
     * @param array  $fetch_args The arguments that were passed to fetch_data_batch.
     * @return array|null An array containing structured associative arrays for the index, or null to skip.
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if (!isset($item->meta_value) || !isset($item->meta_key) || !isset($item->post_id)) {
            return null;
        }

        // Check against dynamic exclusion patterns from settings
        $settings = Util::get_settings();
        if (!empty($settings['meta_exclusion_patterns'])) {
            $patterns = explode(',', $settings['meta_exclusion_patterns']);
            foreach ($patterns as $pattern) {
                $pattern = trim($pattern);
                if (!empty($pattern) && stripos($item->meta_key, $pattern) !== false) {
                    return null;
                }
            }
        }

        $attachment_ids = [];

        // Handle different value formats
        if (is_numeric($item->meta_value)) {
            // Direct ID
            $attachment_ids[] = (int)$item->meta_value;
        } elseif (is_serialized($item->meta_value)) {
            // Serialized array
            $unserialized = @unserialize($item->meta_value);
            if ($unserialized) {
                $attachment_ids = $this->extract_ids_from_array($unserialized);
            }
        } elseif ($this->is_json($item->meta_value)) {
            // JSON data
            $decoded = json_decode($item->meta_value, true);
            if ($decoded) {
                $attachment_ids = $this->extract_ids_from_array($decoded);
            }
        }

        // Verify each ID is actually an attachment
        $verified_ids = [];
        foreach ($attachment_ids as $id) {
            if ($this->is_valid_attachment($id)) {
                $verified_ids[] = $id;
            }
        }

        if (empty($verified_ids)) {
            return null;
        }

        // Create index entries for each verified attachment ID
        $index_entries = [];
        foreach ($verified_ids as $attachment_id) {
            $index_entries[] = [
                'attachment_id' => $attachment_id,
                'object_id'     => (int)$item->post_id,
                'object_type'   => 'post',
                'context'       => 'custom_field',
                'sub_context'   => $item->meta_key
            ];
        }

        return $index_entries;
    }

    /**
     * Helper function to check if a string is valid JSON
     *
     * @param string $string The string to check
     * @return bool Whether the string is valid JSON
     */
    private function is_json($string): bool {
        if (!is_string($string)) {
            return false;
        }
        json_decode($string);
        return (json_last_error() === JSON_ERROR_NONE);
    }

    /**
     * Helper function to recursively extract attachment IDs from an array
     *
     * @param array $array The array to process
     * @return array Array of extracted IDs
     */
    private function extract_ids_from_array($array): array {
        $ids = [];

        if (!is_array($array)) {
            return $ids;
        }

        foreach ($array as $key => $value) {
            if (is_numeric($value)) {
                $ids[] = (int)$value;
            } elseif (is_array($value)) {
                $ids = array_merge($ids, $this->extract_ids_from_array($value));
            } elseif (is_object($value) && isset($value->ID)) {
                $ids[] = (int)$value->ID;
            }
        }

        return array_unique($ids);
    }

    /**
     * Helper function to verify if an ID belongs to an attachment
     *
     * @param int $id The ID to check
     * @return bool Whether the ID is a valid attachment
     */
    private function is_valid_attachment(int $id): bool {
        $post_type = get_post_type($id);
        return $post_type === 'attachment';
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
     * Checks if a specific attachment ID is used in post meta using the index table.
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
        return (int)$count > 0;
    }

    /**
     * Get verification samples for media used in custom fields using the index table.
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
            $results['query_info'] = 'No items found in the custom fields index.';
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
        $results['confidence'] = $index_populated ? 85 : 40; // Lower confidence due to complex field parsing

        $sql = $this->wpdb->prepare(
            "SELECT DISTINCT idx.attachment_id, p.post_title, p.post_mime_type 
             FROM {$this->index_table_name} idx
             JOIN {$this->wpdb->posts} p ON idx.attachment_id = p.ID
             WHERE p.post_type = 'attachment'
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

            // Fetch specific usage details for this attachment_id
            $usage_details_sql = $this->wpdb->prepare(
                "SELECT 
                    att.ID as attachment_id,
                    att.post_title as attachment_title,
                    att.post_name as attachment_slug,
                    att.post_mime_type as attachment_mime_type,
                    att_meta.meta_value as attachment_file,
                    idx.object_id,
                    idx.object_type,
                    idx.context,
                    idx.sub_context as meta_key,
                    p.post_title as parent_title,
                    p.post_type as parent_type,
                    p.post_status as parent_status,
                    p.post_date as parent_date,
                    'custom_field' as relationship_type
                 FROM {$this->index_table_name} idx
                 JOIN {$this->wpdb->posts} att ON idx.attachment_id = att.ID
                 JOIN {$this->wpdb->posts} p ON idx.object_id = p.ID
                 LEFT JOIN {$this->wpdb->postmeta} att_meta ON att.ID = att_meta.post_id AND att_meta.meta_key = '_wp_attached_file'
                 WHERE idx.attachment_id = %d 
                 ORDER BY p.post_title ASC
                 LIMIT 10", // Custom fields can have multiple instances
                $sample->attachment_id
            );
            $usages = $this->wpdb->get_results($usage_details_sql, ARRAY_A);

            // Capture the comprehensive query on first iteration for technical details display
            if (!isset($comprehensive_query_captured)) {
                $comprehensive_query = $this->wpdb->last_query;
                $comprehensive_query_captured = true;
            }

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
                                'In_Custom_Fields_Verifier: Cannot generate edit URL for post ID %d (type: %s). This may indicate an orphaned post or unsupported post type.',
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
                            'context_info' => sprintf(__('Meta field: %s', 'remove-unused-media-pro'), $usage['meta_key']), // Show the meta key
                        ];
                    }
                }
            }

            // Prepare the $sample_usage_details argument for $this->format_sample()
            // This structure aligns with what Abstract_Verifier::format_sample expects
            // and how the JS `createSampleElement` will consume `usageItems`.
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Used in Custom Fields', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Used in %d custom field.', 'Used in %d custom fields.', count($usage_items_for_js), 'remove-unused-media-pro'), count($usage_items_for_js)),
                'usageItems' => $usage_items_for_js // This is the array our JS will iterate over
            ];

            $results['samples'][] = $this->format_sample((int)$sample->attachment_id, $attachment, $sample_usage_details_for_formatter);
        }

        $results['query_info'] = $comprehensive_query;
        return $results;
    }
}
