#!/usr/bin/env bash
# Isolated single-host experiment. Loopback only.
set -euo pipefail
cd "$(dirname "$0")/.."
: "${OUT:?Absolute path to new output directory}"
[[ $OUT == /* ]] || exit 2
rate=${RATE:-2946}
port=${PORT:-8155}
seconds=${SECONDS_MEASURE:-20}
warm=${SECONDS_WARM:-8}
pick=${PROFILES:-read,mixed}
server_cpu=${SERVER_CPU:-0}
generator_cpus=${GENERATOR_CPUS:-2,3,4}
generator_procs=${GENERATOR_PROCS:-3}
vus=${VUS:-760}
mode=${MODE:-smoke}
strict_verdict=${STRICT_VERDICT:-0}
[[ $strict_verdict == 0 || $strict_verdict == 1 ]] || exit 2
order=${ORDER:-kariricode,symfony}
wal_mode=${WAL_MODE:-inline}
write_mode=${WRITE_MODE:-inline}
requested_arm=${ARM:-all}
[[ $wal_mode =~ ^(inline|sidecar)$ && $requested_arm =~ ^(all|kariricode|symfony)$ ]] || exit 2
[[ $write_mode =~ ^(inline|worker)$ ]] || exit 2
[[ $write_mode == inline || ( $requested_arm == kariricode && $wal_mode == inline ) ]] || exit 2
for num in "$rate" "$port" "$seconds" "$warm" "$vus" "$generator_procs"; do
    [[ $num =~ ^[1-9][0-9]*$ ]] || exit 2
done
[[ $port -ge 1024 && $port -lt 65536 && $server_cpu =~ ^[0-9]+$ && $generator_cpus =~ ^[0-9]+(,[0-9]+)*$ &&
    ",$generator_cpus," != *",$server_cpu,"* && $vus -le 850 ]] || exit 2
[[ $pick =~ ^(read|mixed)(,(read|mixed))?$ && $order =~ ^(kariricode,symfony|symfony,kariricode)$ &&
    $mode =~ ^(smoke|trial)$ ]] || exit 2
if [[ $mode == trial && ( $warm != 60 || $seconds != 300 ) ]]; then exit 2; fi
IFS=, read -r -a arms <<<"$order"
[[ $requested_arm == all ]] || arms=("$requested_arm")
IFS=, read -r -a profiles <<<"$pick"
origin="http://127.0.0.1:$port"
if curl -sS -o /dev/null --max-time 1 "$origin/health" 2>/dev/null; then
    echo "Existing loopback service on $port; refusing to reuse" >&2
    exit 2
fi
mkdir "$OUT"
umask 077
{
    echo "shared_host_loopback=true publishable=false"
    printf 'rate=%s seconds=%s warm=%s server_cpu=%s generator_cpus=%s vus=%s mode=%s order=%s profiles=%s\n' \
        "$rate" "$seconds" "$warm" "$server_cpu" "$generator_cpus" "$vus" "$mode" "$order" "$pick"
    php -v
    printf 'wal_mode=%s wal_max_bytes=%s\n' "$wal_mode" "${WAL_LIMIT:-33554432}"
    printf 'write_mode=%s write_queue=%s\n' "$write_mode" "${WRITE_QUEUE:-128}"
    php -r '$p = new PDO("sqlite::memory:"); echo "SQLite ", implode(" ", $p->query("SELECT sqlite_version(), sqlite_source_id()")->fetch(PDO::FETCH_NUM)), PHP_EOL;'
    php -r 'require "persistent/vendor/autoload.php"; foreach(["kariricode/framework", "symfony/framework-bundle", "react/http", "react/event-loop"] as $p) echo $p, " ", Composer\InstalledVersions::getPrettyVersion($p), PHP_EOL; echo "Loop ", get_class(React\EventLoop\Loop::get()), PHP_EOL;'
    k6 version
    uname -srm
    grep -m1 'model name' /proc/cpuinfo || :
    grep -E '^(MemTotal|SwapTotal)' /proc/meminfo || :
    getconf CLK_TCK
    sha256sum catalog.php fixture.php preflight.php persistent/{composer.lock,worker.php,kariricode.php,symfony.php,run.sh,load.js,verdict.php,verify-ledger.php,checkpoint.php,WalCheckpoint.php,DurableWriter.php,writer-child.php}
} >"$OUT/manifest.txt"
pid=
maintainer=
stop() {
    if [[ -n "$pid" ]]; then kill -TERM "$pid" 2>/dev/null || :; wait "$pid" 2>/dev/null || :; pid=; fi
    if [[ -n "$maintainer" ]]; then kill -TERM "$maintainer" 2>/dev/null || :; wait "$maintainer" 2>/dev/null || :; maintainer=; fi
    unset CAPACITY_DB CAPACITY_CACHE_DIR CAPACITY_WRITE_MODE CAPACITY_WRITE_QUEUE CAPACITY_WAL_MODE CAPACITY_WAL_HEARTBEAT CAPACITY_WAL_LIMIT CAPACITY_WAL_TOKEN
}
trap stop EXIT
start() {
    export CAPACITY_WRITE_MODE="$write_mode" CAPACITY_WRITE_QUEUE="${WRITE_QUEUE:-128}"
    export CAPACITY_DB="$1" CAPACITY_CACHE_DIR="$dir/cache" CAPACITY_WAL_MODE="$wal_mode"
    if [[ $wal_mode == sidecar ]]; then
        export CAPACITY_WAL_HEARTBEAT="$dir/checkpoint.heartbeat" CAPACITY_WAL_LIMIT="${WAL_LIMIT:-33554432}"
        CAPACITY_WAL_TOKEN=$(php -r 'echo bin2hex(random_bytes(16));'); export CAPACITY_WAL_TOKEN
        # Share the same CPU and budget as the HTTP worker.
        taskset -c "$server_cpu" php persistent/checkpoint.php >>"$dir/checkpoint.log" 2>&1 & maintainer=$!
        for ((i=0;i<100;i++)); do
            kill -0 "$maintainer" 2>/dev/null || { cat "$dir/checkpoint.log" >&2; return 1; }
            if grep -q '"ready":true' "$CAPACITY_WAL_HEARTBEAT" 2>/dev/null &&
               grep -q "$CAPACITY_WAL_TOKEN" "$CAPACITY_WAL_HEARTBEAT"; then break; fi
            sleep .05
        done
        [[ $i -lt 100 ]] || return 1
    fi
    taskset -c "$server_cpu" php \
        -d display_errors=0 -d log_errors=1 -d opcache.enable_cli=1 -d opcache.jit=disable \
        persistent/worker.php "$arm" "$port" >"$dir/server.log" 2>&1 &
    pid=$!
    for ((i=0; i<100; ++i)); do
        kill -0 "$pid" 2>/dev/null || { cat "$dir/server.log" >&2; return 1; }
        if [[ $(curl -fsS --max-time 1 "$origin/health" 2>/dev/null) == '{"ok":true}' ]]; then return 0; fi
        sleep .05
    done
    return 1
}
phase() {
    local phase=$1 length=$2
    local TIMEFORMAT="wall=%R cpu_user=%U cpu_sys=%S cpu_pct=%P"
    rc=0
    cat "/proc/$pid/stat" >"$dir/$phase.server-start.stat" 2>/dev/null || :
    { time env GOMAXPROCS="$generator_procs" taskset -c "$generator_cpus" k6 run --quiet --no-color \
        -e ORIGIN="$origin" -e RUN_ID="$arm-$profile-$rate" -e MODE="$mode" -e RATE="$rate" \
        -e SECONDS="$length" -e PROFILE="$profile" -e VUS="$vus" -e PHASE="$phase" \
        -e SUMMARY="$dir/$phase.summary.json" persistent/load.js >"$dir/$phase.k6.log" 2>&1; } \
        2>"$dir/$phase.generator-time.txt" || rc=$?
    cat "/proc/$pid/stat" >"$dir/$phase.server-end.stat" 2>/dev/null || :
    grep -E '^(VmPeak|VmHWM|VmRSS|Threads):' "/proc/$pid/status" >"$dir/$phase.server-memory.txt" 2>/dev/null || :
    printf '%s\n' "$rc" >"$dir/$phase.exit"
}
audit() {
    php fixture.php audit "$dir/catalog.db" >"$dir/$1.audit.txt"
    count=$(sed -n 's/.* reservations=\([0-9]*\)$/\1/p' "$dir/$1.audit.txt")
    [[ $count =~ ^[0-9]+$ ]]
}
if [[ ${CHECK_CONTRACT:-0} == 1 ]]; then
    for arm in "${arms[@]}"; do
        dir="$OUT/contract-$arm"
        mkdir "$dir"
        php fixture.php seed "$dir/catalog.db"
        start "$dir/catalog.db"
        php preflight.php "$origin" | tee "$dir/preflight.log"
        stop
        start "$dir/catalog.db"
        php preflight.php "$origin" after-restart | tee "$dir/restart.log"
        stop
        audit contract
    done
fi
overall=0
for profile in "${profiles[@]}"; do
    for arm in "${arms[@]}"; do
        dir="$OUT/$profile-$arm"
        mkdir "$dir"
        php fixture.php seed "$dir/catalog.db"
        sha256sum "$dir/catalog.db" >"$dir/seed.sha256"
        start "$dir/catalog.db"
        phase warm "$warm"
        warm_status=$rc
        audit before
        before=$count
        warm_gate=0
        php persistent/verdict.php "$dir/warm.summary.json" "$warm_status" "$before" >"$dir/warm.verdict.json" || warm_gate=$?
        printf '%s\n' "$warm_gate" >"$dir/warm.verdict.exit"
        phase measure "$seconds"
        stop
        audit after
        measure_gate=0
        php persistent/verdict.php "$dir/measure.summary.json" "$rc" "$((count-before))" >"$dir/verdict.json" || measure_gate=$?
        printf '%s\n' "$measure_gate" >"$dir/measure.verdict.exit"
        qualified=0
        if [[ $warm_gate -ge 2 || $measure_gate -ge 2 ]]; then
            qualified=2
        elif [[ $warm_gate -ne 0 || $measure_gate -ne 0 ]]; then
            qualified=1
        else
            php persistent/verify-ledger.php "$dir/catalog.db" "$dir/warm.summary.json" "$dir/measure.summary.json" \
                >"$dir/ledger.json" 2>"$dir/ledger.log" || qualified=$?
        fi
        printf '%s\n' "$qualified" >"$dir/verdict.exit"
        printf '%s %s %s => warm=%s measurement=%s qualified=%s\n' "$rate" "$profile" "$arm" "$warm_gate" "$measure_gate" "$qualified"
        if [[ $qualified -gt $overall ]]; then overall=$qualified; fi
    done
done
# Exploratory callers keep all failed/ranked arms. Infra errors are never silently successful.
if [[ $overall -ge 2 ]]; then exit 2; fi
if [[ $strict_verdict == 1 ]]; then exit "$overall"; fi
