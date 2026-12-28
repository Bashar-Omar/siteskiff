# File engine and SSF1

A WordPress adapter authorizes each request, resolves selected IDs against a fresh Catalog and hands trusted roots to Engine. Browser input is never an absolute source path. No remote jobs, automatic writes to original files or persistent background worker.

## Commit boundary

- Vault derives a private slot per site and administrator using a keyed identifier. A nonblocking exclusive file lock covers an entire request. This assumes one local filesystem with reliable flock. It is not a distributed lease.
- Inventory records a depth-first cursor and file identity in a private JSON-lines index. A page visits up to 500 entries. Returning to a directory replays its offset. Very large flat directories may be slow. Hidden and special paths, links, common caches, backup extensions and private formats are skipped. Reasons have counts and up to 20 examples.
- Each capture request reads up to 250 frames or roughly 8 MiB in blocks of at most 1 MiB with a soft time budget. Recheck file identity, size and timestamps before and after reads. No point-in-time freeze. Same-size edits within timestamp resolution may escape detection.
- Flush data before atomically renaming the next checkpoint. Reopening truncates unacknowledged tails and rejects missing committed bytes. A worker killed before the rename repeats the last unfinished slice. This is process recovery, not a guarantee against power loss.
- A separate pass reads stored hashes, checks footer counts and the committed archive length, then permits authenticated download. The offline reader additionally enforces contiguous file boundaries, path rules and decompression lengths. SHA-256 detects accidental corruption. It does not authenticate an adversarial archive.
- Downloads support one byte range and an ETag scoped to the job. A discarded or superseded ID cannot address a subsequent job. Cleanup works on fixed internal filenames only.

## Wire format

The .ssk file begins with ASCII `SITESKIFF-FILES/1` followed by LF. Each record is a 4-byte big-endian unsigned body length, the raw 32-byte SHA-256 of that body, then the body. A body consists of a 4-byte big-endian JSON byte count, UTF-8 JSON and zero or more payload bytes.

A file header contains name, size, offset, raw and codec. Offsets are uncompressed bytes starting at zero. The codec is store or a single raw DEFLATE stream. Already compressed media normally uses store. The last frame has end=true, files, bytes, parts and skipped, with no payload or trailing bytes. Empty files have a single empty frame. Empty directories and permissions are not recorded.

This is the implemented SSF1 file-only format. The [portable alpha transport](portable.md) wraps this stream and SSDB1 in a ZIP. Quick ZIP has a separate manifest. No compatibility with third-party archives is claimed. Keep the independent Python reader and existing fixtures when evolving the format.

## Worker coordination in 0.3

Within a locked slot, an HTTP mutation must present both the active job ID and its current revision. Every successful step advances the revision. A stale request returns 409 before any append or discard. The caller must reload status. A lock serializes commits even when two workers race. Use one local volume with working advisory locks and atomic rename. No distributed coordination is provided.

The worker compares size and modification time to the inventory across requests. Device, inode and change time are compared locally between the open handle and the path before and after a read. Virtual workers can assign different inode numbers to identical files. A rolling digest checks directory replay order. Verification decodes each frame and compares its bytes against a fresh source read at the expected inventory offset. This costs a second source read. An edit before the initial read or after verification can still escape detection. Keep the source quiet.

Older jobs default to revision zero. Older directory checkpoints initialize a digest on replay. In-progress verification without an inventory cursor restarts verification. SSF1 and completed file downloads remain unchanged. Discard a previously failed job before retrying. The separate [SSDB1 database stream](database.md) never appends to a file snapshot.
