# Round 23 · candidate review kit

Build 0.23.0-alpha.1 remains an isolated-site alpha. The score is 23 of 25 acceptance checks (92%). It tracks evidence across rounds, not production reliability. No archive format changes or migrations. The extension still requires an independently tested fallback.

## Accessible operation (RC-24, open)

- The live status exists before a job starts and survives its removal. Changes to phase and measured quarter milestones are announced separately from per-request counts. Pause waits for the current step. Focus follows the next action only while the operator is still in the flow.
- Pairing puts keyboard focus on a copy button instead of automatically reading a bearer code. Manual selection remains possible if clipboard permission is denied. Clear your clipboard after use.
- The installed-build dialog uses core navigation, a local banner, two actual lab screenshots and bilingual content. WordPress supplies its own tab labels and metadata language.

Automated exercise on disposable HTTPS WordPress with Chromium, in English and Arabic, covered 360 and 800 px information views, image loading, Space to select SiteSkiff, Enter to start, Pause, Continue, download response, Discard and invalid ZIP inspection. The status tree exposed rejection and focus returned to the file input after clearing. Both flows passed. This checks browser semantics only.

**Human task.** Use a real screen reader with English and Arabic voices and no mouse. Use the same account on an isolated test site. With an empty job slot select a sample component, start, pause, continue and discard only that test job. With an empty import inbox upload an ordinary synthetic ZIP containing only a text file, inspect, record the rejection and remove the fixture. Repeat after switching the workspace language. Record versions, actual speech, focus sequence, unexpected disclosure, failures and retest results per language. Never supply a recording of credentials or an archive. Require understandable feedback and completion without lost focus or unexpected secrets.

## Independent review (RC-25, open)

The four signed-in AJAX handlers check their respective capabilities, transport requirements and a body-bound nonce before processing scalar command fields. File parts use a separate upload channel. Private responses specify no-store, nosniff and no referrer. The public peer exchange has its own authorization protocol. This work does not replace host isolation or log redaction.

Run tests/workspace.php via WP-CLI as the fixture administrator on a disposable site. It loads tests/admin-request.php for four positive and 28 negative policy cases with real WordPress nonces. See [security constraints](../SECURITY.md). Independent reviewer scope includes the full plugin, recovery tools, hosting assumptions, private storage and isolation, export/import permissions, restore and rollback, pairing, OAuth, cryptographic library integration, queues and cleanup. Use synthetic fixtures, no live credentials and no external targets. Return a private report pinned to the reviewed commit, with role, date, exclusions, impact, severity, remediation, critical fix retests and residual risk. Review subsequent changes before promotion.

## WordPress.org distribution is separate

The included readme describes the lab, including optional services. Do not submit the alpha. For a stable directory build, obtain the author's WordPress.org login for Contributors, verify redistribution rights and compatibility, align the slug, headers and stable tag, remove the GitHub Update URI and local information adapter in favor of core directory metadata, and run Plugin Check again. Investigate every finding, including filesystem checks for private binary streams and atomic operations. Avoid replacing private storage with public uploads or silencing checks in bulk. Validate the readme, document the tooling, test the exact ZIP on a clean installation and resolve review feedback before publishing. Keep repository development separate from the SVN release tree.
