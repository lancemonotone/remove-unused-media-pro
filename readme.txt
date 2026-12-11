=== Remove Unused Media Pro ===
Contributors: wordpressdeveloper
Tags: media, attachments, cleanup, images, unused media
Requires at least: 5.0
Tested up to: 6.3
Requires PHP: 7.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Safely identify and delete unused media files to free up server space and keep your WordPress media library organized.

== Description ==

Remove Unused Media Pro is a powerful utility that helps you identify and safely delete images that are not being used anywhere on your WordPress site. The plugin performs a comprehensive scan of your content to ensure that only truly unused files are flagged for deletion.

= Key Features =

* **Comprehensive Scanning**: Checks for images used in post content, featured images, galleries, custom fields, widgets, menus, and taxonomy terms
* **Safety First**: Multiple safeguards to prevent accidental deletion of in-use media
* **Batch Processing**: Handle large media libraries with ease
* **Detail View**: See all information about unused media before deciding to delete
* **Selective Deletion**: Choose which files to delete and which to keep
* **Backup Option**: Create backups of files before deletion
* **Move to Trash**: Option to move files to trash instead of permanent deletion
* **Detailed Logs**: Keep track of all scans and deletions
* **Customizable Settings**: Configure which post types and taxonomies to scan

= The Scan Process =

The plugin performs a thorough scan of your website to find unused media files:

1. It checks all post types for featured images
2. It scans post content for embedded images
3. It looks for gallery shortcodes that include the image
4. It checks custom fields for image references
5. It scans taxonomy terms for associated images
6. It checks widget areas for image widgets
7. It examines menu items for images

Only if an image is not found in any of these places is it considered unused.

= Safety Features =

* Dry run mode to preview what would be deleted
* Option to move files to trash instead of permanent deletion
* Backup option before deletion
* Detailed logging of all actions
* Exclude images by date
* Confirmation prompts before deletion

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/remove-unused-media-pro` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to 'Unused Media' in the admin menu to use the plugin

== Frequently Asked Questions ==

= Will this plugin delete images that are in use? =

No, the plugin performs a comprehensive scan to ensure that only truly unused images are identified for deletion. It checks post content, featured images, galleries, custom fields, widgets, menus, and taxonomy terms.

= Is there a way to recover deleted images? =

Yes, if you enable the "Move to Trash" option in the settings, deleted images will be moved to the WordPress trash where they can be restored. Additionally, you can enable the backup feature to create backups of files before deletion.

= Can I exclude certain images from being identified as unused? =

Yes, you can exclude images by date in the settings. This is useful if you want to keep all images uploaded after a certain date.

= How does the plugin handle large media libraries? =

The plugin uses batch processing to handle large media libraries. You can adjust the batch size in the settings to optimize performance for your server.

= Will this plugin work with custom post types and taxonomies? =

Yes, the plugin scans all public post types and taxonomies by default. You can customize which post types and taxonomies to scan in the settings.

== Screenshots ==

1. Dashboard with statistics and scan controls
2. Scan results showing unused media files
3. Settings page
4. Logs page

== Changelog ==

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.0.0 =
Initial release 