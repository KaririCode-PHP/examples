# Three skeletons, two endpoints

What an application costs before its own code does anything: the skeleton that `kcli new` writes, next to
`symfony/skeleton` and `laravel/laravel`, each with the same two endpoints.

| Request | Answer in the three |
|---|---|
| `GET /health` | 200 `{"status":"ok"}` |
| `POST /subscriptions`, with spaces and capitals to clean | 200 `{"email":"ana@example.com","name":"Ana Souza"}` |
| `POST /subscriptions`, with a wrong email and no name | 422, each in the format of its framework |

## Result

2026-12-23, PHP-FPM 8.4.29, medians of five rounds. The columns are the application of kcli 5.6.0 with
kariricode/framework 6.5.0, symfony/framework-bundle 8.2.2 and laravel/framework 13.49.0; every version is in
[versions](results/2026-12-23-versions.txt), and every line in [results](results/2026-12-23-php-8.4.29.jsonl).

| | KaririCode | KaririCode, `src/` scanned | Symfony | Laravel |
|---|---:|---:|---:|---:|
| instructions, `GET /health` | 1,382,523 | 1,623,396 | 1,799,469 | 4,900,558 |
| instructions, `POST` accepted | 2,421,851 | 2,655,940 | 3,392,233 | 6,039,969 |
| instructions, `POST` refused | 2,394,890 | 2,629,710 | 4,204,505 | 6,715,367 |
| first request, OPcache empty, ms | 62.1 | 59.7 | 139.7 | 204.1 |
| `GET /health`, P50 / P95 / P99, µs | 779 / 2,526 / 2,957 | 901 / 2,728 / 3,248 | 1,178 / 2,943 / 3,659 | 2,873 / 6,557 / 7,452 |
| `POST` accepted, P50 / P95 / P99, µs | 1,197 / 3,532 / 4,134 | 1,271 / 3,657 / 4,357 | 2,181 / 4,931 / 5,980 | 3,661 / 7,643 / 8,832 |
| `POST` refused, P50 / P95 / P99, µs | 1,160 / 3,484 / 4,016 | 1,258 / 3,590 / 4,214 | 2,738 / 5,902 / 7,068 | 4,370 / 8,892 / 10,134 |
| requests per second, 4 at once, 2 workers | 2,323 | 1,939 | 1,455 | 912 |
| the same load, P50 / P95 / P99, µs | 1,632 / 2,271 / 3,108 | 1,952 / 2,648 / 3,215 | 2,600 / 3,776 / 4,412 | 4,175 / 5,867 / 7,486 |
| peak memory of a worker, MiB | 23.3 | 23.4 | 28.4 | 39.8 |

KaririCode executes 23% fewer instructions than Symfony on `GET /health`, 29% fewer on a `POST` that it accepts
and 43% fewer on one that it refuses. Against Laravel they are 72%, 60% and 64% fewer.

Compiling the container saves 9% to 15% of the instructions here, with five classes in `src/`. The scan grows with
the application.

## What the bootstrap was costing

The first run of this comparison found the skeleton of KaririCode behind Symfony on `GET /health`. The application of
kcli 5.5.0 takes [3.45 million instructions](results/2026-12-23-php-8.4.29-kcli-5.5.0.jsonl) there, against 1.80:
Composer's `installed.json` was read on every request. That of 5.6.0, which has
[cli#60](https://github.com/KaririCode-PHP/cli/pull/60), takes 60% fewer, and 46% fewer on the `POST`.

## Run it

Linux, PHP 8.4 or 8.5 with PHP-FPM, OPcache, mbstring and dom, Composer 2, and Valgrind for `count`:

```bash
bin/skeletons.sh 5.6.0 /tmp/skeletons
php bin/skeletons.php check /tmp/skeletons
php bin/skeletons.php count /tmp/skeletons > results.jsonl       # about 2 minutes
for round in 1 2 3 4 5; do php bin/skeletons.php measure /tmp/skeletons $round >> results.jsonl; done
php bin/skeletons.php report results.jsonl
```

## How it is measured, and what it does not say

- The three have the same PHP-FPM, of the image `php:8.4-fpm`: two workers, OPcache without timestamps, no JIT, no
  preloading, the same sizes. pcov and Xdebug are switched off where they are installed: pcov alone adds 68% to 97%
  to the instructions. Each skeleton has its own guide for production applied: no development packages, an
  authoritative class map, and the container, the routes and the configuration compiled where it has them.
- The order of the skeletons rotates with the round, and each round starts a new PHP-FPM. The client speaks FastCGI,
  so no web server is in the numbers.
- The instructions repeat within 0.1% on one build and are the numbers to compare. The times are of a container with
  two processors of a laptop (Intel Core i7, WSL 2) that the client and PHP-FPM share, so they say which is faster
  and not how fast yours will be. With one request at a time the P95 and the P99 are mostly of that machine: with
  the client and PHP-FPM on one processor, the P95 of `GET /health` halves.
- It is a floor, and not an application: no database, session, log or template. Symfony and Laravel bring services
  that this skeleton adds with `kcli add`, and an application that uses them pays for them in the three.
- No long-running runtime is measured. There a boot is paid once, and this difference mostly goes away.
