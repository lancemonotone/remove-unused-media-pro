<?php

/**
 * Trash view.
 *
 * @package    RemoveUnusedMediaPro
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use RemoveUnusedMediaPro\Util;

?>

<div class="wrap rump-trash">
    <h1><?php echo esc_html__('Media Trash', 'remove-unused-media-pro'); ?></h1>

    <?php settings_errors(); ?>

    <div class="rump-trash-header rump-card">
        <div class="rump-trash-actions">
            <?php if ($total_items > 0): ?>
                <button class="button button-primary rump-empty-trash">
                    <?php echo esc_html__('Empty Trash', 'remove-unused-media-pro'); ?>
                </button>

                <div class="rump-empty-older">
                    <select class="rump-older-than">
                        <option value="7"><?php echo esc_html__('7 days', 'remove-unused-media-pro'); ?></option>
                        <option value="14"><?php echo esc_html__('14 days', 'remove-unused-media-pro'); ?></option>
                        <option value="30" selected><?php echo esc_html__('30 days', 'remove-unused-media-pro'); ?></option>
                        <option value="60"><?php echo esc_html__('60 days', 'remove-unused-media-pro'); ?></option>
                        <option value="90"><?php echo esc_html__('90 days', 'remove-unused-media-pro'); ?></option>
                    </select>
                    <button class="button rump-empty-older-than">
                        <?php echo esc_html__('Empty Items Older Than', 'remove-unused-media-pro'); ?>
                    </button>
                </div>
            <?php endif; ?>

            <div class="rump-trash-info">
                <?php if ($auto_empty_days > 0): ?>
                    <p class="description">
                        <?php echo sprintf(
                            esc_html__('Trash is automatically emptied after %d days.', 'remove-unused-media-pro'),
                            $auto_empty_days
                        ); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=remove-unused-media-pro-settings')); ?>">
                            <?php echo esc_html__('Change setting', 'remove-unused-media-pro'); ?>
                        </a>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Items per page dropdown -->
    <div class="rump-items-per-page-wrapper">
        <div class="rump-items-per-page">
            <form method="get" action="">
                <input type="hidden" name="page" value="remove-unused-media-pro-trash">
                <label for="per-page-select"><?php echo esc_html__('Items per page:', 'remove-unused-media-pro'); ?></label>
                <select name="per_page" id="per-page-select" onchange="this.form.submit()">
                    <?php foreach ($allowed_per_page as $option): ?>
                        <option value="<?php echo esc_attr($option); ?>" <?php selected($per_page, $option); ?>>
                            <?php echo esc_html($option); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
    </div>

    <!-- Top Navigation/Actions Area -->
    <?php if ($total_items > 0): ?>
        <div class="tablenav top">
            <div class="alignleft actions bulkactions">
                <select class="rump-bulk-action">
                    <option value=""><?php echo esc_html__('Bulk Actions', 'remove-unused-media-pro'); ?></option>
                    <option value="restore"><?php echo esc_html__('Restore', 'remove-unused-media-pro'); ?></option>
                    <option value="delete"><?php echo esc_html__('Delete Permanently', 'remove-unused-media-pro'); ?></option>
                </select>
                <button class="button rump-apply-bulk-action">
                    <?php echo esc_html__('Apply', 'remove-unused-media-pro'); ?>
                </button>
            </div>

            <?php if ($total_pages > 1): ?>
                <div class="tablenav-pages">
                    <span class="displaying-num">
                        <?php printf(
                            esc_html__('%d items', 'remove-unused-media-pro'),
                            $total_items
                        ); ?>
                    </span>
                    <span class="pagination-links">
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
            <?php else: ?>
                <div class="tablenav-pages one-page">
                    <span class="displaying-num">
                        <?php printf(
                            esc_html__('%d items', 'remove-unused-media-pro'),
                            $total_items
                        ); ?>
                    </span>
                </div>
            <?php endif; ?>
            <br class="clear">
        </div>
    <?php endif; ?>

    <?php if (empty($trashed_items)): ?>
        <div class="rump-no-items">
            <p><?php echo esc_html__('No items in trash.', 'remove-unused-media-pro'); ?></p>
        </div>
    <?php else: ?>
        <form id="rump-trash-form">
            <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('rump_nonce')); ?>">

            <div class="rump-results-table-wrapper">
                <table class="wp-list-table widefat fixed striped rump-results-table">
                    <thead>
                        <tr>
                            <th class="check-column">
                                <input type="checkbox" class="rump-select-all">
                            </th>
                            <th class="column-thumbnail"><?php echo esc_html__('Thumbnail', 'remove-unused-media-pro'); ?></th>
                            <th class="column-title"><?php echo esc_html__('Title', 'remove-unused-media-pro'); ?></th>
                            <th class="column-filename"><?php echo esc_html__('Filename', 'remove-unused-media-pro'); ?></th>
                            <th class="column-dimensions"><?php echo esc_html__('Dimensions', 'remove-unused-media-pro'); ?></th>
                            <th class="column-size"><?php echo esc_html__('Size', 'remove-unused-media-pro'); ?></th>
                            <th class="column-date"><?php echo esc_html__('Date Trashed', 'remove-unused-media-pro'); ?></th>
                            <th class="column-actions"><?php echo esc_html__('Actions', 'remove-unused-media-pro'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trashed_items as $item): ?>
                            <?php
                            $attachment_id = $item->attachment_id;
                            $attachment = get_post($attachment_id);
                            $thumb_url = wp_get_attachment_image_url($attachment_id, 'thumbnail');
                            $title = $item->post_title ?: sprintf(__('Attachment #%d', 'remove-unused-media-pro'), $attachment_id);
                            $trashed_date = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($item->trashed_date));
                            $days_in_trash = floor((time() - strtotime($item->trashed_date)) / DAY_IN_SECONDS);

                            // Get additional data to match scan results format
                            $file_path = get_attached_file($attachment_id);
                            $filename = $file_path ? basename($file_path) : '';
                            $metadata = wp_get_attachment_metadata($attachment_id);
                            $file_size = $file_path && file_exists($file_path) ? filesize($file_path) : 0;
                            ?>
                            <tr class="rump-trash-item" data-id="<?php echo esc_attr($attachment_id); ?>">
                                <td class="check-column">
                                    <input type="checkbox" class="rump-select-item" value="<?php echo esc_attr($attachment_id); ?>">
                                </td>
                                <td class="column-thumbnail">
                                    <?php if ($thumb_url): ?>
                                        <img src="<?php echo esc_url($thumb_url); ?>" alt="<?php echo esc_attr($title); ?>" class="rump-thumbnail">
                                    <?php else: ?>
                                        <div class="rump-no-thumbnail"></div>
                                    <?php endif; ?>
                                </td>
                                <td class="column-title">
                                    <strong>
                                        <a href="<?php echo esc_url(admin_url('upload.php?item=' . $attachment_id)); ?>" target="_blank">
                                            <?php echo esc_html($title); ?>
                                        </a>
                                    </strong>
                                    <br>
                                    <span class="rump-attachment-id">ID: <?php echo esc_html($attachment_id); ?></span>
                                </td>
                                <td class="column-filename">
                                    <?php echo esc_html($filename); ?>
                                </td>
                                <td class="column-dimensions">
                                    <?php
                                    if (!empty($metadata['width']) && !empty($metadata['height'])) {
                                        echo esc_html($metadata['width'] . ' × ' . $metadata['height']);
                                    } else {
                                        echo '—';
                                    }
                                    ?>
                                </td>
                                <td class="column-size">
                                    <?php echo esc_html(Util::format_file_size($file_size)); ?>
                                </td>
                                <td class="column-date">
                                    <?php echo esc_html($trashed_date); ?>
                                    <div class="rump-item-meta">
                                        <?php echo sprintf(_n('%d day ago', '%d days ago', $days_in_trash, 'remove-unused-media-pro'), $days_in_trash); ?>
                                    </div>
                                </td>
                                <td class="column-actions">
                                    <button class="button rump-restore-item"><?php echo esc_html__('Restore', 'remove-unused-media-pro'); ?></button>
                                    <button class="button rump-delete-item"><?php echo esc_html__('Delete Permanently', 'remove-unused-media-pro'); ?></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th class="check-column">
                                <input type="checkbox" class="rump-select-all-bottom">
                            </th>
                            <th class="column-thumbnail"><?php echo esc_html__('Thumbnail', 'remove-unused-media-pro'); ?></th>
                            <th class="column-title"><?php echo esc_html__('Title', 'remove-unused-media-pro'); ?></th>
                            <th class="column-filename"><?php echo esc_html__('Filename', 'remove-unused-media-pro'); ?></th>
                            <th class="column-dimensions"><?php echo esc_html__('Dimensions', 'remove-unused-media-pro'); ?></th>
                            <th class="column-size"><?php echo esc_html__('Size', 'remove-unused-media-pro'); ?></th>
                            <th class="column-date"><?php echo esc_html__('Date Trashed', 'remove-unused-media-pro'); ?></th>
                            <th class="column-actions"><?php echo esc_html__('Actions', 'remove-unused-media-pro'); ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </form>

        <!-- Bottom Navigation/Actions Area -->
        <?php if ($total_pages > 1 || $total_items > 0): ?>
            <div class="tablenav bottom">
                <div class="alignleft actions bulkactions">
                    <select class="rump-bulk-action">
                        <option value=""><?php echo esc_html__('Bulk Actions', 'remove-unused-media-pro'); ?></option>
                        <option value="restore"><?php echo esc_html__('Restore', 'remove-unused-media-pro'); ?></option>
                        <option value="delete"><?php echo esc_html__('Delete Permanently', 'remove-unused-media-pro'); ?></option>
                    </select>
                    <button class="button rump-apply-bulk-action">
                        <?php echo esc_html__('Apply', 'remove-unused-media-pro'); ?>
                    </button>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="tablenav-pages">
                        <span class="displaying-num">
                            <?php printf(
                                esc_html__('%d items', 'remove-unused-media-pro'),
                                $total_items
                            ); ?>
                        </span>
                        <span class="pagination-links">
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
                <?php else: ?>
                    <div class="tablenav-pages one-page">
                        <span class="displaying-num">
                            <?php printf(
                                esc_html__('%d items', 'remove-unused-media-pro'),
                                $total_items
                            ); ?>
                        </span>
                    </div>
                <?php endif; ?>
                <br class="clear">
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div id="rump-confirm-dialog" class="rump-modal" style="display: none;">
    <div class="rump-modal-content">
        <div class="rump-modal-header">
            <h3 id="rump-confirm-title" class="rump-modal-title"></h3>
            <span class="rump-modal-close">&times;</span>
        </div>
        <div class="rump-modal-content-inner">
            <p id="rump-confirm-message"></p>
        </div>
        <div class="rump-modal-footer">
            <button class="button rump-modal-cancel"><?php echo esc_html__('Cancel', 'remove-unused-media-pro'); ?></button>
            <button class="button button-primary rump-modal-confirm"><?php echo esc_html__('Confirm', 'remove-unused-media-pro'); ?></button>
        </div>
    </div>
</div>

<script>
    jQuery(document).ready(function($) {
        // Confirmation modal
        function showConfirmation(title, message, callback) {
            $('#rump-confirm-title').text(title);
            $('#rump-confirm-message').text(message);

            $('#rump-confirm-dialog').show();

            $('.rump-modal-confirm').off('click').on('click', function() {
                $('#rump-confirm-dialog').hide();
                callback();
            });

            $('.rump-modal-cancel, .rump-modal-close').off('click').on('click', function() {
                $('#rump-confirm-dialog').hide();
            });
        }

        // Select all items
        $('.rump-select-all').on('change', function() {
            $('.rump-select-item').prop('checked', $(this).prop('checked'));
        });

        // Single item restore
        $('.rump-restore-item').on('click', function() {
            var $row = $(this).closest('.rump-trash-item');
            var id = $row.data('id');
            var title = $row.find('td:nth-child(3) strong').text();

            showConfirmation(
                '<?php echo esc_js(__('Restore Item', 'remove-unused-media-pro')); ?>',
                '<?php echo esc_js(__('Are you sure you want to restore this item?', 'remove-unused-media-pro')); ?>',
                function() {
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'rump_restore_from_trash',
                            nonce: rumpLocalizedData.nonces.trashAction,
                            attachment_id: id
                        },
                        success: function(response) {
                            if (response.success) {
                                $row.fadeOut(function() {
                                    $(this).remove();

                                    // Check if any items left
                                    if ($('.rump-trash-item').length === 0) {
                                        location.reload();
                                    }
                                });

                                // Show success message
                                alert(response.data.message);
                            } else {
                                alert(response.data.message || rumpLocalizedData.strings.ajaxError);
                            }
                        },
                        error: function() {
                            alert(rumpLocalizedData.strings.ajaxError);
                        }
                    });
                }
            );
        });

        // Single item delete
        $('.rump-delete-item').on('click', function() {
            var $row = $(this).closest('.rump-trash-item');
            var id = $row.data('id');
            var title = $row.find('td:nth-child(3) strong').text();

            showConfirmation(
                '<?php echo esc_js(__('Delete Permanently', 'remove-unused-media-pro')); ?>',
                '<?php echo esc_js(__('Are you sure you want to permanently delete this item? This action cannot be undone.', 'remove-unused-media-pro')); ?>',
                function() {
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'rump_delete_from_trash',
                            nonce: rumpLocalizedData.nonces.trashAction,
                            attachment_id: id
                        },
                        success: function(response) {
                            if (response.success) {
                                $row.fadeOut(function() {
                                    $(this).remove();

                                    // Check if any items left
                                    if ($('.rump-trash-item').length === 0) {
                                        location.reload();
                                    }
                                });

                                // Show success message
                                alert(response.data.message);
                            } else {
                                alert(response.data.message || rumpLocalizedData.strings.ajaxError);
                            }
                        },
                        error: function() {
                            alert(rumpLocalizedData.strings.ajaxError);
                        }
                    });
                }
            );
        });

        // Bulk actions
        $('.rump-apply-bulk-action').on('click', function() {
            var action = $('.rump-bulk-action').val();
            var $selected = $('.rump-select-item:checked');

            if (!action) {
                alert('<?php echo esc_js(__('Please select an action.', 'remove-unused-media-pro')); ?>');
                return;
            }

            if ($selected.length === 0) {
                alert('<?php echo esc_js(__('Please select at least one item.', 'remove-unused-media-pro')); ?>');
                return;
            }

            var ids = [];
            $selected.each(function() {
                ids.push($(this).val());
            });

            if (action === 'restore') {
                showConfirmation(
                    '<?php echo esc_js(__('Restore Items', 'remove-unused-media-pro')); ?>',
                    '<?php echo esc_js(__('Are you sure you want to restore the selected items?', 'remove-unused-media-pro')); ?>',
                    function() {
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'rump_restore_from_trash',
                                nonce: rumpLocalizedData.nonces.trashAction,
                                attachment_ids: ids
                            },
                            success: function(response) {
                                if (response.success) {
                                    // Remove restored items
                                    $selected.each(function() {
                                        var id = $(this).val();
                                        $('.rump-trash-item[data-id="' + id + '"]').fadeOut();
                                    });

                                    // Reload after short delay
                                    setTimeout(function() {
                                        location.reload();
                                    }, 1000);

                                    // Show success message
                                    alert(response.data.message);
                                } else {
                                    alert(response.data.message || rumpLocalizedData.strings.ajaxError);
                                }
                            },
                            error: function() {
                                alert(rumpLocalizedData.strings.ajaxError);
                            }
                        });
                    }
                );
            } else if (action === 'delete') {
                showConfirmation(
                    '<?php echo esc_js(__('Delete Permanently', 'remove-unused-media-pro')); ?>',
                    '<?php echo esc_js(__('Are you sure you want to permanently delete the selected items? This action cannot be undone.', 'remove-unused-media-pro')); ?>',
                    function() {
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'rump_delete_from_trash',
                                nonce: rumpLocalizedData.nonces.trashAction,
                                attachment_ids: ids
                            },
                            success: function(response) {
                                if (response.success) {
                                    // Remove deleted items
                                    $selected.each(function() {
                                        var id = $(this).val();
                                        $('.rump-trash-item[data-id="' + id + '"]').fadeOut();
                                    });

                                    // Reload after short delay
                                    setTimeout(function() {
                                        location.reload();
                                    }, 1000);

                                    // Show success message
                                    alert(response.data.message);
                                } else {
                                    alert(response.data.message || rumpLocalizedData.strings.ajaxError);
                                }
                            },
                            error: function() {
                                alert(rumpLocalizedData.strings.ajaxError);
                            }
                        });
                    }
                );
            }
        });

        // Empty trash
        $('.rump-empty-trash').on('click', function() {
            showConfirmation(
                '<?php echo esc_js(__('Empty Trash', 'remove-unused-media-pro')); ?>',
                '<?php echo esc_js(__('Are you sure you want to permanently delete all items in the trash? This action cannot be undone.', 'remove-unused-media-pro')); ?>',
                function() {
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'rump_empty_trash',
                            nonce: rumpLocalizedData.nonces.trashAction
                        },
                        success: function(response) {
                            if (response.success) {
                                // Reload page
                                location.reload();
                            } else {
                                alert(response.data.message || rumpLocalizedData.strings.ajaxError);
                            }
                        },
                        error: function() {
                            alert(rumpLocalizedData.strings.ajaxError);
                        }
                    });
                }
            );
        });

        // Empty older than
        $('.rump-empty-older-than').on('click', function() {
            var days = $('.rump-older-than').val();

            showConfirmation(
                '<?php echo esc_js(__('Empty Trash', 'remove-unused-media-pro')); ?>',
                '<?php echo esc_js(__('Are you sure you want to permanently delete all items older than', 'remove-unused-media-pro')); ?> ' + days + ' <?php echo esc_js(__('days? This action cannot be undone.', 'remove-unused-media-pro')); ?>',
                function() {
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'rump_empty_trash',
                            nonce: rumpLocalizedData.nonces.trashAction,
                            older_than: days
                        },
                        success: function(response) {
                            if (response.success) {
                                // Reload page
                                location.reload();
                            } else {
                                alert(response.data.message || rumpLocalizedData.strings.ajaxError);
                            }
                        },
                        error: function() {
                            alert(rumpLocalizedData.strings.ajaxError);
                        }
                    });
                }
            );
        });
    });
</script>