#!/usr/bin/env bash
# Integration tests in a throw-away WordPress site (SQLite, no MySQL needed).
#   tests/run.sh [workdir]      needs: php 8.1+ (pdo_sqlite, curl, mbstring, fileinfo, zip), git, curl
set -euo pipefail
REPO="$(cd "$(dirname "$0")/.." && pwd)"
WORK="${1:-$(mktemp -d)}"
mkdir -p "$WORK"
cd "$WORK"
WPV="${WPV:-7.1.4}"
PORT="${PORT:-8097}"
[ -f wp-cli.phar ] || curl -sSLo wp-cli.phar https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar
W="php $WORK/wp-cli.phar --allow-root --path=$WORK/wp"

if [ ! -d wp ]; then
  git clone -q --depth 1 --branch "$WPV" https://github.com/WordPress/WordPress.git wp
  git clone -q --depth 1 https://github.com/WordPress/sqlite-database-integration.git sqlite
  P="$WORK/wp/wp-content/plugins/sqlite-database-integration"
  if [ -d sqlite/packages/plugin-sqlite-database-integration ]; then cp -rL sqlite/packages/plugin-sqlite-database-integration "$P"; else cp -rL sqlite "$P"; rm -rf "$P/.git"; fi
  sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$P#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$P/db.copy" > wp/wp-content/db.php
  $W config create --dbname=wp --dbuser=x --dbpass=x --skip-check --extra-php <<PHP
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$WORK/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
PHP
  $W core install --url="http://localhost:$PORT" --title=T --admin_user=admin --admin_password="$(openssl rand -hex 12)" --admin_email=a@example.com --skip-email
  ln -sfn "$REPO" wp/wp-content/plugins/goo-forms
  $W plugin activate goo-forms
fi
: > "$WORK/debug.log"
fail=0

echo "== Logic and security rules (no WordPress)"
php "$REPO/tests/run.php" | tail -1 || fail=1

echo "== Inside WordPress"
$W eval-file "$REPO/tests/wp.php" || fail=1

echo "== Real HTTP submissions"
$W eval 'update_option( "goo_forms_settings", array( "rate_limit" => 20, "rate_window" => 600 ) );' >/dev/null
FORM=$($W eval 'echo Goo_Forms::create( "Flow", array( "fields" => array(
  array( "id" => 1, "type" => "text", "label" => "Name", "required" => true ),
  array( "id" => 2, "type" => "email", "label" => "Email" ),
  array( "id" => 3, "type" => "select", "label" => "Pick", "required" => true, "choices" => array( array( "text" => "A", "value" => "a" ), array( "text" => "B", "value" => "b" ) ) ),
  array( "id" => 5, "type" => "text", "label" => "Only for B", "conditionalLogic" => array( "actionType" => "show", "logicType" => "all", "rules" => array( array( "fieldId" => 3, "operator" => "is", "value" => "b" ) ) ) ),
  array( "id" => 6, "type" => "file", "label" => "File", "allowedExtensions" => array( "png", "pdf" ) ),
), "settings" => array( "speedCheck" => false, "honeypot" => true ) ) );')
PAGE=$($W post create --post_type=page --post_status=publish --post_title=Form --post_content="[goo_form id=\"$FORM\"]" --porcelain)
( cd wp && php -S "localhost:$PORT" >/dev/null 2>&1 & echo $! > "$WORK/server.pid" )
sleep 1
php "$REPO/tests/flow.php" "http://localhost:$PORT" "$PAGE" "$FORM" "$W" || fail=1
kill "$(cat "$WORK/server.pid")" 2>/dev/null || true

echo "== WP_DEBUG"
if grep -E "PHP (Fatal|Warning|Notice|Deprecated)" "$WORK/debug.log" | grep -q "goo-forms"; then
  echo "FAIL  PHP messages from the plugin with WP_DEBUG"; grep -E "PHP (Fatal|Warning|Notice|Deprecated)" "$WORK/debug.log" | grep "goo-forms" | sort -u | head -8; fail=1
else
  echo "PASS  no PHP errors, warnings or notices from the plugin with WP_DEBUG"
fi

echo "== Deactivate and delete"
$W plugin deactivate goo-forms >/dev/null
$W eval 'define( "WP_UNINSTALL_PLUGIN", "goo-forms/goo-forms.php" ); include WP_PLUGIN_DIR . "/goo-forms/uninstall.php";' >/dev/null
LEFT=$($W eval 'global $wpdb; $o = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE \"%goo\\_%\"" ); $t = count( $wpdb->get_col( "SHOW TABLES LIKE \"%goo\\_%\"" ) ); $c = (int) get_role( "administrator" )->has_cap( "goo_edit_forms" ); $d = (int) is_dir( wp_upload_dir()["basedir"] . "/goo-forms" ); echo "$o $t $c $d";')
if [ "$LEFT" = "0 0 0 0" ]; then
  echo "PASS  nothing left after uninstall (options, tables, capabilities, uploads)"
else
  echo "FAIL  left after uninstall (options tables caps uploads): $LEFT"; fail=1
fi
exit $fail
