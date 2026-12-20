# The refund was retried. Can support find both attempts?

An operator requests refund REF-17. The first worker attempt fails before applying it; the next attempt succeeds. Later the same worker handles REF-18. Can you reconstruct the first refund without accidentally linking the second one to it?

## Run the lab

Use PHP 8.4+ with mbstring and Composer 2 from this directory.

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

The lab uses the locked [KaririCode Observability 6.1.0](https://github.com/KaririCode-PHP/observability/tree/fc7bfdcfa44ad9c05e09c9c3281505a347ceafd1). The producer and worker have separate tracer state; the only handoff is a serialized JSON envelope. A local collector inspects the actual emitted spans. There is no Queue driver, Redis, network collector or payment provider in this experiment.

| Control | What support can see |
| --- | --- |
| No trace context in the message | The two attempts have separate traces. The synthetic business ID still links application records, but the trace tree cannot join the attempts to the producer. |
| W3C Trace Context in the message | Both attempts descend from the enqueue span, with different span IDs and separate failed/succeeded statuses. REF-18 starts its own root. |
| Collector throws | The instrumented application still requests the retry, then finishes REF-17 and REF-18. Export attempts were observed, not successful delivery. |

## Trace age is not execution time

On the controlled clock, the first attempt starts 1,000 ms after enqueue and runs for 40 ms. The second starts 3,000 ms after enqueue and runs for 25 ms. The second job-age value includes both attempts' scheduling history; it is not “time spent in the queue on the second attempt.” These are synthetic durations, not latency measurements. The lab shares a test clock across the boundary. For real distributed processes, do not serialize a process-local monotonic clock value as a globally comparable timestamp.

The [propagator](https://github.com/KaririCode-PHP/observability/blob/fc7bfdcfa44ad9c05e09c9c3281505a347ceafd1/src/Core/Tracing/Propagator/W3CTraceContext.php) handles the carrier. The application chooses the parent, ends the attempt span in `finally` and records a fixed failure label, not the provider payload or full exception. The next job without a carrier must start clean.

**Predict first:** if the failed attempt became the parent of every retry, how would the trace tree describe the retry? Here attempts are siblings because the same queued message is delivered twice. Nothing in this trace policy settles delivery, durable idempotency or whether a real payment has already executed.
