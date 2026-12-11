<?php

// Prevent direct access.
if (!defined('WPINC')) {
    die;
}

// Define plugin constants (RUMP_PLUGIN_FILE is expected to be defined before this file is included)
define('RUMP_VERSION', '1.0.0');
// define('RUMP_PLUGIN_FILE', dirname(__DIR__) . '/remove-unused-media-pro.php'); // Defined in main plugin file now
define('RUMP_PLUGIN_DIR', plugin_dir_path(RUMP_PLUGIN_FILE));
define('RUMP_PLUGIN_URL', plugin_dir_url(RUMP_PLUGIN_FILE));
define('RUMP_PLUGIN_BASENAME', plugin_basename(RUMP_PLUGIN_FILE));
define('RUMP_ADMIN_DIR', RUMP_PLUGIN_DIR . 'admin/'); // Keep for potential legacy use during transition
define('RUMP_INCLUDES_DIR', RUMP_PLUGIN_DIR . 'includes/');
define('RUMP_PAGES_DIR', RUMP_PLUGIN_DIR . 'pages/'); // Define pages directory 

// Versioning for database schema updates
if (!defined('RUMP_PRO_CODE_VERSION')) {
    define('RUMP_PRO_CODE_VERSION', '1.0.1'); // Increment for schema or other upgrade tasks. Matches code logic.
}
if (!defined('RUMP_PRO_DB_VERSION_OPTION_KEY')) {
    define('RUMP_PRO_DB_VERSION_OPTION_KEY', 'rump_pro_db_version');
}
