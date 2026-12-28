# Changelog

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
