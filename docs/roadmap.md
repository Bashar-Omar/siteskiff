# Roadmap

|Milestone|State|Exit condition|
|---|---|---|
|R0 Component ZIP|Available in alpha|Install, select, download, reject invalid requests and check the inventory|
|R1 Resumable file snapshots|Single-host alpha|Subfolder picker, local media audit, cleanup, two-worker and CLI checks implemented. Wider hosting and screen-reader testing remain|
|R2 Portable site capture|Single-site alpha|Combined local package, inventory, offline verification, comparison, recipes and CLI planning available. Large-host testing remains|
|R3 Restore|Selective CLI lab|Quarantine, preview, tested target recovery point, domain rewrite and failure drills|
|R4 Direct transfer|[Peer lab](transfer.md)|Expiring read-only pairing, resumable pull and independent destination approval|
|R5 Scheduling and Drive|[Encrypted Drive adapter](drive.md) with local schedules|[Live OAuth, preflight quota checks and recovery passed](round-22.md) on one test account. Remote retention remains manual|
|R6 Advanced workflows|File history, drills, update guard, storage adapters and read-only MCP in the lab|Incrementals, store and multisite compatibility, opt-in agent tools|

Contributions welcome. Start with a small reproducible failure case. Keep real backups, credentials and customer data out of issues and pull requests. Prefer one narrowly scoped branch and one reviewed pull request. Only main is long-lived.

The [compatibility lab](lab.md) adds draft transfers, masking, subsite extraction, store difference reporting, Elementor integration and an Arabic dashboard. The [resumable site and network replica](replica.md) runs in a private WP-CLI workspace with a separate local database. Public cutover is out of scope. Tests with doubles require independent verification against dedicated provider and extension installations.
