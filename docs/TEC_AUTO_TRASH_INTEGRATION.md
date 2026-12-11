# TEC Auto-Trash Integration - Premium Feature Implementation Guide

## Overview

This document outlines the implementation of a premium feature that automatically trashes event-related images when The Events Calendar (TEC) events are trashed. The feature integrates seamlessly with the existing RUMP plugin architecture, premium licensing system, and trash management functionality.

## Feature Description

**Feature Name**: TEC Auto-Trash Integration  
**Premium Feature Key**: `tec_auto_trash_images`  
**Purpose**: When a TEC event is moved to trash (via TEC's automatic cleanup or manual deletion), automatically trash all images specifically attached to or embedded within that event.

**User Benefit**: Maintains clean media libraries by automatically managing event-related images, reducing orphaned media when events are automatically cleaned up by TEC's "Move to trash events older than" feature.

## Technical Architecture

### Integration Points

1. **WordPress Hooks**: Hook into `wp_trash_post` and `before_delete_post` actions
2. **Premium System**: Use existing `Premium_License_Manager` for feature gating
3. **Trash System**: Leverage existing `Trash_Manager` for image trashing
4. **TEC Detection**: Use existing TEC detection methods from orphan detectors
5. **Admin Interface**: Integrate with existing trash page and settings

### Core Components to Implement

```
wp-content/plugins/remove-unused-media-pro/
├── includes/
│   └── class-tec-auto-trash-service.php          [NEW]
├── admin/
│   └── includes/
│       └── tec-integration/
│           ├── class-tec-event-trash-handler.php [NEW]
│           └── class-tec-image-detector.php      [NEW]
└── TEC_AUTO_TRASH_INTEGRATION.md                 [THIS FILE]
```

## Implementation Details

### 1. Premium License Integration

**File**: `includes/class-premium-license-manager.php`

Add method to check if TEC auto-trash feature is enabled:

```php
/**
 * Check if TEC Auto-Trash Images feature is enabled
 *
 * @return bool True if feature is enabled and licensed
 */
public static function is_tec_auto_trash_enabled(): bool {
    if (!self::is_premium_enabled()) {
        return false;
    }

    // Check if TEC is active
    if (!self::is_tec_available()) {
        return false;
    }

    // Check user setting (add to settings page)
    $settings = Util::get_settings();
    return !empty($settings['tec_auto_trash_images']);
}

/**
 * Check if TEC is available (reuse from existing TEC detectors)
 */
private static function is_tec_available(): bool {
    return (
        class_exists('Tribe__Events__Main') ||
        defined('TRIBE_EVENTS_FILE')
    );
}
```

### 2. Core Service Class

**File**: `includes/class-tec-auto-trash-service.php`

```php
<?php

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Admin\Includes\TecIntegration\TEC_Event_Trash_Handler;

/**
 * TEC Auto-Trash Service
 *
 * Premium service that manages automatic trashing of event-related images
 * when TEC events are trashed.
 */
class TEC_Auto_Trash_Service {

    private static ?TEC_Auto_Trash_Service $instance = null;
    private ?TEC_Event_Trash_Handler $trash_handler = null;

    public static function get_instance(): TEC_Auto_Trash_Service {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Only initialize if premium feature is enabled
        if (Premium_License_Manager::is_tec_auto_trash_enabled()) {
            $this->init_hooks();
            $this->trash_handler = new TEC_Event_Trash_Handler();
        }
    }

    private function init_hooks(): void {
        // Hook into WordPress post trashing
        add_action('wp_trash_post', [$this, 'handle_post_trash'], 10, 1);
        add_action('before_delete_post', [$this, 'handle_post_delete'], 10, 1);

        // Admin integration
        add_filter('rump_settings_fields', [$this, 'add_settings_field'], 10, 1);
        add_filter('rump_trash_item_source_label', [$this, 'add_source_label'], 10, 2);
    }

    /**
     * Handle post being trashed
     */
    public function handle_post_trash(int $post_id): void {
        if ($this->is_tec_event($post_id)) {
            $this->trash_handler->process_event_trash($post_id);
        }
    }

    /**
     * Handle post being permanently deleted
     */
    public function handle_post_delete(int $post_id): void {
        if ($this->is_tec_event($post_id)) {
            $this->trash_handler->process_event_delete($post_id);
        }
    }

    /**
     * Check if post is a TEC event
     */
    private function is_tec_event(int $post_id): bool {
        return get_post_type($post_id) === 'tribe_events';
    }

    /**
     * Add settings field to RUMP settings page
     */
    public function add_settings_field(array $fields): array {
        if (Premium_License_Manager::is_premium_enabled()) {
            $fields['tec_auto_trash_images'] = [
                'title' => __('Auto-trash Event Images', 'remove-unused-media-pro'),
                'type' => 'checkbox',
                'description' => __('Automatically trash images when TEC events are trashed. Images will be available in RUMP trash for restoration.', 'remove-unused-media-pro'),
                'section' => 'premium_features'
            ];
        }
        return $fields;
    }

    /**
     * Add source label for trash items
     */
    public function add_source_label(string $label, array $trash_item): string {
        if (!empty($trash_item['source']) && $trash_item['source'] === 'tec_auto_trash') {
            return __('TEC Event Auto-Trash', 'remove-unused-media-pro');
        }
        return $label;
    }
}
```

### 3. Event Trash Handler

**File**: `admin/includes/tec-integration/class-tec-event-trash-handler.php`

```php
<?php

namespace RemoveUnusedMediaPro\Admin\Includes\TecIntegration;

use RemoveUnusedMediaPro\Trash_Manager;
use RemoveUnusedMediaPro\Logger;

/**
 * Handles trashing of images when TEC events are trashed
 */
class TEC_Event_Trash_Handler {

    private TEC_Image_Detector $image_detector;
    private Trash_Manager $trash_manager;

    public function __construct() {
        $this->image_detector = new TEC_Image_Detector();
        $this->trash_manager = Trash_Manager::get_instance();
    }

    /**
     * Process event being trashed
     */
    public function process_event_trash(int $event_id): void {
        try {
            $image_ids = $this->image_detector->find_event_images($event_id);

            if (empty($image_ids)) {
                Logger::info(sprintf(
                    '[TEC Auto-Trash] No images found for event ID %d',
                    $event_id
                ));
                return;
            }

            $trashed_count = 0;
            $failed_count = 0;

            foreach ($image_ids as $image_id) {
                $result = $this->trash_manager->trash_attachment(
                    $image_id,
                    [
                        'source' => 'tec_auto_trash',
                        'event_id' => $event_id,
                        'event_title' => get_the_title($event_id)
                    ]
                );

                if ($result) {
                    $trashed_count++;
                } else {
                    $failed_count++;
                }
            }

            Logger::info(sprintf(
                '[TEC Auto-Trash] Event ID %d: %d images trashed, %d failed',
                $event_id,
                $trashed_count,
                $failed_count
            ));

            // Hook for developers
            do_action('rump_tec_auto_trash_completed', $event_id, $trashed_count, $failed_count);

        } catch (\Exception $e) {
            Logger::error(sprintf(
                '[TEC Auto-Trash] Error processing event ID %d: %s',
                $event_id,
                $e->getMessage()
            ));
        }
    }

    /**
     * Process event being permanently deleted
     */
    public function process_event_delete(int $event_id): void {
        // Log the permanent deletion for audit trail
        Logger::info(sprintf(
            '[TEC Auto-Trash] Event ID %d permanently deleted',
            $event_id
        ));

        // Hook for developers to handle permanent deletion
        do_action('rump_tec_event_permanently_deleted', $event_id);
    }
}
```

### 4. Image Detection Service

**File**: `admin/includes/tec-integration/class-tec-image-detector.php`

```php
<?php

namespace RemoveUnusedMediaPro\Admin\Includes\TecIntegration;

use RemoveUnusedMediaPro\Util;

/**
 * Detects images associated with TEC events
 */
class TEC_Image_Detector {

    /**
     * Find all images associated with an event
     */
    public function find_event_images(int $event_id): array {
        $image_ids = [];

        // 1. Featured image
        $featured_image = get_post_thumbnail_id($event_id);
        if ($featured_image) {
            $image_ids[] = $featured_image;
        }

        // 2. Images embedded in content
        $content_images = $this->find_content_images($event_id);
        $image_ids = array_merge($image_ids, $content_images);

        // 3. Images in custom fields (ACF, meta fields)
        $meta_images = $this->find_meta_images($event_id);
        $image_ids = array_merge($image_ids, $meta_images);

        // 4. Gallery images (if using gallery fields)
        $gallery_images = $this->find_gallery_images($event_id);
        $image_ids = array_merge($image_ids, $gallery_images);

        // 5. Venue images (if venue is exclusively used by this event)
        $venue_images = $this->find_exclusive_venue_images($event_id);
        $image_ids = array_merge($image_ids, $venue_images);

        // Remove duplicates and ensure all are valid attachment IDs
        $image_ids = array_unique(array_filter($image_ids, 'is_numeric'));

        return array_map('intval', $image_ids);
    }

    /**
     * Find images embedded in post content
     */
    private function find_content_images(int $event_id): array {
        $post = get_post($event_id);
        if (!$post) {
            return [];
        }

        return Util::extract_attachment_ids_from_string($post->post_content);
    }

    /**
     * Find images in custom meta fields
     */
    private function find_meta_images(int $event_id): array {
        global $wpdb;

        $image_ids = [];

        // Get all meta for this post
        $meta_query = $wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta}
             WHERE post_id = %d
             AND meta_value REGEXP '^[0-9]+$|\"[0-9]+\"|\\[[0-9,]+\\]'",
            $event_id
        );

        $meta_values = $wpdb->get_col($meta_query);

        foreach ($meta_values as $meta_value) {
            $extracted_ids = Util::extract_attachment_ids_from_string($meta_value);
            $image_ids = array_merge($image_ids, $extracted_ids);
        }

        return $image_ids;
    }

    /**
     * Find gallery images
     */
    private function find_gallery_images(int $event_id): array {
        // Check for common gallery meta keys
        $gallery_keys = [
            '_tribe_event_gallery',
            'event_gallery',
            '_event_images',
            'gallery'
        ];

        $image_ids = [];

        foreach ($gallery_keys as $key) {
            $gallery_data = get_post_meta($event_id, $key, true);
            if ($gallery_data) {
                $extracted_ids = Util::extract_attachment_ids_from_string($gallery_data);
                $image_ids = array_merge($image_ids, $extracted_ids);
            }
        }

        return $image_ids;
    }

    /**
     * Find venue images that are exclusively used by this event
     */
    private function find_exclusive_venue_images(int $event_id): array {
        // Get venue ID
        $venue_id = get_post_meta($event_id, '_EventVenueID', true);
        if (!$venue_id) {
            return [];
        }

        // Check if venue is used by other events
        global $wpdb;
        $other_events = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta}
             WHERE meta_key = '_EventVenueID'
             AND meta_value = %s
             AND post_id != %d",
            $venue_id,
            $event_id
        ));

        // Only include venue images if this is the only event using the venue
        if ($other_events == 0) {
            $venue_images = [];

            // Featured image
            $featured = get_post_thumbnail_id($venue_id);
            if ($featured) {
                $venue_images[] = $featured;
            }

            // Venue content images
            $content_images = $this->find_content_images($venue_id);
            $venue_images = array_merge($venue_images, $content_images);

            return $venue_images;
        }

        return [];
    }
}
```

### 5. Loader Integration

**File**: `includes/class-loader.php`

Add to the `load_dependencies()` method:

```php
// TEC Auto-Trash Integration (Premium)
if (Premium_License_Manager::is_tec_auto_trash_enabled()) {
    require_once RUMP_PLUGIN_DIR . 'includes/class-tec-auto-trash-service.php';
    require_once RUMP_ADMIN_DIR . 'includes/tec-integration/class-tec-event-trash-handler.php';
    require_once RUMP_ADMIN_DIR . 'includes/tec-integration/class-tec-image-detector.php';
}
```

Add to the `setup_hooks()` method:

```php
// Initialize TEC Auto-Trash Service (Premium)
if (Premium_License_Manager::is_tec_auto_trash_enabled()) {
    TEC_Auto_Trash_Service::get_instance();
}
```

### 6. Settings Integration

**File**: `admin/views/settings.php`

Add premium settings section:

```php
<?php if (Premium_License_Manager::is_premium_enabled()): ?>
<tr>
    <th scope="row">
        <label for="tec_auto_trash_images">
            <?php esc_html_e('Auto-trash Event Images', 'remove-unused-media-pro'); ?>
        </label>
    </th>
    <td>
        <input type="checkbox"
               id="tec_auto_trash_images"
               name="rump_settings[tec_auto_trash_images]"
               value="1"
               <?php checked(1, !empty($settings['tec_auto_trash_images'])); ?> />
        <p class="description">
            <?php esc_html_e('Automatically trash images when The Events Calendar events are trashed. Images will be available in RUMP trash for restoration.', 'remove-unused-media-pro'); ?>
        </p>
        <?php if (!class_exists('Tribe__Events__Main')): ?>
        <p class="description" style="color: #d63638;">
            <?php esc_html_e('Note: The Events Calendar plugin is not active.', 'remove-unused-media-pro'); ?>
        </p>
        <?php endif; ?>
    </td>
</tr>
<?php endif; ?>
```

### 7. Trash Page Integration

**File**: `admin/views/trash.php`

Modify to show source information:

```php
// Add source column to trash table
<th scope="col" class="manage-column column-source">
    <?php esc_html_e('Source', 'remove-unused-media-pro'); ?>
</th>

// In the table body:
<td class="column-source">
    <?php
    $source_label = apply_filters('rump_trash_item_source_label',
        __('Manual', 'remove-unused-media-pro'),
        $item
    );
    echo esc_html($source_label);
    ?>
</td>
```

## Database Schema Updates

### Trash Table Enhancement

**File**: `includes/class-trash-manager.php`

Update the `create_tables()` method to include source tracking:

```sql
CREATE TABLE {$wpdb->prefix}rump_trash (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    attachment_id bigint(20) unsigned NOT NULL,
    original_path text NOT NULL,
    file_size bigint(20) unsigned DEFAULT 0,
    trashed_at datetime NOT NULL,
    source varchar(50) DEFAULT 'manual',
    source_data longtext,
    metadata longtext,
    PRIMARY KEY (id),
    KEY attachment_id (attachment_id),
    KEY trashed_at (trashed_at),
    KEY source (source)
) {$charset_collate};
```

## Testing Strategy

### Unit Tests

Create test files in `tests/` directory:

```
tests/
├── test-tec-auto-trash-service.php
├── test-tec-event-trash-handler.php
└── test-tec-image-detector.php
```

### Integration Tests

1. **TEC Event Creation/Deletion Flow**:

   - Create event with featured image
   - Add content images
   - Trash event via TEC
   - Verify images are in RUMP trash
   - Restore images
   - Verify restoration works

2. **Premium License Testing**:

   - Test with valid premium license
   - Test with invalid/expired license
   - Test feature toggle on/off

3. **Edge Cases**:
   - Events with no images
   - Shared venue images
   - Multiple events with same images
   - Bulk event deletion

### Manual Testing Scenarios

1. **Basic Flow**:

   ```
   1. Enable TEC Auto-Trash in RUMP settings
   2. Create TEC event with featured image and content images
   3. Use TEC's "Move to trash events older than" feature
   4. Verify images appear in RUMP trash page
   5. Restore images from RUMP trash
   6. Verify images are restored correctly
   ```

2. **License Validation**:
   ```
   1. Test with no premium license
   2. Test with expired license
   3. Test with valid license
   4. Verify feature only works with valid license
   ```

## Hooks and Filters

### Action Hooks

```php
// Fired after auto-trash completes
do_action('rump_tec_auto_trash_completed', int $event_id, int $trashed_count, int $failed_count);

// Fired when event is permanently deleted
do_action('rump_tec_event_permanently_deleted', int $event_id);
```

### Filter Hooks

```php
// Modify settings fields
apply_filters('rump_settings_fields', array $fields);

// Customize source labels in trash
apply_filters('rump_trash_item_source_label', string $label, array $trash_item);

// Modify image detection logic
apply_filters('rump_tec_event_images', array $image_ids, int $event_id);
```

## Configuration Options

### Settings

| Setting Key                | Type    | Default | Description                    |
| -------------------------- | ------- | ------- | ------------------------------ |
| `tec_auto_trash_images`    | boolean | false   | Enable/disable auto-trashing   |
| `tec_include_venue_images` | boolean | false   | Include exclusive venue images |
| `tec_trash_gallery_images` | boolean | true    | Include gallery images         |

### Constants

```php
// Maximum number of images to process per event
define('RUMP_TEC_MAX_IMAGES_PER_EVENT', 50);

// Enable debug logging for TEC integration
define('RUMP_TEC_DEBUG_LOGGING', false);
```

## Error Handling

### Logging Strategy

- Use existing `Logger` class
- Log level: INFO for successful operations, ERROR for failures
- Include event ID, image count, and any error messages
- Prefix all logs with `[TEC Auto-Trash]`

### Failure Recovery

- If image trashing fails, log error but continue processing other images
- Provide admin notice if license check fails
- Graceful degradation if TEC is deactivated

## Performance Considerations

### Optimization Strategies

1. **Batch Processing**: Process images in batches to avoid timeout
2. **Caching**: Cache venue exclusivity checks
3. **Database Queries**: Use efficient queries with proper indexing
4. **Hook Priority**: Use appropriate hook priorities to avoid conflicts

### Monitoring

- Track processing time per event
- Monitor database query performance
- Log bulk operation statistics

## Security Considerations

### Permission Checks

- Verify user capabilities before processing
- Check nonces for AJAX operations
- Validate attachment IDs before trashing

### Data Sanitization

- Sanitize all user inputs
- Validate event IDs and attachment IDs
- Escape output in admin interface

## Future Enhancements

### Potential Features

1. **Selective Image Types**: Option to only trash certain image types
2. **Event Series Integration**: Handle event series relationships
3. **Backup Integration**: Create backups before auto-trashing
4. **Bulk Restoration**: Restore all images for an event at once
5. **Statistics Dashboard**: Show auto-trash statistics

### Extension Points

- Plugin API for custom image detection logic
- Webhooks for external system integration
- Integration with other event management plugins

## Implementation Checklist

### Phase 1: Core Implementation

- [ ] Create `TEC_Auto_Trash_Service` class
- [ ] Create `TEC_Event_Trash_Handler` class
- [ ] Create `TEC_Image_Detector` class
- [ ] Update `Premium_License_Manager` with new feature check
- [ ] Integrate with `Loader` class

### Phase 2: Admin Integration

- [ ] Add settings field to admin page
- [ ] Update trash page to show source information
- [ ] Add premium license validation
- [ ] Create admin notices for feature status

### Phase 3: Database Updates

- [ ] Update trash table schema
- [ ] Create migration for existing installations
- [ ] Add database indexes for performance

### Phase 4: Testing & Polish

- [ ] Write unit tests
- [ ] Perform integration testing
- [ ] Add comprehensive error handling
- [ ] Create documentation and help text

### Phase 5: Documentation

- [ ] Update plugin README
- [ ] Create user documentation
- [ ] Add developer hooks documentation
- [ ] Create video tutorials

## Support Considerations

### User Documentation

Create help documentation covering:

- How to enable the feature
- What images are included/excluded
- How to restore trashed images
- Troubleshooting common issues

### Developer Documentation

Document all hooks, filters, and extension points for third-party developers.

### Troubleshooting Guide

Common issues and solutions:

- Feature not working: Check premium license and TEC activation
- Images not trashing: Check WordPress post type detection
- Performance issues: Check batch size configuration

---

This implementation leverages the existing RUMP plugin architecture while adding seamless integration with The Events Calendar's automatic event cleanup functionality. The feature provides users with automated media management while maintaining full control through the existing trash and restoration system.
