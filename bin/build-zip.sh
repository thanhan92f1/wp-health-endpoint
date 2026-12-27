#!/usr/bin/env bash
#
# Builds the installable plugin zip and SHA256SUMS into dist/.
#
# The zip comes from `git archive`, so development files marked export-ignore
# in .gitattributes (tests, CI, tooling) are left out and only committed files
# are shipped.
#
# Usage: bin/build-zip.sh [<version>]   (defaults to the version in the plugin header)

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="wp-health-endpoint"
HEADER_VERSION="$(sed -n 's/^ \* Version: *//p' "${ROOT}/${SLUG}.php")"
VERSION="${1:-$HEADER_VERSION}"

fail() { echo "error: $*" >&2; exit 1; }

# Every place that carries the version must agree before anything is shipped.
[[ "$HEADER_VERSION" == "$VERSION" ]] || fail "plugin header says ${HEADER_VERSION}, expected ${VERSION}"
grep -q "^const VERSION = '${VERSION}';\$" "${ROOT}/${SLUG}.php" || fail "VERSION constant is not ${VERSION}"
grep -q "^Stable tag: ${VERSION}\$" "${ROOT}/readme.txt" || fail "readme.txt Stable tag is not ${VERSION}"

rm -rf "${ROOT}/build" "${ROOT}/dist"
mkdir -p "${ROOT}/build" "${ROOT}/dist"
git -C "$ROOT" archive --format=tar --prefix="${SLUG}/" HEAD | tar -x -C "${ROOT}/build"

for file in "${ROOT}/build/${SLUG}/${SLUG}.php" "${ROOT}/build/${SLUG}/readme.txt" "${ROOT}/build/${SLUG}/LICENSE"; do
    [[ -f "$file" ]] || fail "missing ${file#"${ROOT}/build/"} in the archive"
done
[[ ! -e "${ROOT}/build/${SLUG}/tests" ]] || fail "tests/ must not be shipped"

# Every shipped PHP file must at least parse.
find "${ROOT}/build/${SLUG}" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null

(cd "${ROOT}/build" && zip -qr "../dist/${SLUG}-${VERSION}.zip" "$SLUG")
(cd "${ROOT}/dist" && sha256sum "${SLUG}-${VERSION}.zip" > SHA256SUMS && cat SHA256SUMS)
