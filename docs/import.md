# Private inbox and inspection

Use a synthetic single-site installation. In Tools → SiteSkiff open **Import a backup**. The current administrator needs import and export in addition to the file permissions. The inbox holds one portable package alongside the separate outbound slot.

1. Select a SiteSkiff .ssk.zip or pick your own ready server package by its displayed ID. Server selection never accepts a path or URL. Use HTTPS or localhost for the browser digest API.
2. Upload sends at most 1 MiB at a time, with a smaller cap for constrained WordPress hosts. Each request includes a SHA-256, job ID, revision and exact offset. The next cursor is acknowledged after the bytes and state are flushed under an exclusive lock. Pause takes effect after a chunk. After a disconnect refresh, reselect the same file and resume. The browser rereads acknowledged slices locally and checks a rolling receipt before sending more bytes.
3. Inspect checks the ZIP directory, stored part lengths, ordinal sequence, digests, stream receipts, SSF1 frame boundaries and SSDB1 counts. Only fixed internal filenames are written in private storage. No entry is extracted by name, no imported PHP is loaded and no DDL is run. Validation is one request. A timeout may require a retry. A rejected package must be removed before retrying.
4. Review source and target URLs, storage, row counts and unsupported values. Save summary contains aggregate counts only. The private inbox is eligible for cleanup after 24 hours of inactivity via WP-Cron. Remove it manually when finished.

The alpha limits browser uploads to 64 GiB, 250,000 file names and 64 GiB of expanded file data. PHP memory, request limits and disk quotas may be lower. The initial check reserves room for the upload and both inner streams. The preview estimates expanded files plus a second copy, database shadow and recovery space, the larger working set and 20% margin. Database reserve uses encoded size as a proxy. Check actual database storage and inodes separately.

URL preview understands separate home and siteurl bases, including installation subdirectories, and counts matching old and destination URLs in supported content fields. Primary keys and post GUIDs are preserved. Prefix mapping is limited to the role option, capabilities and user level. The bounded PHP data parser processes primitive values and arrays without object hydration. Nested JSON strings are rewritten without reformatting numeric tokens. Unsupported serialized objects and references require review. Preview does not switch accounts or write to live tables.

For a private inventory on a trusted computer, run the following from the repository root.

```sh
python3 tools/viewer.py backup.ssk.zip inventory.html
```

The generated HTML has no scripts or network dependencies and carries a restrictive content security policy. It includes paths, hashes, table names and counts. Keep it private. A successful checksum cannot establish who built an archive. Use only exports you trust.

Sealed portable files enter an encrypted phase. See [key handling](drive.md) before unlocking. Direct transfers and remote retrievals also pin the expected whole-object digest and journal received parts. The ordinary ZIP and earlier inbox states remain compatible.
