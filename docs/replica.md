# Private site and network replicas

Use a disposable, trusted local installation with synthetic data. A replica is a **new WP-CLI-only installation** in a separate folder and database. It can rehearse one site or an entire supported network at new hostnames. The source remains selected throughout. This never switches traffic, imports SQL text or restores over a running network.

## Prerequisites

- For one site, activate SiteSkiff as an administrator who can install plugins and themes. Use site ID 1. For Multisite, network-activate SiteSkiff. Work from the main site of the main network as a super administrator with network and site management rights. Only local, development and staging are accepted. Use standard wp-content, plugins and uploads locations. One network, at most 100 sites, standard options per site, no separate user tables, no legacy files rewriting. Keep the same network mode. Map the main site to the network root and supply every site explicitly.
- Restrict system access. Stop other writers, outbound traffic, mail and workers externally. Use trusted code and test identities only. The clone includes password hashes, role assignments, private posts and potentially integration keys. Review any drop-ins, custom directories and stored absolute paths separately. Neither the offline switch nor WP_HTTP_BLOCK_EXTERNAL provides process isolation.
- Use a dedicated loopback MariaDB server at 127.0.0.1 with optional port. Pre-create an **empty**, disposable database named ssk_clone_ followed by lowercase letters, numbers or underscores. The source builder must be able to read its own schema and create, alter, insert and read in the target. Never grant additional privileges on a real host. Provision a **separate**, restricted target account with SELECT, INSERT, UPDATE and DELETE only on the new database. It must have no source access. Set SSK_CLONE_USER and SSK_CLONE_PASSWORD (16+ characters) privately in the operator process before planning. Never put secrets in the map, shell history, issue tracker or assistant prompt. Unset both afterwards.
- Use dedicated, same-prefix InnoDB tables with primary keys and no triggers, foreign keys, generated columns, views or partitioning. Allow space for both copies, a transaction per table and the source snapshot. Keep a separate recovery copy. Every row must fit PHP memory and server packet limits.

## Map and run

Open **SiteSkiff → System → Private replica map** on a single site or **Network Admin → Settings → SiteSkiff** on the main network. The browser generates map.json from the destination values. The form never sends credentials or starts a job. Local validation is preliminary. The plan checks the database and complete mapping.

Use an absolute real directory with mode 0700 outside every document root and a private map file. Example for three sites in /private/skiff/map.json. The folder must be a fresh simple name. Only distinct local .test routes are allowed. Keep home and siteurl together on each destination. Site IDs, table prefixes and shared user IDs stay unchanged.

~~~json
{"database":"ssk_clone_demo","folder":"demo","sites":{"1":"https://mirror.test","2":"https://journal.test","3":"https://mirror.test/photos"}}
~~~

~~~sh
wp siteskiff replica plan --map=/private/skiff/map.json --user=NETWORK_ADMIN
wp siteskiff replica build --map=/private/skiff/map.json --user=NETWORK_ADMIN --offline --trusted --confirm=REVIEWED_PLAN
wp siteskiff replica verify --map=/private/skiff/map.json --user=NETWORK_ADMIN
~~~

Review the map, actor, destination, counts and scope independently before confirming. Keep the plan private. A changed plan requires a new human review. The build recomputes the plan, takes a target database lock, uses a consistent read snapshot and server-side CREATE TABLE LIKE, then streams prepared inserts. Rows, schema definitions, relative file names and file content are checked before promotion. A signed local receipt binds verification to the operator and source salts. Run strict verification **before first boot**. Booting WordPress can already change caches, counters or options.

The owner-only workspace contains started.json and a pending tree during construction. Only a completed build becomes ready. Keep the whole directory unserved. The new wp-config.php is outside public, includes the restricted database credential and fresh salts, and refuses web bootstrap. The document tree itself still contains executable code. Use a trusted isolated WP-CLI binary to inspect the new installation.

~~~sh
wp --path=/private/skiff/demo/ready/public --url=https://mirror.test --skip-plugins --skip-themes site list
wp --path=/private/skiff/demo/ready/public --url=https://journal.test --skip-plugins --skip-themes option get home
~~~

## Pause, resume and check WordPress

After reviewing the plan, you may add --batch=4 to build to stop after four tables. A response with ready=false is incomplete. Keep the map, source, salts, operator and credentials unchanged. To continue after a pause or interruption, use the same reviewed plan. Omit the batch limit to finish.

~~~sh
wp siteskiff replica resume --map=/private/skiff/map.json --user=NETWORK_ADMIN --trusted --offline --confirm=REVIEWED_PLAN --batch=8
~~~

Every resume recomputes the source inventory and validates the signed progress.json. Unchanged files are reused, interrupted copies are written anew and earlier table digests are checked before moving on. An interrupted InnoDB transaction rolls back the current table. Only a matching complete table or the expected empty table with matching schema is eligible at the active checkpoint. Unexpected drift, extra tables or a missing checkpoint require an investigation and a fresh destination. Never edit a checkpoint to bypass a refusal. No migration from an unfinished 0.11 copy exists. Keep the owner-only workspace outside served directories, including any orphaned temporary files after a hard kill.

Run verify on the source when ready=true. Then boot the copy with SiteSkiff enabled to inspect the routed sites. Use only trusted plugins. A single-site map uses one entry under sites with key "1" and a root URL.

~~~sh
wp --path=/private/skiff/demo/ready/public --url=https://mirror.test --skip-themes siteskiff replica health --user=NETWORK_ADMIN
~~~

The local health command checks expected IDs and addresses, active plugin files, theme availability, an administrator per site and local attachment originals in batches of 200. It returns counts by site and exits nonzero for failed checks. It cannot prove rendered pages, commerce behavior or external media recovery. The source has no health command access for this clone.

## Coverage and recovery

Core runtime paths, plugins, MU plugins, themes, languages and local uploads are copied. Root custom files, server configuration, cache drop-ins and unlisted content paths are outside scope. Symlinks in scope are rejected. Standard site routes, home, siteurl and absolute URLs in supported text, JSON and serialized arrays are mapped longest first. GUIDs, logins, email fields, password hashes and binary columns retain their values. Keys, custom routing tables, encoded URLs, CSS files, bare hostnames and filesystem paths require independent review. Unsupported serialized objects containing URLs stop planning.

Cron, rewrite caches, session tokens, application passwords, reset keys, pending signups, transients and SiteSkiff control state are excluded or cleared. Recreate integrations separately. No DNS, TLS, web publication, external storage or provider credentials are provisioned.

If safe resume is unavailable, leave the incomplete database and folder isolated. No automatic database deletion occurs. Retain the source as the working installation, revoke the dedicated clone account, review the private receipt and have the operator discard only the dedicated disposable resources. Retry with a new empty database and folder. Never merge pending output into an existing site.

## Capacity and interruption recovery

The plan reports workspace_free, workspace_estimate, database_allocated and fits in capacity. Values are in bytes. The workspace estimate includes one 4 KiB allowance per file and 16 MiB of reserve. Database allocation is an estimate from server metadata. Independently budget space for database copies, indexes, transactions, temp files and logs, including when they share the same disk. Recheck quotas at the host. A low reading or a short write stops publication. Remove leftover part files only after isolating the workspace and stopping workers.

To monitor a new 0.13 run, use the same account and original map. This reads signed operational metadata without acquiring a competing writer lock. It does not prove that a worker is alive or that a copy is intact. Use verify for the latter before boot.

~~~sh
wp siteskiff replica status --map=/private/skiff/map.json --user=NETWORK_ADMIN
~~~

The phase is pending, finalizing or ready. The report omits the approval token and individual table names. The command reports elapsed_ms inside the replica operation and peak_php_bytes for the PHP process. A partial 0.12 copy has no signed started.json, so status requires a new run. Finish existing jobs on their original version.

Prepared insert batches target at most 128 rows, 8,192 bound values and 256 KiB or half the server packet limit. An oversized individual row still needs to fit one packet and PHP memory. Transactions remain per table. The signed journal permits sequence recovery for the expected empty in-flight table if its definition otherwise matches. A pending configuration from a completed seal must match the original signed receipt. A changed file, table, schema or configuration blocks publication. Treat such a workspace as quarantined.

The final pass reads a fresh consistent snapshot of transformed rows and repeats file inventories. This detects persistent changes in scope. No pass makes database and filesystem reads atomic together. Keep all independent writers stopped until the copy has been verified.
