<?php

/**
 * Verification strategy for unused media based on the unused media index table.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

// Ensure the base class is available
require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php';

use RemoveUnusedMediaPro\Data;
use RemoveUnusedMediaPro\Logger;

/**
 * Represents the final list of unused media items.
 * Its index table is populated externally after all other verifiers run.
 * Its 'population' step in the template method simply ensures the table is cleared.
 */
class Unused_Verifier extends Abstract_Verifier {

    /**
     * Constructor
     *
     * @param string $slug The verifier's slug.
     * @param \wpdb $wpdb WordPress database object.
     * @param array $media_stats Pre-calculated media usage statistics.
     */
    public function __construct(string $slug, \wpdb $wpdb, array $media_stats) {
        parent::__construct($slug, $wpdb, $media_stats);
        // The index_table_name is now set in Abstract_Verifier based on the slug.
        // Base class handles logging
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
            `attachment_size` BIGINT(20) UNSIGNED DEFAULT 0,
            PRIMARY KEY (`attachment_id`)
        ) {$this->wpdb->get_charset_collate()};",
            'description' => 'Unused Media Index'
        ];
    }

    /**
     * Get samples of potentially unused media from the index table.
     *
     * @param int $offset The offset for pagination.
     * @param int $limit Maximum number of samples to return.
     * @return array Verification samples and metadata.
     */
    public function get_samples(int $offset, int $limit): array {
        $query_info = '';
        $confidence = 0;
        $samples_data = array(); // Renamed to avoid conflict with parent class $samples property if any
        $total_count = 0;
        $has_more = false;

        if (!$this->is_index_populated()) {
            return [
                'samples' => [],
                'query_info' => __('Unused media index table is not populated. Please run a scan first.', 'remove-unused-media-pro'),
                'confidence' => 0,
                'has_more' => false,
                'total_count' => 0
            ];
        }

        try {
            // Get total count first
            // Direct query for COUNT operation on dynamically named table
            // Table names cannot be parameterized in WordPress
            $total_count = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM `{$this->index_table_name}`");

            if ($total_count > 0) {
                // Get attachment IDs from the index table with pagination
                // For "unused", the JS will handle shuffling and batching, so we fetch all for the initial load.
                // The request for "unused" should ideally indicate it wants all items.
                // For now, we respect $limit and $offset but acknowledge JS will fetch all initially.
                $sql = $this->wpdb->prepare(
                    "SELECT 
                        att.ID as attachment_id,
                        att.post_title as attachment_title,
                        att.post_name as attachment_slug,
                        att.post_mime_type as attachment_mime_type,
                        att.post_date as attachment_date,
                        att_meta.meta_value as attachment_file,
                        idx.attachment_size,
                        'unused_media' as status
                     FROM {$this->index_table_name} idx
                     JOIN {$this->wpdb->posts} att ON idx.attachment_id = att.ID
                     LEFT JOIN {$this->wpdb->postmeta} att_meta ON att.ID = att_meta.post_id AND att_meta.meta_key = '_wp_attached_file'
                     WHERE att.post_type = 'attachment'
                     ORDER BY idx.attachment_id ASC 
                     LIMIT %d OFFSET %d",
                    $limit,
                    $offset
                );

                $attachment_ids = $this->wpdb->get_results($sql);

                // Capture the main query immediately for technical details display
                $comprehensive_query = $this->wpdb->last_query;

                if ($this->wpdb->last_error) {
                    throw new \Exception('Database error: ' . $this->wpdb->last_error);
                }

                if (!empty($attachment_ids)) {
                    foreach ($attachment_ids as $attachment_row) {
                        $attachment_id = (int)$attachment_row->attachment_id;
                        $attachment_post_obj = get_post($attachment_id);

                        if ($attachment_post_obj instanceof \WP_Post) {
                            // For Unused_Verifier, usageItems will be empty, but we set banner_text
                            $usage_details_for_sample = [
                                'usage_context' => __('Likely Unused', 'remove-unused-media-pro'),
                                'description'   => __('This item was not found to be used by any active verifier.', 'remove-unused-media-pro'),
                                'usageItems'    => [],
                                'banner_text'   => 'UNUSED' // Specific banner text for unused items
                            ];

                            $samples_data[] = $this->format_sample(
                                $attachment_id,
                                $attachment_post_obj,
                                $usage_details_for_sample
                            );
                        }
                    }
                    $confidence = 90; // High confidence as it comes from the dedicated table
                    $has_more = ($offset + count($samples_data)) < $total_count;
                } else {
                    $query_info = __('Unused media index table is empty.', 'remove-unused-media-pro');
                    $confidence = 100; // Confident that it's empty
                }
            } else {
                $query_info = __('Unused media index table is empty.', 'remove-unused-media-pro');
                $confidence = 100; // Confident that it's empty
            }
        } catch (\Exception $e) {
            $query_info = __('Error fetching samples: ', 'remove-unused-media-pro') . $e->getMessage();
            Logger::error("Unused_Verifier Error: {$e->getMessage()}"); // Log the error
            $confidence = 0;
            $total_count = 0;
            $samples_data = [];
            $has_more = false;
        }

        return array(
            'samples' => $samples_data,
            'query_info' => isset($attachment_ids) && !empty($attachment_ids) ? $comprehensive_query : $query_info,
            'confidence' => $confidence,
            'has_more' => $has_more,
            'total_count' => $total_count
        );
    }

    /**
     * Retrieves the data source for unused media - which is always empty.
     *
     * This table is populated externally based on the results of other verifiers.
     *
     * @return array Always returns an empty array.
     */
    protected function get_data_sources_config(): array {
        return [];
    }

    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        return null;
    }

    /**
     * Extracts structured data for an item. Not used by Unused_Verifier.
     *
     * @param mixed $item The raw item (not used).
     * @param string $data_source_name The data source name (not used).
     * @param array $fetch_args Fetch arguments (not used).
     * @return array|null Always null for Unused_Verifier.
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        return null;
    }

    /**
     * Inserts a batch of items. Not used by Unused_Verifier as its index is populated externally.
     *
     * @param array $items_to_insert The items to insert (not used).
     * @param string $data_source_name The data source name (not used).
     * @return int Always 0 for Unused_Verifier.
     */
    protected function insert_batch_into_index(array $items_to_insert, string $data_source_name): int {
        return 0;
    }

    /**
     * Checks if a specific attachment ID is present in the unused media index table.
     *
     * @param int $attachment_id The ID of the attachment to check.
     * @return bool True if the attachment is *not* in the unused list (i.e., considered used by others),
     *              false if it *is* in the unused list.
     */
    public function is_used(int $attachment_id): bool {
        if (!$this->is_index_populated()) {
            return true; // If index isn't populated, conservatively assume it's used
        }

        try {
            $sql = $this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->index_table_name} WHERE attachment_id = %d",
                $attachment_id
            );
            $count = (int) $this->wpdb->get_var($sql);

            // If count > 0, it means the ID *exists* in the unused table, so it is NOT used.
            return $count === 0;
        } catch (\Exception $e) {
            return true; // Fail safe: assume used on error
        }
    }

    /**
     * Checks if the index table exists.
     * Overrides parent method.
     *
     * @return bool True if the table exists, false otherwise.
     */
    public function is_index_populated(): bool {
        $table_exists = $this->wpdb->get_var(
            $this->wpdb->prepare("SHOW TABLES LIKE %s", $this->index_table_name)
        ) === $this->index_table_name;
        return $table_exists;
    }
}
