# SiteSkiff website

The English landing page, its Arabic equivalent and both guides share one static build. The website never connects to a WordPress installation. Sample size estimates describe an imaginary site. A saved recipe contains the selected group names only.

## Build locally

Use Python 3.10+ from the repository root. No third-party modules are needed.

```sh
python3 website/build.py
python3 website/check.py
python3 -m http.server --bind 127.0.0.1 --directory website/dist 8000
```

Open http://127.0.0.1:8000/ and follow the language switch. The generated pages also work as local files. Clipboard access depends on browser permissions.

## Interactive demo

Open [English](http://127.0.0.1:8000/index.html#demo) or [العربية](http://127.0.0.1:8000/ar.html#demo) after starting the local server.

1. Pick at least one file group. Database tables are included in a portable package. Save recipe exports the real group selection in a small JSON file. All sizes and filenames in the simulator are examples.
2. Start the backup, then approve the matching sample fingerprints or simulate a manual upload. Disconnect and resume a transfer, or revoke the direct invitation and pair again.
3. Inspect the example destination. Try images alone or content alone and compare counts. Review the plan and explicitly approve. Simulate a failed health check for automatic rollback, or undo a successful run.
4. Reset starts a fresh run. Browser session storage keeps the fictional selection and progress across reloads and language changes within the tab. Work pauses on reload. Pending confirmation is cleared. With storage disabled or on local file URLs, state may be lost on navigation.

The state machine in assets/demo-model.js accepts only known actions. assets/demo.js owns rendering, timers, focus and session storage. No credentials, user file input, remote API, database or live jobs are involved. The alpha plugin still requires WP-CLI to switch supported data in an isolated test environment. The simulation does not validate a real backup.

Run the regression suite with Node 20+ from the repository root.

```sh
node --test website/tests/demo.test.cjs
```

## Deploy on Vercel

Import Bashar-Omar/siteskiff from GitHub, keep the root directory at the repository root and select Other if prompted. Use the checked-in [Vercel configuration](../vercel.json). No secrets, database or external fonts are required. The build runs Python, creates an installation ZIP from the plugin directory and publishes only website/dist. Review the deployment before connecting a domain.

The public download follows the plugin code on the deployed commit. This is an alpha convenience build. When plugin code changes, review version and compatibility in the same PR. Download the matching SHA-256 file from Docs. Repackaging a directory with a different ZIP tool may change the archive digest while preserving individual files.

## Maintain

- Update both languages together in content.py for instructions, pages.py for the shell, landing.py for the product page and demo.py for the static demo controls. Keep browser labels bilingual.
- Keep the public recipe format aligned with siteskiff/jobs.js and the portable planner. An empty group list cannot be imported. Database tables are resolved separately in WordPress.
- Keep font license text with the self-hosted Manrope, Beiruti and Public Sans fonts. The artwork is an original generated illustration. Its provenance sidecars are development files.
- See [product intent](PRODUCT.md) and [design tokens](DESIGN.md). Scripts, working files, private review artifacts and the project pack stay outside the public output.
- Review the alpha warning, empty and partial selections, navigation by keyboard, text direction, docs search, command copying, and the contents of the downloaded ZIP before publishing.

## Round 16 checks

Model tests cover invalid choices, both transports, interruption, revocation, session recovery, loss of approval and manual and automatic rollback. Browser rehearsal covered a direct transfer interrupted in English and resumed in Arabic, an images-only failure and a successful combined retry. The launch gates still require independent plugin evidence.

## Previous website baseline on 2026-12-31

Chromium exercised four pages at 15 widths from 320 to 1920 px, navigation, bilingual hash links, download contents, recipe export, empty search and command copy. A disposable WordPress 7.2 installation loaded a website-generated theme selection after installing the website ZIP. Safari, physical mobile devices, native screen readers and Vercel infrastructure remain unverified.
