# AWE Image Optimizer

Blazing-fast, zero-dependency WordPress **WebP Image Optimizer** using native server `GD` / `Imagick` editors with automatic upload conversion, post & Elementor URL syncing, smart size guards, safe original backup/restore, and one-click cache auto-healing.

[![Download Plugin ZIP](https://img.shields.io/badge/Download%20Plugin%20ZIP-v1.1.0%20(1--Click%20Install)-2563eb?style=for-the-badge&logo=wordpress&logoColor=white)](https://github.com/abuabdullahakash/awe-image-optimizer/releases/latest/download/awe-image-optimizer.zip)

[![CI](https://github.com/abuabdullahakash/awe-image-optimizer/actions/workflows/ci.yml/badge.svg)](https://github.com/abuabdullahakash/awe-image-optimizer/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/abuabdullahakash/awe-image-optimizer?label=release)](https://github.com/abuabdullahakash/awe-image-optimizer/releases/latest)
[![Downloads](https://img.shields.io/github/downloads/abuabdullahakash/awe-image-optimizer/total?label=downloads)](https://github.com/abuabdullahakash/awe-image-optimizer/releases)
![WordPress 5.8 - 7.1](https://img.shields.io/badge/WordPress-5.8%20--%207.1-21759b?logo=wordpress&logoColor=white)
![PHP 7.4 - 8.5](https://img.shields.io/badge/PHP-7.4%20--%208.5-777bb4?logo=php&logoColor=white)
![Zero SaaS / Native WebP](https://img.shields.io/badge/WebP-Zero%20SaaS%20%2F%20Local-059669)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2%2B-orange.svg)](LICENSE)

---

## 1-Click Installation

1. Click the blue **Download Plugin ZIP** button above to download `awe-image-optimizer.zip`.
2. In your WordPress admin dashboard, go to **Plugins → Add New → Upload Plugin**.
3. Upload `awe-image-optimizer.zip`, click **Install Now**, and then **Activate**.
4. Open **AWE Optimizer** in the WordPress admin sidebar to review stats, adjust compression quality, and optimize your library.

---

## Engineering & Security Highlights (`v1.1.0`)

- **Metadata-Safe Auto-Optimization:** Hooks `wp_generate_attachment_metadata` using in-memory `$metadata` directly rather than premature DB lookups, converting the main file and every registered thumbnail cleanly.
- **Zero-404 Post & Elementor URL Sync:** Automatically rewrites relative upload paths inside `wp_posts.post_content` and `_elementor_data` JSON (handling both unescaped `/` and JSON-escaped `\/` slashes) during WebP conversion and reverses them during Restore.
- **Compression Size Guard & Capability Detection:** Checks `wp_image_editor_supports(['mime_type' => 'image/webp'])` upfront and discards any WebP conversion that is not smaller than the source JPG/PNG.
- **Authorization & Input Hardening:** Enforces `manage_options` on settings/dashboard/bulk queries, per-attachment `current_user_can('edit_post', $id)` on single & restore actions, strict `aweio_batch_<12alnum>` transient validation, and `realpath()` upload-directory containment during restores.
- **Zero SaaS Limits & Clean Uninstall:** 100% local server execution via WordPress core image editors with safe original backups enabled by default (`_aweio_original_file`) and clean `uninstall.php` cleanup.

---

## Features

- **Auto-Optimize on Upload:** Converts new `JPG` and `PNG` uploads (and generated thumbnails) to WebP automatically.
- **Bulk Library & Inline Media Actions:** Run **Optimize All Remaining Images** from the **AWE Optimizer** dashboard, select items via Media Library bulk actions (**Optimize to WebP (AWE)**), or convert/restore single attachments inline.
- **Reversible Backups:** Stores original relative file paths cleanly so **Restore Original** regenerates metadata and deletes temporary WebP files without leaving broken links.
- **Auto-Heal Caches:** Automatically clears caches for **Elementor**, **Divi**, **WP Rocket**, **LiteSpeed Cache**, **W3 Total Cache**, and **Autoptimize** after bulk runs.

---

## Complete User Manual

1. Go to **AWE Optimizer** in the WordPress admin sidebar.
2. Verify that no **WebP Not Supported** warning appears (if shown, enable `WebP` in your hosting PHP `GD` or `Imagick` extension).
3. Configure settings under **Settings**:
   - **WebP Quality (`1–100`):** Recommended `85` for visually lossless balance.
   - **Auto-Optimize on Upload:** Enable to convert new uploads automatically.
   - **Backup Original Images:** Keep enabled (default) to retain original JPG/PNG files and enable 1-click **Restore Original**.
4. Click **Optimize All Remaining Images** to process existing library images sequentially via AJAX without timing out shared hosting workers.

---

## Architecture

```text
awe-image-optimizer/
├── awe-image-optimizer.php              # Plugin bootstrap & upload filter registration
├── uninstall.php                        # Cleans options, transients & _aweio_original_file meta
├── readme.txt                           # WordPress.org plugin directory readme
├── CHANGELOG.md                         # Release notes
├── LICENSE                              # GNU GPLv2+ license
├── includes/
│   ├── class-aweio-optimizer.php        # Core WebP converter, size guard, WebP check & URL sync
│   ├── class-aweio-bulk-process.php     # Bulk/inline actions, restore & multi-plugin cache auto-heal
│   └── class-aweio-dashboard.php        # Analytics dashboard, settings registration & stats cache
└── assets/
    ├── css/aweio-admin.css              # Dashboard & bulk progress UI styles
    └── js/aweio-admin.js                # Sequential AJAX optimizer & restore controller
```

---

## Verification & Compatibility

- **PHP CI Matrix:** Verified syntax checks (`php -l`) across **PHP 7.4, 8.1, 8.2, 8.3, 8.4, and 8.5** via [GitHub Actions](.github/workflows/ci.yml).
- **JavaScript Check:** Verified `assets/js/aweio-admin.js` syntax via Node.js `node --check`.
- **WordPress Target:** Built and updated for **WordPress 5.8 through 7.1**.

---

## Author & License

- **Author:** Abu Abdullah Akash ([GitHub](https://github.com/abuabdullahakash) · [LinkedIn](https://www.linkedin.com/in/akash-wpexpert))
- **License:** [GPLv2 or later](LICENSE)
