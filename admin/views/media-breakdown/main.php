<?php

/**
 * Media Usage Breakdown view.
 *
 * @package    RemoveUnusedMediaPro
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use RemoveUnusedMediaPro\Data;
use RemoveUnusedMediaPro\Util;

// Check Scan State & Transient
$scan_state = get_option('rump_scan_state', []);
$stats_transient = get_transient('rump_media_usage_stats');

$display_mode = 'show_stats'; // Default: show stats from transient
$stats_data = $stats_transient; // Use transient data by default
$status_message = '';

if ($scan_state && isset($scan_state['status'])) {
    if ($scan_state['status'] === 'in_progress') {
        $display_mode = 'show_message';
        $status_message = __('Scan currently in progress. Stats will be available once completed.', 'remove-unused-media-pro');
    } elseif ($scan_state['status'] === 'error') {
        $display_mode = 'show_message';
        $error_detail = isset($scan_state['error_message']) ? esc_html($scan_state['error_message']) : __('Unknown error.', 'remove-unused-media-pro');
        $status_message = sprintf(
            __('The last scan failed: %s Please check the logs and try running a new scan.', 'remove-unused-media-pro'),
            $error_detail
        );
    }
}

// If not in progress or error, check if transient exists
if ($display_mode === 'show_stats' && $stats_transient === false) {
    $display_mode = 'show_message';
    $status_message = __('No scan data available. Please run a scan from the main dashboard.', 'remove-unused-media-pro');
    $stats_data = null; // Ensure stats data is null
}

// Format the last calculated time if stats are available
$last_calculated_text = '';
if ($display_mode === 'show_stats' && $stats_data && isset($stats_data['last_calculated_at'])) {
    $last_calculated_text = sprintf(
        esc_html__('Statistics from scan completed %s ago.', 'remove-unused-media-pro'),
        '<strong>' . esc_html(human_time_diff($stats_data['last_calculated_at'], current_time('timestamp'))) . '</strong>'
    );
}
?>

<div class="wrap rump-breakdown">
    <h1><?php echo esc_html__('Media Usage Breakdown', 'remove-unused-media-pro'); ?></h1>

    <?php
    // Display message if needed (scan in progress, failed, or no data)
    if ($display_mode === 'show_message'):
    ?>
        <div class="rump-card rump-notice-<?php echo ($scan_state && $scan_state['status'] === 'error') ? 'error' : 'info'; ?>">
            <p><?php echo $status_message; ?></p>
            <?php
            // Add a button to go back to dashboard if showing message
            $dashboard_url = admin_url('admin.php?page=remove-unused-media-pro');
            ?>
            <p><a href="<?php echo esc_url($dashboard_url); ?>" class="button"><?php echo esc_html__('Go to Dashboard/Scan', 'remove-unused-media-pro'); ?></a></p>
        </div>
    <?php
    // Otherwise, display the stats sections
    else:
    ?>

        <!-- Scan Health Status Section -->
        <div class="rump-scan-health-status rump-card">
            <?php
            // Check if scan data exists and is valid
            $data_valid = Data::verify_scan_data_exists();
            $last_scan = Data::get_last_scan_date();
            $file_system_ready = Data::check_filesystem_readiness();
            ?>

            <h3><?php _e('Scan Status', 'remove-unused-media-pro'); ?></h3>

            <table class="widefat rump-status-table">
                <tr>
                    <td><strong><?php _e('Last Scan', 'remove-unused-media-pro'); ?></strong></td>
                    <td>
                        <?php if ($last_scan): ?>
                            <span class="rump-status-good">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php echo esc_html($last_scan); ?>
                            </span>
                        <?php else: ?>
                            <span class="rump-status-error">
                                <span class="dashicons dashicons-warning"></span>
                                <?php _e('Never', 'remove-unused-media-pro'); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td><strong><?php _e('Scan Data', 'remove-unused-media-pro'); ?></strong></td>
                    <td>
                        <?php if ($data_valid): ?>
                            <span class="rump-status-good">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php _e('Valid', 'remove-unused-media-pro'); ?>
                            </span>
                        <?php else: ?>
                            <span class="rump-status-error">
                                <span class="dashicons dashicons-warning"></span>
                                <?php _e('Missing or Invalid', 'remove-unused-media-pro'); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <td><strong><?php _e('File System', 'remove-unused-media-pro'); ?></strong></td>
                    <td>
                        <?php if ($file_system_ready['success']): ?>
                            <span class="rump-status-good">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php _e('Ready', 'remove-unused-media-pro'); ?>
                            </span>
                        <?php else: ?>
                            <span class="rump-status-error">
                                <span class="dashicons dashicons-warning"></span>
                                <?php echo esc_html($file_system_ready['message']); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <?php if (!$data_valid || !$file_system_ready['success']): ?>
                <div class="rump-status-warning">
                    <p>
                        <span class="dashicons dashicons-warning"></span>
                        <?php _e('Issues detected with scan system. Please address the problems above before running a new scan.', 'remove-unused-media-pro'); ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
        <!-- END: Scan Health Status Section -->

        <?php if (!empty($last_calculated_text)) : ?>
            <div class="rump-last-updated">
                <p><?php echo $last_calculated_text; ?></p>
                <p><a href="<?php echo esc_url(admin_url('admin.php?page=remove-unused-media-pro')); ?>" class="button"><?php echo esc_html__('Start New Scan', 'remove-unused-media-pro'); ?></a></p>
            </div>
        <?php endif; ?>

        <!-- Progress indicator area (initially hidden) -->
        <div id="rump-scan-progress-container" class="rump-card rump-scan-status" style="display: none;">
            <h2><?php echo esc_html__('Scan Status', 'remove-unused-media-pro'); ?></h2>
            <div class="rump-progress">
                <div class="rump-progress-bar" style="width: 0%;"></div>
            </div>
            <p class="rump-progress-text"></p>
        </div>

        <?php
        // Hierarchical display function for taxonomies
        function display_terms_hierarchically($terms, $taxonomy, $depth = 0) {
            foreach ($terms as $term_id => $term_data) {
                $edit_link = get_edit_term_link($term_id, $taxonomy);
                $term_link = get_term_link($term_id, $taxonomy);
                $term_name = $term_data['name'];
                $count = $term_data['count'];

        ?>
                <tr>
                    <td>
                        <span style="padding-left: <?php echo $depth * 20; ?>px;">
                            <?php if ($edit_link): ?>
                                <a href="<?php echo esc_url($edit_link); ?>" title="<?php esc_attr_e('Edit Term', 'remove-unused-media-pro'); ?>">
                                    <?php echo esc_html($term_name); ?>
                                </a>
                            <?php else: ?>
                                <?php echo esc_html($term_name); ?>
                            <?php endif; ?>
                            <?php if (!is_wp_error($term_link)): ?>
                                <a href="<?php echo esc_url($term_link); ?>" target="_blank" title="<?php esc_attr_e('View Term Archive', 'remove-unused-media-pro'); ?>" class="view-link">
                                    <span class="dashicons dashicons-external"></span>
                                </a>
                            <?php endif; ?>
                        </span>
                    </td>
                    <td><?php echo esc_html($count); ?></td>
                </tr>
        <?php
                // Recursively display children
                if (!empty($term_data['children'])) {
                    display_terms_hierarchically($term_data['children'], $taxonomy, $depth + 1);
                }
            }
        }
        ?>

        <!-- START: Tabs Structure -->
        <div class="rump-tabs">
            <div class="nav-tab-wrapper">
                <button type="button" class="nav-tab nav-tab-active" data-tab="overview"><?php echo esc_html__('Overview', 'remove-unused-media-pro'); ?></button>
                <button type="button" class="nav-tab" data-tab="usage-chart"><?php echo esc_html__('Usage Chart', 'remove-unused-media-pro'); ?></button>
                <button type="button" class="nav-tab" data-tab="taxonomies"><?php echo esc_html__('Taxonomies', 'remove-unused-media-pro'); ?></button>
                <button type="button" class="nav-tab" data-tab="post-types"><?php echo esc_html__('Post Types', 'remove-unused-media-pro'); ?></button>
            </div>

            <!-- Tab 1: Overview -->
            <div class="rump-tab-content rump-tab-active" id="tab-overview">
                <div class="rump-card rump-stats-overview">
                    <h2><?php echo esc_html__('Overview', 'remove-unused-media-pro'); ?></h2>
                    <div class="rump-stats-grid">
                        <?php
                        // Helper to display count or '?' if null
                        $display_count = function ($key) use ($stats_data) {
                            return ($stats_data[$key] === null) ? '?' : esc_html($stats_data[$key]);
                        };
                        ?>
                        <div class="rump-stat">
                            <span class="rump-stat-number"><?php echo $display_count('total'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('Total Images', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="featured_images">
                            <span class="rump-stat-number"><?php echo $display_count('featured_images'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('Featured Images', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="embedded_in_content">
                            <span class="rump-stat-number"><?php echo $display_count('embedded_in_content'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('Embedded in Content', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="attached_to_content">
                            <span class="rump-stat-number"><?php echo $display_count('attached_to_content'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('Attached to Content', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="in_custom_fields">
                            <span class="rump-stat-number"><?php echo $display_count('in_custom_fields'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('In Custom Fields', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="acf_images">
                            <span class="rump-stat-number"><?php echo $display_count('acf_images'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('In ACF Fields', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="in_taxonomies">
                            <span class="rump-stat-number"><?php echo $display_count('in_taxonomies'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('In Taxonomies', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="in_widgets">
                            <span class="rump-stat-number"><?php echo $display_count('in_widgets'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('In Widgets', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="in_menus">
                            <span class="rump-stat-number"><?php echo $display_count('in_menus'); ?></span>
                            <span class="rump-stat-label"><?php echo esc_html__('In Menus', 'remove-unused-media-pro'); ?></span>
                        </div>

                        <div class="rump-stat rump-stat-clickable" data-stat-type="unused">
                            <span class="rump-stat-number"><?php echo $display_count('unused'); ?></span>
                            <span class="rump-stat-label">
                                <?php echo esc_html__('Estimated Unused', 'remove-unused-media-pro'); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="rump-card">
                    <h2><?php echo esc_html__('Notes', 'remove-unused-media-pro'); ?></h2>
                    <p><?php echo esc_html__('The statistics shown on this page are estimates based on common WordPress image usage patterns. For a more accurate assessment, run a complete scan from the dashboard.', 'remove-unused-media-pro'); ?></p>
                    <p><?php echo esc_html__('Some images may be counted in multiple categories if they are used in different locations (e.g., as a featured image and also embedded in content).', 'remove-unused-media-pro'); ?></p>
                    <p><?php echo esc_html__('Click on any statistic value to verify it by examining random samples from that category.', 'remove-unused-media-pro'); ?></p>
                </div>
            </div>

            <!-- Tab 2: Usage Chart -->
            <div class="rump-tab-content" id="tab-usage-chart">
                <div class="rump-card">
                    <h2><?php echo esc_html__('Usage Chart', 'remove-unused-media-pro'); ?></h2>
                    <div class="rump-chart-container">
                        <canvas id="rump-usage-chart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Tab 3: Taxonomies -->
            <div class="rump-tab-content" id="tab-taxonomies">
                <div class="rump-card">
                    <h2><?php echo esc_html__('Usage in Taxonomies', 'remove-unused-media-pro'); ?></h2>
                    <?php
                    // Get the detailed taxonomy data prepared by the controller/StatsCalculator
                    $detailed_tax_data = $stats_data['taxonomies_detailed'] ?? [];
                    $total_tax_count = $stats_data['in_taxonomies'] ?? 0;
                    ?>

                    <?php if ($total_tax_count > 0 && !empty($detailed_tax_data)): ?>
                        <p><?php echo sprintf(esc_html__('Total unique images used across all taxonomies: %d', 'remove-unused-media-pro'), esc_html($total_tax_count)); ?></p>

                        <?php foreach ($detailed_tax_data as $taxonomy_slug => $tax_data): ?>
                            <div class="taxonomy-section">
                                <h3>
                                    <?php echo esc_html($tax_data['name']); ?>
                                    (<?php printf(esc_html__('%d unique images', 'remove-unused-media-pro'), esc_html($tax_data['total_count'])); ?>)
                                </h3>
                                <?php if (!empty($tax_data['terms'])): ?>
                                    <table class="wp-list-table widefat fixed striped taxonomy-breakdown">
                                        <thead>
                                            <tr>
                                                <th style="width: 60%;"><?php echo esc_html__('Term', 'remove-unused-media-pro'); ?></th>
                                                <th style="width: 40%;"><?php echo esc_html__('Unique Images Used', 'remove-unused-media-pro'); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php display_terms_hierarchically($tax_data['terms'], $taxonomy_slug); // Use the existing display function
                                            ?>
                                        </tbody>
                                    </table>
                                <?php else: ?>
                                    <p><?php echo esc_html__('No specific term usage data found for this taxonomy.', 'remove-unused-media-pro'); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                    <?php elseif ($total_tax_count > 0): ?>
                        <p><?php echo sprintf(esc_html__('Total unique images used across all taxonomies: %d', 'remove-unused-media-pro'), esc_html($total_tax_count)); ?></p>
                        <p><?php echo esc_html__('Detailed breakdown by term is currently unavailable.', 'remove-unused-media-pro'); ?></p>
                    <?php else: ?>
                        <p><?php echo esc_html__('No images found being used in taxonomies.', 'remove-unused-media-pro'); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab 4: Post Types -->
            <div class="rump-tab-content" id="tab-post-types">
                <div class="rump-card">
                    <h2><?php echo esc_html__('Usage by Post Type', 'remove-unused-media-pro'); ?></h2>

                    <?php if ($stats_data && !empty($stats_data['by_post_type'])): ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead>
                                <tr>
                                    <th><?php echo esc_html__('Post Type', 'remove-unused-media-pro'); ?></th>
                                    <th><?php echo esc_html__('Featured Images', 'remove-unused-media-pro'); ?></th>
                                    <th><?php echo esc_html__('Embedded in Content', 'remove-unused-media-pro'); ?></th>
                                    <th><?php echo esc_html__('Attached to Content', 'remove-unused-media-pro'); ?></th>
                                    <th><?php echo esc_html__('Total', 'remove-unused-media-pro'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stats_data['by_post_type'] as $post_type => $data): ?>
                                    <tr>
                                        <td><?php echo esc_html($data['name'] ?? $post_type); // Use slug as fallback
                                            ?></td>
                                        <td><?php echo esc_html($data['featured_images'] ?? 0); ?></td>
                                        <td><?php echo esc_html($data['embedded_in_content'] ?? 0); ?></td>
                                        <td><?php echo esc_html($data['attached_to_content'] ?? 0); ?></td>
                                        <td><?php echo esc_html($data['total'] ?? 0); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p><?php echo esc_html__('No usage data by post type available from the last scan.', 'remove-unused-media-pro'); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <!-- END: Tabs Structure -->

    <?php endif; // End conditional display (if display_mode != 'show_message')
    ?>

    <!-- Verification Modal -->
    <?php include RUMP_ADMIN_DIR . 'views/media-breakdown/verification-modal.php'; ?>
</div>

<!-- Inline CSS for Tabs -->
<style>
    .rump-tabs {
        margin-top: 20px;
    }

    .nav-tab-wrapper button.nav-tab {
        background: transparent;
        border: 1px solid #ccc;
        border-bottom: none;
        padding: 10px 15px;
        font-size: 14px;
        line-height: 1.71428571;
        font-weight: 600;
        margin-left: 0.5em;
        margin-right: 0;
        margin-bottom: -1px;
        border-top-left-radius: 3px;
        border-top-right-radius: 3px;
        cursor: pointer;
    }

    .nav-tab-wrapper button.nav-tab-active {
        background: #fff;
        border-bottom: 1px solid #fff;
    }

    .rump-tab-content {
        display: none;
        margin-top: -1px;
        /* Align content with tab border */
        border: 1px solid #ccc;
        border-top: none;
        padding: 20px;
        background: #fff;
    }

    .rump-tab-active {
        display: block;
    }

    /* Adjust card margin inside tabs */
    .rump-tab-content .rump-card {
        margin-bottom: 0;
        /* Remove default margin if needed */
        box-shadow: none;
        /* Remove card shadow if desired inside tabs */
        border: none;
        /* Remove card border if desired inside tabs */
        padding: 0;
        /* Remove card padding if handled by tab content */
    }

    /* Add vertical spacing between cards within tab content */
    .rump-tab-content>.rump-card:not(:last-child) {
        margin-bottom: 20px;
        /* Adjust value as needed */
        /* Re-add padding and border if card styling was removed above */
        border: 1px solid #e5e5e5;
        padding: 20px;
        box-shadow: 0 1px 1px rgba(0, 0, 0, .04);
    }

    /* Style the last updated/start scan container */
    .rump-last-updated {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 15px 20px;
        background-color: #f9f9f9;
        /* Light background */
        border: 1px solid #e5e5e5;
        border-radius: 4px;
        margin-bottom: 20px;
    }

    .rump-last-updated p {
        margin: 0;
        /* Remove default paragraph margins */
    }
</style>

<!-- Inline JS for Tabs -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const tabContainer = document.querySelector('.rump-breakdown .rump-tabs');
        if (!tabContainer) return;

        const tabButtons = tabContainer.querySelectorAll('.nav-tab-wrapper .nav-tab');
        const tabContents = tabContainer.querySelectorAll('.rump-tab-content');
        const activeTabKey = 'rump_active_breakdown_tab';

        // Check for stored tab preference
        const activeTab = localStorage.getItem(activeTabKey) || 'overview';

        function activateTab(tabId) {
            tabButtons.forEach(button => {
                button.classList.toggle('nav-tab-active', button.dataset.tab === tabId);
            });

            tabContents.forEach(content => {
                content.classList.toggle('rump-tab-active', content.id === `tab-${tabId}`);
            });

            localStorage.setItem(activeTabKey, tabId);
        }

        tabButtons.forEach(button => {
            button.addEventListener('click', function() {
                activateTab(this.dataset.tab);
            });
        });

        // Activate the stored/default tab
        activateTab(activeTab);
    });
</script>