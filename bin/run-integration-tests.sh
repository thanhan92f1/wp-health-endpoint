#!/usr/bin/env bash
#
# Runs the integration tests inside the official WordPress test suite.
#
# Downloads wordpress-develop at the requested version, installs its Composer
# dependencies (so PHPUnit and the polyfills match what that WordPress version
# supports), points it at a MySQL database and runs tests/Integration.
#
# The database is wiped by the WordPress test installer: use a throwaway one.
#
# Usage: bin/run-integration-tests.sh [<wordpress-version>|latest]
# Environment: DB_NAME, DB_USER, DB_PASS, DB_HOST, WP_DEVELOP_DIR

set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_VERSION="${1:-latest}"
WP_DEVELOP_DIR="${WP_DEVELOP_DIR:-/tmp/wordpress-develop}"
DB_NAME="${DB_NAME:-wordpress_test}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"
DB_HOST="${DB_HOST:-127.0.0.1}"

fetch() {
    curl -fsSL --retry 5 --retry-all-errors --retry-delay 5 "$@"
}

if [[ "$WP_VERSION" == "latest" ]]; then
    WP_VERSION="$(fetch https://api.wordpress.org/core/version-check/1.7/ | jq -r '.offers[0].version')"
fi
echo "Testing against WordPress ${WP_VERSION}"

if [[ ! -f "${WP_DEVELOP_DIR}/wp-tests-config-sample.php" ]]; then
    mkdir -p "$WP_DEVELOP_DIR"
    fetch "https://github.com/WordPress/wordpress-develop/archive/refs/tags/${WP_VERSION}.tar.gz" \
        | tar -xz --strip-components=1 -C "$WP_DEVELOP_DIR"
fi

composer install --working-dir="$WP_DEVELOP_DIR" --no-interaction --no-progress

sed -e "s|youremptytestdbnamehere|${DB_NAME}|" \
    -e "s|yourusernamehere|${DB_USER}|" \
    -e "s|yourpasswordhere|${DB_PASS}|" \
    -e "s|'localhost'|'${DB_HOST}'|" \
    "${WP_DEVELOP_DIR}/wp-tests-config-sample.php" > "${WP_DEVELOP_DIR}/wp-tests-config.php"

export WP_TESTS_DIR="${WP_DEVELOP_DIR}/tests/phpunit"
"${WP_DEVELOP_DIR}/vendor/bin/phpunit" -c "${PLUGIN_DIR}/phpunit-integration.xml.dist"
