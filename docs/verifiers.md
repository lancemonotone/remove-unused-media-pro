# Verifier Modal Adjustments: Featured Images Example

This document outlines the plan to adjust the display of items in the "Used as featured image in" section of the verifier modals, using the "Featured Images" verifier as the primary example. These changes aim to improve usability by providing direct links to both the front-end view and the admin edit page for related content.

## Goal

For each post listed in the "Used as featured image in" section of a verifier modal:

1.  The post title (e.g., "The Clark Art Institute") should become a hyperlink to the front-end permalink of that post.
2.  The current "eyeball" icon (which links to the front-end view, often using a URL like `/?p=ID`) should be replaced with an "edit pencil" icon. This new icon should link to the WordPress admin edit page for that post.

## Reasoning for Changes

To implement this, modifications will be made in two main areas:

1.  **PHP (`Featured_Images_Verifier`):**
    The `get_samples` method in `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-featured-images-verifier.php` will be updated. When it gathers details of posts using an image as a featured image, it currently provides a `url` (which is the permalink).

    - This `url` field will be renamed to `permalink` for better clarity.
    - A new field, `edit_url`, will be added to contain the direct link to the WordPress admin editor for that post (obtained via `get_edit_post_link()`).

2.  **JavaScript (`stats-display.js`):**
    The `createSampleElement` function in `wp-content/plugins/remove-unused-media-pro/admin/js/media-breakdown/stats-display.js`, which renders each item in the modal, will be modified:
    - It will use the `item.permalink` to make the post title a clickable link, opening in a new tab.
    - It will use the `item.edit_url` for a new "edit pencil" icon (`dashicons-edit`), replacing the old "eyeball" icon. This link will also open in a new tab. The title attribute for this icon will be updated to "Edit [Post Type] \'[Post Title]\'" (e.g., "Edit Event \'My Awesome Event\'").

This approach ensures that the necessary data is provided by the PHP backend, and the JavaScript frontend handles the presentation as required.

## Proposed Code Edits

### 1. PHP Change

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-featured-images-verifier.php`

Modify the section within the `get_samples` method where `$usage_info` is populated:

```php
// ... existing code ...
foreach ($usages_for_attachment as $usage) {
    // Ensure that the post object for the usage is valid
    $post_object = get_post($usage->post_id);
    if (!$post_object instanceof \WP_Post) {
        continue; // Skip if post not found or invalid
    }

    $usage_info[] = [
        'id' => $usage->post_id,
        'title' => $usage->post_title,
        'type' => $usage->post_type,
        'permalink' => get_permalink($usage->post_id), // Renamed from 'url' for clarity
        'edit_url' => get_edit_post_link($usage->post_id, ''), // Added edit_url
        'context' => $this->get_post_type_label($usage->post_type) . ' (' . $usage->post_status . ')',
    ];
}
// ... existing code ...
```

### 2. JavaScript Change

**File:** `wp-content/plugins/remove-unused-media-pro/admin/js/media-breakdown/stats-display.js`

Modify the `sample.usageItems.forEach` loop within the `createSampleElement` function:

```javascript
// ... existing code ...
if (sample.usageItems && sample.usageItems.length > 0) {
    const usageList = document.createElement('ul');
    usageList.className = 'rump-usage-list';

    sample.usageItems.forEach(item => {
        const listItem = document.createElement('li');

        let titleHtml = item.title || 'Untitled';
        // Ensure item.permalink is a string and not empty before creating a link
        if (item.permalink && typeof item.permalink === 'string' && item.permalink.trim() !== '') {
            titleHtml = `<a href="${item.permalink}" target="_blank" title="View '${item.title || 'item'}' on site">${item.title || 'Untitled'}</a>`;
        }

        let editIconHtml = '';
        // Ensure item.edit_url is a string and not empty before creating a link
        if (item.edit_url && typeof item.edit_url === 'string' && item.edit_url.trim() !== '') {
            editIconHtml = ` <a href="${item.edit_url}" target="_blank" class="rump-view-icon-link" title="Edit ${item.type || 'item'} '${item.title || ''}'"><span class="dashicons dashicons-edit"></span></a>`;
        }

        listItem.innerHTML = `${titleHtml}${editIconHtml}`;
        usageList.appendChild(listItem);
    });
    detailsDiv.appendChild(usageLabelP);
    detailsDiv.appendChild(usageList);
} else if (statType === 'unused') {
// ... existing code ...
```

## Notes

- **Permalink Handling:** The WordPress function `get_permalink()` will return the correct URL structure (e.g., `/?p=ID` or slug-based like `/my-post-slug/`) based on the site's permalink settings. The plugin will use whatever URL `get_permalink()` provides.
- **Applicability to Other Verifiers:** This pattern (PHP providing `permalink` and `edit_url`, JavaScript using them for display) can be adapted for other verifier modals that list posts, pages, custom post types, or similar content where a front-end view and an admin edit link are relevant.

## Verifier-Specific Plans

The general JavaScript change in `stats-display.js` (to render `item.title` as a link if `item.permalink` exists, and an edit icon if `item.edit_url` exists) will be the same for all applicable verifiers. The primary work involves modifying the PHP `get_samples` or an equivalent method (like `get_usage_details`) in each verifier class to provide these `permalink` and `edit_url` fields within the `usageItems` array.

---

### 1. ACF Images Verifier (`acf-images-verifier.php`)

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-acf-images-verifier.php`

**Analysis:**
ACF fields can be associated with posts, terms, users, or options. The `get_usage_details` method is the key place for modification. It needs to fetch and return appropriate links based on the `object_id`'s type.

**PHP Changes:**
Modify `ACF_Images_Verifier::get_usage_details(int $attachment_id): array`

```php
// ... inside ACF_Images_Verifier class ...

    /**
     * Get usage details for an attachment.
     *
     * @param int $attachment_id Attachment ID.
     * @return array Array of usage items, each with title, permalink, edit_url, type, and context_info.
     */
    public function get_usage_details(int $attachment_id): array {
        if (!$this->is_acf_active) {
            return [];
        }

        $usages_query_results = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->index_table_name} WHERE attachment_id = %d",
                $attachment_id
            )
        );

        $usage_items_for_js = [];
        foreach ($usages_query_results as $usage_db_row) {
            $object_title = '';
            $object_type_label = __('Post/Page', 'remove-unused-media-pro'); // Default
            $object_permalink = '';
            $object_edit_url = '';
            $post_type_slug = 'post'; // Default

            // Note: ACF can associate fields with users, terms, options, etc.
            // This current implementation primarily handles post objects.
            // Enhancements would be needed for user permalinks/edit_urls or term links.
            if ($usage_db_row->object_id) {
                $post_object = get_post($usage_db_row->object_id);
                if ($post_object instanceof \WP_Post) {
                    $object_title = $post_object->post_title ?: __('(no title)', 'remove-unused-media-pro');
                    $post_type_slug = $post_object->post_type;
                    $post_type_object = get_post_type_object($post_type_slug);
                    if ($post_type_object) {
                        $object_type_label = $post_type_object->labels->singular_name;
                    }
                    $object_permalink = get_permalink($post_object->ID);
                    $object_edit_url = get_edit_post_link($post_object->ID, '');
                } else {
                    // Could be a term ID or user ID if object_id isn't a post.
                    // For simplicity, we'll leave these blank for now if not a post.
                    // Future enhancement: check object type and get term/user links.
                    $object_title = sprintf(__('Object ID: %d (type unknown)', 'remove-unused-media-pro'), $usage_db_row->object_id);
                }
            }

            $field_context_info = sprintf(
                __('ACF Field: %s', 'remove-unused-media-pro'),
                '<code>' . esc_html($usage_db_row->field_name) . '</code>'
            );

            $usage_items_for_js[] = [
                'title' => $object_title,
                'permalink' => $object_permalink,
                'edit_url' => $object_edit_url,
                'type' => $object_type_label,
                'type_slug' => $post_type_slug,
                'id' => $usage_db_row->object_id,
                'context_info' => $field_context_info,
            ];
        }
        return $usage_items_for_js;
    }

// Modify get_samples to correctly pass the structured $acf_usage_items
// to $this->format_sample under the 'usageItems' key.

    public function get_samples(int $offset, int $limit): array {
        if (!$this->is_acf_active) {
            return [ /* ... ACF not active response ... */ ];
        }

        // ... (initial variable setup) ...

        $total_count_sql = "SELECT COUNT(DISTINCT attachment_id) FROM {$this->index_table_name}";
        $total_count = (int) $this->wpdb->get_var($total_count_sql);

        if ($total_count === 0) {
            return [ /* ... ACF index empty response ... */ ];
        }

        $distinct_attachments_sql = $this->wpdb->prepare( /* ... SQL to get distinct attachment IDs ... */ );
        $distinct_attachment_ids = $this->wpdb->get_col($distinct_attachments_sql);

        if (empty($distinct_attachment_ids)) {
            return [ /* ... No distinct attachments response ... */ ];
        }

        $samples_data = [];
        foreach ($distinct_attachment_ids as $att_id_str) {
            $att_id = (int) $att_id_str;
            $attachment_post_obj = get_post($att_id);
            if (!$attachment_post_obj instanceof \WP_Post) {
                continue;
            }

            $acf_usage_items = $this->get_usage_details($att_id); // This now returns the structured array

            $overall_sample_usage_details = [
                'usage_context' => __('Used in ACF Fields', 'remove-unused-media-pro'),
                'description' => sprintf(_n('Found in %d ACF location.', 'Found in %d ACF locations.', count($acf_usage_items), 'remove-unused-media-pro'), count($acf_usage_items)),
                'usageItems' => $acf_usage_items // Pass the structured array here
            ];

            $samples_data[] = $this->format_sample(
                $att_id,
                $attachment_post_obj,
                $overall_sample_usage_details
            );
        }

        // ... (query_info, has_more, and return statement) ...
        $query_info = sprintf( /* ... query info string ... */ );
        $has_more = ($offset + count($distinct_attachment_ids)) < $total_count;

        return [
            'samples' => $samples_data,
            'query_info' => $query_info,
            'confidence' => 95, // Example confidence
            'has_more' => $has_more,
            'total_count' => $total_count,
        ];
    }
```

**Note:** The `ACF_Images_Verifier` might store usages related to terms or users if ACF fields are attached to them. The provided `get_usage_details` mainly focuses on post objects. Future enhancements could detect the object type and provide appropriate permalinks/edit URLs for terms (using `get_term_link`, `get_edit_term_link`) or users (using `get_author_posts_url`, `get_edit_user_link`).

---

### 2. Attached To Content Verifier (`attached-to-content-verifier.php`)

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-attached-to-content-verifier.php`

**Analysis:**
This verifier identifies attachments directly attached to parent posts. The `get_samples` method already retrieves the parent post's permalink (as `url`) and edit link (as `edit_url`).

**PHP Changes:**
Modify `Attached_To_Content_Verifier::get_samples(int $offset, int $limit): array`

The main change is to ensure the keys are `permalink` and `edit_url` for consistency and that they are placed within the `usageItems` array correctly when passed to `format_sample`.

```php
// ... inside Attached_To_Content_Verifier class ...
    public function get_samples(int $offset, int $limit): array {
        // ... (initial checks and setup) ...

        $sql = $this->wpdb->prepare(
            // ... SQL to get distinct attachment_id that have a post_parent ...
        );
        $distinct_attachment_ids = $this->wpdb->get_col($sql);

        // ... (handle empty $distinct_attachment_ids) ...

        $samples_data = [];
        foreach ($distinct_attachment_ids as $att_id_str) {
            $att_id = (int) $att_id_str;
            $attachment_post_obj = get_post($att_id);
            if (!$attachment_post_obj instanceof \WP_Post || $attachment_post_obj->post_parent == 0) {
                continue;
            }

            $parent_post = get_post($attachment_post_obj->post_parent);
            if (!$parent_post instanceof \WP_Post) {
                continue;
            }

            $parent_post_type_obj = get_post_type_object($parent_post->post_type);
            $parent_type_label = $parent_post_type_obj ? $parent_post_type_obj->labels->singular_name : $parent_post->post_type;

            $usage_items = [[ // Array of usage items, even if just one
                'id' => $parent_post->ID,
                'title' => $parent_post->post_title ?: __('(no title)', 'remove-unused-media-pro'),
                'permalink' => get_permalink($parent_post->ID),
                'edit_url' => get_edit_post_link($parent_post->ID, ''),
                'type' => $parent_type_label,
                'type_slug' => $parent_post->post_type,
            ]];

            $sample_usage_details = [
                'usage_context' => __('Attached to Content', 'remove-unused-media-pro'),
                'description' => sprintf(__('Attached to: %s "%s"', 'remove-unused-media-pro'), $parent_type_label, $parent_post->post_title),
                'usageItems' => $usage_items
            ];

            $samples_data[] = $this->format_sample(
                $att_id,
                $attachment_post_obj,
                $sample_usage_details
            );
        }

        // ... (query_info, has_more, total_count, and return statement) ...
        return [ /* ... */ ];
    }
```

---

### 3. Embedded In Content Verifier (`embedded-in-content-verifier.php`)

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-embedded-in-content-verifier.php`

**Analysis:**
This verifier finds images embedded in post content. The `get_samples` method needs to identify the post where the image is embedded and provide its permalink and edit URL.

**PHP Changes:**
Modify `Embedded_In_Content_Verifier::get_samples(int $offset, int $limit): array`

```php
// ... inside Embedded_In_Content_Verifier class ...
    public function get_samples(int $offset, int $limit): array {
        // ... (initial checks and setup) ...

        // SQL to get distinct attachment_ids that are found in the index table
        $distinct_attachments_sql = $this->wpdb->prepare( /* ... SQL ... */ );
        $distinct_attachment_ids = $this->wpdb->get_col($distinct_attachments_sql);

        // ... (handle empty $distinct_attachment_ids) ...

        $samples_data = [];
        foreach ($distinct_attachment_ids as $att_id_str) {
            $att_id = (int) $att_id_str;
            $attachment_post_obj = get_post($att_id);
            if (!$attachment_post_obj instanceof \WP_Post) {
                continue;
            }

            // Get one example post where this attachment is used from the index table
            $usage_example_sql = $this->wpdb->prepare(
                "SELECT p.ID as post_id, p.post_title, p.post_type
                 FROM {$this->index_table_name} idx
                 JOIN {$this->wpdb->posts} p ON idx.object_id = p.ID
                 WHERE idx.attachment_id = %d AND idx.object_type = 'post'
                 ORDER BY RAND()
                 LIMIT 1",
                $att_id
            );
            $usage_example = $this->wpdb->get_row($usage_example_sql);

            $usage_items = [];
            if ($usage_example) {
                $post_type_obj = get_post_type_object($usage_example->post_type);
                $type_label = $post_type_obj ? $post_type_obj->labels->singular_name : $usage_example->post_type;
                $usage_items[] = [
                    'id' => $usage_example->post_id,
                    'title' => $usage_example->post_title ?: __('(no title)', 'remove-unused-media-pro'),
                    'permalink' => get_permalink($usage_example->post_id),
                    'edit_url' => get_edit_post_link($usage_example->post_id, ''),
                    'type' => $type_label,
                    'type_slug' => $usage_example->post_type,
                ];
            }

            $sample_usage_details = [
                'usage_context' => __('Embedded in Content', 'remove-unused-media-pro'),
                'description' => $usage_example ? sprintf(__('Found in %s: "%s"', 'remove-unused-media-pro'), $type_label, $usage_example->post_title) : __('Usage details not found in sample.', 'remove-unused-media-pro'),
                'usageItems' => $usage_items
            ];

            $samples_data[] = $this->format_sample(
                $att_id,
                $attachment_post_obj,
                $sample_usage_details
            );
        }

        // ... (query_info, has_more, total_count, and return statement) ...
        return [ /* ... */ ];
    }
```

---

### 4. In Custom Fields Verifier (`in-custom-fields-verifier.php`)

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-in-custom-fields-verifier.php`

**Analysis:**
This verifier finds images in post custom fields. `get_samples` needs to provide permalink and edit URL for the post associated with the custom field.

**PHP Changes:**
Modify `In_Custom_Fields_Verifier::get_samples(int $offset, int $limit): array`

```php
// ... inside In_Custom_Fields_Verifier class ...
    public function get_samples(int $offset, int $limit): array {
        // ... (initial checks and setup) ...

        // SQL to get distinct attachment_ids from the index
        $distinct_attachments_sql = $this->wpdb->prepare( /* ... SQL ... */ );
        $distinct_attachment_ids = $this->wpdb->get_col($distinct_attachments_sql);

        // ... (handle empty $distinct_attachment_ids) ...

        $samples_data = [];
        foreach ($distinct_attachment_ids as $att_id_str) {
            $att_id = (int) $att_id_str;
            $attachment_post_obj = get_post($att_id);
            if (!$attachment_post_obj instanceof \WP_Post) {
                continue;
            }

            // Get one example usage from the index table for this attachment
            $usage_example_sql = $this->wpdb->prepare(
                "SELECT idx.object_id as post_id, idx.meta_key, p.post_title, p.post_type
                 FROM {$this->index_table_name} idx
                 JOIN {$this->wpdb->posts} p ON idx.object_id = p.ID
                 WHERE idx.attachment_id = %d AND idx.object_type = 'post'
                 ORDER BY RAND()
                 LIMIT 1",
                $att_id
            );
            $usage_example = $this->wpdb->get_row($usage_example_sql);

            $usage_items = [];
            if ($usage_example) {
                $post_type_obj = get_post_type_object($usage_example->post_type);
                $type_label = $post_type_obj ? $post_type_obj->labels->singular_name : $usage_example->post_type;
                $usage_items[] = [
                    'id' => $usage_example->post_id,
                    'title' => $usage_example->post_title ?: __('(no title)', 'remove-unused-media-pro'),
                    'permalink' => get_permalink($usage_example->post_id),
                    'edit_url' => get_edit_post_link($usage_example->post_id, ''),
                    'type' => $type_label,
                    'type_slug' => $usage_example->post_type,
                    'context_info' => sprintf(__('Meta Key: %s', 'remove-unused-media-pro'), '<code>' . esc_html($usage_example->meta_key) . '</code>'),
                ];
            }

            $sample_usage_details = [
                'usage_context' => __('In Custom Fields', 'remove-unused-media-pro'),
                'description' => $usage_example ? sprintf(__('Found in %s "%s", Meta Key: %s', 'remove-unused-media-pro'), $type_label, $usage_example->post_title, $usage_example->meta_key) : __('Usage details not found in sample.', 'remove-unused-media-pro'),
                'usageItems' => $usage_items
            ];

            $samples_data[] = $this->format_sample(
                $att_id,
                $attachment_post_obj,
                $sample_usage_details
            );
        }

        // ... (query_info, has_more, total_count, and return statement) ...
        return [ /* ... */ ];
    }
```

---

### 5. In Menus Verifier (`in-menus-verifier.php`)

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-in-menus-verifier.php`

**Analysis:**
Menu items (`nav_menu_item`) are posts.

- **Edit Link:** `admin_url('nav-menus.php')` is more user-friendly.
- **View Link (Title):** Should be the menu item's actual navigation URL (`_menu_item_url` meta).

**PHP Changes:**
Modify `In_Menus_Verifier::get_samples(int $offset, int $limit): array`

```php
// ... inside In_Menus_Verifier class ...
    public function get_samples(int $offset, int $limit): array {
        // ... (initial checks and setup) ...

        // SQL to get distinct attachment_ids from the index
        $distinct_attachments_sql = $this->wpdb->prepare( /* ... SQL ... */ );
        $distinct_attachment_ids = $this->wpdb->get_col($distinct_attachments_sql);

        // ... (handle empty $distinct_attachment_ids) ...

        $samples_data = [];
        foreach ($distinct_attachment_ids as $att_id_str) {
            $att_id = (int) $att_id_str;
            $attachment_post_obj = get_post($att_id);
            if (!$attachment_post_obj instanceof \WP_Post) {
                continue;
            }

            // Get one example menu item usage from the index
            $usage_example_sql = $this->wpdb->prepare(
                "SELECT idx.object_id as menu_item_id, p.post_title as menu_item_label
                 FROM {$this->index_table_name} idx
                 JOIN {$this->wpdb->posts} p ON idx.object_id = p.ID
                 WHERE idx.attachment_id = %d AND idx.object_type = 'nav_menu_item'
                 ORDER BY RAND()
                 LIMIT 1",
                $att_id
            );
            $usage_example = $this->wpdb->get_row($usage_example_sql);

            $usage_items = [];
            if ($usage_example) {
                $menu_item_id = $usage_example->menu_item_id;
                $menu_item_label = $usage_example->menu_item_label ?: __('(no label)', 'remove-unused-media-pro');
                $menu_item_target_url = get_post_meta($menu_item_id, '_menu_item_url', true);
                // Find which menu this item belongs to for context
                $menu_name = __('Unknown Menu', 'remove-unused-media-pro');
                $terms = wp_get_object_terms($menu_item_id, 'nav_menu');
                if (!is_wp_error($terms) && !empty($terms)) {
                    $menu_name = $terms[0]->name;
                }

                $usage_items[] = [
                    'id' => $menu_item_id,
                    'title' => $menu_item_label,
                    'permalink' => $menu_item_target_url ?: '#', // Link to its actual target
                    'edit_url' => admin_url('nav-menus.php'),    // General link to menus editor
                    'type' => __('Menu Item', 'remove-unused-media-pro'),
                    'type_slug' => 'nav_menu_item',
                    'context_info' => sprintf(__('In Menu: %s', 'remove-unused-media-pro'), esc_html($menu_name)),
                ];
            }

            $sample_usage_details = [
                'usage_context' => __('Used in Menus', 'remove-unused-media-pro'),
                'description' => $usage_example ? sprintf(__('Found as thumbnail for menu item: "%s"', 'remove-unused-media-pro'), $menu_item_label) : __('Usage details not found in sample.', 'remove-unused-media-pro'),
                'usageItems' => $usage_items
            ];

            $samples_data[] = $this->format_sample(
                $att_id,
                $attachment_post_obj,
                $sample_usage_details
            );
        }

        // ... (query_info, has_more, total_count, and return statement) ...
        return [ /* ... */ ];
    }
```

---

### 6. In Taxonomies Verifier (`in-taxonomies-verifier.php`)

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-in-taxonomies-verifier.php`

**Analysis:**
This verifier finds images in term metadata. `get_samples` needs `get_term_link()` and `get_edit_term_link()`.

**PHP Changes:**
Modify `In_Taxonomies_Verifier::get_samples(int $offset, int $limit): array`

```php
// ... inside In_Taxonomies_Verifier class ...
    public function get_samples(int $offset, int $limit): array {
        // ... (initial checks and setup) ...

        // SQL to get distinct attachment_ids from the index
        $distinct_attachments_sql = $this->wpdb->prepare( /* ... SQL ... */ );
        $distinct_attachment_ids = $this->wpdb->get_col($distinct_attachments_sql);

        // ... (handle empty $distinct_attachment_ids) ...

        $samples_data = [];
        foreach ($distinct_attachment_ids as $att_id_str) {
            $att_id = (int) $att_id_str;
            $attachment_post_obj = get_post($att_id);
            if (!$attachment_post_obj instanceof \WP_Post) {
                continue;
            }

            // Get one example term usage from the index
            $usage_example_sql = $this->wpdb->prepare(
                "SELECT idx.object_id as term_id, idx.meta_key, t.name as term_name, tx.taxonomy
                 FROM {$this->index_table_name} idx
                 JOIN {$this->wpdb->terms} t ON idx.object_id = t.term_id
                 JOIN {$this->wpdb->term_taxonomy} tx ON t.term_id = tx.term_id
                 WHERE idx.attachment_id = %d AND idx.object_type = 'term'
                 ORDER BY RAND()
                 LIMIT 1",
                $att_id
            );
            $usage_example = $this->wpdb->get_row($usage_example_sql);

            $usage_items = [];
            if ($usage_example) {
                $term_id = $usage_example->term_id;
                $term_name = $usage_example->term_name ?: __('(no name)', 'remove-unused-media-pro');
                $taxonomy = $usage_example->taxonomy;
                $taxonomy_obj = get_taxonomy($taxonomy);
                $type_label = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $taxonomy;

                $usage_items[] = [
                    'id' => $term_id,
                    'title' => $term_name,
                    'permalink' => get_term_link((int)$term_id, $taxonomy),
                    'edit_url' => get_edit_term_link((int)$term_id, $taxonomy),
                    'type' => $type_label,
                    'type_slug' => $taxonomy, // Store taxonomy slug
                    'context_info' => sprintf(__('Meta Key: %s', 'remove-unused-media-pro'), '<code>' . esc_html($usage_example->meta_key) . '</code>'),
                ];
            }

            $sample_usage_details = [
                'usage_context' => __('In Taxonomy Terms', 'remove-unused-media-pro'),
                'description' => $usage_example ? sprintf(__('Found in %s "%s", Meta Key: %s', 'remove-unused-media-pro'), $type_label, $term_name, $usage_example->meta_key) : __('Usage details not found in sample.', 'remove-unused-media-pro'),
                'usageItems' => $usage_items
            ];

            $samples_data[] = $this->format_sample(
                $att_id,
                $attachment_post_obj,
                $sample_usage_details
            );
        }

        // ... (query_info, has_more, total_count, and return statement) ...
        return [ /* ... */ ];
    }
```

---

### 7. In Widgets Verifier (`in-widgets-verifier.php`)

**File:** `wp-content/plugins/remove-unused-media-pro/admin/verification-strategies/class-in-widgets-verifier.php`

**Analysis:**

- **Edit Link:** `admin_url('widgets.php')` is the most practical.
- **View Link (Title):** Not directly applicable. The title of a usage item would be the widget name or the path within the widget's data.

**PHP Changes:**
Modify `In_Widgets_Verifier::get_samples(int $offset, int $limit): array`

The concept of a `permalink` for the widget title is less relevant. We'll provide an `edit_url` to the main widgets page. The title will remain text.

```php
// ... inside In_Widgets_Verifier class ...
    public function get_samples(int $offset, int $limit): array {
        // ... (initial checks and setup) ...

        // SQL to get distinct attachment_ids from the index
        $distinct_attachments_sql = $this->wpdb->prepare( /* ... SQL ... */ );
        $distinct_attachment_ids = $this->wpdb->get_col($distinct_attachments_sql);

        // ... (handle empty $distinct_attachment_ids) ...

        $samples_data = [];
        foreach ($distinct_attachment_ids as $att_id_str) {
            $att_id = (int) $att_id_str;
            $attachment_post_obj = get_post($att_id);
            if (!$attachment_post_obj instanceof \WP_Post) {
                continue;
            }

            // Get one example widget usage from the index
            // object_id is widget_id_base, field_path indicates where the ID was found
            $usage_example_sql = $this->wpdb->prepare(
                "SELECT idx.object_id as widget_id_base, idx.field_path
                 FROM {$this->index_table_name} idx
                 WHERE idx.attachment_id = %d AND idx.object_type = 'widget'
                 ORDER BY RAND()
                 LIMIT 1",
                $att_id
            );
            $usage_example = $this->wpdb->get_row($usage_example_sql);

            $usage_items = [];
            $widget_name_for_desc = __('Unknown Widget', 'remove-unused-media-pro');

            if ($usage_example) {
                global $wp_widget_factory;
                $widget_obj = $wp_widget_factory->get_widget_object($usage_example->widget_id_base);
                $widget_title_display = $widget_obj ? $widget_obj->name : $usage_example->widget_id_base;
                if ($widget_obj) $widget_name_for_desc = $widget_obj->name;

                $usage_items[] = [
                    'id' => null, // No specific ID for a widget instance link here
                    'title' => $widget_title_display, // Display widget name
                    'permalink' => null, // No direct permalink for a widget usage
                    'edit_url' => admin_url('widgets.php'), // Link to general widgets admin page
                    'type' => __('Widget', 'remove-unused-media-pro'),
                    'type_slug' => 'widget',
                    'context_info' => !empty($usage_example->field_path) ? sprintf(__('Path: %s', 'remove-unused-media-pro'), '<code>' . esc_html($usage_example->field_path) . '</code>') : '',
                ];
            }

            $sample_usage_details = [
                'usage_context' => __('Used in Widgets', 'remove-unused-media-pro'),
                'description' => $usage_example ? sprintf(__('Found in widget: %s', 'remove-unused-media-pro'), esc_html($widget_name_for_desc)) : __('Usage details not found in sample.', 'remove-unused-media-pro'),
                'usageItems' => $usage_items
            ];

            $samples_data[] = $this->format_sample(
                $att_id,
                $attachment_post_obj,
                $sample_usage_details
            );
        }

        // ... (query_info, has_more, total_count, and return statement) ...
        return [ /* ... */ ];
    }
```

This covers the specific plans for each verifier. The JavaScript changes will then generically handle the `permalink` and `edit_url` if they are provided in `usageItems`.
