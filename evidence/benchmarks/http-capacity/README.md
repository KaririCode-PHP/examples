# HTTP Capacity Benchmark

Independent measurement of a complete HTTP application under a fixed resource budget. The benchmark is PHP-first where it owns code; k6 uses its native JavaScript API, and an implementation may use any language. The protocol requires an equivalent observable contract, not a particular router, ORM, event loop or server. The PHP control and the KaririCode adapter use the same data operations by design. Neither the PHP development server nor a loopback smoke run is a publication profile.

## What the reference protocols actually do

| Reference | Relevant design | What this benchmark does differently |
|---|---|---|
| [TechEmpower Framework Benchmarks](https://github.com/TechEmpower/FrameworkBenchmarks/wiki/Project-Information-Framework-Tests-Overview) | Separate test types and framework configuration categories, with public implementations and contract requirements. | Keep diagnostics separate from the application verdict. Do not aggregate distinct workloads or interpret different server modes as a framework-only comparison. |
| [TPC-C](https://www.tpc.org/tpcc/) and [TPC policies](https://www.tpc.org/tpc_documents_current_versions/current_specifications5.asp) | A defined transactional mix and rules for validity and disclosure; persistence is part of the work. | Require committed writes, idempotency and a reconciliation query. No TPC result, affiliation or claim of equivalent transaction workload. |
| [YCSB](https://github.com/brianfrankcooper/YCSB/wiki/Core-Workloads) | Data loading is separated from the run, and workloads deliberately mix different operations and distributions. | Seed 10,000 products deterministically, reset per arm, and freeze read-only and mixed profiles. No interchangeability with YCSB measurements. |
| [k6 open and closed models](https://grafana.com/docs/k6/latest/using-k6/scenarios/concepts/open-vs-closed/) and [dropped iterations](https://grafana.com/docs/k6/latest/using-k6/scenarios/concepts/dropped-iterations/) | Open-loop arrival schedules don't intentionally wait on the preceding response. A saturated generator can drop planned iterations. | Use fixed preallocated VUs and a fixed arrival rate; account for attempted, valid and omitted operations. No dropping work to qualify. |
| [wrk2](https://github.com/giltene/wrk2#latency-measurement) | Can measure latency from the intended send time, making scheduling delay visible. | k6's HTTP duration is not that metric. Report dropped iterations and reconcile counts; preserve raw timings, including blocked/connect times. Do not claim coordinated omission is fully eliminated. |
| [Arjay McCandless's capacity challenge](https://benchmarks.arjaythedev.com/12-dollar-server/leaderboard) | Small stateful SQLite app; a functional gate and a sustained load limit constrained by tail latency and errors. | Use a different business domain and an open-loop score. Virtual users with think time are not a unit of offered throughput and are not part of our ranking. |

## Contract v1

The seed contains IDs 1–10,000, price in integer cents = 1,000 + ID, opening stock 1,000,000 each, zero reservations. SQLite uses WAL, full synchronization, foreign keys and no external cache. Hot prepared statements, application boot caches and SQLite's page cache are allowed. No cached data or canned bodies across requests; use the same committed-state semantics and schema for every arm. SQLite v1 is a deliberate workload choice, not the only technology the harness can measure; a different database or schema is a distinct score category.

| Operation | HTTP and response |
|---|---|
| Health | `GET /health`: 200 with `{"ok":true}` after a DB query. Health is only a readiness probe, never part of scored load. |
| List | `GET /products?after=ID`: 200 with `items` containing up to 20 rows ordered by ID, strictly after the cursor. Default cursor 0, valid 0–10,000. |
| Detail | `GET /products/{id}`: 200 with current integer `id`, `price_cents` and `stock`, or 404 for a missing positive ID. The list uses the same fields. |
| Reserve | `POST /reservations`, JSON body up to 4096 bytes with integer `product_id` (1–10,000) and `qty` (1–10), `Idempotency-Key` restricted to 1–80 alphanumeric/underscore/hyphen characters. On durable success return 201 with `key`, `product_id`, `qty`. An identical replay returns 200 with the same body and no new subtraction. Reuse with different input returns 409. Invalid input returns 400; insufficient stock returns 409. |

For every product after every run: `opening_stock = current_stock + sum(committed reservation quantities)`; no orphan reservation. Compare the change in database row count with acknowledged writes. Every response is JSON, and exact field values and types used by the workload must match; whitespace or object-key ordering is not the benchmark.

- **Read:** 80% paginated listings, 20% detail.
- **Mixed:** 80% listings, 15% detail, 5% new durable reservations. Idempotent replays, conflicting keys and bad input are separately checked by preflight; this score is not a retry-storm benchmark.
- One HTTP operation per iteration, no redirects or client retry. Cycle assigned per iteration; identifiers change deterministically. Payloads are validated during load, not merely counted by HTTP status.

## Run the functional gate

Requires Bash, PHP 8.4+ with PDO SQLite, curl and the checksum-verified [k6 v1.0.0 binary](https://github.com/grafana/k6/releases/tag/v1.0.0). Use a fresh directory for each result. No cloud resources need to be provisioned for smoke.

```sh
make lint
OUT="$PWD/out-reference" make smoke-reference
composer -d kariricode install --no-dev --no-interaction --no-plugins --no-scripts --prefer-dist
OUT="$PWD/out-kariricode" make smoke-kariricode
```

Each smoke checks the API, process restart and durable replay, then exercises both profiles for five seconds and reconciles the database. Resume only against servers and networks you control. No smoke rates or latencies are an advertised capacity result.

## Run a controlled trial

1. Freeze in a campaign manifest: repo SHA, lock checksum per arm, SQLite/library/runtime patch versions, kernel, CPU model, vCPU/RAM/swap limits, server topology, HTTP/TLS/keep-alive settings, dataset checksum, rate ladder, thresholds, pairing order and exclusions. Keep the generator on a separate authorized private machine. Record its CPU, memory, socket/FD and network headroom as well as the application's CPU, RSS/peak memory, disk and error logs. Do not silently swap VPS plans, DB settings or caches.
2. For the **common-runtime** comparison, run every eligible framework using one identical server/runtime and equivalent production settings. For **stack tuning**, publish a separate table, label each exact runtime and apply the same tuning effort and resource boundary. Never label the stack table a framework-only comparison. A fair low-resource campaign may choose 1 vCPU / 2 GiB / no swap; record whether those are a whole VM or cgroup limits.
3. Warm for 60 seconds at the declared rate, then measure for 300 seconds. Use a freshly seeded copy per arm, with the same warm-up and pairing procedure; perform the contract and restart checks on a **different** seed copy. Record reservation count before and after the measured phase. `MODE=trial` refuses alternate phase durations. Run both profiles independently; no weighted aggregate.
4. Example from the load generator, with the service bound to a private address you control. After warm-up, record the database's starting reservation count before starting measure. Use unique run IDs for each arm and keep SHA-256 checksums of output files:

```sh
# Both calls use the same PROFILE, RATE, VUS and RUN_ID.
k6 run --out json=warm.raw.ndjson -e ORIGIN=http://10.0.0.5:8080 \
  -e RUN_ID=block01-a -e MODE=trial -e PROFILE=mixed -e PHASE=warm \
  -e RATE=500 -e VUS=200 -e SECONDS=60 -e SUMMARY=warm.json load.js
# Save the warm exit status and record database state (no writes yet from measurement).
k6 run --out json=measure.raw.ndjson -e ORIGIN=http://10.0.0.5:8080 \
  -e RUN_ID=block01-a -e MODE=trial -e PROFILE=mixed -e PHASE=measure \
  -e RATE=500 -e VUS=200 -e SECONDS=300 -e SUMMARY=measure.json load.js
status=$?
# On server after stopping/draining service: php fixture.php audit DB
# DELTA is the audited reservation count after measure minus the count before it.
php verdict.php measure.json "$status" "${DELTA:?Set to the measured audited row-count delta}"
```

## Run the three-arm trial across two private Linux hosts

Use a server and generator with distinct RFC1918 IPv4 addresses on an authorized private network. Install the locked fixtures and Nginx/PHP-FPM on the server and the verified k6 v1.0.0 binary on the generator. The server must have non-interactive SSH access to the generator through a preconfigured host alias with a verified host key. Permit port 8140 on the private network only from the generator; do not expose either benchmark port publicly. FastCGI stays on server loopback.

```sh
OUT="$PWD/out-private-mixed" SERVER_CPU=0 LOAD_CPU=0 \
  SERVER_IPV4=10.0.0.4 GENERATOR_IPV4=10.0.0.3 GENERATOR_SSH=bench-generator \
  NGINX_BIN=nginx FPM_BIN=php-fpm8.4 PILOT_PROFILE=mixed \
  PILOT_RATE=500 PILOT_SECONDS=300 PILOT_VUS=200 PILOT_BLOCKS=3 bash pilot.sh
```

Each arm gets a fresh database and 60 seconds of warm-up before the measured five minutes. Three blocks rotate KaririCode/Laravel/Symfony so every arm runs first, second and third once. Each CPU number is local to its own host. This driver checks that SSH reaches a distinct Linux boot instance, transfers and verifies the load script, checks private reachability, and runs the original contract and ledger verdict. Separate boot instances do not prove separate physical hardware. Record host limits, network RTT and generator headroom independently before interpreting a result. Do not compare this configuration's 200-VU cap directly with the historical 64-VU loopback pilot. This automation does not make a result publication-eligible.

### Qualifying evidence and comparison rules

- A service gate requires p95 < 100 ms, p99 < 250 ms, under 1% HTTP errors, over 99% contract-valid operations, no dropped arrivals, one request and completed iteration per attempt, and reconciliation of measured acknowledgments with persisted rows. Latency SLOs are policy defaults for this workload, not externally certified targets. k6's scheduler may include one operation at the window boundary: the report shows both the plan and the observed count, and accepts only N or N+1 with zero drops. Rates divide validated responses by the specified exposure duration, not by the fastest slice.
- Record every attempted arm. Discard a pair only under a preregistered infrastructure rule such as generator saturation or host preemption, report the reason, and rerun the entire pair. A slow or incorrect application, crash, overload or acknowledged-write mismatch is not an infrastructure exclusion. Distinguish environment-invalid runs from application failures; neither qualifies.
- Sweep a shared, predeclared rate ladder; refine in declared increments rather than reporting a best-looking transient. Preliminary runs may locate the boundary but never count as confirmatory. Run at least 3 paired blocks in counterbalanced AB/BA order at the last qualifying rate and report all passes/failures, median and range by block. Confirm the next higher rate or report a lower bound, not a maximum. Use independently repeated runs and paired run-level uncertainty for inferential claims, never treat requests in one run as independent replicates. If publishing confidence intervals across several rates or metrics, predeclare the primary comparison and correct multiplicity; a small pilot is descriptive only.
- Publish raw k6 output, test and lock hashes, dataset/hash and database audit, effective CPU/RAM limits, resource traces, trial order, per-arm failures, sustained rates and per-route tail latency. Keep user sessions and privileged production systems out of the trial. For each scored row disclose whether a third party independently reproduced it. The verdict deliberately sets `publishable: false`: local checks cannot verify external hardware isolation, generator headroom, campaign fairness or an independent reproduction.
- Evidence from this experiment does not replace the existing HTTP component comparison. It does not yet measure auth/TLS cost, multi-node behavior, paid checkouts, real traffic, full recovery after power loss, or a durability claim beyond the configured SQLite behavior and observed process restart.

## PHP peers and local common-runtime pilot

The Laravel 13.47.0 arm uses the real [Laravel application bootstrap and HTTP lifecycle](https://laravel.com/docs/13.x/lifecycle) with registered routes. The Symfony 8.2.2 arm uses [FrameworkBundle and MicroKernelTrait](https://symfony.com/doc/current/configuration/micro_kernel_trait.html) with a non-debug kernel. Both execute the same PDO catalog and persistence logic as KaririCode. These are minimal production-mode applications for this specific API, not full starter distributions with unrelated features enabled. The earlier comparison of components used different dependencies and a different workload; those results do not transfer here. Composer locks record all concrete versions; no advisory exclusion is needed for the new adapters.

```sh
composer -d laravel install --no-dev --no-interaction --no-plugins --no-scripts --prefer-dist
composer -d symfony install --no-dev --no-interaction --no-plugins --no-scripts --prefer-dist
OUT="$PWD/out-laravel" make smoke-laravel
OUT="$PWD/out-symfony" make smoke-symfony
# Use different allowed CPUs; set NGINX_BIN and FPM_BIN when not on PATH.
OUT="$PWD/out-pilot" SERVER_CPU=0 LOAD_CPU=2 bash pilot.sh
```

`pilot.sh` runs Nginx plus four PHP-FPM workers on one logical CPU, PHP OPcache enabled and JIT off, and k6 on another logical CPU. It binds HTTP and FastCGI to loopback only, uses fresh SQLite databases and rotates the three application arms for each workload. It stores dataset hashes, environment and order, k6 summaries, status, audit logs and verdicts. Default: three blocks, one offered rate of 200 operations/s, 5-second warm-up and 10-second measured windows. For production use, never deploy these small fixtures or expose FastCGI directly. The pilot has no isolated generator, enforced RAM limit, or boundary sweep. At a fixed offered rate, identical valid throughput means all accepted the same load, not that they have equal maximum capacity. Treat latency numbers as exploratory, not as a ranking or marketing claim.

See the [common persistent-runtime experiment](persistent/README.md) for the ReactPHP comparison.

## Engineering and measurement gates

Use `make lint verify-locks` for the PHP and Bash sources and the four independent Composer locks. Advisory checks use the locks, not floating dependency resolution; exact framework pins are intentional. The Examples workspace uses a checksum-pinned [KaririCode DevKit 1.8.0](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.8.0) credential scan in CI. The workspace manifest anchors project discovery; it is not a fifth benchmark adapter. Run the same command from the repository root with a verified PHAR: `php /path/to/kcode.phar --no-docker secret:scan`. Do not substitute the component-library assurance profiles for the fixture-specific contract, recovery and load checks.

The persistent runner distinguishes the warm-up, measured request gate and exact durable ledger. Inspect all three before reporting a result. See [methodology and interpretation](METHODOLOGY.md).
