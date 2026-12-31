# Shared hosting exercise • 2026-12-31

## Scope

Two disposable single-site WordPress 7.2 installations on one shared hosting account and physical host, with different databases, public DNS and HTTPS. WP-CLI used PHP 8.5.14. No customer archive, credentials, raw logs or installation identifiers are distributed. The environment was designated for testing. The default production guard remained enabled on both original installations.

Independent file and SQL baselines were taken before activation and checked on the hosting account. The host disabled process creation in PHP. The standard WP-CLI database export failed, so the host database client produced the baseline. The plugin database stream used mysqli successfully. Local snapshots on the same account do not cover loss of the host.

## Measurements

|Exercise|Observed result|
|---|---|
|Original installation and compatibility|0.14.0-alpha.1 activated on both sites. Each had 19 eligible tables.|
|Small package|7,531,363 bytes, 8 parts. The worker exited after receiving a batch but before saving it. A fresh worker resumed at the first committed MiB. The digest, ledger and inspection matched.|
|Revocation|A separate approved pairing was revoked at source. The next pull was refused and the receiver closed locally.|
|Local schedule|Due events were dispatched through WP-CLI. The file snapshot ran across two invocations. The 69,918,219-byte file snapshot and 188,978-byte database export both passed a fresh digest read. Pin and unpin worked. The two temporary schedules were disabled afterwards.|
|Components and history|83 Quick ZIP entries checked against their manifest. Two filtered captures held 82 and 77 files. The second generation reused 77 frames. Private reconstruction returned 77 files and 152,256 bytes.|
|Encryption|Native Sodium was absent by default. A one-process PHP invocation with the host's Sodium module sealed the small package to 7,531,641 bytes, decrypted it byte-for-byte and unlocked an encrypted inbox copy. No persistent extension changes.|
|Larger package on the intermediate build|6,039 files, 149,754,098 source bytes and 19 tables with 208 rows. The package contained 70,137,049 bytes. Fourteen hidden or invalid paths and one private or generated path were skipped.|
|Larger delivery|The unpaced run stopped after 24 parts with a blocked response. The exact cause was undetermined. A later manual pull continued with part 25. Three seconds of spacing between subsequent batches allowed completion at 67 parts. No TLS or address checks were relaxed.|
|Receiving audit|The CLI refused an unfinished inbox. The final build returned verified, 67 parts and 70,137,049 bytes. An unauthenticated CLI call was denied. The simulated UI clock covered default, paced, paused and blocked paths.|
|Inspection|Core versions matched. The report flagged five unsupported values. These require scope review. A private staging installation restarted an inbox import from 5 MiB, inspected the entire package and prepared eight core content tables, eight rows and one eligible image. The plan included no URL substitutions.|
|Admin UI|The English and Arabic server-rendered views included the correct direction, build label, pacing control, host panel and progress indicator. WP-CLI admin context emitted WordPress menu initialization warnings. This exercise did not include a physical screen reader session.|

The final plugin build is 0.17.0-alpha.2. The large transfer used real cURL and a CLI driver to space batches. The final browser control implements that optional delay. This was not a timed browser throughput benchmark. All file groups were selected, subject to the portable format's documented [exclusions](portable.md).

## Release boundaries

Shared-host transfer evidence does not qualify as an independent second host. The Google transport tests used fixtures. The real provider grant, quota, recovery and disconnect sequence still requires a separate authorized test account. Isolated selective recovery does not certify a bare-host rebuild. Keep the screen-reader and independent security reviews open until external evidence is recorded.

## Selective recovery on the isolated destination

A private copy of the receiving site's core and final plugin used a new dedicated database, separate uploads and private storage. Mail and scheduling were disabled. No restore was applied to either original WordPress installation. The receiving fixture used eight core content tables with eight total rows and one dated PNG.

1. A loopback listener could not be reached from the hosting shell. After the switch, the health gate failed and the journal recorded automatic reversal. Independent hashes of the eight content tables, users and selected site options matched the baseline. The added image was absent.
2. A fresh plan used a temporary HTTPS path accepting signed test probes only. An unsigned request returned HTTP 403. The switch completed, with the front page, REST index, login form and actual image all returning successful checks. The restored image digest matched the source, content changed, and users and selected site settings stayed unchanged. Explicit rollback then restored the baseline hashes and removed the image.

The login test checked the form, not an authenticated login. This small fixture did not exercise URL rewrite matches, a full-site recovery, a store or a new independent host. For the original plugin tests run the PHP fixture suite. For the transfer control run node --test tests/peer-ui.cjs. No hosting access is required for those tests.
