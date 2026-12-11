<?php

/**
 * Verification strategy for media in navigation menus.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

// Removed Util, using Logger
use RemoveUnusedMediaPro\Logger;

// require_once plugin_dir_path(__FILE__) . 'class-abstract-verifier.php'; // Autoloaded

/**
 * Verifies attachments used in navigation menus using an index table.
 */
class In_Menus_Verifier extends Abstract_Verifier {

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
            'description' => 'Menus Verifier Index'
        ];
    }



    /**
     * {@inheritdoc}
     */
    protected function get_data_sources_config(): array {
        return [
            'menu_item_thumbnails' => [
                'total_count_callback' => [$this, 'get_total_menu_item_thumbnail_count'],
                // fetch_callback is implicitly fetch_data_batch by Abstract_Verifier
            ],
        ];
    }

    /**
     * Gets the total count of menu items using thumbnails.
     */
    protected function get_total_menu_item_thumbnail_count(string $data_source_name, array $args = []): int {
        $query = "
            SELECT COUNT(pm.post_id) 
            FROM {$this->wpdb->postmeta} pm
            JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
            WHERE pm.meta_key = '_menu_item_thumbnail'
            AND pm.meta_value REGEXP '^[0-9]+$'
            AND p.post_type = 'nav_menu_item'
        ";
        $total_count = (int) $this->wpdb->get_var($query);
        Logger::debug(sprintf('%s: Total menu item thumbnails to scan for %s: %d', $this->get_verifier_name(), $data_source_name, $total_count));
        return $total_count;
    }

    /**
     * {@inheritdoc}
     */
    protected function fetch_data_batch(string $data_source_name, array $args): ?array {
        $offset = $args['offset'] ?? 0;
        $limit = $args['limit'] ?? $this->batch_size;

        $query = $this->wpdb->prepare("
            SELECT pm.post_id as menu_item_id, pm.meta_value as attachment_id
            FROM {$this->wpdb->postmeta} pm
            JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
            WHERE pm.meta_key = '_menu_item_thumbnail'
            AND pm.meta_value REGEXP '^[0-9]+$'
            AND p.post_type = 'nav_menu_item'
            ORDER BY pm.post_id ASC, pm.meta_value ASC
            LIMIT %d OFFSET %d
        ", $limit, $offset);

        $batch_data = $this->wpdb->get_results($query, ARRAY_A);

        if ($this->wpdb->last_error) {
            Logger::error(sprintf('%s: Database error fetching menu item batch for %s: %s', $this->get_verifier_name(), $data_source_name, $this->wpdb->last_error));
            return null;
        }
        Logger::debug(sprintf('%s: Fetched %d menu items for %s (offset: %d, limit: %d)', $this->get_verifier_name(), count($batch_data), $data_source_name, $offset, $limit));
        return $batch_data ?: [];
    }

    /**
     * {@inheritdoc}
     */
    protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array {
        if (!is_array($item) || empty($item['menu_item_id']) || empty($item['attachment_id'])) {
            Logger::warning(sprintf('%s: Invalid item structure for menu item processing.', $this->get_verifier_name()), ['item' => $item]);
            return null;
        }

        $menu_item_id = (int) $item['menu_item_id'];
        $attachment_id = (int) $item['attachment_id'];

        if ($attachment_id <= 0 || !wp_attachment_is_image($attachment_id)) {
            Logger::debug(sprintf('%s: Skipped menu item ID %d - attachment ID %d is invalid or not an image.', $this->get_verifier_name(), $menu_item_id, $attachment_id));
            return null;
        }

        $menu_name = 'Unknown Menu';
        $menu_terms = wp_get_post_terms($menu_item_id, 'nav_menu');
        if (!is_wp_error($menu_terms) && !empty($menu_terms)) {
            $menu_name = $menu_terms[0]->name;
        }

        $index_row_data = [
            'attachment_id' => $attachment_id,
            'object_id'     => $menu_item_id,
            'object_type'   => 'nav_menu_item',
            'context'       => $menu_name,
            'sub_context'   => 'thumbnail',
        ];
        Logger::debug(sprintf('%s: Extracted index row for menu item ID %d, attachment ID %d in menu \'%s\'.', $this->get_verifier_name(), $menu_item_id, $attachment_id, $menu_name));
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
            $results['query_info'] = 'No items found in the menus index.';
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
        $results['confidence'] = $index_populated ? 90 : 45;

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
                p.post_title as menu_item_title,
                p.post_type as menu_item_type,
                p.post_status as menu_item_status,
                'menu_item_thumbnail' as relationship_type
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
                 WHERE attachment_id = %d LIMIT 10", // Menu items can appear in multiple menus
                $sample->attachment_id
            );
            $usages = $this->wpdb->get_results($usage_details_sql, ARRAY_A);

            // Use the comprehensive query from the main sample selection for technical details

            $usage_items_for_js = [];
            if (!empty($usages)) {
                foreach ($usages as $usage) {
                    $menu_item_id = (int) $usage['object_id'];
                    $menu_item_post = get_post($menu_item_id);

                    if ($menu_item_post instanceof \WP_Post && $menu_item_post->post_type === 'nav_menu_item') {
                        // Get the menu item title (this is stored in post_title)
                        $menu_item_title = $menu_item_post->post_title ?: sprintf(__('Menu Item #%d', 'remove-unused-media-pro'), $menu_item_id);

                        // Get edit URL for the menu item - this goes to the menu customizer
                        $edit_url = get_edit_post_link($menu_item_id, '');
                        if (!$edit_url) {
                            // Fallback to menu management page if direct edit doesn't work
                            $edit_url = admin_url('nav-menus.php');
                        }

                        $usage_items_for_js[] = [
                            'id' => $menu_item_id,
                            'title' => $menu_item_title,
                            'permalink' => null, // Menu items don't have frontend permalinks
                            'edit_url' => $edit_url,
                            'type' => __('Menu', 'remove-unused-media-pro'), // User-friendly type label
                            'type_slug' => 'nav_menu_item', // Raw post type slug for banner
                            'context_info' => sprintf(__('Menu: %s (%s)', 'remove-unused-media-pro'), $usage['context'], $usage['sub_context']), // Show menu name and usage type
                        ];
                    }
                }
            }

            // Prepare the $sample_usage_details argument for $this->format_sample()
            // This structure aligns with what Abstract_Verifier::format_sample expects
            // and how the JS `createSampleElement` will consume `usageItems`.
            $sample_usage_details_for_formatter = [
                'usage_context' => __('Used in Menus', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Used in %d menu item.', 'Used in %d menu items.', count($usage_items_for_js), 'remove-unused-media-pro'), count($usage_items_for_js)),
                'usageItems' => $usage_items_for_js // This is the array our JS will iterate over
            ];

            $results['samples'][] = $this->format_sample((int)$sample->attachment_id, $attachment, $sample_usage_details_for_formatter);
        }

        $results['query_info'] = $comprehensive_query;
        return $results;
    }
}
