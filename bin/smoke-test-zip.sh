#!/usr/bin/env bash
#
# Installs the built zip into a throwaway WordPress site, serves it with PHP's
# built-in web server and checks the endpoints over real HTTP.
#
# Usage: bin/smoke-test-zip.sh <zip> <wordpress-path>
# Needs WP-CLI (installed if missing), MySQL (DB_* variables), curl and jq.

set -euo pipefail

ZIP="$(realpath "${1:?Usage: smoke-test-zip.sh <zip> <wordpress-path>}")"
WP_PATH="${2:?Usage: smoke-test-zip.sh <zip> <wordpress-path>}"
PORT="${PORT:-8089}"
URL="http://127.0.0.1:${PORT}"
DB_NAME="${DB_NAME:-wordpress}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"
DB_HOST="${DB_HOST:-127.0.0.1}"
TOKEN="smoke-$(openssl rand -hex 8)"

if ! command -v wp >/dev/null 2>&1; then
    curl -fsSL --retry 5 --retry-all-errors --retry-delay 5 -o /tmp/wp-cli.phar \
        https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
    chmod +x /tmp/wp-cli.phar
    sudo mv /tmp/wp-cli.phar /usr/local/bin/wp
fi

wp core download --path="$WP_PATH" --force --quiet
wp config create --path="$WP_PATH" --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASS" \
    --dbhost="$DB_HOST" --skip-check --force
wp core install --path="$WP_PATH" --url="$URL" --title="Smoke test" --admin_user=admin \
    --admin_password="$(openssl rand -hex 16)" --admin_email=admin@example.com --skip-email
wp plugin install "$ZIP" --activate --path="$WP_PATH"
wp option update wp_health_endpoint_token "$TOKEN" --path="$WP_PATH"

php -S "127.0.0.1:${PORT}" -t "$WP_PATH" >/tmp/php-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do
    curl -fs -o /dev/null "${URL}/" && break
    sleep 1
done

FAILURES=0
check() { # name expected actual
    if [[ "$2" == "$3" ]]; then echo "ok   - $1"; else echo "FAIL - $1 (expected '$2', got '$3')"; FAILURES=$((FAILURES + 1)); fi
}
# Prints "<status code> <body>" for a route; extra curl arguments may follow.
call() {
    local route="$1"; shift
    curl -s -o /tmp/body.json -w '%{http_code}' "$@" "${URL}/?rest_route=${route}"
}

check "live answers 200" "200" "$(call /health/v1/live)"
check "live body" '{"status":"pass"}' "$(jq -c . /tmp/body.json)"

check "ready answers 200 on a healthy site" "200" "$(call /health/v1/ready)"
check "anonymous ready only shows the status" '["status"]' "$(jq -c 'keys' /tmp/body.json)"

HEADERS="$(curl -s -D - -o /dev/null "${URL}/?rest_route=/health/v1/ready")"
check "responses are not cacheable" "1" "$(grep -ci '^cache-control:.*no-store' <<<"$HEADERS")"

check "token shows details" "200" "$(call /health/v1/ready -H "X-Health-Token: ${TOKEN}")"
check "details include the database check" "pass" "$(jq -r '.checks.database.status' /tmp/body.json)"

# A failing custom check, added the way users would: a small mu-plugin.
mkdir -p "${WP_PATH}/wp-content/mu-plugins"
cat > "${WP_PATH}/wp-content/mu-plugins/failing-check.php" <<'PHP'
<?php
add_filter( 'wp_health_endpoint_checks', static function ( $checks ) {
	$checks['queue'] = static fn () => array( 'status' => 'fail', 'message' => 'queue is down' );
	return $checks;
} );
PHP
check "failing custom check answers 503" "503" \
    "$(call '/health/v1/ready&fresh=1' -H "Authorization: Bearer ${TOKEN}")"
check "failure message is in the details" "queue is down" "$(jq -r '.checks.queue.message' /tmp/body.json)"
RETRY="$(curl -s -D - -o /dev/null -H "X-Health-Token: ${TOKEN}" "${URL}/?rest_route=/health/v1/ready&fresh=1" | grep -ci '^retry-after:')"
check "503 carries Retry-After" "1" "$RETRY"
rm "${WP_PATH}/wp-content/mu-plugins/failing-check.php"

echo "# ${FAILURES} failure(s)"
[[ "$FAILURES" -eq 0 ]] || { echo "--- PHP server log"; cat /tmp/php-server.log; exit 1; }
