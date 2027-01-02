# Round 24 · WordPress.org preparation

Version 0.24.0-alpha.1 remains a private-lab build. No archive, checkpoint, key or database schema migration is required. Keep an independent backup. The [prior review kit](round-23.md) still defines the human screen-reader and independent security gates. Coverage remains 23 of 25.

## Reproduce the static check

Use two clean disposable WordPress installs. Build from a fresh checkout with Python 3.10+ and place the second archive outside the checkout. Do not serve or distribute the preflight archive. Its directory slug and update origin are unconfirmed.

```sh
python3 website/build.py
python3 website/check.py
private=$(mktemp -d)
python3 tools/directory.py "$private"
python3 tests/peer-transport.py /path/to/disposable/wordpress
```

For each profile, install the ZIP on its own offline lab with updates disabled. Run Plugin Check 2.2.0 using the same scope, without exclusions. Save both stdout and stderr. The CLI emits per-file results. Count every finding, including repeats on one line.

```sh
wp --require=/path/to/plugin-check/cli.php plugin check siteskiff --categories=plugin_repo --format=json
```

| Profile | Errors | Warnings |
|---|---:|---:|
| 0.23.0-alpha.1 lab baseline | 157 | 130 |
| 0.24.0-alpha.1 GitHub lab | 11 | 7 |
| 0.24.0-alpha.1 directory preflight | 10 | 7 |

Local WordPress 7.2 and PHP 8.4. The GitHub profile intentionally retains Update URI and the local View details adapter. The directory builder checks every source byte against the lab ZIP, removes that header and adapter plus its stylesheet and two screenshots, and retains Open SiteSkiff. Neither profile is cleared for submission. Counts describe this category only. Consolidating repeated operations reduces the number of findings without necessarily removing their underlying risks.

## Remaining review decisions

| Findings in the directory profile | Control and outstanding decision |
|---|---|
| 6 private filesystem calls | LocalFiles needs exclusive creation, locks, bounded streams, same-device rename and empty-only directory removal. Direct core transport handles chmod and single-file deletion. Review platform permissions, atomicity and cleanup on each supported filesystem. |
| 1 envelope writer | The standalone offline reader and WordPress share a bounded stream codec. Verify complete writes and recipient recovery before changing the I/O contract. |
| 2 database calls | Connection opens a separate session for unbuffered snapshots and sandbox replicas. Replica temporarily requires strict driver reporting and restores it in finally. Confirm isolation and scope with reviewers. |
| 1 cURL option hook | WordPress Requests handles parallel I/O. Per-handle TLS, proxy, redirect and validated IP restrictions must survive any replacement. Re-run a paired-host drill on this revision. |
| 3 nonce warnings | Read-only panel navigation, single-use OAuth state and independent peer authentication have different trust boundaries. Review all three. Management AJAX actions require a signed-in authorized POST with a body nonce. |
| 4 query warnings | Two fresh keyset queries inspect attachments during inventory and clone checks. Caching can mask changes. Recheck prepared identifiers, result bounds and freshness requirements. |

No blanket ignores or check exclusions. Resolve the remaining diagnostics or obtain explicit review guidance on equivalent controls before submission. Confirm the actual contributor account, slug, asset licensing, stable release metadata, supported runtimes and final readme. Re-test the exact candidate including the full applicable checks and manual review, then submit separately.

## Verification scope

Local tests covered EN and AR panel rendering, denied admin requests, malformed uploads, media pagination entry, local filesystem transport, resumption, portable packages, offline verification, encrypted envelopes, scheduled policy, transaction isolation, interrupted reads, selective rollback and replica mapping. The loopback TLS test uses the installed Requests library and an ephemeral test certificate. It checks the production pin before remapping only the local port. It bypasses public DNS selection in the fixture and cannot certify live connectivity. No new provider consent, full production restore, human accessibility result or independent security assessment is claimed.

## Additional scope

The default CLI check also reported a filter override in the sandbox content export and an exclusion parameter in Portable/Review. The exporter now respects site visibility filters and rejects substitutions, repeated IDs, unsupported post types or statuses and missing requested IDs. A whole-site selection in this optional content tool means the posts visible with the site's filters active. Review the inventory before proceeding. The separate file and table engines are unchanged by these post query rules.

The exclusion parameter belongs to the private review report format. It is a serialized field, never an argument to a post query. Preserve compatibility and provide that context to reviewers. Run the broader CLI check separately from the category comparison above.
