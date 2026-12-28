# Content and compatibility lab

All commands on this page require WP-CLI, an authorized administrator and a disposable local, development or staging installation. The network commands require a super administrator on the main site with network management authority. Use synthetic data and a separate database, disable unrelated plugins, stop workers and independently block external access and email. No command here changes the production restrictions of the existing restore engine. Keep a separate restorable backup.

## Transfer selected posts as drafts

1. Create an empty, absolute, owner-only directory outside **all** served trees. Use real paths without symlinks, no group or world permissions and fresh filenames. Examples use /private/skiff. Set umask 077. These content JSON files are plaintext and incompatible with the portable ZIP inspector.
2. On the source, select posts and pages by numeric ID. Without ids the command selects all supported posts and pages, up to 500 per source site. Only public, draft, private, pending and future statuses are collected.

~~~sh
wp siteskiff content export --ids=17,19,24 --file=/private/skiff/selection.json --user=ADMIN
~~~

3. Transfer the file privately. Prepare map.json locally in the private directory. Keys under sites are source blog IDs. Values are the exact existing destination home URLs including their paths without a final slash. Keys under authors are source author IDs. Values are numeric **existing** user IDs on the target. Review the author and site keys in the private file. Do not expose the file to a model or send it to an issue tracker.

~~~json
{"sites":{"1":"https://staging.example"},"authors":{"7":3,"22":12}}
~~~

4. Review the plan locally. Keep the same operator, mapping and content file throughout. After independent human approval substitute the returned confirmation digest in the apply command. Keep the returned ID maps private.

~~~sh
wp siteskiff content plan --file=/private/skiff/selection.json --map=/private/skiff/map.json --user=ADMIN
wp siteskiff content apply --file=/private/skiff/selection.json --map=/private/skiff/map.json --confirm=REVIEWED_DIGEST --offline --trusted --user=ADMIN
~~~

The operator explicitly trusts the content and confirms external isolation. The importer also suppresses normal WordPress HTTP and mail during application. It cannot isolate plugins or stop every side effect. It adds drafts and maps selected parents, assigned tags, category ancestry, supported image attachments and featured images. It reuses matching terms and rejects conflicting names or parents. A parent outside the selection is detached. It rewrites known permalink and image strings, source home prefixes and wp-image classes. Check links, inline references, shortcodes and blocks manually before using the drafts. It does not migrate custom post types, options, roles, account secrets, plugin metadata, private post passwords, arbitrary block attributes or page builder templates.

Images are limited to local JPEG, PNG, WebP and GIF, up to 4 MiB each and 12 MiB combined. A bundle is limited to 32 MiB of JSON. Capture and application run in memory. Use a smaller selection for limited hosts. Trusted images only. Disable execution in uploads. Files can contain sensitive metadata and WordPress may create additional sizes.

On a handled failure the command attempts to remove only its own new objects. Plugins, process interruption and concurrent writes can interfere. The confirmation is marked started before writes to prevent a blind replay, then complete on success. A stopped import can leave objects behind. Restore the isolated baseline and investigate before retrying. The marker belongs to the operator and exact plan. A different mapping or operator requires independent duplicate review.

### Synthetic staging content

Add --masked to export. The exporter emits generated titles, body text, term labels and slugs, anonymous author ordinals, blank links and no source media. Numeric IDs and relationships survive for testing. Map those author ordinals to test users. This fixture mode never rewrites the source. It covers the selected graph only. It cannot anonymize a database, an unrelated ZIP, customer order history or a complete environment.

### Multisite

Network-activate the plugin on the disposable fixture. The standard dashboard, snapshot engine and regular restore commands remain single-site. A read-only map builder is available under Network Admin → Settings → SiteSkiff. Run from the network main site as a super administrator.

~~~sh
wp siteskiff content export --source-site=2 --file=/private/skiff/blog2.json --user=NETWORK_ADMIN
wp siteskiff content export --whole-network --masked --file=/private/skiff/network.json --user=NETWORK_ADMIN
~~~

For extraction, use source blog 2 as the mapping key. The target can be a single installation or a mapped site on another test network. Authors are shared network identities mapped explicitly to existing members of the target site. Uploads are resolved inside each switched blog and written through the destination upload API.

The whole-network option gathers eligible content from up to 50 active sites of the current network. Use a network destination, an explicit distinct home per source blog and member accounts valid for each affected target. Prepare the target sites separately. The command checks for duplicate mappings. It copies the supported content graph as drafts only. For full supported network replication use the separate [replica command](replica.md). The content command does not provision or clone a complete network, replicate its global tables, switch DNS, transfer network settings or install themes and plugins.

## Compare a WooCommerce rehearsal

Use two quiet, isolated, synthetic stores with matching IDs and a sufficiently recent WooCommerce release. Set the same random SITESKIFF_AUDIT_SECRET in both private execution environments, at least 32 characters. Never put the value in a command line, documentation or report. Capture requires manage_woocommerce. Compare on a lab installation with the private files available.

~~~sh
wp siteskiff orders capture --offline --file=/private/skiff/before.json --user=ADMIN
wp siteskiff orders capture --offline --file=/private/skiff/after.json --user=ADMIN
wp siteskiff orders compare --before=/private/skiff/before.json --after=/private/skiff/after.json --user=ADMIN
~~~

Use capture once on each side. Inspect the matches boolean and differences by ID. The comparator tracks order status, creation, change and payment timestamps, currency, totals, items, refunds, shipping, gateway and keyed transaction references. It also compares product and variation stock, parent IDs and keyed SKU references. There are no billing fields, customer addresses or order notes in the normal report. Treat all records as private. Pagination covers up to 50,000 records per group. Concurrent writers can invalidate the result. This is a read-only review, with no payment call, automatic merge or guarantee of exhaustive gateway or event history. Check HPOS synchronization and plugin-specific states separately.

## Elementor CSS and responsive comparison

On an isolated WordPress site with Elementor and its CLI installed, rebuild the CSS cache using the native [Elementor command](https://developers.elementor.com/docs/cli/flush-css/). This affects every Elementor document on that test site.

~~~sh
wp siteskiff elementor rebuild --offline --user=ADMIN
python3 tools/responsive.py http://127.0.0.1:8010/sample/ http://127.0.0.1:8020/sample/
~~~

Install recent Python Playwright with its Chromium browser and Pillow. You can supply --chromium with an existing browser path. Compare stable synthetic loopback pages with local fonts, images and CSS. The tool accepts only loopback HTTP(S) without credentials, query or fragment. Browser contexts permit same-origin GET requests only and block WebSockets. Keep the host independently isolated. The tool compares geometry, visibility and in-memory full-page pixel differences at 360, 768 and 1440 pixels, both directions. It exits nonzero for different geometry, horizontal overflow, or more than 0.5% of pixels changing beyond a channel tolerance of 16. It requires Elementor element markers. Review dynamic layouts and missing dependencies separately.

## Dashboard language

Switch via the header button or start with an Arabic WordPress user locale. Core labels and main statuses have Arabic translations. Technical identifiers, some diagnostics, CLI and provider strings remain English. Keyboard shortcuts in the navigation use normal links. Enter focuses the selected section. Native summaries support Enter and Space. Use Tab for controls and Shift+Tab to return.
