#!/usr/bin/env bash

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TEMP="$(mktemp -d)"
TEST="$ROOT/tests/concurrency/circuit-breaker-concurrency.php"
PID=""

cleanup() {
    if [[ -n "$PID" ]]; then
        kill "$PID" 2>/dev/null || true
        wait "$PID" 2>/dev/null || true
    fi

    rm -rf -- "$TEMP"
}

trap cleanup EXIT

printf '\nZenCache Concurrency Tests\n\n'

php "$TEST" "$TEMP" hold > "$TEMP/holder.log" 2>&1 &

PID=$!
READY=0

for attempt in {1..50}; do
    if grep -q '^LOCK_ACQUIRED$' "$TEMP/holder.log"; then
        READY=1
        break
    fi

    if ! kill -0 "$PID" 2>/dev/null; then
        cat "$TEMP/holder.log"
        exit 1
    fi

    sleep 0.1
done

if [[ "$READY" != 1 ]]; then
    cat "$TEMP/holder.log"
    exit 1
fi

printf 'PASS: Exclusive lock acquired\n'

RESULT="$(php "$TEST" "$TEMP" probe)"

[[ "$RESULT" == "LOCK_BLOCKED" ]]

printf 'PASS: Non-blocking contention rejected\n'

RESULT="$(timeout 15s php "$TEST" "$TEMP" blocking)"

printf '%s\n' "$RESULT"

grep -q '^LOCK_ACQUIRED$' <<< "$RESULT"

awk -F= '
    /^WAIT_SECONDS=/ {
        valid = ($2 >= 1)
    }
    END {
        exit !valid
    }
' <<< "$RESULT"

printf 'PASS: Blocking process waited for lock\n'

wait "$PID"
PID=""

grep -q '^LOCK_RELEASED$' "$TEMP/holder.log"

printf 'PASS: Original lock released\n'

RESULT="$(php "$TEST" "$TEMP" probe)"

[[ "$RESULT" == "LOCK_ACQUIRED" ]]

printf 'PASS: Lock available after release\n'

printf '\nPASS: Concurrency validation\n'
