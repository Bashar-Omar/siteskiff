# Database-only export

This alpha creates a private, unencrypted .ssdb file from selected InnoDB tables. It has no restore command. Use synthetic sites and keep an independently tested backup. A database export and a file snapshot have separate capture times.

## From WordPress

Open **SiteSkiff → Backups → Database export**. Review the engine and estimated sizes. Select a single table or all eligible tables, acknowledge private handling and choose **Download database**. Check disabled and missing tables. A posts table can depend on postmeta, terms, relationships, comments and accounts. Group labels cannot infer dependencies in custom plugins or WooCommerce. An export of a table includes every row.

The additional export capability is required. Use standard single-site WordPress with mysqli, a dedicated schema, one unique nonempty table prefix and a working private storage probe. Avoid schemas shared by installations with overlapping prefixes. The prefix alone cannot establish ownership. Custom database drop-ins and SQLite are unsupported. Only base tables with ASCII alphanumeric or underscore suffixes qualify. Reserved siteskiff_, ss_ and numeric site prefixes are excluded. Views, triggers, routines, events, server grants and nontransactional tables are outside this format.

## From WP-CLI

Set ADMIN to the authorized administrator and PRIVATE to a private directory outside every served path. Use a fresh output name. Run the reader from the repository root, supplying the actual path.

```sh
umask 077
wp siteskiff db-list --user="$ADMIN"
wp siteskiff db-export --user="$ADMIN" --tables=wp_posts,wp_postmeta --private-output > "$PRIVATE/content.ssdb"
python3 tools/database.py "$PRIVATE/content.ssdb"
```

Replace the example table names with names from db-list. Use --tables=all for eligible tables only. Check the command exit code and the reader result. The reader prints aggregate table and row counts and a SHA-256 digest. Discard interrupted or invalid output. There is no resume across sessions. WP-CLI avoids web request time limits but still needs sufficient memory, time and disk.

## Capture contract

1. Resolve exact identifiers from a new catalog. Reject duplicates, unknown names and unsupported engines. Check the schema before opening the snapshot.
2. Use one dedicated connection, UTC session, repeatable read, read-only consistent snapshot. Acquire metadata locks on all selected tables before reading rows. Recheck columns and primary keys after locking. DDL can wait until the transaction ends. Run during a quiet window, especially on busy stores.
3. Integer primary keys, including composite keys, use lexicographic keyset pagination with a page of 256. Other tables use a single unbuffered query. No OFFSET or reconnect. Database values are the bytes returned by the SQL text protocol with binary results. This is a logical export. Physical encoding and all vendor-specific column types are outside the test matrix.
4. Abort on a failed read, connection change, schema mismatch or write error. Complete the trailer only after commit. Stream from a private temporary file under the user's job lock and remove it after delivery. A hard stop may leave a pending file until cleanup. Long snapshots may retain undo history.

## SSDB1

LF-terminated JSON records in UTF-8. The header carries format ssdb/1, table order, prefix, time, timezone, server and consistency. Each table starts with column descriptors in query order, primary key names, method and base64-encoded SHOW CREATE TABLE output. Treat DDL as inert, sensitive metadata. Auto-increment counters and table size estimates can change independently of the row snapshot.

A row contains one value per column. JSON null represents SQL NULL. Every other cell is a base64 string, including the empty string. Preserve decimal scale, large integers and binary data by decoding to bytes before interpreting the column type. A row is limited to 11 MiB of cell bytes and each record to 16 MiB. PHP must still fit the largest fetched row and encoding buffers in memory.

The end record holds exact counts by table and lowercase SHA-256 over all prior bytes including line feeds. The independent reader checks framing, counts, ordering, cell representation and digest. It never executes SQL. These checks detect accidental damage and cannot establish origin or prove restorability.
