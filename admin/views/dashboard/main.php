<?php

/**
 * Dashboard view.
 *
 * @package    RemoveUnusedMediaPro
 * @var array $view_data Data prepared by Admin::display_dashboard_page()
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use RemoveUnusedMediaPro\Util; // Keep Util for formatting

// Extract variables from view_data for easier access
$display_mode = $view_data['display_mode'] ?? 'no_data';
$status_message = $view_data['status_message'] ?? '';
$stats_data = $view_data['stats_data'] ?? null;
$scan_progress_data = $view_data['scan_progress_data'] ?? null;
$is_scanning = $view_data['is_scanning'] ?? false;
$total_attachments = $view_data['total_attachments'] ?? 0;
$batch_size = $view_data['batch_size'] ?? 100; // Default batch size if not provided

?>

<div class="wrap rump-dashboard">
    <h1><?php echo esc_html__('Remove Unused Media Pro', 'remove-unused-media-pro'); ?></h1>

    <?php
    // Display general status message if scan failed or no data
    if (in_array($display_mode, ['error', 'no_data']) && !empty($status_message)):
    ?>
        <div class="rump-card rump-notice-<?php echo ($display_mode === 'error') ? 'error' : 'info'; ?>">
            <p><?php echo wp_kses_post($status_message); // Use wp_kses_post for potential HTML in messages 
                ?></p>
        </div>
    <?php endif; ?>

    <div class="rump-dashboard-top">
        <div class="rump-card rump-stats-card">
            <h2><?php echo esc_html__('Media Library Statistics', 'remove-unused-media-pro'); ?></h2>
            <div class="rump-stats-grid">
                <div class="rump-stat">
                    <!-- Total Images -->
                    <span id="rump-stats-total-images" class="rump-stat-number"><?php echo esc_html($total_attachments); ?></span>
                    <span class="rump-stat-label"><?php echo esc_html__('Total Images', 'remove-unused-media-pro'); ?></span>
                </div>

                <?php
                // Display stats only if mode is 'show_stats' and data is available
                if ($display_mode === 'show_stats' && $stats_data):
                    // Helper to display count or '?' if null (similar to breakdown view)
                    $display_count = function ($key) use ($stats_data) {
                        // Check if the key exists and is not null
                        if (isset($stats_data[$key]) && $stats_data[$key] !== null) {
                            // Specific formatting for file size
                            if ($key === 'unused_size') {
                                return esc_html(Util::format_file_size($stats_data[$key]));
                            }
                            // Standard number format for counts
                            return esc_html(number_format_i18n($stats_data[$key]));
                        }
                        return '?'; // Return '?' if key doesn't exist or value is null
                    };
                ?>
                    <div class="rump-stat">
                        <!-- Unused Images -->
                        <span id="rump-stats-unused-count" class="rump-stat-number"><?php echo $display_count('unused'); ?></span>
                        <span class="rump-stat-label"><?php echo esc_html__('Unused Images (Last Scan)', 'remove-unused-media-pro'); ?></span>
                    </div>
                    <div class="rump-stat">
                        <!-- Potential Savings -->
                        <span id="rump-stats-potential-savings" class="rump-stat-number"><?php echo $display_count('unused_size'); ?></span>
                        <span class="rump-stat-label"><?php echo esc_html__('Potential Savings (Last Scan)', 'remove-unused-media-pro'); ?></span>
                    </div>
                <?php elseif ($display_mode !== 'in_progress'): // Show placeholders if not scanning and no stats 
                ?>
                    <div class="rump-stat">
                        <span id="rump-stats-unused-count" class="rump-stat-number">-</span>
                        <span class="rump-stat-label"><?php echo esc_html__('Unused Images', 'remove-unused-media-pro'); ?></span>
                    </div>
                    <div class="rump-stat">
                        <span id="rump-stats-potential-savings" class="rump-stat-number">-</span>
                        <span class="rump-stat-label"><?php echo esc_html__('Potential Savings', 'remove-unused-media-pro'); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="rump-stats-actions">
                <?php if ($display_mode === 'show_stats' && $stats_data && isset($stats_data['last_calculated_at'])): ?>
                    <p class="description rump-last-scan-time">
                        <?php printf(
                            esc_html__('Stats from scan completed %s ago.', 'remove-unused-media-pro'),
                            '<strong>' . esc_html(human_time_diff($stats_data['last_calculated_at'], current_time('timestamp'))) . '</strong>'
                        );
                        ?>
                    </p>
                <?php endif; ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=remove-unused-media-pro-breakdown')); ?>" class="button">
                    <?php echo esc_html__('View Detailed Breakdown', 'remove-unused-media-pro'); ?>
                </a>
                <p class="description">
                    <?php echo esc_html__('See usage stats including post types, taxonomies, widgets, and more.', 'remove-unused-media-pro'); ?>
                </p>
            </div>
        </div>

        <div class="rump-card rump-scan-card">
            <h2><?php echo esc_html__('Scan Control', 'remove-unused-media-pro'); ?></h2>

            <div id="rump-scan-progress-container" class="rump-scan-status" style="display: <?php echo $is_scanning ? 'block' : 'none'; ?>;">
                <?php
                $progress_text = __('Initializing scan...', 'remove-unused-media-pro');
                $progress_perc = 0;
                if ($is_scanning && $scan_progress_data) {
                    $processed = $scan_progress_data['processed'] ?? 0;
                    $total = $scan_progress_data['total'] ?? 0;
                    $progress_perc = $total > 0 ? round(($processed / $total) * 100) : 0;
                    $progress_text = sprintf(
                        __('Scan in progress: %1$d%% (%2$d/%3$d)', 'remove-unused-media-pro'),
                        $progress_perc,
                        number_format_i18n($processed),
                        number_format_i18n($total)
                    );
                    if (!empty($scan_progress_data['human_duration'])) {
                        $progress_text .= ' - ' . __('Elapsed:', 'remove-unused-media-pro') . ' ' . esc_html($scan_progress_data['human_duration']);
                    }
                    if (!empty($scan_progress_data['error_count'])) {
                        // translators: %d is the number of errors.
                        $progress_text .= ' (' . sprintf(esc_html__('%d errors', 'remove-unused-media-pro'), (int) $scan_progress_data['error_count']) . ')';
                    }
                }
                ?>
                <p class="rump-progress-text"><?php echo esc_html($progress_text); ?></p>
                <div class="rump-progress">
                    <div class="rump-progress-bar" style="width: <?php echo esc_attr($progress_perc); ?>%" aria-valuenow="<?php echo esc_attr($progress_perc); ?>"></div>
                </div>
                <p class="rump-scan-details"></p> <?php // JS might populate this 
                                                    ?>
            </div>

            <form id="rump-scan-form" method="post">
                <?php // Nonce for scan actions will be added via JS 
                ?>
                <button type="button" id="rump-start-scan" class="button button-primary rump-button rump-button-scan" style="display: <?php echo $is_scanning ? 'none' : 'inline-block'; ?>;">
                    <?php esc_html_e('Start New Scan', 'remove-unused-media-pro'); ?>
                </button>

                <button type="button" id="rump-stop-scan-button" class="button rump-button" style="display: <?php echo $is_scanning ? 'inline-block' : 'none'; ?>;">
                    <?php esc_html_e('Stop Scan', 'remove-unused-media-pro'); ?>
                </button>

                <input type="hidden" name="batch_size" value="<?php echo esc_attr($batch_size); ?>">
            </form>

            <?php
            // Show link to results page if stats are available and we are not scanning
            if ($display_mode === 'show_stats' && $stats_data && !$is_scanning):
            ?>
                <div id="rump-view-results-button-container" class="rump-results-summary">
                    <hr>
                    <p>
                        <?php printf(
                            esc_html__('Last scan found %s unused images (%s).', 'remove-unused-media-pro'),
                            '<strong>' . $display_count('unused') . '</strong>',
                            '<strong>' . $display_count('unused_size') . '</strong>'
                        );
                        ?>
                    </p>
                    <p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=remove-unused-media-pro-results')); ?>" class="button">
                            <?php echo esc_html__('View/Delete Unused Media', 'remove-unused-media-pro'); ?>
                        </a>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="rump-card rump-help-card">
        <h2><?php echo esc_html__('How it Works', 'remove-unused-media-pro'); ?></h2>
        <div class="rump-help-content">
            <p>
                <?php echo esc_html__('Remove Unused Media Pro helps you identify and safely delete media files that are not being used anywhere on your site (posts, pages, galleries, custom fields, widgets, etc.). The plugin performs a thorough scan of your content to ensure only truly unused files are flagged.', 'remove-unused-media-pro'); ?>
            </p>
            <!-- Keep existing help content -->
            <h3><?php echo esc_html__('The scan checks for images used in:', 'remove-unused-media-pro'); ?></h3>
            <ul>
                <li><?php echo esc_html__('Post and page content', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Featured images', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Galleries (standard WordPress)', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Custom fields (Meta Box, ACF, etc.)', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Site logos & icons', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Category and taxonomy images', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Widgets', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Menu items', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('WooCommerce Products', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('And more via developer filters...', 'remove-unused-media-pro'); ?></li>
            </ul>

            <h3><?php echo esc_html__('Safety Features:', 'remove-unused-media-pro'); ?></h3>
            <ul>
                <li><?php echo esc_html__('Move files to a dedicated Trash folder before permanent deletion.', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Restore files easily from the Trash.', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Optional automatic backup integration before deletion.', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Detailed logging of all scan and deletion actions.', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Exclude specific files or directories.', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('Exclude images by date range.', 'remove-unused-media-pro'); ?></li>
            </ul>

            <p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=remove-unused-media-pro-settings')); ?>" class="button">
                    <?php echo esc_html__('Configure Settings', 'remove-unused-media-pro'); ?>
                </a>
                <?php // TODO: Add actual docs link 
                ?>
            </p>
        </div>
    </div>
</div>

<?php // Add JSDoc for inline script if needed, or move to admin.js 
?>