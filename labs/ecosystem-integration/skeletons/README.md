# Three skeletons, two endpoints

What an application costs before its own code does anything: the skeleton that `kcli new` writes, next to
`symfony/skeleton` and `laravel/laravel`, each with the same two endpoints.

| Request | Answer in the three |
|---|---|
| `GET /health` | 200 `{"status":"ok"}` |
| `POST /subscriptions`, with spaces and capitals to clean | 200 `{"email":"ana@example.com","name":"Ana Souza"}` |
| `POST /subscriptions`, with a wrong email and no name | 422, each in the format of its framework |

## Result

2026-12-23, PHP-FPM 8.4.28, medians of five rounds. The columns are kariricode/framework 6.4.0 with the bootstrap
of [cli#60](https://github.com/KaririCode-PHP/cli/pull/60), symfony/framework-bundle 8.2.2 and laravel/framework
13.49.0; every version is in [versions](results/2026-12-23-versions.txt), and every line in
[results](results/2026-12-23-php-8.4.28.jsonl).

| | KaririCode | KaririCode, `src/` scanned | Symfony | Laravel |
|---|---:|---:|---:|---:|
| instructions, `GET /health` | 3,572,155 | 3,779,932 | 3,533,587 | 10,815,099 |
| instructions, `POST` accepted | 5,512,699 | 5,698,304 | 6,573,375 | 13,170,255 |
| instructions, `POST` refused | 5,476,005 | 5,661,535 | 8,060,074 | 14,660,878 |
| first request, OPcache empty, ms | 40.8 | 44.0 | 98.1 | 157.9 |
| `GET /health`, P50 / P95 / P99, µs | 886 / 1,198 / 1,297 | 912 / 1,040 / 1,194 | 998 / 1,498 / 1,706 | 2,616 / 3,888 / 4,911 |
| `POST` accepted, P50 / P95 / P99, µs | 1,331 / 1,857 / 2,091 | 1,341 / 1,522 / 1,954 | 1,795 / 2,579 / 2,804 | 3,140 / 4,674 / 5,776 |
| `POST` refused, P50 / P95 / P99, µs | 1,303 / 1,808 / 1,962 | 1,314 / 1,459 / 1,764 | 2,191 / 3,227 / 3,524 | 3,688 / 5,469 / 6,592 |
| requests per second, 4 at once, 2 workers | 1,605 | 1,577 | 1,076 | 613 |
| the same load, P50 / P95 / P99, µs | 2,356 / 3,270 / 3,762 | 2,469 / 3,098 / 3,843 | 3,481 / 5,419 / 6,207 | 6,179 / 8,460 / 9,603 |
| peak memory of a worker, MiB | 26.6 | 26.9 | 31.2 | 42.7 |

On `GET /health` KaririCode and Symfony execute the same number of instructions, within 1.1%. On the `POST`,
KaririCode executes 16% fewer than Symfony when it accepts and 32% fewer when it refuses, and 58% and 63% fewer
than Laravel.

Compiling the container saves 3% to 5% of the instructions here, with five classes in `src/`. The scan grows with
the application.

## What the bootstrap was costing

The first run of this comparison found the skeleton of KaririCode behind Symfony on `GET /health`, with 6.43 million
instructions against 3.59. Composer's `installed.json` was read on every request. Two changes of
[cli#60](https://github.com/KaririCode-PHP/cli/pull/60) took 44% away, and 33% of the `POST`.

## Run it

Linux, PHP 8.4 or 8.5 with PHP-FPM, OPcache, mbstring and dom, Composer 2, and Valgrind for `count`:

```bash
bin/skeletons.sh 'dev-perf/boot-reads-less' /tmp/skeletons       # kcli 5.6.0 when it is released
php bin/skeletons.php check /tmp/skeletons
php bin/skeletons.php count /tmp/skeletons > results.jsonl       # about 2 minutes
for round in 1 2 3 4 5; do php bin/skeletons.php measure /tmp/skeletons $round >> results.jsonl; done
php bin/skeletons.php report results.jsonl
```

## How it is measured, and what it does not say

- The three have the same PHP-FPM: two workers, OPcache without timestamps, no JIT, no preloading, the same sizes.
  Each has its own guide for production applied: no development packages, an authoritative class map, and the
  container, the routes and the configuration compiled where it has them.
- The order of the skeletons rotates with the round, and each round starts a new PHP-FPM. The client speaks FastCGI,
  so no web server is in the numbers.
- The instructions repeat within 0.1% on one build and are the numbers to compare. The times are of a virtual
  machine with two processors (Intel Xeon at 2.30 GHz) that the client and PHP-FPM share, so they say which is
  faster and not how fast yours will be.
- It is a floor, and not an application: no database, session, log or template. Symfony and Laravel bring services
  that this skeleton adds with `kcli add`, and an application that uses them pays for them in the three.
- No long-running runtime is measured. There a boot is paid once, and this difference mostly goes away.
