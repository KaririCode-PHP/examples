# KC-28E and KC-28I · Persistent HTTP on loopback

The [workflow](https://github.com/KaririCode-PHP/examples/actions/workflows/persistent.yml)
runs five rounds at 1, 16 and 64 clients. Each round uses one Linux runner,
a dedicated PostgreSQL 17 fixture and a common HTTP/1.1 server in PHP 8.4
with CLI OPcache enabled and JIT off. Each profile gets a fresh process,
one registration and a 30 s warmup, then 60 s plus drain on the same process.
Clients open one connection each per window, keep it alive and wait for a
complete response before sending the next request. The server multiplexes
sockets but dispatches one request at a time. This fixture accepts only
the benchmark's bounded requests on loopback. Never expose it to traffic.

## Separate comparisons

- KaririCode, Laravel and Symfony reuse their [compiled adapters](../comparison/README.md),
  each with 1,005 routes, the same [eleven cases](../comparison/cases.json)
  and one reused PDO connection. Adapter order rotates by round. Rejections
  count toward throughput. These are component assemblies on a shared
  harness. No Octane, RoadRunner or production application is measured.
- In the original KC-28E mode the starter has 100 HTTP operations. One successful demo quote runs
  through the actual KC-28D ReleaseWorker or compiled Starter boot per
  request. Both reuse the PHP process. The order reverses on even rounds.
  Compare these two rows only with each other. There is no database work
  or identity lookup in this pair. The disposable release stays unchanged.

The asynchronous Python generator and PHP process use different logical
CPUs. Every request checks the status, JSON media type, length, exact bytes
and a gap-free response sequence across both windows. A mismatch, timeout
or server exit fails the run. Latency includes client scheduling, writes,
queueing, response reading and validation. Startup and connection setup are
excluded. Closed-loop tests omit arrivals during slow responses.

The **persistent-evidence** artifact contains metadata, SHA-256 checked
microsecond histograms, measurements.csv and summary.txt. The verifier checks
the software profile, all 15 pairs of client count and round, response counts
and balanced case mix. Each p95 or p99 is the median of five nearest-rank
round percentiles. RSS is server resident memory at the end of measurement.
Its delta starts after warmup. It includes shared pages and excludes the
generator and database. CPU percentages are fractions of one logical core.
Inspect client saturation and runner variation before drawing conclusions.

## Reproduce on Linux

Use the [database setup](../comparison/README.md) on an empty disposable
database and export BENCH_DSN and libpq credentials. Install both Composer
locks via the comparison setup and the runner's automatic starter install.
From the repository root with PHP 8.4, Composer 2, Python 3.10+, taskset
and at least two available CPUs, use a new output directory.

```bash
set -euo pipefail
for clients in 1 16 64; do
  for round in 1 2 3 4 5; do
    python3 -B persistent/run.py "runs/paired-$clients-$round" --clients "$clients" --round "$round"
  done
done
python3 -B persistent/report.py runs
```

For a smoke run pass --quick to run.py using a separate directory.
The verifier rejects quick timings. Full serial reproduction takes about two hours.

## KC-28I paired mode

The workflow now runs with `--sources sources`. Check out the four revisions
in `run.py` under that directory as base, http, framework and runtime.
Use the HTTP repository for both base (v4.2.0) and http (KC-28H).
The runner checks Git revisions and source cleanliness. A separate Composer
loader selects each tree in a fresh server process. Reflection verifies
the resolved stream, message trait, HTTP kernel and runtime factory.

Each mixed round includes both KaririCode versions next to each other,
Laravel and Symfony. A separate quote pair uses the runtime's fromSwoole
conversion and the generated ReleaseWorker with 100 operations. This exercises
the adapter with synthetic Swoole arrays on the common socket harness.
It does not start a Swoole daemon. The starter build and route tables are
shared fixtures. Only the HTTP source changes within each pair.

Use `python3 -B persistent/report.py benchmark-output --paired` to verify
all 90 windows. Paired changes are medians of the five within-runner
percentage changes from base. The first version alternates between rounds.
Omit both CLI switches to reproduce the original KC-28E workload.
