# Changelog

All notable changes to **AWE Image Optimizer** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] - 2026-12-08

### Security
- **IDOR & Capability Hardening:** Enforced per-attachment `current_user_can('edit_post', $attachment_id)` across row actions, `ajax_process_image()`, `ajax_restore_image()`, and bulk batch rendering; aligned Dashboard/Settings access and `ajax_get_unoptimized_ids()` with `manage_options`.
- **Transient & Path Validation:** Validated `?batch_id` strictly against `/^aweio_batch_[A-Za-z0-9]{12}$/` before `get_transient()` and enforced `realpath()` containment inside `wp_upload_dir()['basedir']` during restores.
- **Prepared Cleanup & Safe Runtime:** Updated `uninstall.php` to use `$wpdb->prepare()` and replaced `@set_time_limit(0)` suppression with `disable_functions` inspection.

### Fixed
- **Upload Metadata Corruption:** Updated `auto_optimize_upload()` to pass WordPress's in-memory `$metadata` directly to `process_attachment()`, preventing blank metadata / lost thumbnails on newly uploaded images.
- **Broken Image Links Prevention (`404` Sync):** Added `AWEIO_Optimizer::replace_url_references()` to synchronize relative `.jpg`/`.png` <-> `.webp` URLs across `post_content` and Elementor `_elementor_data` (both unescaped and JSON-escaped slashes) during optimization and restore, and set `aweio_backup_original` safely to `true` by default.
- **WebP Size Guard & Server Capability Check:** Added `server_supports_webp()` checks (`wp_image_editor_supports`) with a clear Dashboard notice and discarded WebP outputs that are not smaller than the source image.
- **Restore & Stats Fixes:** Fixed undefined `$base_dir` in metadata-based restores, restricted stats and bulk IDs to `post_status = 'inherit'`, fixed `add_submenu_page('null', ...)` deprecation, and returned structured `{status, message}` AJAX responses.

## [1.0.1] - 2026-07-04
- Added Auto-Heal cache purging (Elementor, Divi, WP Rocket, LiteSpeed, W3 Total Cache, Autoptimize) and `_aweio_original_file` restore metadata.

## [1.0.0] - 2026-07-04
- Initial release with local WebP conversion, bulk Media Library processing, and Dashboard stats.
