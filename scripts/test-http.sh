#!/usr/bin/env bash

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TEMP="$(mktemp -d)"
PORT="${ZENCACHE_TEST_PORT:-18765}"
PID=""

cleanup() {
    if [[ -n "$PID" ]]; then
        kill "$PID" 2>/dev/null || true
        wait "$PID" 2>/dev/null || true
    fi

    rm -rf -- "$TEMP"
}

trap cleanup EXIT

ZENCACHE_TEST_ROOT="$TEMP/storage" \
php -S "127.0.0.1:$PORT" \
    "$ROOT/tests/integration/http-lifecycle.php" \
    > "$TEMP/server.log" 2>&1 &

PID=$!

READY=0

for attempt in {1..50}; do
    if ! kill -0 "$PID" 2>/dev/null; then
        cat "$TEMP/server.log"
        exit 1
    fi

    if curl -s --max-time 1 \
        "http://127.0.0.1:$PORT/health" \
        -o /dev/null; then
        READY=1
        break
    fi

    sleep 0.1
done

if [[ "$READY" != 1 ]]; then
    cat "$TEMP/server.log"
    exit 1
fi

request() {
    local mode="$1"
    local expected="$2"
    local status
    local actual

    status="$(curl -fsS --max-time 10 \
        -b 'pll_language=en' \
        -D "$TEMP/headers" \
        -o "$TEMP/body" \
        -w '%{http_code}' \
        "http://127.0.0.1:$PORT/$mode")"

    actual="$(awk '
        tolower($1) == "x-zencache:" {
            gsub(/\r/, "", $2)
            print $2
        }
    ' "$TEMP/headers")"

    if [[ "$status" != 200 || "$actual" != "$expected" ]]; then
        printf 'FAIL: %s expected=%s actual=%s HTTP=%s\n' \
            "$mode" "$expected" "$actual" "$status"

        cat "$TEMP/server.log"
        exit 1
    fi

    if [[ "$mode" == incomplete ]]; then
        printf '%s' '<html><body>Incomplete' |
            cmp - "$TEMP/body"
    else
        printf '%s' '<html><body>ZenCache integration</body></html>' |
            cmp - "$TEMP/body"
    fi

    if [[ "$mode" == cookie ]]; then
        grep -qi '^Set-Cookie: test=1' "$TEMP/headers"
    fi

    printf 'PASS: %-12s %s\n' "$mode" "$actual"
}

printf '\nZenCache HTTP Lifecycle Tests\n\n'

request normal MISS
request normal HIT

for mode in stale early flush clean cookie incomplete; do
    request "$mode" MISS
    request "$mode" MISS
done

if grep -Ei 'PHP (Warning|Fatal error|Parse error|Notice)' \
    "$TEMP/server.log"; then
    exit 1
fi

printf '\nPASS: All 7 HTTP lifecycle scenarios\n'
