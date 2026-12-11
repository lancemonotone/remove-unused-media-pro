<?php

/**
 * Verification strategy for media in taxonomy terms.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Util; // For settings

// Ensure the base class is available
require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php';

/**
 * Verifies attachments used in taxonomy terms using an index table.
 */
class In_Taxonomies_Verifier extends Abstract_Verifier {

    private $exclusion_patterns = null; // Cache for exclusion patterns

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
            UNIQUE KEY unique_usage (attachment_id, object_id, object_type(191), context(191), sub_context(191)),
            KEY idx_attachment_id (attachment_id),
            KEY idx_object_id (object_id),
            KEY idx_object_type_context (object_type(191), context(191))
        ) {$this->wpdb->get_charset_collate()};",
            'description' => 'Taxonomies Verifier Index'
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function get_data_sources_config(): array {
        return [
            'term_meta_values' => [
                'total_count_callback' => [$this, 'get_total_term_meta_count'],
            ],
        ];
    }

    /**
     * Gets the total count of term meta entries with numeric values.
     */
    protected function get_total_term_meta_count(string $data_source_name, array $args = []): int {
        $query = "SELECT COUNT(*) FROM {$this->wpdb->termmeta} WHERE meta_value REGEXP '^[0-9]+$'";
        $total_count = (int) $this->wpdb->get_var($query);
        Logger::debug(sprintf('%s: Total term meta entries with numeric values for %s: %d', $this->get_verifier_name(), $data_source_name, $total_count));
        return $total_count;
    }

    /**
     * {@inheritdoc}
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        $offset = $args['offset'] ?? 0;
        $limit = $args['limit'] ?? $this->batch_size;

        $query = $this->wpdb->prepare("
            SELECT term_id, meta_key, meta_value 
            FROM {$this->wpdb->termmeta}
            WHERE meta_value REGEXP '^[0-9]+$'
            ORDER BY meta_id ASC -- Use primary key for stable pagination
            LIMIT %d OFFSET %d
        ", $limit, $offset);

        $batch_data = $this->wpdb->get_results($query, ARRAY_A);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error fetching term meta batch for %s: %s', $this->get_verifier_name(), $data_source_name, $this->wpdb->last_error));
            return null;
        }
        Logger::debug(sprintf('%s: Fetched %d term meta entries for %s (offset: %d, limit: %d)', $this->get_verifier_name(), count($batch_data), $data_source_name, $offset, $limit));
        return $batch_data ?: [];
    }

    /**
     * Loads and caches exclusion patterns from settings.
     */
    private function get_exclusion_patterns(): array {
        if (null === $this->exclusion_patterns) {
            $this->exclusion_patterns = [];
            $settings = Util::get_settings();
            if (!empty($settings['meta_exclusion_patterns'])) {
                $patterns_string = $settings['meta_exclusion_patterns'];
                // Normalize line endings and then split by comma or newline
                $patterns_array = preg_split('/[\s,]+/u', trim($patterns_string));
                foreach ($patterns_array as $pattern) {
                    $trimmed_pattern = trim($pattern);
                    if (!empty($trimmed_pattern)) {
                        $this->exclusion_patterns[] = $trimmed_pattern;
                    }
                }
            }
            Logger::debug(sprintf('%s: Loaded %d meta exclusion patterns.', $this->get_verifier_name(), count($this->exclusion_patterns)));
        }
        return $this->exclusion_patterns;
    }

    /**
     * {@inheritdoc}
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if (!is_array($item) || !isset($item['term_id']) || !isset($item['meta_key']) || !isset($item['meta_value'])) {
            Logger::warning(sprintf('%s: Invalid item structure for term meta processing.', $this->get_verifier_name()), ['item' => $item]);
            return null;
        }

        $term_id = (int) $item['term_id'];
        $meta_key = $item['meta_key'];
        $potential_id = (int) $item['meta_value'];

        // Check exclusion patterns
        $exclusion_patterns = $this->get_exclusion_patterns();
        foreach ($exclusion_patterns as $pattern) {
            if (stripos($meta_key, $pattern) !== false) {
                Logger::debug(sprintf('%s: Skipped term meta for term ID %d, meta key \'%s\' due to exclusion pattern: %s', $this->get_verifier_name(), $term_id, $meta_key, $pattern));
                return null; // Skip this meta field
            }
        }

        if ($potential_id <= 0 || get_post_type($potential_id) !== 'attachment') {
            // Not a valid attachment ID, or not an attachment post type
            // Logger::debug(sprintf('%s: Skipped term meta for term ID %d, meta key \'%s\' - value %s is not a valid attachment ID.', $this->get_verifier_name(), $term_id, $meta_key, $item['meta_value']));
            return null;
        }

        $term = get_term($term_id);
        if (!$term || is_wp_error($term)) {
            Logger::warning(sprintf('%s: Could not retrieve term object for term ID %d.', $this->get_verifier_name(), $term_id));
            $taxonomy_slug = 'unknown_taxonomy';
        } else {
            $taxonomy_slug = $term->taxonomy;
        }

        $index_row_data = [
            'attachment_id' => $potential_id,
            'object_id'     => $term_id,
            'object_type'   => 'term',
            'context'       => $taxonomy_slug,
            'sub_context'   => $meta_key,
        ];
        Logger::debug(sprintf('%s: Extracted index row for term ID %d (tax: %s), meta key \'%s\', attachment ID %d.', $this->get_verifier_name(), $term_id, $taxonomy_slug, $meta_key, $potential_id));
        return [$index_row_data];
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
     * Checks if a specific attachment ID is used in taxonomy meta using the index table.
     *
     * @param int $attachment_id The ID of the attachment to check.
     * @return bool True if the attachment is used, false otherwise.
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
     * Get verification samples for media used in taxonomy meta using the index table.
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
            $results['query_info'] = 'No items found in the taxonomies index.';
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
            $results['confidence'] = 100; // We're confident there are no more items
            return $results;
        }

        $index_populated = $this->is_index_populated();
        $results['confidence'] = $index_populated ? 85 : 40; // Confidence based on index state

        $sql = $this->wpdb->prepare(
            "SELECT 
                att.ID as attachment_id,
                att.post_title as attachment_title,
                att.post_name as attachment_slug,
                att.post_mime_type as attachment_mime_type,
                att_meta.meta_value as attachment_file,
                idx.object_id,
                idx.object_type,
                idx.context,
                t.name as taxonomy_term_name,
                t.slug as taxonomy_term_slug,
                tt.taxonomy as taxonomy_name,
                'taxonomy_meta' as relationship_type
             FROM {$this->index_table_name} idx
             JOIN {$this->wpdb->posts} att ON idx.attachment_id = att.ID
             JOIN {$this->wpdb->terms} t ON idx.object_id = t.term_id
             JOIN {$this->wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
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
                 WHERE attachment_id = %d LIMIT 10", // Terms can have multiple meta fields
                $sample->attachment_id
            );
            $usages = $this->wpdb->get_results($usage_details_sql, ARRAY_A);

            // Use the comprehensive query from the main sample selection for technical details
            $usage_items_for_js = [];
            if (!empty($usages)) {
                foreach ($usages as $usage) {
                    $term_id = (int) $usage['object_id'];
                    $taxonomy_slug = $usage['context'];
                    $meta_key = $usage['sub_context'];

                    $term = get_term($term_id, $taxonomy_slug);

                    if ($term && !is_wp_error($term)) {
                        // Get taxonomy object for friendly label
                        $taxonomy_obj = get_taxonomy($taxonomy_slug);
                        $taxonomy_label = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $taxonomy_slug;

                        // Get term edit URL - allow null for graceful degradation
                        $edit_url = get_edit_term_link($term_id, $taxonomy_slug);
                        if (!$edit_url) {
                            // Log this as a potential data quality issue
                            Logger::warning(sprintf(
                                'In_Taxonomies_Verifier: Cannot generate edit URL for term ID %d (taxonomy: %s). This may indicate an orphaned term or unsupported taxonomy.',
                                $term_id,
                                $taxonomy_slug
                            ));
                            // Set to null for graceful handling in JavaScript
                            $edit_url = null;
                        }

                        // Get term archive URL (if taxonomy supports it)
                        $term_permalink = null;
                        if ($taxonomy_obj && $taxonomy_obj->public) {
                            $term_permalink = get_term_link($term);
                            if (is_wp_error($term_permalink)) {
                                $term_permalink = null;
                            }
                        }

                        $usage_items_for_js[] = [
                            'id' => $term_id,
                            'title' => $term->name ?: sprintf(__('Term #%d', 'remove-unused-media-pro'), $term_id),
                            'permalink' => $term_permalink, // May be null for non-public taxonomies
                            'edit_url' => $edit_url, // May be null - JavaScript will handle gracefully
                            'type' => $taxonomy_label, // User-friendly taxonomy label
                            'type_slug' => $taxonomy_slug, // Raw taxonomy slug for banner styling
                            'context_info' => sprintf(__('Meta field: %s', 'remove-unused-media-pro'), $meta_key), // Show the meta key
                        ];
                    } else {
                        // Handle cases where term might not exist anymore
                        Logger::warning(sprintf(
                            'In_Taxonomies_Verifier: Term ID %d (taxonomy: %s) not found or is WP_Error.',
                            $term_id,
                            $taxonomy_slug
                        ));

                        // Still create an entry for orphaned terms
                        $usage_items_for_js[] = [
                            'id' => $term_id,
                            'title' => sprintf(__('Term #%d (Not Found)', 'remove-unused-media-pro'), $term_id),
                            'permalink' => null,
                            'edit_url' => null,
                            'type' => sprintf(__('Unknown %s', 'remove-unused-media-pro'), $taxonomy_slug),
                            'type_slug' => $taxonomy_slug,
                            'context_info' => sprintf(__('Meta field: %s (Orphaned)', 'remove-unused-media-pro'), $meta_key),
                        ];
                    }
                }
            }

            // Prepare the $sample_usage_details argument for $this->format_sample()
            // This structure aligns with what Abstract_Verifier::format_sample expects
            // and how the JS `createSampleElement` will consume `usageItems`.
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Used in Taxonomies', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Used in %d taxonomy term.', 'Used in %d taxonomy terms.', count($usage_items_for_js), 'remove-unused-media-pro'), count($usage_items_for_js)),
                'usageItems' => $usage_items_for_js // This is the array our JS will iterate over
            ];

            $results['samples'][] = $this->format_sample((int)$sample->attachment_id, $attachment, $sample_usage_details_for_formatter);
        }

        $results['query_info'] = $comprehensive_query;
        Logger::debug(sprintf('%s: Get samples query: %s', $this->get_verifier_name(), $comprehensive_query));
        return $results;
    }
}
