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
order=${ORDER:-kariricode,symfony}
for num in "$rate" "$port" "$seconds" "$warm" "$vus" "$generator_procs"; do
    [[ $num =~ ^[1-9][0-9]*$ ]] || exit 2
done
[[ $port -ge 1024 && $port -lt 65536 && $server_cpu =~ ^[0-9]+$ && $generator_cpus =~ ^[0-9]+(,[0-9]+)*$ &&
    ",$generator_cpus," != *",$server_cpu,"* && $vus -le 850 ]] || exit 2
[[ $pick =~ ^(read|mixed)(,(read|mixed))?$ && $order =~ ^(kariricode,symfony|symfony,kariricode)$ &&
    $mode =~ ^(smoke|trial)$ ]] || exit 2
if [[ $mode == trial && ( $warm != 60 || $seconds != 300 ) ]]; then exit 2; fi
IFS=, read -r -a arms <<<"$order"
IFS=, read -r -a profiles <<<"$pick"
origin="http://127.0.0.1:$port"
if curl -sS -o /dev/null --max-time 1 "$origin/health" 2>/dev/null; then
    echo "Existing loopback service on $port; refusing to reuse" >&2
    exit 2
fi
mkdir "$OUT"
{
    echo "shared_host_loopback=true publishable=false"
    printf 'rate=%s seconds=%s warm=%s server_cpu=%s generator_cpus=%s vus=%s mode=%s order=%s profiles=%s\n' \
        "$rate" "$seconds" "$warm" "$server_cpu" "$generator_cpus" "$vus" "$mode" "$order" "$pick"
    php -v
    php -r 'echo "SQLite ",(new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn(), PHP_EOL;'
    php -r 'require "persistent/vendor/autoload.php"; foreach(["kariricode/framework", "symfony/framework-bundle", "react/http", "react/event-loop"] as $p) echo $p, " ", Composer\InstalledVersions::getPrettyVersion($p), PHP_EOL; echo "Loop ", get_class(React\EventLoop\Loop::get()), PHP_EOL;'
    k6 version
    uname -srm
    grep -m1 'model name' /proc/cpuinfo || :
    grep -E '^(MemTotal|SwapTotal)' /proc/meminfo || :
    getconf CLK_TCK
    sha256sum catalog.php fixture.php preflight.php persistent/{composer.lock,worker.php,kariricode.php,symfony.php,run.sh,load.js,verdict.php}
} >"$OUT/manifest.txt"
pid=
stop() {
    if [[ -n "$pid" ]]; then kill -TERM "$pid" 2>/dev/null || :; wait "$pid" 2>/dev/null || :; pid=; fi
}
trap stop EXIT
start() {
    CAPACITY_DB=$1 CAPACITY_CACHE_DIR="$dir/cache" taskset -c "$server_cpu" php \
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
for profile in "${profiles[@]}"; do
    for arm in "${arms[@]}"; do
        dir="$OUT/$profile-$arm"
        mkdir "$dir"
        php fixture.php seed "$dir/catalog.db"
        sha256sum "$dir/catalog.db" >"$dir/seed.sha256"
        start "$dir/catalog.db"
        phase warm "$warm"
        audit before
        before=$count
        phase measure "$seconds"
        stop
        audit after
        verdict=0
        php persistent/verdict.php "$dir/measure.summary.json" "$rc" "$((count-before))" >"$dir/verdict.json" || verdict=$?
        printf '%s\n' "$verdict" >"$dir/verdict.exit"
        printf '%s %s %s => verdict=%s\n' "$rate" "$profile" "$arm" "$verdict"
    done
done
