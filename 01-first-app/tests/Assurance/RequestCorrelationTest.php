<?php

declare(strict_types=1);

namespace App\Tests\Assurance;

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Observability\Configuration\TracerOptions;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Core\Tracing\Tracer;
use KaririCode\Observability\Enum\SpanKind;
use KaririCode\Observability\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RequestCorrelationTest extends TestCase
{
    #[Test]
    public function relatesThreeRealSignalsAcrossAcceptedAndRejectedRequests(): void
    {
        $spans = new class implements Exporter {
            /** @var list<Span> */
            public array $records = [];

            #[\Override]
            public function export(array $items): bool
            {
                foreach ($items as $item) {
                    if (!$item instanceof Span) {
                        return false;
                    }
                    $this->records[] = $item;
                }

                return true;
            }

            #[\Override]
            public function flush(): bool
            {
                return true;
            }

            #[\Override]
            public function shutdown(): void {}
        };

        $tracer = new Tracer(exporter: $spans, options: new TracerOptions(batchSize: 1));
        $metrics = new MetricRegistry();
        $logger = new StructuredLogger(tracer: $tracer);
        $logs = [];
        $logger->addHandler(static function (LogEntry $entry) use (&$logs): void {
            $logs[] = $entry;
        });

        $realKernel = require __DIR__ . '/../../config/http.php';
        self::assertInstanceOf(HttpKernel::class, $realKernel);
        $kernel = new HttpKernel($realKernel, [self::observer($tracer, $metrics, $logger)]);
        $sentinel = 'synthetic-privacy-sentinel';
        $cases = [
            [200, ['email' => $sentinel . '@example.invalid', 'name' => $sentinel]],
            [422, ['email' => [], 'name' => $sentinel]],
        ];

        foreach ($cases as [$expectedStatus, $payload]) {
            $response = $kernel->handle(new ServerRequest(
                'POST',
                '/subscriptions',
                ['Content-Type' => 'application/json', 'X-Example-Private' => $sentinel],
                Stream::fromString(json_encode($payload, JSON_THROW_ON_ERROR)),
            ));
            self::assertSame($expectedStatus, $response->getStatusCode());
            self::assertNull($tracer->activeSpan());
        }

        self::assertCount(2, $spans->records);
        self::assertCount(2, $logs);
        self::assertNotSame($spans->records[0]->traceId, $spans->records[1]->traceId);
        $histograms = array_values($metrics->collect()->histograms);
        self::assertCount(2, $histograms);

        foreach ($cases as $index => [$status]) {
            $span = $spans->records[$index];
            $log = $logs[$index];
            $matching = array_values(array_filter(
                $histograms,
                static fn($series): bool => ($series->labels['status'] ?? null) === (string) $status,
            ));
            self::assertCount(1, $matching);
            self::assertSame(1, $matching[0]->count());
            $exemplar = $matching[0]->bucketExemplars()['+Inf'];
            self::assertInstanceOf(Exemplar::class, $exemplar);
            self::assertSame($span->traceId, $exemplar->traceId);
            self::assertSame($span->spanId, $exemplar->spanId);
            self::assertSame($span->traceId, $log->traceId);
            self::assertSame($span->spanId, $log->spanId);
            self::assertSame($status, $span->attributes['http.response.status_code']);
            self::assertSame(['status' => $status], $log->context);
            self::assertSame(['status' => (string) $status], $matching[0]->labels);
            self::assertStringNotContainsString($sentinel, json_encode(
                [$span->name, $span->attributes, $span->events, $log->message, $log->context, $matching[0]->labels],
                JSON_THROW_ON_ERROR,
            ));
        }
    }

    private static function observer(Tracer $tracer, MetricRegistry $metrics, StructuredLogger $logger): MiddlewareInterface
    {
        return new readonly class ($tracer, $metrics, $logger) implements MiddlewareInterface {
            public function __construct(
                private Tracer $tracer,
                private MetricRegistry $metrics,
                private StructuredLogger $logger,
            ) {}

            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                // This adapter surrounds a single known operation in an isolated proof.
                // Telemetry takes no path, query string, request body, or headers.
                $span = $this->tracer->startSpan('subscriptions.create', SpanKind::Server);
                $started = hrtime(true);

                try {
                    $response = $handler->handle($request);
                    $status = $response->getStatusCode();
                    $elapsed = (float) (hrtime(true) - $started) / 1e9;
                    $span->setAttribute('http.response.status_code', $status);
                    $this->metrics->histogramWithExemplar(
                        'subscriptions.request.duration_seconds',
                        $elapsed,
                        ['status' => (string) $status],
                        new Exemplar($span->traceId, $span->spanId, $elapsed),
                    );
                    $this->logger->info('Subscription request completed', ['status' => $status]);

                    return $response;
                } finally {
                    $span->end();
                }
            }
        };
    }
}
