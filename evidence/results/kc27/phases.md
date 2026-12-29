# KC-23 · Why route count and server cache matter

The [original series](../kc23/README.md) rebuilt 1,005 routes per HTTP request.
This follow-up isolates that cost. The strongest local finding is that
constructing the KaririCode adapter dominates at high route counts with warm
OPcache. Reusing a compiled table removed most of that time in this workload.
It does not establish the cause of every difference on the original runners.

## Protocol

[Instrumented replay](../../comparison/phases.py) on Linux x86_64, AMD EPYC
9V74, PHP 8.4.27, PostgreSQL 17.12 over a local socket, Python 3.12.14.
[Comparison lock of that day](https://github.com/KaririCode-PHP/examples/blob/11e6620/comparison/composer.lock)
with Framework 4.4.0 and Router 4.2.0, SHA-256
`f4d547b58492a0daeb1377c3b7923bc3cd7c35d49d3dc2d7a7743f163be45ec2`.

One sequential loopback client. Each profile uses 1, 100 and 500 route pairs
plus five fixed routes. Keep the last paths including index 499. Rotate four
assemblies over four rounds, restarting the server each time. Warm each with
11 requests then replay three cycles of 11 cases. Check status, JSON content
type and exact body, including expected errors. All 4,752 measured requests
passed. This short diagnostic measures latency without concurrent queueing.
It cannot replace the sustained throughput or tail latency study.

[Round and pooled medians](medians.csv) are in ns. Wall time includes HTTP
and server overhead. Load covers requiring adapters and Composer. Build covers
adapter creation including registration or cache lookup. Dispatch includes
request creation, deferred autoloading, matching, application work, database
access where relevant and response creation. Separate medians do not add up.

## Results at 1,005 routes

Median milliseconds. The cached row uses the same KaririCode kernel and
handlers with Router 4.2.0 CachedMatcher and a private PhpFileStore.
The other adapters retain their original registration strategy.

| Server profile | Assembly | Wall | Load | Build | Dispatch |
| --- | --- | ---: | ---: | ---: | ---: |
| Original flags | KaririCode | 6.098 | 0.069 | 5.045 | 0.129 |
| Original flags | Laravel | 4.781 | 0.066 | 3.210 | 0.543 |
| Original flags | Symfony | 2.613 | 0.060 | 1.302 | 0.240 |
| Original flags | Cached | 3.277 | 0.060 | 1.405 | 0.136 |
| Warm | KaririCode | 6.424 | 0.094 | 5.012 | 0.183 |
| Warm | Cached | 0.614 | 0.061 | 0.050 | 0.133 |
| Disabled | KaririCode | 11.627 | 3.145 | 6.267 | 1.291 |
| Disabled | Laravel | 19.478 | 3.176 | 6.631 | 8.004 |
| Disabled | Symfony | 12.909 | 3.201 | 3.664 | 4.022 |
| Disabled | Cached | 9.645 | 3.217 | 3.894 | 1.706 |

- With original flags, KaririCode build increased from 0.115 to 1.108 to
  5.045 ms at 7, 205 and 1,005 routes. Static dispatch stayed near 0.1 ms.
  RouteRegistry admits each entry and registers it with matchers. RouteEntry
  constructs a RoutePattern per route. RegexMatcher compiles chunks lazily.
  This explains why a persistent dispatch probe misses substantial work.
  Individual constructor costs were not measured.
- At 1,005 routes warm, compiled reuse cut median wall latency by 90.4%.
  Order A still took 2.225 ms in cached dispatch versus 0.109 ms for static.
  That path includes PostgreSQL connection and query work. At seven routes
  with original flags the cache instead increased wall time from 0.795 to
  0.825 ms. Avoid unconditional cache activation.
- CLI configuration alone is insufficient. With the original
  `opcache.enable_cli=0`, the HTTP server reported active OPcache here.
  Original runner metadata only sampled CLI. Explicitly disabling server
  OPcache reversed the local ordering. Cached build with original flags
  varied from 2.816 and 2.924 ms in early rounds to 0.045 and 0.047 ms later.
  File age is a possible contributor. Warm mode also changes CLI settings,
  so this experiment cannot isolate file protection alone.

## Reproduce

Follow [database setup](../../comparison/README.md) in a disposable database.
Run from comparison/ with BENCH_DSN exported and Zend OPcache loaded and
enabled. Use only trusted local sources. The probe edits copies inside a
temporary directory and discards the compiled table between route counts.

```sh
EXPECT_CACHE=on python3 phases.py > default27.csv
EXPECT_CACHE=on WARM_CACHE=1 python3 phases.py > on27.csv
EXPECT_CACHE=off FORCE_OFF=1 python3 phases.py > forced27.csv
python3 phase_summary.py default27.csv on27.csv forced27.csv > medians.csv
```

Warm mode allows immediate caching of freshly generated files in this
isolated experiment. Disabled mode sets opcache.enable=0. Every response
checks the actual server cache state. CI runs the disabled profile for
correctness only.

Next, test release-specific immutable tables with stale-cache rejection,
route change invalidation, authorization parity and rollback. Repeat the
full paired protocol with equivalent compilation strategies, measured HTTP
cache state and identical runners before making deployment recommendations.
