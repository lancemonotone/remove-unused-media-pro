# Refactoring `admin-styles.css` for Page-Specific Scoping

**Objective:** Reorganize `admin-styles.css` by wrapping styles specific to each plugin admin page within the corresponding WordPress body class selector. Apply modern CSS nesting within these blocks. Identify and preserve common styles outside these page-specific blocks.

**Page Selectors (WordPress Body Classes):**

- Dashboard: `.toplevel_page_remove-unused-media-pro`
- Media Breakdown: `.unused-media_page_remove-unused-media-pro-breakdown`
- Scan Results: `.unused-media_page_remove-unused-media-pro-results`
- Trash: `.unused-media_page_remove-unused-media-pro-trash`
- Backups: `.unused-media_page_remove-unused-media-pro-backups`
- Settings: `.unused-media_page_remove-unused-media-pro-settings`
- Logs: `.unused-media_page_remove-unused-media-pro-logs`

**Steps:**

1.  **Create File Structure (Mentally/Visually):** Imagine `admin-styles.css` divided into:

    - Common Styles (at the top)
    - Dashboard Styles (`.toplevel_page_remove-unused-media-pro { ... }`)
    - Breakdown Styles (`.unused-media_page_remove-unused-media-pro-breakdown { ... }`)
    - Results Styles (`.unused-media_page_remove-unused-media-pro-results { ... }`)
    - Settings Styles (`.unused-media_page_remove-unused-media-pro-settings { ... }`)
    - Logs Styles (`.unused-media_page_remove-unused-media-pro-logs { ... }`)
    - Trash Styles (`.unused-media_page_remove-unused-media-pro-trash { ... }`)
    - Backups Styles (`.unused-media_page_remove-unused-media-pro-backups { ... }`)

2.  **Identify Common Styles:**

    - Review `admin-styles.css`.
    - Identify selectors likely used across multiple plugin pages (e.g., `.rump-card`, `.rump-notice`, `.wp-core-ui .button.rump-button`, base modal styles, `.rump-processing-overlay`, etc.).
    - Leave these at the top of the file, outside any page-specific wrappers for now. Apply nesting to these common styles where appropriate.

3.  **Refactor Dashboard Styles:**

    - Identify styles exclusively related to the Dashboard (`admin/views/dashboard/main.php`). Examples: `.rump-dashboard-top`, `.rump-stats-card`, `.rump-scan-card`, `.rump-stats-grid`, `.rump-stat`, `.rump-progress`, `.rump-help-content`.
    - Cut these styles from their current location.
    - Paste them inside a new `.toplevel_page_remove-unused-media-pro { ... }` block.
    - Apply modern CSS nesting within this block (e.g., nest `.rump-stat-clickable` within `.rump-stat`).
    - Verify against `admin/views/dashboard/main.php` markup.

4.  **Refactor Breakdown Styles:**

    - Identify styles exclusively related to Media Breakdown (`admin/views/media-breakdown/main.php`). Examples: `.rump-breakdown`, `.rump-chart-container`, `.rump-last-updated`, taxonomy table styles (`.taxonomy-section`, `.taxonomy-breakdown`), verification modal styles (`.rump-modal`, `.rump-verification-samples`, etc. - _if_ only used here, otherwise mark as common).
    - Cut and paste into `.unused-media_page_remove-unused-media-pro-breakdown { ... }`.
    - Apply nesting.
    - Verify against `admin/views/media-breakdown/main.php` markup.

5.  **Refactor Results Styles:**

    - Identify styles for Scan Results (`admin/views/results/main.php`). Examples: `.rump-results-table`, `.column-*` widths specific to results, `.rump-operation-settings`, pagination styles (`.rump-pagination-row`, `.tablenav-pages`), `.rump-deleting`.
    - Cut and paste into `.unused-media_page_remove-unused-media-pro-results { ... }`.
    - Apply nesting (e.g., nest `.column-*` inside `.rump-results-table`).
    - Verify against `admin/views/results/main.php` markup.

6.  **Refactor Settings Styles:**

    - Identify styles for Settings (`admin/views/settings.php`). Examples: `.rump-settings-form .form-table`, `.rump-checkbox-group`, `.rump-select-all` (consider if common), tab styles (`.nav-tab-wrapper`, `.rump-tab-content` - _if_ only used here, otherwise common).
    - Cut and paste into `.unused-media_page_remove-unused-media-pro-settings { ... }`.
    - Apply nesting.
    - Verify against `admin/views/settings.php` markup.

7.  **Refactor Logs Styles:**

    - Identify styles for Logs (`admin/views/logs.php`). Examples: `.rump-logs-table` column widths, `.rump-log-level` badges, potentially filter form styles.
    - Cut and paste into `.unused-media_page_remove-unused-media-pro-logs { ... }`.
    - Apply nesting.
    - Verify against `admin/views/logs.php` markup.

8.  **Refactor Trash Styles:**

    - Check `admin-styles.css` for any styles specifically for Trash (`admin/views/trash.php`). (Note: Some might have been in the deleted CSS file). Examples might include `.rump-trash-header`, `.rump-empty-older`.
    - Cut/create and paste into `.unused-media_page_remove-unused-media-pro-trash { ... }`.
    - Apply nesting.
    - Verify against `admin/views/trash.php` markup.

9.  **Refactor Backups Styles:**

    - Check `admin-styles.css` for any styles for Backups (`admin/views/backups.php`). Examples: `.rump-backups-table`, `.rump-backup-actions`, `.rump-status-badge`, restore modal styles (_if_ unique).
    - Cut/create and paste into `.unused-media_page_remove-unused-media-pro-backups { ... }`.
    - Apply nesting.
    - Verify against `admin/views/backups.php` markup.

10. **Final Review:**
    - Read through the entire refactored `admin-styles.css`.
    - Ensure all page-specific styles are correctly wrapped.
    - Review the common styles section for any rules that should actually be page-specific.
    - Check for redundancy or conflicts.
    - Ensure nesting is applied correctly.
