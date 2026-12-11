<?php

/**
 * Search and pagination helpers for the Scan Results page.
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Results
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Results;

use RemoveUnusedMediaPro\Data;
use RemoveUnusedMediaPro\Util;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Filters and paginates unused media items for the results table.
 */
class Results_Search {

    /** @var int[] */
    public const ALLOWED_PER_PAGE = [100, 500, 1000];

    public const DEFAULT_PER_PAGE = 100;

    /**
     * Load all unused items from transient or database fallback.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_unused_items(): array {
        $transient_key = 'remove_unused_media_pro_scan_results';
        $results_from_transient = get_transient($transient_key);

        if ($results_from_transient && isset($results_from_transient['unused']) && is_array($results_from_transient['unused'])) {
            return $results_from_transient['unused'];
        }

        $results_raw = Data::get_unused_media_data();
        if ($results_raw && isset($results_raw['items']) && is_array($results_raw['items'])) {
            return $results_raw['items'];
        }

        return [];
    }

    /**
     * Filter items by search term (title, filename, alt text, or exact ID).
     *
     * @param array<int, array<string, mixed>> $items
     * @param string                           $search
     * @return array<int, array<string, mixed>>
     */
    public static function filter_items(array $items, string $search): array {
        $search = trim($search);
        if ($search === '') {
            return $items;
        }

        return array_values(array_filter($items, static function (array $item) use ($search): bool {
            return self::item_matches_search($item, $search);
        }));
    }

    /**
     * @param array<string, mixed> $item
     */
    public static function item_matches_search(array $item, string $search): bool {
        $search = trim($search);
        if ($search === '') {
            return true;
        }

        if (ctype_digit($search) && (int) $search === (int) ($item['id'] ?? 0)) {
            return true;
        }

        $haystacks = [
            (string) ($item['title'] ?? ''),
            (string) ($item['filename'] ?? ''),
            (string) ($item['alt_text'] ?? ''),
        ];

        foreach ($haystacks as $haystack) {
            if ($haystack !== '' && stripos($haystack, $search) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Search, paginate, and format items for AJAX or API responses.
     *
     * @param array<string, mixed> $args Keys: search, paged, per_page.
     * @return array<string, mixed>
     */
    public static function search(array $args): array {
        $search = isset($args['search']) ? sanitize_text_field((string) $args['search']) : '';
        $per_page = isset($args['per_page']) ? (int) $args['per_page'] : self::DEFAULT_PER_PAGE;
        if (! in_array($per_page, self::ALLOWED_PER_PAGE, true)) {
            $per_page = self::DEFAULT_PER_PAGE;
        }

        $all_items = self::get_unused_items();
        $total_unfiltered = count($all_items);
        $filtered_items = self::filter_items($all_items, $search);
        $filtered_count = count($filtered_items);

        $total_pages = $filtered_count > 0 ? (int) ceil($filtered_count / $per_page) : 1;
        $current_page = isset($args['paged']) ? max(1, (int) $args['paged']) : 1;
        $current_page = min($current_page, max(1, $total_pages));

        $offset = ($current_page - 1) * $per_page;
        $page_items = array_slice($filtered_items, $offset, $per_page);

        $move_to_trash = ! empty(Util::get_settings()['move_to_trash']);
        $formatted_items = array_map(
            static fn(array $item): array => self::format_item_for_display($item, $move_to_trash),
            $page_items
        );

        return [
            'items'              => $formatted_items,
            'total'              => $filtered_count,
            'total_unfiltered'   => $total_unfiltered,
            'total_pages'        => $total_pages,
            'current_page'       => $current_page,
            'per_page'           => $per_page,
            'search'             => $search,
            'is_searching'       => $search !== '',
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public static function format_item_for_display(array $item, bool $move_to_trash): array {
        $dimensions_text = '—';
        if (
            ! empty($item['dimensions']['width'])
            && ! empty($item['dimensions']['height'])
        ) {
            $dimensions_text = $item['dimensions']['width'] . ' × ' . $item['dimensions']['height'];
        }

        $attachment_id = (int) ($item['id'] ?? 0);

        return [
            'id'               => $attachment_id,
            'title'            => $item['title'] ? (string) $item['title'] : __('(No title)', 'remove-unused-media-pro'),
            'filename'         => (string) ($item['filename'] ?? ''),
            'thumbnail'        => (string) ($item['thumbnail'] ?? ''),
            'dimensions'       => $dimensions_text,
            'size_formatted'   => Util::format_file_size((int) ($item['total_size'] ?? 0)),
            'date_formatted'   => ! empty($item['date'])
                ? date_i18n(get_option('date_format'), strtotime((string) $item['date']))
                : '',
            'url'              => (string) ($item['url'] ?? ''),
            'edit_url'         => admin_url('upload.php?item=' . $attachment_id),
            'delete_label'     => $move_to_trash
                ? __('Move to Trash', 'remove-unused-media-pro')
                : __('Delete', 'remove-unused-media-pro'),
            'view_label'       => __('View', 'remove-unused-media-pro'),
        ];
    }
}
