# KC-28F · ReleaseWorker stability

On Linux with PHP 8.4, OPcache, Python 3 and Composer, run these commands
in separate terminals from the repository root. Each generates a temporary
application and activates one compiled release in a single PHP process.

```bash
python3 -B soak/run.py demo
python3 -B soak/run.py protected
```

The [workflow](../../.github/workflows/soak.yml) runs the full test on manual
dispatch. Pull requests run a short correctness check with six one-second
windows and one access cycle. Timing thresholds apply only to full runs.

## Continuous requests

After 30 seconds of warmup, the demo sends consecutive in-process PSR-7
requests for 30 windows of 30 seconds. Each group of five contains three
quotes, one malformed payload and one invalid quantity. Quantities and
languages vary. An action with a static counter exposes unwanted state
reuse. Each probe checks status, exact body, language and immediate release
of both messages through weak references. No forced collection occurs.

Latency includes message construction, dispatch, verification and loop
overhead. Each window uses nearest-rank p99 in rounded-up microseconds.
The test fails if p99 reaches the 10 ms histogram ceiling. It samples
PHP live heap and Linux process RSS between windows. Peaks within a window
can go undetected. There is no socket, database or competing client.

The final arrays show medians of the first and last three windows and the
largest individual window value. Investigate a throughput drop over 20%,
p99 increase over 50%, or any sampled growth over 1 MiB of heap or 8 MiB
of RSS from the initial median. These are experimental regression thresholds.
Rerun on a controlled host to distinguish scheduling noise from a regression.

## Protected requests

A second worker runs 15 cycles spaced one minute apart within the example
quotas. Each cycle checks authorized quotes for two identities, both
cross-tenant denials, an unknown token and a subsequent valid quote.
A quota rejection, stale locale, unexpected body or retained message fails
the test. This probes access isolation at low rate. It does not measure
protected throughput or establish production SLOs.
