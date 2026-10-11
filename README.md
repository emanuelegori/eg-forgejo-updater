# EG Forgejo Updater

> 🇬🇧 English · [🇮🇹 Italiano](README.it-IT.md)

Minimal WordPress plugin that automatically updates plugins hosted on a self-hosted Forgejo instance.

A lightweight replacement for Git Updater: no ad banners, no Redis compatibility issues, token saved in `wp-config.php` once and for all.

---

## Project structure

```
eg-forgejo-updater/
├── eg-forgejo-updater.php            # Bootstrap, plugin header, class includes
├── uninstall.php                     # Data cleanup on uninstall
├── index.php                         # Directory listing protection
├── readme.txt                        # Standard WordPress readme
├── CHANGELOG.md                      # Changelog
├── LICENSE                           # GPL-2.0-or-later
└── includes/
    ├── class-eg-forgejo-api.php      # Forgejo REST API client
    ├── class-eg-forgejo-updater.php  # WordPress hooks for update detection and install
    ├── class-eg-forgejo-admin.php    # Admin page (Plugins submenu)
    └── index.php                     # Directory listing protection
```

---

## Requirements

- WordPress 6.0 or later
- PHP 8.0 or later (uses typed properties and named arguments)
- Forgejo instance reachable over HTTPS from the WordPress host
- For each managed plugin: a **release** in the corresponding Forgejo repo is recommended (without releases, updates come from the primary branch)

---

## Installation

1. Upload the `eg-forgejo-updater/` folder to `wp-content/plugins/`
2. Add `FORGEJO_ACCESS_TOKEN` to `wp-config.php` (required for private repos)
3. Activate the plugin from Dashboard > Plugins
4. Plugins with a `Forgejo Plugin URI` or `Gitea Plugin URI` header are detected automatically
5. To install additional plugins from Forgejo, use the built-in feature described below

---

## Configuration in wp-config.php

Add these lines **before** the line `/* That's all, stop editing! */`:

```php
// Personal access token (required for private repos)
define( 'FORGEJO_ACCESS_TOKEN', 'your_token_here' );

// Base URL of the Forgejo instance (optional since v2.0 — derived from the plugin header)
define( 'FORGEJO_BASE_URL', 'https://git.example.com' );
```

### How to create FORGEJO_ACCESS_TOKEN

1. Log in to your Forgejo instance with your account
2. Go to **Settings → Applications → Manage Access Tokens**
3. Create a new token with the following permissions:
   - **Repository → Read** (to read raw files and download ZIPs)
   - Everything else: No access
4. Copy the generated token and paste it into `wp-config.php`

An administrator account is not required: the account that owns the repositories you need to manage is enough.

### Notes on the FORGEJO_ACCESS_TOKEN constant

Required for private repos. The token is used in two places:

1. In the `Authorization: token xxx` header of Forgejo REST API calls
2. In the `Authorization: token xxx` header of the ZIP download request during the update

The token is added **only** to requests directed to known Forgejo URLs (from the `FORGEJO_BASE_URL` constant and/or from plugin headers). It is never sent to third-party domains.

### Notes on the FORGEJO_BASE_URL constant

**Deprecated.** The `Forgejo Plugin URI` header should always contain the full repository URL (e.g. `https://git.example.com/owner/repo`) — the base URL is automatically derived from there. Defining `FORGEJO_BASE_URL` in `wp-config.php` is not needed and ties the plugin to a specific URL, hurting portability if the Forgejo instance changes.

## Plugin auto-discovery

Since v2.0 the plugin automatically detects the plugins to manage by reading the header of the main PHP file. Two headers are supported, compatible with Git Updater:

```php
/**
 * Plugin Name: My Plugin
 * Forgejo Plugin URI: https://git.example.com/owner/my-plugin
 */
```

or:

```php
/**
 * Plugin Name: My Plugin
 * Gitea Plugin URI: https://git.example.com/owner/my-plugin
 */
```

If `FORGEJO_BASE_URL` is defined, the short form can also be used:

```php
 * Forgejo Plugin URI: owner/my-plugin
```

Plugins detected automatically cannot be removed from the list (just remove the header to exclude them); the tooltip on the Source column says whether a plugin was detected from its header or installed through the form.

### Plugins also listed on WordPress.org

When a managed plugin is published in the WordPress.org directory, the updater steps aside: the "View details" popup and the updates come from WordPress.org. In the admin table the Source column shows `WordPress.org` and the Repository column links to the plugin's WordPress.org page.

- **Detection** reads the `update_plugins` transient filled by WordPress's own update check: an entry with `id = w.org/plugins/<slug>` means the plugin is in the directory. No extra request for plugins that are not.
- **Slug collisions**: WordPress.org matches plugins by folder slug only. The updater steps aside only if the `Contributors:` line of the installed `readme.txt` shares at least one name with the plugin's contributors on WordPress.org (`plugins/info/1.2`, cached for one week). Otherwise the plugin stays on Forgejo and the Status column shows "Slug taken on WordPress.org".
- **Manual switch**: the "Use Forgejo" button forces a directory plugin back to Forgejo (stored in `eg_forgejo_updater_channels`); "Automatic" undoes it.

### Why in wp-config.php and not in the database

Saving credentials in the WordPress database (even encrypted) potentially exposes them to malicious plugins or database dumps. `wp-config.php` lies outside the webroot in standard setups and is never served by NGINX/Apache. This approach is compatible with Redis Object Cache because it does not rely on transients for credentials.

---

## How update detection works

### Full flow

```
WordPress scheduler (every 12h) or manual action
  └── Filter site_transient_update_plugins
        └── For each plugin with a Forgejo/Gitea Plugin URI header:
              └── get_transient(eg_fu_release_{md5(plugin_file)})
                    ├── Cache hit  → use cached data
                    └── Cache miss → call Forgejo API (2 calls)
                          └── GET /api/v1/repos/{owner}/{repo}/releases/latest
                                ├── Release found → version from tag_name, package = first attached .zip
                                │     └── GET …/raw/readme.txt?ref={tag}
                                ├── HTTP 404 (no releases) → fallback to the primary branch
                                │     ├── GET …/raw/{file}.php?ref={branch} → parse "Version:"
                                │     └── GET …/raw/readme.txt?ref={branch}
                                └── Other error (401/403, 5xx, network) → no fallback, shown in Status
                                      ├── Remote version > installed → inject into $transient->response
                                      └── Equal or lower version       → remove from $transient->response
```

### Check frequency

The version-data cache is saved as a WordPress transient with a TTL of **12 hours** (`CACHE_TTL = 43200`). This means:

- The automatic check happens every 12 hours, in sync with the native WordPress cycle
- Going to Dashboard > Updates and clicking "Check again" forces an immediate check
- The "Check for updates now" button on the plugin page explicitly flushes all transients

### Version comparison

WordPress internally uses `version_compare()` (PHP native). The remote version is the tag of the latest release without the leading `v` (`v2.13.0` → `2.13.0`). Only for repositories without releases is it read from the `Version:` header of the main PHP file on the primary branch.

---

## ZIP file handling during the update

### Archive download

The plugin downloads the first ZIP attached to the latest release:

```
https://git.example.com/owner/repo/releases/download/v2.13.0/repo.zip
```

If the release has no ZIP attached, it uses the tag archive (`archive/v2.13.0.zip`). For a repository without releases, the archive of the primary branch (`archive/main.zip`).

Every site receives the same files for a given version: commits pushed to the branch after a release are not distributed until the next release.

### The folder-name problem

The folder inside the ZIP does not always match the plugin slug (e.g. `eg-fediverso-box/`): Forgejo archives use the repository name, and a ZIP attached to an older release may carry the name the repository had back then. WordPress expects the extracted folder to have the same name as the slug.

The plugin handles this via the `upgrader_source_selection` filter, which renames the extracted folder to the correct slug before WordPress finishes the installation.

---

## Installing a plugin from Forgejo

EG Forgejo Updater lets you install any public plugin hosted on Forgejo directly from WordPress, without downloading ZIPs, without FTP, without manual upload.

### How to do it

1. Go to **Plugins → Forgejo Updater**
2. In the **"Install plugin from Forgejo"** section, paste the repository URL
3. Click **"Verify and continue"**
4. The plugin runs an automatic checklist:
   - Valid URL format
   - Recognized Forgejo/Gitea instance
   - Reachable repository
   - Main PHP file found
   - `Plugin Name` and `Version` headers present
   - `Forgejo Plugin URI` header present (required for automatic updates)
5. If all checks pass, a preview with name, version and author is shown
6. Click **"Install plugin"** to proceed
7. Activate the plugin from the plugin list

Once installed, the plugin is automatically detected by the auto-discovery feature and will receive updates like the others.

### Adding via header (auto-discovery)

For plugins already installed with the header in the main PHP file:

```php
 * Forgejo Plugin URI: https://git.emanuelegori.uno/emanuelegori/repotest
 * Primary Branch: main
```

The plugin is detected automatically when the page is loaded, with no additional configuration.

---

## Forgejo icon in the plugin list

In Plugins > Installed Plugins, every plugin managed by this updater shows an extra link in the meta info row (below the name and description), with the Forgejo logo and a direct link to the repository.

The SVG logo is embedded inline in PHP (`get_forgejo_svg()`), with no separate asset files and no additional HTTP requests.

---

## WordPress hooks used

| Hook | Class | Purpose |
|---|---|---|
| `plugins_loaded` | bootstrap | Class initialization |
| `site_transient_update_plugins` | Updater | Inject update data into the native WP cycle |
| `plugins_api` | Updater | "Version details" popup in the dashboard (left to WordPress for directory plugins) |
| `plugin_row_meta` | Updater | Forgejo icon and repo link in the plugin list |
| `http_request_args` | Updater | Add Authorization token for private repo downloads |
| `upgrader_source_selection` | Updater | Fix the ZIP folder name from zipball |
| `upgrader_process_complete` | Updater | Cache flush after a completed update |
| `admin_menu` | Admin | Register submenu under Plugins |
| `admin_post_eg_fu_preview` | Admin | Verify repo URL and compatibility checklist |
| `admin_post_eg_fu_install` | Admin | Install plugin from Forgejo zip |
| `admin_post_eg_fu_delete` | Admin | Remove plugin from the list |
| `admin_post_eg_fu_check` | Admin | Force an immediate update check |
| `admin_post_eg_fu_channel` | Admin | Per-plugin channel: automatic or forced to Forgejo |
| `admin_notices` | Admin | Feedback notices |

---

## Redis Object Cache compatibility

Transients are saved through native WordPress `set_transient()` / `get_transient()` / `delete_transient()` functions. With Redis Object Cache active they are automatically stored in Redis without extra configuration. No direct SQL queries or database bypass accesses are used, eliminating the incompatibility issue that affected Git Updater.

---

## Publishing a new version

For every new version of a managed plugin:

1. Update `Version:` in the header of the plugin's main PHP file
2. Commit and push to the primary branch
3. Publish a release on Forgejo with tag `v` + version (e.g. `v2.13.0`), with the plugin ZIP attached. A CI workflow can do this on every push that changes the version.

Within 12 hours (or immediately by clicking "Check for updates now") WordPress will show the available-update notice. Without releases the plugin keeps updating from the branch.

---

## Updating EG Forgejo Updater itself

This plugin manages itself thanks to the `Forgejo Plugin URI` header in its own main file. It updates exactly like the other plugins.

---

## License

GPL-2.0-or-later
