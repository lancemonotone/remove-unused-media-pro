<?php

/**
 * Index Validation Interface
 *
 * Defines the contract for classes that validate whether items should be
 * excluded from verifier indexing based on custom logic.
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Scanner
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Scanner;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Interface Index_Validation_Interface
 * 
 * Provides a standardized way for validators to determine if an item
 * should be excluded from a verifier's index table.
 */
interface Index_Validation_Interface {

    /**
     * Determine if an item should be excluded from the verifier's index.
     *
     * @param mixed  $raw_item_from_db      The raw item data from the verifier's query.
     * @param array  $extracted_index_data  The extracted index data (attachment_id, object_id, etc.).
     * @param string $verifier_slug         The slug of the verifier calling this method.
     * @param \wpdb  $wpdb                  WordPress database object.
     * @return bool True if the item should be excluded from indexing, false otherwise.
     */
    public function should_exclude_from_index($raw_item_from_db, array $extracted_index_data, string $verifier_slug, \wpdb $wpdb): bool;
}
