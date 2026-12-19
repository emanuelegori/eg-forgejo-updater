=== EG Forgejo Updater ===
Contributors: emanuelegori
Tags: forgejo, gitea, updater, self-hosted, updates
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 3.5.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Donate link: https://emanuelegori.uno/en/donate/

Automatic updates and installation of WordPress plugins hosted on Forgejo or Gitea, directly from the dashboard.

== Description ==

EG Forgejo Updater installs and updates WordPress plugins hosted on your own Forgejo or Gitea instances, the same way WordPress handles plugins from the official directory. No ZIP to download, no FTP, no manual upload.

= Automatic updates =

Plugins with a `Forgejo Plugin URI` or `Gitea Plugin URI` header in the main PHP file are detected automatically. Each one is updated from the latest release of its repository; a repository without releases is updated from its primary branch.

= Install plugins from Forgejo =

1. Go to Plugins > Forgejo Updater and paste the repository URL (e.g. `https://git.example.com/owner/my-plugin`)
2. Click "Check and continue": the plugin runs a checklist and shows name, version and author
3. Click "Install plugin"

= Other features =

- Several Forgejo or Gitea instances at the same time, each with its own access token
- Public and private repositories
- Admin page with installed version and installation date, remote version, repository and instance, update channel and status of each plugin
- Delete button for inactive plugins, through the standard WordPress confirmation
- "View details" popup with description and changelog from the repository's `readme.txt`
- Plugins also listed on WordPress.org can be handed back to WordPress.org for updates
- Site Health test that reports what prevents updates and how to fix it
- Cache with WordPress transients (12 hours), compatible with persistent object caches

== Installation ==

1. Download the ZIP from the latest release on Forgejo, upload it from Plugins > Add New > Upload Plugin and activate the plugin
2. For private repositories, add one access token per instance to `wp-config.php`:

`define( 'EG_FORGEJO_UPDATER_TOKENS', array( 'https://git.example.com' => 'your_token' ) );`

3. Go to Plugins > Forgejo Updater to install plugins or check the update status

== Frequently Asked Questions ==

= How do I create an access token? =

On the Forgejo instance: Settings > Applications > Manage Access Tokens. Give the token Repository: Read permission and leave everything else on No access. An administrator account is not required.

= Can I use more than one Forgejo instance? =

Yes. Add one entry per instance to `EG_FORGEJO_UPDATER_TOKENS`, keyed by its https address. Each token is sent only to its own instance. Public repositories work without a token.

= Why are tokens in wp-config.php and not in the database? =

Tokens in `wp-config.php` stay out of database dumps and backups and cannot be read or changed from the WordPress admin.

= Does the plugin to be installed have to meet any requirements? =

The main PHP file must be named like the repository (e.g. `my-plugin/my-plugin.php`) and contain the Plugin Name and Version headers, plus `Forgejo Plugin URI` or `Gitea Plugin URI` to receive automatic updates.

= Do I need to create releases on Forgejo for every version? =

Recommended. With releases, sites install the latest one: the version comes from its tag and the package is the first ZIP attached to it, or the tag archive if none is attached. Without releases, the version is read from the main PHP file on the primary branch and the package is the branch archive. The primary branch is the one in the `Primary Branch` header, or the default branch of the repository.

= The Status column says "Tag and version differ". What should I do? =

The tag of the latest release and the `Version` header in the plugin file are different, so WordPress would offer the same update again and again. Publish a new release with the same number in both.

= Can the Forgejo instance use another port or a private address? =

Yes, over https. Write the port in the plugin header (e.g. `https://git.example.com:8443/owner/my-plugin`). Plugins on an instance with a private address are updated, but cannot be installed with the form.

= An update fails while downloading the package. Why? =

Some Forgejo instances cannot generate repository archives (the archive link returns an error). There, publish each release with the plugin ZIP attached: the updater downloads the attached ZIP and never needs the archive.

= A plugin does not receive updates. Where do I look? =

Open Tools > Site Health. The test "Plugins updated from Forgejo" lists the problems found (address, access token, release, folders) and what to do. The Info tab shows the status of each plugin; its copy button leaves out repository addresses.

= How often are updates checked? =

Every 12 hours, or immediately with "Check for updates now" on the plugin page.

== Changelog ==

= 3.5.0 - 2026-12-19 =
* New: Tools > Site Health has a test for the plugins updated from Forgejo. It reports unreadable addresses, rejected access tokens, repositories not found, releases whose tag and version differ, folders WordPress cannot write to and leftovers of interrupted updates.
* New: Site Health > Info shows the version and the status of each plugin updated from Forgejo.

= 3.4.0 - 2026-12-19 =
* New: updates from instances on ports other than 80, 443 and 8080, or with a private address.
* New: repositories without releases use their default branch when the plugin has no `Primary Branch` header.
* New: plugin headers with an address ending in `.git` are accepted.
* Changed: an update is no longer offered when the release tag and the `Version` header differ. The Status column shows "Tag and version differ".
* Fixed: admin pages no longer wait for a long time when an instance does not respond.
* Fixed: the link to enable automatic updates is shown also for plugins that are up to date.
* Fixed: no more updates offered for deleted plugins.
* Fixed: compatibility data missing for 12 hours after a temporary error.
* Tested with WordPress 7.2.

= 3.3.2 - 2026-12-19 =
* Security: plugins whose header uses an `http://` address no longer receive updates. Change the address to `https://`; the Status column shows which plugins are affected.
* Fixed: `.distignore` can no longer delete files outside the plugin package, and a line such as `.*` no longer empties it.
* Fixed: `.distignore` is applied only to plugins installed or updated from Forgejo, not to other plugins and themes.
* Fixed: packages without a main folder are installed in the correct plugin folder.
* Fixed: fatal error during an update when another plugin had already stopped it.
* Fixed: the install form no longer reports success when the installation failed.

= 3.3.1 - 2026-10-11 =
* Changed: the button that hands a plugin back to WordPress.org is now labelled "Use WordPress.org".
* Changed: the Documentation links open the plugin page on emanuelegori.uno.

= 3.3.0 - 2026-10-11 =
* New: updates carry the "Requires at least", "Requires PHP" and "Tested up to" values of the release. WordPress warns about incompatible updates and skips them in automatic updates.
* New: plugins managed by the updater show an icon in the update lists.
* Fixed: plugins tested with a major version (for example 7.1) are no longer reported as untested on its minor releases (7.1.3).
* Fixed: after an update, only the updated plugins are checked again, not all of them.

= 3.2.0 - 2026-10-11 =
* New: delete button for inactive plugins in the admin table. It opens the standard WordPress confirmation page; deleting a plugin also removes its settings.
* New: the Repository column shows the instance each plugin comes from.
* New: the install checklist warns when the plugin header points to a different repository, which is where updates will come from.
* New: the install checklist stops when a plugin folder with the same name already exists.
* New: the install checklist stops when the plugin header uses the short `owner/repo` form, which receives no updates.
* Fixed: the install checklist reads the repository's default branch instead of always using `main`.
* Changed: the install checklist names the header actually found (`Forgejo Plugin URI` or `Gitea Plugin URI`).

= 3.1.0 - 2026-10-11 =
* New: the Installed column shows when the installed version was installed or last updated on this site, with the time in the tooltip.

= 3.0.0 - 2026-10-11 =
* New: access tokens are configured per instance with `EG_FORGEJO_UPDATER_TOKENS` in `wp-config.php`, so several Forgejo or Gitea instances can be used at the same time.
* Changed: each token is sent only to its own instance and only with this plugin's requests. Requests made by other plugins no longer receive it.
* Removed: `FORGEJO_ACCESS_TOKEN`, `FORGEJO_BASE_URL` and the short `owner/repo` form of the plugin header are no longer read.
* Changed: the admin page lists the configured instances and the instances without a token.
* New: plugin information and links in the admin page footer.
* Changed: all internal names now use the full `eg_forgejo_updater_` prefix.

Earlier versions: see `changelog.txt`.

== Upgrade Notice ==

= 3.0.0 =
Before updating, move your token from FORGEJO_ACCESS_TOKEN to EG_FORGEJO_UPDATER_TOKENS in wp-config.php (see Installation). Private repositories stop updating until the new constant is defined.

== External services ==

This plugin connects to a Forgejo or Gitea instance that the user explicitly configures and trusts. No connection is made until a plugin whose `Forgejo Plugin URI` / `Gitea Plugin URI` header points to a repository is installed, or until the user pastes a repository URL into the "Install plugin from Forgejo" form.

= Service contacted =

The Forgejo or Gitea instance whose URL appears in the `Forgejo Plugin URI` / `Gitea Plugin URI` header of each managed plugin (e.g. `https://git.example.com`). The user chooses the instance by adding plugins with that header or by pasting a repository URL into the "Install plugin from Forgejo" form.

This is not a service hosted by the plugin author. Forgejo (https://forgejo.org/) and Gitea (https://about.gitea.com/) are open-source git hosting platforms. Their terms of service and privacy policy depend on the specific instance the user chooses and are available on that instance.

= When the service is contacted =

- Every 12 hours, when WordPress runs the native update check cycle, for each managed plugin: `GET /api/v1/repos/{owner}/{repo}/releases/latest` and the `readme.txt` of that release; also its main PHP file, when the release is not the installed version. For a repository without releases: the repository details (default branch), the main PHP file and the `readme.txt` of the primary branch.
- When the user clicks "Check for updates now" on the plugin's admin page.
- When the user clicks "Check and continue" after pasting a repository URL into the "Install plugin from Forgejo" form: `/api/v1/version`, `/api/v1/repos/{owner}/{repo}`, the main PHP file and `/api/v1/repos/{owner}/{repo}/releases/latest`.
- When an update or installation is applied: download of the ZIP attached to the release, or of the archive `{instance}/{owner}/{repo}/archive/{tag or branch}.zip`.

= WordPress.org plugin directory =

For a managed plugin that WordPress's own update check reports as listed in the WordPress.org directory, the plugin sends one `GET https://api.wordpress.org/plugins/info/1.2/` request (`action=plugin_information` with the plugin slug) to compare its contributors with the `Contributors` line of the installed `readme.txt`. The result is cached for one week (five minutes after an error); the button "Check for updates now" clears it. No request is made for plugins that are not in the directory. Only the plugin slug is sent. Service: https://wordpress.org/plugins/ — terms: https://wordpress.org/about/privacy/

= Data sent =

- HTTP requests with no request body (only GET).
- A token from `EG_FORGEJO_UPDATER_TOKENS`, when one is configured for the instance, in the `Authorization: token …` header. Each token is sent only to its own instance (same scheme, host and port) and only by this plugin's own requests: API calls and the download of the package being installed. It is never sent to other hosts or attached to requests made by other plugins.
- Standard HTTP request metadata (User-Agent, IP, etc.) that any outbound HTTP call would include.

= Data received and stored =

- Plugin version metadata from the latest release (tag, attached files) or from the remote PHP file headers (name, version, description, author, requires WP/PHP).
- ZIP archive of the plugin to be installed or updated.
- The data is cached locally in WordPress transients (12-hour TTL) and never shared with third parties.

== Privacy Policy ==

EG Forgejo Updater only contacts the Forgejo or Gitea instances of the plugins it manages, and WordPress.org for directory plugins, to retrieve versions and download updates. Each access token is sent only to its own instance.
