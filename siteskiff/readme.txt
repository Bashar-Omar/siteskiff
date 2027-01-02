=== SiteSkiff ===
Tags: backup, migration, export, restore, google drive
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.25.0-alpha.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Back up selected files and InnoDB tables, inspect portable archives and transfer between isolated WordPress test sites.

== Description ==

This alpha is intended for isolated single-site labs with synthetic content. Keep a separate tested backup. Use a trusted administrator account.

* Save local plugins, themes or monthly media folders. Pause an export and return with the same account.
* Review exclusions and eligible InnoDB tables before creating a portable package. Stop writes for a consistent capture.
* Inspect a trusted portable ZIP in the private inbox. Inspection does not change live content. Applying a restore is a separate WP-CLI operation restricted to isolated environments.
* Schedule local copies or optionally deliver encrypted copies to your own Google Drive.

Ordinary archives, local history and inspection files are sensitive plaintext. Exports can contain personal data and credentials. Review scope and remove copies you no longer need. Scheduled copies follow your retention settings. Disabling the plugin does not erase backups. Disconnect cloud access before removal and review private storage separately.

[Source and build instructions](https://github.com/Bashar-Omar/siteskiff) | [Operator guide](https://github.com/Bashar-Omar/siteskiff/blob/main/docs/usage.md)

= External services =

Google Drive is optional. When you choose to connect, the browser opens Google Accounts for consent. The server uses Google OAuth for the authorization code, client credentials, token renewal and revocation. With drive.file access SiteSkiff checks quota, creates folders, sends encrypted archives with filenames, sizes and checksums and reads metadata and selected files. Enabling scheduled delivery allows background uploads. Storage limits and provider terms apply. Keep a separate recovery key. See [setup and disconnection](https://github.com/Bashar-Omar/siteskiff/blob/main/docs/drive.md), [Google Terms](https://policies.google.com/terms), [Drive Terms](https://www.google.com/drive/terms-of-service/) and [Privacy Policy](https://policies.google.com/privacy).

Direct transfer contacts the peer WordPress address you enter over HTTPS during pairing and transfer. The peer receives site addresses, session and transfer metadata. After approval the destination retrieves private archive parts from the source. Use only sites you control. Their operators determine retention and privacy. [Transfer guide](https://github.com/Bashar-Omar/siteskiff/blob/main/docs/transfer.md).

== Installation ==

1. Use 64-bit PHP, ZIP, mysqli, HTTPS and persistent lockable storage outside every web root. Optional encrypted delivery requires Sodium. Peer transfer requires cURL.
2. Install and activate SiteSkiff on an isolated test site.
3. Open SiteSkiff > System and resolve storage issues before using Backups.
4. Start with a single test theme. Verify your download before discarding the local copy.

== Frequently Asked Questions ==

= Do I need Google Drive? =

No. Local backups work without a Google account.

= Does the inspector replace my site? =

No. Review the plan and follow the command-line guide on a disposable installation.

= Can I use this on a live store? =

No. This experimental build is for synthetic test sites only.

== Screenshots ==

1. Overview with host checks, storage and scheduled backups.
2. Choosing local content for a portable backup.

== Changelog ==

= 0.25.0-alpha.1 =
* Verify file identity before overwriting local data and share bounded stream writes with offline recovery.
* Check transfer request fields and OAuth callback permissions before reading session state.
* Use one fresh, paginated inventory for media review and replica checks.

= 0.24.0-alpha.1 =
* Check private disk operations centrally and preserve atomic file publication.
* Use the Requests library bundled with WordPress for parallel transfers.
* Tighten admin input checks and reduce global template variables.

= 0.23.0-alpha.1 =
* Improve keyboard navigation and spoken progress cues.
* Validate workspace requests and mark sensitive responses private.
* Expand plugin information and add local screenshots.

= 0.22.0-alpha.1 =
* Add separate admin workspaces and an optional Google client retention setting.
