<?php

/**
 * Abstract base class for verification strategies.
 *
 * @package    RemoveUnusedMediaPro\Admin\VerificationStrategies
 */

namespace RemoveUnusedMediaPro\Admin\VerificationStrategies;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Database_Manager;
use RemoveUnusedMediaPro\Index_Validator_Registry;

/**
 * Abstract base class for different media verification strategies.
 *
 * Defines the common structure and dependencies for verifier classes.
 * Each verifier is responsible for defining its table structure,
 * while actual table creation is handled by VerifierManager.
 */
abstract class Abstract_Verifier {

    /**
     * Store instances of verifiers to prevent multiple initializations
     * This is a static map for all verifier instances, shared across all child classes
     *
     * @var array
     */
    private static $instances = [];

    /**
     * Track if each verifier has initialized tables to avoid redundant operations
     *
     * @var array
     */
    private static $tables_initialized = [];

    /**
     * WordPress database object.
     *
     * @var \wpdb
     */
    protected $wpdb;

    /**
     * The slug of this verifier instance.
     *
     * @var string
     */
    protected string $slug;

    /**
     * The name of the custom index table used by this verifier.
     *
     * This property is automatically defined in the constructor based on the slug
     * to follow the pattern: {$wpdb->prefix}rump_index_{slug}.
     * The table should have the following standard columns:
     * - `id` (BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY)
     * - `attachment_id` (BIGINT UNSIGNED NOT NULL)
     * - `object_id` (BIGINT UNSIGNED NOT NULL) - ID of the post, term, etc.
     * - `object_type` (VARCHAR(255) NOT NULL) - Type like 'post', 'term', 'widget'.
     * - `context` (VARCHAR(255) NOT NULL) - Usage context (e.g., 'featured_image', 'embedded').
     * - `sub_context` (VARCHAR(255) NULL) - Optional sub-context (e.g., post type, taxonomy, meta key).
     *
     * @var string
     */
    protected $index_table_name;

    /**
     * Pre-calculated media usage statistics.
     *
     * @var array
     */
    protected $media_stats;

    /**
     * Configuration for data sources to be processed by this verifier.
     * Should be populated by the get_data_sources_config() method in subclasses.
     * Example: ['posts' => ['post_type' => 'post'], 'widgets' => []]
     * @var array
     */
    protected array $data_sources_config = [];

    /**
     * Batch size for processing data.
     * @var int
     */
    protected int $batch_size;

    /**
     * Get an instance of the verifier, creating it if it doesn't exist
     *
     * @param string $slug The verifier's slug.
     * @param \wpdb $wpdb WordPress database object.
     * @param array $media_stats Pre-calculated media usage statistics.
     * @return static The verifier instance
     */
    public static function get_instance(string $slug, \wpdb $wpdb, array $media_stats): static {
        $class_name = get_called_class();

        if (!isset(self::$instances[$class_name])) {
            self::$instances[$class_name] = new static($slug, $wpdb, $media_stats);
        }

        return self::$instances[$class_name];
    }

    /**
     * Initialize the verifier with database access and stats.
     *
     * @param string $slug The verifier's slug.
     * @param \wpdb $wpdb WordPress database object.
     * @param array $media_stats Pre-calculated media usage statistics.
     */
    public function __construct(string $slug, \wpdb $wpdb, array $media_stats) {
        $this->slug = $slug;
        $this->wpdb = $wpdb;
        $this->index_table_name = Database_Manager::get_safe_table_name('rump_index_' . $this->slug);
        $this->media_stats = $media_stats;
        $this->batch_size = Util::get_batch_size();
        $this->data_sources_config = $this->get_data_sources_config();
    }

    /**
     * Returns the table definition for this verifier.
     * This defines the structure of the verifier's index table.
     * 
     * @return array {
     *     Table definition details
     *     
     *     @type string $name        The full table name including prefix
     *     @type string $schema      The complete CREATE TABLE SQL statement
     *     @type string $description A description of the table's purpose
     * }
     */
    abstract public function get_table_definition(): array;

    /**
     * Get verification samples for the specific strategy.
     *
     * This method must be implemented by subclasses to provide the core logic
     * for retrieving and formatting verification samples based on the strategy type.
     *
     * @param int $offset The offset for pagination.
     * @param int $limit Maximum number of samples to return.
     * @return array An array containing 'samples', 'query_info', 'confidence', 'has_more', and 'total_count'.
     */
    abstract public function get_samples(int $offset, int $limit): array;

    /**
     * Helper function to get the correct edit URL for an attachment.
     * For attachments, this should point to the media library, not the post editor.
     *
     * @param int $attachment_id The attachment ID.
     * @return string The correct URL for editing/viewing the attachment.
     */
    protected function get_attachment_edit_url(int $attachment_id): string {
        return admin_url('upload.php?item=' . $attachment_id);
    }

    /**
     * Helper function to format a sample for display in verification modals.
     *
     * @param int $attachment_id The attachment ID.
     * @param \WP_Post $attachment The attachment post object.
     * @param array|null $usage_details Optional usage details array.
     * @return array Formatted sample data.
     */
    protected function format_sample(int $attachment_id, \WP_Post $attachment, ?array $usage_details): array {
        // Determine banner text for the sample
        $banner_text = 'USED'; // Fallback default

        if (is_array($usage_details) && isset($usage_details['banner_text'])) {
            // Explicit banner text takes priority
            $banner_text = $usage_details['banner_text'];
        } else {
            // Infer banner text from usage details or verifier type
            $banner_text = $this->infer_banner_text($usage_details);
        }

        return array(
            'id' => $attachment_id,
            'title' => $attachment->post_title ?: sprintf(__('Attachment #%d', 'remove-unused-media-pro'), $attachment_id),
            'thumbnailUrl' => wp_get_attachment_image_url($attachment_id, 'thumbnail'), // Keep camelCase for JS
            'editUrl' => $this->get_attachment_edit_url($attachment_id), // Keep camelCase for JS
            'usageDetails' => $usage_details, // Keep camelCase for JS
            'bannerText' => $banner_text, // Add bannerText, keep camelCase
            'post_type' => $attachment->post_type, // Include the attachment's own post type
        );
    }

    /**
     * Infers appropriate banner text from usage details or verifier characteristics.
     *
     * @param array|null $usage_details Usage details array.
     * @return string The inferred banner text.
     */
    private function infer_banner_text(?array $usage_details): string {
        // If we have usage items, try to infer from the most common type
        if (is_array($usage_details) && isset($usage_details['usageItems']) && is_array($usage_details['usageItems'])) {
            $type_counts = [];

            foreach ($usage_details['usageItems'] as $usage_item) {
                if (isset($usage_item['type_slug'])) {
                    $type_slug = strtoupper($usage_item['type_slug']);
                    $type_counts[$type_slug] = ($type_counts[$type_slug] ?? 0) + 1;
                } elseif (isset($usage_item['type'])) {
                    $type = strtoupper($usage_item['type']);
                    $type_counts[$type] = ($type_counts[$type] ?? 0) + 1;
                }
            }

            if (!empty($type_counts)) {
                // Use the most common type
                $most_common_type = array_key_first($type_counts);
                return $most_common_type;
            }
        }

        // Fall back to verifier-specific defaults based on class name
        $verifier_class = get_class($this);
        $class_basename = basename(str_replace('\\', '/', $verifier_class));

        // Map verifier classes to appropriate banner text
        $verifier_banners = [
            'Featured_Images_Verifier' => 'FEATURED',
            'Attached_To_Content_Verifier' => 'ATTACHED',
            'Embedded_In_Content_Verifier' => 'EMBEDDED',
            'In_Custom_Fields_Verifier' => 'CUSTOM FIELDS',
            'In_Menus_Verifier' => 'MENU',
            'In_Widgets_Verifier' => 'WIDGET',
            'In_Taxonomies_Verifier' => 'TAXONOMY',
            'ACF_Images_Verifier' => 'ACF',
            'In_Customizer_Verifier' => 'CUSTOMIZER', // fallback, should be set explicitly
            'Unused_Verifier' => 'UNUSED', // fallback, should be set explicitly
        ];

        if (isset($verifier_banners[$class_basename])) {
            return $verifier_banners[$class_basename];
        }

        // Final fallback - use verifier name
        return strtoupper(str_replace(['_verifier', '_'], ['', ' '], strtolower($class_basename)));
    }

    /**
     * Helper function to get post type label.
     *
     * @param string $post_type The post type slug.
     * @return string The singular label for the post type.
     */
    protected function get_post_type_label(string $post_type): string {
        $post_type_object = get_post_type_object($post_type);
        return $post_type_object ? $post_type_object->labels->singular_name : $post_type;
    }

    /**
     * Helper function to get taxonomy label.
     *
     * @param string $taxonomy The taxonomy slug.
     * @return string The singular label for the taxonomy.
     */
    protected function get_taxonomy_label(string $taxonomy): string {
        $taxonomy_object = get_taxonomy($taxonomy);
        return $taxonomy_object ? $taxonomy_object->labels->singular_name : $taxonomy;
    }

    /**
     * Checks if a specific attachment ID is used according to this verifier's strategy.
     *
     * This method should query the index table created by VerifierManager
     * and populated by the verifier's populate_index() method.
     *
     * @param int $attachment_id The ID of the attachment to check.
     * @return bool True if the attachment is used, false otherwise.
     */
    abstract public function is_used(int $attachment_id): bool;

    /**
     * Checks if the index table for this verifier is fully populated.
     * 
     * This is used when background processing is enabled to determine
     * if the index table can be relied upon for accurate results.
     *
     * @return bool True if the index table is fully populated, false otherwise.
     */
    public function is_index_populated(): bool {
        // Check if this verifier has an index table
        if (empty($this->index_table_name)) {
            return true; // No index table means no population needed
        }

        // Check if the table exists
        $table_exists = $this->wpdb->get_var(
            $this->wpdb->prepare("SHOW TABLES LIKE %s", $this->index_table_name)
        ) === $this->index_table_name;
        if (!$table_exists) {
            return false;
        }

        // Check the population status in the option
        $index_status = get_option('rump_index_status', []);
        $class_name = basename(str_replace('\\', '/', get_class($this)));

        // First try the standard underscore format class name
        if (isset($index_status[$class_name]) && isset($index_status[$class_name]['populated'])) {
            return (bool) $index_status[$class_name]['populated'];
        }

        // Then try legacy camelCase format for backward compatibility
        $legacy_class = str_replace('_', '', $class_name);
        if (isset($index_status[$legacy_class]) && isset($index_status[$legacy_class]['populated'])) {
            return (bool) $index_status[$legacy_class]['populated'];
        }

        // Also check if there are any records in the table regardless of status
        $has_records = (int) $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->index_table_name} LIMIT 1"
        );
        if ($has_records > 0) {
            return true; // If there are records, consider it populated even if not marked
        }

        // Default to false if we're not sure
        return false;
    }

    /**
     * Checks with all registered index validators if a given item should be skipped during indexing.
     *
     * @param mixed $raw_item_from_db      The raw data item as fetched by the verifier's data source query.
     * @param array  $extracted_index_data  The data after the verifier's `extract_data_for_index` has processed it.
     * @return bool True if the item should be skipped and NOT indexed, false otherwise.
     */
    protected function should_skip_indexing_item($raw_item_from_db, array $extracted_index_data): bool {
        // First check premium orphan cache (fast O(1) lookup)
        if ($this->is_attachment_in_orphan_cache($extracted_index_data)) {
            return true; // Skip this item - it's orphaned
        }

        // Fallback to validator registry for other validation logic
        if (!class_exists(Index_Validator_Registry::class)) {
            // If registry isn't available, can't validate, so don't skip.
            // This scenario should ideally be caught earlier by the Loader.
            Logger::error(sprintf("[Abstract_Verifier::should_skip_indexing_item] Index_Validator_Registry class not found for verifier '%s'. Skipping validation.", $this->slug));
            return false;
        }

        $validators = Index_Validator_Registry::get_all_validators();
        if (empty($validators)) {
            // No validators registered, so don't skip.
            return false;
        }

        foreach ($validators as $validator_key => $validator_instance) {
            try {
                if ($validator_instance->should_exclude_from_index($raw_item_from_db, $extracted_index_data, $this->slug, $this->wpdb)) {
                    Logger::debug(sprintf("[Abstract_Verifier::should_skip_indexing_item] Validator '%s' requested to skip item for verifier '%s'. Attachment ID: %d, Object ID: %d", $validator_key, $this->slug, $extracted_index_data['attachment_id'] ?? 0, $extracted_index_data['object_id'] ?? 0));
                    return true; // Skip this item
                }
            } catch (\Exception $e) {
                Logger::error(sprintf("[Abstract_Verifier::should_skip_indexing_item] Validator '%s' threw an exception for verifier '%s': %s. Attachment ID: %d, Object ID: %d", $validator_key, $this->slug, $e->getMessage(), $extracted_index_data['attachment_id'] ?? 0, $extracted_index_data['object_id'] ?? 0));
                // Continue to other validators; do not skip based on one validator failing.
            }
        }

        return false; // No validator requested to skip this item.
    }

    /**
     * Check if a scan stop has been requested.
     * 
     * @return bool True if a scan stop has been requested, false otherwise.
     */
    private function is_scan_stop_requested(): bool {
        return get_transient('rump_scan_stop_request') === 'true';
    }

    /**
     * Check if an attachment is in the premium orphan cache.
     *
     * @param array $extracted_index_data The extracted index data containing attachment_id.
     * @return bool True if the attachment is orphaned, false otherwise.
     */
    private function is_attachment_in_orphan_cache(array $extracted_index_data): bool {
        // Check if we have an attachment ID
        if (!isset($extracted_index_data['attachment_id']) || !is_numeric($extracted_index_data['attachment_id'])) {
            return false;
        }

        $attachment_id = (int) $extracted_index_data['attachment_id'];
        if ($attachment_id <= 0) {
            return false;
        }

        // Check if Premium_Pre_Scan_Service is available
        if (!class_exists('\RemoveUnusedMediaPro\Premium_Pre_Scan_Service')) {
            return false;
        }

        try {
            $pre_scan_service = \RemoveUnusedMediaPro\Premium_Pre_Scan_Service::get_instance();
            $is_orphaned = $pre_scan_service->is_attachment_orphaned($attachment_id);

            if ($is_orphaned) {
                Logger::debug(sprintf(
                    "[Abstract_Verifier::is_attachment_in_orphan_cache] Attachment ID %d is orphaned (cached), skipping indexing for verifier '%s'.",
                    $attachment_id,
                    $this->slug
                ));
            }

            return $is_orphaned;
        } catch (\Exception $e) {
            Logger::warning(sprintf(
                "[Abstract_Verifier::is_attachment_in_orphan_cache] Exception checking orphan cache for attachment ID %d: %s",
                $attachment_id,
                $e->getMessage()
            ));
            return false;
        }
    }

    // --- Template Method for Population ---

    /**
     * Main method to populate the verifier's index table.
     * Calls process_data_source for each data source defined for the verifier.
     *
     * @param array $args Optional arguments. Expected: ['is_quick_scan' => bool].
     * @return array Summary of processed and skipped items.
     */
    public function populate_index(array $args = []): array {
        $start_time = microtime(true);
        $total_items_processed_across_sources = 0;
        $total_items_skipped_across_sources = 0;
        $total_batches_processed_across_sources = 0;
        $results_per_source = [];
        $errors = [];

        // Clear any existing data from the index table before repopulating
        Logger::debug(sprintf('Truncating index table %s for %s', $this->index_table_name, $this->get_verifier_name()));
        if (!$this->truncate_index_table()) {
            $error_msg = sprintf('Cannot populate index for %s: Failed to truncate index table %s.', $this->get_verifier_name(), $this->index_table_name);
            Logger::error($error_msg);
            return ['error' => $error_msg, 'processed_items' => 0, 'skipped_items' => 0, 'batches_processed' => 0];
        }

        $is_quick_scan = $args['is_quick_scan'] ?? false;
        $target_item_limit = $is_quick_scan ? Util::get_quick_scan_item_limit() : PHP_INT_MAX;

        Logger::info(sprintf(
            '[%s] Starting index population. Mode: %s.',
            $this->get_verifier_name(),
            $is_quick_scan ? 'QUICK SCAN' : 'FULL SCAN'
        ));

        foreach ($this->data_sources_config as $data_source_name => $source_config_args) {
            // Check for scan stop request before processing each data source
            if ($this->is_scan_stop_requested()) {
                Logger::info(sprintf('[%s] Scan stop request detected, halting index population.', $this->get_verifier_name()));
                break;
            }

            $items_remaining = $target_item_limit - $total_items_processed_across_sources;
            if ($items_remaining <= 0) {
                break;
            }

            $source_result = $this->process_data_source(
                $data_source_name,
                $source_config_args,
                $items_remaining
            );

            $total_items_processed_across_sources += $source_result['inserted'];
            $total_items_skipped_across_sources += $source_result['skipped_by_validation'];
            $total_batches_processed_across_sources += $source_result['batches'];
            $results_per_source[$data_source_name] = $source_result;

            if (isset($source_result['error'])) {
                $errors[$data_source_name] = $source_result['error'];
                Logger::error(sprintf(
                    '[%s] Error processing data source %s: %s',
                    $this->get_verifier_name(),
                    $data_source_name,
                    $source_result['error']
                ));
            }
        }

        $duration = microtime(true) - $start_time;
        $final_result = [
            'verifier_name' => $this->get_verifier_name(),
            'processed_items' => $total_items_processed_across_sources,
            'skipped_items' => $total_items_skipped_across_sources,
            'batches_processed' => $total_batches_processed_across_sources,
            'duration_seconds' => round($duration, 2),
            'results_per_source' => $results_per_source,
        ];

        if (!empty($errors)) {
            $final_result['error'] = 'One or more data sources failed to process.';
            $final_result['detailed_errors'] = $errors;
        }

        Logger::info(sprintf(
            '[%s] Finished index population. Total processed: %d, Total skipped: %d, Total batches: %d, Duration: %.2f sec.',
            $this->get_verifier_name(),
            $total_items_processed_across_sources,
            $total_items_skipped_across_sources,
            $total_batches_processed_across_sources,
            $duration
        ));

        return $final_result;
    }

    /**
     * Processes a single data source, fetching data in batches and inserting it into the index.
     *
     * @param string $data_source_name The name of the data source (key from get_data_sources_config).
     * @param array  $source_config_args Configuration arguments for this data source.
     * @param int    $max_items_to_insert_from_this_source Maximum number of items to insert from this source.
     * @return array Result of processing this data source.
     */
    protected function process_data_source(string $data_source_name, array $source_config_args = [], int $max_items_to_insert_from_this_source = PHP_INT_MAX): array {
        $total_fetched_from_source = 0;
        $total_extracted_for_index = 0;
        $total_inserted_into_index = 0;
        $total_skipped_by_validator = 0;
        $offset = 0;
        $has_more_data = true;
        $batches_processed_for_source = 0;

        $current_fetch_args = array_merge(['limit' => $this->batch_size, 'offset' => $offset], $source_config_args);

        // Quick scan behavior is controlled by $max_items_to_insert_from_this_source parameter
        // For quick scan mode, only limit items - batches will continue until target item count is reached

        while ($has_more_data && $total_inserted_into_index < $max_items_to_insert_from_this_source) {
            // Check for scan stop request before processing each batch
            if ($this->is_scan_stop_requested()) {
                Logger::info(sprintf('[%s] Scan stop request detected, halting data source processing for \'%s\'.', $this->get_verifier_name(), $data_source_name));
                break;
            }

            $current_fetch_args['offset'] = $offset;
            $raw_data_batch = $this->fetch_data_batch($data_source_name, $current_fetch_args);

            if ($raw_data_batch === null) {
                Logger::error(sprintf('[%s] Error fetching data batch for source \'%s\'. Halting processing for this source.', $this->get_verifier_name(), $data_source_name));
                $has_more_data = false;
                break;
            }

            if (empty($raw_data_batch)) {
                $has_more_data = false;
                break;
            }

            $total_fetched_from_source += count($raw_data_batch);
            $all_items_to_insert_for_batch = [];

            foreach ($raw_data_batch as $raw_item) {
                // Check if we've already reached the item limit for this source
                if ($total_extracted_for_index >= $max_items_to_insert_from_this_source) {
                    break;
                }

                // Check for scan stop request periodically during item processing
                if ($this->is_scan_stop_requested()) {
                    Logger::info(sprintf('[%s] Scan stop request detected during item processing, stopping.', $this->get_verifier_name()));
                    $has_more_data = false;
                    break; // Break out of foreach loop, will exit while loop due to $has_more_data = false
                }

                $items_for_current_record = $this->extract_data_for_index($raw_item, $data_source_name, $current_fetch_args);

                if ($items_for_current_record === null) {
                    continue;
                }

                foreach ($items_for_current_record as $single_item_for_index) {
                    // Check limit again before processing each individual item
                    if ($total_extracted_for_index >= $max_items_to_insert_from_this_source) {
                        break 2; // Break out of both foreach loops
                    }

                    if (empty($single_item_for_index) || !is_array($single_item_for_index)) {
                        continue;
                    }

                    if ($this->should_skip_indexing_item($raw_item, $single_item_for_index)) {
                        $total_skipped_by_validator++;
                        continue;
                    }

                    $all_items_to_insert_for_batch[] = $single_item_for_index;
                    $total_extracted_for_index++;
                }
            }

            if (!empty($all_items_to_insert_for_batch)) {
                $inserted_this_batch = $this->insert_batch_into_index($all_items_to_insert_for_batch, $data_source_name);
                $total_inserted_into_index += $inserted_this_batch;
            }

            $offset += count($raw_data_batch);
            $batches_processed_for_source++;

            if ($total_inserted_into_index >= $max_items_to_insert_from_this_source) {
                $has_more_data = false;
            }
        }

        return [
            'fetched' => $total_fetched_from_source,
            'extracted' => $total_extracted_for_index,
            'inserted' => $total_inserted_into_index,
            'skipped_by_validation' => $total_skipped_by_validator,
            'batches' => $batches_processed_for_source,
        ];
    }

    // Abstract method for subclasses to define their data source configurations
    abstract protected function get_data_sources_config(): array;

    // Abstract method for subclasses to fetch a batch of data
    abstract protected function fetch_data_batch(string $data_source_name, array $args): ?array;

    /**
     * Abstract method for subclasses to extract structured data for the index.
     *
     * Given an item from fetch_data_batch, this method should return an array of
     * structured arrays, where each sub-array represents a row to be inserted
     * into the index. Returns null or an empty array if the item yields no indexable data.
     *
     * @param mixed  $item The item fetched by fetch_data_batch (e.g., a post object, a meta row).
     * @param string $data_source_name The name of the data source being processed.
     * @param array  $fetch_args The arguments passed to fetch_data_batch for context.
     * @return ?array<array<string, mixed>> An array of associative arrays for index insertion, or null/empty.
     */
    abstract protected function extract_data_for_index($item, string $data_source_name, array $fetch_args): ?array;

    // Abstract method for subclasses to insert a batch of structured items into their index
    abstract protected function insert_batch_into_index(array $items_to_insert, string $data_source_name): int;

    // --- Concrete Helper Methods ---

    /**
     * Gets the name of the verifier class for logging.
     *
     * @return string Verifier class name.
     */
    final protected function get_verifier_name(): string {
        // Use late static binding to get the actual subclass name
        return get_called_class();
    }

    /**
     * Truncates the verifier's index table.
     *
     * @return bool True on success, false on failure.
     */
    final protected function truncate_index_table(): bool {
        Logger::debug("Truncating index table: {$this->index_table_name}");
        if (empty($this->index_table_name)) {
            return false;
        }

        try {
            Database_Manager::truncate_table($this->index_table_name);
            return true;
        } catch (\LogicException $e) {
            return false;
        }
    }

    /**
     * Inserts multiple records into the verifier's index table using a single INSERT statement.
     *
     * @param array $records An array of associative arrays, where each inner array represents a row to insert.
     *                       Keys must match the column names specified in $columns.
     * @param array $columns An array of column names in the order they appear in the $formats and records.
     * @param array $formats An array of wpdb prepare formats (e.g., '%d', '%s') corresponding to the columns.
     * @return int The number of rows inserted, or 0 on failure or if $records is empty.
     */
    protected function batch_insert(array $records, array $columns, array $formats): int {
        if (empty($records)) {
            return 0;
        }

        if (empty($this->index_table_name)) {
            return 0;
        }

        $verifier_name = $this->get_verifier_name();
        $inserted_count = 0;
        $values = [];
        $place_holders = [];

        // Ensure columns and formats match
        if (count($columns) !== count($formats)) {
            return 0;
        }

        // Build the structure for a multi-row insert
        $query = "INSERT INTO {$this->index_table_name} (" . implode(',', $columns) . ") VALUES ";

        // Create placeholders for a single row (e.g., '(%d, %s, %s)')
        $row_placeholder = '(' . implode(', ', $formats) . ')';

        foreach ($records as $record) {
            // Ensure the record has all the required columns
            $current_values = [];
            foreach ($columns as $column) {
                if (!array_key_exists($column, $record)) {
                    // Skip this record entirely
                    $current_values = null;
                    break;
                }
                $current_values[] = $record[$column];
            }

            if ($current_values !== null) {
                $values = array_merge($values, $current_values);
                $place_holders[] = $row_placeholder;
            }
        }

        if (empty($values)) {
            return 0;
        }

        // Complete the query
        $query .= implode(', ', $place_holders);

        // Prepare and execute
        try {
            $prepared_query = $this->wpdb->prepare($query, $values);
            if ($prepared_query) {
                // Suppress errors temporarily to catch potential db errors gracefully
                $this->wpdb->suppress_errors(true);
                $inserted = $this->wpdb->query($prepared_query);
                $this->wpdb->suppress_errors(false);

                if ($inserted === false) {
                    return 0; // Indicate failure
                } else {
                    $inserted_count = $inserted;
                }
            } else {
                return 0;
            }
        } catch (\Exception $e) {
            $this->wpdb->suppress_errors(false); // Ensure errors are re-enabled
            return 0;
        }

        return $inserted_count;
    }

    /**
     * Get the fully qualified index table name for this verifier.
     *
     * @return string The index table name, including the WordPress prefix.
     */
    public function get_index_table_name(): string {
        return $this->index_table_name;
    }
}
