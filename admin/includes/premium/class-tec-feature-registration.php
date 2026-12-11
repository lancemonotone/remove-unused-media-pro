<?php

/**
 * TEC Feature Registration
 *
 * Handles registration of The Events Calendar (TEC) premium features
 * using the WordPress hooks-based registration system.
 *
 * @package    RemoveUnusedMediaPro\Admin\Includes\Premium
 */

namespace RemoveUnusedMediaPro\Admin\Includes\Premium;

use RemoveUnusedMediaPro\Logger;
use RemoveUnusedMediaPro\Premium_License_Manager;
use RemoveUnusedMediaPro\Premium_Pre_Scan_Service;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class TEC_Feature_Registration
 * 
 * Manages registration of TEC-related premium features through WordPress hooks.
 */
class TEC_Feature_Registration {

    /**
     * Cached result of TEC filtering check to avoid context-sensitive failures.
     *
     * @var bool|null
     */
    private static ?bool $tec_filtering_cached = null;

    /**
     * Check if TEC plugin is active and available.
     * Uses multiple detection methods since post types might not be registered yet.
     *
     * @return bool
     */
    private static function is_tec_available(): bool {
        // Method 1: Check if TEC post type is registered (works if TEC has already initialized)
        if (post_type_exists('tribe_events')) {
            return true;
        }

        // Method 2: Check if TEC classes exist (works even before post type registration)
        if (class_exists('Tribe__Events__Main') || class_exists('TEC\Events\Main')) {
            return true;
        }

        // Method 3: Check if TEC plugin file exists
        $tec_plugin_paths = [
            'the-events-calendar/the-events-calendar.php',
            'events-calendar-pro/events-calendar-pro.php'
        ];

        foreach ($tec_plugin_paths as $plugin_path) {
            if (is_plugin_active($plugin_path)) {
                return true;
            }
        }

        // Method 4: Check if we can find TEC in scan settings (means it was detected before)
        $settings = \RemoveUnusedMediaPro\Util::get_settings();
        if (isset($settings['scan_post_types']) && is_array($settings['scan_post_types'])) {
            if (in_array('tribe_events', $settings['scan_post_types'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if TEC orphan filtering should be enabled with context-aware fallback.
     *
     * @return bool
     */
    private static function is_tec_filtering_enabled_robust(): bool {
        // Use cached result if available
        if (self::$tec_filtering_cached !== null) {
            return self::$tec_filtering_cached;
        }

        // Try the standard check first
        $result = Premium_License_Manager::is_tec_orphan_filtering_enabled();

        // If it fails during AJAX but we know it should work, try individual checks
        if (!$result && defined('DOING_AJAX') && DOING_AJAX) {
            Logger::debug('[TEC_Feature_Registration] Standard check failed during AJAX, trying individual checks');

            // Manual check of individual conditions
            $license_valid = Premium_License_Manager::is_premium_enabled();
            $tec_active = self::is_tec_available();

            // Get settings with fallback
            $settings = \RemoveUnusedMediaPro\Util::get_settings();
            $feature_enabled = isset($settings['enable_tec_orphan_filtering']) ?
                (bool)$settings['enable_tec_orphan_filtering'] : true;

            $result = $license_valid && $tec_active && $feature_enabled;

            if ($result) {
                Logger::info('[TEC_Feature_Registration] Individual checks passed during AJAX - using TEC filtering');
            }
        }

        // Cache the result
        self::$tec_filtering_cached = $result;

        return $result;
    }

    /**
     * Initialize the TEC feature registration hooks.
     */
    public static function init(): void {
        // Hook into the premium detector registration
        add_action('rump_register_pre_scan_detectors', [self::class, 'register_tec_detector']);

        // Future: Hook into validator registration when TEC validators are needed
        // add_action('rump_register_index_validators', [self::class, 'register_tec_validators']);
    }

    /**
     * Register TEC Orphan Detector with the pre-scan service.
     *
     * @param Premium_Pre_Scan_Service $pre_scan_service The pre-scan service instance.
     */
    public static function register_tec_detector(Premium_Pre_Scan_Service $pre_scan_service): void {
        // Add detailed diagnostic logging
        $context = defined('DOING_AJAX') && DOING_AJAX ? 'AJAX' : 'REGULAR';
        $hook = current_action() ?: 'unknown';

        Logger::debug("[TEC_Feature_Registration] Starting registration check - Context: {$context}, Hook: {$hook}");

        // Check each condition individually for better debugging
        $is_premium = Premium_License_Manager::is_premium_enabled();
        Logger::debug("[TEC_Feature_Registration] Premium enabled: " . ($is_premium ? 'YES' : 'NO'));

        $tec_active = self::is_tec_available();
        Logger::debug("[TEC_Feature_Registration] TEC post type exists: " . ($tec_active ? 'YES' : 'NO'));

        $settings = \RemoveUnusedMediaPro\Util::get_settings();
        $feature_setting = isset($settings['enable_tec_orphan_filtering']) ?
            (bool)$settings['enable_tec_orphan_filtering'] : true;
        Logger::debug("[TEC_Feature_Registration] Feature setting enabled: " . ($feature_setting ? 'YES' : 'NO'));

        // Overall check
        $overall_enabled = self::is_tec_filtering_enabled_robust();
        Logger::debug("[TEC_Feature_Registration] Overall TEC filtering enabled: " . ($overall_enabled ? 'YES' : 'NO'));

        // Check if TEC orphan filtering is enabled
        if (!$overall_enabled) {
            Logger::debug('[TEC_Feature_Registration] TEC orphan filtering not enabled, skipping detector registration.');

            // Log which specific condition failed
            if (!$is_premium) {
                Logger::debug('[TEC_Feature_Registration] REASON: Premium license not enabled');
            } elseif (!$tec_active) {
                Logger::debug('[TEC_Feature_Registration] REASON: TEC plugin not detected');
            } elseif (!$feature_setting) {
                Logger::debug('[TEC_Feature_Registration] REASON: Feature setting disabled');
            } else {
                Logger::debug('[TEC_Feature_Registration] REASON: Unknown - individual checks pass but overall fails');
            }

            return;
        }

        global $wpdb;

        // Register Modern TEC Orphan Detector
        if (class_exists('\RemoveUnusedMediaPro\Admin\Includes\Premium\TEC_Orphan_Detector')) {
            $tec_detector = new TEC_Orphan_Detector($wpdb);

            if ($pre_scan_service->register_detector($tec_detector->get_key(), $tec_detector)) {
                Logger::info('[TEC_Feature_Registration] TEC Orphan Detector registered successfully via hooks.');
            } else {
                Logger::warning('[TEC_Feature_Registration] Failed to register TEC Orphan Detector via hooks.');
            }
        } else {
            Logger::debug('[TEC_Feature_Registration] TEC_Orphan_Detector class not found, skipping registration.');
        }

        // Register Legacy TEC Orphan Detector
        if (class_exists('\RemoveUnusedMediaPro\Admin\Includes\Premium\Legacy_TEC_Orphan_Detector')) {
            $legacy_tec_detector = new Legacy_TEC_Orphan_Detector($wpdb);

            if ($pre_scan_service->register_detector($legacy_tec_detector->get_key(), $legacy_tec_detector)) {
                Logger::info('[TEC_Feature_Registration] Legacy TEC Orphan Detector registered successfully via hooks.');
            } else {
                Logger::warning('[TEC_Feature_Registration] Failed to register Legacy TEC Orphan Detector via hooks.');
            }
        } else {
            Logger::debug('[TEC_Feature_Registration] Legacy_TEC_Orphan_Detector class not found, skipping registration.');
        }
    }

    /**
     * Register TEC-related validators (future implementation).
     *
     * @param string $validator_registry_class The validator registry class name.
     */
    public static function register_tec_validators(string $validator_registry_class): void {
        // Future implementation for TEC-specific validators
        // Example:
        // if (class_exists('TEC_Draft_Event_Validator')) {
        //     $validator_registry_class::register_validator('tec_draft_events', 'TEC_Draft_Event_Validator');
        // }

        Logger::debug('[TEC_Feature_Registration] TEC validator registration called (not yet implemented).');
    }
}

// Initialize the TEC feature registration
TEC_Feature_Registration::init();
