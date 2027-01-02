# Operator guide

For a combined download follow the [portable guide](portable.md). The steps below cover the independent file capture.

For optional encrypted off-site delivery see [Drive setup](drive.md). A saved OAuth client still requires Google consent before a delivery can run.

## Start with an empty test site

1. Use a single-site installation with synthetic data. Confirm that your host provides a private local directory outside all served paths. Local backups on the same server can be lost with that server.
2. Optionally define SITESKIFF_STORAGE_DIR in wp-config.php as an absolute, existing private directory above the web root. Use the same setting in web and CLI. Otherwise the job uses the PHP system temp directory, which hosts can clear at any time. Verify server aliases yourself. Quick ZIP always uses system temp.
3. Open SiteSkiff → Backups → Server check. A probe tests a locked write, flush, read and removal. The report includes counts and runtime limits, omitting job URLs, filenames, credentials and absolute paths.
4. Select plugins or themes. Entries sharing one plugin folder export once. A child theme can include its installed parent. The monthly media picker sees local YYYY/MM directories and their variants only. Select one directory and open Choose a single subfolder to narrow a snapshot. Reset returns to the selected component. Check local media availability scans registered originals in batches and reports IDs with missing or inaccessible local copies. It cannot fetch remote assets or assess generated variants.
5. Optional snapshot filters apply globally. Extensions are comma-separated without dots. Sizes are inclusive KiB. The date means midnight UTC on the selected day. A filtered theme can be incomplete.
6. Keep the page open to process. Pause waits for a checkpoint. Closing the page stops further requests. Return as the same user and press Continue. One slot exists per user and site. Download and verify before discarding. After 24 hours of inactivity an unfinished job is eligible for cleanup via WP-Cron or the next page visit. Completed jobs require explicit removal.
7. Confirm counts and inspect exclusions. A verified snapshot checks stored parts, not site consistency. Download with the same authenticated session. A single HTTP byte range is supported. Reopen the screen if a link expires. The browser or HTTP client must request a range to resume.
8. Use the Python reader from the README. Conversion writes to a new path and requires enough disk space plus hard-link support. It does not execute PHP. Do not extract untrusted code or republish customer files.

## Troubleshooting

|Signal|Action|
|---|---|
|Private storage unavailable|Check 64-bit PHP, owner-only permissions, open_basedir, local locking and space. Never expose a backup directory to HTTP.|
|Source changed|Stop writes, confirm a stable filesystem, discard the partial copy and retry. Switching nodes or virtual filesystems can change file identities.|
|No eligible files|Review your filters and the selected directories. Empty folders are not exported.|
|Busy|Close duplicate control tabs. A download holds the slot lock until it finishes.|
|Verification failed|Do not use the copy. Check storage, then recapture.|
|Access denied|Refresh as the same authorized administrator. A session nonce is required as well as permissions.|

Quick ZIP is a separate legacy convenience path for small selections. Limits are 24 MiB total, 8 MiB per file, 12,000 entries. Use tools/verify_components.py for that ZIP. Its exclusion list differs from snapshots. Both paths can include sensitive plugin code and configuration. Neither is a whole-site backup.

Rotating WordPress salts, changing paths or switching storage can orphan the private job directory. Before uninstalling, discard unneeded snapshots and check storage manually. The plugin does not purge customer exports on uninstall.

## Optional WP-CLI

Run `wp siteskiff doctor --user=ADMIN` or `wp siteskiff status --user=ADMIN` with an authorized administrator on the same host. Output is JSON. See [database export](database.md) for db-list and db-export.

## Tested combinations

- Alpha 04 on disposable WordPress 7.2, PHP 8.4.29 and MariaDB 11.8. The portable test exercised recipe import, stale scope rejection, private listing, page reload, capture, authenticated download, byte ranges, discard and offline split and unpack. The fixture had 609 files and 12 tables. Standalone fixtures cover modified core files, part boundaries, corruption and diffs. ZIP64 files above 4 GiB and customer hosting remain untested.

- WordPress Playground 7.2 with PHP 8.3.37, one worker. Installed the plugin ZIP, exported a plugin and theme with a monthly media folder selected, verified 153 files offline, tested HTTP 206 and 416, reload, discard, invalid selections and nonce failures.
- WordPress Playground 7.2 with PHP 8.3.37, two workers. A prior source_changed failure was reproduced with different inode values. In 0.3 the ZIP installed, folder selection worked, 158 files passed offline verification, ranges returned 206 and 416 and the discarded download returned 404.
- WordPress 7.2, PHP 8.4.29 and MariaDB 11.8 on Linux. Verified a dashboard export, WP-CLI doctor, status, db-list, a single table and all 12 eligible core tables. Checked attachment warnings and cleanup. A separate 605-row fixture covered numeric composite keys, a keyless table, binary, Unicode, concurrent changes, metadata locking and interrupted reads. MySQL and production PHP-FPM fleets still need separate testing.
- Native Linux PHP 8.4.29 CLI under a 32 MiB PHP limit with a 48 MiB file, 653 files total, 700 frames, 6 MiB PHP peak allocation in that fixture. Not a production benchmark. No shared-host reliability claim.

## Alpha 05 and 06 integration

Disposable WordPress 7.2 sites on PHP 8.4 and MariaDB 11.8 exercised a paused inbox upload, re-selection, resume and inspection. A second WordPress installation with a different URL, port and prefix received eight core content tables and one image. Verification covered Arabic text and nested JSON, destination admin preservation, an unrelated file, four HTTP probes, CLI emergency rollback and automatic reversal after an unavailable HTTP listener. A fallback navigation post created by an early probe caused the drift guard to stop. Signed checks now suppress that WordPress behavior. Changed data, an altered recovery table, a wrong approval and a simulated orders table each blocked apply.

Two local schedule events were dispatched with synthetic due times. The dashboard saved and disabled a schedule and downloaded a verified file history entry. The CLI batch test included a missing site between two accessible sites. These tests do not establish unattended long-term reliability or production compatibility.

0.7.0-alpha.1 was installed on two disposable WordPress 7.2 sites with PHP 8.4 and MariaDB 11.8. CLI status ran on both. The peer fixture replaces the HTTP transport and exercises the actual package store, receipt journal and inspector. Cross-host TLS, proxy behavior and real hosting throughput remain unverified.

0.8.0-alpha.1 ran on disposable WordPress 7.2 with PHP 8.4 and MariaDB 11.8. A local HTTPS dashboard issued a recovery key, downloaded a sealed portable export, inspected a ready local package and unlocked the uploaded copy. The offline reader recovered identical ZIP bytes. A real WP-Cron database export retained both local bytes and the encrypted queue entry after a simulated quota failure. Offline tests replace Google transport and exercise OAuth replay refusal, token refresh, partial acknowledgements, integrity failure, download ranges and inspection. Live Google remains untested.

0.9.0-alpha.1 ran two scheduled file captures on a disposable WordPress 7.2 installation. A real reconstruction validated 646 files. A simulated upgrade lifecycle protected an installed fixture plugin ZIP and ran real local home, REST and login checks. WebDAV used an isolated TLS PUT/GET collection. S3 and OpenSSH used contract doubles. MCP discovery ran with the local Python SDK. No external provider or live upgrade was exercised.

0.10.0-alpha.1 ran on WordPress 7.2, PHP 8.4 and MariaDB 11.8. A disposable Multisite installation exercised ordinary-user refusal, shared author mapping, parent links, terms, featured images under site-specific uploads, a three-site masked transfer to distinct target sites, extraction into a separate single site and replay refusal. Both dashboard languages were checked with keyboard input at 320, 360 and 768 pixels. WooCommerce data and the Elementor CLI were simulated. Synthetic responsive pages passed identical layouts and rejected changed geometry across six cases. Real stores, Elementor projects and full network recovery remain unverified.

0.11.0-alpha.1 exercised [network replication](replica.md) on local WordPress 7.2, PHP 8.4 and MariaDB 11.8. Six sites, 68 tables and 3,849 files were staged. WP-CLI resolved the network and a mapped domain. Four attachment paths resolved across two sites. A subscriber, a subsite invocation, a wrong plan and a second build against an occupied destination were rejected. The MariaDB fixture checks binary and null preservation, nested paths, duplicate maps, missing sites and drift. Other hosts and external traffic remain untested.

0.12.0-alpha.1 ran on the same local stack. We killed a network worker during file copying, resumed after 662 files, tested rejection of altered files and rows, then booted six sites. The health check identified a deliberately missing attachment on the affected site. A separate single-site rehearsal interrupted a 30,000-row insert transaction, verified zero committed partial rows, resumed, verified all 30,000 rows and booted the target. These are individual interruption points. Faults during schema creation, storage exhaustion and host crashes remain open.

A local HTTPS browser downloaded valid JSON maps in English and Arabic and refused a non-test hostname. Rendering the network form produced six fields for the super admin and zero for a subscriber. A synthetic 5,408,392-byte package passed through a local TLS proxy to the real WordPress AJAX sender with a second WordPress installation running the receiver. A fixture transport used a local certificate and a fixed loopback URL. The receiver restarted between batches and verified the digest and inbox inspection. No public DNS, production cURL path, hosting firewall or cross-host throughput was tested. Separate lock tests exercised concurrent readers, exclusive writes and expiry.

0.13.0-alpha.1 ran with WordPress 7.2, PHP 8.4 and MariaDB 11.8 on a disposable local server. A synthetic run with 4,208 files (411,522,002 bytes, including a sparse 256 MiB source file) and 100,165 rows took 11,215 ms inside the build command with a 60,882,944-byte peak PHP allocation. Pre-boot verification took 771 ms. Results depend on the host and filesystem. Two workers competed for a real target. One completed and one refused the lock. Changing source data mid-run stopped promotion. Fixture overrides simulated low space, a short write and process exit before the final rename. A modified configuration was refused. Recovery succeeded with the original configuration. A separate SQL fixture simulated the DDL gap and verified sequence restoration.

0.14.0-alpha.1 exercised the optional Links and AVIF scopes between two local WordPress 7.2 installations. With the link manager unavailable the operation was refused. On a fixture supporting it, the combined plan staged nine tables and two images, applied URL changes, verified an AVIF replacement and restored both the original link and original AVIF bytes using tools/recover.php outside the active plugin.

Disposable GitHub runners exercised WooCommerce 11.4.1 in HPOS and legacy modes, a synthetic order, a refund with no gateway action, a tracked item and Elementor 4.4.4. Both copies booted, matched the commerce report and mapped the page URL. Rebuilding the synthetic heading CSS produced identical bytes. WordPress logged a missing attribute taxonomy table during the initial WooCommerce activation, before schema setup completed. The fixture checks the resulting application state. Real stores, payment traffic, checkout activity, custom extensions and visual equivalence remain outside these results.

## Shared hosting exercise

See the [hosting test report](hosting-lab.md) for a real HTTPS delivery between two test WordPress installations, grant revocation, interrupted batches, scheduler checks and current limits. For the read-only receiving check see [direct transfer](transfer.md).

### Recovery lab update

See the [cross-machine evidence and constraints](rounds-18-20.md) and [offline reconstruction procedure](rebuild.md). The new tool requires independently provisioned, trusted local schemas and a new private path. It is outside the dashboard.
