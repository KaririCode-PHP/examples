#!/usr/bin/env bash
# Reproducible loopback pilot, not the isolated publication campaign.
set -euo pipefail
cd "$(dirname "$0")"
: "${OUT:?Set OUT to a fresh absolute evidence directory}"
[[ $OUT =~ ^/[a-zA-Z0-9_./-]+$ && $PWD =~ ^/[a-zA-Z0-9_./-]+$ ]] || exit 2
nginx=${NGINX_BIN:-nginx}
fpm=${FPM_BIN:-php-fpm}
port=${PILOT_PORT:-8140}
fpm_port=${PILOT_FPM_PORT:-8141}
rate=${PILOT_RATE:-200}
seconds=${PILOT_SECONDS:-10}
vus=${PILOT_VUS:-64}
server_cpu=${SERVER_CPU:?Select a CPU for the app and proxy}
load_cpu=${LOAD_CPU:?Select a separate CPU for k6}
workers=${FPM_CHILDREN:-4}
blocks=${PILOT_BLOCKS:-3}
for value in "$port" "$fpm_port" "$rate" "$seconds" "$vus" "$workers"; do
    [[ $value =~ ^[1-9][0-9]*$ ]] || exit 2
done
[[ $port -ge 1024 && $port -le 65535 && $fpm_port -ge 1024 && $fpm_port -le 65535 && $port != "$fpm_port" && $server_cpu =~ ^[0-9]+$ &&
    $load_cpu =~ ^[0-9]+$ && $load_cpu != "$server_cpu" && $blocks =~ ^[1-3]$ ]] || exit 2
command -v "$nginx" "$fpm" k6 taskset >/dev/null
origin=http://127.0.0.1:$port
if (echo >"/dev/tcp/127.0.0.1/$fpm_port") 2>/dev/null; then echo "Refusing to reuse FastCGI port $fpm_port" >&2; exit 2; fi
if curl -sS -o /dev/null --max-time 1 "$origin/health" 2>/dev/null; then
    echo "Refusing to use an existing server on $origin" >&2
    exit 2
fi
mkdir "$OUT"
{
    echo "local_loopback_pilot=true publication_eligible=false"
    printf 'rate=%s seconds=%s vus=%s server_cpu=%s load_cpu=%s fpm_children=%s blocks=%s\n' "$rate" "$seconds" "$vus" "$server_cpu" "$load_cpu" "$workers" "$blocks"
    php -v
    "$fpm" -v
    "$nginx" -v 2>&1
    k6 version
    php -r 'echo "SQLite ", (new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn(), PHP_EOL;'
    uname -srm
    lscpu 2>/dev/null | grep -Ei 'model name|thread.*core|hypervisor' || true
    free -b || true
    sha256sum catalog.php fixture.php load.js verdict.php pilot.sh */index.php */composer.lock
} >"$OUT/manifest.txt"
cat >"$OUT/order.csv" <<'CSV'
block,profile,arm
CSV
fpm_pid= nginx_pid=
stop() {
    if [[ -n "$nginx_pid" ]]; then kill -TERM "$nginx_pid" 2>/dev/null || true; wait "$nginx_pid" 2>/dev/null || true; nginx_pid=; fi
    if [[ -n "$fpm_pid" ]]; then kill -TERM "$fpm_pid" 2>/dev/null || true; wait "$fpm_pid" 2>/dev/null || true; fpm_pid=; fi
}
trap stop EXIT
phase() {
    local phase=$1 length=$2
    k6_rc=0
    GOMAXPROCS=1 taskset -c "$load_cpu" k6 run --quiet --no-color -e ORIGIN="$origin" \
        -e RUN_ID="pilot-$block-$arm-$profile" -e MODE=smoke -e RATE="$rate" -e SECONDS="$length" \
        -e VUS="$vus" -e PROFILE="$profile" -e PHASE="$phase" -e SUMMARY="$dir/$phase.summary.json" load.js \
        >"$dir/$phase.k6.log" 2>&1 || k6_rc=$?
    printf '%s\n' "$k6_rc" >"$dir/$phase.exit"
}
for ((block=1;block<=blocks;block++)); do
    case "$block" in
        1) order=(kariricode laravel symfony) ;;
        2) order=(laravel symfony kariricode) ;;
        3) order=(symfony kariricode laravel) ;;
    esac
    for profile in read mixed; do
        for arm in "${order[@]}"; do
            printf '%s,%s,%s\n' "$block" "$profile" "$arm" >>"$OUT/order.csv"
            dir="$OUT/b$block-$profile-$arm"
            mkdir "$dir"
            php fixture.php seed "$dir/data.db"
            sha256sum "$dir/data.db" >"$dir/dataset.sha256"
            cat >"$dir/fpm.conf" <<CONFIG
[global]
error_log = $dir/fpm.error.log
[bench]
listen = 127.0.0.1:$fpm_port
listen.allowed_clients = 127.0.0.1
pm = static
pm.max_children = $workers
clear_env = yes
env[APP_ENV] = production
env[APP_DEBUG] = "false"
env[CAPACITY_DB] = $dir/data.db
env[CAPACITY_CACHE_DIR] = $OUT/symfony-cache
php_admin_flag[display_errors] = off
php_admin_flag[log_errors] = on
php_admin_value[error_log] = $dir/php.error.log
php_admin_value[opcache.jit] = disable
php_admin_value[opcache.enable] = 1
CONFIG
            cat >"$dir/nginx.conf" <<CONFIG
pid $dir/nginx.pid;
error_log $dir/nginx.error.log warn;
worker_processes 1;
events { worker_connections 1024; }
http {
    access_log off;
    client_body_temp_path $dir/client-body;
    proxy_temp_path $dir/proxy;
    fastcgi_temp_path $dir/fastcgi;
    uwsgi_temp_path $dir/uwsgi;
    scgi_temp_path $dir/scgi;
    server {
        listen 127.0.0.1:$port;
        location / {
            fastcgi_pass 127.0.0.1:$fpm_port;
            fastcgi_param SCRIPT_FILENAME $PWD/$arm/index.php;
            fastcgi_param SCRIPT_NAME /index.php;
            fastcgi_param REQUEST_URI \$request_uri;
            fastcgi_param REQUEST_METHOD \$request_method;
            fastcgi_param QUERY_STRING \$query_string;
            fastcgi_param CONTENT_TYPE \$content_type;
            fastcgi_param CONTENT_LENGTH \$content_length;
            fastcgi_param SERVER_PROTOCOL \$server_protocol;
            fastcgi_param SERVER_NAME \$server_name;
            fastcgi_param SERVER_PORT \$server_port;
            fastcgi_param SERVER_ADDR \$server_addr;
            fastcgi_param REMOTE_ADDR \$remote_addr;
            fastcgi_param REDIRECT_STATUS 200;
        }
    }
}
CONFIG
            taskset -c "$server_cpu" "$fpm" -F -y "$dir/fpm.conf" >"$dir/fpm.stdout.log" 2>&1 & fpm_pid=$!
            taskset -c "$server_cpu" "$nginx" -e "$dir/nginx.error.log" -p "$dir" -c "$dir/nginx.conf" -g 'daemon off;' >"$dir/nginx.stdout.log" 2>&1 & nginx_pid=$!
            ready=0
            for ((i=0;i<100;i++)); do
                if [[ $(curl -sf --max-time 1 "$origin/health" 2>/dev/null) == '{"ok":true}' ]]; then ready=1; break; fi
                kill -0 "$nginx_pid" || exit 1
                kill -0 "$fpm_pid" || exit 1
                sleep .05
            done
            if [[ $ready == 0 ]]; then echo "Failed health check: $arm ($dir)" >&2; exit 1; fi
            phase warm 5
            php fixture.php audit "$dir/data.db" | tee "$dir/before.audit.txt"
            before=$(sed -n 's/.* reservations=\([0-9]*\)$/\1/p' "$dir/before.audit.txt")
            phase measure "$seconds"
            stop
            php fixture.php audit "$dir/data.db" | tee "$dir/after.audit.txt"
            after=$(sed -n 's/.* reservations=\([0-9]*\)$/\1/p' "$dir/after.audit.txt")
            verdict_rc=0
            php verdict.php "$dir/measure.summary.json" "$k6_rc" "$((after-before))" >"$dir/measure.verdict.json" || verdict_rc=$?
            printf '%s\n' "$verdict_rc" >"$dir/measure.verdict.exit"
            printf '%s %s %s verdict=%s\n' "$block" "$profile" "$arm" "$verdict_rc"
        done
    done
done
