# KC-28E · Persistent HTTP results

[Run 49257517604](https://github.com/KaririCode-PHP/examples/actions/runs/49257517604)
on [PR #28](https://github.com/KaririCode-PHP/examples/pull/28) at head
`8eb96dfeb33e4c0946393d52bdc8e03980b8d52b` verified 43,270,743 measured responses,
including 5,878,213 expected 4xx responses. The persistent-evidence artifact
contains the histograms and measurements.csv while retained by GitHub.
The run is from 14 December 2026. The adapters used KaririCode Framework
4.4.0 and Router 4.2.0, Laravel 12.77.0 and Symfony HttpKernel 7.4.26
([lock](https://github.com/KaririCode-PHP/examples/blob/8e96fe6/comparison/composer.lock)). The starter used Framework
4.4.0 and HTTP 4.2.0 ([lock](https://github.com/KaririCode-PHP/examples/blob/8e96fe6/framework-orders/composer.lock)).

Each row shows medians across five rounds, with the full throughput range.
The verifier recomputed each round’s percentiles from microsecond histograms.
CPU percentages refer to one logical CPU per process. Median RSS change
during measurement was zero for every row. Endpoint samples miss transient
peaks and a minute of measurement cannot establish long-term memory stability.

## Compiled adapters

The [shared HTTP fixture](../../persistent/README.md) runs eleven cases
with 1,005 routes and a reused PostgreSQL connection. Throughput includes
expected rejections. KaririCode had the highest median throughput and lowest
p95 and p99 at each client count in this mix.

| Clients | Profile | Responses/s | Min–max responses/s | p95 ms | p99 ms | End RSS MiB | Server CPU % | Client CPU % |
|---:|---|---:|---:|---:|---:|---:|---:|---:|
| 1 | kariricode | 7918.329 | 3932.79–9318.75 | 0.359 | 0.382 | 69.977 | 41.4 | 20.092 |
| 1 | laravel | 5395.985 | 2946.18–6517.63 | 0.441 | 0.472 | 77.602 | 57.05 | 14.327 |
| 1 | symfony | 6766.225 | 3457.01–7934.24 | 0.382 | 0.407 | 70.465 | 49.45 | 17.344 |
| 16 | kariricode | 8152.719 | 7970.89–13616.58 | 3.495 | 4.02 | 69.879 | 48.315 | 20.098 |
| 16 | laravel | 5564.558 | 5508.83–8125.67 | 5.144 | 5.791 | 77.676 | 63.848 | 14.867 |
| 16 | symfony | 6867.564 | 6758.9–10225.47 | 4.13 | 4.722 | 70.402 | 56.381 | 17.99 |
| 64 | kariricode | 13564.406 | 11677.13–13588.85 | 7.019 | 7.89 | 69.852 | 52.197 | 26.989 |
| 64 | laravel | 7156.109 | 7083.25–7969.93 | 10.587 | 15.545 | 77.648 | 64.139 | 16.044 |
| 64 | symfony | 9675.334 | 9537.32–9955.57 | 8.405 | 10.924 | 70.27 | 58.559 | 22.625 |

## Starter quote

Both profiles reuse PHP. Boot rebuilds the compiled application per request.
The worker reuses it for a single successful quote without database or
identity work. At 16 clients the ratio of median rates was 47.9×.
This pair has a different workload from the adapters above.

| Clients | Profile | Responses/s | Min–max responses/s | p95 ms | p99 ms | End RSS MiB | Server CPU % | Client CPU % |
|---:|---|---:|---:|---:|---:|---:|---:|---:|
| 1 | boot | 434.805 | 346.47–800.9 | 2.441 | 3.403 | 75.918 | 97.998 | 2.25 |
| 1 | worker | 14881.747 | 6458.87–19528.87 | 0.082 | 0.088 | 64.871 | 69.933 | 32.666 |
| 16 | boot | 403.604 | 384.17–917.25 | 73.56 | 74.916 | 75.98 | 99.998 | 1.392 |
| 16 | worker | 19320.134 | 18478.24–33785.84 | 1.524 | 1.564 | 64.938 | 99.882 | 41.266 |
| 64 | boot | 922.567 | 493.86–931.06 | 72.417 | 135.638 | 77.918 | 99.987 | 3.099 |
| 64 | worker | 33266.357 | 32874.93–33346.16 | 1.958 | 3.762 | 64.996 | 99.913 | 70.325 |

## Interpretation

Each round and client count ran on a separate hosted runner. At one client,
KaririCode ranged from 3,933 to 9,319 responses/s. Compare profiles within
paired rounds in the CSV before attributing changes to concurrency.
The loopback server dispatches serially and clients wait for each response.
These measurements describe this fixture only. Production capacity and SLO
compliance require testing with the deployment stack and actual arrivals.
