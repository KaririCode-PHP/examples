## The refund was retried. Can support find both attempts?

An operator requests refund REF-17. The first worker attempt fails before applying it; the next attempt succeeds. Later, the same worker handles REF-18. The rule: support must find both attempts of REF-17 under the request that started them, REF-18 must never be linked to it, and the trace must not carry the provider's payload.

## Parent, sibling or separate trace?

Making the failed attempt the parent of the retry looks natural: the retry happened because of the failure. Predict how the trace tree should place two deliveries of the same queued message, and what support sees when the message carries no trace context at all.

## Run the three controls

Use PHP 8.4+ with mbstring, Composer 2, curl and tar. The producer and the worker keep separate tracer state; the only handoff is a serialized JSON envelope, and a local collector inspects the spans actually emitted. There is no queue driver, Redis, network collector or payment provider.

```sh
(
  set -eu
  revision=47844cfc4804ecec45693d30d47caa0aa9a02c7f
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/refund-trace"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Compare the output with the [sample run](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/labs/refund-trace/observations-sample.jsonl):

| Control | What support can see |
| --- | --- |
| No trace context in the message | The two attempts have separate traces. The business ID still links the records, but the trace tree cannot join the attempts to the producer. |
| W3C Trace Context in the message | Both attempts descend from the enqueue span, with different span IDs and failed and succeeded statuses. REF-18 starts its own root. |
| Collector throws | The application still requests the retry, then finishes REF-17 and REF-18. Export attempts were observed, not successful delivery. |

On the test clock, the first attempt starts 1,000 ms after the enqueue and runs for 40 ms; the second starts 3,000 ms after it and runs for 25 ms. These are synthetic durations, not latency, and the second job age includes the scheduling history of both attempts. The [CI workflow](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/.github/workflows/refund-trace.yml) runs the same entry point.

## Where the context crosses the queue

The only difference between the first two controls is one line where the [producer](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/labs/refund-trace/verify.php) builds the envelope:

```php
'headers' => $propagate ? $propagator->inject($enqueue->spanContext) : [],
```

On the other side, the [worker](https://github.com/KaririCode-PHP/examples/blob/47844cfc4804ecec45693d30d47caa0aa9a02c7f/labs/refund-trace/verify.php) takes the parent from the envelope, so each delivery becomes a sibling under the enqueue span:

```php
$parent = $this->propagator->extract($job['headers']);
$span = $this->tracer->startSpan('refund.process', SpanKind::Consumer, parent: $parent);
```

The [W3C Trace Context propagator](https://github.com/KaririCode-PHP/observability/blob/fc7bfdcfa44ad9c05e09c9c3281505a347ceafd1/src/Core/Tracing/Propagator/W3CTraceContext.php) of KaririCode Observability handles the carrier. The application chooses the parent, ends the attempt span in `finally` and records the fixed label `provider_unavailable` instead of the provider payload or the exception text. A job that arrives without a carrier starts a new root.

## Decide how the attempts appear

All three controls behaved as expected. Without context, no attempt was linked to the producer; with W3C Trace Context, both attempts of REF-17 shared the enqueue span as parent and REF-18 started its own root; with the collector failing, the refunds still finished. If support must follow a refund across retries, carry W3C Trace Context in the message, make each delivery a child of the enqueue span, and record fixed failure labels. This trace policy does not settle delivery guarantees, durable idempotency or whether a real payment already ran. Across real processes, do not serialize a process-local monotonic clock as a timestamp that other machines can compare.

The provider times out after it has already applied the refund. The trace shows a failed attempt and a successful retry. What tells support that the customer was not refunded twice? Decide which record must answer that, because a trace cannot.
