# RUMP Hooks-Based Extensibility System

## Overview

Remove Unused Media Pro (RUMP) now features a comprehensive hooks-based extensibility system that allows third-party developers to extend the plugin's functionality without modifying core files. This system follows WordPress best practices and provides multiple integration points for custom premium features.

## Available Hooks

### Action Hooks

#### `rump_register_pre_scan_detectors`

**Description**: Fires during premium detector registration. Allows registration of custom pre-scan detectors that identify orphaned attachments in bulk before the main scan begins.

**Parameters**:

- `$pre_scan_service` _(Premium_Pre_Scan_Service)_ - The pre-scan service instance

**Usage**:

```php
add_action('rump_register_pre_scan_detectors', function($pre_scan_service) {
    if (!your_license_check() || !class_exists('Your_Custom_Detector')) {
        return;
    }

    $detector = new Your_Custom_Detector($GLOBALS['wpdb']);
    $pre_scan_service->register_detector($detector->get_key(), $detector);
});
```

**Your detector must implement**: `\RemoveUnusedMediaPro\Admin\Includes\Premium\Pre_Scan_Detector_Interface`

---

#### `rump_register_index_validators`

**Description**: Fires during premium validator registration. Allows registration of custom index validators that exclude specific items from being marked as unused.

**Parameters**:

- `$validator_registry_class` _(string)_ - The validator registry class name for static method calls

**Usage**:

```php
add_action('rump_register_index_validators', function($validator_registry_class) {
    if (!your_validation_enabled() || !class_exists('Your_Custom_Validator')) {
        return;
    }

    $validator_registry_class::register_validator(
        'your_custom_filter',
        'Your_Custom_Validator'
    );
});
```

**Your validator must implement**: `\RemoveUnusedMediaPro\Admin\Includes\Scanner\Index_Validation_Interface`

---

#### `rump_before_scan_execution`

**Description**: Fires before scan execution starts. Allows custom logic to run before a scan begins.

**Parameters**:

- `$scan_args` _(array)_ - The scan configuration arguments

**Usage**:

```php
add_action('rump_before_scan_execution', function($scan_args) {
    // Log custom scan information
    error_log('[Custom Extension] Starting scan with settings: ' . wp_json_encode($scan_args['settings']));

    // Perform any pre-scan setup
    your_pre_scan_setup();
});
```

---

#### `rump_after_scan_execution`

**Description**: Fires after scan execution completes. Allows custom logic to run after a scan finishes.

**Parameters**:

- `$summary` _(array)_ - The scan results summary

**Usage**:

```php
add_action('rump_after_scan_execution', function($summary) {
    // Send custom notifications
    if ($summary['unused_count'] > 1000) {
        your_notification_system('High unused media count detected: ' . $summary['unused_count']);
    }

    // Update custom statistics
    update_option('your_custom_scan_stats', $summary);
});
```

---

### Filter Hooks

#### `rump_scan_results`

**Description**: Filters the scan results summary before it is returned. Allows modification or enhancement of scan results.

**Parameters**:

- `$summary` _(array)_ - The scan results summary
- `$final_scan_state` _(array)_ - The final scan state from the scanner

**Usage**:

```php
add_filter('rump_scan_results', function($summary, $final_scan_state) {
    // Add custom metadata to results
    $summary['custom_data'] = [
        'plugin_version' => '1.0.0',
        'custom_exclusions' => your_count_custom_exclusions(),
        'scan_environment' => your_get_scan_environment()
    ];

    // Modify existing data if needed
    if ($summary['unused_count'] < 10) {
        $summary['cleanup_recommendation'] = 'low_priority';
    }

    return $summary;
}, 10, 2);
```

---

## Interface Requirements

### Pre-Scan Detector Interface

Your custom detectors must implement `Pre_Scan_Detector_Interface`:

```php
class Your_Custom_Detector implements \RemoveUnusedMediaPro\Admin\Includes\Premium\Pre_Scan_Detector_Interface {

    private $wpdb;

    public function __construct($wpdb) {
        $this->wpdb = $wpdb;
    }

    public function get_name(): string {
        return 'Your Custom Detector';
    }

    public function get_key(): string {
        return 'your_custom_detector';
    }

    public function get_description(): string {
        return 'Detects orphaned attachments from your custom plugin';
    }

    public function should_run(): bool {
        // Check prerequisites (plugin active, license valid, tables exist, etc.)
        return class_exists('Your_Plugin') && your_license_check();
    }

    public function detect_orphaned_attachments(): array {
        // Your custom detection logic
        $query = "SELECT attachment_id FROM your_table WHERE orphaned = 1";
        $results = $this->wpdb->get_col($query);
        return array_map('intval', $results);
    }
}
```

### Index Validator Interface

Your custom validators must implement `Index_Validation_Interface`:

```php
class Your_Custom_Validator implements \RemoveUnusedMediaPro\Admin\Includes\Scanner\Index_Validation_Interface {

    public function should_exclude_from_index($raw_item_from_db, array $extracted_index_data, string $verifier_slug, \wpdb $wpdb): bool {
        // Your validation logic
        // Return true to exclude the item from being marked as unused
        return your_exclusion_logic($raw_item_from_db, $extracted_index_data, $verifier_slug);
    }

    public function get_exclusion_reason(int $attachment_id, string $verifier_key): string {
        return 'Excluded by your custom validation logic';
    }
}
```

---

## Real-World Examples

### Example 1: ACF Field Detector

```php
add_action('rump_register_pre_scan_detectors', function($pre_scan_service) {
    if (!class_exists('ACF') || !Premium_License_Manager::is_acf_filtering_enabled()) {
        return;
    }

    $detector = new ACF_Orphan_Detector($GLOBALS['wpdb']);
    $pre_scan_service->register_detector($detector->get_key(), $detector);
});
```

### Example 2: WooCommerce Product Validator

```php
add_action('rump_register_index_validators', function($validator_registry_class) {
    if (!class_exists('WooCommerce') || !current_user_can('manage_woocommerce')) {
        return;
    }

    $validator_registry_class::register_validator(
        'woocommerce_product_images',
        'WooCommerce_Product_Image_Validator'
    );
});
```

### Example 3: Custom Notification System

```php
add_action('rump_after_scan_execution', function($summary) {
    $threshold = get_option('your_notification_threshold', 500);

    if ($summary['unused_count'] > $threshold) {
        wp_mail(
            get_option('admin_email'),
            'High Unused Media Count Detected',
            sprintf('Scan found %d unused media files (%.2f MB)',
                $summary['unused_count'],
                $summary['total_size'] / 1024 / 1024
            )
        );
    }
});
```

---

## Migration from Hard-Coded Registration

If you previously modified the core Loader class to add custom features, migrate them using this pattern:

**Old way (modifying core):**

```php
// In class-loader.php register_premium_detectors() method
$my_detector = new My_Custom_Detector($wpdb);
$pre_scan_service->register_detector($my_detector->get_key(), $my_detector);
```

**New way (using hooks):**

```php
// In your plugin or theme's functions.php
add_action('rump_register_pre_scan_detectors', function($pre_scan_service) {
    if (!your_license_check()) {
        return;
    }

    $my_detector = new My_Custom_Detector($GLOBALS['wpdb']);
    $pre_scan_service->register_detector($my_detector->get_key(), $my_detector);
});
```

---

## Testing Your Integration

1. **Use the test script**: Load `/wp-content/plugins/remove-unused-media-pro/test-hooks-refactor.php?test_hooks_refactor=1` in your admin area to verify hooks are firing.

2. **Check registration**: Verify your detectors/validators are registered:

```php
// For detectors
$pre_scan_service = \RemoveUnusedMediaPro\Premium_Pre_Scan_Service::get_instance();
$detectors = $pre_scan_service->get_registered_detectors();
var_dump(array_keys($detectors));

// For validators
$validators = \RemoveUnusedMediaPro\Index_Validator_Registry::get_all_validators();
var_dump(array_keys($validators));
```

3. **Enable logging**: Check RUMP logs for registration success/failure messages.

---

## Best Practices

### Licensing and Capability Checks

Always check licensing and user capabilities before registering features:

```php
add_action('rump_register_pre_scan_detectors', function($pre_scan_service) {
    // Check license
    if (!your_license_is_valid()) {
        return;
    }

    // Check user capability if needed
    if (!current_user_can('manage_options')) {
        return;
    }

    // Check plugin dependencies
    if (!class_exists('Required_Plugin')) {
        return;
    }

    // Register your detector
});
```

### Error Handling

Implement robust error handling in your detectors and validators:

```php
public function detect_orphaned_attachments(): array {
    try {
        // Your detection logic
        return $results;
    } catch (\Exception $e) {
        error_log('[Your_Detector] Error: ' . $e->getMessage());
        return []; // Return empty array on error
    }
}
```

### Performance Considerations

- Use efficient database queries in detectors
- Implement caching where appropriate
- Check `should_run()` prerequisites carefully
- Avoid heavy operations in hook callbacks

---

## Integration Checklist

- [ ] License/capability checks implemented
- [ ] Required interfaces implemented correctly
- [ ] Error handling in place
- [ ] Performance optimized
- [ ] Tested with hook test script
- [ ] Logging added for debugging
- [ ] Documentation updated
- [ ] Backward compatibility considered

---

## Support

For questions about the hooks system or help with custom integrations, please refer to the plugin documentation or contact support.
