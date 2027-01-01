#!/usr/bin/env bash
# Sourced by the minimum-version lab after an isolated synthetic capture.
# This fixture never accepts an operator archive or database name.
test "$GITHUB_ACTIONS" = true && test -z "$STORE_MODE" || exit 1
test -d "$work/source" && test -f "$work/private/backup.zip"
cold="$work/private"
mkdir -m700 "$cold/core"
cp -r "$site/wp-admin" "$site/wp-includes" "$cold/core/"
for path in "$site/"*.php; do
  case "$path" in */wp-config.php) continue ;; esac
  cp "$path" "$cold/core/"
done
export SSK_REBUILD_USER=skiff_rebuild
SSK_REBUILD_PASSWORD=$(openssl rand -hex 24)
export SSK_REBUILD_PASSWORD
sql <<SQL
CREATE DATABASE ssk_restore_ci CHARACTER SET utf8mb4;
CREATE USER 'skiff_rebuild'@'%' IDENTIFIED BY '$SSK_REBUILD_PASSWORD';
GRANT SELECT, INSERT, TRIGGER ON ssk_restore_ci.* TO 'skiff_rebuild'@'%';
SQL
for table in $(sql --skip-column-names -e 'SHOW TABLES IN ssk_source'); do
  [[ $table =~ ^wp_[a-z_]+$ ]]
  sql -e "SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'; CREATE TABLE ssk_restore_ci.$table LIKE ssk_source.$table"
done
archive=$(sha256sum "$cold/backup.zip" | cut -d ' ' -f1)
cold_run() { php tools/rebuild.php "$1" "$cold" "$archive" ssk_restore_ci 3307 wp_ http://restored.test "${@:2}"; }
cold_run plan >"$cold/review.json"
fixture=$(python3 - "$cold/review.json" <<'PY'
import sys,json
result=json.load(open(sys.argv[1]))
assert result['tables']==12 and result['files']['content']['bytes']>=1500000
assert result['url']=='http://restored.test' and result['phase']=='planned'
print(result['plan'])
PY
)
if cold_run apply invalid --offline; then exit 1; fi
test ! -e "$cold/pending"
test "$(sql -N -e 'SELECT COUNT(*) FROM ssk_restore_ci.wp_options')" = 0
# Only generated data in this runner. Never use this fixture logic for a real approval.
cold_run apply "$fixture" --offline >"$cold/receipt.json"
test ! -e "$cold/ready/public/wp-config.php"
test "$(sql -N -e "SELECT option_value FROM ssk_restore_ci.wp_options WHERE option_name='home'")" = http://restored.test
test "$(sql -N -e "SELECT COUNT(*) FROM ssk_restore_ci.wp_options WHERE option_name='cron'")" = 0
cmp "$(find "$site/wp-content/uploads" -name fixture.dat)" "$(find "$cold/ready/public/wp-content/uploads" -name fixture.dat)"
if cold_run apply "$fixture" --offline; then exit 1; fi
unset SSK_REBUILD_PASSWORD SSK_REBUILD_USER
echo 'Archive reconstruction, destination checks, remapping and readback passed.'
