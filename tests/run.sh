#!/usr/bin/env bash
# Runs the security and logic tests with plain PHP (no Joomla needed). Exit code 1 if anything fails.
set -uo pipefail
cd "$(dirname "$0")"
fail=0
for t in security logic mail changelog; do
  echo "== $t =="
  php "$t.php" | grep -v '^ok ' || true
  php "$t.php" >/dev/null 2>&1 || fail=1
done
[ "$fail" -eq 0 ] && echo "ALL TESTS PASSED" || { echo "TESTS FAILED"; exit 1; }
