#!/usr/bin/env bash

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"

cd "$ROOT"

SUITES=0

printf '\nZenCache Test Runner\n\n'

php -v

printf '\nPHP syntax validation\n\n'

find src config integrations scripts tests \
    -type f -name '*.php' -print0 |
    xargs -0 -n 1 php -l

for test in tests/unit/*.php; do
    printf '\n=== %s ===\n' "$(basename "$test")"

    php "$test"

    SUITES=$((SUITES + 1))
done

printf '\nValidating WordPress package\n\n'

bash scripts/build-wordpress.sh

printf '\nPASS: %s unit test suites\n' "$SUITES"
printf 'PASS: WordPress package validation\n'
