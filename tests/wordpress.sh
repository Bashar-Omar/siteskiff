#!/usr/bin/env bash
# Run only in a fresh CI job on a disposable loopback database.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
umask 077
work=$(mktemp -d)
site="$work/source"
private="$work/private"
mkdir "$site" "$private"
export WP_ENVIRONMENT_TYPE=local
STORE_MODE=${STORE_MODE:-}
export SSK_CLONE_USER=skiff_copy
SSK_CLONE_PASSWORD=$(openssl rand -hex 24)
export SSK_CLONE_PASSWORD
export MYSQL_PWD=disposable
sql() { mysql --host=127.0.0.1 --port=3307 --user=root "$@"; }
sql <<SQL
CREATE DATABASE ssk_source CHARACTER SET utf8mb4;
CREATE DATABASE ssk_clone_ci CHARACTER SET utf8mb4;
CREATE USER 'skiff_copy'@'%' IDENTIFIED BY '$SSK_CLONE_PASSWORD';
GRANT SELECT,INSERT,UPDATE,DELETE ON ssk_clone_ci.* TO 'skiff_copy'@'%';
SQL
origin() { wp --path="$site" "$@"; }
replica() { origin --skip-plugins=woocommerce,elementor siteskiff replica "$@" --map="$private/map.json" --user=operator; }
destination() { wp --path="$private/copied/ready/public" --url=http://copy.test --user=operator "$@"; }
if test -n "$STORE_MODE"; then
  origin core download --locale=en_US
  origin core verify-checksums --locale=en_US
  origin core version
else
  origin core download --version=6.6 --locale=en_US
  origin core verify-checksums --version=6.6 --locale=en_US
fi
origin config create --dbname=ssk_source --dbhost=127.0.0.1:3307 --dbuser=root --dbpass=disposable --skip-check --skip-salts --extra-php <<'PHP'
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
PHP
SSK_FIXTURE_LOGIN=$(openssl rand -hex 24)
export SSK_FIXTURE_LOGIN
origin core install --url=http://source.test --title=Fixture --admin_user=operator --admin_email=operator@example.test --admin_password="$SSK_FIXTURE_LOGIN" --skip-email
python3 -m zipfile -c "$work/siteskiff.zip" siteskiff
origin plugin install "$work/siteskiff.zip" --activate --user=operator
origin eval-file "$PWD/tests/workspace.php" --user=operator
if command -v node >/dev/null; then node --check siteskiff/workspace.js; fi
if test -n "$STORE_MODE"; then
  source tests/store.sh
else
  export SSK_CI_EXPORT="$private/backup.zip"
  origin eval-file "$PWD/tests/wp-capture.php" --user=operator
  unset SSK_CI_EXPORT
  source tests/rebuild.sh
fi
unset SSK_FIXTURE_LOGIN
echo '{"database":"ssk_clone_ci","folder":"copied","sites":{"1":"http://copy.test"}}' >"$private/map.json"
replica plan >"$private/plan.json"
plan=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["plan"])' "$private/plan.json")
replica build --batch=3 --trusted --offline --confirm="$plan" >"$private/first.json"
replica status | grep -q '"completed":3'
replica resume --trusted --offline --confirm="$plan" >"$private/final.json"
replica verify >"$private/verified.json"
destination siteskiff replica health
test "$(destination option get home)" = 'http://copy.test'
destination eval 'if ( get_option("ssk_fixture_url") !== ["url"=>"http://copy.test/sample/"] ) {throw new Exception("URL mismatch");} echo "Remapping passed\n";'
if test -n "$STORE_MODE"; then source tests/compare-store.sh; fi
