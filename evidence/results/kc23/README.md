# KC-23 · HTTP component comparison, 13 December 2026

[Method and rerun instructions](../../comparison/README.md) · [Full evidence ZIP](comparison-evidence.zip) · [CI run](https://github.com/KaririCode-PHP/examples/actions/runs/49174933407) · [PR 18](https://github.com/KaririCode-PHP/examples/pull/18)

In these 15 matched trials the KaririCode assembly completed fewer requests per second than both alternatives in every pair. It also had the highest median round p95 at each concurrency. The separate persistent probe gave a different result. Measure registration and boot costs separately before attributing a difference to routing, the framework kernel or any specific algorithm.

## Full HTTP series

Five paired rounds per concurrency, rotating order, 30 seconds of warmup then 60 seconds plus drain per adapter. Across 494,380 measured responses the suite verified 134,816 expected 4xx and zero unexpected responses. The median rate includes expected rejections. No p95 service target was supplied.

| Clients | Assembly | Median req/s | Min–max req/s | Median round p95 ms | Median PHP CPU ms/op |
|---:|---|---:|---:|---:|---:|
| 1 | KaririCode | 134.04 | 100.19–195.18 | 12.841 | 6.383 |
| 1 | Laravel | 152.93 | 122.88–203.33 | 11.216 | 5.472 |
| 1 | Symfony | 238.83 | 184.72–304.64 | 8.777 | 3.164 |
| 16 | KaririCode | 114.35 | 95.58–185.38 | 155.736 | 7.774 |
| 16 | Laravel | 139.61 | 120.35–212.41 | 125.479 | 6.219 |
| 16 | Symfony | 220.66 | 182.32–324.73 | 84.588 | 3.635 |
| 64 | KaririCode | 146.86 | 104.06–152.82 | 444.666 | 6.053 |
| 64 | Laravel | 182.20 | 126.97–187.33 | 360.821 | 4.812 |
| 64 | Symfony | 302.72 | 192.48–308.17 | 219.198 | 2.719 |

Each trial used one Linux runner for all three adapters. Five CPU models appeared across runners. Differences between concurrency levels include machine variation. The load generator used a separate logical CPU on the same host and consumed at most 0.066 core rounded to three decimals. The closed-loop workload queues at a single PHP development server. The numbers include rebuilding 1,005 routes on every HTTP request. They cannot establish a general framework ranking or forecast production throughput.

## Persistent probe

Across five rounds of 10,000 measured dispatches per adapter, median round mean time was 244.88 µs for KaririCode, 292.07 µs for Laravel and 291.05 µs for Symfony. No tenant mismatch occurred. First-to-last RSS did not increase in any measured window series. The probe reuses one process, one connection and one route table for alternating tenants, missing credentials and a missing order. HTTP networking and the other routes are outside this probe. FPM, Spiral and concurrent worker drivers require separate equivalent configurations.

## Recheck

PHP 8.4.28, OPcache CLI disabled, JIT off, PostgreSQL 17.12, Python 3.12.3. Composer pinned KaririCode framework 4.4.0, router 4.2.0, Laravel framework 12.77.0 and Symfony HttpKernel 7.4.26. The CI checkout was the GitHub test merge d7d960f8feebe20dc8e78a7c87be506bb9a9a202 for head c1b02efa06831ad94c0a11b9274932cbf862fce1. The integrated code is 11e6620123cbe088561d390290cf7057fc533cb5. Each environment file includes source and lock hashes. The downloadable artifact contains synthetic measurements only.

From the repository root run

```bash
set -euo pipefail
zip=results/kc23/comparison-evidence.zip
echo "e543a87beebcedc3d9aa2a649c05215366ddfd9514e16647e3b65a2cd478e806  $zip" | sha256sum -c -
out="$(mktemp -d)"
unzip -q "$zip" -d "$out"
python3 -B comparison/report.py "$out" | diff - "$out/summary.txt"
```

Earlier development runs exposed a working-directory dependency and an order-dependent 4xx check. The corrected revision reran the entire matrix. No failed or short runs are pooled into these results. Independent reproduction on controlled hardware is still needed before external performance claims.

## Scenario detail

Median of five per-round p95 values in milliseconds. Each case shares the same queue and workload mix. For example, with one client KaririCode had lower median p95 on the two route probes than Laravel, while its mixed workload p95 was higher.

| Clients | Case | KaririCode | Laravel | Symfony |
|---:|---|---:|---:|---:|
| 1 | json | 5.767 | 4.113 | 3.037 |
| 1 | static | 5.687 | 8.539 | 4.462 |
| 1 | dynamic | 5.831 | 8.458 | 4.395 |
| 1 | valid | 5.730 | 4.065 | 1.992 |
| 1 | invalid | 5.697 | 3.979 | 1.944 |
| 1 | allowed | 5.681 | 3.962 | 1.943 |
| 1 | denied | 5.668 | 3.900 | 1.937 |
| 1 | order-a | 13.041 | 12.038 | 8.842 |
| 1 | order-b | 13.867 | 12.323 | 9.284 |
| 1 | missing | 13.584 | 12.060 | 9.328 |
| 1 | pipeline | 6.955 | 5.335 | 2.922 |
| 16 | json | 158.966 | 128.736 | 87.241 |
| 16 | static | 150.492 | 125.367 | 81.886 |
| 16 | dynamic | 141.719 | 121.628 | 75.864 |
| 16 | valid | 133.143 | 113.275 | 67.691 |
| 16 | invalid | 132.353 | 112.767 | 67.274 |
| 16 | allowed | 132.230 | 112.150 | 66.946 |
| 16 | denied | 131.785 | 106.965 | 64.345 |
| 16 | order-a | 140.525 | 109.855 | 69.941 |
| 16 | order-b | 149.221 | 118.906 | 78.445 |
| 16 | missing | 158.481 | 127.728 | 86.714 |
| 16 | pipeline | 158.877 | 128.431 | 87.142 |
| 64 | json | 446.256 | 354.898 | 217.180 |
| 64 | static | 446.307 | 359.000 | 219.111 |
| 64 | dynamic | 446.302 | 362.986 | 221.023 |
| 64 | valid | 446.384 | 363.052 | 221.061 |
| 64 | invalid | 446.319 | 362.985 | 221.064 |
| 64 | allowed | 439.664 | 356.797 | 215.321 |
| 64 | denied | 432.750 | 350.645 | 209.489 |
| 64 | order-a | 433.305 | 350.907 | 209.562 |
| 64 | order-b | 439.548 | 356.828 | 215.175 |
| 64 | missing | 445.965 | 362.779 | 220.855 |
| 64 | pipeline | 446.408 | 358.787 | 219.026 |
