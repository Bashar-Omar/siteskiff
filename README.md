# SiteSkiff

[![Checks](https://github.com/Bashar-Omar/siteskiff/actions/workflows/lab.yml/badge.svg)](https://github.com/Bashar-Omar/siteskiff/actions/workflows/lab.yml)

**0.24.0-alpha.1 · portable file and InnoDB backups for single-site WordPress**

[Round 24 directory preflight](docs/round-24.md) · [Review kit](docs/round-23.md) · 23/25 release criteria evidenced. Human assistive technology and independent security review remain open.

Build one portable package from WordPress content and eligible database tables. Or choose individual plugins, themes and locally stored media by month. Pause a long export, come back to the same account and resume from a saved checkpoint. Verify the download offline and turn it into a regular ZIP.

> Experimental. Use a disposable site with synthetic data. Selective restore is limited to isolated test sites via WP-CLI. Direct transfer is experimental. Encrypted downloads and an optional Google Drive adapter are available in the lab. The [live Drive drill](docs/round-22.md) covered one test installation. Keep an independent tested backup. Files may contain secrets.

[Interactive demo and bilingual guides](website/README.md) · [Getting started](docs/usage.md) · [Format and recovery](docs/architecture.md) · [Roadmap](docs/roadmap.md) · [العربية](docs/arabic.md) · [Contributing](CONTRIBUTING.md)

[Direct transfer](docs/transfer.md) connects two disposable installations over HTTPS. Approve a fingerprint at the source and pull the selected package into the private inbox. The browser handles controls only. After inspection, recheck the saved bytes and receipts on the destination with <code>wp siteskiff transfer-audit --user=ADMIN</code>.

[Private replica](docs/replica.md) creates a resumable CLI-only copy of a WordPress site or network on a disposable local database server. It requires an authorized administrator and an explicit domain map.

[Replica readiness](docs/replica.md#capacity-and-interruption-recovery) covers space planning, monitoring, interruption recovery and new source checks before promotion.

Open **SiteSkiff → System → Host requirements** to check local prerequisites for seven workflows. The [operator guide](docs/operators.md) describes the read-only agent report and encrypted off-site recovery audits.

[Round 22](docs/round-22.md) covers Drive and the new dashboard. [Round 21](docs/round-21.md) records the independent recovery drill. The [Drive setup guide](docs/drive.md) now includes opt-in Web client import.

## Install

From the repository root, build the plugin archive, then upload **siteskiff.zip** in Plugins → Add Plugin → Upload Plugin. Alternatively, copy the inner siteskiff directory into wp-content/plugins. The repository archive includes tools and documentation and is not the installation ZIP.

```sh
python3 -m zipfile -c siteskiff.zip siteskiff
```

Activate the plugin, open **SiteSkiff → Backups → File snapshots** and select your files. **Create snapshot** makes a resumable .ssk file. **Quick ZIP** makes a small synchronous export of plugin and theme folders.

## Restore and automate

- [Offline reconstruction](docs/rebuild.md) rebuilds eligible single-site data on a fresh, private test machine from a trusted portable archive.

- [Content and compatibility lab](docs/lab.md) covers explicit author maps, subsite extraction, synthetic staging content, store comparison and Elementor checks.
- Change the dashboard between English and Arabic with the language button beside the title. The selection belongs to your administrator account.

- [Recovery points and update protection](docs/history.md) explains incremental storage, drills and dependency checks.
- [Additional destinations and local MCP](docs/operators.md) covers optional external tools.

- [Encryption and Drive](docs/drive.md) covers offline recovery keys, sealed downloads, resumable delivery and retrieval.

- [Selective restore lab](docs/restore.md) covers content tables, images, explicit approval, health checks and emergency rollback.
- [Local schedules and batch planning](docs/automation.md) covers separate file and InnoDB jobs, retention and read-only multi-site planning.

## Inspect a package

Upload a portable export to a [private inbox](docs/import.md), resume after interruptions and preview URL and storage changes. Use python3 tools/viewer.py backup.ssk.zip inventory.html for a local inventory.

## One portable download

Open **Portable site**, review roots and tables, then scan for a measured file list. Approve capture after checking exclusions. The .ssk.zip holds two independently verifiable streams in numbered parts. Files and database rows have different capture times. Read the [portable guide](docs/portable.md) for limits, saved recipes and scope.

```sh
wp siteskiff plan --recipe=portable --user=ADMIN
python3 tools/portable.py backup.ssk.zip
python3 tools/portable.py backup.ssk.zip --unpack recovered
```

## Export database tables

Open **Database export** to download eligible InnoDB tables together or individually. Use the [database guide](docs/database.md) for WP-CLI, limits and privacy. The single-session database job produces a separate unencrypted file. Verify it offline with `python3 tools/database.py backup.ssdb`.

## Read a snapshot

Download the verified snapshot, keep it private and run these commands from the repository root with Python 3.10+ and a trusted file. No external Python packages are required.

```sh
python3 tools/snapshot.py backup.ssk
python3 tools/snapshot.py backup.ssk --list
python3 tools/snapshot.py backup.ssk --zip recovered.zip
```

The reader checks structure and frame integrity. It cannot establish who created an archive. It never extracts code into a running installation. The converted ZIP contains component files, not a bootable site.

## Requirements and scope

Target WordPress 6.6+, 64-bit PHP 8.2+, single-site admin with manage_options, install_plugins and install_themes. Snapshots require consistent local storage, private writable storage outside the web root, file locking and atomic renames. ZipArchive is required for portable packages and Quick ZIP. Database access also requires the export capability and mysqli. See [tested combinations](docs/usage.md#tested-combinations).

Local workflows need no external account. Optional Drive delivery uses your Google account and available storage. SiteSkiff has no subscription, telemetry or hosted relay. GPL-2.0-or-later. Built with AI assistance and open to independent review.
