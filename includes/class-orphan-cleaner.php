<?php

/**
 * Orphan Image Cleaner Integration Wrapper
 *
 * @package    RemoveUnusedMediaPro\Includes
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Admin\Includes\OrphanCleaner\OrphanHandler;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class Orphan_Cleaner
 * 
 * Wrapper class that integrates orphan image cleaner functionality
 * into RUMP using existing hook systems and patterns.
 */
class Orphan_Cleaner {

    /**
     * Singleton instance
     *
     * @var Orphan_Cleaner
     */
    private static ?Orphan_Cleaner $instance = null;

    /**
     * OrphanHandler instance
     *
     * @var OrphanHandler|null
     */
    private ?OrphanHandler $orphan_handler = null;

    /**
     * Get singleton instance
     *
     * @return Orphan_Cleaner
     */
    public static function get_instance(): Orphan_Cleaner {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor - Initialize hooks
     */
    private function __construct() {
        // Only initialize if premium license is enabled
        if (Premium_License_Manager::is_premium_enabled()) {
            $this->init_hooks();
        }
    }

    /**
     * Initialize WordPress hooks
     */
    private function init_hooks(): void {
        // Add admin menu hook
        add_action('admin_menu', [$this, 'add_admin_menu'], 20);

        // Initialize AJAX handlers
        if (is_admin()) {
            add_action('wp_loaded', [$this, 'init_ajax_handlers']);
        }
    }

    /**
     * Add admin menu items
     */
    public function add_admin_menu(): void {
        // Check permissions and premium status
        if (!Util::current_user_can_manage() || !Premium_License_Manager::is_premium_enabled()) {
            return;
        }

        // Add orphan cleaner submenu page
        add_submenu_page(
            'remove-unused-media-pro',
            __('Orphan Image Cleaner', 'remove-unused-media-pro'),
            __('Orphan Cleaner', 'remove-unused-media-pro'),
            'manage_options',
            'remove-unused-media-pro-orphan-cleaner',
            [$this, 'display_orphan_cleaner_page']
        );
    }

    /**
     * Display the orphan cleaner page
     */
    public function display_orphan_cleaner_page(): void {
        // Security checks
        if (!Util::current_user_can_manage()) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'remove-unused-media-pro'));
        }

        if (!Premium_License_Manager::is_premium_enabled()) {
            wp_die(__('This feature requires a premium license.', 'remove-unused-media-pro'));
        }

        // Include the view file
        $view_file = RUMP_PLUGIN_DIR . 'admin/views/orphan-cleaner/main.php';
        if (file_exists($view_file)) {
            include_once $view_file;
        } else {
            wp_die(__('Orphan cleaner view file not found.', 'remove-unused-media-pro'));
        }
    }

    /**
     * Initialize AJAX handlers
     */
    public function init_ajax_handlers(): void {
        // Only initialize if premium license is enabled
        if (!Premium_License_Manager::is_premium_enabled()) {
            return;
        }

        try {
            // Load the core PHP classes
            $this->load_orphan_cleaner_classes();

            // Manually require the OrphanHandler class
            $handler_file = RUMP_PLUGIN_DIR . 'admin/includes/orphan-cleaner/class-orphan-handler.php';

            if (file_exists($handler_file)) {
                require_once $handler_file;

                // Instantiate and register AJAX hooks
                $this->orphan_handler = new OrphanHandler();
                $this->orphan_handler->register_ajax_hooks();

                Logger::info('[Orphan_Cleaner] PHP-based AJAX handlers initialized successfully');
            } else {
                Logger::error('[Orphan_Cleaner] OrphanHandler file not found: ' . $handler_file);
            }
        } catch (\Exception $e) {
            Logger::error('[Orphan_Cleaner] Failed to initialize AJAX handlers: ' . $e->getMessage());
        }
    }

    /**
     * Load orphan cleaner PHP classes
     */
    private function load_orphan_cleaner_classes(): void {
        $scanner_file = RUMP_PLUGIN_DIR . 'includes/orphan-cleaner/class-orphan-scanner.php';
        $manager_file = RUMP_PLUGIN_DIR . 'includes/orphan-cleaner/class-orphan-file-manager.php';

        if (file_exists($scanner_file)) {
            require_once $scanner_file;
        }

        if (file_exists($manager_file)) {
            require_once $manager_file;
        }
    }

    /**
     * Check if orphan cleaner is available
     *
     * @return bool
     */
    public static function is_available(): bool {
        return Premium_License_Manager::is_orphan_image_cleaner_enabled();
    }
}
