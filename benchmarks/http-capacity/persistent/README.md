# Common persistent-runtime experiment

Compare KaririCode Framework and Symfony on the same ReactPHP engine, event loop, PHP build and dependency lock. Worker boot and SQLite connection creation happen once per process in both arms. Each request still enters the real framework HTTP kernel and router and uses the existing catalog SQL, fixture, contract and route mix. No PHP-FPM, reverse proxy, JIT, asynchronous SQLite transport, mock persistence or per-framework cache tuning. Serialization and each framework's HTTP bridge remain part of the measured path.

The worker listens on loopback only. Do not serve it publicly. This experiment is a common-runtime comparison, not a result for either framework's fastest possible stack and not a reproduction of an external leaderboard.

```sh
# From benchmarks/http-capacity (PHP 8.4+, Bash, k6, curl and taskset).
composer -d persistent install --no-dev --no-interaction --no-plugins --no-scripts --prefer-dist
OUT="$PWD/out-persistent-smoke" RATE=40 SECONDS_WARM=5 SECONDS_MEASURE=5 VUS=16 CHECK_CONTRACT=1 \
  SERVER_CPU=0 GENERATOR_CPUS=2 GENERATOR_PROCS=1 bash persistent/run.sh
OUT="$PWD/out-persistent-target" RATE=2946 SECONDS_WARM=8 SECONDS_MEASURE=20 \
  SERVER_CPU=0 GENERATOR_CPUS=2,3,4 bash persistent/run.sh
OUT="$PWD/out-persistent-long" RATE=2946 MODE=trial SECONDS_WARM=60 SECONDS_MEASURE=300 \
  PROFILES=mixed ORDER=symfony,kariricode SERVER_CPU=0 GENERATOR_CPUS=2,3,4 bash persistent/run.sh
```

Select CPU IDs actually available and use different CPUs for the server and generator. The loopback arm assigns one CPU to the server and records the generator CPU time, application process state, memory, k6 summaries, versions and dataset hash. It remains non-publishable because the load generator and server share a machine. A public capacity comparison requires dedicated equivalent hardware, an independently monitored load generator and multiple counterbalanced blocks.

The fixed request budget uses k6's scenario iteration number. Any scheduler iteration at or past the budget completes without dispatching HTTP; the reducer separately counts those iterations. It demands exactly the planned number of HTTP operations, no drops, a complete accounting of issued and undispatched iterations, p95 below 100 ms, p99 below 250 ms, HTTP errors below 1%, and more than 99% valid responses. The mixed arm also requires all scheduled writes to be both acknowledged and audited after measurement. New databases are seeded per arm; duplicate-key and restart correctness checks use a separate database. Report failed runs alongside successes, and do not call the largest passing rate a maximum without a confirmed higher failing rate.

## SQLite checkpoint process (experimental)

The default `WAL_MODE=inline` remains unchanged. `WAL_MODE=sidecar` puts the checkpoint on a separate local PHP process sharing the **same CPU budget** as the HTTP worker. Each writer connection disables its own automatic checkpoint, but still uses WAL with `synchronous=FULL`. The API acknowledges a reservation only after its existing SQLite commit. This is a benchmark application option, not a policy applied by the KaririCode framework.

**Minimum SQLite 3.51.3.** The benchmark deliberately does not infer backported fixes. Versions without the upstream [WAL-reset fix](https://sqlite.org/wal.html#the_wal_reset_bug) must not be used for concurrent writes and checkpointing here. The per-database lock, heartbeat, and SQLite WAL are scoped to a local filesystem and one Linux HTTP writer. Do not share the DB over the network or pass separate aliases for it. The pinned CI runtime is local to a build directory; it does not replace your system SQLite.

Normal maintenance uses `PASSIVE`. At the default 32 MiB WAL admission threshold, the sidecar pauses new writes and tries non-waiting `TRUNCATE`; admission resumes only after reaching half the threshold. A transaction already underway can finish, so this is an admission watermark rather than a strict byte quota. Without a valid recent heartbeat (750 ms), the API rejects new reservations with HTTP 503 and keeps reads available. Retry an interrupted write with the same idempotency key. A busy reader cannot force a blocking maintenance wait. Keep disk growth and pressure observed when running experiments.

```sh
OUT="$PWD/out-sqlite-runtime" bash persistent/build-sqlite-test-runtime.sh
export LD_LIBRARY_PATH="$PWD/out-sqlite-runtime${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
OUT="$PWD/out-checkpoint-safety" bash persistent/test-checkpoint.sh
OUT="$PWD/out-checkpoint-load" WAL_MODE=sidecar ARM=kariricode PROFILES=mixed RATE=2946 \
  MODE=trial SECONDS_WARM=60 SECONDS_MEASURE=300 PORT=8184 bash persistent/run.sh
```

The fault tests verify loss of the sidecar, missing or alternate heartbeat, duplicate maintainer, a long-lived reader pinning WAL, automatic recovery, idempotence and exact integrity/accounting after recovery. This does not certify durability under power loss or a fleet deployment. Run load tests only on authorized test infrastructure and keep externally publishable scores on a separate generator/target topology.

## Dedicated SQLite writer (experimental KaririCode arm)

`WRITE_MODE=worker ARM=kariricode` keeps the existing KaririCode HTTP kernel and the same catalog, but the HTTP process opens SQLite **read-only**. A single PHP child owns all reservation writes and uses its own inline SQLite checkpointing. The HTTP process and writer share **one server CPU budget**. This mode uses local inherited pipes, not a TCP listener or a service exposed to clients.

The private IPC queue admits at most 128 jobs by default (`WRITE_QUEUE=1..512`, including the in-flight write). Jobs have a 1.5 s deadline; an indeterminate in-flight write fails the writer closed and never generates a success response. Readers continue. A failure may happen after a durable COMMIT and before the HTTP response; retry the exact same reservation with the original idempotency key. Starting a new writer requires restarting the benchmark worker. Child stdout is the bounded protocol; stderr contains diagnostics.

The benchmark's stateless, request-local PSR-15 pipeline uses a Fiber per POST to suspend only while the dedicated writer handles the durable operation. This is **not a general recommendation to suspend arbitrary middleware or share request state**, and does not change the KaririCode Framework. Symfony and the inline default remain synchronous. The writer option is not combined with the external checkpoint mode. Same fixed SQLite floor (3.51.3+) and `synchronous=FULL`; no sharing the file with other benchmark instances.

```sh
# After installing dependencies and building the corrected SQLite runtime above:
OUT="$PWD/out-writer-faults" bash persistent/test-durable-writer.sh
OUT="$PWD/out-writer-mixed" WRITE_MODE=worker ARM=kariricode PROFILES=mixed RATE=2946 \
  MODE=trial SECONDS_WARM=60 SECONDS_MEASURE=300 PORT=8194 bash persistent/run.sh
```

The fault test explicitly withholds the child's response after a successful COMMIT, checks that reads remain responsive and the queue refuses excess work, kills the child, and checks replay without duplication after restart. It separately checks timeout and replay. The fault-injection environment settings are for the disposable fixture only. k6 summaries retain read and reservation latency separately as observational metrics, alongside the existing combined verdict. A local single-host experiment is not an isolated capacity claim.

## Exit status and durable ledger

`verdict.json` and `measure.verdict.exit` report the **measurement** only; `warm.verdict.json` and `warm.verdict.exit` report warm-up. The arm's **combined** decision is `verdict.exit`: both phases must pass, then the deterministic reservation ledger is checked against the intact SQLite database. `ledger.json` records the expected and observed sets' sizes once membership checks pass, and `ledger.log` keeps verifier errors. This explicitly requires a qualifying warm-up; intentionally overloaded warm-ups belong in a diagnostic run, not a qualifying arm.

The runner saves all attempted arm results. A shell exit of 2 means that a reducer, input or other evidence step failed to complete; an arm exit of 1 means that a measured or durability gate failed. With `STRICT_VERDICT=1`, used by CI, the script also returns 1 for any rejected arm. Without strict mode, a completed exploratory run with rejected measurements still emits exit 0, so read each arm's `verdict.exit` rather than inferring success from the process status.

For an already captured trial using the persistent load script, after the target stops and both summaries are available: `php persistent/verify-ledger.php /path/to/catalog.db warm.json measure.json`. The check matches every durable key, product and quantity, not only a row total. Keep the fixture audit of stock sums and foreign keys as well. This does not certify a power-loss recovery scenario.
