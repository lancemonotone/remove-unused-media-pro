<?php

/**
 * Verifier Registry Class
 *
 * @package    RemoveUnusedMediaPro
 */

namespace RemoveUnusedMediaPro;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Registry class that maps verifier slugs to their class names and file paths
 */
class Verifier_Registry {
    /**
     * Maps verifier slugs to their class names and file paths
     * @var array
     */
    private static $verifiers = [
        'featured_images' => [
            'class' => 'Featured_Images_Verifier',
            'file' => 'class-featured-images-verifier.php'
        ],
        'embedded_in_content' => [
            'class' => 'Embedded_In_Content_Verifier',
            'file' => 'class-embedded-in-content-verifier.php'
        ],
        'acf_images' => [
            'class' => 'ACF_Images_Verifier',
            'file' => 'class-acf-images-verifier.php'
        ],
        'in_custom_fields' => [
            'class' => 'In_Custom_Fields_Verifier',
            'file' => 'class-in-custom-fields-verifier.php'
        ],
        'in_taxonomies' => [
            'class' => 'In_Taxonomies_Verifier',
            'file' => 'class-in-taxonomies-verifier.php'
        ],
        'in_widgets' => [
            'class' => 'In_Widgets_Verifier',
            'file' => 'class-in-widgets-verifier.php'
        ],
        'in_menus' => [
            'class' => 'In_Menus_Verifier',
            'file' => 'class-in-menus-verifier.php'
        ],
        'in_customizer' => [
            'class' => 'In_Customizer_Verifier',
            'file' => 'class-in-customizer-verifier.php'
        ],
        'attached_to_content' => [
            'class' => 'Attached_To_Content_Verifier',
            'file' => 'class-attached-to-content-verifier.php'
        ],
        'unused' => [
            'class' => 'Unused_Verifier',
            'file' => 'class-unused-verifier.php'
        ]
    ];

    /**
     * Gets full class name with namespace
     *
     * @param string $slug The verifier slug
     * @return string|null The full class name or null if not found
     */
    public static function get_class_name($slug) {
        if (!isset(self::$verifiers[$slug])) {
            return null;
        }
        return '\\RemoveUnusedMediaPro\\Admin\\VerificationStrategies\\' . self::$verifiers[$slug]['class'];
    }

    /**
     * Gets the file path for a verifier
     *
     * @param string $slug The verifier slug
     * @return string|null The file path or null if not found
     */
    public static function get_file_path($slug) {
        if (!isset(self::$verifiers[$slug])) {
            return null;
        }
        return RUMP_ADMIN_DIR . 'verification-strategies/' . self::$verifiers[$slug]['file'];
    }

    /**
     * Loads the verifier file and returns an instance
     *
     * @param string $slug The verifier slug
     * @param \wpdb $wpdb WordPress database object
     * @param array $media_stats Media stats array
     * @return object|null Verifier instance or null on failure
     */
    public static function get_verifier($slug, $wpdb, $media_stats = []) {
        if (!isset(self::$verifiers[$slug])) {
            return null;
        }

        $file_path = self::get_file_path($slug);

        if (!file_exists($file_path)) {
            return null;
        }

        require_once $file_path;

        $class_name = self::get_class_name($slug);
        if (!class_exists($class_name)) {
            return null;
        }

        // Use the static factory method from Abstract_Verifier to get an instance
        // This ensures the slug is passed correctly for table name generation.
        if (is_subclass_of($class_name, '\\RemoveUnusedMediaPro\\Admin\\VerificationStrategies\\Abstract_Verifier')) {
            return $class_name::get_instance($slug, $wpdb, $media_stats);
        } else {
            // Fallback for any class that might not extend Abstract_Verifier directly (though unlikely for verifiers)
            // Or handle as an error if all verifiers MUST extend Abstract_Verifier
            Logger::warning(sprintf('Verifier class %s does not extend Abstract_Verifier. Attempting direct instantiation without slug.', $class_name));
            return new $class_name($wpdb, $media_stats); // This old way will likely cause issues if it expects a slug.
        }
    }

    /**
     * Gets all registered verifier slugs
     *
     * @return array List of verifier slugs
     */
    public static function get_all_verifier_slugs() {
        return array_keys(self::$verifiers);
    }

    /**
     * Gets all verifier class names without namespaces
     *
     * @return array List of verifier class names
     */
    public static function get_all_verifier_class_names() {
        return array_column(self::$verifiers, 'class');
    }

    /**
     * Gets slug for a class name
     *
     * @param string $class_name The verifier class name
     * @return string|null The slug or null if not found
     */
    public static function get_slug_from_class_name($class_name) {
        foreach (self::$verifiers as $slug => $verifier) {
            if ($verifier['class'] === $class_name) {
                return $slug;
            }
        }
        return null;
    }
}
