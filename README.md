# Remove Unused Media Pro

WordPress plugin that finds media attachments not used on the site, then lets you trash or delete them with backups and logs.

**Author:** [Rus Miller](https://rusmiller.com)  
**License:** GPL v2 or later  
**Requires:** WordPress 5.0+, PHP 7.2+

## What it does

Large media libraries collect orphans: uploads that never made it into content, leftover featured images, or files left behind after content changes. This plugin scans for those files and gives you a reviewable list before anything is removed.

## Features

- Scans featured images, post content embeds, galleries, custom fields (including ACF), widgets, menus, taxonomy term media, and Customizer usage
- Batch scanning for large libraries
- Media breakdown stats and a filterable results list
- Selective trash or permanent delete
- Optional metadata backups before removal
- Activity logs
- Settings for post types, taxonomies, date exclusions, and batch size
- Extensible verifier registry and premium pre-scan hooks (including The Events Calendar orphan detection)

## Safety

- Review unused items before acting
- Prefer trash over permanent delete when you want an undo path
- Enable backups before deletion
- Exclude media by upload date
- Detailed logs of scans and deletions

The scanner is thorough, but no automated tool can guarantee every theme, page builder, or third-party reference. Spot-check important assets before bulk actions, especially on production.

## Installation

1. Clone or download this repository into `wp-content/plugins/remove-unused-media-pro`
2. Activate **Remove Unused Media Pro** in the WordPress Plugins screen
3. Open **Unused Media** in the admin menu

```bash
cd wp-content/plugins
git clone https://github.com/lancemonotone/remove-unused-media-pro.git
```

## Usage

1. Run a scan from the dashboard
2. Review results and the media breakdown
3. Trash or delete selected items (with backups if enabled)
4. Check Logs if you need an audit trail

## Requirements

| Requirement | Version |
|-------------|---------|
| WordPress   | 5.0+    |
| PHP         | 7.2+    |

## Development notes

- Main bootstrap: `remove-unused-media-pro.php`
- Admin UI, scanner, cleaner: `admin/`
- Core services (data, trash, backups, logger): `includes/`
- Usage verifiers: `admin/verification-strategies/`
- Internal design notes: `docs/`

## Changelog

### 1.0.0

- Initial release

## License

GPL v2 or later. See [License URI](http://www.gnu.org/licenses/gpl-2.0.html).
