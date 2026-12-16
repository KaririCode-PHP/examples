#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
: "${OUT:?Absolute path to a new output directory}"
[[ $OUT == /* ]] || exit 2
port=${PORT:-8192}
[[ $port =~ ^[0-9]+$ && $port -ge 1024 && $port -le 65535 ]] || exit 2
origin="http://127.0.0.1:$port"
if curl -sS -o /dev/null --max-time 1 "$origin/health" 2>/dev/null; then exit 2; fi
umask 077
mkdir "$OUT"
export CAPACITY_DB="$OUT/fixture.db" CAPACITY_WRITE_MODE=worker CAPACITY_WRITE_QUEUE=2 CAPACITY_WAL_MODE=inline
export CAPACITY_FAULT_AFTER_COMMIT="$OUT/after-commit.pid"
worker=
fault_req=
queued_req=
stop() {
    if [[ -n "$worker" ]]; then kill -TERM "$worker" 2>/dev/null || :; wait "$worker" 2>/dev/null || :; worker=; fi
    if [[ -n "$fault_req" ]]; then wait "$fault_req" 2>/dev/null || :; fault_req=; fi
    if [[ -n "$queued_req" ]]; then wait "$queued_req" 2>/dev/null || :; queued_req=; fi
}
trap stop EXIT
php fixture.php seed "$CAPACITY_DB"
start() {
    php persistent/worker.php kariricode "$port" >>"$OUT/worker.log" 2>&1 & worker=$!
    for ((i=0;i<100;++i)); do
        kill -0 "$worker" || { cat "$OUT/worker.log" >&2; return 1; }
        if curl -fsS --max-time 1 "$origin/health" >/dev/null 2>&1; then return 0; fi
        sleep .04
    done
    return 1
}
post() {
    curl -sS --max-time 4 -o "$OUT/$2.body" -w '%{http_code}' -X POST \
        -H 'Content-Type: application/json' -H "Idempotency-Key: $1" \
        --data '{"product_id":1,"qty":1}' "$origin/reservations"
}
assert_error() {
    [[ $(cat "$OUT/$1.status") == 503 ]]
    [[ $(cat "$OUT/$1.body") == '{"error":"storage_temporarily_unavailable"}' ]]
}
start
post fault-commit crash >"$OUT/crash.status" & fault_req=$!
for ((i=0;i<100;++i)); do
    [[ -s "$CAPACITY_FAULT_AFTER_COMMIT" ]] && break
    sleep .01
done
[[ $i -lt 100 && ! -s "$OUT/crash.status" ]]
child=$(cat "$CAPACITY_FAULT_AFTER_COMMIT")
[[ $child =~ ^[0-9]+$ ]]
[[ $(curl -fsS --max-time 0.5 "$origin/products/1") == '{"id":1,"price_cents":1001,"stock":999999}' ]]
echo 'COMMIT reached disk; HTTP acknowledgement is still pending and reads continue.'
post queued queued >"$OUT/queued.status" & queued_req=$!
sleep .12
post over-capacity full >"$OUT/full.status"
assert_error full
[[ ! -s "$OUT/queued.status" ]]
echo 'A full queue refuses new commands without acknowledging writes.'
kill -KILL "$child"
wait "$fault_req"; fault_req=
wait "$queued_req"; queued_req=
assert_error crash
assert_error queued
post unavailable unavailable >"$OUT/unavailable.status"
assert_error unavailable
curl -fsS --max-time 0.5 "$origin/health" >/dev/null
echo 'Writer death rejects queued and ambiguous requests while reads stay available.'
stop
unset CAPACITY_FAULT_AFTER_COMMIT
start
post fault-commit replay >"$OUT/replay.status"
[[ $(cat "$OUT/replay.status") == 200 ]]
post queued recover >"$OUT/recover.status"
[[ $(cat "$OUT/recover.status") == 201 ]]
post queued duplicate >"$OUT/duplicate.status"
[[ $(cat "$OUT/duplicate.status") == 200 ]]
# Only first durable write and one intentionally retried queued write can exist.
stop
php fixture.php audit "$CAPACITY_DB" | tee "$OUT/audit.txt"
grep -q 'reservations=2$' "$OUT/audit.txt"
php -r '$db=new PDO("sqlite:" . getenv("CAPACITY_DB")); if ($db->query("PRAGMA integrity_check")->fetchColumn() !== "ok") exit(1); echo "SQLite integrity_check: ok\n";'
echo 'A lost ACK replays the same durable write without duplication.'
export CAPACITY_FAULT_AFTER_COMMIT="$OUT/deadline.pid" CAPACITY_FAULT_KEY=fault-timeout
start
post fault-timeout deadline >"$OUT/deadline.status"
assert_error deadline
[[ -s "$CAPACITY_FAULT_AFTER_COMMIT" ]]
grep -q '"deadline":1' "$OUT/worker.log"
curl -fsS --max-time 0.5 "$origin/health" >/dev/null
stop
unset CAPACITY_FAULT_AFTER_COMMIT CAPACITY_FAULT_KEY
start
post fault-timeout deadline-replay >"$OUT/deadline-replay.status"
[[ $(cat "$OUT/deadline-replay.status") == 200 ]]
stop
php fixture.php audit "$CAPACITY_DB" | tee "$OUT/deadline-audit.txt"
grep -q 'reservations=3$' "$OUT/deadline-audit.txt"
echo 'An expired in-flight command returns no success and can be replayed safely.'
