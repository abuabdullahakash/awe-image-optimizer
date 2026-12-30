# Changelog

All notable changes to **AWE Image Optimizer** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.2] - 2026-12-30

### Fixed
- Updated `$meta['filesize']` and each converted thumbnail's `$meta['sizes'][ $size ]['filesize']` inside `AWEIO_Optimizer::process_attachment()` so WordPress Media Library displays the true compressed WebP/AVIF file size instead of the stale pre-conversion JPG/PNG byte size.

## [2.0.1] - 2026-12-30

### Fixed & Improved
- Added dismissible Settings saved/error notification banner (`settings_errors()`) below the dashboard header with crisp emerald/red styling, full-width primary Save button hover lift, and `2px` focus outlines.
- Removed the version badge pill from the dashboard and bulk processing page headers.
- Updated `plugins.php` row meta filter so Author and Visit plugin site links open in a new tab (`target="_blank" rel="noopener noreferrer"`).

## [2.0.0] - 2026-12-30

### Added
- **Optional AVIF Support:** Added `server_supports_avif()`, `server_supports_format()`, and `get_target_format()` with safe fallback to WebP when the host lacks AVIF support.
- **PHP Memory Guard & APNG Check:** Added `has_sufficient_memory_for_image()` to prevent shared-hosting HTTP 500 OOM crashes and `is_animated_png()` to preserve animated PNGs.
- **Optional Max-Width Resize:** Added `aweio_max_width` setting (`0` disabled, clamps `600` to `6000` px) applied before encoding without upscaling.
- **Media Library Savings Column:** Added **AWE Optimization** column displaying `WEBP`/`AVIF` badges, percentage saved, and bytes saved per attachment.
- **Backup Disk Manager:** Added `get_backup_storage_stats()` and `clear_all_backups()` with `realpath()` uploads containment and 1-click **Clear All Backups** dashboard control.
- **Pause / Resume & Retry Failed UI:** Upgraded `assets/js/aweio-admin.js` with Pause/Resume state handling, Retry Failed queue, and full-width dashboard redesign with server diagnostics pills.
- **WP-CLI Module:** Added `includes/class-aweio-cli.php` providing `wp aweio stats`, `optimize`, `restore`, and `clear-backups`.

### Changed
- **Zero Frontend Class Loads:** Lazy-loaded `AWEIO_Optimizer` only in `wp-admin`, REST requests, WP-CLI, and cron; `0 KB` frontend CSS/JS and `0` frontend DB queries.
- **Targeted URL Sync:** Skipped URL reference scanning completely on brand-new uploads and replaced table-wide `UPDATE ... LIKE` queries with targeted `SELECT` lookups + primary-key `UPDATE` queries strictly on `post_content` and `_elementor_data`.
- **Accurate Restore Accounting:** Shared `AWEIO_Optimizer::restore_attachment()` across AJAX and WP-CLI, decrementing `aweio_total_space_saved` using per-image `_aweio_saved_bytes` meta.
- **Safe Opt-In Uninstall:** `uninstall.php` now preserves settings and restore metadata by default unless **Uninstall Data Cleanup** is enabled.

### Security & WordPress.org Compliance
- Fixed both un-prepared SQL queries in `class-aweio-dashboard.php` using inline `$wpdb->prepare()`.
- Removed raw inline `<script>` tag from `render_processing_page()` in favor of `data-ids` attribute on `#aweio-bulk-app`.
- Removed deprecated `load_plugin_textdomain()`, added `/* translators: ... */` comments on all placeholder gettext calls, and updated `Tested up to: 7.2`.

## [1.1.0] - 2026-12-08

### Security
- **IDOR & Capability Hardening:** Enforced per-attachment `current_user_can('edit_post', $attachment_id)` across row actions, `ajax_process_image()`, `ajax_restore_image()`, and bulk batch rendering; aligned Dashboard/Settings access and `ajax_get_unoptimized_ids()` with `manage_options`.
- **Transient & Path Validation:** Validated `?batch_id` strictly against `/^aweio_batch_[A-Za-z0-9]{12}$/` before `get_transient()` and enforced `realpath()` containment inside `wp_upload_dir()['basedir']` during restores.
- **Prepared Cleanup & Safe Runtime:** Updated `uninstall.php` to use `$wpdb->prepare()` and replaced `@set_time_limit(0)` suppression with `disable_functions` inspection.

### Fixed
- **Upload Metadata Corruption:** Updated `auto_optimize_upload()` to pass WordPress's in-memory `$metadata` directly to `process_attachment()`, preventing blank metadata / lost thumbnails on newly uploaded images.
- **Broken Image Links Prevention (`404` Sync):** Added `AWEIO_Optimizer::replace_url_references()` to synchronize relative `.jpg`/`.png` <-> `.webp` URLs across `post_content` and Elementor `_elementor_data` during optimization and restore, and set `aweio_backup_original` safely to `true` by default.
- **WebP Size Guard & Server Capability Check:** Added `server_supports_webp()` checks (`wp_image_editor_supports`) with a clear Dashboard notice and discarded WebP outputs that are not smaller than the source image.
- **Restore & Stats Fixes:** Fixed undefined `$base_dir` in metadata-based restores, restricted stats and bulk IDs to `post_status = 'inherit'`, fixed `add_submenu_page('null', ...)` deprecation, and returned structured `{status, message}` AJAX responses.

## [1.0.1] - 2026-07-04
- Added Auto-Heal cache purging (Elementor, Divi, WP Rocket, LiteSpeed, W3 Total Cache, Autoptimize) and `_aweio_original_file` restore metadata.

## [1.0.0] - 2026-07-04
- Initial release with local WebP conversion, bulk Media Library processing, and Dashboard stats.
