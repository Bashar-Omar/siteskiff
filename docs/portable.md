# Portable site · alpha 04

Use this feature only with disposable data and an independent backup. A portable package can contain password hashes, keys, private uploads and customer records. Store it outside all public paths. Read the [private inbox](import.md) and [limited restore lab](restore.md) guides. Packages are unencrypted.

## Create a package

1. Start on a quiet, single-site WordPress installation. Use a dedicated database and a single host with reliable file locking. You need the file snapshot permissions plus export, mysqli, private storage and ZipArchive with ZIP64 support for large archives.
2. Open **SiteSkiff → Backups → Portable site** and select content groups. Review scope resolves the installed plugins and themes, local uploads including ungrouped files, MU plugins and languages. All eligible InnoDB tables are included. Review table ownership carefully, especially if prefixes overlap. Use Database export for an individual table.
3. Check the list of omitted groups and disabled tables. Verify the estimated database size and available space. Confirm private storage and click **Scan files for review**. The process pauses before copying file contents. Check the measured size and exclusions. **Download private file list** gives a JSONL report with scope, included paths, exclusions and a final completion record. A skipped directory stands for its entire subtree. Never share this report publicly.
4. Select **Create portable backup**. File capture and verification can resume after a reload. Database capture and ZIP assembly each need one uninterrupted request. A server timeout can leave a phase to retry. If the job reports a failure, discard it and start again. Use a separate file export and the database CLI if web time limits are too short.
5. Download the verified .ssk.zip, run the independent reader below and retain your own private copy before discarding the server copy. A single authenticated HTTP byte range is supported.

**Save recipe** stores only a format identifier and a list of content groups. **Load recipe** accepts a small ssk-recipe/1 JSON file and clears the prior scope approval. Recipes never contain URLs, table names, paths, nonces, credentials or exported data. The target site always resolves its own tables and roots.

## Scope and consistency

The app uses registered plugin and theme roots and the server's uploads, language and MU-plugin directories. Overlapping roots block capture. Symlinks, hidden entries, common backups, archive formats, caches, private key files and unsupported names are excluded. External media, wp-config.php, custom site root files, content drop-ins, host settings and core binaries are outside the preset. See [database eligibility](database.md) for additional omissions. A package can be incomplete for a specific site even when its bytes verify.

The manifest records WordPress and PHP versions, locale, home and site URLs separately, the selected roots, table list, omissions and stream times. The database is a consistent InnoDB snapshot. File reads span multiple requests. The combined state is always best-effort. Stop writers externally if you need aligned content. This plugin cannot quiesce a live store.

Optional core comparison uses a trusted clean distribution on local disk. Define SITESKIFF_CORE_REFERENCE_DIR in wp-config.php with its absolute root path, matching the same WordPress release and locale. The plugin compares wp-admin, wp-includes and nonhidden top-level files excluding wp-config.php, without executing reference code. The report lists extra, missing and modified files. The operator is responsible for reference provenance and version. Without a reference the report says unavailable. No core files are downloaded or included.

## Inspect without WordPress

Run from the repository root with Python 3.10+ and a trusted package. Use a fresh private output directory name for each operation.

```sh
python3 tools/portable.py old.ssk.zip
python3 tools/portable.py old.ssk.zip --split parts-copy
python3 tools/portable.py parts-copy --unpack recovered
python3 tools/snapshot.py recovered/files.ssk --zip content.zip
python3 tools/database.py recovered/database.ssdb
python3 tools/portable.py old.ssk.zip --diff new.ssk.zip
```

The reader accepts either the ZIP or the split directory. Unpack writes files.ssk, database.ssdb and manifest.json. It never extracts executable site files or runs SQL. Diff reports added, removed and modified paths and table count changes. Equal row counts do not imply equal data. Diff output contains private names. Splitting and unpacking stream payloads through bounded buffers. Path collision checks, table descriptors and diff indexes use memory proportional to entry counts.

## Plan from WP-CLI

```sh
wp siteskiff plan --recipe=portable --user=ADMIN
```

The JSON summary includes group names, aggregate counts, available bytes, estimates and blockers. It runs the existing temporary storage probe. It creates no snapshot or persistent plan and cannot approve a backup. It omits file and table names, paths, row contents, approval tokens and URLs. A clear plan still requires review in the dashboard.

## Transport contract

The version is siteskiff/1-alpha. It differs from the historical draft. Each ZIP member is stored without outer compression. The first stream is SSF1, the second SSDB1. Each is cut into 4 MiB parts with a possibly shorter final part. ZIP members are parts/000001.bin and onward in global ordinal order, followed by manifest.json. Each part records ordinal, stream, stream-relative byte offset, length and lowercase SHA-256. A manifest binds lengths and hashes of both streams, exact file and row counts, SSDB1 record digest and skip statistics.

The writer reads back every numbered member before renaming the temporary package. A ready checkpoint gates downloads. Staged files are then removed. A killed worker may leave temporary files until retry or discard. Reserve space for the two streams and complete ZIP simultaneously plus inventory and library overhead. Database estimates can substantially understate base64 output. The alpha limits are 32,768 parts and an 8 MiB manifest. Host quotas, PHP time limits and memory can be lower.

The verifier checks stream order, offsets, sizes, receipt hashes and both inner formats. Checksums detect corruption. They do not authenticate a sender or make an untrusted archive safe. Keep older readers with earlier artifacts. SSF1 standalone exports and SSDB1 remain independently usable.
