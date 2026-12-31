# Direct transfer lab

Test with two single-site WordPress installations, synthetic data, valid HTTPS and matching SiteSkiff versions. Both operators need export, import, manage_options, install_plugins and install_themes. The destination needs PHP cURL multi, DNS A/AAAA lookup, IPv4 connectivity, enough private disk space and an empty inbox. The source must accept public HTTPS POST requests on port 443 to its standard WordPress admin-ajax.php endpoint. Standard ASCII hostnames and simple WordPress subdirectories are supported. Loopback, custom ports, redirects, proxies, IP literals and custom admin routes are unsupported. Respect host policies. Use file transfer if outbound HTTP is blocked.

1. Finish [a portable package](portable.md) on the old site. Review its scope and exclusions before pairing. Open **Tools → SiteSkiff → Direct transfer**. Enter the new site's exact WordPress address and create the invitation. Keep the original package in place. Never send codes to an AI, issue tracker or public chat.
2. On the destination, type the old WordPress address independently and paste the invitation. The receiver checks both addresses before making a request. The source accepts one claimant per code. Reloading after a lost claim response can require revocation and a fresh invitation.
3. Refresh on the source. Compare the two fingerprints through an independent channel. Approve only a match. Confirm the pull on the destination within the initial ten-minute window. Either party can stop access. Only the destination handles archive bytes.
4. Keep the receiving tab open. Pause after a batch or reopen the panel and resume. The receiver validates the complete file and then inspects it. Check **Import a backup** for the actual inspection result. Delivery proves receipt only. [Applying content](restore.md) is a separate isolated CLI operation.
5. If blocked, disconnect and revoke at source. Download the original .ssk.zip and select the exact same file in Import. The browser rechecks the acknowledged prefix before continuing. Manual continuation needs a host accepting 1 MiB form uploads plus overhead. After a mismatch remove the failed private copy first. If closure is only local, revoke manually on the source.

## Contract and limits

A site-wide source slot binds one random grant to one owner, destination, package ID, byte length and SHA-256 digest. Source credentials are stored as hashes. The receiving account has a separate private slot with a temporary bearer token. The ten-minute invitation is replaced on approval by a two-hour read grant. Access checks run on every request. Expired credentials are rejected on use. Closing removes credential fields. The next status or cleanup pass purges closed state after one day. Deactivate only after revocation.

Destination HTTPS requests pin a fresh validated public IPv4 answer to the domain with certificate verification. Up to three cURL requests run concurrently. Immutable reads share the session and package locks. Revocation, expiration cleanup and archive changes still require exclusive access. If a revoke request reports busy, pause the receiver and retry revocation until the status confirms closure. Busy or slow batches reduce the window to one. Transient failures have up to three automatic retries with jitter. Failed authentication is throttled by source IP. Private networks and server-side proxies require manual transfer.

The only data command accepts a numeric 1 MiB block index. Each response includes its ordinal, SHA-256 and base64 bytes. The receiver checks each part before syncing bytes, receipt and checkpoint in that order. A killed worker may leave an uncommitted tail, truncated at the next write. A final digest mismatch prevents inspection. Inbox receipts share inbox retention. Existing uploads without transfer fields keep their original behavior. Initial hashing, final validation and inspection each require sufficient request time. Large archives and real hosting concurrency still need testing.

Run **wp siteskiff transfer-status --user=ADMIN** on either site for read-only JSON. Status includes private addresses and digests but no bearer token. Keep output private. Automation cannot pair, approve or apply content through this command.

## Recheck a delivery on the receiving site

After Import shows a successful inspection, use the same administrator on the receiving installation. Run the check before preparing a restore or removing the package.

~~~sh
wp siteskiff transfer-audit --user=ADMIN
~~~

This command rereads the private inbox and the ordered receipt log under a shared lock. Runtime scales with the package size. It reports only verified, parts and bytes. A shared read can temporarily block a writer. Retry busy after the active job finishes. A manual upload, an incomplete transfer or an inbox already in recovery cannot pass this check. If a completed delivery fails verification, retain the independent source, halt recovery and investigate privately.

The receipt log and expected digest are local evidence. This check cannot authenticate a compromised source or host. It never authorizes restore. See [the shared hosting exercise](hosting-lab.md).

## Shared hosting

Check **Shared hosting** on the receiver to wait three seconds between successful batches. This choice applies to the open page. Recheck it after a reload. Pause during the wait prevents another batch. The last batch has no extra delay. This is optional and does not change grant lifetime, TLS, request validation or the default transfer rate.

On a refusal, stop and check the source and hosting policy. The option cannot authorize a request and never automatically retries an explicit refusal. If access is restricted, use the supported manual transfer instead.
