# Refactoring Plan: "Wait then Scan" for Guaranteed Accuracy

**Goal:** Ensure the `rump_index_unused` is populated with accurate data by waiting for all verifier indexes to complete population _before_ the main attachment scan begins. This eliminates the race condition where attachments might be scanned and incorrectly marked as unused before their usage is recorded.

## Phases of Operation:

### Phase 1: Verifier Index Population (Monitored)

1.  **New Scan State:** Introduce a new scan state: `'indexing_verifiers'`.

    - This state signifies that the system is actively waiting for, and tracking the progress of, all verifier index population tasks.

2.  **Scan Initiation (`Scanner::initiate_scan()`):**

    - When a scan is initiated (via AJAX call to `rump_initiate_scan` handled by `ScannerHandler`):
      - The `ScanInitializer::initialize_scan()` method **must** ensure all previous scan data and index statuses are cleared.
      - `VerifierManager::initialize_and_populate_verifiers()` is called. This method schedules WP-Cron jobs for each verifier to populate its index in the background. The `rump_index_status` option is initialized here with all verifiers marked as `populated: false`.
      - The main scan state (option `rump_scan_state`) is set with `status: 'indexing_verifiers'`.
      - The total number of verifiers to be indexed is determined from `Verifier_Registry::get_all_verifier_slugs()`.

3.  **Monitoring Indexing Progress (via AJAX Polling to `rump_process_next_batch`):**
    - The client-side JavaScript poller (specifically `processNextScanBatch` in `scan-controls.js` which calls the `rump_process_next_batch` AJAX action) will be the primary driver for progressing through both indexing and scanning phases.
    - **Backend Logic for `Scanner::process_next_batch()` when `scan_state['status'] === 'indexing_verifiers'`:**
      - Read the current `rump_index_status` option.
      - Count how many verifiers are marked as `populated: true` using `Scanner::are_all_verifier_indexes_populated()` (which will return a count or a detailed status).
      - Calculate indexing progress (e.g., "X of Y data sources indexed").
      - If `Scanner::are_all_verifier_indexes_populated()` indicates all verifiers are now `populated: true`:
        - Update `scan_state['status']` to `'in_progress'`.
        - Update the `rump_scan_state` option in the database.
        - **Immediately proceed to process the first batch of attachments within this same execution of `Scanner::process_next_batch()`**.
        - The AJAX response will then reflect the status `'in_progress'` and the results of the first attachment batch.
      - If not all verifiers are populated:
        - The AJAX response includes the current `status: 'indexing_verifiers'` and detailed progress (e.g., `indexed_verifiers_count`, `total_verifiers_count`, names of pending verifiers). The JavaScript will then re-poll.

### Phase 2: Main Attachment Scan & Finalization

**Goal:** Ensure the `rump_index_unused` is populated with accurate data by waiting for all verifier indexes to complete population _before_ the main attachment scan begins. This eliminates the race condition where attachments might be scanned and incorrectly marked as unused before their usage is recorded.

This ensures all verifier tables are populated and ready for querying.

1.  **Attachment Scan (`Scanner::scan_attachments_for_usage`)**:

    - Iterates through all attachments (`Data::get_all_attachments()`).
    - For each attachment, calls `Data::is_attachment_used($attachment_id)`.
      - `Data::is_attachment_used()` iterates through all registered verifiers (obtained via `Verifier_Registry::get_all_verifier_slugs()`).
      - For each verifier, it calls `$verifier->is_used($attachment_id)`.
        - `$verifier->is_used()` queries its _own_ specific index table (e.g., `wp_y2gmjg66_rump_index_featured_images`) to see if the `$attachment_id` is present.
    - If `Data::is_attachment_used()` returns `false`, the attachment is added to `rump_index_unused` via `$this->scan_results->add_item_to_results()`. This entry is definitively accurate.
    - Updates `rump_scan_state` option periodically with progress.

2.  **Scan Completion:**
    - When `Scanner::process_next_batch()` determines all attachments have been processed (`processed >= total`):
      - It sets `scan_state['status'] = 'complete'`.
      - Other completion metadata (duration, `completed_at`) is set.
      - `$this->scan_results->finalize_and_save_results($scan_state)` is called.
    - No separate reconciliation pass is needed.

## Key Code Changes and Responsibilities:

1.  **`Scanner::initiate_scan()` (in `admin/class-scanner.php`):**

    - Modify to set initial `scan_state['status']` to `'indexing_verifiers'`.
    - Ensure `VerifierManager::initialize_and_populate_verifiers()` is reliably called.

2.  **`Scanner::process_next_batch()` (in `admin/class-scanner.php`):**

    - This PHP method, triggered by the `rump_process_next_batch` AJAX action, becomes the central controller for both scan phases.
    - **If `scan_state['status'] === 'indexing_verifiers'`:**
      - It calls `Scanner::are_all_verifier_indexes_populated()` to check completion.
      - If indexes are complete, it transitions state to `'in_progress'`, updates the option, and **proceeds to process the first batch of attachments in the same execution flow.** The method then returns data for this first attachment batch.
      - If indexes are not complete, it returns indexing progress data (e.g., counts, status `'indexing_verifiers'`).
    - **If `scan_state['status'] === 'in_progress'`:**
      - It processes the next batch of attachments as it currently does.
      - If all attachments are processed, it transitions to `'complete'` and finalizes.

3.  **`Scanner::are_all_verifier_indexes_populated()` (New helper method in `admin/class-scanner.php`):**

    - Reads `get_option('rump_index_status', [])`.
    - Compares against `Verifier_Registry::get_all_verifier_slugs()`.
    - Returns an array/object with `all_done: true/false`, `indexed_count`, `total_count`.

4.  **`ScannerHandler::handle_process_next_batch()` (in `admin/includes/scanner/class-scanner-handler.php`):**

    - This AJAX handler calls `Scanner::process_next_batch()`.
    - It must be updated to correctly interpret and format the JSON response when `Scanner::process_next_batch()` returns indexing status details or attachment batch processing details.

5.  **`ScannerHandler::handle_get_current_progress()` (in `admin/includes/scanner/class-scanner-handler.php`):**

    - This method remains primarily a read-only status check.
    - If `scan_state['status'] === 'indexing_verifiers'`, it should call `Scanner::are_all_verifier_indexes_populated()` (or retrieve the counts from the main scan state if `process_next_batch` already updated them there) and provide detailed indexing progress in its AJAX response.
    - It **does not** transition the scan state itself; state transitions are managed by `initiate_scan` and `process_next_batch`.

6.  **JavaScript (`admin/js/dashboard/scan-controls.js`):**
    - The `processNextScanBatch` JavaScript function (which calls the `rump_process_next_batch` AJAX action) will:
      - Receive responses indicating either `'indexing_verifiers'` (with progress counts) or `'in_progress'` (with attachment scan counts).
      - Update the UI to show "Phase 1: Indexing..." or "Phase 2: Scanning attachments..." based on the received status.
    - `checkInitialScanStatus` (which calls `rump_get_current_progress`) helps resume the correct UI state on page load.

## UI/UX Considerations:

- The UI must clearly communicate the two distinct phases based on the status received from `rump_process_next_batch`.
- Progress bars should reflect the current phase (e.g., verifiers indexed, or attachments scanned).
- The "Stop Scan" button functionality needs to be robust for both phases.

## Benefits of this Approach:

- **Guaranteed Accuracy:** The final `rump_index_unused` is built correctly because the attachment scan only begins _after_ all verifier indexes (usage data sources) are fully populated. This directly addresses the potential for race conditions and inaccuracies present in scanning with incomplete data.
- **More Robust and Simpler Core Logic:** By ensuring data completeness upfront, the core scanning logic becomes more straightforward and directly produces an accurate list of unused media. This avoids the need to implement or manage complex corrective or reconciliation steps that would be necessary if scanning occurred with provisional data.
- **Clear User Expectation:** Users will see distinct indexing and scanning phases, making the process more transparent and understandable. They will know that the system is thoroughly checking all data sources before determining the final list of unused attachments.

This refactoring makes the scan process more robust and its results inherently trustworthy upon completion.

```mermaid
graph LR
    A[Start] --> B[Indexing Verifiers]
    B --> C[Scanning Attachments]
    C --> D[Complete]
</mermaid>
```
