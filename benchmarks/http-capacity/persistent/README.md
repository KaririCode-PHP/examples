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
