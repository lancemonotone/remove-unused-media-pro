# Remove Unused Media Pro - Admin Directory Structure

This document outlines the file structure and purpose of components within the `admin` directory.

```
admin/
├── class-admin.php         # Main admin class: Handles menus, settings, AJAX, enqueues scripts/styles.
├── class-scanner.php       # Core scanner logic: Manages scan initiation, batch processing, progress.
├── class-cleaner.php       # Handles deletion/trashing of media based on scan results.
│
├── css/
│   └── admin.css           # Admin area specific CSS styles (Corrected filename).
│
├── includes/
│   ├── scanner/
│   │   ├── class-scan-results.php     # Manages storage and retrieval of scan results.
│   │   ├── class-verifier-manager.php # Manages and runs different verification strategies.
│   │   ├── class-scanner-handler.php  # Handles AJAX requests related to the scanning process (was class-ajax-handler.php).
│   │   └── class-scan-initializer.php # Sets up initial conditions and data for a scan.
│   │
│   └── results/            # Renamed from scan-results
│       └── class-results-handler.php  # Handles AJAX requests for the results page actions (was class-ajax-handler.php).
│
├── js/
│   ├── admin.js            # Core admin JS: Dashboard, Logs, Settings, utilities (Corrected filename).
│   └── results.js          # JS specific to the Scan Results page (was scan-results.js).
│
├── tools/
│   ├── force-taxonomy-index.php # Tool to force re-indexing of taxonomies.
│   └── debug-scan-limiter.php   # Debugging tool to limit scan scope.
│
├── verification-strategies/
│   ├── class-abstract-verifier.php           # Abstract base class for all verifiers.
│   ├── class-acf-images-verifier.php         # Verifies media usage in Advanced Custom Fields image fields.
│   ├── class-featured-images-verifier.php    # Verifies media usage as post/page featured images.
│   ├── class-unused-verifier.php             # Base verifier for potentially unused items (initial check).
│   ├── class-attached-to-content-verifier.php # Verifies media attached to posts/pages but not necessarily embedded.
│   ├── class-in-menus-verifier.php           # Verifies media usage within WordPress navigation menus.
│   ├── class-in-widgets-verifier.php         # Verifies media usage within widgets.
│   ├── class-in-taxonomies-verifier.php      # Verifies media usage in taxonomy term meta (e.g., category images).
│   ├── class-embedded-in-content-verifier.php# Verifies media embedded directly in post/page content (img tags, etc.).
│   └── class-in-custom-fields-verifier.php   # Verifies media usage in generic post meta/custom fields.
│
└── views/
    ├── settings.php        # PHP template for the plugin settings page.
    ├── media-breakdown.php # PHP template displaying the detailed breakdown of media usage statistics.
    ├── dashboard.php       # PHP template for the main plugin dashboard/overview page.
    ├── scan-results.php    # PHP template displaying the results of a media scan.
    ├── logs.php            # PHP template for viewing plugin activity logs.
    ├── trash.php           # PHP template for managing trashed media items.
    └── backups.php         # PHP template for managing media backups.
```
