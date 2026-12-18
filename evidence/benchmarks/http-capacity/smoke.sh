#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
adapter=${1:-reference}
case "$adapter" in
  reference) entry=reference.php ;;
  kariricode|laravel|symfony) entry=$adapter/index.php ;;
  *) echo 'Use reference, kariricode, laravel or symfony' >&2; exit 2 ;;
esac
: "${OUT:?Set OUT to a new absolute evidence directory}"
[[ $OUT == /* ]] || exit 2
mkdir "$OUT"
port=${SMOKE_PORT:-8130}
origin=http://127.0.0.1:$port
pid=
stop() {
    if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; pid=; fi
}
trap stop EXIT
start() {
    if curl -s --max-time 1 "$origin/health" >/dev/null 2>&1; then
        echo "Refusing to use an existing server on $origin" >&2
        return 1
    fi
    APP_ENV=production APP_DEBUG=false CAPACITY_CACHE_DIR="$OUT/symfony-cache" CAPACITY_DB=$1 php -d display_errors=0 -S "127.0.0.1:$port" "$entry" >>"$OUT/server.log" 2>&1 &
    pid=$!
    for ((i=0; i<50; ++i)); do
        kill -0 "$pid" 2>/dev/null || return 1
        curl -sSf "$origin/health" >/dev/null 2>&1 && return 0
        sleep .1
    done
    return 1
}

php fixture.php seed "$OUT/contract.db"
start "$OUT/contract.db"
php preflight.php "$origin" | tee "$OUT/contract.log"
stop
start "$OUT/contract.db"
php preflight.php "$origin" after-restart | tee "$OUT/restart.log"
stop
php fixture.php audit "$OUT/contract.db" | tee "$OUT/audit-contract.txt"

status=0
for profile in read mixed; do
    php fixture.php seed "$OUT/$profile.db"
    start "$OUT/$profile.db"
    code=0
    k6 run --quiet --no-color -e ORIGIN="$origin" -e RUN_ID="smoke-$adapter-$profile" \
        -e MODE=smoke -e RATE=40 -e SECONDS=5 -e VUS=12 -e PROFILE="$profile" \
        -e SUMMARY="$OUT/$profile.summary.json" load.js > "$OUT/$profile.k6.log" 2>&1 || code=$?
    stop
    php fixture.php audit "$OUT/$profile.db" | tee "$OUT/$profile.audit.txt"
    count=$(sed -n 's/^.* reservations=\([0-9]*\)$/\1/p' "$OUT/$profile.audit.txt")
    php verdict.php "$OUT/$profile.summary.json" "$code" "$count" | tee "$OUT/$profile.verdict.json" || status=1
done
exit "$status"
