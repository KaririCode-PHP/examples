#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
: "${PHP_BIN:=php}" "${COMPOSER_BIN:=composer}" "${GO_BIN:=go}" "${RUSTC_BIN:=rustc}"
if [ ! -d upstream/.git ]; then
    git clone https://github.com/kirschbaum-development/laravel-rosetta-demo.git upstream
fi
git -C upstream checkout --detach dfd64b095046426223f0f1108bf07540288e3db0
"$COMPOSER_BIN" install --no-dev --no-plugins --no-scripts --no-interaction
"$COMPOSER_BIN" audit --locked
"$PHP_BIN" prepare.php
echo '44732045f066dd2bc994e56adf1cb663c9beb8b9e0a9d40f80a065540fe759b1  names.txt' | sha256sum -c
"$GO_BIN" build -o go-bench go-bench.go
"$RUSTC_BIN" -C opt-level=3 -o rust-bench rust-bench.rs
php_run() { "$PHP_BIN" -d opcache.enable_cli=1 -d opcache.jit=disable -d memory_limit=512M "$@"; }
php_run differential.php
: > fresh-results.jsonl
for round in 1 2 3; do
    php_run kariricode-run.php original >> fresh-results.jsonl
    ./go-bench >> fresh-results.jsonl
    rust_line=$(./rust-bench)
    rust_digest=$(sha256sum rust-pairs.bin | cut -d ' ' -f 1)
    echo "${rust_line%\}},\"score_digest\":\"$rust_digest\"}" >> fresh-results.jsonl
    php_run kariricode-run.php indexed >> fresh-results.jsonl
done
php_run validate-results.php fresh-results.jsonl
cat fresh-results.jsonl
