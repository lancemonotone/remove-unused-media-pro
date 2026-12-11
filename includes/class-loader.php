<?php

/**
 * The class responsible for loading all plugin components.
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

use RemoveUnusedMediaPro\Admin\Admin;
use RemoveUnusedMediaPro\Admin\Cleaner;
use RemoveUnusedMediaPro\Admin\Scanner;
// use RemoveUnusedMediaPro\Admin\Includes\Results\ResultsHandler; // Removed - Admin class will handle this

/**
 * The Loader class is responsible for coordinating all actions and filters used
 * throughout the plugin.
 */
class Loader {

    /**
     * Singleton instance of the class
     *
     * @var Loader
     */
    private static ?Loader $instance = null;

    /**
     * @var array<int, array{
     *   hook: string,
     *   component: object,
     *   callback: string,
     *   priority: int,
     *   accepted_args: int
     * }> Actions registered with WordPress.
     */
    protected array $actions;

    /**
     * @var array<int, array{
     *   hook: string,
     *   component: object,
     *   callback: string,
     *   priority: int,
     *   accepted_args: int
     * }> Filters registered with WordPress.
     */
    protected array $filters;

    /**
     * Gets the singleton instance of this class
     *
     * @return Loader The singleton instance
     */
    public static function get_instance(): Loader {
        if (self::$instance === null) {
            // $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
            // $caller = isset($backtrace[1]['file']) ? $backtrace[1]['file'] . ':' . $backtrace[1]['line'] : 'unknown';
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the collections used to maintain the actions and filters.
     */
    private function __construct() {
        // $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        // $caller = isset($backtrace[1]['file']) ? $backtrace[1]['file'] . ':' . $backtrace[1]['line'] : 'unknown';

        $this->actions = [];
        $this->filters = [];

        $this->load_dependencies();
        $this->setup_hooks();
    }

    /**
     * Load the required dependencies for this plugin.
     */
    private function load_dependencies(): void {
        // Core utilities
        require_once RUMP_INCLUDES_DIR . 'class-util.php';
        require_once RUMP_INCLUDES_DIR . 'class-logger.php';
        require_once RUMP_INCLUDES_DIR . 'class-data.php'; // Needed for stats
        require_once RUMP_INCLUDES_DIR . 'class.assets.php'; // New Assets class
        require_once RUMP_INCLUDES_DIR . 'class-index-validator-registry.php'; // ADDED: Ensure Index_Validator_Registry is loaded

        // Core plugin files
        require_once RUMP_INCLUDES_DIR . 'class-backup-manager.php';
        require_once RUMP_INCLUDES_DIR . 'class-trash-manager.php';

        // Admin files
        require_once RUMP_ADMIN_DIR . 'class-admin.php';
        require_once RUMP_ADMIN_DIR . 'class-scanner.php';
        require_once RUMP_ADMIN_DIR . 'class-cleaner.php';

        // Admin Scanner component files
        require_once RUMP_ADMIN_DIR . 'includes/scanner/class-verifier-manager.php';
        require_once RUMP_ADMIN_DIR . 'includes/scanner/class-scan-initializer.php';
        require_once RUMP_ADMIN_DIR . 'includes/scanner/class-results.php';
        require_once RUMP_ADMIN_DIR . 'includes/scanner/class-scanner-handler.php';

        // Admin Scan Results component files (NEW)
        require_once RUMP_ADMIN_DIR . 'includes/results/class-results-search.php';
        require_once RUMP_ADMIN_DIR . 'includes/results/class-results-handler.php';

        // Load premium license manager
        require_once RUMP_INCLUDES_DIR . 'class-premium-license-manager.php';

        // Load premium pre-scan service
        require_once RUMP_INCLUDES_DIR . 'class-premium-pre-scan-service.php';

        // Load validation interface for extensible premium validators
        require_once RUMP_ADMIN_DIR . 'includes/scanner/interface-index-validator.php';

        // Load premium pre-scan detector interface
        $detector_interface_file = RUMP_ADMIN_DIR . 'includes/premium/interface-pre-scan-detector.php';
        if (file_exists($detector_interface_file)) {
            require_once $detector_interface_file;
        }

        // Load TEC Orphan Detector (new pre-scan approach)
        $tec_orphan_detector_file = RUMP_ADMIN_DIR . 'includes/premium/class-tec-orphan-detector.php';
        if (file_exists($tec_orphan_detector_file)) {
            require_once $tec_orphan_detector_file;
        }

        // Load Legacy TEC Orphan Detector
        $legacy_tec_orphan_detector_file = RUMP_ADMIN_DIR . 'includes/premium/class-legacy-tec-orphan-detector.php';
        if (file_exists($legacy_tec_orphan_detector_file)) {
            require_once $legacy_tec_orphan_detector_file;
        }

        // Load TEC feature registration (hooks-based)
        $tec_feature_registration_file = RUMP_ADMIN_DIR . 'includes/premium/class-tec-feature-registration.php';
        if (file_exists($tec_feature_registration_file)) {
            require_once $tec_feature_registration_file;
        }
    }

    /**
     * Set up the WordPress hooks and actions.
     */
    private function setup_hooks(): void {
        // Initialize Assets class to handle enqueuing
        new Assets();

        // Initialize Admin class (registers menus, settings, etc.)
        Admin::get_instance();

        // Initialize Orphan Cleaner wrapper (premium feature)
        Orphan_Cleaner::get_instance();

        // Initialize admin functionality if in admin
        if (is_admin()) {
            $admin = Admin::get_instance();
            $this->add_action('admin_menu', $admin, 'add_plugin_menu');
            $this->add_action('admin_init', $admin, 'register_settings');

            // ResultsHandler is now instantiated and hooks registered within Admin class
            // $scan_results_ajax_handler = new ResultsHandler();
            // $scan_results_ajax_handler->register_ajax_hooks();

            // Verification AJAX handlers
            $this->add_action('wp_ajax_rump_verify_statistic', $admin, 'ajax_verify_statistic');
            $this->add_action('wp_ajax_rump_export_verification_report', $admin, 'ajax_export_verification_report');

            // Backup related actions
            $backup_manager = Backup_Manager::get_instance();
            $this->add_action('wp_ajax_rump_restore_backup', $admin, 'ajax_restore_backup');
            $this->add_action('wp_ajax_rump_delete_backup', $admin, 'ajax_delete_backup');

            // Trash related actions
            $this->add_action('wp_ajax_rump_restore_from_trash', $admin, 'ajax_restore_from_trash');
            $this->add_action('wp_ajax_rump_empty_trash', $admin, 'ajax_empty_trash');
            $this->add_action('wp_ajax_rump_delete_from_trash', $admin, 'ajax_delete_from_trash');

            // Settings update from scan results page
            $this->add_action('wp_ajax_rump_update_setting', $admin, 'ajax_update_setting');
        }

        // Register cron action for SQL backup processing
        $backup_manager = Backup_Manager::get_instance();
        $this->add_action('rump_process_sql_backup', $backup_manager, 'process_sql_backup');

        // Register trash auto cleanup
        $trash_manager = Trash_Manager::get_instance();
        $this->add_action('rump_trash_auto_cleanup', $trash_manager, 'run_auto_cleanup');

        // Schedule daily cleanup check if not already scheduled
        if (!wp_next_scheduled('rump_trash_auto_cleanup')) {
            wp_schedule_event(time(), 'daily', 'rump_trash_auto_cleanup');
        }

        // Register the cron hooks managed by the Admin VerifierManager
        // This will add the 'rump_populate_single_verifier_index' hook.
        \RemoveUnusedMediaPro\Admin\Includes\Scanner\VerifierManager::register_cron_hooks();

        // Register premium index validators conditionally
        $this->register_premium_validators();

        // Register premium pre-scan detectors
        $this->register_premium_detectors();
    }

    /**
     * Add a new action to the collection to be registered with WordPress.
     *
     * @param string $hook          The name of the WordPress action that is being registered.
     * @param object $component     A reference to the instance of the object on which the action is defined.
     * @param string $callback      The name of the function definition on the $component.
     * @param int    $priority      Optional. The priority at which the function should be fired. Default is 10.
     * @param int    $accepted_args Optional. The number of arguments that should be passed to the $callback. Default is 1.
     */
    public function add_action(string $hook, object $component, string $callback, int $priority = 10, int $accepted_args = 1): void {
        $this->actions = $this->add($this->actions, $hook, $component, $callback, $priority, $accepted_args);
    }

    /**
     * Add a new filter to the collection to be registered with WordPress.
     *
     * @param string $hook          The name of the WordPress filter that is being registered.
     * @param object $component     A reference to the instance of the object on which the filter is defined.
     * @param string $callback      The name of the function definition on the $component.
     * @param int    $priority      Optional. The priority at which the function should be fired. Default is 10.
     * @param int    $accepted_args Optional. The number of arguments that should be passed to the $callback. Default is 1.
     */
    public function add_filter(string $hook, object $component, string $callback, int $priority = 10, int $accepted_args = 1): void {
        $this->filters = $this->add($this->filters, $hook, $component, $callback, $priority, $accepted_args);
    }

    /**
     * A utility function that is used to register the actions and hooks into a single
     * collection.
     *
     * @param array  $hooks         The collection of hooks that is being registered (actions or filters).
     * @param string $hook          The name of the WordPress filter that is being registered.
     * @param object $component     A reference to the instance of the object on which the filter is defined.
     * @param string $callback      The name of the function definition on the $component.
     * @param int    $priority      The priority at which the function should be fired.
     * @param int    $accepted_args The number of arguments that should be passed to the $callback.
     *
     * @return array The collection of actions and filters registered with WordPress.
     */
    private function add(array $hooks, string $hook, object $component, string $callback, int $priority, int $accepted_args): array {
        $hooks[] = [
            'hook'          => $hook,
            'component'     => $component,
            'callback'      => $callback,
            'priority'      => $priority,
            'accepted_args' => $accepted_args,
        ];

        return $hooks;
    }

    /**
     * Register the filters and actions with WordPress.
     */
    public function run(): void {
        foreach ($this->filters as $hook) {
            add_filter($hook['hook'], [$hook['component'], $hook['callback']], $hook['priority'], $hook['accepted_args']);
        }

        foreach ($this->actions as $hook) {
            add_action($hook['hook'], [$hook['component'], $hook['callback']], $hook['priority'], $hook['accepted_args']);
        }
    }

    /**
     * Register premium index validators conditionally based on licensing.
     */
    private function register_premium_validators(): void {
        // Only register if the registry class exists
        if (!class_exists('\RemoveUnusedMediaPro\Index_Validator_Registry')) {
            Logger::warning('[Loader] Index_Validator_Registry class not found, skipping premium validator registration.');
            return;
        }

        /**
         * Fires during premium validator registration.
         *
         * Allows third-party developers to register custom index validators
         * without modifying core plugin files.
         *
         * @since 1.0.0
         *
         * @param string $validator_registry_class The validator registry class name for static method calls.
         */
        do_action('rump_register_index_validators', '\RemoveUnusedMediaPro\Index_Validator_Registry');
    }

    /**
     * Register premium pre-scan detectors conditionally based on licensing.
     */
    private function register_premium_detectors(): void {
        // Only register if premium features are enabled
        if (!Premium_License_Manager::is_premium_enabled()) {
            Logger::debug('[Loader] Premium license not valid, skipping detector registration.');
            return;
        }

        $pre_scan_service = Premium_Pre_Scan_Service::get_instance();

        /**
         * Fires during premium detector registration.
         *
         * Allows third-party developers to register custom pre-scan detectors
         * without modifying core plugin files.
         *
         * @since 1.0.0
         *
         * @param Premium_Pre_Scan_Service $pre_scan_service The pre-scan service instance.
         */
        do_action('rump_register_pre_scan_detectors', $pre_scan_service);
    }
}
