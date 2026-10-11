=== EG Forgejo Updater ===
Contributors: emanuelegori
Tags: forgejo, gitea, updater, self-hosted, updates
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.13.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatic updates and installation of WordPress plugins hosted on Forgejo, directly from the dashboard.

== Description ==

EG Forgejo Updater lets you install and automatically update WordPress plugins hosted on a self-hosted Forgejo instance, without downloading ZIPs, without FTP, without manual upload.

A lightweight replacement for Git Updater: no ad banners, no Redis Object Cache compatibility issues, token saved in wp-config.php once and for all.

= Install plugins from Forgejo =

The main feature of the plugin: install any public plugin hosted on Forgejo in three steps.

1. Copy the repository URL (e.g. https://git.emanuelegori.uno/emanuelegori/repotest)
2. Paste it into the "Install plugin from Forgejo" section and click "Verify and continue"
3. The plugin runs an automatic checklist and shows a preview with name, version and author
4. Click "Install plugin" to finish

No ZIP to download. No FTP. No manual upload.

= Automatic updates =

Plugins with a Forgejo Plugin URI header in the main PHP file are detected automatically and updated like plugins from the official WordPress repository.

= Other features =

- Automatic plugin detection via header (auto-discovery)
- Public and private repos supported (with access token)
- Compatibility checklist with 7 checks before installation
- Admin page showing installed and remote version for each plugin
- Smart cache with WordPress transients (12-hour TTL)
- Forgejo icon in the plugin list with a direct link to the repository
- "View details" popup with changelog and readme from the repo
- Compatible with Redis Object Cache

= Requirements =

- WordPress 6.0 or later
- PHP 8.0 or later
- Forgejo or Gitea instance reachable over HTTPS

== Installation ==

1. Upload the `eg-forgejo-updater/` folder to `wp-content/plugins/`
2. Activate the plugin from Plugins > Installed Plugins
3. For private repos, add the following to `wp-config.php`:

`define( 'FORGEJO_ACCESS_TOKEN', 'your_token' );`

4. Go to Plugins > Forgejo Updater to install plugins from Forgejo or check the update status

= How do I create the FORGEJO_ACCESS_TOKEN? =

On the Forgejo instance: Settings > Applications > Manage Access Tokens. Create a token with Repository: Read permission, everything else on No access. An administrator account is not required.

= Optional configuration =

`FORGEJO_BASE_URL` is deprecated. The `Forgejo Plugin URI` header should always contain the full repository URL — the base URL is derived automatically. Defining this constant ties the plugin to a specific URL and hurts portability if the Forgejo instance changes.

== Frequently Asked Questions ==

= How do I install a plugin from Forgejo? =

Go to Plugins > Forgejo Updater, paste the repository URL into the "Install plugin from Forgejo" section and click "Verify and continue". The plugin checks compatibility and shows a preview before proceeding.

= Does the plugin to be installed have to meet any requirements? =

Yes. The main PHP file must be named like the repository (e.g. repotest/repotest.php) and must contain the Plugin Name, Version and Forgejo Plugin URI headers. The latter is required to receive automatic updates.

= Why are credentials in wp-config.php and not in the database? =

Saving credentials in the WordPress database exposes them to malicious plugins or database dumps. wp-config.php lies outside the webroot in standard configurations and is never served by the web server.

= Is it compatible with Redis Object Cache? =

Yes. Transients are handled through native WordPress functions, which work transparently with Redis.

= How often are updates checked? =

Every 12 hours automatically, or immediately by clicking "Check for updates now" on the plugin page.

= Do I need to create releases or tags on Forgejo for every version? =

Recommended. When the repository has releases, sites install the latest one: the version comes from its tag and the package is the first ZIP attached to it, or the tag archive if none is attached. Without releases, the version is read from the Version: header of the main PHP file on the primary branch and the package is the branch archive.

== Changelog ==

= 2.13.0 - 2026-10-11 =
* Updates now come from the latest release on Forgejo: version from the release tag, package from the first ZIP attached to it (or the tag archive), details from the `readme.txt` of that tag. Commits pushed to the branch after a release no longer reach the sites until the next release.
* Repositories without releases keep updating from the primary branch; the Status column marks them with "No release: updates from branch".
* "Install plugin from Forgejo" installs the latest release too, and shows in the checklist whether the package is a release or the branch. The plugin folder is named after the repository even when the ZIP contains a different folder name.

= 2.12.0 - 2026-09-26 =
* Plugins listed in the WordPress.org directory are now handed back to WordPress: the "View details" popup and the updates come from WordPress.org, with screenshots, banners and the official "Tested up to" value. Detection is automatic and uses the update check WordPress already runs, so plugins outside the directory cost no extra request.
* Protection against slug collisions: WordPress.org matches plugins by slug only, so the updater steps aside only when the Contributors in the installed `readme.txt` match the plugin's contributors on WordPress.org. On a mismatch, or if WordPress.org cannot be reached, the plugin stays on Forgejo as before.
* New per-plugin switch in the admin table, "Use Forgejo" / "Automatic", to keep updating a directory plugin from Forgejo (e.g. to test a version not yet released on WordPress.org).
* Fix: when the Forgejo version matched the installed one, the updater also removed any update offered by WordPress.org for the same plugin. A plugin managed from Forgejo now never receives a WordPress.org offer, even when Forgejo cannot be reached.
* Admin table: the Source column now shows where updates come from, `Forgejo` or `WordPress.org` (how the plugin was registered moves to the tooltip); for directory plugins the Repository column links to the WordPress.org page; the channel button always sits on its own line.
* The Status column is never empty: "Up to date", the Update button, the WordPress.org version when a directory plugin is forced to Forgejo, or a warning (taken slug, failed check, HTTP errors).

= 2.11.0 - 2026-09-16 =
* Full internationalization: every user-facing string in the admin page, the install wizard and the admin notices now goes through the WordPress translation functions, with English as the source language.
* Added `Text Domain` and `Domain Path` headers plus a `/languages` folder with the `.pot` template and the Italian translation (`it_IT`). WordPress loads them just in time, so no `load_plugin_textdomain()` call is needed.
* Interpolated strings such as "Unexpected error (HTTP {$code})" rewritten as `sprintf()` calls with placeholders: as literals they could never have been translated.
* The two pre-existing `__()` calls had Italian msgids (`Impostazioni`, `Documentazione`): they are now `Settings` and `Documentation`. Any external translation keyed on the old msgids must be remapped.
* Debug messages sent to the error log are now in English and deliberately left out of gettext: they are diagnostics, not interface text.
* The Italian translation reproduces the previous wording exactly, so the admin page in Italian looks identical to 2.10.0.

= 2.10.0 - 2026-06-07 =
* Aggiunto retry automatico (fino a 3 tentativi, backoff 250/500 ms) sui HTTP 5xx ricevuti da Forgejo. Risolve i 503 transitori dovuti al pool di connessioni reverse proxy saturato dal burst di richieste durante il check version. I 4xx (404, 401, 403) NON vengono ri-tentati: sono errori di configurazione, non transient.
* Colonna Stato ora distingue il tipo di errore tramite l'HTTP code memorizzato nel transient: "HTTP 404 — file/branch errato" (rosso), "HTTP 401/403 — token rifiutato" (rosso), "HTTP 5xx — server occupato" (giallo, retry), "Errore di rete" (giallo). Prima mostrava un generico "Repo non raggiungibile" per qualsiasi fallimento.
* Nuovo metodo pubblico `EG_Forgejo_API::get_last_status_code()` per leggere l'HTTP code dell'ultima `api_get_raw()`.

= 2.9.6 - 2026-06-07 =
* Changed: column "Azioni" renamed to "Stato" in the admin plugin list
* Added: warning icon in the "Stato" column when the Forgejo repo is unreachable (repo not found or API error)

= 2.9.5 - 2026-06-02 =
* Added: `.distignore` support — files listed in `.distignore` in the plugin root are removed from the package before WordPress completes the install or update. Supports glob patterns and comments. Solves the README.it-IT.md / Plugin Check conflict.
* Fixed: `error_log()` calls now wrapped in `WP_DEBUG` check via private `log_debug()` helper
* Fixed: `phpcs:ignore` on nonce-verified display-only GET params (PRG notice pattern)
* Fixed: `phpcs:ignore` on `$_POST['repo_url']` already sanitized with `esc_url_raw()` and protected by `check_admin_referer()`
* Fixed: `sanitize_text_field()` added to `$_GET['eg_fu_installed']` before output
* Fixed: `phpcs:ignore` on hardcoded HTML `$ok`/`$warn` status indicators
* Fixed: added `rel="noopener noreferrer"` to the Documentation action link

= 2.7.0 - 2026-05-25 =
* Changed: readme.txt and README.md updated with documentation for the new install feature

= 2.6.9 - 2026-05-25 =
* Fixed: HTTP 401 on /api/v1/version is now recognized as a valid Forgejo instance with a wrong token

= 2.6.6 - 2026-05-25 =
* Added: Forgejo/Gitea instance verification via /api/v1/version in the checklist

= 2.6.5 - 2026-05-25 =
* Added: separate "Repository reachable" step with clear messages for non-technical users

= 2.6.3 - 2026-05-24 =
* Fixed: checklist invisible due to a case conflict in the transient key

= 2.6.1 - 2026-05-24 =
* Added: step-by-step verification checklist in the install form

= 2.6.0 - 2026-05-24 =
* Changed: new install-plugin-from-Forgejo-URL feature with preview and confirmation
* Added: two-step flow with compatibility checklist
* Added: installation via native WordPress Plugin_Upgrader

= 2.5.0 =
* Details popup shows all sections of the readme.txt

= 2.4.0 =
* readme.txt Markdown format support

= 2.3.0 =
* "View details" popup with description, changelog and FAQ from readme.txt

= 2.2.0 =
* Removed the /releases/latest call: one single API call per plugin

= 2.1.0 =
* Remote version read from the source file on the branch — no releases or tags needed

= 2.0.0 =
* Auto-discovery: detects plugins with the Forgejo Plugin URI or Gitea Plugin URI header

= 1.0.0 =
* First version

== Upgrade Notice ==

= 2.13.0 =
Updates now install the latest Forgejo release instead of the current branch. Repositories without releases keep updating from the branch.

= 2.12.0 =
Plugins listed on WordPress.org now get their details and updates from WordPress.org again. A per-plugin switch keeps one on Forgejo if needed.

= 2.11.0 =
The admin interface now follows your WordPress language: source strings are English and an Italian translation ships with the plugin. If you keep external translations, note that the `Impostazioni` and `Documentazione` msgids are now `Settings` and `Documentation`.

= 2.9.5 =
Improved popup: screenshots now limited to 560px, numbered list support in readme.txt parser.

= 2.9.3 =
Improved popup: images in readme.txt (![alt](url)) now rendered as actual images.

= 2.9.2 =
Improved popup: bold text (**text**) now rendered correctly in all tabs including External services.

= 2.9.0 =
New feature: .distignore support. Files listed in .distignore are excluded from the plugin package before WordPress installs it.

= 2.7.0 =
Documentation updated. No code changes.

= 2.6.0 =
New feature: install plugins from Forgejo directly inside WordPress by pasting the repository URL.

= 2.1.0 =
You no longer need releases or tags on Forgejo: just update the Version header and push.

== External services ==

This plugin connects to a Forgejo or Gitea instance that the user explicitly configures and trusts. No external service is contacted by default and no connection is made until the user installs the plugin, defines `FORGEJO_ACCESS_TOKEN` in `wp-config.php` (for private repos) or installs a plugin whose `Forgejo Plugin URI` / `Gitea Plugin URI` header points to a specific repository.

= Service contacted =

The Forgejo or Gitea instance whose URL appears in the `Forgejo Plugin URI` / `Gitea Plugin URI` header of each managed plugin (e.g. `https://git.example.com`). The user chooses the instance by adding plugins with that header or by pasting a repository URL into the "Install plugin from Forgejo" form.

This is not a service hosted by the plugin author. Forgejo (https://forgejo.org/) and Gitea (https://about.gitea.com/) are open-source git hosting platforms. Their terms of service and privacy policy depend on the specific instance the user chooses and are available on that instance.

= When the service is contacted =

- Every 12 hours, when WordPress runs the native update check cycle, for each managed plugin: `GET /api/v1/repos/{owner}/{repo}/releases/latest` and the `readme.txt` of that release. For a repository without releases: the main PHP file and the `readme.txt` of the primary branch.
- When the user clicks "Check for updates now" on the plugin's admin page.
- When the user clicks "Verify and continue" after pasting a repository URL into the "Install plugin from Forgejo" form: `/api/v1/version`, `/api/v1/repos/{owner}/{repo}`, the main PHP file and `/api/v1/repos/{owner}/{repo}/releases/latest`.
- When an update or installation is applied: download of the ZIP attached to the release, or of the archive `{instance}/{owner}/{repo}/archive/{tag or branch}.zip`.

= WordPress.org plugin directory =

For a managed plugin that WordPress's own update check reports as listed in the WordPress.org directory, the plugin sends one `GET https://api.wordpress.org/plugins/info/1.2/` request (`action=plugin_information` with the plugin slug) to compare its contributors with the `Contributors` line of the installed `readme.txt`. The result is cached for one week (five minutes after an error); the button "Check for updates now" clears it. No request is made for plugins that are not in the directory. Only the plugin slug is sent. Service: https://wordpress.org/plugins/ — terms: https://wordpress.org/about/privacy/

= Data sent =

- HTTP requests with no request body (only GET).
- The `FORGEJO_ACCESS_TOKEN` constant, when defined, is sent in the `Authorization: token …` header **exclusively** to URLs matching the configured Forgejo/Gitea instance. It is never sent to third-party domains.
- Standard HTTP request metadata (User-Agent, IP, etc.) that any outbound HTTP call would include.

= Data received and stored =

- Plugin version metadata from the latest release (tag, attached files) or from the remote PHP file headers (name, version, description, author, requires WP/PHP).
- ZIP archive of the plugin to be installed or updated.
- The data is cached locally in WordPress transients (12-hour TTL) and never shared with third parties.

== Privacy Policy ==

EG Forgejo Updater only contacts the configured Forgejo instance to retrieve versions and download updates. The access token is sent exclusively to known Forgejo URLs. No data is sent to third-party services.
