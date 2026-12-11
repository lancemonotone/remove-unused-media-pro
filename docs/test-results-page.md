# Test Plan: Remove Unused Media Pro - Results Page

This document outlines a test plan for the scan results page of the "Remove Unused Media Pro" WordPress plugin. It is intended to be used by a human tester, potentially with AI assistance.

## 3. Critical Safety Measures

- **MANDATORY: BACKUP SITE (FILES & DATABASE) BEFORE TESTING.**
- **MANDATORY: USE A STAGING/DEVELOPMENT ENVIRONMENT. NEVER TEST ON A LIVE SITE.**
- Use dedicated, non-critical test images specifically for these tests.
- Begin all deletion tests with the "Move to Trash" option enabled. Verify its functionality thoroughly before testing permanent deletion.
- When testing permanent deletion, do so with extreme caution, starting with a single, non-critical image.
- Always verify the outcome of actions in the WordPress Media Library (including the Trash view).
- For advanced verification of permanent deletion, if possible, check the server's `wp-content/uploads` directory.
- Monitor summary counts on the results page before and after actions.

## 1. Overview of Possible Events/Actions

The results page (`wp-content/plugins/remove-unused-media-pro/admin/views/results/main.php`) allows for the following user interactions:

**A. Settings Configuration:** - Toggling the "Move to Trash" checkbox (`#rump-move-to-trash`). - Toggling the "Backup Before Delete" checkbox (`#rump-backup-before-delete`). - Toggling the "SQL Backup" checkbox (`#rump-sql-backup`).

**B. Pagination and Display:** - Changing the number of items displayed per page (`#per-page-select`). - Navigating between pages of results (`.pagination-links`).

**C. Bulk Selection:** - "Select All" button (top: `#rump-select-all`, bottom: `#rump-select-all-bottom`). - "Deselect All" button (top: `#rump-deselect-all`, bottom: `#rump-deselect-all-bottom`). - Main header/footer checkbox (top: `#rump-bulk-select`, bottom: `#rump-bulk-select-bottom`). - Individual item checkboxes (`.rump-attachment-cb`).

**D. Bulk Actions:** - "Move Selected to Trash" / "Delete Selected" button (top: `#rump-delete-selected`, bottom: `#rump-delete-selected-bottom`). Label and action depend on the "Move to Trash" setting.

**E. Individual Item Actions:** - "Move to Trash" / "Delete" button for a single item (`.rump-delete-single`). Label and action depend on the "Move to Trash" setting. - "View" link (`.rump-view-single`) to open the media file. - Media item title link to its edit page.

## 2. Minimum Test Cases

**Prerequisites for all tests:**

- A scan has been completed and results are available (unless testing the "no results" scenario).
- A set of identifiable test images have been uploaded, which are safe to delete/move to trash.

**Test Scenarios:**

1.  **Initial State & No Results:**

    - **Action:** Navigate to the results page when no scan has been run or no unused media is found.
    - **Expected:** Page displays "No scan results found. Please run a scan first." and a "Go to Dashboard" button.

2.  **Settings Toggles and UI Updates:**

    - **Action:**
      1.  Locate the "Actions" card. Uncheck "Move to Trash".
      2.  Observe UI changes.
      3.  Check "Move to Trash" again.
      4.  Observe UI changes.
    - **Expected:**
      1.  Description text updates to warn about permanent deletion.
      2.  "Move Selected to Trash" buttons change text to "Delete Selected".
      3.  Individual item action buttons change text from "Move to Trash" to "Delete".
      4.  Description text and button labels revert to "Move to Trash" variants.

3.  **Pagination:** (Applicable if results exceed items per page)

    - **Action:**
      1.  Change "Items per page" to a different value.
      2.  Click on a page number in the pagination links.
    - **Expected:**
      1.  The number of items displayed updates correctly.
      2.  Pagination links update, and the correct page is displayed.

4.  **Selection Functionality:**

    - **Action:**
      1.  Click "Select All".
      2.  Click "Deselect All".
      3.  Manually check a few individual item checkboxes.
      4.  Click the main checkbox in the table header. Click it again.
    - **Expected:**
      1.  "Select All" checks all checkboxes for items on the current page.
      2.  "Deselect All" unchecks all visible item checkboxes.
      3.  Individual selection functions as expected.
      4.  Header checkbox selects/deselects all visible items.

5.  **"Move to Trash" Functionality:** (Ensure "Move to Trash" setting is CHECKED)

    - **Action (Bulk):** Select 2-3 test images. Click "Move Selected to Trash".
    - **Expected (Bulk):** Items are removed from the results list. Verify they appear in Media Library > Trash.
    - **Action (Single):** For one test image, click its "Move to Trash" button.
    - **Expected (Single):** Item is removed from the results list. Verify it appears in Media Library > Trash.
    - **Action (Restore):** From Media Library > Trash, restore one item.
    - **Expected (Restore):** Item is removed from trash and appears in the main Media Library.

6.  **"Delete Permanently" Functionality:** (Ensure "Move to Trash" setting is UNCHECKED - **HIGH RISK**)

    - **Action (Bulk):** Select 1-2 different, non-critical test images. Click "Delete Selected".
    - **Expected (Bulk):** Items are removed from the results list. Verify they are NOT in Media Library > Trash and are permanently gone.
    - **Action (Single):** For one different, non-critical test image, click its "Delete" button.
    - **Expected (Single):** Item is removed from the results list. Verify it is NOT in Media Library > Trash and is permanently gone.

7.  **Item Links:**
    - **Action:**
      1.  Click the title of a test media item.
      2.  Click the "View" link for a test media item.
    - **Expected:**
      1.  Attachment's edit page opens in WordPress admin.
      2.  Image file opens directly in a new browser tab.

This plan provides a structured approach to testing. The AI assistant can help by:

- Referring to specific selectors (`#id`, `.class`) mentioned.
- Walking through test steps.
- Reminding about safety measures.
- Helping to interpret expected outcomes.
