<?php

/**
 * Premium License Manager
 *
 * Handles premium feature licensing and validation.
 *
 * @package    RemoveUnusedMediaPro\Includes
 */

namespace RemoveUnusedMediaPro;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class Premium_License_Manager
 * 
 * Manages premium license validation and controls access to premium features.
 */
class Premium_License_Manager {

    /**
     * Option name for storing license key
     */
    const LICENSE_KEY_OPTION = 'rump_premium_license_key';

    /**
     * Option name for storing license status
     */
    const LICENSE_STATUS_OPTION = 'rump_premium_license_status';

    /**
     * License key format requirements
     */
    const LICENSE_KEY_LENGTH = 32;
    const LICENSE_KEY_PATTERN = '/^[A-Z0-9]{32}$/';

    /**
     * Check if premium features are enabled.
     *
     * @return bool True if premium features are available, false otherwise.
     */
    public static function is_premium_enabled(): bool {
        $license_key = get_option(self::LICENSE_KEY_OPTION, '');
        $license_status = get_option(self::LICENSE_STATUS_OPTION, 'invalid');

        // Check if we have a valid license
        if (empty($license_key)) {
            return false;
        }

        // Check license status
        if ($license_status !== 'valid') {
            return false;
        }

        return true;
    }

    /**
     * Check if TEC orphan filtering is enabled.
     * 
     * This is a premium feature that requires a valid license.
     *
     * @return bool True if TEC orphan filtering should be enabled.
     */
    public static function is_tec_orphan_filtering_enabled(): bool {
        // Must have premium license
        if (!self::is_premium_enabled()) {
            return false;
        }

        // Additional check: TEC must be installed
        if (!post_type_exists('tribe_events')) {
            return false;
        }

        // Could add a specific setting to enable/disable this feature
        $settings = Util::get_settings();
        $feature_enabled = isset($settings['enable_tec_orphan_filtering']) ?
            (bool)$settings['enable_tec_orphan_filtering'] : true;

        return $feature_enabled;
    }

    /**
     * Check if Orphan Image Cleaner is enabled.
     * 
     * This is a premium feature that requires a valid license.
     *
     * @return bool True if Orphan Image Cleaner should be enabled.
     */
    public static function is_orphan_image_cleaner_enabled(): bool {
        // Must have premium license
        if (!self::is_premium_enabled()) {
            return false;
        }

        return true;
    }

    /**
     * Check if Node.js is available on the system.
     *
     * @return bool True if Node.js is available, false otherwise.
     */
    public static function check_node_availability(): bool {
        // Check if Node.js is available in system PATH
        $node_check = shell_exec('node --version 2>&1');

        // Debug logging to help troubleshoot
        Logger::info('[Premium_License_Manager] Node.js availability check', [
            'node_check_output' => $node_check,
            'node_check_is_null' => $node_check === null,
            'contains_v' => $node_check !== null ? (strpos($node_check, 'v') === 0) : false,
            'node_app_exists' => file_exists(ABSPATH . 'wp-orphan-image-cleaner/app.js'),
            'working_dir_exists' => is_dir(ABSPATH . 'wp-orphan-image-cleaner')
        ]);

        return $node_check !== null && strpos($node_check, 'v') === 0;
    }

    /**
     * Validate a license key format and content.
     *
     * @param string $license_key The license key to validate.
     * @return array Validation result with 'valid' boolean and 'message' string.
     */
    public static function validate_license_key(string $license_key): array {
        // Empty key check
        if (empty($license_key)) {
            return [
                'valid' => false,
                'message' => __('License key cannot be empty.', 'remove-unused-media-pro')
            ];
        }

        // Normalize the key (uppercase, remove spaces)
        $normalized_key = strtoupper(trim(str_replace(' ', '', $license_key)));

        // Length check
        if (strlen($normalized_key) !== self::LICENSE_KEY_LENGTH) {
            return [
                'valid' => false,
                'message' => sprintf(
                    __('License key must be exactly %d characters long.', 'remove-unused-media-pro'),
                    self::LICENSE_KEY_LENGTH
                )
            ];
        }

        // Format check (alphanumeric only)
        if (!preg_match(self::LICENSE_KEY_PATTERN, $normalized_key)) {
            return [
                'valid' => false,
                'message' => __('License key must contain only letters and numbers.', 'remove-unused-media-pro')
            ];
        }

        // For now, accept any properly formatted key as valid
        // In production, you'd validate against your licensing server
        // This is where you could add checksum validation, server calls, etc.

        return [
            'valid' => true,
            'message' => __('License key is valid.', 'remove-unused-media-pro'),
            'normalized_key' => $normalized_key
        ];
    }

    /**
     * Save license key and update status.
     *
     * @param string $license_key The license key to save.
     * @return array Result with 'success' boolean, 'message' string, and optionally 'normalized_key'.
     */
    public static function save_license_key(string $license_key): array {
        $validation = self::validate_license_key($license_key);

        if ($validation['valid']) {
            // Save the normalized key
            $normalized_key = $validation['normalized_key'];
            update_option(self::LICENSE_KEY_OPTION, $normalized_key);
            update_option(self::LICENSE_STATUS_OPTION, 'valid');

            Logger::info('[Premium_License_Manager] Valid license key saved successfully.');

            return [
                'success' => true,
                'message' => __('License key saved successfully.', 'remove-unused-media-pro'),
                'normalized_key' => $normalized_key
            ];
        } else {
            // Save empty key and invalid status
            update_option(self::LICENSE_KEY_OPTION, '');
            update_option(self::LICENSE_STATUS_OPTION, 'invalid');

            Logger::warning('[Premium_License_Manager] Invalid license key provided: ' . $validation['message']);

            return [
                'success' => false,
                'message' => $validation['message']
            ];
        }
    }

    /**
     * Remove/clear the current license key.
     *
     * @return bool True if cleared successfully.
     */
    public static function clear_license_key(): bool {
        delete_option(self::LICENSE_KEY_OPTION);
        delete_option(self::LICENSE_STATUS_OPTION);

        Logger::info('[Premium_License_Manager] License key cleared.');

        return true;
    }

    /**
     * Get current license status information.
     *
     * @return array License status information.
     */
    public static function get_license_info(): array {
        $license_key = get_option(self::LICENSE_KEY_OPTION, '');
        $license_status = get_option(self::LICENSE_STATUS_OPTION, 'invalid');

        return [
            'has_key' => !empty($license_key),
            'key' => $license_key,
            'key_masked' => !empty($license_key) ? substr($license_key, 0, 8) . str_repeat('*', 16) . substr($license_key, -8) : '',
            'status' => $license_status,
            'is_valid' => $license_status === 'valid',
            'premium_enabled' => self::is_premium_enabled(),
            'tec_orphan_filtering_enabled' => self::is_tec_orphan_filtering_enabled(),
            'tec_plugin_detected' => post_type_exists('tribe_events'),
            'orphan_image_cleaner_enabled' => self::is_orphan_image_cleaner_enabled()
        ];
    }

    /**
     * Get premium feature status for display purposes.
     *
     * @return array Array of premium features and their status.
     */
    public static function get_premium_features_status(): array {
        $is_premium = self::is_premium_enabled();

        return [
            'tec_orphan_filtering' => [
                'name' => __('TEC Orphan Event Filtering', 'remove-unused-media-pro'),
                'description' => __('Excludes orphaned The Events Calendar events from media usage detection.', 'remove-unused-media-pro'),
                'enabled' => self::is_tec_orphan_filtering_enabled(),
                'requires_license' => true,
                'requires_tec' => true,
                'tec_detected' => post_type_exists('tribe_events')
            ],
            'orphan_image_cleaner' => [
                'name' => __('Orphan Image Cleaner', 'remove-unused-media-pro'),
                'description' => __('Cleanup orphaned image size files (thumbnails without parents)', 'remove-unused-media-pro'),
                'enabled' => self::is_orphan_image_cleaner_enabled(),
                'requires_license' => true
            ]
            // Future premium features can be added here
        ];
    }

    /**
     * Check if a specific premium feature is available.
     *
     * @param string $feature_name The name of the feature to check.
     * @return bool True if the feature is available, false otherwise.
     */
    public static function is_premium_feature_enabled(string $feature_name): bool {
        switch ($feature_name) {
            case 'tec_orphan_filtering':
                return self::is_tec_orphan_filtering_enabled();

            case 'orphan_image_cleaner':
                return self::is_orphan_image_cleaner_enabled();

                // Add other premium features here as they're developed

            default:
                return false;
        }
    }
}
