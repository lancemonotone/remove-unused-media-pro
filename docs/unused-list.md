## Summary: Refactoring RUMP Scan Results Data Handling for Dynamic Updates

### Initial Context & Problem

- The RUMP Scan Results page primarily uses a transient (`remove_unused_media_pro_scan_results`) to cache data.
- This cached data originates from `Data::get_unused_media_data()`.
- `Data::get_unused_media_data()` relies on:
  - The `wp_rump_unused_media_index` database table (for attachment IDs from the last scan).
  - Another transient (`rump_media_usage_stats`) for some summary figures.
- **Key Issue:** If a media item (previously listed as "unused") is trashed and then restored (e.g., from WordPress Media Library trash), it does **not** automatically reappear on the RUMP Scan Results list without a new scan. This behavior is contrary to the desired outcome.

### User's Core Requirement

- The Scan Results list needs to be more dynamic.
- Specifically, when a previously "unused" item is trashed and subsequently restored, it **should reappear** on the Scan Results list if it is still, in fact, unused.
- This reappearance should occur **without requiring a completely new scan**.
- The list should reflect a reasonably current status of "unused" items, taking into account recent restorations.

### Evolution of Refactoring Ideas

#### 1. Initial Idea (Considered Too Rigid)

- **Proposal:** Enhance `wp_rump_unused_media_index` with a `rump_status` column. The Scan Results page would then only display items with `rump_status = 'scanned_unused'`.
- **Outcome:** While this improved the table as a source of truth for RUMP's actions, it meant that once an item's status changed (e.g., to 'trashed'), it wouldn't reappear on the list even if restored, until a new scan was performed. This was the opposite of the user's goal.

#### 2. Revised Approach (Current Proposal for "Managed Dynamism")

This approach aims to allow restored items to reappear by performing targeted re-verification.

- **`wp_rump_unused_media_index` Table:**

  - **Purpose:** Primarily stores `attachment_id`s of items that the _last complete scan_ identified as unused.
  - **Key Columns:** `attachment_id`, `scan_timestamp` (when the item was last confirmed unused by a full scan).

- **New Transient: `rump_pending_reverification`:**

  - **Purpose:** A short-lived list of `attachment_id`s that have been restored (from WP Trash or RUMP's internal trash) since the main Scan Results display cache was last built. These are candidates for re-evaluation.

- **Refactored `Data::get_unused_media_data()` Logic:**

  1.  **Get Base List:** Query `wp_rump_unused_media_index` for all `attachment_id`s. Exclude any items currently in WordPress trash (i.e., `post_status = 'trash'` in `wp_posts`). This forms the "base list from scan."
  2.  **Get Items for Re-verification:** Retrieve `attachment_id`s from the `rump_pending_reverification` transient.
  3.  **Re-verify Restored Items:** For each ID from the `rump_pending_reverification` transient (if not currently in WP trash):
      - Perform the potentially expensive `Data::is_attachment_used()` check.
      - If it's still unused, add it to a "still unused restored items" list.
  4.  **Combine Lists:** The final list of items to display is the union of the "base list from scan" and the "still unused restored items."
  5.  **Calculate Aggregates:** Determine `count` and `total_size` from this final combined list.
  6.  **Cleanup:** Clear the `rump_pending_reverification` transient after processing.

- **Main Display Transient (`remove_unused_media_pro_scan_results`):**

  - **Purpose:** Caches the complete output (final list, counts, sizes, last full scan timestamp) from the refactored `Data::get_unused_media_data()`.

- **Invalidation Strategy for `remove_unused_media_pro_scan_results`:**
  - **Trashing an item:** Clear the transient. (The item, now in WP trash, would be excluded by step 1 of `Data::get_unused_media_data()` on the next page load).
  - **Restoring an item:** Add the item's ID to `rump_pending_reverification` and clear the main display transient. (On the next page load, `Data::get_unused_media_data()` will attempt to re-verify it via step 3).
  - **New Scan Completes:** Rebuild `wp_rump_unused_media_index` and clear/rebuild the display transient.

### Goal of the Current "Managed Dynamism" Proposal

- Make the Scan Results list reflect restorations without a full rescan.
- Achieve this by performing targeted re-verification only on recently restored items.
- Balance dynamism with performance by:
  - Caching the assembled results in the main display transient.
  - Limiting intensive `Data::is_attachment_used()` checks to a small subset of items.
- The "Scan completed on..." date displayed on the results page would refer to the date of the _last full scan_, but the list itself could include items re-verified more recently.

---

We can resume our discussion from this point, focusing on the implementation details and potential edge cases of this "managed dynamism" model.

```
+--------------------------------------------+
| User Request for RUMP Scan Results Page    |
+--------------------------------------------+
                 |
                 v
+--------------------------------------------+
| admin/views/results/main.php               |
|--------------------------------------------|
| 1. Try to get data from TRANSIENT:         |
|    'remove_unused_media_pro_scan_results'  |
+--------------------------------------------+
     |        |
(Cache HIT)   (Cache MISS / Invalid)
     |        |
     |        v
     |  +------------------------------------------+
     |  | 2. Call Data::get_unused_media_data()    |
     |  |------------------------------------------|
     |  | a. Check if DB TABLE exists:             |
     |  |    'wp_rump_unused_media_index'          |
     |  |    (If not, return empty)                |
     |  |                                          |
     |  | b. Get 'unused_size' & 'timestamp' from  |
     |  |    TRANSIENT: 'rump_media_usage_stats'   |
     |  |                                          |
     |  | c. Query DB TABLE:                       |
     |  |    'wp_rump_unused_media_index'          |
     |  |    to get all 'attachment_id's           |
     |  |                                          |
     |  | d. For each 'attachment_id':             |
     |  |    Call Data::get_attachment_details(id) |
     |  |    (reads from wp_posts & wp_postmeta)   |
     |  |    to get title, filename, URL, etc.     |
     |  |                                          |
     |  | e. Assemble final list of items with     |
     |  |    details, count, precalculated size,   |
     |  |    and timestamp.                        |
     |  +------------------------------------------+
     |        |
     | <------(Data from DB / Data::get_unused_media_data())
     |
     v
+--------------------------------------------+
| Display Results List on Page               |
| (Using data from Cache or DB)              |
+--------------------------------------------+

-------------------------------------------------+

+-------------------------------------------------+
| User Clicks "Move to Trash" on Results Page     |
| (or single item "Move to Trash" button)         |
+-------------------------------------------------+
                  |
                  v
+-------------------------------------------------+
| JavaScript (results-actions.js):                |
| - Collects selected attachment ID(s)            |
| - AJAX POST to 'rump_delete_media' action       |
|   (sends IDs and nonce)                         |
+-------------------------------------------------+
                  |
                  v
+--------------------------------------------------------------------+
| PHP AJAX Handler (ResultsHandler::ajax_delete_unused_media()):    |
|--------------------------------------------------------------------|
| 1. Validate Nonce & User Permissions.                              |
| 2. Retrieve Plugin Settings (to check 'move_to_trash',            |
|    'backup_before_delete', 'sql_backup' options).                  |
|                                                                    |
| 3. IF Backup Options Enabled:                                      |
|    - Backup_Manager::backup_files(ids)  ---> [File System Backups] |
|    - Backup_Manager::backup_sql_data(ids) ---> [DB Backup Tables]  |
|      (These are RUMP's own backup mechanisms)                      |
|                                                                    |
| 4. For each Attachment ID in the request:                          |
|    a. IF 'Move to Trash' setting is ON:                            |
|       i. Trash_Manager::add_to_trash(id)                           |
|          ---> Modifies DB TABLE: 'wp_rump_trash_items'             |
|               (RUMP's internal record of trashed items)            |
|      ii. wp_trash_post(id)                                         |
|          ---> Modifies DB TABLE: 'wp_posts'                        |
|               (Sets post_status to 'trash')                        |
|               ***************************************************  |
|               * INTERSECTION with Scan Results Flow:            *  |
|               * - 'wp_posts' is read by                         *  |
|               *   'Data::get_attachment_details()' when         *  |
|               *   Scan Results list is built.                   *  |
|               * - A *future scan* will see this item as         *  |
|               *   'trash' status, affecting its "unused" calc.  *  |
|               ***************************************************  |
|    b. ELSE (if 'Move to Trash' is OFF - Permanent Delete):         |
|       (This part of flow is for direct delete, not just trash)     |
|       - wp_delete_attachment(id, true) // true = force delete     |
|         ---> Modifies DB TABLE: 'wp_posts', 'wp_postmeta' (deletes)|
|              Deletes files from server.                            |
|              (Also an INTERSECTION as data is removed)             |
|                                                                    |
| 5. Send JSON Response (success/failure message).                   |
+--------------------------------------------------------------------+
                  |
                  v
+-------------------------------------------------+
| JavaScript (results-actions.js):                |
| - Handles AJAX response (e.g., shows notice).   |
| - May visually remove item from current view.   |
+-------------------------------------------------+

```

Key:
---> Indicates process flow or data modification/interaction.
[] Represents an external storage, entity, or system component.

---

- INTERSECTION HIGHLIGHTED HERE \*

---

Notes on Intersections with the "Scan Results Data Flow":

1.  **`wp_posts` Table:**

    - When an item is trashed via `wp_trash_post()`, its `post_status` in the `wp_posts` table is changed to `'trash'`.
    - The "Scan Results Data Flow" (specifically `Data::get_attachment_details()`) reads from `wp_posts` to get details for items listed in `wp_rump_unused_media_index`. While the item might still be in `wp_rump_unused_media_index` (results of the _last completed scan_), its details fetched for display _could_ reflect its new trashed status.
    - More significantly, a _future scan_ by RUMP will now see this item with `post_status = 'trash'` and will likely not consider it "active" media to be evaluated for usage in the same way (or may exclude it altogether from the "unused" count).

2.  **No Direct Change to Scan Result Data Structures by Trashing Action:**
    - The trashing action itself **does not** directly modify:
      - The `wp_rump_unused_media_index` table (this table contains the list of IDs _found by the last scan_).
      - The `'remove_unused_media_pro_scan_results'` transient (this is a cache of the data from `wp_rump_unused_media_index` plus details).
      - The `'rump_media_usage_stats'` transient.
    - These data sources are generally updated only when a new scan is run or when overall statistics are recalculated. So, an item trashed after a scan will remain on the displayed "unused" list (potentially with updated status details if `get_attachment_details` is smart) until a new scan is performed. The client-side JavaScript might remove it from the immediate view for better UX, but a page refresh before a new scan would typically show it again based on the last scan's data.
