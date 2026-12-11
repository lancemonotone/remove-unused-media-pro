<?php

/**
 * Scan Results AJAX Handler Class
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Results
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Results;

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Admin\Cleaner;
use WP_Error;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Handles AJAX requests related to the Scan Results page actions.
 */
class ResultsHandler {

    /**
     * Constructor.
     */
    public function __construct() {
        // Hooks are registered via the register_ajax_hooks method called from the Loader
    }

    /**
     * Register AJAX hooks for the scan results actions.
     */
    public function register_ajax_hooks(): void {
        add_action('wp_ajax_rump_delete_media', [$this, 'handle_delete_unused_media']);
        add_action('wp_ajax_rump_delete_single_media', [$this, 'handle_delete_single_media']);
        add_action('wp_ajax_rump_search_unused_media', [$this, 'handle_search_unused_media']);
    }

    /**
     * Shared AJAX validation (nonce, permissions).
     *
     * @param string $nonce_action The expected nonce action name.
     * @return bool|WP_Error True if validation passes, WP_Error otherwise.
     */
    private function validate_ajax_request(string $nonce_action = 'rump_nonce'): bool|WP_Error {
        // Permission Check
        if (!Util::current_user_can_manage()) {
            return new WP_Error('permission_denied', __('You do not have sufficient permissions.', 'remove-unused-media-pro'));
        }

        // Nonce Check
        $nonce = $_POST['nonce'] ?? '';
        if (empty($nonce) || !wp_verify_nonce(sanitize_text_field($nonce), $nonce_action)) {
            return new WP_Error('nonce_invalid', __('Security check failed.', 'remove-unused-media-pro'));
        }

        return true;
    }

    /**
     * Handle AJAX request to delete multiple unused media items (bulk action).
     */
    public function handle_delete_unused_media(): void {
        $validation = $this->validate_ajax_request('rump_delete_media');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        // 1. Get attachment_ids[] from $_POST
        $attachment_ids = isset($_POST['attachment_ids']) && is_array($_POST['attachment_ids']) ? $_POST['attachment_ids'] : [];

        // 2. Sanitize IDs
        $attachment_ids = array_map('intval', $attachment_ids);
        $attachment_ids = array_filter($attachment_ids); // Remove any zeros or invalid entries

        // 3. Check if IDs array is empty
        if (empty($attachment_ids)) {
            wp_send_json_error(['message' => __('No items selected for deletion.', 'remove-unused-media-pro'), 'code' => 'no_items_selected']);
            return;
        }

        // 4. Get pagination parameters for smart redirect calculation
        $current_page = isset($_POST['current_page']) ? max(1, intval($_POST['current_page'])) : 1;
        $per_page = isset($_POST['per_page']) ? max(1, intval($_POST['per_page'])) : 100;

        // 5. Add filter to modify the response with pagination data
        add_filter('rump_delete_response_data', function ($response_data) use ($current_page, $per_page, $attachment_ids) {
            return $this->add_pagination_to_response($response_data, $current_page, $per_page, count($attachment_ids));
        });

        try {
            // 6. Call Cleaner - This method handles sending the JSON response and dying.
            $cleaner = Cleaner::get_instance();
            $cleaner->delete_unused_media($attachment_ids);
        } catch (\Exception $e) {
            // Catch potential exceptions *before* Cleaner sends response (e.g., instantiation)
            wp_send_json_error(['message' => __('An unexpected error occurred before processing deletion.', 'remove-unused-media-pro'), 'code' => 'bulk_delete_setup_exception']);
        }
    }

    /**
     * Add pagination information to the response data
     *
     * @param array $response_data The original response data from Cleaner
     * @param int $current_page The current page number
     * @param int $per_page Items per page
     * @param int $items_being_deleted Number of items being deleted
     * @return array Modified response data with pagination info
     */
    private function add_pagination_to_response(array $response_data, int $current_page, int $per_page, int $items_being_deleted): array {
        // Get current scan results to calculate remaining items
        $results = get_transient('remove_unused_media_pro_scan_results');
        if (!$results || !isset($results['unused'])) {
            // If no results, default to page 1
            $response_data['redirect_page'] = 1;
            return $response_data;
        }

        $total_items_before = count($results['unused']);
        $items_deleted = $response_data['deleted'] ?? 0;
        $total_items_after = $total_items_before - $items_deleted;

        // Calculate the appropriate page to redirect to
        $redirect_page = $this->calculate_redirect_page($current_page, $per_page, $total_items_after, $items_being_deleted);

        $response_data['redirect_page'] = $redirect_page;
        $response_data['total_items_remaining'] = $total_items_after;

        return $response_data;
    }

    /**
     * Calculate which page to redirect to after deletion
     *
     * @param int $current_page Current page number
     * @param int $per_page Items per page
     * @param int $total_items_after Total items remaining after deletion
     * @param int $items_being_deleted Number of items being deleted from current page
     * @return int Page number to redirect to
     */
    private function calculate_redirect_page(int $current_page, int $per_page, int $total_items_after, int $items_being_deleted): int {
        if ($total_items_after === 0) {
            // No items left, go to page 1 (which will show empty state)
            return 1;
        }

        $total_pages_after = ceil($total_items_after / $per_page);

        // If current page is still valid after deletion, stay on it
        if ($current_page <= $total_pages_after) {
            return $current_page;
        }

        // If current page would be empty, go to the last available page
        return max(1, $total_pages_after);
    }

    /**
     * Handle AJAX request to delete a single unused media item.
     */
    public function handle_delete_single_media(): void {
        $validation = $this->validate_ajax_request('rump_delete_media');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        // 1. Get attachment_id from $_POST
        if (!isset($_POST['attachment_id'])) {
            wp_send_json_error(['message' => __('Missing attachment ID.', 'remove-unused-media-pro'), 'code' => 'missing_id']);
            return;
        }

        // 2. Sanitize ID
        $attachment_id = intval($_POST['attachment_id']);
        if ($attachment_id <= 0) {
            wp_send_json_error(['message' => __('Invalid attachment ID.', 'remove-unused-media-pro'), 'code' => 'invalid_id']);
            return;
        }

        // 3. Get pagination parameters for smart redirect calculation
        $current_page = isset($_POST['current_page']) ? max(1, intval($_POST['current_page'])) : 1;
        $per_page = isset($_POST['per_page']) ? max(1, intval($_POST['per_page'])) : 100;

        // 4. Add filter to modify the response with pagination data for single delete
        add_filter('rump_delete_single_response_data', function ($response_data) use ($current_page, $per_page) {
            return $this->add_pagination_to_response($response_data, $current_page, $per_page, 1);
        });

        try {
            // 5. Call Cleaner - This method handles sending the JSON response and dying.
            $cleaner = Cleaner::get_instance();
            $cleaner->delete_single_media($attachment_id);
        } catch (\Exception $e) {
            // Catch potential exceptions *before* Cleaner sends response (e.g., instantiation)
            wp_send_json_error(['message' => __('An unexpected error occurred before processing deletion.', 'remove-unused-media-pro'), 'code' => 'single_delete_setup_exception']);
        }
    }

    /**
     * Handle AJAX request to search unused media across all paginated results.
     */
    public function handle_search_unused_media(): void {
        $validation = $this->validate_ajax_request('rump_search_results');
        if (is_wp_error($validation)) {
            wp_send_json_error(['message' => $validation->get_error_message(), 'code' => $validation->get_error_code()]);
            return;
        }

        $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash((string) $_POST['search'])) : '';
        $paged = isset($_POST['paged']) ? max(1, (int) $_POST['paged']) : 1;
        $per_page = isset($_POST['per_page']) ? (int) $_POST['per_page'] : Results_Search::DEFAULT_PER_PAGE;

        $result = Results_Search::search([
            'search'   => $search,
            'paged'    => $paged,
            'per_page' => $per_page,
        ]);

        wp_send_json_success($result);
    }
}
