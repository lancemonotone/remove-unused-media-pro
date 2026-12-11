# TEC Orphan Detection Consolidation Plan

## Problem Statement

The current TEC (The Events Calendar) orphan detection system suffers from:

1. **Code Duplication** - Multiple validation approaches doing similar work
2. **Unused Sophisticated Logic** - 147 lines of metadata validation that's disabled
3. **Technical Debt** - Disabled fallback systems due to interface issues
4. **Maintenance Overhead** - Multiple codepaths for the same functionality

## Current Architecture Issues

### Duplicated Functionality

**Location 1: TEC_Orphan_Filter (DISABLED - 435 lines)**

- File: `admin/includes/premium/class-tec-orphan-filter.php`
- Sophisticated metadata validation with modern/legacy TEC indicators
- Per-item validation during verifier indexing
- **STATUS**: Disabled due to interface signature mismatch

**Location 2: TEC_Orphan_Detector (ACTIVE - 201 lines)**

- File: `admin/includes/premium/class-tec-orphan-detector.php`
- Simple post type checking with bulk SQL queries
- Pre-scan phase detection
- **STATUS**: Working but validation is too simple

**Location 3: TEC_Orphan_Attachment_Checker (DEPRECATED - 115 lines)**

- File: `admin/includes/premium/class-tec-orphan-attachment-checker.php`
- Individual post checking utility
- **STATUS**: Legacy code, not used anywhere

### Interface Issues

**Problem**: `TEC_Orphan_Filter` implements `Index_Validation_Interface` but has signature mismatch:

**Interface expects:**

```php
public function should_exclude_from_index(object $raw_item_from_db, array $extracted_index_data, string $verifier_slug, \wpdb $wpdb): bool;
```

**Filter implements:**

```php
public function should_exclude_from_index($raw_item, array $extracted_data, string $verifier_slug, \wpdb $wpdb): bool;
```

**Result**: Entire fallback system disabled to avoid fatal errors.

## Current Detection Logic Comparison

### Simple Logic (Currently Used)

```sql
-- TEC_Orphan_Detector query
WHERE p.post_type IN ('tribe_events', 'event')
AND te.post_id IS NULL
```

**Issues:**

- Treats ALL 'event' posts as TEC events
- No validation for legacy TEC metadata
- Could include false positives from other event plugins

### Sophisticated Logic (Currently Unused)

```php
// TEC_Orphan_Filter metadata validation
$modern_tec_indicators = [
    '_EventStartDate', '_EventEndDate', '_EventVenueID',
    '_EventOrganizerID', '_EventAllDay', '_EventTimezone', '_tribe_events_cat'
];

$legacy_tec_indicators = [
    'event_address', 'event_city', 'event_state', 'event_zip',
    'event_venue', 'event_location', 'event_sdatetime', 'event_edatetime',
    'event_website', 'event_cnumber'
];
```

**Benefits:**

- Distinguishes real TEC events from other plugins
- Validates both modern and legacy TEC metadata
- More accurate orphan detection

## Proposed Solution: Consolidation

### Goal

Create a single, enhanced TEC orphan detection system that:

1. Uses sophisticated validation
2. Maintains performance benefits of bulk queries
3. Eliminates code duplication
4. Removes unused/disabled code

### Implementation Plan

#### Step 1: Enhance TEC_Orphan_Detector

**Update Query with Metadata Validation:**

```sql
SELECT DISTINCT pm.meta_value as attachment_id
FROM {postmeta_table} pm
JOIN {posts_table} p ON pm.post_id = p.ID
LEFT JOIN {tec_events_table} te ON p.ID = te.post_id
WHERE pm.meta_key IN ('_thumbnail_id', '_custom_field_image', '_event_image')
AND (
    p.post_type = 'tribe_events' OR
    (p.post_type = 'event' AND EXISTS (
        SELECT 1 FROM {postmeta_table} pm_check
        WHERE pm_check.post_id = p.ID
        AND pm_check.meta_key IN ('event_address', 'event_city', 'event_venue', '_EventStartDate', '_EventEndDate')
        AND pm_check.meta_value != ''
    ))
)
AND te.post_id IS NULL
AND pm.meta_value REGEXP '^[0-9]+$'
AND pm.meta_value > 0
AND p.post_status IN ('publish', 'future', 'draft', 'pending', 'private')
```

**Benefits:**

- ✅ Maintains both 'tribe_events' and 'event' post types
- ✅ Adds sophisticated validation via SQL
- ✅ Single query for performance
- ✅ More accurate than current simple logic

#### Step 2: Remove Unused/Disabled Code

**Files to Delete:**

1. `admin/includes/premium/class-tec-orphan-filter.php` (435 lines)
2. `admin/includes/premium/class-tec-orphan-attachment-checker.php` (115 lines)
3. `admin/includes/scanner/interface-index-validator.php` (if not used elsewhere)

**Code to Remove from Loader:**

```php
// Remove from class-loader.php
// Load TEC Orphan Filter (new consolidated implementation)
// TEMPORARILY DISABLED: Causing fatal error with Index_Validation_Interface
// Will be replaced with new pre-scan detector approach

// Remove from register_premium_validators() method
// TEMPORARILY DISABLED: Old filter approach being replaced with pre-scan detectors
```

#### Step 3: Update Abstract_Verifier

**Simplify Cache Lookup Logic:**
Since we're removing the fallback, the `should_skip_indexing_item()` method can be simplified to only check the orphan cache, removing the validator registry fallback.

**Current:**

```php
protected function should_skip_indexing_item($raw_item_from_db, array $extracted_index_data): bool {
    // Check premium orphan cache
    if ($this->is_attachment_in_orphan_cache($extracted_index_data)) {
        return true;
    }

    // Fallback to validator registry (complex logic)
    // ... 20+ lines of fallback code ...
}
```

**Simplified:**

```php
protected function should_skip_indexing_item($raw_item_from_db, array $extracted_index_data): bool {
    // Check premium orphan cache only
    return $this->is_attachment_in_orphan_cache($extracted_index_data);
}
```

### Testing Requirements

#### Verification Points

1. **Attachment 875** should still be detected as orphaned (from Post 115)
2. **Post types** - Both 'tribe_events' and 'event' should be checked
3. **Metadata validation** - Only true TEC events should be detected
4. **Performance** - Single bulk query should be faster than individual checks
5. **False positives** - Non-TEC 'event' posts should be excluded

#### Test Cases

1. Modern TEC event (post_type = 'tribe_events') → Should be detected
2. Legacy TEC event with metadata (post_type = 'event' + TEC metadata) → Should be detected
3. Non-TEC event post (post_type = 'event' without TEC metadata) → Should NOT be detected
4. Post 115 → Attachment 875 → Should still be detected as orphaned

## Expected Outcomes

### Code Reduction

- **Remove**: ~550 lines of unused/disabled code
- **Enhance**: ~40 lines in detector with better SQL
- **Simplify**: ~20 lines removed from Abstract_Verifier
- **Net Result**: -530 lines, better functionality

### Performance Improvement

- **Before**: Pre-scan + individual fallback validations
- **After**: Enhanced pre-scan only
- **Benefit**: Faster scans, no per-item database queries

### Maintenance Benefits

- Single source of truth for TEC orphan detection
- No disabled/unused code to maintain
- No interface compatibility issues
- Consistent validation across all scenarios

### Accuracy Improvement

- **Before**: Simple post type check (potential false positives)
- **After**: Sophisticated metadata validation in SQL
- **Benefit**: More accurate orphan detection

## Implementation Order

1. **Test Current Fix** - Verify attachment 875 detection works
2. **Enhance Detector** - Add sophisticated SQL validation
3. **Test Enhanced Logic** - Verify accuracy and performance
4. **Remove Unused Code** - Delete disabled files and code
5. **Simplify Verifier Logic** - Remove fallback complexity
6. **Final Testing** - Complete scan verification

## Backward Compatibility

This consolidation maintains full backward compatibility:

- All current functionality preserved
- Both modern and legacy TEC events supported
- Same attachment detection results
- No API changes for external code

## Files Modified

### Enhanced

- `admin/includes/premium/class-tec-orphan-detector.php` - Enhanced SQL query
- `admin/verification-strategies/class-abstract-verifier.php` - Simplified cache logic
- `includes/class-loader.php` - Removed disabled registration code

### Deleted

- `admin/includes/premium/class-tec-orphan-filter.php`
- `admin/includes/premium/class-tec-orphan-attachment-checker.php`
- `admin/includes/scanner/interface-index-validator.php` (if unused elsewhere)

## Risk Assessment

**Low Risk Changes:**

- Enhancing SQL query (testable, reversible)
- Removing unused code (no functional impact)

**Medium Risk Changes:**

- Removing fallback system (could affect edge cases)
- Simplifying verifier logic (changes scan behavior)

**Mitigation:**

- Thorough testing before implementation
- Database backup before changes
- Ability to revert detector query if needed

## Success Criteria

✅ Attachment 875 still detected as orphaned  
✅ No false positives from non-TEC event plugins  
✅ Scan performance maintained or improved  
✅ Code complexity significantly reduced  
✅ No new errors in debug logs  
✅ All existing TEC orphan detection functionality preserved
