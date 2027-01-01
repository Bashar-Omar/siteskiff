# Offline reconstruction from a portable backup

This experimental PHP CLI command rebuilds the captured content and data of one trusted, synthetic site on a separate machine. It can run without the original site. It has no web handler, deployment step or switch to public traffic. Never point a web server at the workspace. The output includes the source accounts and executable extensions. Only boot after a separate review in a network-isolated disposable environment.

## Prepare an empty destination

1. Keep a trusted SHA-256 receipt separately from the archive. Use a private, absolute directory owned by the operator with mode 0700. Place the decrypted ZIP at backup.zip inside it. For SSX1 use tools/ssx.php open with a separately held recovery key. Run the independent Python reader from [Portable](portable.md) first. Quiesce the source during capture, then take it offline. Only full five-group single-site archives qualify. Read the omissions, including skipped paths, before approval.
2. Provision the exact WordPress release independently from a verified distribution in the core subdirectory. Exclude wp-content and wp-config.php. The version string is checked without executing the file. Authenticity is the operator's responsibility.
3. Provision a separate local MySQL or MariaDB database named ssk_restore_ followed by lowercase letters, digits or underscores. Start with **empty tables** matching the original prefix and columns. Generate these from clean core and matching extension installers in a separate template schema. A DBA can use CREATE TABLE LIKE against those trusted tables. Never execute archive DDL. No source database connection is needed. Only InnoDB tables with integer primary keys in snapshot order are supported. Check indexes, collations, next auto-increment values, database capacity, no triggers, no foreign keys and no other writers independently. Account for gaps in deleted IDs.
4. Use an isolated database login restricted to this throwaway schema. Set SSK_REBUILD_USER and SSK_REBUILD_PASSWORD privately in the operator environment. Rows require SELECT and INSERT. The account must have visibility into triggers for the preflight. A trusted DBA must also check independently. Remove the temporary grant after the drill. Never share credentials or private plans with an AI client.

## Run and review

Use a new .test hostname. PHP 8.2+ with mysqli and ZipArchive is required. The first command writes only temporary workspace files and returns a review receipt. The plan binds the archive, core inventory, path, destination, database account, schema and transformed row hashes. Treat paths, URLs and file lists as sensitive.

~~~sh
php tools/rebuild.php plan "$WORKSPACE" "$TRUSTED_SHA256" ssk_restore_trial 3306 wp_ https://restore.test
~~~

Check the URL, core version, omissions, table coverage, accounts, storage, policy exclusions and recovery route. A human operator must authorize the specific plan before the next command. One writer only. Keep mail, payment integrations, network egress, cron and automatic updates isolated externally.

~~~sh
php tools/rebuild.php apply "$WORKSPACE" "$TRUSTED_SHA256" ssk_restore_trial 3306 wp_ https://restore.test "$REVIEWED_PLAN" --offline
~~~

The command stages core and content privately. It rewrites supported URL values, excludes sessions, cron, transients and plugin operational state, resets activation keys and preserves password hashes and GUIDs. It reads back file and ordered table digests before sealing the result under ready/public. No wp-config.php is produced. Unknown serialized values may stop the run. Changes to paths, hardcoded settings, caches, plugin credentials and external systems need manual review.

## Failure and return

Uncommitted inserts roll back on disconnect. The database transaction and final filesystem rename are separate operations. A crash between them can leave a committed private database and pending files. Keep the entire pair quarantined. Never retry against the same pair, publish the files, or merge tables into an existing installation. Retain the independent original and receipt. For a rehearsal use an isolated router, fresh locally held configuration and salts, a test login and a separately verified baseline. Check front page, login, media, rewritten links and orders. Return the router to the baseline, verify it, then remove only dedicated test resources. No DNS change is required.

See [the original selective workflow](restore.md) for switching a small scope on a pre-existing staging site. The offline tool deliberately has no erase, overwrite or remote approval command.

For WordPress schemas with legacy date defaults, ensure the schema provisioning session uses a compatible SQL mode. The isolated MySQL CI fixture sets STRICT_ALL_TABLES and NO_AUTO_VALUE_ON_ZERO for the CREATE TABLE LIKE session only. No global database settings are changed.
