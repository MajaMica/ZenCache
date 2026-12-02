#!/usr/bin/env bash

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DIST="$ROOT/dist/wordpress"

mkdir -p "$ROOT/dist"

STAGE="$(mktemp -d "$ROOT/dist/.wordpress-XXXXXX")"

trap 'rm -rf -- "$STAGE"' EXIT

mkdir -p \
    "$STAGE/wp-content/zencache" \
    "$STAGE/wp-content/mu-plugins" \
    "$STAGE/scripts"

cp "$ROOT"/src/*.php "$STAGE/wp-content/zencache/"

cp "$ROOT/config/default.php" \
    "$STAGE/wp-content/zencache/config.php"

cp "$ROOT/integrations/wordpress/bootstrap.php" \
    "$STAGE/wp-content/zencache/bootstrap.php"

cp "$ROOT/integrations/wordpress/advanced-cache.php" \
    "$STAGE/wp-content/advanced-cache.php"

cp "$ROOT/integrations/wordpress/mu-plugins/zencache.php" \
    "$STAGE/wp-content/mu-plugins/zencache.php"


sed \
    -e "s|/src'|/wp-content/zencache'|" \
    -e "s|/config/default.php|/wp-content/zencache/config.php|" \
    "$ROOT/scripts/cleanup.php" \
    > "$STAGE/scripts/cleanup.php"

printf '\nValidating PHP syntax...\n\n'

find "$STAGE" -type f -name '*.php' -print0 \
    | xargs -0 -n 1 php -l

printf '\nValidating core integrity...\n\n'

for file in "$ROOT"/src/*.php; do
    cmp "$file" \
        "$STAGE/wp-content/zencache/$(basename "$file")"

    printf 'PASS: %s\n' "$(basename "$file")"
done

rm -rf -- "$DIST"

mv "$STAGE" "$DIST"

printf '\nWordPress package generated:\n%s\n' "$DIST"
