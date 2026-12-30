# AWE Image Optimizer

Blazing-fast, zero-dependency WordPress **WebP & AVIF Image Optimizer** using native server `GD` / `Imagick` editors with zero frontend overhead, PHP memory guard, optional max-width resize, targeted post & Elementor URL syncing, Media Library savings column, Backup Disk Manager, Pause/Resume bulk UI, and WP-CLI support.

[![Download Plugin ZIP](https://img.shields.io/badge/Download%20Plugin%20ZIP-v2.0.2%20(1--Click%20Install)-2563eb?style=for-the-badge&logo=wordpress&logoColor=white)](https://github.com/abuabdullahakash/awe-image-optimizer/releases/latest/download/awe-image-optimizer.zip)

[![CI](https://github.com/abuabdullahakash/awe-image-optimizer/actions/workflows/ci.yml/badge.svg)](https://github.com/abuabdullahakash/awe-image-optimizer/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/abuabdullahakash/awe-image-optimizer?label=release)](https://github.com/abuabdullahakash/awe-image-optimizer/releases/latest)
[![Downloads](https://img.shields.io/github/downloads/abuabdullahakash/awe-image-optimizer/total?label=downloads)](https://github.com/abuabdullahakash/awe-image-optimizer/releases)
![WordPress 5.8 - 7.2](https://img.shields.io/badge/WordPress-5.8%20--%207.2-21759b?logo=wordpress&logoColor=white)
![PHP 7.4 - 8.5](https://img.shields.io/badge/PHP-7.4%20--%208.5-777bb4?logo=php&logoColor=white)
![0 KB Frontend CSS/JS](https://img.shields.io/badge/Frontend-0%20KB%20CSS%2FJS-059669)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2%2B-orange.svg)](LICENSE)

---

## 1-Click Installation

1. Click the blue **Download Plugin ZIP** button above to download `awe-image-optimizer.zip`.
2. In your WordPress admin dashboard, go to **Plugins -> Add New -> Upload Plugin**.
3. Upload `awe-image-optimizer.zip`, click **Install Now**, and then **Activate**.
4. Open **AWE Optimizer** in the WordPress admin sidebar to check server diagnostics, pick WebP or AVIF, configure optional max-width resize, and optimize your library.

---

## What's New in `v2.0.0`

- **Zero Frontend Class Loads (`0 KB` Frontend):** Loads `AWEIO_Optimizer` strictly inside `wp-admin`, REST requests, WP-CLI, and cron. Normal visitor traffic executes zero plugin classes and zero DB queries.
- **Optional AVIF Format Support:** Auto-detects server `GD`/`Imagick` AVIF encoding and lets you switch cleanly between **WebP** and **AVIF** with safe automatic fallback to WebP.
- **PHP Memory Guard & APNG Protection:** Estimates decode/encode RAM usage before calling `wp_get_image_editor()` to prevent 500 OOM crashes on shared hosting, and skips animated PNG (`APNG`) files safely.
- **Optional Max-Width Resize Cap:** Downscale oversized uploads (e.g. `2560px`) before encoding while preserving aspect ratio and never upscaling (`0` disables resize).
- **Targeted URL Sync (Zero Upload Scans):** Skips URL reference scanning on brand-new uploads and uses targeted `SELECT` + primary-key `UPDATE` queries strictly on `wp_posts.post_content` and `_elementor_data` JSON during existing media optimization/restore.
- **Media Library Savings Column:** Displays `WEBP`/`AVIF` badges, exact percent saved, and saved bytes directly inside the Media Library list view.
- **Modern Full-Width Dashboard + Pause/Resume + Backup Manager:** Live server diagnostic pills, **Pause / Resume / Retry Failed** bulk controls, disk usage counter, 1-click **Clear All Backups**, accurate restore counter decrement, and safe opt-in uninstall cleanup.
- **WP-CLI Commands:** Run massive Media Library optimizations from SSH with zero browser timeouts.

---

## WP-CLI Usage

```bash
# View counts, engine support, space saved, and backup disk usage
wp aweio stats

# Optimize up to 500 unoptimized JPG/PNG attachments
wp aweio optimize --limit=500

# Optimize or restore a single attachment by ID
wp aweio optimize --id=123
wp aweio restore --id=123

# Restore all attachments that have verified backups
wp aweio restore --all

# Delete verified original backup files from disk
wp aweio clear-backups --yes
```

---

## Architecture

```text
awe-image-optimizer/
├── awe-image-optimizer.php              # Lazy request-scoped bootstrap & activation defaults
├── uninstall.php                        # Safe opt-in cleanup preserving restore pointers by default
├── readme.txt                           # WordPress.org plugin directory readme
├── CHANGELOG.md                         # Release notes
├── LICENSE                              # GNU GPLv2+ license
├── includes/
│   ├── class-aweio-optimizer.php        # Core WebP/AVIF engine, memory guard, resize, URL sync, restore & backup manager
│   ├── class-aweio-bulk-process.php     # Media Library savings column, bulk/inline actions & cache auto-heal
│   ├── class-aweio-dashboard.php        # Full-width dashboard, diagnostics, settings & prepared queries
│   └── class-aweio-cli.php              # WP-CLI commands (stats, optimize, restore, clear-backups)
└── assets/
    ├── css/aweio-admin.css              # Modern full-width 8pt admin & badge styles
    └── js/aweio-admin.js                # Pause/Resume/Retry queue & Backup Manager AJAX controller
```

---

## Verification & Compatibility

- **PHP Syntax Lint:** Verified across **PHP 7.4 - 8.5**.
- **Security Audit:** Verified clean with `WP Security Guard` (zero Critical/High/Medium/Low findings, inline `$wpdb->prepare()`, `realpath()` containment, zero raw inline `<script>` tags).
- **WordPress Target:** Built for **WordPress 5.8 through 7.2**.

---

## Author & License

- **Author:** Abu Abdullah Akash ([GitHub](https://github.com/abuabdullahakash) · [LinkedIn](https://www.linkedin.com/in/akash-wpexpert))
- **License:** [GPLv2 or later](LICENSE)
