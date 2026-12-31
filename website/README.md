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

## Deploy on Vercel

Import Bashar-Omar/siteskiff from GitHub, keep the root directory at the repository root and select Other if prompted. Use the checked-in [Vercel configuration](../vercel.json). No secrets, database or external fonts are required. The build runs Python, creates an installation ZIP from the plugin directory and publishes only website/dist. Review the deployment before connecting a domain.

The public download follows the plugin code on the deployed commit. This is an alpha convenience build. When plugin code changes, review version and compatibility in the same PR. Download the matching SHA-256 file from Docs. Repackaging a directory with a different ZIP tool may change the archive digest while preserving individual files.

## Maintain

- Update both languages together in content.py for instructions, pages.py for markup and labels.
- Keep the public recipe format aligned with siteskiff/jobs.js and the portable planner. An empty group list cannot be imported. Database tables are resolved separately in WordPress.
- Keep font license text with the self-hosted Manrope and Beiruti fonts. The artwork is an original generated illustration. Its provenance sidecars are development files.
- See [product intent](PRODUCT.md) and [design tokens](DESIGN.md). Scripts, working files, private review artifacts and the project pack stay outside the public output.
- Review the alpha warning, empty and partial selections, navigation by keyboard, text direction, docs search, command copying, and the contents of the downloaded ZIP before publishing.

## Tested on 2026-12-31

Chromium exercised four pages at 15 widths from 320 to 1920 px, navigation, bilingual hash links, download contents, recipe export, empty search and command copy. A disposable WordPress 7.2 installation loaded a website-generated theme selection after installing the website ZIP. Safari, physical mobile devices, native screen readers and Vercel infrastructure remain unverified.
