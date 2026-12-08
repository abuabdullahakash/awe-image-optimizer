=== AWE Image Optimizer ===
Contributors: abuabdullahakash
Tags: image optimizer, webp, image compression, speed, performance
Requires at least: 5.8
Tested up to: 7.1
Stable tag: 1.1.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A lightweight, zero-dependency WordPress image optimizer that converts JPG and PNG images to WebP locally with automatic URL syncing and safe restore.

== Description ==

AWE Image Optimizer is a fast, zero-SaaS WordPress plugin that automatically converts bulky JPG and PNG images into compressed WebP files using your server's native WordPress Image Editor (`GD` or `Imagick`). There are no external APIs, upload quotas, or paid subscriptions.

= Core Features =
* **Automatic WebP Conversion on Upload:** Converts newly uploaded JPG/PNG images and all generated thumbnail sizes to WebP cleanly without corrupting attachment metadata.
* **Smart Size Guard:** Automatically discards any WebP conversion whose output is larger than the original image so file sizes only go down.
* **Automatic Post & Elementor URL Sync:** Updates `post_content` and `_elementor_data` references on optimization and revert cleanly on restore so existing pages never break with `404` images.
* **Bulk Optimization & Inline Actions:** Optimize your Media Library from **AWE Optimizer** dashboard or row-by-row directly inside the Media Library list view.
* **Safe Backup & Deterministic Restore:** Keeps original JPG/PNG backups enabled by default (`_aweio_original_file`) with one-click restore and `realpath()` containment protection.
* **Smart Auto-Heal:** Clears Elementor, Divi, WP Rocket, LiteSpeed Cache, W3 Total Cache, and Autoptimize caches after bulk runs.

== Installation ==

1. Download `awe-image-optimizer.zip` from the latest GitHub Release.
2. Upload `awe-image-optimizer.zip` via **WordPress Admin > Plugins > Add New > Upload Plugin** and click **Install Now**.
3. Activate the plugin through the **Plugins** menu.
4. Navigate to **AWE Optimizer** in the WordPress admin sidebar to check WebP support, adjust WebP quality (`1-100`), and optimize existing media.

== Frequently Asked Questions ==

= Does this plugin require an external API key or SaaS account? =
No. All conversions run locally on your server via WordPress core's `wp_get_image_editor()` (`GD` or `Imagick`).

= What if a WebP version ends up bigger than the original? =
AWE Image Optimizer automatically deletes the larger WebP file and skips replacement so you never lose space.

= What happens to existing posts and Elementor pages? =
`AWEIO_Optimizer::replace_url_references()` automatically updates image paths inside `post_content` and Elementor `_elementor_data` JSON, and reverses them if you click **Restore Original**.

== Changelog ==

= 1.1.0 =
* Bug Fix: Fixed `auto_optimize_upload()` metadata corruption by passing in-memory `$metadata` to `process_attachment()` before WordPress writes `wp_postmeta`.
* Bug Fix: Added automatic `post_content` and Elementor `_elementor_data` URL reference syncing on both WebP optimization and Restore.
* Bug Fix: Fixed undefined `$base_dir` warning on metadata-based restore, enabled `aweio_backup_original` safely by default, discarded WebP files larger than the original, and added server `wp_image_editor_supports('image/webp')` check + dashboard alert.
* Bug Fix: Excluded trashed attachments (`post_status = 'inherit'`) from stats/bulk counts, replaced `add_submenu_page('null', ...)` deprecation, and returned structured `{status, message}` AJAX responses.
* Security: Added per-attachment `current_user_can('edit_post', $id)` checks (fixing IDOR), required `manage_options` on Dashboard/Settings, strictly validated `aweio_batch_<12alnum>` transient prefix, enforced `realpath()` restore containment, removed `@set_time_limit`, and used `$wpdb->prepare()` in `uninstall.php`.
* Compatibility: Verified syntax across PHP `7.4 - 8.5` and updated WordPress `5.8 - 7.1` compatibility + clean `awe-image-optimizer/` release packaging.

= 1.0.1 =
* Added Auto-Heal cache clearing for Elementor, Divi, WP Rocket, LiteSpeed, W3 Total Cache, and Autoptimize, plus metadata-based restore.

= 1.0.0 =
* Initial release with WebP conversion engine and bulk processing UI.
