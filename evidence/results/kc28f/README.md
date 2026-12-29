# KC-28F · One local run with native HTTP messages

The [test](../../soak/README.md) ran on Linux with PHP 8.4.27 CLI, OPcache
enabled and JIT disabled, using the starter from [PR #30](https://github.com/KaririCode-PHP/examples/pull/30)
and the [orders lock](https://github.com/KaririCode-PHP/examples/blob/6eda4e8/framework-orders/composer.lock) with SHA-256
`081cc25e12a97502b6cd5a8e6df2befc7650d80750dfe9230d50ff5d31028400`,
which has Framework 4.4.0 and HTTP 4.2.0.
Both profiles ran concurrently in separate PHP processes on the same host.

[All 30 windows](windows.jsonl) contain 35,546,550 calls after warmup.
The first and last columns of measurements use medians of three consecutive
windows each. The maximum is the largest individual window observation.

| Metric | First 90 s | Last 90 s | Maximum |
|---|---:|---:|---:|
| Calls per second | 39,791 | 39,393 | 40,314 |
| p99 in µs | 58 | 65 | 88 |
| PHP live heap in bytes | 688,872 | 688,872 | 688,872 |
| Sampled RSS in KiB | 23,860 | 14,092 | 23,868 |

Throughput fell 1.0% and p99 rose 12.1%. Neither crossed the investigation
threshold. The heap rose from 688,840 to 688,872 bytes after the first window
and stayed there for the remaining 29 samples. Maximum RSS was
8 KiB above the starting median. These samples cannot rule out transient
allocations or slower leaks. RSS includes pages managed by the OS.

The [protected run](protected.log) passed 45 valid quotes, 30 cross-tenant
denials and 15 unknown-token checks. Neither process retained request or
response objects at the probe boundaries. This is one 15-minute local
observation. Compare only within this test because KC-28E includes HTTP
transport and uses a different request mix.
