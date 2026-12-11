<?php

/**
 * Settings view.
 *
 * @package    RemoveUnusedMediaPro
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use RemoveUnusedMediaPro\Util;
use RemoveUnusedMediaPro\Premium_License_Manager;

// Get settings
$settings = Util::get_settings();

// Get available post types
$post_types = Util::get_post_types();

// Get available taxonomies
$taxonomies = Util::get_taxonomies();

// Get premium license status
$license_info = Premium_License_Manager::get_license_info();
$premium_features = Premium_License_Manager::get_premium_features_status();
?>

<div class="wrap rump-settings">
    <h1><?php echo esc_html__('Settings', 'remove-unused-media-pro'); ?></h1>

    <?php settings_errors(); ?>

    <form method="post" action="options.php" class="rump-settings-form">
        <?php settings_fields('rump_settings_group'); ?>

        <div class="rump-tabs">
            <div class="nav-tab-wrapper">
                <button type="button" class="nav-tab nav-tab-active" data-tab="general"><?php echo esc_html__('General Settings', 'remove-unused-media-pro'); ?></button>
                <button type="button" class="nav-tab" data-tab="scan"><?php echo esc_html__('Scan Settings', 'remove-unused-media-pro'); ?></button>
                <button type="button" class="nav-tab" data-tab="premium"><?php echo esc_html__('Premium Settings', 'remove-unused-media-pro'); ?></button>
                <button type="button" class="nav-tab" data-tab="workflow"><?php echo esc_html__('Recommended Workflow', 'remove-unused-media-pro'); ?></button>
            </div>

            <div class="rump-tab-content rump-tab-active" id="tab-general">
                <div class="rump-card">
                    <h2><?php echo esc_html__('General Settings', 'remove-unused-media-pro'); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_trash_auto_empty_days">
                                    <?php echo esc_html__('Auto-Empty Plugin Trash', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <select name="rump_settings[trash_auto_empty_days]" id="rump_settings_trash_auto_empty_days">
                                    <option value="0" <?php selected(empty($settings['trash_auto_empty_days']) || $settings['trash_auto_empty_days'] == 0); ?>><?php echo esc_html__('Never', 'remove-unused-media-pro'); ?></option>
                                    <option value="7" <?php selected(isset($settings['trash_auto_empty_days']) && $settings['trash_auto_empty_days'] == 7); ?>><?php echo esc_html__('7 days', 'remove-unused-media-pro'); ?></option>
                                    <option value="14" <?php selected(isset($settings['trash_auto_empty_days']) && $settings['trash_auto_empty_days'] == 14); ?>><?php echo esc_html__('14 days', 'remove-unused-media-pro'); ?></option>
                                    <option value="30" <?php selected(isset($settings['trash_auto_empty_days']) && $settings['trash_auto_empty_days'] == 30); ?>><?php echo esc_html__('30 days', 'remove-unused-media-pro'); ?></option>
                                    <option value="60" <?php selected(isset($settings['trash_auto_empty_days']) && $settings['trash_auto_empty_days'] == 60); ?>><?php echo esc_html__('60 days', 'remove-unused-media-pro'); ?></option>
                                    <option value="90" <?php selected(isset($settings['trash_auto_empty_days']) && $settings['trash_auto_empty_days'] == 90); ?>><?php echo esc_html__('90 days', 'remove-unused-media-pro'); ?></option>
                                </select>
                                <p class="description">
                                    <?php echo esc_html__('Automatically empty items from the plugin\'s internal trash after the specified number of days. Select "Never" to keep them in the plugin trash indefinitely. Note: If items are also moved to WordPress\'s main trash (by the plugin setting their status to \'trash\'), WordPress may still auto-delete them after its own interval (typically 30 days). Plugin backups (File & SQL) provide the most reliable long-term safety.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_exclude_before_date">
                                    <?php echo esc_html__('Exclude by Date', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <input type="date" name="rump_settings[exclude_before_date]" id="rump_settings_exclude_before_date" value="<?php echo esc_attr($settings['exclude_before_date']); ?>">
                                <p class="description">
                                    <?php echo esc_html__('Exclude media uploaded before this date. Leave empty to include all dates.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_batch_size">
                                    <?php echo esc_html__('Batch Size', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <input type="number" name="rump_settings[batch_size]" id="rump_settings_batch_size" value="<?php echo esc_attr($settings['batch_size']); ?>" min="10" max="500" step="10">
                                <p class="description">
                                    <?php echo esc_html__('Number of attachments to process in each batch. Lower values (10-20) are recommended for most sites as they make stopping scans more responsive and prevent timeouts. Higher values complete scans faster but may cause server strain and make stopping scans less responsive since the stop only takes effect after the current batch completes.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_debug_mode">
                                    <?php echo esc_html__('Debug Mode', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" name="rump_settings[debug_mode]" id="rump_settings_debug_mode" value="1" <?php checked(!empty($settings['debug_mode'])); ?>>
                                    <?php echo esc_html__('Enable debug logging', 'remove-unused-media-pro'); ?>
                                </label>
                                <p class="description">
                                    <?php echo esc_html__('When checked, the plugin will write log messages to both database and system logs. When unchecked, no logs will be written at all, including error logs. Enable only for troubleshooting.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <?php echo esc_html__('Debug Levels', 'remove-unused-media-pro'); ?>
                            </th>
                            <td>
                                <fieldset>
                                    <legend class="screen-reader-text">
                                        <span><?php echo esc_html__('Debug Levels', 'remove-unused-media-pro'); ?></span>
                                    </legend>
                                    <label class="rump-select-all">
                                        <input type="checkbox" class="rump-toggle-all" data-target="debug-levels">
                                        <strong><?php echo esc_html__('Select/Deselect All', 'remove-unused-media-pro'); ?></strong>
                                    </label>
                                    <br>
                                    <div class="rump-checkbox-group debug-levels">
                                        <label>
                                            <input type="checkbox" name="rump_settings[log_levels][error]" value="1" <?php checked(!empty($settings['log_levels']['error'])); ?>>
                                            <span class="rump-log-level rump-log-level-error"><?php echo esc_html__('Error', 'remove-unused-media-pro'); ?></span>
                                            <span class="description"><?php echo esc_html__('Critical errors that affect functionality', 'remove-unused-media-pro'); ?></span>
                                        </label>
                                        <br>
                                        <label>
                                            <input type="checkbox" name="rump_settings[log_levels][warning]" value="1" <?php checked(!empty($settings['log_levels']['warning'])); ?>>
                                            <span class="rump-log-level rump-log-level-warning"><?php echo esc_html__('Warning', 'remove-unused-media-pro'); ?></span>
                                            <span class="description"><?php echo esc_html__('Potential issues that are not critical', 'remove-unused-media-pro'); ?></span>
                                        </label>
                                        <br>
                                        <label>
                                            <input type="checkbox" name="rump_settings[log_levels][notice]" value="1" <?php checked(!empty($settings['log_levels']['notice'])); ?>>
                                            <span class="rump-log-level rump-log-level-notice"><?php echo esc_html__('Notice', 'remove-unused-media-pro'); ?></span>
                                            <span class="description"><?php echo esc_html__('Normal but significant events', 'remove-unused-media-pro'); ?></span>
                                        </label>
                                        <br>
                                        <label>
                                            <input type="checkbox" name="rump_settings[log_levels][info]" value="1" <?php checked(!empty($settings['log_levels']['info'])); ?>>
                                            <span class="rump-log-level rump-log-level-info"><?php echo esc_html__('Info', 'remove-unused-media-pro'); ?></span>
                                            <span class="description"><?php echo esc_html__('General operational information', 'remove-unused-media-pro'); ?></span>
                                        </label>
                                        <br>
                                        <label>
                                            <input type="checkbox" name="rump_settings[log_levels][debug]" value="1" <?php checked(!empty($settings['log_levels']['debug'])); ?>>
                                            <span class="rump-log-level rump-log-level-debug"><?php echo esc_html__('Debug', 'remove-unused-media-pro'); ?></span>
                                            <span class="description"><?php echo esc_html__('Detailed debug information (most verbose)', 'remove-unused-media-pro'); ?></span>
                                        </label>
                                    </div>
                                    <p class="description">
                                        <?php echo esc_html__('Select which types of log messages to record. Error level is recommended to always be enabled. Debug level generates the most messages and can impact performance.', 'remove-unused-media-pro'); ?>
                                    </p>
                                </fieldset>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="rump-tab-content" id="tab-scan">
                <div class="rump-card">
                    <h2><?php echo esc_html__('Scan Settings', 'remove-unused-media-pro'); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_quick_scan_mode">
                                    <?php echo esc_html__('Quick Scan Mode', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" name="rump_settings[quick_scan_mode]" id="rump_settings_quick_scan_mode" value="1" <?php checked(!empty($settings['quick_scan_mode'])); ?>>
                                    <?php echo esc_html__('Enable quick scan mode', 'remove-unused-media-pro'); ?>
                                </label>
                                <p class="description">
                                    <?php echo esc_html__('When enabled, each verifier will process only a limited number of items (based on batch size). This makes scans faster and ensures more consistent results across all verifiers.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_scan_content">
                                    <?php echo esc_html__('Scan Content', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" name="rump_settings[scan_content]" id="rump_settings_scan_content" value="1" <?php checked(!empty($settings['scan_content'])); ?>>
                                    <?php echo esc_html__('Scan post content for embedded images', 'remove-unused-media-pro'); ?>
                                </label>
                                <p class="description">
                                    <?php echo esc_html__('Check post content for image attachments.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_scan_meta_fields">
                                    <?php echo esc_html__('Scan Meta Fields', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" name="rump_settings[scan_meta_fields]" id="rump_settings_scan_meta_fields" value="1" <?php checked(!empty($settings['scan_meta_fields'])); ?>>
                                    <?php echo esc_html__('Scan custom fields for image references', 'remove-unused-media-pro'); ?>
                                </label>
                                <p class="description">
                                    <?php echo esc_html__('Check meta fields like custom fields and ACF fields for image attachments.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="rump_settings_meta_exclusion_patterns">
                                    <?php echo esc_html__('Meta Key Exclusion Patterns', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <textarea name="rump_settings[meta_exclusion_patterns]" id="rump_settings_meta_exclusion_patterns" rows="4" cols="50" class="large-text code"><?php echo esc_textarea(isset($settings['meta_exclusion_patterns']) ? $settings['meta_exclusion_patterns'] : 'zip, postal, code, phone, number, count, price, cost'); ?></textarea>
                                <p class="description">
                                    <?php echo esc_html__('Comma-separated list of patterns. Meta keys containing these patterns will be excluded when scanning for attachments (case-insensitive). This helps prevent false positives when numeric fields are mistaken for attachment IDs.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label>
                                    <?php echo esc_html__('Post Types to Scan', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <label class="rump-select-all">
                                    <input type="checkbox" class="rump-toggle-all" data-target="post-types">
                                    <strong><?php echo esc_html__('Select/Deselect All', 'remove-unused-media-pro'); ?></strong>
                                </label>
                                <br>
                                <div class="rump-checkbox-group post-types">
                                    <?php foreach ($post_types as $post_type): ?>
                                        <label>
                                            <input type="checkbox" name="rump_settings[scan_post_types][]" value="<?php echo esc_attr($post_type->name); ?>" <?php checked(in_array($post_type->name, $settings['scan_post_types'])); ?>>
                                            <?php echo esc_html($post_type->label); ?> <small>(<?php echo esc_html($post_type->slug); ?>)</small>
                                        </label><br>
                                    <?php endforeach; ?>
                                </div>
                                <p class="description">
                                    <?php echo esc_html__('Select which post types to scan for image references.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label>
                                    <?php echo esc_html__('Taxonomies to Scan', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <label class="rump-select-all">
                                    <input type="checkbox" class="rump-toggle-all" data-target="taxonomies">
                                    <strong><?php echo esc_html__('Select/Deselect All', 'remove-unused-media-pro'); ?></strong>
                                </label>
                                <br>
                                <div class="rump-checkbox-group taxonomies">
                                    <?php foreach ($taxonomies as $taxonomy): ?>
                                        <label>
                                            <input type="checkbox" name="rump_settings[scan_taxonomies][]" value="<?php echo esc_attr($taxonomy->name); ?>" <?php checked(in_array($taxonomy->name, $settings['scan_taxonomies'])); ?>>
                                            <?php echo esc_html($taxonomy->label); ?> <small>(<?php echo esc_html($taxonomy->slug); ?>)</small>
                                        </label><br>
                                    <?php endforeach; ?>
                                </div>
                                <p class="description">
                                    <?php echo esc_html__('Select which taxonomies to scan for image references.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="rump-tab-content" id="tab-premium">
                <div class="rump-card">
                    <h2><?php echo esc_html__('Premium License & Features', 'remove-unused-media-pro'); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="rump_premium_license_key">
                                    <?php echo esc_html__('License Key', 'remove-unused-media-pro'); ?>
                                </label>
                            </th>
                            <td>
                                <input type="text"
                                    name="rump_settings[premium_license_key]"
                                    id="rump_premium_license_key"
                                    value="<?php echo esc_attr($license_info['key'] ?? ''); ?>"
                                    class="regular-text code"
                                    placeholder="<?php echo esc_attr__('Enter your premium license key', 'remove-unused-media-pro'); ?>">

                                <p class="description">
                                    <?php echo esc_html__('Enter your premium license key to unlock advanced features. License keys are 32 characters long and contain only letters and numbers.', 'remove-unused-media-pro'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <?php echo esc_html__('License Status', 'remove-unused-media-pro'); ?>
                            </th>
                            <td>
                                <?php if ($license_info['has_key']): ?>
                                    <span class="rump-license-status rump-license-<?php echo esc_attr($license_info['status']); ?>">
                                        <?php if ($license_info['is_valid']): ?>
                                            <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                                            <?php echo esc_html__('Valid License', 'remove-unused-media-pro'); ?>
                                        <?php else: ?>
                                            <span class="dashicons dashicons-warning" style="color: #dc3232;"></span>
                                            <?php echo esc_html__('Invalid License', 'remove-unused-media-pro'); ?>
                                        <?php endif; ?>
                                    </span>
                                    <br>
                                    <small><?php echo esc_html__('Key:', 'remove-unused-media-pro'); ?> <?php echo esc_html($license_info['key_masked']); ?></small>
                                <?php else: ?>
                                    <span class="rump-license-status rump-license-none">
                                        <span class="dashicons dashicons-info" style="color: #666;"></span>
                                        <?php echo esc_html__('No License Key Set', 'remove-unused-media-pro'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <?php echo esc_html__('Premium Features', 'remove-unused-media-pro'); ?>
                            </th>
                            <td>
                                <div class="rump-premium-features">
                                    <?php foreach ($premium_features as $feature_key => $feature_info): ?>
                                        <div class="rump-feature-item" style="margin-bottom: 15px;">
                                            <div class="rump-feature-header" style="display: flex; align-items: center; gap: 10px;">
                                                <?php if ($feature_info['enabled']): ?>
                                                    <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                                                    <strong style="color: #46b450;"><?php echo esc_html($feature_info['name']); ?></strong>
                                                    <span class="rump-feature-badge" style="background: #46b450; color: white; padding: 2px 8px; border-radius: 3px; font-size: 11px;">
                                                        <?php echo esc_html__('ACTIVE', 'remove-unused-media-pro'); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="dashicons dashicons-warning" style="color: #999;"></span>
                                                    <strong style="color: #999;"><?php echo esc_html($feature_info['name']); ?></strong>
                                                    <span class="rump-feature-badge" style="background: #999; color: white; padding: 2px 8px; border-radius: 3px; font-size: 11px;">
                                                        <?php echo esc_html__('INACTIVE', 'remove-unused-media-pro'); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <p style="margin: 5px 0 0 30px; color: #666;">
                                                <?php echo esc_html($feature_info['description']); ?>
                                            </p>
                                            <?php if (!$feature_info['enabled']): ?>
                                                <div style="margin: 5px 0 0 30px;">
                                                    <?php if ($feature_info['requires_license'] && !$license_info['is_valid']): ?>
                                                        <small style="color: #dc3232;">⚠ <?php echo esc_html__('Requires valid license key', 'remove-unused-media-pro'); ?></small>
                                                    <?php endif; ?>
                                                    <?php if ($feature_info['requires_tec'] && !$feature_info['tec_detected']): ?>
                                                        <small style="color: #dc3232;">⚠ <?php echo esc_html__('Requires The Events Calendar plugin', 'remove-unused-media-pro'); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                        <?php if ($license_info['is_valid']): ?>
                            <tr>
                                <th scope="row">
                                    <label for="rump_settings_enable_tec_orphan_filtering">
                                        <?php echo esc_html__('TEC Orphan Filtering', 'remove-unused-media-pro'); ?>
                                    </label>
                                </th>
                                <td>
                                    <label>
                                        <input type="checkbox"
                                            name="rump_settings[enable_tec_orphan_filtering]"
                                            id="rump_settings_enable_tec_orphan_filtering"
                                            value="1"
                                            <?php checked(!empty($settings['enable_tec_orphan_filtering'])); ?>
                                            <?php disabled(!post_type_exists('tribe_events')); ?>>
                                        <?php echo esc_html__('Enable TEC orphan event filtering during scans', 'remove-unused-media-pro'); ?>
                                    </label>
                                    <p class="description">
                                        <?php if (post_type_exists('tribe_events')): ?>
                                            <?php echo esc_html__('When enabled, the plugin will identify and exclude orphaned The Events Calendar events from unused media detection, ensuring more accurate results.', 'remove-unused-media-pro'); ?>
                                        <?php else: ?>
                                            <?php echo esc_html__('The Events Calendar plugin is not installed or active. This feature requires TEC to be installed.', 'remove-unused-media-pro'); ?>
                                        <?php endif; ?>
                                    </p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <div class="rump-tab-content" id="tab-workflow">
                <div class="rump-card">
                    <h2><?php echo esc_html__('Recommended Workflow', 'remove-unused-media-pro'); ?></h2>

                    <p><?php echo esc_html__('For the safest experience when removing unused media, follow these steps:', 'remove-unused-media-pro'); ?></p>

                    <ol>
                        <li>
                            <strong><?php echo esc_html__('Configure Backup Options First', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('Go to Settings > General Settings.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Decide your safety net:', 'remove-unused-media-pro'); ?>
                                    <ul>
                                        <li><strong><?php echo esc_html__('Maximum Safety (Recommended):', 'remove-unused-media-pro'); ?></strong> <?php echo esc_html__('Enable "Move to Trash", "Backup Before Delete", and "SQL Backup". This moves files to WP Trash *and* creates plugin backups.', 'remove-unused-media-pro'); ?></li>
                                        <li><strong><?php echo esc_html__('Alternative (Plugin Backups Only):', 'remove-unused-media-pro'); ?></strong> <?php echo esc_html__('Disable "Move to Trash", but enable "Backup Before Delete" and "SQL Backup". Files are deleted permanently, but backed up by this plugin.', 'remove-unused-media-pro'); ?></li>
                                    </ul>
                                </li>
                                <li><?php echo esc_html__('Save your settings.', 'remove-unused-media-pro'); ?></li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('Scan for Unused Media', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('Go to the "Scan Results" page and start a new scan.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('The plugin will analyze your site based on your Scan Settings.', 'remove-unused-media-pro'); ?></li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('Review & Delete via Plugin', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('Carefully examine the list of potentially unused media items.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Select the items you are confident are unused.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Use the plugin\'s "Delete Selected" action.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('What happens next depends on your settings in Step 1:', 'remove-unused-media-pro'); ?>
                                    <ul>
                                        <li><?php echo esc_html__('If "Move to Trash" is ON: Files go to WP Media Library Trash. Plugin backups (File/SQL) are created if enabled.', 'remove-unused-media-pro'); ?></li>
                                        <li><?php echo esc_html__('If "Move to Trash" is OFF: Files are permanently deleted from the server. Plugin backups (File/SQL) are created if enabled.', 'remove-unused-media-pro'); ?></li>
                                    </ul>
                                </li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('Verify Website Integrity', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('Thoroughly browse the front-end and back-end of your site.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Ensure no essential images, galleries, or layouts are broken or missing.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Do this *before* emptying the WP Trash if you used that option.', 'remove-unused-media-pro'); ?></li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('(Optional) Wait Period', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('If using "Move to Trash", consider waiting (e.g., a week, or per your Auto-Empty setting) before emptying the trash.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('This allows more time for potential issues to be discovered.', 'remove-unused-media-pro'); ?></li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('Perform Full Database Backup', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('Before any final permanent deletion (like emptying trash), create a full backup of your WordPress database using your preferred backup tool.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('This is a crucial safety net independent of this plugin.', 'remove-unused-media-pro'); ?></li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('Permanent Deletion (If Applicable)', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('If you used "Move to Trash" in Step 1, go to Media > Library > Trash.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Select the items you are certain you want to remove permanently and choose "Delete Permanently".', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Alternatively, let the "Auto-Empty Trash" setting handle this if configured.', 'remove-unused-media-pro'); ?></li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('(Optional) Archive Plugin Backups', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('If you enabled "Backup Before Delete", navigate to your `wp-content/uploads/rump-backups/` directory.', 'remove-unused-media-pro'); ?></li>
                                <li><?php echo esc_html__('Copy the contents to a secure, off-server location for long-term storage.', 'remove-unused-media-pro'); ?></li>
                            </ul>
                        </li>
                        <li>
                            <strong><?php echo esc_html__('Restoration (If Needed)', 'remove-unused-media-pro'); ?></strong>
                            <ul>
                                <li><?php echo esc_html__('If you accidentally deleted something:', 'remove-unused-media-pro'); ?>
                                    <ul>
                                        <li><?php echo esc_html__('If using WP Trash: Check Media > Library > Trash first.', 'remove-unused-media-pro'); ?></li>
                                        <li><?php echo esc_html__('If using Plugin Backups: Go to the plugin\'s "Backups" page to restore files/SQL records.', 'remove-unused-media-pro'); ?></li>
                                        <li><?php echo esc_html__('If all else fails: Restore from your full database backup (Step 6).', 'remove-unused-media-pro'); ?></li>
                                    </ul>
                                </li>
                            </ul>
                        </li>
                    </ol>

                    <p><?php echo esc_html__('This detailed workflow maximizes safety by using multiple recovery options.', 'remove-unused-media-pro'); ?></p>
                </div>
            </div>
        </div>

        <?php submit_button(); ?>
    </form>
</div>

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
    }

    .rump-tab-active {
        display: block;
    }

    .rump-select-all {
        margin-bottom: 8px;
        display: inline-block;
        padding: 3px 8px;
        background: #f0f0f0;
        border-radius: 3px;
    }
</style>

<script>
    /**
     * Tab functionality for settings page
     * 
     * Manages tab switching and preserves active tab on page reload
     */
    document.addEventListener('DOMContentLoaded', function() {
        // Get all tab buttons and content divs
        const tabButtons = document.querySelectorAll('.rump-tabs .nav-tab');
        const tabContents = document.querySelectorAll('.rump-tab-content');

        // Check for stored tab preference
        const activeTab = localStorage.getItem('rump_active_settings_tab') || 'general';

        // Function to activate a tab
        function activateTab(tabId) {
            // Deactivate all tabs
            tabButtons.forEach(button => {
                button.classList.remove('nav-tab-active');
            });

            tabContents.forEach(content => {
                content.classList.remove('rump-tab-active');
            });

            // Activate the selected tab
            document.querySelector(`.nav-tab[data-tab="${tabId}"]`).classList.add('nav-tab-active');
            document.getElementById(`tab-${tabId}`).classList.add('rump-tab-active');

            // Store the active tab ID
            localStorage.setItem('rump_active_settings_tab', tabId);
        }

        // Set up click handlers for tabs
        tabButtons.forEach(button => {
            button.addEventListener('click', function() {
                activateTab(this.dataset.tab);
            });
        });

        // Activate the stored tab or default to the first tab
        activateTab(activeTab);

        /**
         * Select/deselect all functionality for checkbox groups
         */
        const toggleAllButtons = document.querySelectorAll('.rump-toggle-all');

        // Initialize toggle all buttons based on current state
        toggleAllButtons.forEach(updateToggleAllState);

        // Set up event handlers for toggle all buttons
        toggleAllButtons.forEach(toggle => {
            toggle.addEventListener('change', function() {
                const targetGroup = this.dataset.target;
                const isChecked = this.checked;
                const checkboxes = document.querySelectorAll(`.rump-checkbox-group.${targetGroup} input[type="checkbox"]`);

                // Set all checkboxes in the group to match the toggle state
                checkboxes.forEach(checkbox => {
                    checkbox.checked = isChecked;
                });
            });
        });

        // Set up event listeners for individual checkboxes to update "Select All" state
        document.querySelectorAll('.rump-checkbox-group input[type="checkbox"]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const group = this.closest('.rump-checkbox-group');
                if (group) {
                    const targetName = group.className.split(' ').find(cls => cls !== 'rump-checkbox-group');
                    const toggleAll = document.querySelector(`.rump-toggle-all[data-target="${targetName}"]`);
                    if (toggleAll) {
                        updateToggleAllState(toggleAll);
                    }
                }
            });
        });

        /**
         * Updates the state of a toggle all checkbox based on the state of its group
         * 
         * @param {HTMLInputElement} toggleAllCheckbox - The toggle all checkbox to update
         */
        function updateToggleAllState(toggleAllCheckbox) {
            const targetGroup = toggleAllCheckbox.dataset.target;
            const checkboxes = document.querySelectorAll(`.rump-checkbox-group.${targetGroup} input[type="checkbox"]`);
            const checkedBoxes = document.querySelectorAll(`.rump-checkbox-group.${targetGroup} input[type="checkbox"]:checked`);

            if (checkboxes.length === 0) {
                toggleAllCheckbox.checked = false;
                toggleAllCheckbox.indeterminate = false;
            } else if (checkedBoxes.length === 0) {
                toggleAllCheckbox.checked = false;
                toggleAllCheckbox.indeterminate = false;
            } else if (checkedBoxes.length === checkboxes.length) {
                toggleAllCheckbox.checked = true;
                toggleAllCheckbox.indeterminate = false;
            } else {
                toggleAllCheckbox.checked = false;
                toggleAllCheckbox.indeterminate = true;
            }
        }
    });
</script>