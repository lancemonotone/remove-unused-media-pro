# Premium Services Hooks-Based Extensibility Refactor Plan

## Overview

This document outlines the plan to refactor the current premium service registration system from direct class registration to a WordPress hooks-based architecture, making the plugin more extensible and WordPress-native.

## Problem Statement

**Current Issue**: Premium services (TEC detectors, future WooCommerce validators, etc.) are hard-coded into the `Loader` class, making it difficult for third-party developers to extend the plugin without modifying core files.

**Solution**: Implement a hooks-based registration system that follows WordPress best practices and allows for easy extensibility.

## Current Architecture Issues

### Hard-Coded Registration

**Current Approach in `class-loader.php`:**

```php
// Hard-coded in register_premium_detectors()
if (class_exists('\RemoveUnusedMediaPro\Admin\Includes\Premium\TEC_Orphan_Detector')) {
    global $wpdb;
    $tec_detector = new \RemoveUnusedMediaPro\Admin\Includes\Premium\TEC_Orphan_Detector($wpdb);
    $pre_scan_service->register_detector($tec_detector->get_key(), $tec_detector);
}

// Hard-coded in register_premium_validators()
// Future validators require editing core Loader class
```

**Problems:**

- ❌ Requires editing core files to add new premium features
- ❌ Not discoverable by third-party developers
- ❌ Violates WordPress plugin extensibility principles
- ❌ Creates maintenance overhead for new features

## Proposed Hooks-Based Architecture

### Core Hook System

**New Registration Hooks:**

```php
// In Loader::register_premium_detectors()
do_action('rump_register_pre_scan_detectors', $pre_scan_service);

// In Loader::register_premium_validators()
do_action('rump_register_index_validators', $validator_registry);

// Additional extensibility hooks
do_action('rump_before_scan_execution', $scan_args);
do_action('rump_after_scan_execution', $scan_results);
$scan_results = apply_filters('rump_scan_results', $scan_results, $scan_args);
```

### Premium Feature Registration

**TEC Feature (hooks in via action):**

```php
// In premium TEC feature file
add_action('rump_register_pre_scan_detectors', 'rump_register_tec_detector');

function rump_register_tec_detector($pre_scan_service) {
    if (!Premium_License_Manager::is_tec_orphan_filtering_enabled()) {
        return;
    }

    $detector = new TEC_Orphan_Detector($GLOBALS['wpdb']);
    $pre_scan_service->register_detector($detector->get_key(), $detector);
}
```

**Future WooCommerce Feature (third-party extensible):**

```php
// In separate plugin or feature file
add_action('rump_register_index_validators', 'my_woocommerce_validator');

function my_woocommerce_validator($validator_registry) {
    if (!Premium_License_Manager::is_woocommerce_filtering_enabled()) {
        return;
    }

    $validator = new WooCommerce_Draft_Validator();
    $validator_registry->register_validator('woo_draft_filter', $validator);
}
```

## Implementation Plan

### Phase 1: Add Hook Infrastructure

**Step 1.1: Update Loader Class**

- Add hook calls to `register_premium_detectors()`
- Add hook calls to `register_premium_validators()`
- Add scan execution hooks
- Keep existing direct registration temporarily for backward compatibility

**Step 1.2: Create Hook Documentation**

- Document all available hooks
- Provide examples for third-party developers
- Add PHPDoc with hook parameters

### Phase 2: Migrate Existing Features

**Step 2.1: Migrate TEC Feature**

- Create separate TEC feature registration file
- Hook TEC detector registration via actions
- Remove direct registration from Loader
- Test TEC functionality

**Step 2.2: Verify Backward Compatibility**

- Ensure all existing functionality works
- Verify premium licensing still functions
- Test scan execution and results

### Phase 3: Enhance Extensibility

**Step 3.1: Add Filter Hooks**

- Allow filtering of scan results
- Allow modification of detector/validator behavior
- Add hooks for custom licensing checks

**Step 3.2: Create Developer Documentation**

- Document hook usage patterns
- Provide real-world examples
- Create developer guide for premium features

## Benefits of Hooks-Based Architecture

### For Core Plugin

✅ **Cleaner code** - Removes hard-coded feature registration  
✅ **Better separation** - Premium features in separate files  
✅ **Easier maintenance** - No core edits for new features  
✅ **WordPress-native** - Follows WP plugin patterns

### For Third-Party Developers

✅ **Easy extension** - Hook into registration without core modifications  
✅ **Discoverable** - Standard WordPress hook documentation  
✅ **Safe updates** - No core file modifications means safe plugin updates  
✅ **Flexible licensing** - Can implement custom license checks

### For Future Features

✅ **WooCommerce integration** - Easy to add product validators  
✅ **ACF integration** - Simple field-based detection  
✅ **Custom post types** - Extensible for any post type  
✅ **Third-party plugins** - Other plugin developers can extend

## Hook Reference

### Action Hooks

**`rump_register_pre_scan_detectors`**

- **When**: During premium detector registration
- **Parameters**: `$pre_scan_service` (Premium_Pre_Scan_Service instance)
- **Purpose**: Register bulk orphan detection services

**`rump_register_index_validators`**

- **When**: During premium validator registration
- **Parameters**: `$validator_registry` (Index_Validator_Registry instance)
- **Purpose**: Register per-item validation services

**`rump_before_scan_execution`**

- **When**: Before scan starts
- **Parameters**: `$scan_args` (array of scan configuration)
- **Purpose**: Modify scan behavior or add pre-scan logic

**`rump_after_scan_execution`**

- **When**: After scan completes
- **Parameters**: `$scan_results` (array of scan results)
- **Purpose**: Post-process scan results or trigger other actions

### Filter Hooks

**`rump_scan_results`**

- **When**: After scan completion, before return
- **Parameters**: `$scan_results, $scan_args`
- **Purpose**: Modify or enhance scan results

**`rump_is_premium_feature_enabled`**

- **When**: During premium feature checks
- **Parameters**: `$is_enabled, $feature_key`
- **Purpose**: Custom licensing logic for premium features

## Example Implementations

### ACF Field Detector

```php
add_action('rump_register_pre_scan_detectors', function($service) {
    if (!Premium_License_Manager::is_acf_filtering_enabled()) {
        return;
    }

    $detector = new ACF_Orphan_Detector($GLOBALS['wpdb']);
    $service->register_detector($detector->get_key(), $detector);
});
```

### Custom Post Type Validator

```php
add_action('rump_register_index_validators', function($registry) {
    if (!current_user_can('manage_options')) {
        return;
    }

    $validator = new Custom_Post_Type_Validator();
    $registry->register_validator('custom_post_filter', $validator);
});
```

### Third-Party Integration

```php
// In external plugin
add_action('rump_register_pre_scan_detectors', 'my_plugin_integration');

function my_plugin_integration($service) {
    if (!class_exists('My_Plugin')) {
        return;
    }

    $detector = new My_Plugin_Orphan_Detector($GLOBALS['wpdb']);
    $service->register_detector('my_plugin_orphans', $detector);
}
```

## Migration Strategy

### Backward Compatibility

- Keep existing direct registration during transition
- Add deprecation notices for old patterns
- Provide migration guide for existing customizations

### Testing Requirements

- Verify all existing premium features work
- Test hook execution order
- Validate third-party extensibility
- Ensure performance isn't impacted

### Documentation Updates

- Update developer documentation
- Create hook reference guide
- Provide migration examples
- Document best practices

## Risk Assessment

**Low Risk:**

- Adding hooks (non-breaking change)
- Creating example implementations
- Documentation updates

**Medium Risk:**

- Migrating existing features to hooks
- Removing direct registration
- Changing registration timing

**Mitigation:**

- Phased implementation approach
- Comprehensive testing at each phase
- Backward compatibility during transition
- Rollback plan if issues arise

## Success Criteria

✅ All existing premium features work via hooks  
✅ Third-party developers can add features without core modifications  
✅ No performance degradation  
✅ Clean, documented hook system  
✅ Maintainable codebase with better separation of concerns

## Future Possibilities

### Advanced Hook Features

- Priority-based registration
- Conditional hook loading
- Hook dependency management
- Runtime feature toggling

### Integration Opportunities

- WooCommerce product lifecycle hooks
- ACF field change detection
- Custom taxonomy validators
- Multi-site network features

## Implementation Timeline

**Week 1**: Phase 1 - Add hook infrastructure  
**Week 2**: Phase 2 - Migrate TEC feature  
**Week 3**: Phase 3 - Enhance extensibility  
**Week 4**: Documentation and testing

## Conclusion

This hooks-based refactor will transform the premium service system from a hard-coded, core-dependent architecture to a flexible, WordPress-native, extensible system that empowers both internal development and third-party extension.

The refactor maintains backward compatibility while opening up significant new possibilities for premium feature development and third-party integrations.
