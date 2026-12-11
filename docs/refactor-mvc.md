# Refactoring Plan: MVC Structure for RUMP Admin Pages

## 1. Goal

Refactor the Remove Unused Media Pro admin interface to follow an MVC (Model-View-Controller) pattern per page. This aims to improve code organization, maintainability, and separation of concerns. Each page controller will be responsible for loading its own assets and data.

## 2. Core Principles

- **Page-Based MVC:** Each distinct admin page (Dashboard, Breakdown, Results, etc.) will reside in its own subdirectory within the root `pages/` directory, containing its own Model, View, and Controller components.
- **Controller Responsibility:** Controllers orchestrate page loading, interact with Models to fetch and prepare data for Views, handle page-specific actions/hooks, register the admin page, and manage PHP-to-JS data transfer via `wp_localize_script`.
- **Model Responsibility:** Models encapsulate data logic (fetching from DB, transients, options; saving data). Complex data logic can be further modularized within a `models/` subdirectory.
- **View Responsibility:** Views are primarily PHP/HTML templates responsible for presentation, receiving data from Controllers. Partial templates can be organized within a `views/` subdirectory.
- **Asset Management:** A central `Assets` class (`includes/class-assets-new.php`) automatically discovers, registers, and enqueues page-specific CSS and JS files found within each page's `assets/` subdirectory. Global assets are handled separately.
- **Data Transfer (PHP -> JS):** Page Controllers use `wp_localize_script` to pass necessary backend data (nonces, AJAX URLs, translations, config) to the JavaScript handle registered by the central `Assets` class. HTML `data-*` attributes can be used for simpler, element-specific data.
- **Internal Modularization:** Within each page's directory, the Model, View, and Controller components can be further broken down into subdirectories (e.g., `models/`, `views/`, `controllers/`) and helper files/classes for better organization of complex features.

## 3. Target Directory Structure

A new root-level `pages/` directory will be created. Each admin page will have a subdirectory within it. Within each page, the Model, View, and Controller directories can contain further subdirectories or helper files/classes as needed for internal organization. These internal files should be loaded via standard `include` or `require` statements within their respective parent component (Model, View, or Controller).

```
wp-content/plugins/remove-unused-media-pro/
├── pages/
│   ├── dashboard/
│   │   ├── controller.php          # Main controller for the page
│   │   ├── model.php               # Main model for the page
│   │   ├── view.php                # Main view template for the page
│   │   ├── controllers/            # Optional: For helper controllers/logic
│   │   │   └── class-scan-handler.php
│   │   ├── models/                 # Optional: For helper models/data logic
│   │   │   └── class-status-retriever.php
│   │   ├── views/                  # Optional: For partial view templates
│   │   │   └── partial-scan-progress.php
│   │   └── assets/
│   │       ├── css/
│   │       │   └── style.css      # Example name
│   │       └── js/
│   │           └── script.js      # Example name
│   ├── media-breakdown/
│   │   ├── controller.php
│   │   ├── model.php
│   │   ├── view.php
│   │   └── assets/
│   │       ├── css/
│   │       │   └── style.css
│   │       └── js/
│   │           └── script.js
│   ├── results/
│   │   └── ... (similar structure)
│   ├── trash/
│   │   └── ...
│   ├── backups/
│   │   └── ...
│   ├── settings/
│   │   └── ...
│   └── logs/
│       └── ...
├── admin/                      # Old - to be deprecated/removed
│   ├── css/
│   ├── js/
│   └── views/
├── assets/
│   ├── css/
│   │   └── global-admin.css  # New location for global styles
│   └── js/
│       └── global-admin.js   # New location for global scripts, if any
├── includes/
│   ├── class.assets.php      # Old - to be deprecated/removed
│   ├── class-ajax-controller.php # New/Refactored AJAX handler class
│   └── class-assets-new.php  # Refactored to handle page assets
├── languages/
│   └── ...
├── remove-unused-media-pro.php # Main plugin file
├── uninstall.php
└── readme.txt
└── ... (other root files)
```

## 4. Identified Admin Pages

Based on `class.assets.php` (`$rump_screen_ids`), the following pages need refactoring:

- Dashboard (`toplevel_page_remove-unused-media-pro`)
- Media Breakdown (`unused-media_page_remove-unused-media-pro-breakdown`)
- Results (`unused-media_page_remove-unused-media-pro-results`)
- Trash (`unused-media_page_remove-unused-media-pro-trash`)
- Backups (`unused-media_page_remove-unused-media-pro-backups`)
- Settings (`unused-media_page_remove-unused-media-pro-settings`)
- Logs (`unused-media_page_remove-unused-media-pro-logs`)

## 5. Asset Handling Strategy

- **Centralized Asset Management (`class-assets-new.php`):** This class (located in `includes/`) will be refactored. Its responsibility will be to scan the root `pages/` directory. For each page subdirectory found (e.g., `pages/dashboard/`), it will automatically discover and register associated assets (e.g., `pages/dashboard/assets/css/style.css`, `pages/dashboard/assets/js/script.js`). It will hook into `admin_enqueue_scripts`. Based on the current admin page hook (`$hook_suffix`), it will enqueue the specific assets it previously registered for that page using standardized handles (e.g., `rump-page-dashboard-style`, `rump-page-dashboard-script`). It may also handle asset minification/building if configured.
- **Page Controller Data Localization:** While the `Assets` class handles enqueuing, the individual page controllers (e.g., `pages/dashboard/controller.php`) remain responsible for preparing page-specific data. They will use `wp_localize_script`, targeting the handle registered by the `Assets` class (e.g., `rump-page-dashboard-script`), to pass necessary backend data (nonces, `ajax_url`, configuration, translated strings) to their corresponding JavaScript file.
- **Global Assets:** A core plugin initialization class (or the main plugin file) will enqueue global styles/scripts from the root `assets/` folder on _all_ plugin admin pages, using distinct handles (e.g., `rump-global-admin-css`). Page-specific scripts registered by the `Assets` class should declare dependencies on these global assets if needed (this might require a convention or simple config file within each page's assets folder).
- **`class.assets.php`:** This existing class will be phased out and eventually removed as its responsibilities are fully replaced by the refactored `class-assets-new.php` and the localization logic in page controllers.

## 6. Data Transfer (PHP -> JS)

- **Primary Method:** `wp_localize_script` remains the standard method for passing nonces, AJAX URLs, configuration settings, and translated text strings from PHP controllers to page-specific JavaScript.
- **Secondary Method:** HTML `data-*` attributes on specific elements within the View can be used for simpler data points directly related to that element's state or behavior (e.g., `data-item-id="123"`).

## 7. Refactoring Steps (Iterative Approach)

Refactor one page at a time to ensure stability. For each page (e.g., "Dashboard"):

1.  **Create Structure:** Create the `pages/dashboard/` directory and subdirectories (`assets/css`, `assets/js`). Create empty `controller.php`, `model.php`, `view.php`. Create basic asset files (e.g., `pages/dashboard/assets/css/style.css`, `pages/dashboard/assets/js/script.js`).
2.  **Migrate View:** Move the content from the corresponding legacy view file (e.g., `admin/views/dashboard/dashboard.php` or `admin/views/dashboard.php`) into `pages/dashboard/view.php`. Adjust includes/requires as needed. Ensure it only contains presentation logic.
3.  **Implement Controller:**
    - Create a `DashboardController` class in `pages/dashboard/controller.php`.
    - Identify the function currently responsible for registering the admin page (likely in the main plugin file or a loader class using `add_menu_page` or `add_submenu_page`). Modify it to call a static `register` method on `DashboardController`.
    - The `register` method should add the admin page, specifying a public method within `DashboardController` (e.g., `render_page`) as the callback. It should also store the generated `$hook_suffix` for later use (perhaps passed to the `Assets` class or used in the localization hook).
    - Complex controller logic can be broken down into helper classes/files within a `pages/dashboard/controllers/` subdirectory and included/required by `controller.php`.
    - Implement the `render_page` method. It should:
      - Instantiate the `DashboardModel`.
      - Call model methods to get necessary data.
      - Prepare data for the view (e.g., assign to variables).
      - Include the `pages/dashboard/view.php` file.
    - Add a public method (e.g., `localize_script`) hooked to `admin_enqueue_scripts` (potentially with a later priority than the `Assets` class hook). This method must check if the current screen `$hook_suffix` matches the dashboard page's hook. If it matches:
      - Call `wp_localize_script` targeting the handle registered by the `Assets` class (e.g., `rump-page-dashboard-script`) to pass necessary data (nonces, translations, config).
4.  **Implement Model:**
    - Create a `DashboardModel` class in `pages/dashboard/model.php`.
    - Identify data fetching/processing logic originally in the view file or elsewhere related to the dashboard (e.g., getting scan status, stats summaries).
    - Complex data logic can be broken down into helper classes/files within a `pages/dashboard/models/` subdirectory and included/required by `model.php`.
    - Move this logic into public methods within the `DashboardModel` class.
5.  **Migrate Assets:** Move relevant CSS/JS from old locations (e.g., `admin/css/admin-styles.css`, `admin/js/admin.js`, `admin/js/dashboard/scan-controls.js`) into the new page-specific asset files (e.g., `pages/dashboard/assets/css/style.css` and `pages/dashboard/assets/js/script.js`).
6.  **Refactor `Assets` Class (Initial Step):** Begin refactoring `includes/class-assets-new.php` to scan `pages/` instead of `blocks/`. Implement the logic to discover, register, and enqueue assets for the _current_ page being refactored (e.g., Dashboard). Ensure it uses the correct hook (`admin_enqueue_scripts`) and screen check.
7.  **Update JS:** Modify the page's JavaScript (`pages/dashboard/assets/js/script.js`) to read localized data from the specific object created by the controller's `wp_localize_script` call (e.g., `rumpDashboardData`) and any necessary data from `data-*` attributes in the `view.php`.
8.  **Remove Old Code:** Delete the old view file(s) (e.g., `admin/views/dashboard.php`). Remove dashboard-specific asset enqueuing logic from `includes/class.assets.php`. Update the main plugin file's admin page registration to use the new controller method.
9.  **Test Thoroughly.**
10. **Repeat:** Repeat steps 1-5, 7-9 for all other admin pages. Step 6 (refactoring `Assets`) will become incremental, adding support for each subsequent page.

## 8. AJAX Handling

- Review existing AJAX action handlers (likely hooked via `wp_ajax_*`).
- Create or reuse a dedicated `AjaxController` class in `includes/class-ajax-controller.php`.
- Move all AJAX handler functions into this class as public static methods.
- Ensure hooks in the main plugin file or loader point to these new static methods (e.g., `add_action('wp_ajax_rump_scan_control', ['RemoveUnusedMediaPro\Includes\AjaxController', 'handle_scan_control']);`). Ensure correct namespacing.
- Verify that nonce checks within each handler are still correct and use the appropriate nonces passed via `wp_localize_script` from the relevant page controller.

## 9. Global Asset Handling

- Identify truly global CSS/JS (if any) used across most/all plugin admin pages.
- Place these in `assets/css/global-admin.css` and `assets/js/global-admin.js`.
- Ensure these are enqueued by a core plugin initialization class (e.g., the main `Plugin` class or similar) using `admin_enqueue_scripts`, checking that the current page belongs to the plugin but _before_ page-specific assets are enqueued. Use distinct handles (e.g., `rump-global-admin-css`, `rump-global-admin-js`). Page-specific scripts should declare dependencies on `rump-global-admin-js` if needed.

## 10. Final Cleanup

- Once all pages are migrated and tested, delete the `admin/` directory entirely (after double-checking nothing essential remains).
- Delete the `includes/class.assets.php` file.
- Review the main plugin file (`remove-unused-media-pro.php`) and any loader classes to remove obsolete hooks, includes, or instantiation related to the old structure (`admin/` directory) and `includes/class.assets.php`.
