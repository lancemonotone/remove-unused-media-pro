<?php

/**
 * Backups view.
 *
 * @package    RemoveUnusedMediaPro
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use RemoveUnusedMediaPro\Util;

?>

<div class="wrap rump-backups">
    <h1><?php echo esc_html__('Backups', 'remove-unused-media-pro'); ?></h1>

    <?php settings_errors(); ?>

    <div class="rump-card">
        <p><?php echo esc_html__('This page displays all your backup sessions. Each backup contains both the original files and SQL data needed to restore media items. You can restore backups individually or delete them when no longer needed.', 'remove-unused-media-pro'); ?></p>
    </div>

    <?php if (isset($tables_exist) && !$tables_exist): ?>
        <div class="rump-card rump-error-card">
            <h2><?php echo esc_html__('Database Tables Not Found', 'remove-unused-media-pro'); ?></h2>
            <p><?php echo esc_html__('The backup system requires database tables that don\'t exist yet. This can happen if:', 'remove-unused-media-pro'); ?></p>
            <ul>
                <li><?php echo esc_html__('The plugin was recently activated for the first time', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('The tables were accidentally deleted', 'remove-unused-media-pro'); ?></li>
                <li><?php echo esc_html__('There was an error during plugin activation', 'remove-unused-media-pro'); ?></li>
            </ul>
            <p><?php echo esc_html__('Would you like to create these tables now?', 'remove-unused-media-pro'); ?></p>
            <a href="<?php echo esc_url($create_tables_url); ?>" class="button button-primary">
                <?php echo esc_html__('Create Backup Tables', 'remove-unused-media-pro'); ?>
            </a>
        </div>
    <?php else: ?>
        <div class="rump-card">
            <h2><?php echo esc_html__('Backup Sessions', 'remove-unused-media-pro'); ?></h2>

            <?php if (empty($backups)): ?>
                <p><?php echo esc_html__('No backups found. Backups are created when you delete media with the "Backup Before Delete" option enabled.', 'remove-unused-media-pro'); ?></p>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped rump-backups-table">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__('ID', 'remove-unused-media-pro'); ?></th>
                            <th><?php echo esc_html__('Date Created', 'remove-unused-media-pro'); ?></th>
                            <th><?php echo esc_html__('Files', 'remove-unused-media-pro'); ?></th>
                            <th><?php echo esc_html__('Status', 'remove-unused-media-pro'); ?></th>
                            <th><?php echo esc_html__('Actions', 'remove-unused-media-pro'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($backups as $backup):
                            $integrity = $backup_integrity[$backup->backup_id] ?? ['is_valid' => false];
                        ?>
                            <tr>
                                <td><?php echo esc_html($backup->backup_id); ?></td>
                                <td><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($backup->date_created))); ?></td>
                                <td><?php echo esc_html($backup->file_count); ?></td>
                                <td>
                                    <?php
                                    // Determine status based on backup completion and file integrity
                                    if ($backup->status === 'completed' && $integrity['is_valid']) {
                                        $status_class = 'rump-status-success';
                                        $status_text = 'COMPLETED';
                                    } elseif ($backup->status === 'completed' && !$integrity['is_valid']) {
                                        $status_class = 'rump-status-error';
                                        $status_text = 'FILES MISSING';
                                    } elseif ($backup->status === 'failed') {
                                        $status_class = 'rump-status-error';
                                        $status_text = 'FAILED';
                                    } elseif ($backup->status === 'processing') {
                                        $status_class = 'rump-status-warning';
                                        $status_text = 'PROCESSING';
                                    } else {
                                        $status_class = 'rump-status-info';
                                        $status_text = strtoupper($backup->status);
                                    }
                                    ?>
                                    <span class="rump-status-badge <?php echo esc_attr($status_class); ?>">
                                        <?php echo esc_html($status_text); ?>
                                    </span>
                                </td>
                                <td class="rump-backup-actions">
                                    <?php if ($backup->status === 'completed' && $integrity['is_valid']): ?>
                                        <button class="button rump-restore-backup" data-backup-id="<?php echo esc_attr($backup->backup_id); ?>">
                                            <?php echo esc_html__('Restore', 'remove-unused-media-pro'); ?>
                                        </button>
                                    <?php elseif ($backup->status === 'completed' && !$integrity['is_valid']): ?>
                                        <button class="button" disabled title="<?php echo esc_attr__('Backup files are missing or corrupted. Cannot restore.', 'remove-unused-media-pro'); ?>">
                                            <?php echo esc_html__('Restore (Unavailable)', 'remove-unused-media-pro'); ?>
                                        </button>
                                    <?php endif; ?>

                                    <a href="<?php echo esc_url(add_query_arg(array(
                                                    'page' => 'remove-unused-media-pro-backups',
                                                    'action' => 'delete_backup',
                                                    'backup_id' => $backup->backup_id,
                                                    'nonce' => wp_create_nonce('rump_delete_backup_' . $backup->backup_id)
                                                ), admin_url('admin.php'))); ?>"
                                        class="button rump-delete-backup"
                                        onclick="return confirm('<?php echo esc_js(__('Are you sure you want to delete this backup? This action cannot be undone.', 'remove-unused-media-pro')); ?>');">
                                        <?php echo esc_html__('Delete', 'remove-unused-media-pro'); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php
                // Pagination
                $total_pages = ceil($total_backups / $backups_per_page);

                if ($total_pages > 1) {
                    $page_links = paginate_links(array(
                        'base' => add_query_arg('paged', '%#%'),
                        'format' => '',
                        'prev_text' => __('&laquo;'),
                        'next_text' => __('&raquo;'),
                        'total' => $total_pages,
                        'current' => $current_page
                    ));

                    if ($page_links) {
                        echo '<div class="tablenav"><div class="tablenav-pages">' . $page_links . '</div></div>';
                    }
                }
                ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div id="rump-restore-modal" class="rump-modal" style="display: none;">
        <div class="rump-modal-content">
            <div class="rump-modal-header">
                <h2 class="rump-modal-title"><?php echo esc_html__('Restore Backup', 'remove-unused-media-pro'); ?></h2>
                <span class="rump-modal-close">&times;</span>
            </div>
            <div class="rump-modal-content-inner">
                <p><?php echo esc_html__('You are about to restore media files and their database records. This will overwrite any existing files with the same names.', 'remove-unused-media-pro'); ?></p>

                <div class="rump-restoration-options">
                    <p><strong><?php echo esc_html__('Restoration Options:', 'remove-unused-media-pro'); ?></strong></p>

                    <label>
                        <input type="radio" name="rump_restore_type" value="full" checked>
                        <?php echo esc_html__('Restore all files in this backup', 'remove-unused-media-pro'); ?>
                    </label>

                    <label>
                        <input type="radio" name="rump_restore_type" value="selective">
                        <?php echo esc_html__('Restore specific files (coming soon)', 'remove-unused-media-pro'); ?>
                    </label>
                </div>

                <div class="rump-modal-footer">
                    <button class="button rump-modal-cancel"><?php echo esc_html__('Cancel', 'remove-unused-media-pro'); ?></button>
                    <button class="button button-primary rump-modal-confirm"><?php echo esc_html__('Restore', 'remove-unused-media-pro'); ?></button>
                </div>

                <div class="rump-modal-status" style="display: none;">
                    <div class="rump-loader"></div>
                    <p class="rump-status-message"><?php echo esc_html__('Restoring backup...', 'remove-unused-media-pro'); ?></p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    jQuery(document).ready(function($) {
        var currentBackupId = null;

        // Open restore modal
        $('.rump-restore-backup').on('click', function() {
            currentBackupId = $(this).data('backup-id');
            $('#rump-restore-modal').show();
        });

        // Close modal
        $('.rump-modal-close, .rump-modal-cancel').on('click', function() {
            $('#rump-restore-modal').hide();
        });

        // Confirm restoration
        $('.rump-modal-confirm').on('click', function() {
            if (!currentBackupId) return;

            var restoreType = $('input[name="rump_restore_type"]:checked').val();
            var attachmentIds = []; // For selective restore (future feature)

            // Show status
            $('.rump-modal-footer').hide();
            $('.rump-restoration-options').hide();
            $('.rump-modal-status').show();

            // Perform AJAX restore
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'rump_restore_backup',
                    nonce: rumpLocalizedData.nonces.backupAction,
                    backup_id: currentBackupId,
                    attachment_ids: attachmentIds
                },
                success: function(response) {
                    if (response.success) {
                        $('.rump-status-message').text(response.data.message);
                        $('.rump-loader').hide();

                        // Reload page after success
                        setTimeout(function() {
                            window.location.reload();
                        }, 2000);
                    } else {
                        $('.rump-status-message').text(response.data.message);
                        $('.rump-loader').hide();
                    }
                },
                error: function() {
                    $('.rump-status-message').text(rumpLocalizedData.strings.ajaxError);
                    $('.rump-loader').hide();
                }
            });
        });
    });
</script>

<style>
    /* Modal styles */
    .rump-modal {
        position: fixed;
        z-index: 9999;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
    }

    .rump-modal-content {
        background-color: #fff;
        margin: 10% auto;
        padding: 20px;
        border-radius: 5px;
        max-width: 600px;
        position: relative;
    }

    .rump-modal-close {
        position: absolute;
        top: 10px;
        right: 20px;
        font-size: 24px;
        cursor: pointer;
    }

    .rump-modal-footer {
        margin-top: 20px;
        text-align: right;
    }

    .rump-restoration-options {
        margin: 20px 0;
    }

    .rump-restoration-options label {
        display: block;
        margin: 10px 0;
    }

    /* Status badges */
    .rump-status-badge {
        display: inline-block;
        padding: 3px 8px;
        border-radius: 3px;
        font-size: 12px;
        text-transform: uppercase;
    }

    .rump-status-success {
        background-color: #d4edda;
        color: #155724;
    }

    .rump-status-error {
        background-color: #f8d7da;
        color: #721c24;
    }

    .rump-status-warning {
        background-color: #fff3cd;
        color: #856404;
    }

    .rump-status-info {
        background-color: #d1ecf1;
        color: #0c5460;
    }

    /* Loader */
    .rump-loader {
        border: 4px solid #f3f3f3;
        border-top: 4px solid #3498db;
        border-radius: 50%;
        width: 30px;
        height: 30px;
        animation: rump-spin 2s linear infinite;
        margin: 10px auto;
    }

    @keyframes rump-spin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }

    .rump-modal-status {
        text-align: center;
        margin-top: 20px;
    }

    .rump-backup-actions {
        display: flex;
        gap: 5px;
    }
</style>