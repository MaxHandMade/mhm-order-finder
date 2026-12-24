#!/usr/bin/env bash
#
# Build a throwaway shop for the browser tests and serve it.
#
#   E2E_PASSWORD=… bash e2e/setup.sh <archive.zip> [wp-version] [wc-version]
#
# The plugin is installed from the release archive, not from the checkout: what
# the browser opens is what a customer would install. CI and the local stack
# call this same script.
#
# Environment: E2E_PASSWORD (required, the test users' password) · E2E_PORT
# (8899) · E2E_DB_HOST · E2E_DB_USER · E2E_DB_PASS.

set -euo pipefail

ARCHIVE=$(realpath "${1:?usage: setup.sh <archive.zip> [wp-version] [wc-version]}")
WP_VERSION=${2:-latest}
WC_VERSION=${3:-11.4.1}
HERE=$(cd "$(dirname "$0")" && pwd)
PORT=${E2E_PORT:-8899}
: "${E2E_PASSWORD:?set E2E_PASSWORD}"
export E2E_PASSWORD
export E2E_DB_HOST=${E2E_DB_HOST:-127.0.0.1:3306} E2E_DB_USER=${E2E_DB_USER:-root} E2E_DB_PASS=${E2E_DB_PASS:-root}

# Fixed names, because both are deleted first. Never point them elsewhere.
export E2E_DB_NAME="mhmorderfinder_e2e_$PORT"
SITE="/tmp/mhmorderfinder-e2e-$PORT"

WP_CLI=$(command -v wp)
wp() { php -d memory_limit=768M "$WP_CLI" --path="$SITE" "$@"; }

if [ -f "$SITE.pid" ]; then
	kill "$(cat "$SITE.pid")" 2>/dev/null || true
	rm -f "$SITE.pid"
fi
rm -rf "$SITE"

php -r '
	mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
	list( $host, $port ) = explode( ":", getenv( "E2E_DB_HOST" ) . ":3306" );
	$db   = new mysqli( $host, getenv( "E2E_DB_USER" ), getenv( "E2E_DB_PASS" ), "", (int) $port );
	$name = getenv( "E2E_DB_NAME" );
	$db->query( "DROP DATABASE IF EXISTS `$name`" );
	$db->query( "CREATE DATABASE `$name` DEFAULT CHARACTER SET utf8mb4" );
'

# The two downloads are the slow part, so they run side by side. WooCommerce is
# pinned to a version, so a copy from an earlier run is the same file.
WC_ZIP="/tmp/mhmorderfinder-e2e-woocommerce-$WC_VERSION.zip"
wp core download --version="$WP_VERSION" --quiet &
CORE=$!
if [ ! -f "$WC_ZIP" ]; then
	curl -fsSL -o "$WC_ZIP.part" "https://downloads.wordpress.org/plugin/woocommerce.$WC_VERSION.zip"
	mv "$WC_ZIP.part" "$WC_ZIP"
fi
wait "$CORE"

wp config create --dbname="$E2E_DB_NAME" --dbuser="$E2E_DB_USER" --dbpass="$E2E_DB_PASS" --dbhost="$E2E_DB_HOST" --skip-check --quiet --extra-php <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
PHP
wp core install --url="http://localhost:$PORT" --title="Order Finder e2e" --admin_user=e2e_admin \
	--admin_password="$E2E_PASSWORD" --admin_email=admin@example.test --skip-email --quiet

wp plugin install "$WC_ZIP" --activate
# WooCommerce answers the next admin request with a redirect to its wizard. In
# WP-CLI that ends the command early, silently and with exit code 0.
wp transient delete _wc_activation_redirect
wp plugin install "$ARCHIVE" --activate
wp plugin is-active mhm-order-finder
wp eval-file "$HERE/seed.php"

echo "WordPress $(wp core version), WooCommerce $(wp plugin get woocommerce --field=version), Order Finder $(wp plugin get mhm-order-finder --field=version)"

PHP_CLI_SERVER_WORKERS=4 nohup php -S "0.0.0.0:$PORT" -t "$SITE" > "$SITE.log" 2>&1 &
echo $! > "$SITE.pid"

for _ in $(seq 1 30); do
	curl -fsS -o /dev/null "http://127.0.0.1:$PORT/wp-login.php" 2>/dev/null && { echo "Serving http://localhost:$PORT"; exit 0; }
	sleep 1
done
tail -20 "$SITE.log" >&2
echo "The site did not come up." >&2
exit 1
