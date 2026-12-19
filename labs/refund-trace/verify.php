<?php

declare(strict_types=1);

use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Core\FrozenClock;
use KaririCode\Observability\Core\Tracing\Propagator\W3CTraceContext;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Core\Tracing\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\Enum\SpanStatus;

require __DIR__ . '/vendor/autoload.php';

final class LocalCollector implements Exporter
{
    /** @var list<Span> */
    public array $spans = [];

    public int $batches = 0;

    public function __construct(private readonly bool $unavailable = false) {}

    public function export(array $items): bool
    {
        ++$this->batches;
        if ($this->unavailable) {
            throw new RuntimeException('Local collector unavailable.');
        }
        foreach ($items as $item) {
            if (!$item instanceof Span) {
                throw new UnexpectedValueException('This lab exports spans only.');
            }
            $this->spans[] = $item;
        }

        return true;
    }

    public function flush(): bool
    {
        return true;
    }

    public function shutdown(): void {}
}

final class RefundWorker
{
    /** @var list<string> */
    public array $applied = [];

    public function __construct(
        private readonly Tracer $tracer,
        private readonly FrozenClock $clock,
        private readonly W3CTraceContext $propagator,
    ) {}

    /**
     * A deterministic fake delivery: failure happens before any business effect.
     * Nothing here sends a payment or acknowledges a real broker.
     */
    public function attempt(string $message, int $attempt, bool $fail): string
    {
        $job = json_decode($message, true, flags: JSON_THROW_ON_ERROR);
        $parent = $this->propagator->extract($job['headers']);
        $span = $this->tracer->startSpan('refund.process', SpanKind::Consumer, parent: $parent);

        try {
            $span->setAttribute('refund.id', $job['refund_id'])
                ->setAttribute('job.attempt', $attempt)
                ->setAttribute('job.age.ms', intdiv($this->clock->nanotime() - $job['enqueued_ns'], 1_000_000));
            if ($fail) {
                $this->clock->advanceNanos(40_000_000);
                throw new RuntimeException('Synthetic provider unavailable.');
            }

            $this->clock->advanceNanos(25_000_000);
            $this->applied[] = $job['refund_id'];
            $span->setStatus(SpanStatus::Ok);

            return 'applied';
        } catch (RuntimeException) {
            // Record a fixed reason, not provider payload, stack trace or exception text.
            $span->setStatus(SpanStatus::Error, 'provider_unavailable');

            return 'retry';
        } finally {
            $span->end();
        }
    }
}

function equal(mixed $expected, mixed $actual, string $condition): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Failed: ' . $condition);
    }
}

/** @return array<string, mixed> */
function scenario(bool $propagate, bool $collectorUnavailable = false): array
{
    $clock = new FrozenClock();
    $collector = new LocalCollector($collectorUnavailable);
    $propagator = new W3CTraceContext();
    // The producer and the long-lived worker do not share Tracer state.
    $producer = new Tracer(exporter: $collector, options: new TracerOptions(batchSize: 1), clock: $clock);
    $traceWorker = new Tracer(exporter: $collector, options: new TracerOptions(batchSize: 1), clock: $clock);
    $worker = new RefundWorker($traceWorker, $clock, $propagator);
    $enqueue = $producer->startSpan('refund.enqueue', SpanKind::Producer);
    $enqueue->setAttribute('refund.id', 'REF-17');
    $clock->advanceNanos(5_000_000);
    $message = json_encode([
        'refund_id' => 'REF-17',
        'enqueued_ns' => $clock->nanotime(),
        'headers' => $propagate ? $propagator->inject($enqueue->spanContext) : [],
    ], JSON_THROW_ON_ERROR);
    $enqueue->end();
    $clock->advanceNanos(1_000_000_000);
    equal('retry', $worker->attempt($message, 1, fail: true), 'first attempt asks for retry');
    equal(null, $traceWorker->activeSpan(), 'first attempt releases active context');
    equal([], $worker->applied, 'first attempt did not apply a refund');
    $clock->advanceNanos(1_960_000_000);
    equal('applied', $worker->attempt($message, 2, fail: false), 'second attempt reports success');
    equal(null, $traceWorker->activeSpan(), 'second attempt releases active context');
    equal(['REF-17'], $worker->applied, 'the retry applied one effect in the fixture');
    $other = json_encode(['refund_id' => 'REF-18', 'enqueued_ns' => $clock->nanotime(), 'headers' => []], JSON_THROW_ON_ERROR);
    equal('applied', $worker->attempt($other, 1, fail: false), 'unrelated work completed');
    equal(null, $traceWorker->activeSpan(), 'worker has no active span after processing');
    equal(['REF-17', 'REF-18'], $worker->applied, 'collector outcome cannot change business results');
    equal(4, $collector->batches, 'all four spans were offered to the collector');

    if ($collectorUnavailable) {
        equal([], $collector->spans, 'throwing collector received no successful exports');

        return ['case' => 'collector_unavailable', 'effects' => $worker->applied, 'export_attempts' => $collector->batches];
    }

    equal(4, count($collector->spans), 'all spans recorded by the collector');
    [$queued, $first, $second, $next] = $collector->spans;
    equal(SpanStatus::Error, $first->status, 'failed span status');
    equal('provider_unavailable', $first->statusDescription, 'only the stable error reason is recorded');
    equal(SpanStatus::Ok, $second->status, 'successful retry span status');
    equal([1, 2], [$first->attributes['job.attempt'], $second->attributes['job.attempt']], 'separate attempt identities');
    equal([1000, 3000], [$first->attributes['job.age.ms'], $second->attributes['job.age.ms']], 'job age is separate from attempt execution');
    equal([40_000_000, 25_000_000], [$first->durationNanoseconds(), $second->durationNanoseconds()], 'measured duration under fixture clock');
    equal(false, $first->spanId === $second->spanId, 'retry must own a distinct span');
    equal($propagate, $first->traceId === $queued->traceId && $second->traceId === $queued->traceId, 'trace propagation');
    equal($propagate ? $queued->spanId : null, $first->parentSpanId, 'first attempt parent');
    equal($propagate ? $queued->spanId : null, $second->parentSpanId, 'retry is a sibling rather than a child of the failed attempt');
    equal($propagate, $first->traceId === $second->traceId, 'the control produces unrelated traces');
    equal(null, $next->parentSpanId, 'unrelated job starts a new root');
    equal(false, in_array($next->traceId, [$queued->traceId, $first->traceId, $second->traceId], true), 'trace context does not leak');

    return ['case' => $propagate ? 'propagated' : 'no_carrier', 'linked_attempts' => $propagate ? 2 : 0,
        'job_age_ms' => [1000, 3000], 'attempt_duration_ms' => [40, 25], 'unrelated_is_root' => true];
}

foreach ([scenario(false), scenario(true), scenario(true, collectorUnavailable: true)] as $row) {
    echo json_encode($row, JSON_THROW_ON_ERROR) . PHP_EOL;
}
