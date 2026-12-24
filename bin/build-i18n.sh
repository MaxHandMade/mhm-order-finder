#!/usr/bin/env bash
#
# Rebuild languages/ from the source strings and the .po files.
#
#   bash bin/build-i18n.sh pot       template only, then merge it into each .po
#   bash bin/build-i18n.sh compile   .po -> .mo, .l10n.php, .json
#
# Run it where WP-CLI is (the wpcli container of the -dev stack). Between the
# two steps, translate what the merge left empty. "Success" from WP-CLI proves
# nothing about a dropped or stale string; bin/check-i18n.php does, and it runs
# at the end of both steps.
#
# The React strings are read from the compiled bundle, not from src-react:
# WordPress looks a script's translations up by the path of the file it loads,
# so the .po has to reference assets/admin/order-finder.js. Run
# `npm run build` first when src-react changed.

set -euo pipefail

cd "$(dirname "$0")/.."

DOMAIN=mhm-order-finder

wp_i18n() {
	php -d memory_limit=768M "$(command -v wp)" i18n "$@"
}

case "${1:-}" in
	pot)
		wp_i18n make-pot . "languages/$DOMAIN.pot" --slug="$DOMAIN" --domain="$DOMAIN" \
			--include=src,assets/admin,mhm-order-finder.php,uninstall.php
		for po in "languages/$DOMAIN"-*.po; do
			[ -e "$po" ] || continue
			wp_i18n update-po "languages/$DOMAIN.pot" "$po"
		done
		;;
	compile)
		# A renamed bundle would leave its old .json behind, and WordPress would
		# never load the new one.
		rm -f "languages/$DOMAIN"-*.json
		wp_i18n make-mo languages
		wp_i18n make-php languages
		wp_i18n make-json languages
		php bin/format-l10n-php.php
		;;
	*)
		echo "Usage: bash bin/build-i18n.sh pot|compile" >&2
		exit 2
		;;
esac

php bin/check-i18n.php
