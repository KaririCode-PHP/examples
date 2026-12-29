# KC-28I · Optimized HTTP under concurrent load

[Run 49350227625](https://github.com/KaririCode-PHP/examples/actions/runs/49350227625)
of 14 December 2026 on [PR #34](https://github.com/KaririCode-PHP/examples/pull/34) verified
57,009,739 measured responses, including 7,750,216 expected 4xx responses.
The candidate increased throughput and reduced both p95 and p99 in all
30 same-runner pairs. At 64 clients, median paired throughput improved by
8.70% in the mixed workload and 13.81% in the quote workload. End-of-run
RSS showed no consistent decrease.

The base rows use kariricode/http v4.2.0. The candidate uses
[KC-28H](https://github.com/KaririCode-PHP/http/commit/f4d965a54040b08780edfdc7224dde6a6a4650e3).
Both sides use the same fixtures, the same framework (commit 3b2288a, after
4.4.0) and the same runtime (commit d29b2cb, after 4.1.0). Each table below
reports medians of five runs. Compare profiles within the same workload.

## Eleven-case framework adapter mix

| Clients | Profile | Responses/s | p95 ms | p99 ms | End RSS MiB |
|---:|---|---:|---:|---:|---:|
| 1 | kariricode_base | 7,602 | 0.365 | 0.387 | 70.09 |
| 1 | kariricode | 8,242 | 0.351 | 0.373 | 70.02 |
| 1 | laravel | 5,466 | 0.441 | 0.472 | 77.63 |
| 1 | symfony | 6,835 | 0.383 | 0.408 | 70.29 |
| 16 | kariricode_base | 10,342 | 2.752 | 3.458 | 70.17 |
| 16 | kariricode | 11,040 | 2.593 | 3.263 | 69.96 |
| 16 | laravel | 7,105 | 3.975 | 5.070 | 77.75 |
| 16 | symfony | 9,197 | 3.113 | 4.041 | 70.45 |
| 64 | kariricode_base | 10,664 | 7.340 | 11.783 | 70.15 |
| 64 | kariricode | 11,741 | 6.977 | 10.553 | 70.23 |
| 64 | laravel | 7,127 | 10.669 | 16.555 | 77.68 |
| 64 | symfony | 9,295 | 8.500 | 13.532 | 70.46 |

## Runtime conversion and starter quote

| Clients | Profile | Responses/s | p95 ms | p99 ms | End RSS MiB |
|---:|---|---:|---:|---:|---:|
| 1 | runtime_base | 11,465 | 0.102 | 0.110 | 65.07 |
| 1 | runtime | 12,532 | 0.095 | 0.102 | 65.21 |
| 16 | runtime_base | 19,196 | 1.546 | 1.579 | 65.16 |
| 16 | runtime | 22,242 | 1.331 | 1.363 | 65.20 |
| 64 | runtime_base | 19,558 | 3.259 | 6.421 | 65.72 |
| 64 | runtime | 22,489 | 2.844 | 5.576 | 65.57 |

## Same-runner changes

Each pair uses 100 × (candidate / base − 1). The table reports the
median of five changes, which can differ from the percentage change
between the two independent medians above. Lower latency is better.

| Clients | Profile | Rate change | Rate range across pairs | Faster pairs | p95 change | p99 change |
|---:|---|---:|---:|---:|---:|---:|
| 1 | kariricode | +7.01% | +5.03% to +9.82% | 5/5 | -3.84% | -3.93% |
| 1 | runtime | +9.21% | +8.81% to +10.03% | 5/5 | -7.77% | -7.27% |
| 16 | kariricode | +7.27% | +5.68% to +13.47% | 5/5 | -6.56% | -5.64% |
| 16 | runtime | +14.93% | +10.36% to +16.77% | 5/5 | -12.41% | -13.32% |
| 64 | kariricode | +8.70% | +6.73% to +10.96% | 5/5 | -7.69% | -9.25% |
| 64 | runtime | +13.81% | +12.61% to +15.40% | 5/5 | -12.47% | -12.63% |

## Reproduction and scope

[Commit a566424](https://github.com/KaririCode-PHP/examples/tree/a566424/persistent#kc-28i-paired-mode)
has the harness, its instructions and both locks as measured. The paired
mode is no longer on `main`, because HTTP 4.2.0 needs `kariricode/exception` 2.
Each concurrency level used five separate hosted runners. Each runner
cycled through six profiles with a fresh PHP process per profile, 30 seconds
of warmup and 60 seconds of measurement plus drain. The order of the two
KaririCode versions reversed on even rounds. With only five pairs per load,
treat small differences and isolated tail spikes cautiously.

The shared HTTP/1.1 fixture has one serial PHP dispatcher and closed-loop
clients on the same host. End-to-end timings include queueing and client
validation. The mixed comparison uses compiled adapters, PostgreSQL, Laravel
12.77.0 and Symfony HttpKernel 7.4.26. The quote comparison calls the runtime
adapter with Swoole-shaped arrays and the starter's ReleaseWorker. It has
no database or identity lookup. Neither workload measures a production
deployment. The [KC-28H probe](../kc28h/README.md) measured in-process PHP
construction and JSON handling only.

Download the persistent-evidence artifact while retained by GitHub for
histograms and source metadata. The [CSV](measurements.csv) preserves the
90 verified window summaries. Rebuild these tables from this directory with
`python3 summarize.py`.

## Independent integration check

The probe is separate from the measurements above. Its
[Composer lock](composer.lock) has the current releases, Framework 6.6.1,
HTTP 6.3.0 and Runtime 6.3.0. Use this fixture only for testing. Until
commit 57a2150 the lock selected the commits of the optimized benchmark.

```bash
composer install --no-plugins --no-scripts
python3 probe.py
```

The [probe](probe.py) compares the installed references with the lock, starts PHP's
loopback development server, and sends binary requests through the runtime's
PHP-FPM driver and the framework HttpKernel. It checks seven sizes from
zero to 1 MiB, including exactly 64 KiB and one byte above, per-request
headers, and an empty 404. This exercises the SAPI path without a PHP-FPM
process pool.
