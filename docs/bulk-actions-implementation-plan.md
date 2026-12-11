# Bulk Actions Implementation Plan

_Delete All / Move All To Trash Feature_

## Overview

Add WordPress-style progressive selection to allow users to process ALL unused media items, not just those on the current page. The feature will respect the existing **"Move to Trash" checkbox** setting to determine the operation type.

## User Flow

### 1. Progressive Selection Pattern

```
┌─ User selects items on page ─┐
│                              │
└─► "50 items selected on this page. Select all 2,847 items?"
                              │
                              └─► User clicks "Select all"
                                              │
                                              └─► Bulk actions now apply to ALL items
```

### 2. Enhanced Confirmation

- Show exact counts: "This will process 2,847 unused files"
- Show operation type based on checkbox: "Move to Trash" vs "Permanently Delete"
- Show total size: "Total size: 1.2 GB"
- For large operations (>100 items): Require typing "CONFIRM" to proceed

### 3. Progress Indication

- Modal with progress bar
- "Processing 245 of 2,847 items..."
- Cancel button (stops after current batch)

## Implementation

### Phase 1: UI Changes

#### A. Progressive Selection Banner

**Location:** After items-per-page dropdown, before table
**File:** `admin/views/results/main.php`

```html
<div id="rump-selection-banner" style="display: none;">
  <div class="rump-selection-info">
    <p>
      <span id="rump-selected-count">0</span> items selected on this page.
      <a href="#" id="rump-select-all-items"
        >Select all <span id="rump-total-items">0</span> items?</a
      >
    </p>
  </div>
  <div class="rump-all-selected-info" style="display: none;">
    <p>
      <strong
        >All <span id="rump-all-selected-count">0</span> items selected.</strong
      >
      <a href="#" id="rump-clear-selection">Clear selection</a>
    </p>
  </div>
</div>
```

#### B. Enhanced Action Buttons (Replace existing buttons)

**Current Location:** `.rump-action-buttons` in tablenav
**Modification:** Add "Process All" button that respects trash checkbox

```html
<div class="rump-action-buttons rump-action-buttons-top">
  <button id="rump-select-all" class="button">
    <?php echo esc_html__('Select All on Page', 'remove-unused-media-pro'); ?>
  </button>
  <button id="rump-deselect-all" class="button">
    <?php echo esc_html__('Deselect All', 'remove-unused-media-pro'); ?>
  </button>
  <button id="rump-delete-selected" class="button button-primary">
    <span class="rump-action-text-selected">
      <?php echo !empty($settings['move_to_trash'])
        ? esc_html__('Move Selected to Trash', 'remove-unused-media-pro')
        : esc_html__('Delete Selected', 'remove-unused-media-pro'); ?>
    </span>
  </button>
  <button
    id="rump-delete-all"
    class="button button-secondary"
    style="display: none;">
    <span class="rump-action-text-all">
      <?php echo !empty($settings['move_to_trash'])
        ? esc_html__('Move ALL to Trash', 'remove-unused-media-pro')
        : esc_html__('Delete ALL', 'remove-unused-media-pro'); ?>
    </span>
  </button>
</div>
```

#### C. Enhanced Confirmation Modal

**File:** Add to `admin/views/results/main.php`

```html
<div id="rump-enhanced-confirm-modal" class="rump-modal" style="display: none;">
  <div class="rump-modal-content">
    <div class="rump-modal-header">
      <h3 id="rump-confirm-title">Confirm Action</h3>
    </div>
    <div class="rump-modal-content-inner">
      <div class="rump-confirm-details">
        <p id="rump-confirm-message"></p>
        <div class="rump-confirm-stats">
          <strong>Items to process:</strong>
          <span id="rump-confirm-count">0</span><br />
          <strong>Total size:</strong> <span id="rump-confirm-size">0 MB</span
          ><br />
          <strong>Operation:</strong>
          <span id="rump-confirm-operation">Delete</span>
        </div>
      </div>
      <div class="rump-confirm-input" style="display: none;">
        <p><strong>Type "CONFIRM" to proceed:</strong></p>
        <input type="text" id="rump-confirm-text" placeholder="CONFIRM" />
      </div>
    </div>
    <div class="rump-modal-footer">
      <button class="button button-secondary" id="rump-cancel-confirm">
        Cancel
      </button>
      <button class="button button-primary" id="rump-proceed-confirm" disabled>
        <span id="rump-proceed-text">Proceed</span>
      </button>
    </div>
  </div>
</div>
```

#### D. Progress Modal

**File:** Add to `admin/views/results/main.php`

```html
<div id="rump-progress-modal" class="rump-modal" style="display: none;">
  <div class="rump-modal-content">
    <div class="rump-modal-header">
      <h3>Processing Items</h3>
    </div>
    <div class="rump-modal-content-inner">
      <div class="rump-progress">
        <div class="rump-progress-bar" style="width: 0%"></div>
      </div>
      <p id="rump-progress-text">Processing 0 of 0 items...</p>
      <p id="rump-progress-operation"></p>
    </div>
    <div class="rump-modal-footer">
      <button class="button" id="rump-cancel-bulk">Cancel</button>
    </div>
  </div>
</div>
```

### Phase 2: JavaScript Changes

#### A. Enhanced Selection State Management

**File:** `admin/js/results/results-actions.js` (modify existing)

```javascript
// Add to existing elements object
const elements = {
  // ... existing elements ...
  trashSettingCheckbox: document.getElementById("rump-move-to-trash"),
  selectionBanner: document.getElementById("rump-selection-banner"),
  selectAllItemsBtn: document.getElementById("rump-select-all-items"),
  deleteAllBtn: document.getElementById("rump-delete-all"),
  actionTextSelected: document.querySelector(".rump-action-text-selected"),
  actionTextAll: document.querySelector(".rump-action-text-all"),
};

// Add bulk action state
const bulkState = {
  selectedCount: 0,
  totalItems: 0,
  allSelected: false,

  init() {
    this.totalItems =
      parseInt(document.querySelector("#rump-total-count")?.textContent) || 0;
    this.bindEvents();
    this.updateTrashLabels(); // Initial update
  },

  updateSelectionBanner() {
    const banner = elements.selectionBanner;
    const selectedInfo = banner.querySelector(".rump-selection-info");
    const allSelectedInfo = banner.querySelector(".rump-all-selected-info");

    if (this.allSelected) {
      selectedInfo.style.display = "none";
      allSelectedInfo.style.display = "block";
      allSelectedInfo.querySelector("#rump-all-selected-count").textContent =
        this.totalItems;
      elements.deleteAllBtn.style.display = "inline-block";
    } else if (this.selectedCount > 0) {
      selectedInfo.style.display = "block";
      allSelectedInfo.style.display = "none";
      selectedInfo.querySelector("#rump-selected-count").textContent =
        this.selectedCount;
      selectedInfo.querySelector("#rump-total-items").textContent =
        this.totalItems;
      banner.style.display = "block";
      elements.deleteAllBtn.style.display = "none";
    } else {
      banner.style.display = "none";
      elements.deleteAllBtn.style.display = "none";
      this.allSelected = false;
    }
  },

  selectAll() {
    this.allSelected = true;
    this.updateSelectionBanner();
  },

  updateTrashLabels() {
    const isTrash = elements.trashSettingCheckbox?.checked || false;
    const selectedText = isTrash ? "Move Selected to Trash" : "Delete Selected";
    const allText = isTrash ? "Move ALL to Trash" : "Delete ALL";

    if (elements.actionTextSelected)
      elements.actionTextSelected.textContent = selectedText;
    if (elements.actionTextAll) elements.actionTextAll.textContent = allText;
  },
};

// Add event listeners
elements.trashSettingCheckbox?.addEventListener("change", () => {
  bulkState.updateTrashLabels();
});

elements.selectAllItemsBtn?.addEventListener("click", (e) => {
  e.preventDefault();
  bulkState.selectAll();
});

elements.deleteAllBtn?.addEventListener("click", () => {
  handleDeleteAllAction();
});
```

#### B. Enhanced Confirmation Logic

```javascript
function showEnhancedConfirmation(itemCount, isAll = false) {
  const modal = document.getElementById("rump-enhanced-confirm-modal");
  const isTrash = elements.trashSettingCheckbox?.checked || false;
  const operation = isTrash ? "Move to Trash" : "Permanently Delete";
  const verb = isTrash ? "move" : "delete";
  const scope = isAll ? "ALL" : "selected";

  // Update modal content
  modal.querySelector(
    "#rump-confirm-title"
  ).textContent = `Confirm ${operation}`;
  modal.querySelector(
    "#rump-confirm-message"
  ).textContent = `Are you sure you want to ${verb} ${scope} items?`;
  modal.querySelector("#rump-confirm-count").textContent = itemCount;
  modal.querySelector("#rump-confirm-operation").textContent = operation;

  // Show confirmation input for large operations
  const confirmInput = modal.querySelector(".rump-confirm-input");
  const proceedBtn = modal.querySelector("#rump-proceed-confirm");

  if (itemCount > 100) {
    confirmInput.style.display = "block";
    proceedBtn.disabled = true;

    // Enable proceed button when CONFIRM is typed
    const textInput = modal.querySelector("#rump-confirm-text");
    textInput.value = "";
    textInput.addEventListener("input", () => {
      proceedBtn.disabled = textInput.value.toUpperCase() !== "CONFIRM";
    });
  } else {
    confirmInput.style.display = "none";
    proceedBtn.disabled = false;
  }

  modal.style.display = "block";

  return new Promise((resolve) => {
    proceedBtn.onclick = () => {
      modal.style.display = "none";
      resolve(true);
    };

    modal.querySelector("#rump-cancel-confirm").onclick = () => {
      modal.style.display = "none";
      resolve(false);
    };
  });
}

async function handleDeleteAllAction() {
  const confirmed = await showEnhancedConfirmation(bulkState.totalItems, true);
  if (!confirmed) return;

  const isTrash = elements.trashSettingCheckbox?.checked || false;

  // Start batch processing
  startBatchProcess("process_all", {
    action_type: isTrash ? "trash_all" : "delete_all",
    total_items: bulkState.totalItems,
  });
}
```

### Phase 3: Backend Changes

#### A. Modify Existing AJAX Handlers

**File:** `admin/class-admin.php`

```php
// Add to register_ajax_handlers() method
'rump_process_all_items' => 'ajax_process_all_items',
'rump_bulk_progress' => 'ajax_bulk_progress',
'rump_cancel_bulk' => 'ajax_cancel_bulk',
```

#### B. Process All Handler

```php
/**
 * Handle processing all items (trash or delete)
 */
public function ajax_process_all_items(): void {
  check_ajax_referer('rump_nonce', 'nonce');

  if (!Util::current_user_can_manage()) {
    wp_send_json_error(['message' => 'Insufficient permissions']);
  }

  $action_type = sanitize_text_field($_POST['action_type'] ?? ''); // 'trash_all' or 'delete_all'
  $batch_size = 25; // Process in smaller batches for safety

  // Validate action type
  if (!in_array($action_type, ['trash_all', 'delete_all'])) {
    wp_send_json_error(['message' => 'Invalid action type']);
  }

  // Get all unused items from current scan results
  $unused_data = Data::get_unused_media_data();
  if (!$unused_data || empty($unused_data['items'])) {
    wp_send_json_error(['message' => 'No scan data available. Please run a scan first.']);
  }

  $total_items = count($unused_data['items']);
  if ($total_items === 0) {
    wp_send_json_error(['message' => 'No unused items found to process.']);
  }

  // Create batch processing session
  $batch_id = wp_generate_uuid4();
  $progress_data = [
    'total' => $total_items,
    'processed' => 0,
    'action' => $action_type,
    'status' => 'running',
    'batch_size' => $batch_size,
    'items' => array_column($unused_data['items'], 'id'), // Store just IDs
    'errors' => [],
    'started_at' => time()
  ];

  set_transient("rump_bulk_progress_{$batch_id}", $progress_data, 2 * HOUR_IN_SECONDS);

  wp_send_json_success([
    'batch_id' => $batch_id,
    'total' => $total_items,
    'action' => $action_type
  ]);
}
```

#### C. Batch Progress Handler

```php
/**
 * Handle batch progress and processing
 */
public function ajax_bulk_progress(): void {
  check_ajax_referer('rump_nonce', 'nonce');

  $batch_id = sanitize_text_field($_POST['batch_id'] ?? '');
  if (empty($batch_id)) {
    wp_send_json_error(['message' => 'Invalid batch ID']);
  }

  $progress = get_transient("rump_bulk_progress_{$batch_id}");
  if (!$progress) {
    wp_send_json_error(['message' => 'Batch session expired or not found']);
  }

  // Check if cancelled
  if ($progress['status'] === 'cancelled') {
    wp_send_json_success($progress);
    return;
  }

  // Process next batch if still running
  if ($progress['status'] === 'running' && $progress['processed'] < $progress['total']) {
    $this->process_next_batch($batch_id, $progress);
    $progress = get_transient("rump_bulk_progress_{$batch_id}"); // Get updated progress
  }

  wp_send_json_success($progress);
}

/**
 * Process the next batch of items
 */
private function process_next_batch($batch_id, &$progress): void {
  $batch_size = $progress['batch_size'];
  $start_index = $progress['processed'];
  $items_to_process = array_slice($progress['items'], $start_index, $batch_size);

  $results_handler = new ResultsHandler();
  $processed_in_batch = 0;

  foreach ($items_to_process as $attachment_id) {
    try {
      if ($progress['action'] === 'trash_all') {
        $result = $results_handler->trash_attachment($attachment_id);
      } else {
        $result = $results_handler->delete_attachment($attachment_id);
      }

      if (!$result['success']) {
        $progress['errors'][] = "Failed to process attachment {$attachment_id}: " . $result['message'];
      }

    } catch (Exception $e) {
      $progress['errors'][] = "Error processing attachment {$attachment_id}: " . $e->getMessage();
    }

    $processed_in_batch++;
    $progress['processed']++;

    // Prevent timeout on large operations
    if (time() - $progress['started_at'] > 25) { // Stop before 30s limit
      break;
    }
  }

  // Update status
  if ($progress['processed'] >= $progress['total']) {
    $progress['status'] = 'complete';
    $progress['completed_at'] = time();
  }

  // Save updated progress
  set_transient("rump_bulk_progress_{$batch_id}", $progress, 2 * HOUR_IN_SECONDS);
}
```

#### D. Cancel Handler

```php
/**
 * Cancel bulk processing
 */
public function ajax_cancel_bulk(): void {
  check_ajax_referer('rump_nonce', 'nonce');

  $batch_id = sanitize_text_field($_POST['batch_id'] ?? '');
  if (empty($batch_id)) {
    wp_send_json_error(['message' => 'Invalid batch ID']);
  }

  $progress = get_transient("rump_bulk_progress_{$batch_id}");
  if (!$progress) {
    wp_send_json_error(['message' => 'Batch not found']);
  }

  $progress['status'] = 'cancelled';
  $progress['cancelled_at'] = time();

  set_transient("rump_bulk_progress_{$batch_id}", $progress, 2 * HOUR_IN_SECONDS);

  wp_send_json_success(['message' => 'Operation cancelled successfully']);
}
```

### Phase 4: CSS Updates

#### A. Selection Banner Styles

**File:** `admin/css/admin-styles.css`

```css
/* Add to results page section */
.unused-media_page_remove-unused-media-pro-results {
  .rump-selection-banner {
    background: #f0f6fc;
    border: 1px solid #c3dafe;
    border-radius: 4px;
    padding: 10px 15px;
    margin-bottom: 15px;

    p {
      margin: 0;
      font-size: 14px;
    }

    a {
      color: #0073aa;
      text-decoration: none;

      &:hover {
        text-decoration: underline;
      }
    }

    .rump-all-selected-info {
      background: #d1ecf1;
      border-color: #bee5eb;
      padding: 8px 12px;
      border-radius: 3px;

      strong {
        color: #0c5460;
      }
    }
  }

  .rump-enhanced-confirm-modal {
    .rump-confirm-details {
      margin-bottom: 20px;

      .rump-confirm-stats {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 4px;
        margin-top: 15px;
        border-left: 4px solid #0073aa;
      }
    }

    .rump-confirm-input {
      margin-top: 20px;

      input {
        width: 100%;
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 4px;
        margin-top: 8px;
      }
    }
  }

  .rump-progress {
    width: 100%;
    height: 20px;
    background: #f1f1f1;
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 15px;

    .rump-progress-bar {
      height: 100%;
      background: linear-gradient(90deg, #0073aa, #005a87);
      transition: width 0.3s ease;
      border-radius: 10px;
    }
  }
}
```

## Files to Modify

### Frontend

- `admin/views/results/main.php` - Add UI elements (selection banner, modals)
- `admin/js/results/results-actions.js` - Enhance existing bulk actions
- `admin/css/admin-styles.css` - Add new styles for selection and progress

### Backend

- `admin/class-admin.php` - Add new AJAX handlers
- `admin/includes/results/class-results-handler.php` - Ensure methods return proper status

## Key Changes from Original Plan

1. **Respects Existing UI Pattern**: Uses the "Move to Trash" checkbox instead of duplicate dropdown options
2. **Dynamic Button Labels**: Button text changes based on trash checkbox state
3. **Progressive Selection**: Shows "Select all X items" option when items are selected on page
4. **Existing Code Integration**: Builds on existing `results-actions.js` and button structure
5. **Consistent Behavior**: All operations (selected vs all) respect the same trash/delete setting

## Testing Checklist

- [ ] Progressive selection shows/hides correctly
- [ ] Button labels update when trash checkbox changes
- [ ] "Process All" button appears only when all items selected
- [ ] Enhanced confirmation works for large operations (>100 items)
- [ ] Progress modal updates correctly during processing
- [ ] Cancel functionality works mid-process
- [ ] Trash vs delete operations work correctly
- [ ] Batch processing handles timeouts gracefully
- [ ] Error handling for individual item failures
- [ ] Memory usage acceptable for large datasets (1000+ items)

## Estimated Development Time

- **Phase 1:** 3-4 hours (UI integration with existing elements)
- **Phase 2:** 4-5 hours (JavaScript enhancement)
- **Phase 3:** 5-6 hours (Backend with error handling)
- **Phase 4:** 2-3 hours (CSS styling)
- **Testing & Polish:** 3-4 hours

**Total:** 17-22 hours

## Notes

- Maintains backward compatibility with existing functionality
- Reuses existing confirmation patterns and UI elements
- Follows WordPress admin UI conventions
- Ensures security with proper nonce verification
- Handles edge cases (timeouts, cancellation, errors gracefully)
