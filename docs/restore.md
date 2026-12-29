# Selective restore lab

The dashboard handles upload, inspection and reports. Switching uses local WP-CLI. This alpha is limited to disposable, isolated single sites marked local, development or staging. Production is blocked. Use only trusted synthetic archives. Never change the environment label of a live site to get past this guard.

## Before you start

- Keep a separate, tested rollback point outside the destination. Have filesystem and database access independent of wp-admin. Keep a trusted checkout including tools/recover.php outside the web root.
- Use a dedicated database, private cache and isolated uploads volume. Inspect the [portable package](import.md) as the same administrator you will use in WP-CLI. Match WordPress versions. Set SITESKIFF_STORAGE_DIR to a private, persistent directory on the uploads filesystem for image switches. Use the same path, salts and PHP OS account for web and CLI. Resolve these settings before uploading.
- Block public access and stop writers, scheduled events, queues and webhooks externally. Disable payment integrations, SMTP and external networking at the host. Allow local probes of the destination. The offline flag is your acknowledgement. The command cannot freeze external processes. The restore process filters WordPress mail and HTTP calls. Signed local health requests suppress outbound WordPress HTTP, mail, scheduling and automatic navigation creation. These filters cannot contain other processes or direct network clients.
- Confirm database capacity for a full recovery copy, shadow tables and transaction overhead. Verify permissions for CREATE, INSERT, SELECT, RENAME and DROP, as well as metadata visibility. Confirm filesystem capacity for private copies and temporary writes. Allow enough memory and CLI runtime for a complete staging pass.
- Review all account IDs and attachment dependencies. A matching user ID can belong to a different person. Destination accounts, credentials, options, plugins and themes stay in place. Review manually before publishing anything.

## Pick a scope

|Value|Effect|
|---|---|
|content|Replaces all rows in the eight core posts, postmeta, terms, termmeta, term_taxonomy, term_relationships, comments and commentmeta tables. Partial groups are refused.|
|images|Restores eligible local JPG, JPEG, PNG, GIF and WebP files at YYYY/MM/simple-name.ext. Other paths are left untouched.|
|both|Switches content then eligible images. A journal tracks progress across the two operations.|

The alpha only supports direct InnoDB tables with matching column order and primary keys. It rejects detected WooCommerce tables, orders, products, foreign keys, triggers and incompatible schema. It uses the destination schema and bound values. Uploaded DDL never executes. Selected fields are rewritten using separate home and siteurl mappings, preserving GUIDs. Unsupported serialized content stops staging. Options and usermeta prefix changes are preview-only. Elementor-specific rebuilds and unknown plugin tables are outside the scope.

Image names allow ASCII letters, numbers, underscores and hyphens. The file header must match the extension. Each image is limited to 64 MiB and one batch to 20,000 images. Existing bytes are saved in private storage. Restored files use mode 0644. Empty directories may remain after rollback. Image headers cannot guarantee harmless content. Disable script execution in uploads and use only trusted media.

## Rehearsal and approval

Run from the destination with the WordPress administrator who inspected the package. Use an actual admin identifier in place of ADMIN.

```sh
wp siteskiff restore prepare --scope=both --offline --trusted --user=ADMIN
wp siteskiff restore status --user=ADMIN
```

Preparation writes to private staging, independent recovery tables and shadow tables. It rechecks digests, row counts, author IDs and recovery fingerprints. It does not replace live tables. One plan holds the site-wide slot until release or cancellation. Read the returned JSON and review the stage report. The plan expires for apply after 30 minutes. To switch, set PLAN to the exact digest and HOST to the exact destination hostname without scheme, port or path. A human must review these values. Do not auto-approve a plan.

```sh
wp siteskiff restore apply --offline --plan="$PLAN" --confirm="$HOST" --user=ADMIN
```

The command verifies approval, target, current data and recovery copies, writes a durable intent and uses a grouped table rename. It swaps images individually on one volume. It flushes the destination cache and checks the homepage, REST index, login form and first restored image when present. A probe failure attempts rollback. This is a smoke check, not a verified login, transactional site freeze or visual review.

## Recovery

Keep writes stopped. A mismatched fingerprint, partial table group or unexpected file prevents blind reversal. Use status to identify the last checkpoint. If the phase is switching, database_switched, probing, reverting or applied, use the original PLAN and HOST.

```sh
wp siteskiff restore rollback --offline --plan="$PLAN" --confirm="$HOST" --user=ADMIN
```

When wp-admin is unavailable and WordPress can still bootstrap, use an external checkout and skip regular plugins and themes. MU plugins may still load. Replace RECOVERY with the absolute path of the trusted tools/recover.php.

```sh
wp --skip-plugins --skip-themes --user=ADMIN eval-file "$RECOVERY" status
wp --skip-plugins --skip-themes --user=ADMIN eval-file "$RECOVERY" rollback "$PLAN" "$HOST" offline
```

Rollback restores prior files in reverse order and then the original tables. Recheck destination fingerprints and the site before reopening. If recovery is blocked by newer writes, preserve the journal and copies for reconciliation. Use your independent recovery point if WordPress cannot bootstrap. Never discard an unresolved plan.

## Finish

Save the report from the dashboard before cleanup. For a failed preparation, abandoned stage or verified rollback, cancel to remove temporary objects. For a verified successful switch, release permanently removes the original and recovery tables and image copies. Use only one of these commands, after taking an independent backup.

```sh
wp siteskiff restore cancel --offline --user=ADMIN
wp siteskiff restore release --offline --plan="$PLAN" --confirm="$HOST" --user=ADMIN
```

After cleanup the private import returns to inspected status. Remove it when finished. Storage migration, salt rotation and deactivation during an open plan can strand recovery data.

## Optional components in 0.14

Two flags are available **only when preparing**. Neither broadens existing plans. Both selections are part of the digest. Review the exact staged table count, image count and flags before approving. Use only trusted synthetic archives on isolated hosts.

- **--include-links** adds the WordPress Links table to content or both. It requires a complete nine-table group and the manage_links capability on the destination. Restore is refused when the link manager is disabled. The destination must already support this feature. Nonzero link owners must exist. Review account identities manually. Link URL, image, RSS, description and note fields participate in URL mapping. The extra table participates in staging, grouped switch, verification and rollback.
- **--include-avif** adds AVIF to images or both. The same date-based path restrictions, MIME checks, limits, staging and prior-image backups apply. Test the host image reader and web server type support. Header recognition alone cannot guarantee valid or safe content.

~~~sh
wp siteskiff restore prepare --scope=both --include-links --include-avif --trusted --offline --user=ADMIN
~~~

Use the usual independent approval and emergency rollback procedure above. Do not downgrade the plugin or recovery tooling during an extended plan.
