# T-23 · Paired HTTP comparison

Use the [comparison workflow](https://github.com/KaririCode-PHP/examples/actions/workflows/comparison.yml) to run the full protocol. Open a successful run and select **comparison-evidence** for the per-round metadata, raw histograms, measurement CSV, worker CSV and summary. Download artifacts before their GitHub retention period expires. To regenerate from a reviewed revision run the workflow again or follow the instructions below.

## Scope

This comparison measures request-local **HTTP component assemblies**. Each uses the same locked Composer installation, real HTTP to a single PHP development server, a new connection per request, fresh route registration on every request, and one shared PHP action. The adapters use KaririCode HttpKernel and RouteRegistry, Illuminate Router from Laravel with its container and dispatcher, or Symfony HttpKernel with RouterListener and UrlMatcher. There is no full application skeleton, extra middleware, ORM, framework-specific optimizer or production deployment here. The adapters build and serialize native responses. Only the application HTTP status, content type and exact body are gated. The framework stacks do different internal work. Do not extrapolate a product ranking.

Every server registers 500 static and 500 parameterized routes plus five application routes. The last static and parameterized paths are exercised. The eleven-case mix in cases.json covers JSON, both route shapes, valid and invalid POST, synthetic bearer acceptance and denial, PostgreSQL reads for two tenants, a missing row and five pure transformations. There is no additional history, hashing, external identity provider or database row policy in the timed path. SQL reads use the same table, composite key and parameterized statement. This is a read fixture. The expected 401, 404 and 422 count as correct responses. Any discrepancy aborts the comparison.

## Reproduce on Linux

Use at least two schedulable CPUs, Python 3.10+, taskset, PHP 8.4 with mbstring, XML and pdo_pgsql, Composer 2 and an empty dedicated PostgreSQL 17 database. In this directory run the following with libpq credentials supplied outside the repository.

```bash
set -euo pipefail
composer validate --strict
composer install --no-interaction --no-plugins --no-scripts --prefer-dist
psql -X -v ON_ERROR_STOP=1 -f setup.sql
export BENCH_DSN="pgsql:host=$PGHOST;dbname=$PGDATABASE"
for round in 1 2 3 4 5; do
  for clients in 1 16 64; do
    flags=()
    if [ "$clients" = 1 ]; then flags+=(--workers); fi
    python3 -B bench.py "../runs/paired-$clients-$round" --round "$round" --clients "$clients" "${flags[@]}"
  done
done
python3 -B report.py ../runs
```

Use a new output directory per series. Add --quick to bench.py only for a separate 1 s warmup and 2 s smoke experiment. The full protocol uses 30 s warmup and 60 s measurement per adapter, including a final drain in elapsed time. Allow about 50 minutes serially. Each CI job runs one paired round with adapter order rotated. CI runners can differ across rounds. Compare within pairs and inspect CPU model, quotas and image metadata. The Python generator and server are pinned to separate logical CPUs on the same host. PostgreSQL and system load share resources. The generator is closed-loop and subject to coordinated omission. Rising latency without throughput gain indicates queuing. Inspect generator and server CPU fractions before attributing saturation.

## Read results

The verifier requires all 15 paired rounds, matching revision, runtime and source hashes, balanced scenario counts, no failures and matching histogram SHA-256 digests. Latencies are client-observed microseconds rounded up, including connection, response read and validation. Each round uses nearest rank from its own histogram. The summary reports median throughput with minimum and maximum, median of the five round p95 values and median server CPU milliseconds per operation. It never reports a pooled percentile by averaging percentiles. Server CPU uses Linux process ticks and excludes PostgreSQL and generator CPU. RSS is sampled before and after measurement. No service p95 target was supplied, so these rates are observed throughput only.

The separate sequential reuse probe warms 1,000 operations then dispatches 10,000 in ten windows per adapter per round with alternating tenant A, B, no credential and missing order. It measures in-process dispatch with one reused database connection. The series records registration time, elapsed time and RSS. A mismatched response invalidates the probe. No process recycling, FPM, concurrent worker isolation or Spiral runtime was exercised. Compare those only with equivalent drivers and guarantees in a future series. Keep failed runs visible, publish corrections by revision and request independent reproduction before making external performance claims.
