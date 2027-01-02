# Round 22 · Google Drive trial and WordPress workspace

## Drive acceptance (RC-12)

A dedicated user authorized a Web client on the hosted 0.21.0-alpha.1 installation. The live trial renewed that grant and checked the returned account binding. The 0.22.0-alpha.1 dashboard changes do not change the archive protocol.

|Exercise|Result|
|---|---|
|Scheduled files|A WordPress schedule was armed for the next test slot. WP-Cron and operator-assisted CLI ticks drove processing. The local file stream was 75,457,921 bytes. Its sealed copy was 75,459,543 bytes. The trial schedule and automatic delivery are off after the trial.|
|Resumption|A checkpoint was marked for re-probing after a confirmed partial upload. The existing session queried the server and completed a single object. This exercised acknowledgement recovery without disconnecting the hosting network.|
|Verification|The plugin checked the expected parent, size and SHA-256. The four folder levels were created. The root was independently matched in Drive. Range reads retrieved the full object. The sealed digest matched, then the recovered plaintext matched the scheduled source byte for byte.|
|Portable inbox|The separate 191,839-byte fixture included 88 plugin files and one test-site table. The 191,970-byte sealed item was received in the private inbox, decrypted, compared and inspected. No site content was overwritten.|
|Capacity|The production preflight rejected a virtual object one byte larger than the live provider limit. The existing encrypted file stayed intact. No storage was filled. Provider-side quota errors remain covered by a test double.|
|Revocation|Google accepted the request and refused a subsequent refresh. The operator cleared the grant, retained the encrypted client for new consent and confirmed an empty queue. The two matched trial objects were moved to Drive trash. Temporary local files and the trial key were removed.|

This is one end-to-end test account, not a throughput guarantee or proof of autonomous uptime. Verify each host's cron and private storage before relying on scheduled delivery. The timing and account state are deliberately omitted.

## WordPress workspace

Open **SiteSkiff** in the main sidebar. The overview reads local schedule receipts, active export state and environment checks. Its meter counts prerequisites for seven workflows. It does not measure backup success or release readiness. The 28-day strip measures retained scheduled copies only. Drive status is local and does not poll the provider.

**Backups** separates combined packages, file snapshots and database exports. **Import**, **Transfer**, **Google Drive**, **Schedules**, **History** and **System** have independent, capability-checked routes. Changing language stays on the current route. Multisite still exposes only the opt-in network route planner. The OAuth callback remains admin-post.php.

The active plugin uses the native information dialog for its installed version. The author link points to the repository owner's profile. No directory listing, remote install, automatic updater, ratings or install counts are implied. Fonts and artwork ship locally. The two variable fonts include their OFL license.

## Release decision

23 of 25 gates have cumulative evidence. RC-24 needs a human screen-reader session in Arabic and English. RC-25 needs independent review and retesting of critical findings. The release remains an alpha. Repeat affected exercises against the release candidate.

[WordPress headers](https://developer.wordpress.org/plugins/plugin-basics/header-requirements/) · [Menus](https://developer.wordpress.org/reference/functions/add_menu_page/) · [Plugin information](https://developer.wordpress.org/reference/hooks/plugins_api/) · [Drive transfers](https://developers.google.com/workspace/drive/api/guides/manage-uploads) · [Dashboard reference](https://github.com/Leonxlnx/taste-skill)
