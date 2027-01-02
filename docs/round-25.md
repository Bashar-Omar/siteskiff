# Round 25 · independent checks of the directory build

**0.25.0-alpha.1 remains an isolated test build.** The release ledger still has evidence for 23 of 25 gates. No production release, submission, reserved slug, human screen-reader result or independent security assessment is implied.

## Reproducible reports

| WordPress 7.2 · Plugin Check 2.2.0 | Errors | Warnings |
|---|---:|---:|
| [Round 24 directory profile](round-24.md), plugin_repo | 10 | 7 |
| Round 25 directory profile, plugin_repo | 0 | 0 |
| Round 25 directory profile, default CLI | 0 | 0 |
| Diagnostic copy with every PHPCS annotation removed, default CLI | 8 | 6 |

One of the six warnings is specific to the broader check. In the original category, the two duplicate writes and media queries were consolidated and empty directory deletion now uses core on WordPress. **Eight native-operation findings and five warnings remain subject to review** in that category. The default check additionally identifies a report key as a post query parameter. Each exact code is annotated at the operation with a reason. No global rule or file exclusions are used. The GitHub profile still produces the expected Update URI finding and must never be submitted.

Use Python 3.10+ on a clean checkout. Keep the output private. The directory package removes the GitHub update header and local plugin information adapter. The diagnostic copy is for analysis only.

```sh
umask 077
python3 website/build.py
python3 website/check.py
private=$(mktemp -d)
python3 tools/directory.py "$private/dir"
python3 tools/directory_audit.py prepare "$private"/dir/*.zip "$private/audit"
```

Use a fresh local WordPress test installation with the database ssk25dir, WP_ENVIRONMENT_TYPE local, HTTP blocked, updates disabled, an empty media library and the operator admin. Run each ZIP on an isolated fixture. Point PCP at the absolute path of Plugin Check 2.2.0 cli.php. Keep the two scans on identical PHP and WordPress versions. Save unmodified CLI stdout including the success message.

```sh
wp plugin install "$private"/dir/*.zip --activate
wp eval-file tests/directory.php --user=operator
for mode in key range full head
do
    wp eval-file tests/downloads.php "$mode" --user=operator
done
wp --require="$PCP" plugin check siteskiff --categories=plugin_repo --format=json > "$private/repo.log"
wp --require="$PCP" plugin check siteskiff --format=json > "$private/normal.log"
# On a second disposable installation or after resetting the local fixture
wp plugin install "$private/audit/diagnostic-only.zip" --activate
wp --require="$PCP" plugin check siteskiff --format=json > "$private/raw.log"
python3 tools/directory_audit.py compare "$private/audit/exceptions.csv" "$private/raw.log" "$private/normal.log"
```

The audit fails on unexpected output, missing diagnostics, stale annotations or a changed path, line, rule code or occurrence count. It compares reports, not the correctness of each justification. Review the registered lines in the final source. See the [Plugin Check FAQ](https://wordpress.org/plugins/plugin-check/#faq) and [directory guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/).

## Review decisions

- **LocalFiles and StreamWriter.** A private directory needs restrictive permissions at creation. A locked, seekable stream allows exclusive creation, append checkpoints, bounded writes, short-write detection and exact close semantics. Publication requires same-device rename without a delete or copy fallback. Mutating opens now verify file type, inode, device and link count before truncation. This does not protect a directory controlled by another process running as the same OS user.
- **Recovery and downloads.** SSX and the vault share a bounded writer. Keep tools/ssx.php, siteskiff/src/StreamWriter.php and siteskiff/src/Crypto/Envelope.php together. Remove the old output exceptions by writing binary responses to a stream and checking the exact downloaded bytes. The archive, key and checkpoint formats are unchanged.
- **Database.** Dedicated connections keep consistent unbuffered snapshots off the global WordPress session. The replica CLI restores the previous driver reporting mode in finally. A fresh, prepared attachment page accounts for absent or duplicate metadata. The media browser and replica use different trash policies. No cached page can certify present filesystem state.
- **Transport.** TLS validation, public address pinning and redirect policy apply to each WordPress Requests handle. Peer messages cannot use a browser nonce. They require a known verb, exact field set, canonical target and an invite or scoped grant, checked under the source lock. Approval remains separate. Drive checks administrator capabilities and consumes session-bound OAuth state before exchanging a code. The read-only panel selector accepts four keys and grants no permissions.
- **Report compatibility.** The exclude field belongs to the export review JSONL schema. It is never sent to a post query.

## Pending publication work

Have a human test both languages with an actual screen reader. Have an independent WordPress security reviewer assess all covered entry points and these exceptions. Retest remediations. Confirm the publisher's WordPress.org login, asset provenance and accepted scope. Only then cut a stable version, align headers and readme, validate the final ZIP, repeat both passes and request manual review. Keep GitHub release metadata and private audit evidence out of the submitted archive.
