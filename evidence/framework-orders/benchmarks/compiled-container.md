# Compiled container experiment

This opt-in benchmark uses the locked Framework 6.1.0 and Dependency Injection 5.1.0 from the Orders fixture. A JSON handler resolves the same two transient services per logical request. The dynamic arm registers the service classes; the compiled arm loads identical definitions generated before measurement. Both arms boot the application, run the same provider registration and boot methods, restore the same runtime-only value, and verify every response body and status. No application default is changed.

From the Orders fixture directory:

~~~sh
composer install --no-dev --no-interaction --no-plugins --no-scripts
bash benchmarks/run-compiled-container.sh /tmp/orders-compiled-results
php benchmarks/report-compiled-container.php /tmp/orders-compiled-results
~~~

PHP 8.4 or later with CLI OPcache is required for the measured configuration. Linux users may set BENCH_CPU to an allowed logical CPU for both arms. Each arm runs in a fresh worker per block, with 200 warmups, 600 measurements and twelve alternated pairs. Raw CSV columns are arm, boot ns, first dispatch on a fresh graph ns, and dispatch on a reused graph ns. Package loading and deploy-time compilation are outside these measurement windows; the result is not a cold process, HTTP network or production capacity comparison.

On PHP 8.4.28 with CLI OPcache and JIT off, the local pilot measured paired P95 improvements of 33.5% for application boot, 48.7% for first dispatch and 33.4% for warm dispatch. Median P95 went from 20.47 to 13.56 microseconds for boot, 11.26 to 5.95 for first dispatch and 5.46 to 3.62 for warm dispatch. These numbers are specific to a small class-to-class graph. A production graph with runtime factories or no per-request service resolution can behave differently. Concurrent HTTP and checkout admission are separate experiments.
