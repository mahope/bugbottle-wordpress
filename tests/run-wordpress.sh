#!/usr/bin/env bash
#
# The checks that need a real WordPress, on one that is thrown away again: the
# test files that run through `wp eval-file`, and Plugin Check over the plugin
# exactly as `bin/build-zip.sh` packs it.
#
# It downloads WordPress into a temporary directory and installs it into the
# database it is given, so give it an empty one. CI does; locally any MySQL or
# MariaDB will do:
#
#   DB_HOST=127.0.0.1:3307 DB_NAME=scratch DB_USER=root DB_PASSWORD=root \
#     bash tests/run-wordpress.sh
#
# Needs php with mysqli, wp-cli (`WP` names another command than `wp`), zip and
# network access to wordpress.org. `WP_VERSION` picks a WordPress release; the
# default is the latest. Exits non-zero on a failed check, and on any error or
# warning from Plugin Check.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

site="$work/wordpress"
wp() { command "${WP:-wp}" --path="$site" "$@"; }

wp core download --version="${WP_VERSION:-latest}" --quiet
wp config create --quiet --skip-check \
	--dbhost="${DB_HOST:-127.0.0.1}" \
	--dbname="${DB_NAME:-wordpress}" \
	--dbuser="${DB_USER:-root}" \
	--prompt=dbpass <<< "${DB_PASSWORD:-}" > /dev/null
wp core install --quiet --skip-email --url=http://localhost \
	--title=Scratch --admin_user=admin --admin_email=admin@example.test
echo "WordPress $(wp core version), PHP $(php -r 'echo PHP_VERSION;')"

# The zip rather than the checkout: Plugin Check is about what a site installs,
# and `tests/` and `vendor/` are not in it.
bash "$root/bin/build-zip.sh" "$work"
wp plugin install "$work/bugbottle.zip" --activate --quiet

# In this order: the last one ends by deleting every report and the settings.
for test in rest-signature rest-access mail-delivery delete-privacy; do
	echo
	echo "tests/test-$test.php"
	wp eval-file "$root/tests/test-$test.php"
done

echo
echo "Plugin Check"
wp plugin install plugin-check --activate --quiet
wp plugin check bugbottle --format=table \
	--require="$site/wp-content/plugins/plugin-check/cli.php" | tee "$work/plugin-check.txt"

# The command exits 0 whatever it found, so the verdict is read off its output:
# no finding, and the line it prints when there are none.
if grep -Eq $'\t(ERROR|WARNING)\t' "$work/plugin-check.txt" ||
	! grep -q '^Success: ' "$work/plugin-check.txt"; then
	echo "Plugin Check found something" >&2
	exit 1
fi

# Last, because it turns the install into a network.
echo
echo "tests/test-uninstall-network.php"
wp core multisite-convert --quiet
wp eval-file "$root/tests/test-uninstall-network.php"
