=== AWE Image Optimizer ===
Contributors: abuabdullahakash
Tags: image optimizer, webp, avif, image compression, performance
Requires at least: 5.8
Tested up to: 7.2
Stable tag: 2.0.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-bloat local WebP and AVIF image optimizer with memory guard, max-width resize, URL sync, savings column, backup manager, and WP-CLI.

== Description ==

AWE Image Optimizer is a fast, zero-SaaS WordPress plugin that converts bulky JPG and PNG images into compressed WebP or AVIF files locally using your server's native WordPress Image Editor (`GD` or `Imagick`). It loads zero frontend CSS/JS and zero plugin classes on normal visitor page requests, with no external APIs, upload quotas, or paid subscriptions.

= Core Features =
* **Zero Frontend Overhead:** Loads optimizer classes strictly in wp-admin, REST requests, WP-CLI, and cron. Normal frontend visitors trigger 0 KB of CSS/JS and 0 extra DB queries.
* **WebP & Optional AVIF Encoding:** Converts JPG and PNG images (and all thumbnail sizes) to WebP by default or AVIF when supported by your server PHP `GD` or `Imagick` extension, with automatic fallback to WebP.
* **PHP Memory Guard & APNG Protection:** Checks available PHP RAM before opening large images to prevent HTTP 500 out-of-memory crashes on shared hosting, and skips animated PNG (APNG) files safely.
* **Optional Max-Width Resize Cap:** Automatically downscales oversized camera uploads (for example, 4000px wide images down to 2560px) before encoding while preserving aspect ratio and never upscaling.
* **Targeted Post & Elementor URL Sync:** Skips URL scanning completely on brand-new uploads, and uses targeted primary-key updates inside `post_content` and `_elementor_data` JSON when optimizing or restoring existing media.
* **Media Library Savings Column:** Shows `WEBP` or `AVIF` format pills, exact percent saved, and saved bytes directly inside the Media Library list view alongside inline Optimize and Restore links.
* **Modern Dashboard, Pause/Resume & Backup Manager:** Full-width dashboard with live server diagnostics, Pause/Resume and Retry Failed bulk controls, disk usage counter, and 1-click Clear All Backups with `realpath()` containment checks.
* **WP-CLI Support:** Includes `wp aweio stats`, `wp aweio optimize`, `wp aweio restore`, and `wp aweio clear-backups` commands for huge Media Libraries without browser timeouts.
* **Safe Data Retention on Uninstall:** Preserves restore pointers and settings by default unless you explicitly opt in to cleanup on plugin deletion.

== Installation ==

1. Upload `awe-image-optimizer.zip` via **WordPress Admin > Plugins > Add New > Upload Plugin** and click **Install Now**.
2. Activate the plugin through the **Plugins** menu.
3. Open **AWE Optimizer** in the WordPress admin sidebar to check server engine diagnostics (`GD`/`Imagick`, WebP, AVIF, PHP Memory), configure quality/format/max-width, and optimize existing media.

== Frequently Asked Questions ==

= Does this plugin require an external API key or SaaS account? =
No. All conversions run locally on your server via WordPress core's `wp_get_image_editor()` (`GD` or `Imagick`).

= What if my server does not support AVIF? =
The dashboard automatically detects AVIF support and disables the AVIF option if unavailable, falling back safely to WebP.

= What if a WebP or AVIF file ends up larger than the original? =
AWE Image Optimizer automatically deletes the larger output file and skips replacement so file sizes only go down.

= What happens to existing posts and Elementor pages? =
`AWEIO_Optimizer::replace_url_references()` runs targeted lookups and updates matching paths inside `post_content` and `_elementor_data` JSON, and reverses them on **Restore Original**.

= How do I optimize thousands of images without hitting browser timeouts? =
Use the built-in WP-CLI commands over SSH: `wp aweio stats`, `wp aweio optimize --limit=500`, `wp aweio restore --id=123`, or `wp aweio clear-backups --yes`.

= Will deleting the plugin break my Restore backups? =
No. Restore metadata is preserved by default unless you enable **Uninstall Data Cleanup** in Settings.

== Changelog ==

= 2.0.2 =
* Bug Fix: Updated `$meta['filesize']` and thumbnail `$meta['sizes'][ $size ]['filesize']` after conversion so WordPress Media Library Attachment Details displays the real compressed WebP/AVIF file size instead of the old JPG/PNG size.

= 2.0.1 =
* UI/UX: Added dismissible Settings saved/error notification banner (`settings_errors()`) directly below the dashboard header with accessible focus outlines and hover polish.
* UI/UX: Removed version badge pill from the dashboard and bulk processing page headers for a cleaner layout.
* UX: Made Author and Visit plugin site links on `plugins.php` open in a new tab (`target="_blank" rel="noopener noreferrer"`).

= 2.0.0 =
* Feature: Added optional AVIF encoding support with automatic server detection and safe fallback to WebP.
* Feature: Added PHP memory guard before `wp_get_image_editor()` and APNG animation detection to prevent shared-host 500 OOM crashes.
* Feature: Added optional max-width resize cap (`aweio_max_width`, disabled by default at `0`, clamps `600` to `6000` px without upscaling).
* Feature: Added Media Library **AWE Optimization** column showing format badge, percent saved, and bytes saved per attachment.
* Feature: Added **Backup Disk Manager** card with live backup file/byte stats and 1-click **Clear All Backups** (`realpath()` verified).
* Feature: Added **Pause / Resume** and **Retry Failed** controls in the bulk optimizer UI, plus full-width dashboard redesign with server diagnostics pills.
* Feature: Added WP-CLI commands (`wp aweio stats`, `optimize`, `restore`, `clear-backups`).
* Performance: Lazy-loaded `AWEIO_Optimizer` strictly outside normal frontend requests (0 frontend class loads), skipped URL sync on brand-new uploads, and replaced broad `UPDATE ... LIKE` scans with targeted primary-key updates.
* Bug Fix: Fixed `aweio_total_space_saved` counter to decrement accurately on Restore and saved per-image `_aweio_original_size`, `_aweio_saved_bytes`, and `_aweio_target_format` meta.
* Security & WordPress.org Compliance: Fixed two un-prepared SQL queries in Dashboard with inline `$wpdb->prepare()`, removed raw inline `<script>` tag from bulk processing page (uses `data-ids`), removed deprecated `load_plugin_textdomain()`, added `/* translators: ... */` comments on all placeholder strings, implemented safe opt-in `uninstall.php`, and updated `Tested up to: 7.2`.

= 1.1.0 =
* Bug Fix: Fixed `auto_optimize_upload()` metadata corruption by passing in-memory `$metadata` to `process_attachment()`.
* Bug Fix: Added automatic `post_content` and Elementor `_elementor_data` URL reference syncing on WebP optimization and Restore.
* Bug Fix: Enabled `aweio_backup_original` safely by default, discarded larger WebP outputs, added server WebP support check, and excluded trashed attachments from stats.
* Security: Added per-attachment `current_user_can('edit_post', $id)` checks, `manage_options` dashboard gating, strict `aweio_batch_<12alnum>` validation, and `realpath()` restore containment.

= 1.0.1 =
* Added Auto-Heal cache clearing for Elementor, Divi, WP Rocket, LiteSpeed, W3 Total Cache, and Autoptimize, plus metadata-based restore.

= 1.0.0 =
* Initial release with WebP conversion engine and bulk processing UI.

== Upgrade Notice ==

= 2.0.0 =
Major upgrade with zero frontend class loads, optional AVIF & max-width resize, PHP memory guard, Media Library savings column, Backup Disk Manager, Pause/Resume bulk UI, WP-CLI, and full WordPress.org compliance.
