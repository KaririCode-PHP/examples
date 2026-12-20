<?php

declare(strict_types=1);

namespace App\Tests\Assurance;

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Observability\Contract\Exporter;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\MetricCollector;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\Exemplar;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\Middleware\TracingMiddleware;
use KaririCode\Observability\Core\Tracing\CurrentContext;
use KaririCode\Observability\Core\Tracing\Span;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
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

        $provider = new ObservabilityServiceProvider([
            'service_name' => 'first-app-assurance',
            'tracing' => ['exporter' => $spans, 'batch_size' => 1],
            'logging' => ['stream' => 'php://memory'],
        ]);
        $container = new Container();
        $provider->register($container);
        $provider->boot();

        $tracer = $container->get(Tracer::class);
        $context = $container->get(ContextStorage::class);
        $metrics = $container->get(MetricCollector::class);
        $logger = $container->get(Logger::class);
        self::assertInstanceOf(Tracer::class, $tracer);
        self::assertInstanceOf(ContextStorage::class, $context);
        self::assertInstanceOf(MetricRegistry::class, $metrics);
        self::assertInstanceOf(StructuredLogger::class, $logger);
        $logs = [];
        $logger->addHandler(static function (LogEntry $entry) use (&$logs): void {
            $logs[] = $entry;
        });

        $realKernel = require __DIR__ . '/../../config/http.php';
        self::assertInstanceOf(HttpKernel::class, $realKernel);
        $kernel = new HttpKernel($realKernel, [
            new TracingMiddleware($tracer),
            self::observer($context, $metrics, $logger),
        ]);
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
            self::assertNull(CurrentContext::of($context));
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
            self::assertSame($status, $log->context['status']);
            self::assertArrayHasKey('hostname', $log->context);
            self::assertArrayHasKey('pid', $log->context);
            self::assertSame(['status' => (string) $status], $matching[0]->labels);
            self::assertStringNotContainsString($sentinel, json_encode(
                [$span->name, $span->attributes, $span->events, $log->message, $log->context, $matching[0]->labels],
                JSON_THROW_ON_ERROR,
            ));
        }
    }

    private static function observer(ContextStorage $context, MetricRegistry $metrics, Logger $logger): MiddlewareInterface
    {
        return new readonly class ($context, $metrics, $logger) implements MiddlewareInterface {
            public function __construct(
                private ContextStorage $context,
                private MetricRegistry $metrics,
                private Logger $logger,
            ) {}

            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $started = hrtime(true);
                $response = $handler->handle($request);
                $status = $response->getStatusCode();
                $elapsed = (float) (hrtime(true) - $started) / 1e9;
                $context = CurrentContext::of($this->context)
                    ?? throw new \LogicException('TracingMiddleware must run before the fixture observer.');
                $exemplar = Exemplar::fromContext($context->traceId, $context->spanId, $elapsed)
                    ?? throw new \LogicException('The request span must have valid IDs.');
                // The stock metrics middleware records HTTP rollups. This fixture adds
                // one subscription-specific histogram with a trace/span exemplar.
                $this->metrics->histogramWithExemplar(
                    'subscriptions.request.duration_seconds',
                    $elapsed,
                    ['status' => (string) $status],
                    $exemplar,
                );
                $this->logger->info('Subscription request completed', ['status' => $status]);

                return $response;
            }
        };
    }
}
