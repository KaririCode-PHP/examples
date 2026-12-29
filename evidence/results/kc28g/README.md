# KC-28G · Native PSR-7 construction costs

The [probe](measure.php) checks content and warms each case with 1,000 calls.
Each of 12 rounds rotates the order and times 20,000 calls
per case, including closure invocation and immediate object destruction.
A separate batch holds 512 objects at once. Heap estimates divide the
change in memory_get_usage() by 512, excluding the preallocated array.
The measurements include child objects and PHP stream buffers. They omit
transient allocations, allocator slack, RSS, network and dispatch.

Run from `evidence/` after installing PHP and enabling OPcache. The probe uses
the kariricode/http of the [orders lock](../../framework-orders/composer.lock).

```bash
composer install --working-dir=framework-orders --no-plugins --no-scripts
php -d opcache.enable_cli=1 -d opcache.jit=off results/kc28g/measure.php
```

## HTTP 4.2.0, 14 December 2026

One Linux run with PHP 8.4.27 CLI, OPcache on, JIT off and kariricode/http
4.2.0, from the [orders lock of that day](https://github.com/KaririCode-PHP/examples/blob/c5eae327af1a521b48e4585e6d7085debcd2429d/framework-orders/composer.lock).
Commit c5eae32 also has the probe with the class names of HTTP 4.
The [samples](samples.csv) hold the 12 rounds.

| Case | Median µs/call | Median live bytes/object |
|---|---:|---:|
| Empty stream | 0.837 | 728 |
| Stream with 14 bytes | 1.464 | 768 |
| Stream with 8 KiB | 1.677 | 13,016 |
| POST request, one explicit header and 14-byte body | 4.366 | 2,232 |
| Direct response with the same header and body | 3.116 | 1,936 |
| PSR-17 response followed by withHeader and withBody | 4.309 | 1,936 |

The factory path took about 38% longer than direct construction at the
same final live size. It creates a response before applying the two
immutable changes. This test cannot separate cloning cost from initial
stream creation. The Stream::fromString of that version opens
php://temp, writes and rewinds. The 8 KiB case used about 17 times the
live heap of the small stream. Retained payload size matters when many
messages coexist.

Prefer direct construction where the application already owns the concrete
message type. Keep PSR-17 where drivers require interchangeable factories.
Measure the whole application before changing a production path. This run
does not isolate the cause of differences between hosted HTTP runs.

## HTTP 6.3.0, 29 December 2026

The same commands, three times in a row, with kariricode/http 6.3.0 and
PHP 8.4.29 CLI, OPcache on, JIT off, in a container on Linux x86_64 (WSL2,
Intel Core i7-13620H) that other work shared. The [samples](samples-2026-12-29.csv)
hold the 36 rounds, with the number of the run in the first column.

| Case | Median µs/call | Median live bytes/object |
|---|---:|---:|
| Empty stream | 0.303 | 160 |
| Stream with 14 bytes | 0.339 | 160 |
| Stream with 8 KiB | 0.338 | 160 |
| POST request, one explicit header and 14-byte body | 3.387 | 1,624 |
| Direct response with the same header and body | 1.630 | 1,328 |
| PSR-17 response followed by withHeader and withBody | 2.297 | 1,328 |

Since [KC-28H](../kc28h/README.md) a Stream keeps a string of up to 64 KiB in
the object and opens php://temp only when an operation needs it, so the three
stream cases have one size. The input string is shared between the objects and
is not part of it. The times of the two tables come from different machines and
PHP builds; KC-28H compares both versions of the code on one machine.
