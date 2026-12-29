# Compiled container experiment

This opt-in benchmark uses the Framework and the Dependency Injection that the Orders fixture locks. A JSON handler resolves the same two transient services per logical request. The dynamic arm registers the service classes; the compiled arm loads identical definitions generated before measurement. Both arms boot the application, run the same provider registration and boot methods, restore the same runtime-only value, and verify every response body and status. No application default is changed.

From the Orders fixture directory:

~~~sh
composer install --no-dev --no-interaction --no-plugins --no-scripts
bash benchmarks/run-compiled-container.sh /tmp/orders-compiled-results
php benchmarks/report-compiled-container.php /tmp/orders-compiled-results
~~~

PHP 8.4 or later with CLI OPcache is required for the measured configuration. Linux users may set BENCH_CPU to an allowed logical CPU for both arms. Each arm runs in a fresh worker per block, with 200 warmups, 600 measurements and twelve alternated pairs. Raw CSV columns are arm, boot ns, first dispatch on a fresh graph ns, and dispatch on a reused graph ns. Package loading and deploy-time compilation are outside these measurement windows; the result is not a cold process, HTTP network or production capacity comparison.

## Results

With Framework 6.1.0, Dependency Injection 5.1.0 and PHP 8.4.28 with CLI OPcache and JIT off, the local pilot of 21 December 2026 measured paired P95 improvements of 33.5% for application boot, 48.7% for first dispatch and 33.4% for warm dispatch. Median P95 went from 20.47 to 13.56 microseconds for boot, 11.26 to 5.95 for first dispatch and 5.46 to 3.62 for warm dispatch.

On 29 December 2026 the same commands ran three times with Framework 6.6.1, Dependency Injection 5.4.1 and PHP 8.4.29, on one logical CPU of another machine (Linux x86_64 under WSL2, Intel Core i7-13620H) that other work shared. Each row is one run of twelve pairs: the median P95 in microseconds, dynamic then compiled, and the median change of the pairs.

| Run | Boot | First dispatch | Warm dispatch |
| --- | --- | --- | --- |
| 1 | 27.85 to 18.00, −43.3% | 14.27 to 8.59, −52.3% | 7.69 to 4.13, −40.8% |
| 2 | 42.77 to 23.42, −45.0% | 21.95 to 10.14, −50.9% | 11.94 to 5.88, −44.8% |
| 3 | 30.32 to 15.06, −42.1% | 15.57 to 6.75, −49.5% | 8.86 to 4.93, −40.8% |

Compare only the two arms of one run. The two dates differ in machine, PHP and library versions, so their times do not show what the new releases changed. These numbers are specific to a small class-to-class graph. A production graph with runtime factories or no per-request service resolution can behave differently. Concurrent HTTP and checkout admission are separate experiments.
