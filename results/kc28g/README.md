# KC-28G · Native PSR-7 construction costs

One Linux run with PHP 8.4.27 CLI, OPcache on, JIT off and kariricode/http
4.2.0 from the [orders lock](../../framework-orders/composer.lock).
Run from the repository root after installing PHP and enabling OPcache.

```bash
composer install --working-dir=framework-orders --no-plugins --no-scripts
php -d opcache.enable_cli=1 -d opcache.jit=off results/kc28g/measure.php
```

The [probe](measure.php) checks content and warms each case with 1,000 calls.
Each of [12 rounds](samples.csv) rotates the order and times 20,000 calls
per case, including closure invocation and immediate object destruction.
A separate batch holds 512 objects at once. Heap estimates divide the
change in memory_get_usage() by 512, excluding the preallocated array.
The measurements include child objects and PHP stream buffers. They omit
transient allocations, allocator slack, RSS, network and dispatch.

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
stream creation. The native Stream::fromString implementation opens
php://temp, writes and rewinds. The 8 KiB case used about 17 times the
live heap of the small stream. Retained payload size matters when many
messages coexist.

Prefer direct construction where the application already owns the concrete
message type. Keep PSR-17 where drivers require interchangeable factories.
Measure the whole application before changing a production path. This run
does not isolate the cause of differences between hosted HTTP runs.
