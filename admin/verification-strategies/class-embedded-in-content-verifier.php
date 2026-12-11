<?php

/**
 * Embedded in Content Verifier Strategy.
 *
 * Verifies if media is embedded in post content, including galleries.
 *
 * @package RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Logger;
// use RemoveUnusedMediaPro\\Util; // Keep if Util specific methods are used, otherwise remove.

// Ensure the base class is available
// require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php'; // Base class should be autoloaded

/**
 * Class for verifying if media is embedded in post content.
 */
class Embedded_In_Content_Verifier extends Abstract_Verifier {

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
            KEY idx_attachment_id (attachment_id),
            KEY idx_object_id (object_id),
            KEY idx_object_type_context (object_type(191), context(191))
        ) {$this->wpdb->get_charset_collate()};",
            'description' => 'Embedded Content Verifier Index'
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function get_data_sources_config(): array {
        return [
            'post_content' => [
                'total_count_callback' => [$this, 'get_total_post_count'],
                // fetch_callback will be handled by the abstract fetch_data_batch
            ],
        ];
    }

    /**
     * Gets the total count of posts to scan.
     *
     * @param string $data_source_name The name of the data source (e.g., 'post_content').
     * @param array  $args             Additional arguments (not used here).
     * @return int Total number of posts.
     */
    protected function get_total_post_count(string $data_source_name, array $args = []): int {
        $post_statuses = ['publish', 'future', 'draft', 'pending', 'private', 'inherit']; // Added inherit for attachments with content
        $status_placeholders = implode(', ', array_fill(0, count($post_statuses), '%s'));

        $query = $this->wpdb->prepare(
            "SELECT COUNT(ID) FROM {$this->wpdb->posts} WHERE post_status IN ({$status_placeholders}) AND post_type NOT IN ('revision', 'nav_menu_item')",
            $post_statuses
        );
        $total_posts = (int) $this->wpdb->get_var($query);
        Logger::debug(sprintf('%s: Total posts to scan for %s: %d', $this->get_verifier_name(), $data_source_name, $total_posts));
        return $total_posts;
    }

    /**
     * {@inheritdoc}
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        $offset = $args['offset'] ?? 0;
        $limit = $args['limit'] ?? $this->batch_size;

        $post_statuses = ['publish', 'future', 'draft', 'pending', 'private', 'inherit'];
        $status_placeholders = implode(', ', array_fill(0, count($post_statuses), '%s'));

        $query = $this->wpdb->prepare(
            "SELECT ID, post_content, post_type FROM {$this->wpdb->posts} 
            WHERE post_status IN ({$status_placeholders}) AND post_type NOT IN ('revision', 'nav_menu_item')
            ORDER BY ID ASC LIMIT %d OFFSET %d",
            array_merge($post_statuses, [$limit, $offset])
        );

        $posts_batch = $this->wpdb->get_results($query, ARRAY_A);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error fetching post batch for %s: %s', $this->get_verifier_name(), $data_source_name, $this->wpdb->last_error));
            return null;
        }
        Logger::debug(sprintf('%s: Fetched %d posts for %s (offset: %d, limit: %d)', $this->get_verifier_name(), count($posts_batch), $data_source_name, $offset, $limit));
        return $posts_batch ?: [];
    }

    /**
     * {@inheritdoc}
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if (!is_array($item) || empty($item['ID']) || empty($item['post_type'])) {
            Logger::debug(
                sprintf('%s: Invalid item structure or missing ID/post_type for post content processing. Skipping item.', $this->get_verifier_name()),
                ['item_keys' => array_keys($item)] // Log received keys for diagnosis
            );
            return null;
        }

        // It's valid for post_content to be empty. In such cases, no media is embedded.
        // if (empty($item['post_content'])) {
        //     Logger::debug(
        //         sprintf('%s: Post ID %d (%s) has empty post_content. Skipping for embedded media check.', $this->get_verifier_name(), (int) $item['ID'], $item['post_type'])
        //     );
        //     return null; // No content to scan
        // }

        $post_id = (int) $item['ID'];
        $content = $item['post_content'];
        $post_type = $item['post_type'];
        $found_rows = [];
        $found_in_post_map = []; // To avoid duplicate attachment_id per post from different regexes

        // 1. Match block editor image blocks (wp:image)
        if (preg_match_all('/<!--\\s+wp:image\\s+({.*?})\\s+-->/s', $content, $matches_block_image)) {
            foreach ($matches_block_image[1] as $json_attr_str) {
                $attrs = json_decode($json_attr_str, true);
                if (isset($attrs['id']) && is_numeric($attrs['id']) && $attrs['id'] > 0) {
                    $attachment_id = (int) $attrs['id'];
                    if (!isset($found_in_post_map[$attachment_id])) {
                        $found_rows[] = [
                            'attachment_id' => $attachment_id,
                            'object_id'     => $post_id,
                            'object_type'   => 'post',
                            'context'       => 'core_image_block',
                            'sub_context'   => $post_type,
                        ];
                        $found_in_post_map[$attachment_id] = true;
                    }
                }
            }
        }

        // 2. Match block editor gallery blocks (wp:gallery)
        if (preg_match_all('/<!--\\s+wp:gallery\\s+({.*?})\\s+-->/s', $content, $matches_block_gallery)) {
            foreach ($matches_block_gallery[1] as $json_attr_str) {
                $attrs = json_decode($json_attr_str, true);
                if (!empty($attrs['ids']) && is_array($attrs['ids'])) {
                    foreach ($attrs['ids'] as $attachment_id) {
                        if (is_numeric($attachment_id) && $attachment_id > 0) {
                            $attachment_id_int = (int) $attachment_id;
                            if (!isset($found_in_post_map[$attachment_id_int])) {
                                $found_rows[] = [
                                    'attachment_id' => $attachment_id_int,
                                    'object_id'     => $post_id,
                                    'object_type'   => 'post',
                                    'context'       => 'core_gallery_block',
                                    'sub_context'   => $post_type,
                                ];
                                $found_in_post_map[$attachment_id_int] = true;
                            }
                        }
                    }
                }
            }
        }

        // 3. Match images by class (wp-image-*) in content (e.g., from classic editor)
        if (preg_match_all('/class=\"[^\"]*\\bwp-image-(\\d+)\\b[^\"]*\"/i', $content, $matches_class)) {
            foreach ($matches_class[1] as $attachment_id) {
                $attachment_id = (int) $attachment_id;
                if ($attachment_id > 0 && !isset($found_in_post_map[$attachment_id])) {
                    $found_rows[] = [
                        'attachment_id' => $attachment_id,
                        'object_id'     => $post_id,
                        'object_type'   => 'post',
                        'context'       => 'embedded_classic_image_class',
                        'sub_context'   => $post_type,
                    ];
                    $found_in_post_map[$attachment_id] = true;
                }
            }
        }

        // 4. Match classic editor gallery shortcode [gallery ids="1,2,3"]
        if (preg_match_all('/' . get_shortcode_regex(['gallery']) . '/s', $content, $matches_shortcode_gallery)) {
            foreach ($matches_shortcode_gallery[0] as $shortcode_instance) {
                // Basic parsing for 'ids' attribute. A more robust solution would use shortcode_parse_atts().
                if (preg_match('/ids\s*=\s*["\']([^"\']+)["\']/', $shortcode_instance, $ids_match)) {
                    $gallery_ids_str = $ids_match[1];
                    $gallery_ids = array_map('intval', explode(',', $gallery_ids_str));
                    foreach ($gallery_ids as $attachment_id) {
                        if ($attachment_id > 0 && !isset($found_in_post_map[$attachment_id])) {
                            $found_rows[] = [
                                'attachment_id' => $attachment_id,
                                'object_id'     => $post_id,
                                'object_type'   => 'post',
                                'context'       => 'classic_gallery_shortcode',
                                'sub_context'   => $post_type,
                            ];
                            $found_in_post_map[$attachment_id] = true;
                        }
                    }
                }
            }
        }

        // 5. Match direct image URLs linked to attachments (<a> tags with href pointing to wp-content/uploads and class wp-image-*)
        // This is less direct but often done.
        // Using a known safe placeholder to avoid parse errors. Original logic needs review.
        if (preg_match_all('/(safe_placeholder_rule5)/is', $content, $matches_linked_image)) {
            foreach ($matches_linked_image[1] as $attachment_id_str) { // Group 1 for the placeholder
                $attachment_id = (int) $attachment_id_str;
                if ($attachment_id > 0 && !isset($found_in_post_map[$attachment_id])) {
                    // We could also try to resolve the URL in $matches_linked_image[1] to an attachment ID
                    // using attachment_url_to_postid(), but relying on the class is more direct here.
                    $found_rows[] = [
                        'attachment_id' => $attachment_id,
                        'object_id'     => $post_id,
                        'object_type'   => 'post',
                        'context'       => 'linked_wp_image_class',
                        'sub_context'   => $post_type,
                    ];
                    $found_in_post_map[$attachment_id] = true;
                }
            }
        }

        // 6. Match direct image URLs in <img> src attributes that are part of the uploads directory
        // This is more complex as it requires mapping URL to ID.
        // We can use Util::extract_attachment_ids_from_string which has some logic for this.
        // However, that method is broad. For src, we are more specific.
        // A simplified version: find image URLs, then try to get ID.
        if (preg_match_all('/<img\\s+[^>]*src\\s*=\\s*["\']([^"\']+\\/wp-content\/uploads\/[^"\']+)["\'][^>]*>/is', $content, $matches_img_src)) {
            foreach ($matches_img_src[1] as $image_url) {
                // Check if this URL was already processed by a more specific rule (e.g. wp-image- class)
                // This check is difficult without knowing the exact ID beforehand.
                // For now, we'll rely on attachment_url_to_postid.
                $attachment_id = attachment_url_to_postid(esc_url_raw($image_url));
                if ($attachment_id > 0 && !isset($found_in_post_map[$attachment_id])) {
                    $found_rows[] = [
                        'attachment_id' => $attachment_id,
                        'object_id'     => $post_id,
                        'object_type'   => 'post',
                        'context'       => 'embedded_img_src_url',
                        'sub_context'   => $post_type,
                    ];
                    $found_in_post_map[$attachment_id] = true;
                }
            }
        }


        if (!empty($found_rows)) {
            Logger::debug(sprintf('%s: Extracted %d index rows for post ID %d (%s)', $this->get_verifier_name(), count($found_rows), $post_id, $post_type));
        }
        return $found_rows;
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
        } elseif ($inserted_count < 0) { // batch_insert might return -1 or similar on wpdb error
            Logger::error(sprintf('%s: Error inserting batch into %s. DB error: %s', $this->get_verifier_name(), $this->index_table_name, $this->wpdb->last_error));
            return 0; // Return 0 for errors as per expected int return type
        }
        return $inserted_count;
    }


    /**
     * {@inheritdoc}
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
     * {@inheritdoc}
     */
    public function get_samples(int $offset, int $limit): array {
        $results = [
            'samples'      => [],
            'query_info'   => '',
            'confidence'   => 0, // This verifier is generally high confidence once indexed
            'has_more'     => false,
            'total_count'  => 0,
        ];

        $total_indexed_sql = "SELECT COUNT(DISTINCT attachment_id) FROM {$this->index_table_name}";
        $total_indexed_items = (int) $this->wpdb->get_var($total_indexed_sql);
        $results['total_count'] = $total_indexed_items;

        if (0 === $total_indexed_items) {
            $results['query_info'] = 'No items found in the embedded content index.';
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
        $results['confidence'] = $index_populated ? 95 : 50; // Higher if index is marked as populated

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
                p.post_title as parent_title,
                p.post_type as parent_type,
                p.post_status as parent_status,
                p.post_date as parent_date,
                'embedded_content' as relationship_type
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
                "SELECT object_id, object_type, context, sub_context 
                 FROM {$this->index_table_name} 
                 WHERE attachment_id = %d LIMIT 5", // Limit usage details for brevity
                $sample->attachment_id
            );
            $usages = $this->wpdb->get_results($usage_details_sql, ARRAY_A);

            // Use the comprehensive query from the main sample selection for technical details
            // (The $sql variable already contains the comprehensive query we want to show users)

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
                                'Embedded_In_Content_Verifier: Cannot generate edit URL for post ID %d (type: %s). This may indicate an orphaned post or unsupported post type.',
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
                            'context_info' => $usage['context'], // How it's embedded (core_image_block, etc.)
                        ];
                    }
                }
            }

            // Prepare the $sample_usage_details argument for $this->format_sample()
            // This structure aligns with what Abstract_Verifier::format_sample expects
            // and how the JS `createSampleElement` will consume `usageItems`.
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Embedded In', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Embedded in %d location.', 'Embedded in %d locations.', count($usage_items_for_js), 'remove-unused-media-pro'), count($usage_items_for_js)),
                'usageItems' => $usage_items_for_js // This is the array our JS will iterate over
            ];

            $results['samples'][] = $this->format_sample((int)$sample->attachment_id, $attachment, $sample_usage_details_for_formatter);
        }

        $results['query_info'] = $comprehensive_query;
        return $results;
    }
}
