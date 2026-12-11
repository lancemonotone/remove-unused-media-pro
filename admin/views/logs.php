<?php

/**
 * Logs view.
 *
 * @package    RemoveUnusedMediaPro
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Variables are set in Admin::display_logs_page()
?>

<div class="wrap rump-logs">
    <h1><?php echo esc_html__('Activity Logs', 'remove-unused-media-pro'); ?></h1>

    <?php settings_errors(); ?>

    <div class="rump-card">
        <div class="rump-card-header">
            <h2><?php echo esc_html__('Log Entries', 'remove-unused-media-pro'); ?></h2>
        </div>

        <!-- Top Navigation/Actions Area -->
        <div class="tablenav top">
            <div class="alignleft actions bulkactions">
                <form method="get" action="" class="rump-filter-form">
                    <input type="hidden" name="page" value="remove-unused-media-pro-logs">

                    <select name="level" id="rump-log-level-filter">
                        <option value="all" <?php selected(!isset($_GET['level']) || $_GET['level'] === 'all'); ?>><?php echo esc_html__('All Levels', 'remove-unused-media-pro'); ?></option>
                        <option value="debug" <?php selected(isset($_GET['level']) && $_GET['level'] === 'debug'); ?>><?php echo esc_html__('Debug', 'remove-unused-media-pro'); ?></option>
                        <option value="info" <?php selected(isset($_GET['level']) && $_GET['level'] === 'info'); ?>><?php echo esc_html__('Info', 'remove-unused-media-pro'); ?></option>
                        <option value="notice" <?php selected(isset($_GET['level']) && $_GET['level'] === 'notice'); ?>><?php echo esc_html__('Notice', 'remove-unused-media-pro'); ?></option>
                        <option value="warning" <?php selected(isset($_GET['level']) && $_GET['level'] === 'warning'); ?>><?php echo esc_html__('Warning', 'remove-unused-media-pro'); ?></option>
                        <option value="error" <?php selected(isset($_GET['level']) && $_GET['level'] === 'error'); ?>><?php echo esc_html__('Error', 'remove-unused-media-pro'); ?></option>
                    </select>

                    <input type="submit" class="button" value="<?php echo esc_attr__('Filter', 'remove-unused-media-pro'); ?>">

                    <a href="javascript:void(0);" id="rump-clear-logs" class="button">
                        <?php echo esc_html__('Clear Logs', 'remove-unused-media-pro'); ?>
                    </a>
                </form>
            </div>
            <br class="clear">
        </div>

        <?php if (empty($logs)): ?>
            <p><?php echo esc_html__('No logs found.', 'remove-unused-media-pro'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped rump-logs-table">
                <thead>
                    <tr>
                        <th class="column-time"><?php echo esc_html__('Time', 'remove-unused-media-pro'); ?></th>
                        <th class="column-level"><?php echo esc_html__('Level', 'remove-unused-media-pro'); ?></th>
                        <th class="column-message"><?php echo esc_html__('Message', 'remove-unused-media-pro'); ?></th>
                        <th class="column-attachment"><?php echo esc_html__('Attachment', 'remove-unused-media-pro'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr data-level="<?php echo esc_attr($log['level']); ?>">
                            <td class="column-time">
                                <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($log['time']))); ?>
                            </td>
                            <td class="column-level">
                                <span class="rump-log-level rump-log-level-<?php echo esc_attr($log['level']); ?>">
                                    <?php echo esc_html(ucfirst($log['level'])); ?>
                                </span>
                            </td>
                            <td class="column-message">
                                <?php echo esc_html($log['message']); ?>
                            </td>
                            <td class="column-attachment">
                                <?php
                                if (!empty($log['attachment_id'])):
                                    $attachment_title = get_the_title($log['attachment_id']);
                                    if ($attachment_title):
                                ?>
                                        <a href="<?php echo esc_url(admin_url('upload.php?item=' . $log['attachment_id'])); ?>" target="_blank">
                                            <?php echo esc_html($attachment_title); ?>
                                            <span class="rump-attachment-id">(<?php echo esc_html($log['attachment_id']); ?>)</span>
                                        </a>
                                <?php
                                    else:
                                        echo esc_html($log['attachment_id']);
                                    endif;
                                else:
                                    echo '—';
                                endif;
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th class="column-time"><?php echo esc_html__('Time', 'remove-unused-media-pro'); ?></th>
                        <th class="column-level"><?php echo esc_html__('Level', 'remove-unused-media-pro'); ?></th>
                        <th class="column-message"><?php echo esc_html__('Message', 'remove-unused-media-pro'); ?></th>
                        <th class="column-attachment"><?php echo esc_html__('Attachment', 'remove-unused-media-pro'); ?></th>
                    </tr>
                </tfoot>
            </table>

            <?php
            // Pagination
            $total_pages = ceil($total_logs / $logs_per_page);

            if ($total_pages > 1):
                // Preserve the level filter in pagination links
                $pagination_args = array(
                    'base' => add_query_arg('paged', '%#%'),
                    'format' => '',
                    'prev_text' => __('&laquo;'),
                    'next_text' => __('&raquo;'),
                    'total' => $total_pages,
                    'current' => $current_page,
                    'type' => 'array',
                );

                // Add level to pagination links if it's set
                if (isset($_GET['level']) && $_GET['level'] !== 'all') {
                    $pagination_args['add_args'] = array('level' => sanitize_text_field($_GET['level']));
                }

                $page_links = paginate_links($pagination_args);

                if ($page_links):
            ?>
                    <div class="tablenav">
                        <div class="tablenav-pages">
                            <span class="pagination-links">
                                <?php echo implode("\n", $page_links); ?>
                            </span>
                        </div>
                    </div>
            <?php
                endif;
            endif;
            ?>

        <?php endif; ?>
    </div>
</div>