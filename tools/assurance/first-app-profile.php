<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Observability\ValueObject\LogEntry;

if (!extension_loaded('excimer')) {
    fwrite(STDERR, "Excimer 1.2.3 is required; profiling evidence not collected.\n");
    exit(2);
}

$project = dirname(__DIR__, 2) . '/01-first-app';
require $project . '/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** Read the native stack records, counting only actual Framework kernel samples. */
function kernelSamples(ExcimerLog $log): int
{
    $samples = 0;
    foreach ($log as $entry) {
        foreach ($entry->getTrace() as $frame) {
            if (($frame['class'] ?? null) === HttpKernel::class && ($frame['function'] ?? null) === 'handle') {
                ++$samples;
                break;
            }
        }
    }

    return $samples;
}

check(phpversion('excimer') === '1.2.3', 'Execute with the reviewed Excimer version.');
$kernel = require $project . '/config/http.php';
check($kernel instanceof HttpKernel, 'Expected the actual first-app HTTP kernel.');

$exports = new class implements Exporter {
    /** @var list<Span> */
    public array $spans = [];

    #[Override]
    public function export(array $items): bool
    {
        foreach ($items as $item) {
            if (!$item instanceof Span) {
                return false;
            }
            $this->spans[] = $item;
        }
        return true;
    }

    #[Override]
    public function flush(): bool
    {
        return true;
    }

    #[Override]
    public function shutdown(): void {}
};

$provider = new ObservabilityServiceProvider([
    'service_name' => 'first-app-profiling-assurance',
    'tracing' => ['exporter' => $exports, 'batch_size' => 1],
    'logging' => ['stream' => 'php://memory'],
]);
$tracer = $provider->tracerFactory();
$logger = $provider->loggerFactory();
$metrics = $provider->metricCollectorFactory();
check($logger instanceof StructuredLogger && $metrics instanceof MetricRegistry, 'Expected the provider defaults.');
$logs = [];
$logger->addHandler(static function (LogEntry $log) use (&$logs): void {
    $logs[] = $log;
});

$profiler = new ExcimerProfiler();
$profiler->setEventType(EXCIMER_REAL);
$profiler->setPeriod(0.002);
$profiler->setMaxDepth(96);
$rows = [];
$cycles = [
    [200, '{"email":"demo@example.invalid","name":"Synthetic"}'],
    [422, '{"email":[],"name":"Synthetic"}'],
    [200, '{"email":"demo@example.invalid","name":"Synthetic"}'],
];

$profiler->start();
try {
    foreach ($cycles as $index => [$expected, $payload]) {
        $span = $tracer->startSpan('assurance.subscription.batch');
        try {
            // Discard idle and boundary samples. The timer is not restarted.
            $profiler->flush();
            $started = hrtime(true);
            for ($i = 0; $i < 2048; ++$i) {
                $request = new ServerRequest(
                    'POST',
                    '/subscriptions',
                    ['Content-Type' => 'application/json'],
                    Stream::fromString($payload),
                );
                $response = $kernel->handle($request);
                check($response->getStatusCode() === $expected, 'Unexpected subscription response.');
            }
            $seconds = (float) (hrtime(true) - $started) / 1e9;
            $samples = kernelSamples($profiler->flush());
            check($samples > 0, 'No sampled stack contained the actual Framework HTTP kernel.');
            $samplingSpan = $tracer->activeSpan();
            check($samplingSpan === $span, 'No active trace at profile attribution.');
            $profile = ['trace_id' => $samplingSpan->traceId, 'span_id' => $samplingSpan->spanId, 'kernel_samples' => $samples];
            $span->setAttribute('http.response.status_code', $expected);
            $metrics->histogramWithExemplar(
                'assurance.subscription.batch_duration_seconds',
                $seconds,
                ['status' => (string) $expected],
                new Exemplar($span->traceId, $span->spanId, $seconds),
            );
            $logger->info('Synthetic request batch completed', ['status' => $expected]);

            $histograms = array_values(array_filter(
                $metrics->collect()->histograms,
                static fn($histogram): bool => $histogram->labels === ['status' => (string) $expected],
            ));
            check(count($histograms) === 1, 'Unexpected metric series.');
            $exemplar = $histograms[0]->bucketExemplars()['+Inf'];
            check($exemplar instanceof Exemplar, 'Missing native metric exemplar.');
            $log = $logs[$index] ?? null;
            check($log instanceof LogEntry, 'Missing structured log.');
            check(
                $profile['trace_id'] === $log->traceId && $profile['span_id'] === $log->spanId
                && $profile['trace_id'] === $exemplar->traceId && $profile['span_id'] === $exemplar->spanId,
                'Profile, metric exemplar and log did not correlate.',
            );
        } finally {
            $span->end();
        }

        check(($exports->spans[$index] ?? null) === $span, 'The correlated trace did not export.');
        check($tracer->activeSpan() === null, 'Trace context remained active between windows.');
        foreach (array_slice($exports->spans, 0, $index) as $prior) {
            check($prior->traceId !== $span->traceId, 'Two windows shared a trace.');
        }
        // Emit only counts and status: never export stack paths, payloads, headers, or trace IDs.
        $rows[] = ['status' => $expected, 'requests' => 2048, 'kernel_stack_samples' => $profile['kernel_samples']];
    }
} finally {
    $profiler->stop();
}

echo json_encode(
    ['php' => PHP_VERSION, 'excimer' => phpversion('excimer'), 'period_ms' => 2, 'windows' => $rows],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR,
) . "\n";
