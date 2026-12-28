# SiteSkiff

[![Checks](https://github.com/Bashar-Omar/siteskiff/actions/workflows/lab.yml/badge.svg)](https://github.com/Bashar-Omar/siteskiff/actions/workflows/lab.yml)

**0.3.0-alpha.1 · local file snapshots and InnoDB exports for single-site WordPress**

Choose plugins, themes and locally stored media by month. Pause a long export, come back to the same account and resume from a saved checkpoint. Verify the download offline and turn it into a regular ZIP.

> Experimental. Use a disposable site with synthetic data. No site restore, encryption, cloud destination or server-to-server transfer yet. Keep an independent tested backup. Files may contain secrets.

[Getting started](docs/usage.md) · [Format and recovery](docs/architecture.md) · [Roadmap](docs/roadmap.md) · [العربية](docs/arabic.md) · [Contributing](CONTRIBUTING.md)

## Install

From the repository root, build the plugin archive, then upload **siteskiff.zip** in Plugins → Add Plugin → Upload Plugin. Alternatively, copy the inner siteskiff directory into wp-content/plugins. The repository archive includes tools and documentation and is not the installation ZIP.

```sh
python3 -m zipfile -c siteskiff.zip siteskiff
```

Activate the plugin, open **Tools → SiteSkiff**, check the server and select your files. **Create snapshot** makes a resumable .ssk file. **Quick ZIP** makes a small synchronous export of plugin and theme folders.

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

Target WordPress 6.6+, 64-bit PHP 8.2+, single-site admin with manage_options, install_plugins and install_themes. Snapshots require consistent local storage, private writable storage outside the web root, file locking and atomic renames. ZipArchive is needed for Quick ZIP only. See [tested combinations](docs/usage.md#tested-combinations).

No account, subscription, telemetry or hosted service. GPL-2.0-or-later. Built with AI assistance and open to independent review.
