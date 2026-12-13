#!/bin/bash
# Usage: tests/run.sh [sync|settings]; PHP_VERSION=7.4 tests/run.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
case "${1:-all}" in
  all) SUITES=(sync settings) ;;
  sync|settings) SUITES=("$1") ;;
  *) echo 'Usage: tests/run.sh [sync|settings]' >&2; exit 2 ;;
esac
for suite in "${SUITES[@]}"; do
  echo "=== $suite (WordPress ${WP_VERSION:-latest}, PHP ${PHP_VERSION:-8.3}) ==="
  status=0
  OUT="$(npx -y @wp-playground/cli@3.1.66 php --verbosity quiet --php "${PHP_VERSION:-8.3}" --wp "${WP_VERSION:-latest}" \
    --mount "$ROOT:/wordpress/wp-content/plugins/gh-post-sync" \
    -- "/wordpress/wp-content/plugins/gh-post-sync/tests/test-$suite.php" 2>&1)" || status=$?
  printf '%s\n' "$OUT"
  [ "$status" -eq 0 ] || exit "$status"
  grep -q '^ALL TESTS PASSED$' <<< "$OUT"
done
