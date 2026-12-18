#!/usr/bin/env bash
# Benchmark/CI only. Build a known upstream SQLite release isolated from system libraries.
set -euo pipefail
: "${OUT:?Set OUT to a new absolute build directory}"
[[ $OUT == /* ]] || exit 2
mkdir "$OUT"
cd "$OUT"
url=https://www.sqlite.org/2026/sqlite-amalgamation-3510300.zip
curl --fail --silent --show-error --location --retry 2 --max-time 90 "$url" -o sqlite.zip
echo 'acb1e6f5d832484bf6d32b681e858c38add8b2acdfd42ac5df24b8afb46552b4  sqlite.zip' | sha256sum -c -
unzip -q sqlite.zip
cc -O2 -fPIC -shared -DSQLITE_THREADSAFE=1 -DSQLITE_ENABLE_COLUMN_METADATA -DSQLITE_ENABLE_FTS5 -DSQLITE_ENABLE_RTREE \
    sqlite-amalgamation-3510300/sqlite3.c -Wl,-soname,libsqlite3.so.0 -lm -ldl -lpthread -o libsqlite3.so.0
LD_LIBRARY_PATH="$OUT${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}" php -r '
    $db=new PDO("sqlite::memory:");
    $q=$db->query("SELECT sqlite_version(), sqlite_source_id()")->fetch(PDO::FETCH_NUM);
    if ($q[0] !== "3.51.3") throw new RuntimeException("PDO did not load the pinned SQLite runtime.");
    echo implode(" ", $q), PHP_EOL;
'
