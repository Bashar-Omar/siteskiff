# Sourced by tests/wordpress.sh, isolated synthetic fixture only.
test "$GITHUB_ACTIONS" = true
case "$STORE_MODE" in hpos) enabled=yes ;; legacy) enabled=no ;; *) exit 2 ;; esac
mkdir -p "$site/wp-content/mu-plugins"
cat >"$site/wp-content/mu-plugins/offline.php" <<'PHP'
<?php
add_filter( 'pre_wp_mail', '__return_false' );
add_filter( 'pre_http_request', static fn() => new WP_Error( 'fixture' ) );
add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
PHP
for name in woocommerce elementor; do
  curl --proto '=https' --proto-redir '=https' --retry 2 -fsSL "https://downloads.wordpress.org/plugin/$name.latest-stable.zip" -o "$work/$name.zip"
  origin plugin install "$work/$name.zip" --activate --user=operator
done
origin option update woocommerce_custom_orders_table_data_sync_enabled no
origin option update woocommerce_custom_orders_table_enabled "$enabled"
origin option update elementor_css_print_method external
origin eval-file "$PWD/tests/extensions.php" --user=operator
export SITESKIFF_AUDIT_SECRET
SITESKIFF_AUDIT_SECRET=$(openssl rand -hex 32)
origin siteskiff orders capture --offline --file="$private/before.json" --user=operator
