# Round 21 · Recovery and Google client setup

## RC-22 passed on the 0.20.0-alpha.1 recovery tool

The operator approved the exact private plan. The source was offline during recovery. A previously transported synthetic 0.17.0-alpha.2 package was opened from its encrypted copy and checked against the original. The destination ran an independent WordPress 7.2 core with 3,535 files, PHP 8.4.29 and MariaDB 11.8.9. No production traffic or DNS was switched.

- The [rebuild](rebuild.md) restored 90 files totaling 3,564,093 bytes, with no skipped files. All 84 source plugin files matched the source release. The remaining files included a theme, a must-use plugin and media.
- Twelve empty tables received 162 rows after exclusion of seven operational records. Apply took 9.903 seconds. The private HTTPS route used isolated credentials and salts with remote side effects disabled.
- We verified the homepage marker, translated links including serialized data, REST, identical PNG bytes, a form login and an authenticated dashboard. Three synthetic completed order posts totaled 750. This drill did not exercise a live checkout or HPOS.
- A private route switch through verified homepage took 630 ms. Reversing the route took 24 ms. Independent recovery of the empty tables and file quarantine took 195 ms. These are local measurements, not a public downtime estimate.
- All 12 original table definitions and empty counts matched. Replanning returned the same plan digest. Temporary databases, test database user, private router, files and credentials were removed. Neither hosted site's content was restored over.

## RC-12 preparation in 0.21.0-alpha.1

[Web client import](drive.md) is opt-in. Local HTTPS WordPress trials at 360 px in Arabic and English used a synthetic Web client with no provider traffic. A wrong callback was rejected, a matching client persisted in encrypted state, and local removal returned the upload form. The fixture secret was absent from rendered HTML and plaintext on-disk state. Provider tests use doubles.

## Release decision

22 of 25 acceptance checks have evidence across rounds. Live Drive authorization, renewal, scheduled delivery, verified retrieval, quota handling and revocation remain open. Human screen-reader sessions in both languages and an independent security assessment with retesting remain required. Re-run relevant gates against the final candidate before a stable release.
