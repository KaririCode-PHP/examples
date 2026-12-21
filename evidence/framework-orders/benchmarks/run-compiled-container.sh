#!/usr/bin/env bash
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
out=$1
mkdir -p "$out"
build=$(mktemp -d)
trap 'rm -rf "$build"' EXIT
php=(php -d opcache.enable_cli=1 -d opcache.jit=disable)
if [[ -n ${BENCH_CPU:-} ]]; then
    php=(taskset -c "$BENCH_CPU" "${php[@]}")
fi
"${php[@]}" "$here/compiled-container.php" build "$build/CompiledStudyServices.php"
for block in $(seq 0 11); do
    order='dynamic compiled'
    if (( block % 2 )); then order='compiled dynamic'; fi
    for arm in $order; do
        "${php[@]}" "$here/compiled-container.php" "$arm" "$build/CompiledStudyServices.php" >"$out/di-$block-$arm.csv"
    done
done
