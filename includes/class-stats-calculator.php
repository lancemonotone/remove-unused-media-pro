<?php

/**
 * Calculates media usage statistics.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

use wpdb;

/**
 * Class Stats_Calculator
 *
 * Responsible for calculating various media usage statistics based on index tables.
 */
class Stats_Calculator {

    /**
     * WordPress database object.
     *
     * @var wpdb
     */
    private $wpdb;

    /**
     * Constructor.
     *
     * @param wpdb $wpdb WordPress database object.
     */
    public function __construct(wpdb $wpdb) {
        $this->wpdb = $wpdb;
    }

    /**
     * Calculate all media usage statistics.
     *
     * Orchestrates calls to various private methods to gather all stats.
     *
     * @return array An array containing all calculated statistics.
     */
    public function calculate_all(): array {
        $stats = [
            'total' => 0,
            'featured_images' => null,
            'embedded_in_content' => null,
            'attached_to_content' => null,
            'in_custom_fields' => null,
            'acf_images' => null,
            'in_taxonomies' => null,
            'taxonomies_detailed' => [],
            'in_widgets' => null,
            'in_menus' => null,
            'unused' => null,
            'unused_size' => 0,
            'by_post_type' => [],
        ];

        try {
            $stats['total'] = Data::count_attachments();
        } catch (\Exception $e) {
            Logger::error("Stats_Calculator: Error counting total attachments: " . $e->getMessage());
            $stats['total'] = 0;
        }

        $calculated_counts = $this->_calculate_counts_from_verifiers();
        $stats = array_merge($stats, $calculated_counts);

        $stats['by_post_type'] = $this->_calculate_by_post_type_from_verifiers($calculated_counts);
        $stats['taxonomies_detailed'] = $this->_calculate_taxonomy_details_from_verifier();

        if (isset($stats['unused']) && $stats['unused'] > 0) {
            $unused_verifier = Verifier_Registry::get_verifier('unused', $this->wpdb, []);
            if ($unused_verifier instanceof \RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier) {
                $unused_table_name = $unused_verifier->get_index_table_name();
                if ($unused_table_name && $this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $unused_table_name))) {
                    // Direct query for SUM operation on dynamically named table
                    // Table names cannot be parameterized in WordPress
                    $stats['unused_size'] = (int) $this->wpdb->get_var("SELECT SUM(attachment_size) FROM `{$unused_table_name}`");
                }
            } else {
                Logger::warning("Stats_Calculator: Could not get 'unused' verifier instance to calculate unused_size.");
            }
        }

        return $stats;
    }

    private function _get_populated_verifier_table_name(string $slug): ?string {
        $verifier = Verifier_Registry::get_verifier($slug, $this->wpdb, []);
        if ($verifier instanceof \RemoveUnusedMediaPro\Admin\VerificationStrategies\Abstract_Verifier) {
            $table_name = $verifier->get_index_table_name();

            if (!$table_name) {
                Logger::warning(sprintf("Stats_Calculator: Verifier for slug '%s' returned an empty table name.", $slug));
                return null;
            }

            if ($this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $table_name))) {
                // Check population status based on rump_index_status option
                $index_status_option = get_option('rump_index_status', []);
                // Use the slug directly as it's the key in rump_index_status
                // $class_name_from_registry = Verifier_Registry::get_class_name($slug); // Gets FQCN
                // $base_class_name = basename(str_replace('\\', '/', $class_name_from_registry));

                $is_populated = false;
                // Check using the slug as the key in rump_index_status
                if (isset($index_status_option[$slug]['populated']) && $index_status_option[$slug]['populated']) {
                    $is_populated = true;
                } else {
                    // Fallback: if not marked populated, check if it has records (for stats purposes)
                    // This check is important for all verifiers now, including 'unused'
                    // Direct query for COUNT operation on dynamically named table
                    // Table names cannot be parameterized in WordPress
                    if ((int) $this->wpdb->get_var("SELECT COUNT(*) FROM `{$table_name}` LIMIT 1") > 0) {
                        $is_populated = true;
                    }
                }
                // The 'unused' verifier (and all others) now follow the same logic for readiness.
                // The table name is correctly formed, and is_populated determines if it's ready for stats.
                return $is_populated ? $table_name : null;
            } else {
                Logger::debug(sprintf("Stats_Calculator: Table '%s' for verifier slug '%s' does not exist.", $table_name, $slug));
                return null;
            }
        }
        Logger::warning(sprintf("Stats_Calculator: Could not get verifier instance for slug '%s'.", $slug));
        return null;
    }

    private function _calculate_counts_from_verifiers(): array {
        $counts = [];
        $all_verifier_slugs = Verifier_Registry::get_all_verifier_slugs();

        foreach ($all_verifier_slugs as $slug) {
            $table_name = $this->_get_populated_verifier_table_name($slug);
            if ($table_name) {
                try {
                    // Direct query for COUNT DISTINCT operation on dynamically named table
                    // Table names cannot be parameterized in WordPress
                    $count = $this->wpdb->get_var("SELECT COUNT(DISTINCT attachment_id) FROM `{$table_name}`");
                    if ($this->wpdb->last_error) {
                        Logger::warning(sprintf("Stats_Calculator: DB error counting from %s (slug: %s): %s", $table_name, $slug, $this->wpdb->last_error));
                        $counts[$slug] = null;
                    } else {
                        $counts[$slug] = (int) $count;
                    }
                } catch (\Exception $e) {
                    Logger::warning(sprintf("Stats_Calculator: Exception counting from %s (slug: %s): %s", $table_name, $slug, $e->getMessage()));
                    $counts[$slug] = null;
                }
            } else {
                // Table doesn't exist or isn't considered populated for stats
                $counts[$slug] = 0;
            }
        }
        return $counts;
    }

    private function _calculate_by_post_type_from_verifiers(array $calculated_counts): array {
        $post_type_stats = [];
        // Define which verifiers contribute to post_type specific stats
        $verifiers_for_post_type_stats = [
            'featured_images',
            'embedded_in_content',
            'attached_to_content'
        ];

        $all_post_types_found = [];

        foreach ($verifiers_for_post_type_stats as $slug) {
            $table_name = $this->_get_populated_verifier_table_name($slug);
            if ($table_name) {
                // Direct query for post type stats on dynamically named table
                // Table names cannot be parameterized in WordPress  
                $sql = "SELECT p.post_type, COUNT(DISTINCT idx.attachment_id) as count
                        FROM `{$table_name}` idx
                        JOIN {$this->wpdb->posts} p ON idx.object_id = p.ID
                        WHERE p.post_type IS NOT NULL AND p.post_type != ''
                        GROUP BY p.post_type";
                $results = $this->wpdb->get_results($sql);

                if ($this->wpdb->last_error) {
                    Logger::warning(sprintf("Stats_Calculator: DB error getting post type stats from %s (slug: %s): %s", $table_name, $slug, $this->wpdb->last_error));
                    continue;
                }

                if ($results) {
                    foreach ($results as $row) {
                        if (empty($row->post_type)) continue;
                        $post_type_slug = $row->post_type;
                        $count = (int) $row->count;

                        if (!isset($post_type_stats[$post_type_slug])) {
                            $post_type_object = get_post_type_object($post_type_slug);
                            $post_type_stats[$post_type_slug] = [
                                'name' => $post_type_object ? $post_type_object->labels->name : $post_type_slug,
                                'featured_images' => 0,
                                'embedded_in_content' => 0,
                                'attached_to_content' => 0,
                                'total' => 0,
                            ];
                        }
                        // Use the slug as the key, which matches the keys in $calculated_counts
                        $post_type_stats[$post_type_slug][$slug] = $count;
                        $all_post_types_found[$post_type_slug] = true;
                    }
                }
            } else {
                // If table is not ready, ensure this stat is 0 for all tracked post types
                foreach (array_keys($post_type_stats) as $pt_slug) {
                    $post_type_stats[$pt_slug][$slug] = 0;
                }
            }
        }

        foreach (array_keys($all_post_types_found) as $pt_slug) {
            if (!isset($post_type_stats[$pt_slug])) continue;
            $post_type_stats[$pt_slug]['total'] =
                ($post_type_stats[$pt_slug]['featured_images'] ?? 0) +
                ($post_type_stats[$pt_slug]['embedded_in_content'] ?? 0) +
                ($post_type_stats[$pt_slug]['attached_to_content'] ?? 0);
            // Ensure all keys exist
            $post_type_stats[$pt_slug]['featured_images'] = $post_type_stats[$pt_slug]['featured_images'] ?? 0;
            $post_type_stats[$pt_slug]['embedded_in_content'] = $post_type_stats[$pt_slug]['embedded_in_content'] ?? 0;
            $post_type_stats[$pt_slug]['attached_to_content'] = $post_type_stats[$pt_slug]['attached_to_content'] ?? 0;
        }
        return $post_type_stats;
    }

    private function _calculate_taxonomy_details_from_verifier(): array {
        $taxonomy_table_name = $this->_get_populated_verifier_table_name('in_taxonomies');
        if (!$taxonomy_table_name) {
            return [];
        }

        // Direct query for taxonomy usage data on dynamically named table
        // Table names cannot be parameterized in WordPress
        $usage_query = "SELECT attachment_id, object_id, sub_context FROM `{$taxonomy_table_name}` WHERE object_type = 'term'";
        $usage_data = $this->wpdb->get_results($usage_query);

        if ($this->wpdb->last_error) {
            Logger::warning(sprintf("Stats_Calculator: DB error getting taxonomy usage from %s: %s", $taxonomy_table_name, $this->wpdb->last_error));
            return [];
        }
        if (empty($usage_data)) return [];

        $term_ids = array_unique(array_map(function ($item) {
            return $item->object_id;
        }, $usage_data));
        if (empty($term_ids)) return [];

        $term_attachments = [];
        $field_types = [];
        foreach ($usage_data as $item) {
            $term_id = (int) $item->object_id;
            $attachment_id = (int) $item->attachment_id;
            if (!isset($term_attachments[$term_id])) {
                $term_attachments[$term_id] = [];
                $field_types[$term_id] = [];
            }
            $term_attachments[$term_id][$attachment_id] = true;
            if (!empty($item->sub_context)) {
                $parts = explode('|', $item->sub_context);
                $field_key = $parts[0] ?? 'unknown';
                $field_type = $parts[1] ?? 'unknown';
                $field_key_type = $field_key . '|' . $field_type;
                if (!isset($field_types[$term_id][$field_key_type])) {
                    $field_types[$term_id][$field_key_type] = [
                        'key' => $field_key,
                        'type' => $field_type,
                        'attachments' => []
                    ];
                }
                $field_types[$term_id][$field_key_type]['attachments'][$attachment_id] = true;
            }
        }

        $term_ids_str = implode(',', array_map('intval', $term_ids));
        $terms_taxonomy_query = "SELECT t.term_id, t.name as term_name, tt.taxonomy, tt.parent
                               FROM {$this->wpdb->terms} t
                               JOIN {$this->wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
                               WHERE t.term_id IN ({$term_ids_str})";
        $terms_data = $this->wpdb->get_results($terms_taxonomy_query);
        if ($this->wpdb->last_error) {
            Logger::warning(sprintf("Stats_Calculator: DB error getting term data for taxonomy stats: %s", $this->wpdb->last_error));
            return [];
        }

        $taxonomies = [];
        $taxonomy_attachment_ids = [];
        foreach ($terms_data as $term) {
            $term_id = (int) $term->term_id;
            $taxonomy_slug = $term->taxonomy;
            if (!isset($taxonomies[$taxonomy_slug])) {
                $tax_obj = get_taxonomy($taxonomy_slug);
                $taxonomies[$taxonomy_slug] = [
                    'name' => $tax_obj ? $tax_obj->labels->name : $taxonomy_slug,
                    'terms' => [],
                    'total_count' => 0
                ];
                $taxonomy_attachment_ids[$taxonomy_slug] = [];
            }
            if (!isset($term_attachments[$term_id]) || empty($term_attachments[$term_id])) continue;

            $term_field_types_summary = [];
            if (isset($field_types[$term_id])) {
                foreach ($field_types[$term_id] as $field_key_type => $field_data) {
                    $term_field_types_summary[$field_key_type] = [
                        'key' => $field_data['key'],
                        'type' => $field_data['type'],
                        'count' => count($field_data['attachments'])
                    ];
                }
            }
            $taxonomies[$taxonomy_slug]['terms'][$term_id] = [
                'name' => $term->term_name,
                'count' => count($term_attachments[$term_id]),
                'field_types' => $term_field_types_summary,
                'parent' => (int) $term->parent,
                'children' => []
            ];
            $taxonomy_attachment_ids[$taxonomy_slug] = array_merge($taxonomy_attachment_ids[$taxonomy_slug], array_keys($term_attachments[$term_id]));
        }

        foreach ($taxonomies as $taxonomy_slug => &$tax_data) {
            $term_map = $tax_data['terms'];
            $hierarchical_terms = [];
            foreach ($term_map as $term_id => &$term_node) {
                if ($term_node['parent'] == 0 || !isset($term_map[$term_node['parent']])) {
                    $hierarchical_terms[$term_id] = &$term_node;
                } else {
                    if (isset($term_map[$term_node['parent']])) {
                        $term_map[$term_node['parent']]['children'][$term_id] = &$term_node;
                    }
                }
            }
            unset($term_node);
            $tax_data['terms'] = $hierarchical_terms;
            if (isset($taxonomy_attachment_ids[$taxonomy_slug])) {
                $tax_data['total_count'] = count(array_unique($taxonomy_attachment_ids[$taxonomy_slug]));
            }
        }
        unset($tax_data);
        return $taxonomies;
    }
}
