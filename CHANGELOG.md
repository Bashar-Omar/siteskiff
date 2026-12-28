# Changelog

## 0.3.0-alpha.1 • 2026-12-28

- Fixed false source changes across virtual workers and rejected stale progress updates. Added directory replay checks and source-to-frame verification.
- Added a folder picker, local attachment audit, cleanup via WP-Cron and live phase announcements.
- Added selected InnoDB tables via admin and WP-CLI, SSDB1 validation and a disposable MariaDB integration suite.
- Database exports run in one session, separately from file snapshots. Encryption and site restore remain open.

## 0.2.0-alpha.1 • 2026-12-28

- Added a private checkpointed file inventory, per-frame checks and authenticated range downloads.
- Added month folders, child theme prompts, file filters, host diagnostics and a redacted report.
- Added an independent Python verifier and ZIP converter, plus tests for recovery, mutation and invalid data.
- Retained Quick ZIP for small components. No database or site restore yet.
- Known limitation: a two-worker Playground test reported a source change. Use a stable local filesystem.

## 0.1.0-alpha.1 • 2026-12-28

- Introduced the Tools screen and local component ZIP with a SHA-256 inventory.
- Added an offline Python verifier and four synthetic tests.
- Tested one mixed download in WordPress Playground 7.2 with PHP 8.3 and three rejected requests.
- Known limitations include synchronous memory usage, skip counts without individual reasons, English-only source UI until translation files are built, and no restore support.
