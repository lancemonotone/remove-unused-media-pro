<?php

/**
 * Scan results view.
 *
 * @package    RemoveUnusedMediaPro
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Data; // Needed for fallback
use RemoveUnusedMediaPro\Admin\Includes\Scanner\Results; // Assume available via $scan_results_manager

// Assume $scan_results_manager is initialized and passed to this view
// Example: $scan_results_manager = RemoveUnusedMediaPro\Plugin::instance()->get_scan_results();

// Prioritize loading from the transient
$transient_key = 'remove_unused_media_pro_scan_results';
$results_from_transient = get_transient($transient_key);

$results_items = [];
$unused_count = 0;
$total_size = 0;
$results_summary = null;
$scan_timestamp = 0;

if ($results_from_transient && isset($results_from_transient['unused']) && is_array($results_from_transient['unused'])) {
    // Use data from the transient if it's valid
    $results_items = $results_from_transient['unused'];
    $unused_count = count($results_items); // Or use $results_from_transient['count'] if consistently set
    $total_size = $results_from_transient['total_size'] ?? 0;
    foreach ($results_items as $item) { // Recalculate size just in case transient total_size is off, or ensure it's accurate when set
        $total_size += $item['total_size'] ?? 0;
    }
    $scan_timestamp = $results_from_transient['timestamp'] ?? 0;

    // Rebuild summary from transient data
    $results_summary = [
        'unused_count' => $unused_count,
        'total_size' => $total_size,
        'human_size' => Util::format_file_size($total_size),
        'timestamp' => $scan_timestamp
    ];
} else {
    // Fallback to reading from Data::get_unused_media_data() if transient is not available or invalid
    $results_raw = Data::get_unused_media_data();
    if ($results_raw && isset($results_raw['items'])) {
        $results_items = $results_raw['items'];
        $unused_count = count($results_items);
        foreach ($results_items as $item) {
            $total_size += $item['total_size'] ?? 0;
        }
        $scan_timestamp = $results_raw['timestamp'] ?? 0;
        // Create summary
        $results_summary = [
            'unused_count' => $unused_count,
            'total_size' => $total_size,
            'human_size' => Util::format_file_size($total_size),
            'timestamp' => $scan_timestamp
        ];
        // Optionally, if transient was missing, populate it now for next time (if data is good)
        if ($results_summary && $unused_count > 0) {
            $data_to_cache = [
                'unused'     => $results_items,
                'count'      => $unused_count,
                'total_size' => $total_size,
                'timestamp'  => $scan_timestamp,
                // Add other fields if they were part of the original transient structure in class-results.php
                'processed'  => $unused_count, // Assuming all items from get_unused_media_data are 'processed' initially
                'total'      => $unused_count  // And total is also this count for a fresh load
            ];
            set_transient($transient_key, $data_to_cache, DAY_IN_SECONDS);
        }
    }
}

// If no results, show message
if (!$results_summary || $unused_count === 0) {
?>
    <div class="wrap rump-results">
        <h1><?php echo esc_html__('Scan Results', 'remove-unused-media-pro'); ?></h1>
        <div class="rump-card">
            <p><?php echo esc_html__('No scan results found. Please run a scan first.', 'remove-unused-media-pro'); ?></p>
            <p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=remove-unused-media-pro')); ?>" class="button button-primary">
                    <?php echo esc_html__('Go to Dashboard', 'remove-unused-media-pro'); ?>
                </a>
            </p>
        </div>
    </div>
<?php
    return;
}

// Pagination settings
$allowed_per_page = array(100, 500, 1000);
$default_per_page = 100;

// Get pagination parameters from URL
$per_page = isset($_GET['per_page']) && in_array((int) $_GET['per_page'], $allowed_per_page)
    ? (int) $_GET['per_page']
    : $default_per_page;
$current_page = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;

// Calculate pagination
$total_pages = ceil($unused_count / $per_page);
$current_page = min($current_page, max(1, $total_pages));
$offset = ($current_page - 1) * $per_page;

// Slice the results array for the current page
$current_items = array_slice($results_items, $offset, $per_page);

// Get settings
$settings = Util::get_settings();
?>

<div class="wrap rump-results" data-total-items="<?php echo esc_attr((string) $unused_count); ?>" data-per-page="<?php echo esc_attr((string) $per_page); ?>">
    <h1><?php echo esc_html__('Scan Results', 'remove-unused-media-pro'); ?></h1>

    <div class="rump-results-summary rump-card">
        <h2><?php echo esc_html__('Summary', 'remove-unused-media-pro'); ?></h2>
        <p>
            <?php printf(
                esc_html__('Found %d unused media files (%s).', 'remove-unused-media-pro'),
                $unused_count,
                $results_summary['human_size']
            ); ?>
        </p>

        <?php if (isset($results_summary['timestamp']) && $results_summary['timestamp']): ?>
            <p>
                <?php printf(
                    esc_html__('Scan completed on %s.', 'remove-unused-media-pro'),
                    esc_html(date('Y-m-d H:i', $results_summary['timestamp']))
                ); ?>
            </p>
        <?php endif; ?>
    </div>

    <div class="rump-actions rump-card">
        <h2><?php echo esc_html__('Actions', 'remove-unused-media-pro'); ?></h2>

        <div class="rump-operation-settings">
            <div class="rump-setting-row">
                <label for="rump-move-to-trash">
                    <input type="checkbox" id="rump-move-to-trash" name="move_to_trash" <?php checked(!empty($settings['move_to_trash'])); ?>>
                    <?php echo esc_html__('Move to Trash', 'remove-unused-media-pro'); ?>
                </label>
                <p class="description">
                    <?php echo esc_html__('When checked, files will be moved to trash and can be restored from the Media Library.', 'remove-unused-media-pro'); ?>
                </p>
            </div>
            <div class="rump-setting-row">
                <label for="rump-backup-before-delete">
                    <input type="checkbox" id="rump-backup-before-delete" name="backup_before_delete" <?php checked(!empty($settings['backup_before_delete'])); ?>>
                    <?php echo esc_html__('Backup Before Delete', 'remove-unused-media-pro'); ?>
                </label>
                <p class="description">
                    <?php echo esc_html__('Create backup of files before deletion.', 'remove-unused-media-pro'); ?>
                </p>
            </div>
            <div class="rump-setting-row">
                <label for="rump-sql-backup">
                    <input type="checkbox" id="rump-sql-backup" name="sql_backup" <?php checked(!empty($settings['sql_backup'])); ?>>
                    <?php echo esc_html__('SQL Backup', 'remove-unused-media-pro'); ?>
                </label>
                <p class="description">
                    <?php echo esc_html__('Create SQL backup of database records for deleted media.', 'remove-unused-media-pro'); ?>
                </p>
            </div>
        </div>

        <div class="rump-settings-explanation">
            <h4><?php echo esc_html__('Understanding Your Safety Options:', 'remove-unused-media-pro'); ?></h4>
            <p>
                <?php echo esc_html__('Using "Move to Trash" sends files to your WordPress Media Library\'s trash. It\'s like a temporary recycle bin, and items there are often automatically deleted by WordPress after a set time (usually 30 days).', 'remove-unused-media-pro'); ?>
            </p>
            <p>
                <?php echo esc_html__('"Backup Before Delete" (for files) and "SQL Backup" (for database info) create separate, longer-lasting backups within this plugin. These are independent of the WordPress trash and give you an extra safety net, especially if items are permanently deleted from the WordPress trash or if you need to recover them much later.', 'remove-unused-media-pro'); ?>
            </p>
            <p>
                <?php echo wp_kses_post(sprintf(
                    __('<strong>For Maximum Safety:</strong> Consider enabling all three: %1$s, %2$s, and %3$s.', 'remove-unused-media-pro'),
                    '<em>' . esc_html__('Move to Trash', 'remove-unused-media-pro') . '</em>',
                    '<em>' . esc_html__('Backup Before Delete', 'remove-unused-media-pro') . '</em>',
                    '<em>' . esc_html__('SQL Backup', 'remove-unused-media-pro') . '</em>'
                )); ?>
            </p>
        </div>

        <p class="description rump-deletion-description <?php echo empty($settings['move_to_trash']) ? 'rump-warning-text' : ''; ?>">
            <?php if (!empty($settings['move_to_trash'])):
                echo esc_html__('Files will be moved to trash and can be restored from the Media Library.', 'remove-unused-media-pro');
            else:
                echo esc_html__('Warning: Files will be permanently deleted! This cannot be undone.', 'remove-unused-media-pro');
            endif; ?>
        </p>
    </div>

    <!-- Search + items per page (WordPress list-table toolbar pattern) -->
    <div class="tablenav top rump-results-toolbar">
        <div class="alignleft rump-results-search-box">
            <label for="rump-results-search" class="screen-reader-text">
                <?php echo esc_html__('Search results', 'remove-unused-media-pro'); ?>
            </label>
            <input
                type="search"
                id="rump-results-search"
                name="s"
                class="rump-results-search"
                placeholder="<?php echo esc_attr__('Search by title, filename, or ID…', 'remove-unused-media-pro'); ?>"
                autocomplete="off"
            >
        </div>
        <div class="alignright tablenav-pages rump-items-per-page">
            <form method="get" action="">
                <input type="hidden" name="page" value="remove-unused-media-pro-results">
                <label for="per-page-select"><?php echo esc_html__('Items per page:', 'remove-unused-media-pro'); ?></label>
                <select name="per_page" id="per-page-select">
                    <?php foreach ($allowed_per_page as $option): ?>
                        <option value="<?php echo esc_attr($option); ?>" <?php selected($per_page, $option); ?>>
                            <?php echo esc_html($option); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <br class="clear">
    </div>
    <p id="rump-search-status" class="rump-search-status" aria-live="polite"></p>

    <!-- Progressive Selection Banner -->
    <div id="rump-selection-banner" style="display: none;">
        <div class="rump-selection-info">
            <p>
                <span id="rump-selected-count">0</span> <?php echo esc_html__('items selected on this page.', 'remove-unused-media-pro'); ?>
                <a href="#" id="rump-select-all-items">
                    <?php echo esc_html__('Select all', 'remove-unused-media-pro'); ?> <span id="rump-total-items"><?php echo esc_html($unused_count); ?></span> <?php echo esc_html__('items?', 'remove-unused-media-pro'); ?>
                </a>
            </p>
        </div>
        <div class="rump-all-selected-info" style="display: none;">
            <p>
                <strong><?php echo esc_html__('All', 'remove-unused-media-pro'); ?> <span id="rump-all-selected-count"><?php echo esc_html($unused_count); ?></span> <?php echo esc_html__('items selected.', 'remove-unused-media-pro'); ?></strong>
                <a href="#" id="rump-clear-selection"><?php echo esc_html__('Clear selection', 'remove-unused-media-pro'); ?></a>
            </p>
        </div>
    </div>

    <!-- Top Navigation/Actions Area -->
    <div class="tablenav top">
        <div class="alignleft actions bulkactions rump-custom-bulkactions">
            <!-- Enhanced action buttons -->
            <div class="rump-action-buttons rump-action-buttons-top">
                <button id="rump-select-all" class="button">
                    <?php echo esc_html__('Select All on Page', 'remove-unused-media-pro'); ?>
                </button>
                <button id="rump-deselect-all" class="button">
                    <?php echo esc_html__('Deselect All', 'remove-unused-media-pro'); ?>
                </button>
                <button id="rump-delete-selected" class="button button-primary">
                    <span class="rump-action-text-selected">
                        <?php echo !empty($settings['move_to_trash'])
                            ? esc_html__('Move Selected to Trash', 'remove-unused-media-pro')
                            : esc_html__('Delete Selected', 'remove-unused-media-pro'); ?>
                    </span>
                </button>
                <button id="rump-delete-all" class="button button-secondary" style="display: none;">
                    <span class="rump-action-text-all">
                        <?php echo !empty($settings['move_to_trash'])
                            ? esc_html__('Move ALL to Trash', 'remove-unused-media-pro')
                            : esc_html__('Delete ALL', 'remove-unused-media-pro'); ?>
                    </span>
                </button>
            </div>
        </div>

        <?php if ($total_pages > 1): ?>
            <div class="tablenav-pages rump-tablenav-pages" data-pagination-position="top">
                <span class="displaying-num rump-displaying-num">
                    <?php printf(
                        esc_html__('%d items', 'remove-unused-media-pro'), // Use standard total count display
                        $unused_count
                    ); ?>
                </span>
                <span class="pagination-links rump-pagination-links">
                    <?php
                    echo paginate_links(array(
                        'base' => add_query_arg('paged', '%#%'),
                        'format' => '',
                        'prev_text' => __('&laquo;'),
                        'next_text' => __('&raquo;'),
                        'total' => $total_pages,
                        'current' => $current_page,
                        'add_args' => array('per_page' => $per_page)
                    ));
                    ?>
                </span>
            </div>
        <?php else:
            // Show item count even if only one page
        ?>
            <div class="tablenav-pages one-page rump-tablenav-pages" data-pagination-position="top">
                <span class="displaying-num rump-displaying-num">
                    <?php printf(
                        esc_html__('%d items', 'remove-unused-media-pro'),
                        $unused_count
                    ); ?>
                </span>
            </div>
        <?php endif; ?>
        <br class="clear">
    </div>

    <form id="rump-results-form">
        <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('rump_nonce')); ?>">

        <div class="rump-results-table-wrapper">
            <table class="wp-list-table widefat fixed striped rump-results-table">
                <thead>
                    <tr>
                        <th class="check-column">
                            <input type="checkbox" id="rump-bulk-select">
                        </th>
                        <th class="column-thumbnail"><?php echo esc_html__('Thumbnail', 'remove-unused-media-pro'); ?></th>
                        <th class="column-title"><?php echo esc_html__('Title', 'remove-unused-media-pro'); ?></th>
                        <th class="column-filename"><?php echo esc_html__('Filename', 'remove-unused-media-pro'); ?></th>
                        <th class="column-dimensions"><?php echo esc_html__('Dimensions', 'remove-unused-media-pro'); ?></th>
                        <th class="column-size"><?php echo esc_html__('Size', 'remove-unused-media-pro'); ?></th>
                        <th class="column-date"><?php echo esc_html__('Date', 'remove-unused-media-pro'); ?></th>
                        <th class="column-actions"><?php echo esc_html__('Actions', 'remove-unused-media-pro'); ?></th>
                    </tr>
                </thead>
                <tbody id="rump-results-tbody">
                    <?php foreach ($current_items as $item): ?>
                        <tr>
                            <td class="check-column">
                                <input type="checkbox" name="attachment_ids[]" value="<?php echo esc_attr($item['id']); ?>" class="rump-attachment-cb">
                            </td>
                            <td class="column-thumbnail">
                                <?php if (!empty($item['thumbnail'])): ?>
                                    <img src="<?php echo esc_url($item['thumbnail']); ?>" alt="<?php echo esc_attr($item['title']); ?>" class="rump-thumbnail">
                                <?php else: ?>
                                    <div class="rump-no-thumbnail"></div>
                                <?php endif; ?>
                            </td>
                            <td class="column-title">
                                <strong>
                                    <a href="<?php echo esc_url(admin_url('upload.php?item=' . $item['id'])); ?>" target="_blank">
                                        <?php echo esc_html($item['title'] ? $item['title'] : __('(No title)', 'remove-unused-media-pro')); ?>
                                    </a>
                                </strong>
                                <br>
                                <span class="rump-attachment-id">ID: <?php echo esc_html($item['id']); ?></span>
                            </td>
                            <td class="column-filename">
                                <?php echo esc_html($item['filename']); ?>
                            </td>
                            <td class="column-dimensions">
                                <?php
                                if (!empty($item['dimensions']) && !empty($item['dimensions']['width']) && !empty($item['dimensions']['height'])) {
                                    echo esc_html($item['dimensions']['width'] . ' × ' . $item['dimensions']['height']);
                                } else {
                                    echo '—';
                                }
                                ?>
                            </td>
                            <td class="column-size">
                                <?php echo esc_html(Util::format_file_size($item['total_size'])); ?>
                            </td>
                            <td class="column-date">
                                <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($item['date']))); ?>
                            </td>
                            <td class="column-actions">
                                <button type="button" class="button rump-delete-single" data-id="<?php echo esc_attr($item['id']); ?>">
                                    <?php echo !empty($settings['move_to_trash'])
                                        ? esc_html__('Move to Trash', 'remove-unused-media-pro')
                                        : esc_html__('Delete', 'remove-unused-media-pro'); ?>
                                </button>
                                <a href="<?php echo esc_url($item['url']); ?>" target="_blank" class="button rump-view-single">
                                    <?php echo esc_html__('View', 'remove-unused-media-pro'); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th class="check-column">
                            <input type="checkbox" id="rump-bulk-select-bottom">
                        </th>
                        <th class="column-thumbnail"><?php echo esc_html__('Thumbnail', 'remove-unused-media-pro'); ?></th>
                        <th class="column-title"><?php echo esc_html__('Title', 'remove-unused-media-pro'); ?></th>
                        <th class="column-filename"><?php echo esc_html__('Filename', 'remove-unused-media-pro'); ?></th>
                        <th class="column-dimensions"><?php echo esc_html__('Dimensions', 'remove-unused-media-pro'); ?></th>
                        <th class="column-size"><?php echo esc_html__('Size', 'remove-unused-media-pro'); ?></th>
                        <th class="column-date"><?php echo esc_html__('Date', 'remove-unused-media-pro'); ?></th>
                        <th class="column-actions"><?php echo esc_html__('Actions', 'remove-unused-media-pro'); ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </form>

    <!-- Bottom Navigation/Actions Area -->
    <?php if ($total_pages > 1 || $unused_count > 0): // Show nav if pages > 1 OR if there are items to act on 
    ?>
        <div class="tablenav bottom">
            <div class="alignleft actions bulkactions rump-custom-bulkactions">
                <!-- Bottom custom action buttons -->
                <div class="rump-action-buttons">
                    <button id="rump-select-all-bottom" class="button">
                        <?php echo esc_html__('Select All on Page', 'remove-unused-media-pro'); ?>
                    </button>
                    <button id="rump-deselect-all-bottom" class="button">
                        <?php echo esc_html__('Deselect All', 'remove-unused-media-pro'); ?>
                    </button>
                    <button id="rump-delete-selected-bottom" class="button button-primary">
                        <span class="rump-action-text-selected">
                            <?php echo !empty($settings['move_to_trash'])
                                ? esc_html__('Move Selected to Trash', 'remove-unused-media-pro')
                                : esc_html__('Delete Selected', 'remove-unused-media-pro'); ?>
                        </span>
                    </button>
                    <button id="rump-delete-all-bottom" class="button button-secondary" style="display: none;">
                        <span class="rump-action-text-all">
                            <?php echo !empty($settings['move_to_trash'])
                                ? esc_html__('Move ALL to Trash', 'remove-unused-media-pro')
                                : esc_html__('Delete ALL', 'remove-unused-media-pro'); ?>
                        </span>
                    </button>
                </div>
            </div>

            <?php if ($total_pages > 1): ?>
                <div class="tablenav-pages rump-tablenav-pages" data-pagination-position="bottom">
                    <span class="displaying-num rump-displaying-num">
                        <?php printf(
                            esc_html__('%d items', 'remove-unused-media-pro'),
                            $unused_count
                        ); ?>
                    </span>
                    <span class="pagination-links rump-pagination-links">
                        <?php
                        echo paginate_links(array(
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'prev_text' => __('&laquo;'),
                            'next_text' => __('&raquo;'),
                            'total' => $total_pages,
                            'current' => $current_page,
                            'add_args' => array('per_page' => $per_page)
                        ));
                        ?>
                    </span>
                </div>
            <?php else:
                // Show item count even if only one page
            ?>
                <div class="tablenav-pages one-page rump-tablenav-pages" data-pagination-position="bottom">
                    <span class="displaying-num rump-displaying-num">
                        <?php printf(
                            esc_html__('%d items', 'remove-unused-media-pro'),
                            $unused_count
                        ); ?>
                    </span>
                </div>
            <?php endif; ?>
            <br class="clear">
        </div>
    <?php endif; ?>

    <!-- Enhanced Confirmation Modal -->
    <div id="rump-enhanced-confirm-modal" class="rump-modal" style="display: none;">
        <div class="rump-modal-content">
            <div class="rump-modal-header">
                <h3 id="rump-confirm-title"><?php echo esc_html__('Confirm Action', 'remove-unused-media-pro'); ?></h3>
            </div>
            <div class="rump-modal-content-inner">
                <div class="rump-confirm-details">
                    <p id="rump-confirm-message"></p>
                    <div class="rump-confirm-stats">
                        <strong><?php echo esc_html__('Items to process:', 'remove-unused-media-pro'); ?></strong>
                        <span id="rump-confirm-count">0</span><br>
                        <strong><?php echo esc_html__('Total size:', 'remove-unused-media-pro'); ?></strong>
                        <span id="rump-confirm-size">0 MB</span><br>
                        <strong><?php echo esc_html__('Operation:', 'remove-unused-media-pro'); ?></strong>
                        <span id="rump-confirm-operation"><?php echo esc_html__('Delete', 'remove-unused-media-pro'); ?></span>
                    </div>
                </div>
                <div class="rump-confirm-input" style="display: none;">
                    <p><strong><?php echo esc_html__('Type "CONFIRM" to proceed:', 'remove-unused-media-pro'); ?></strong></p>
                    <input type="text" id="rump-confirm-text" placeholder="CONFIRM">
                </div>
            </div>
            <div class="rump-modal-footer">
                <button class="button button-secondary" id="rump-cancel-confirm">
                    <?php echo esc_html__('Cancel', 'remove-unused-media-pro'); ?>
                </button>
                <button class="button button-primary" id="rump-proceed-confirm" disabled>
                    <span id="rump-proceed-text"><?php echo esc_html__('Proceed', 'remove-unused-media-pro'); ?></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Progress Modal -->
    <div id="rump-progress-modal" class="rump-modal" style="display: none;">
        <div class="rump-modal-content">
            <div class="rump-modal-header">
                <h3><?php echo esc_html__('Processing Items', 'remove-unused-media-pro'); ?></h3>
            </div>
            <div class="rump-modal-content-inner">
                <div class="rump-progress">
                    <div class="rump-progress-bar" style="width: 0%"></div>
                </div>
                <p id="rump-progress-text"><?php echo esc_html__('Processing 0 of 0 items...', 'remove-unused-media-pro'); ?></p>
                <p id="rump-progress-operation"></p>
            </div>
            <div class="rump-modal-footer">
                <button class="button" id="rump-cancel-bulk"><?php echo esc_html__('Cancel', 'remove-unused-media-pro'); ?></button>
            </div>
        </div>
    </div>
</div>