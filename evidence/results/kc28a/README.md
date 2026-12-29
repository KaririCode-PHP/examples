# KC-28A · Compiled routes

[Verified CI run](https://github.com/KaririCode-PHP/examples/actions/runs/49182863484)
for [PR 23](https://github.com/KaririCode-PHP/examples/pull/23), head
`f99e57a233061533e9f1f6f5cdcae5c8bc56eb4e`.
See the [protocol and reproduction commands](../../comparison/README.md).
The comparison-evidence artifact contains per-round metadata and histograms.
The run is from 14 December 2026, with KaririCode Framework 4.4.0 and
Router 4.2.0, Laravel 12.77.0 and Symfony HttpKernel 7.4.26
([lock](https://github.com/KaririCode-PHP/examples/blob/c662d27/comparison/composer.lock)).

The verifier accepted both profiles, five rounds per client count and
eleven cases per assembly with zero unexpected responses. OPcache was
active on the HTTP server for every assembly. The rate includes expected
4xx responses. Each cell gives the median rate or median round p95.
Dynamic and compiled runs shared the runner within each pair.

| Clients | Assembly | Dynamic req/s | Compiled req/s | Dynamic p95 ms | Compiled p95 ms |
| ---: | --- | ---: | ---: | ---: | ---: |
| 1 | KaririCode | 147.52 | 402.97 | 11.276 | 6.624 |
| 1 | Laravel | 178.69 | 326.83 | 9.483 | 7.156 |
| 1 | Symfony | 292.34 | 406.42 | 7.237 | 6.569 |
| 16 | KaririCode | 150.39 | 435.40 | 117.157 | 45.883 |
| 16 | Laravel | 188.40 | 346.50 | 91.118 | 55.400 |
| 16 | Symfony | 306.20 | 432.91 | 59.662 | 46.260 |
| 64 | KaririCode | 137.59 | 371.40 | 487.988 | 181.747 |
| 64 | Laravel | 160.33 | 287.93 | 415.885 | 232.552 |
| 64 | Symfony | 250.30 | 369.99 | 281.345 | 185.080 |

KaririCode reached 2.70–2.90 times its dynamic median rate. Compiled
KaririCode and Symfony ranges overlap at all three loads. At 16 clients
the respective ranges were 413.42–440.43 and 421.93–441.86 req/s.
The small gap between medians does not establish a reliable lead.
Controller resolution and artifact digest costs differ between assemblies.
These results describe the reference application with 1,005 routes and
one PHP development server. Production capacity remains unverified.
