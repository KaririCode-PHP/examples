#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
: "${OUT:?Absolute path to a new output directory}"
[[ $OUT == /* ]] || exit 2
port=${PORT:-8182}
[[ $port =~ ^[0-9]+$ && $port -ge 1024 && $port -le 65535 ]] || exit 2
origin="http://127.0.0.1:$port"
if curl -sS -o /dev/null --max-time 1 "$origin/health" 2>/dev/null; then exit 2; fi
umask 077
mkdir "$OUT"
export CAPACITY_DB="$OUT/fixture.db" CAPACITY_WAL_MODE=sidecar CAPACITY_WAL_HEARTBEAT="$OUT/heartbeat"
export CAPACITY_WAL_TOKEN=74d784be7a2a5dc19f5e608f04911234 CAPACITY_WAL_LIMIT=262144
worker= maintainer= reader=
stop_pid() {
    [[ -z $1 ]] || { kill -TERM "$1" 2>/dev/null || :; wait "$1" 2>/dev/null || :; }
}
cleanup() { stop_pid "$reader"; stop_pid "$worker"; stop_pid "$maintainer"; }
trap cleanup EXIT
php fixture.php seed "$CAPACITY_DB"
php -r 'require "persistent/WalCheckpoint.php";
    if (WalCheckpoint::sqliteSupported("3.51.2") || WalCheckpoint::sqliteSupported("3.46.1")
        || !WalCheckpoint::sqliteSupported("3.51.3")) throw new RuntimeException("Version policy failed.");'
php persistent/worker.php kariricode "$port" >"$OUT/worker.log" 2>&1 & worker=$!
for ((i=0;i<100;i++)); do
    kill -0 "$worker" || { cat "$OUT/worker.log" >&2; exit 1; }
    if curl -fsS --max-time 1 "$origin/health" >/dev/null 2>&1; then break; fi
    sleep .05
done
[[ $i -lt 100 ]] || exit 1
post() {
    code=$(curl -sS --max-time 5 -o "$OUT/last-response.json" -w '%{http_code}' \
        -X POST -H 'Content-Type: application/json' -H "Idempotency-Key: $1" \
        --data '{"product_id":1,"qty":1}' "$origin/reservations")
}
must_reject() {
    [[ $code == 503 && "$(cat "$OUT/last-response.json")" == '{"error":"storage_temporarily_unavailable"}' ]]
}
start_maintainer() {
    php persistent/checkpoint.php >>"$OUT/checkpoint.log" 2>&1 & maintainer=$!
    for ((i=0;i<100;i++)); do
        kill -0 "$maintainer" || { cat "$OUT/checkpoint.log" >&2; return 1; }
        if php -r 'require "persistent/WalCheckpoint.php"; exit(WalCheckpoint::config()->admitsWrite() ? 0 : 1);'; then return 0; fi
        sleep .05
    done
    return 1
}
post startup
must_reject
curl -fsS "$origin/products/1" >/dev/null
echo 'Missing heartbeat rejects writes and leaves reads available.'
start_maintainer
if CAPACITY_WAL_HEARTBEAT="$OUT/other-heartbeat" timeout 2 php persistent/checkpoint.php >"$OUT/duplicate.log" 2>&1; then
    echo "A duplicate maintainer was admitted" >&2; exit 1
fi
grep -q "already owns this database" "$OUT/duplicate.log"
post first
[[ $code == 201 ]]
post first
[[ $code == 200 ]]
acknowledged=1
kill -KILL "$maintainer"
wait "$maintainer" 2>/dev/null || :
maintainer=
sleep .85
post stale
must_reject
curl -fsS "$origin/products/1" >/dev/null
echo 'Terminated maintainer expires; new writes are rejected, reads still work.'
start_maintainer
if CAPACITY_WAL_HEARTBEAT="$OUT/other-heartbeat" timeout 2 php persistent/checkpoint.php >"$OUT/duplicate.log" 2>&1; then
    echo "A duplicate maintainer was admitted" >&2; exit 1
fi
grep -q "already owns this database" "$OUT/duplicate.log"
post resumed
[[ $code == 201 ]]
acknowledged=$((acknowledged+1))
php -r '
    $db = new PDO("sqlite:" . getenv("CAPACITY_DB"));
    $db->beginTransaction();
    $db->query("SELECT stock FROM products WHERE id=1")->fetchColumn();
    file_put_contents($argv[1], "ready\n");
    sleep(25);
' "$OUT/reader-ready" >"$OUT/reader.log" 2>&1 & reader=$!
for ((i=0;i<100;++i)); do
    kill -0 "$reader" || exit 1
    [[ -s "$OUT/reader-ready" ]] && break
    sleep .03
done
[[ $i -lt 100 ]] || exit 1
pressure=0
for ((i=1;i<=300;i++)); do
    post "pressure-$i"
    if [[ $code == 503 ]]; then
        must_reject
        pressure=1
        break
    fi
    [[ $code == 201 ]] || { cat "$OUT/last-response.json" >&2; exit 1; }
    acknowledged=$((acknowledged+1))
done
[[ $pressure == 1 ]] || { echo 'WAL pressure never gated admission' >&2; exit 1; }
[[ $(wc -c <"$CAPACITY_DB-wal") -ge $CAPACITY_WAL_LIMIT ]]
sleep .15
post still-pinned
must_reject
curl -fsS "$origin/products/1" >/dev/null
echo 'Pinned reader forces WAL pressure; writes pause without blocking reads.'
stop_pid "$reader"; reader=
for ((i=0;i<100;++i)); do
    post recovered
    [[ $code == 201 ]] && break
    must_reject
    sleep .05
done
[[ $i -lt 100 ]] || exit 1
acknowledged=$((acknowledged+1))
post recovered
[[ $code == 200 ]]
echo 'Reader release permits reclaim and automatically resumes admission.'
stop_pid "$worker"; worker=
stop_pid "$maintainer"; maintainer=
php fixture.php audit "$CAPACITY_DB" | tee "$OUT/audit.txt"
grep -q "reservations=$acknowledged$" "$OUT/audit.txt"
php -r '$p = new PDO("sqlite:" . getenv("CAPACITY_DB")); $check = $p->query("PRAGMA integrity_check")->fetchColumn(); if ($check !== "ok") throw new RuntimeException((string) $check); echo "SQLite integrity_check: ok\n";'
echo "Confirmed writes preserved exactly: $acknowledged"
