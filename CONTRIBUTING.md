# Contributing

One reviewed change per behavior. Describe the user case, failure mode, accepted trade-off, tests, affected formats and recovery plan. Include synthetic fixtures only. Disclose substantial AI help and verify licenses. Use a feature branch and a pull request. Credit actual co-authors with their consent. Keep screenshots anonymous. Run python3 tools/test_verifier.py and smoke-test a ZIP in a disposable WordPress install. For security issues follow SECURITY.md.

## Local checks

Use a clean checkout with PHP 8.2+ on 64-bit Linux, Python 3.10+ and Node.js. The fixture writes about 50 MiB plus transient test files. The PHP test refuses to overwrite an existing fixture.ssk.

```sh
find siteskiff tests -name '*.php' -print0 | xargs -0 -n1 php -l
node --check siteskiff/jobs.js
php tests/catalog.php
php -d memory_limit=32M tests/engine.php fixture.ssk
python3 tools/test_snapshot.py
python3 tools/test_verifier.py
```

Remove the generated synthetic fixture after the test. No site credentials are needed. Report PHP version, memory limit and storage type when a capture test fails. Keep the main branch releasable and remove merged short-lived branches. A change to the binary format requires reader and writer tests in the same PR.

## Database fixture

Use an isolated MariaDB 11.8 instance on loopback with an empty ssk_test database, the mysqli extension and a disposable root account. Configure SSK_TEST_PORT and SSK_TEST_PASSWORD in the test environment. The test creates randomly named tables, performs a concurrent insert, checks DDL blocking and disconnects its own reader. The output contains synthetic rows. Remove fixture.ssdb after testing.

```sh
php tests/database.php fixture.ssdb
python3 tools/test_database.py
```

## Portable package tests

Use PHP ZipArchive and a clean working directory. The portable fixture uses synthetic data and needs no database. Remove both generated fixture ZIPs after the test. Include changes to the Python reader with any format change.

```sh
php -d memory_limit=32M tests/portable.php
python3 tools/test_portable.py
```

After the portable fixtures, run php tests/import.php and node --check siteskiff/import.js. Exercise a paused transfer and a malformed package on a disposable site before changing the inbox protocol.

The restore suite requires the same isolated ssk_test schema as the database fixture. Run php tests/restore.php to create and reverse disposable shadow tables. Also run php tests/schedule.php and python3 tools/test_batch.py. Keep the standalone emergency runner and restore guide aligned with the installed release.
