# Remove Unused Media Pro - Includes Functionality Overview

This document outlines the purpose of core classes within the `includes` directory, grouped by functionality.

## Plugin Lifecycle & Core

- `class-loader.php`: Orchestrates the loading of all plugin components and registers necessary WordPress hooks (actions and filters).
- `class-activator.php`: Executes code specifically during plugin activation (e.g., creates database tables, sets default options).
- `class-deactivator.php`: Executes code specifically during plugin deactivation (e.g., cleans up scheduled tasks).

## Data Interaction & Management

- `class-data.php`: The primary interface for database queries related to media attachments and their usage across WordPress (content, meta, taxonomies, etc.).
- `class-backup-manager.php`: Manages the process of creating, restoring, and deleting SQL backups of media metadata before permanent deletion.
- `class-trash-manager.php`: Implements a custom trash system, moving media items to a separate table for later restoration or permanent deletion.

## Utilities & Services

- `class-logger.php`: Handles logging of plugin activities to a dedicated database table, supporting different log levels.
- `class-util.php`: Provides a collection of static helper functions for common tasks (e.g., data formatting, retrieving settings, capability checks).
- `class-verifier-registry.php`: Acts as a central registry to map short identifiers (slugs) to the full class names and file locations of different media usage verification strategies.
