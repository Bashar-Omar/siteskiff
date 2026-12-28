# SiteSkiff

Local-first component exports for WordPress. This repository is an experimental starting point for resumable migration and verified recovery.

## Available in 0.1.0-alpha.1

On a disposable single-site install, add the siteskiff directory to wp-content/plugins, activate SiteSkiff and open Tools → SiteSkiff. Select listed plugin and theme folders. Download the ZIP and run the local integrity checker.

```sh
python3 tools/verify_components.py siteskiff-components.zip
python3 tools/test_verifier.py
```

The checker reads without extracting. It detects changes relative to the enclosed manifest. It cannot establish origin or detect a forged manifest. Only inspect trusted lab exports.

## Limits

Requires PHP 8.2+, ZipArchive, WordPress 6.6+ target and a writable system temporary directory outside known web roots. Requires single-site administrators with manage_options, install_plugins and install_themes. Tested in WordPress Playground 7.2, PHP 8.3. Use only synthetic data on isolated sites.

This synchronous lab export accepts up to 24 MiB in total, 8 MiB per file and 12,000 files. Some server configurations may run out of resources sooner. Hidden paths, links and certain sensitive extensions are skipped. Plugin folders can contain credentials or unrelated files. Protect the archive. Temporary cleanup runs at shutdown and cannot be guaranteed after a hard kill. Do not assume all contents are included or safe to redistribute.

The delivered ZIP is a collection of files. It is not an installable WordPress package or a full recovery image. Database, uploads, scheduled backups, remote storage, restore and migration are roadmap work. Keep an independent tested backup.

## Development

Build the lab release from the repository root using the command below. Inspect the ZIP before distribution.

```sh
python3 -m zipfile -c siteskiff-lab.zip siteskiff
```

No telemetry, accounts or paid components. GPL-2.0-or-later. This starting version was prepared with AI assistance. Manual review remains required before production use.
