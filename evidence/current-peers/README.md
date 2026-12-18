# Current PHP peers · matched HTTP component screen

Compare KaririCode Framework 4.4.0 with its 4.3.2 control, Laravel
13.47.0 (Illuminate routing, events and container) and Symfony 8.2.1
(HttpKernel and Routing). The two Composer locks differ in the KaririCode
Framework version only at the package-version level. Both use KaririCode
HTTP and Router 4.2.0. The runner asserts the resolved revisions.

The measured unit is the existing KC-28I **component fixture**. It uses one
PHP process, compiled routes, a shared eleven-case HTTP/1.1 workload, a
local PostgreSQL read fixture and a common wire server. The load generator
remains out of process and pinned to a different logical CPU. Reusing it
avoids changing both measurement tools and subject versions at the same time.
No archived KC-28I file or historical runner is modified.

## Before timing

CI preflight exercises the same route table and wire checks at 1, 16 and
64 clients. Every response must match status, headers and exact body. The
sequence must have no duplicates or gaps. Intentional 401/404/422 responses
count only when correct. The PostgreSQL connection is read-only during
measurement. A timeout, wrong response, unbalanced case mix, wrong lock or
histogram mismatch rejects the run.

Use Linux, two schedulable logical CPUs, PHP 8.4 with OPcache, pdo_pgsql,
mbstring and the extensions declared by Composer, Composer 2, and Python
for the separate load generator. Use disposable PostgreSQL on loopback.
Set PGUSER and credentials outside the application. From the repository root:

```sh
for lane in previous current; do
  composer -d "current-peers/$lane" install --no-dev --no-plugins --no-scripts
done
psql -X -v ON_ERROR_STOP=1 -f comparison/setup.sql
export BENCH_DSN='pgsql:host=127.0.0.1;port=5432;dbname=postgres;user=postgres'
export PGOPTIONS='-c default_transaction_read_only=on'
for clients in 1 16 64; do
  python3 -B current-peers/benchmark.py "smoke/load-$clients" --clients "$clients" --round 1 --smoke
done
php current-peers/report.php smoke --smoke
```

The [GitHub workflow](../../.github/workflows/current-php-peers.yml) runs the
preflight first. Afterwards it schedules 30 rounds for each load, each on
one runner with four fresh workers in balanced order. Each arm warms for
30 seconds and measures for 60 seconds plus drain. It stores the raw
histograms and records exact runtimes, locks, image workload and CPUs.
The PHP report rejects incomplete runs and smoke data in full mode, then
recomputes p95/p99 from the histograms and reports paired median differences
as a screen. Server CPU excludes the generator and database. End RSS is not
peak memory or memory growth. Inspect generator saturation before attributing
a bottleneck to the framework.

## What the result can establish

The screen measures equivalent operations in this HTTP component assembly.
The quote evaluates a calculation, and the database cases are reads.
No production application, durable payment, idempotent write, dependency
failure, pooled PHP-FPM or autoscaling behavior is measured. The FL-14B
resilience experiment is separate. In particular, the closed-loop client
reduces offered work while waiting for a slow response. Do not use this
screen alone to claim leadership or to admit a framework release.

For release admission use the [Specification protocol](https://github.com/KaririCode-PHP/specification/blob/main/proposals/fluency/experience/README.md)
with separately declared SLOs, open-loop arrivals, matched durable writes
and recovery, simultaneous confidence bounds and independent reproduction.
