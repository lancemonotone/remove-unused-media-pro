<?php

/**
 * Index Validator Registry
 *
 * Manages the registration and retrieval of index validator classes.
 * These validators are used by verifiers to determine if an item should be
 * excluded from their specific index tables based on custom logic.
 *
 * @package    RemoveUnusedMediaPro\Includes
 */

namespace RemoveUnusedMediaPro;

// It's good practice to also bring in the interface for type hinting if needed,
// though for static registration, it might not be directly used in this file.
use RemoveUnusedMediaPro\Admin\Includes\Scanner\Index_Validation_Interface;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Class Index_Validator_Registry
 */
class Index_Validator_Registry {

    /**
     * Holds registered validator class names, keyed by a unique identifier.
     *
     * @var array<string, string>
     */
    private static $validators = [];

    /**
     * Registers a validator class.
     *
     * The class name provided must implement Index_Validation_Interface.
     *
     * @param string $key        A unique key for this validator (e.g., 'tec_orphan_check').
     * @param string $class_name The fully qualified class name of the validator.
     * @return void
     */
    public static function register_validator(string $key, string $class_name): void {
        if (!class_exists($class_name)) {
            Logger::warning(sprintf('[Index_Validator_Registry] Attempted to register non-existent class \'%s\' for key \'%s\'.', $class_name, $key));
            return;
        }

        // Check if the class implements the interface.
        // This is crucial for ensuring type safety when validators are retrieved and used.
        $interfaces = class_implements($class_name);
        if (!isset($interfaces['RemoveUnusedMediaPro\Admin\Includes\Scanner\Index_Validation_Interface'])) {
            Logger::warning(sprintf('[Index_Validator_Registry] Class \'%s\' (key: \'%s\') does not implement Index_Validation_Interface.', $class_name, $key));
            return;
        }

        self::$validators[$key] = $class_name;
    }

    /**
     * Retrieves all registered validator instances.
     *
     * Instantiates each registered validator class.
     *
     * @return array<Index_Validation_Interface> An array of validator objects.
     */
    public static function get_all_validators(): array {
        $instances = [];
        foreach (self::$validators as $key => $class_name) {
            // Class existence and interface implementation were checked at registration,
            // but a final check here before instantiation is safest.
            if (class_exists($class_name)) {
                $interfaces = class_implements($class_name);
                if (isset($interfaces['RemoveUnusedMediaPro\Admin\Includes\Scanner\Index_Validation_Interface'])) {
                    $instances[$key] = new $class_name();
                } else {
                    // This case should ideally be caught at registration.
                    Logger::error(sprintf('[Index_Validator_Registry] CRITICAL: Validator class \'%s\' (key: \'%s\') was registered but does not implement Index_Validation_Interface during get_all_validators.', $class_name, $key));
                }
            } else {
                Logger::error(sprintf('[Index_Validator_Registry] CRITICAL: Validator class \'%s\' (key: \'%s\') not found during instantiation in get_all_validators.', $class_name, $key));
            }
        }
        return $instances;
    }

    /**
     * Retrieves a specific validator instance by its key.
     *
     * @param string $key The unique key of the validator.
     * @return Index_Validation_Interface|null The validator instance or null if not found/invalid.
     */
    public static function get_validator(string $key): ?Index_Validation_Interface {
        if (isset(self::$validators[$key]) && class_exists(self::$validators[$key])) {
            $class_name = self::$validators[$key];
            $interfaces = class_implements($class_name);
            if (isset($interfaces['RemoveUnusedMediaPro\Admin\Includes\Scanner\Index_Validation_Interface'])) {
                return new $class_name();
            }
            Logger::warning(sprintf('[Index_Validator_Registry] Validator class \'%s\' (key: \'%s\') was registered but does not implement Index_Validation_Interface during get_validator.', $class_name, $key));
        }
        Logger::warning(sprintf('[Index_Validator_Registry] Validator with key \'%s\' not found or its class \'%s\' does not exist.', $key, self::$validators[$key] ?? 'N/A'));
        return null;
    }

    /**
     * Clears all registered validators.
     * Useful for testing or re-initialization.
     */
    public static function reset_validators(): void {
        self::$validators = [];
    }
}
