<?php

declare(strict_types=1);

use KaririCode\Contract\Context\ContextStorage;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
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
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

const PRIVATE_SENTINEL = 'fixture-private-value';
const EDITOR_KEY = 'fixture-editor-not-a-production-key';

function expectSignal(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

/** @return list<array{int, string, string, array<string, string>, array<string, mixed>}> */
function scenarios(string $app): array
{
    return match ($app) {
        '01-first-app' => [
            [200, 'POST', '/subscriptions', [], ['email' => 'sample@example.invalid', 'name' => PRIVATE_SENTINEL]],
            [422, 'POST', '/subscriptions', [], ['email' => [], 'name' => PRIVATE_SENTINEL]],
        ],
        '02-place-order' => [
            [200, 'POST', '/orders', [], ['sku' => 'KC-MUG', 'quantity' => 3]],
            [422, 'POST', '/orders', [], ['sku' => 'KC-HAT', 'quantity' => 1]],
        ],
        '03-rest-api', '05-data' => [
            [201, 'POST', '/books', [], ['title' => PRIVATE_SENTINEL, 'price' => 2500]],
            [422, 'POST', '/books', [], ['title' => PRIVATE_SENTINEL, 'price' => 'free']],
        ],
        '04-auth' => [
            [201, 'POST', '/books', ['X-API-Key' => EDITOR_KEY], ['title' => PRIVATE_SENTINEL, 'price' => 2500]],
            [401, 'POST', '/books', [], ['title' => PRIVATE_SENTINEL, 'price' => 2500]],
        ],
        default => throw new InvalidArgumentException('Select one of the five generated applications.'),
    };
}

final class SignalSpans implements Exporter
{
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
}

/** Test-only operation observation; the library owns tracing and log enrichment. */
final readonly class SignalObserver implements MiddlewareInterface
{
    public function __construct(private ContextStorage $context, private MetricRegistry $metrics, private Logger $logger) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $start = hrtime(true);
        $response = $handler->handle($request);
        $status = $response->getStatusCode();
        $seconds = (float) (hrtime(true) - $start) / 1e9;
        $context = CurrentContext::of($this->context) ?? throw new RuntimeException('No active trace for the operation.');
        $exemplar = Exemplar::fromContext($context->traceId, $context->spanId, $seconds)
            ?? throw new RuntimeException('Invalid trace/span IDs.');
        $this->metrics->histogramWithExemplar(
            'assurance.operation.duration_seconds',
            $seconds,
            ['status' => (string) $status],
            $exemplar,
        );
        $this->logger->info('Fixture operation completed', ['status' => $status]);

        return $response;
    }
}

/** @return list<int> */
function observe(string $root, string $app, bool $negative): array
{
    $cases = scenarios($app);
    // Add the developer-only provider first. The application's own autoloader
    // is registered last, so its locked packages take precedence.
    require $root . '/' . $app . '/vendor/autoload.php';
    $realKernel = require $root . '/' . $app . '/config/http.php';
    if (!$realKernel instanceof HttpKernel) {
        throw new RuntimeException('Expected the generated HTTP kernel.');
    }

    $spans = new SignalSpans();
    $provider = new ObservabilityServiceProvider([
        'service_name' => $app . '-assurance',
        'tracing' => ['exporter' => $spans, 'batch_size' => 1],
        'logging' => ['stream' => 'php://memory'],
    ]);
    $container = new Container();
    $provider->register($container);
    $provider->boot();
    $context = $container->get(ContextStorage::class);
    $tracer = $container->get(Tracer::class);
    $metrics = $container->get(MetricCollector::class);
    $logger = $container->get(Logger::class);
    if (!$context instanceof ContextStorage || !$tracer instanceof Tracer
        || !$metrics instanceof MetricRegistry || !$logger instanceof StructuredLogger) {
        throw new RuntimeException('Unexpected provider bindings.');
    }
    $logs = [];
    $logger->addHandler(static function (LogEntry $entry) use (&$logs): void {
        $logs[] = $entry;
    });
    $kernel = new HttpKernel($realKernel, [new TracingMiddleware($tracer), new SignalObserver($context, $metrics, $logger)]);

    $statuses = [];
    foreach ($cases as [$expected, $method, $path, $headers, $data]) {
        $request = new ServerRequest(
            $method,
            $path,
            ['Content-Type' => 'application/json', 'X-Fixture-Private' => PRIVATE_SENTINEL, ...$headers],
            Stream::fromString(json_encode($data, JSON_THROW_ON_ERROR)),
        );
        $response = $kernel->handle($request);
        expectSignal($response->getStatusCode() === $expected, sprintf('Expected HTTP %d, received %d.', $expected, $response->getStatusCode()));
        expectSignal(CurrentContext::of($context) === null && $tracer->activeSpan() === null, 'Request trace leaked after response.');
        $statuses[] = $expected;
    }
    verifySignals($metrics, $spans, $logs, $statuses, $negative);

    return $statuses;
}

/** @param list<LogEntry> $logs @param list<int> $statuses */
function verifySignals(MetricRegistry $metrics, SignalSpans $spans, array $logs, array $statuses, bool $negative): void
{
    $histograms = array_values($metrics->collect()->histograms);
    expectSignal(count($spans->records) === 2 && count($logs) === 2 && count($histograms) === 2, 'One trace, log and series per outcome required.');
    expectSignal($spans->records[0]->traceId !== $spans->records[1]->traceId, 'Distinct requests must have distinct traces.');

    foreach ($statuses as $i => $status) {
        $span = $spans->records[$i];
        $log = $logs[$i];
        $series = array_values(array_filter($histograms, static fn ($row): bool => $row->labels === ['status' => (string) $status]));
        expectSignal(count($series) === 1 && $series[0]->count() === 1, 'Missing per-outcome histogram observation.');
        $exemplar = $series[0]->bucketExemplars()['+Inf'];
        if (!$exemplar instanceof Exemplar) {
            throw new RuntimeException('Missing metric exemplar.');
        }
        $spanId = $negative && $i === 0 ? $spans->records[1]->spanId : $exemplar->spanId;
        expectSignal($exemplar->traceId === $span->traceId && $spanId === $span->spanId, 'Exemplar did not link to the correct request span.');
        expectSignal($log->traceId === $span->traceId && $log->spanId === $span->spanId, 'Log did not link to the correct request span.');
        expectSignal($span->attributes['http.response.status_code'] === $status && $log->context['status'] === $status, 'The three signals disagree on response status.');
        $encoded = json_encode([$span->name, $span->attributes, $span->events, $log->message, $log->context, $series[0]->labels], JSON_THROW_ON_ERROR);
        expectSignal(!str_contains($encoded, PRIVATE_SENTINEL) && !str_contains($encoded, EDITOR_KEY), 'Fixture data leaked into telemetry.');
    }
}

try {
    $app = $argv[1] ?? '';
    $negative = ($argv[2] ?? '') === '--negative';
    expectSignal($argc === 2 || ($argc === 3 && $negative), 'Usage: generated-app-observability.php APP [--negative]');
    $root = dirname(__DIR__, 2);
    scenarios($app); // Validate the path segment before touching fixture configuration.
    $envFile = $root . '/' . $app . '/.env';
    if ($app === '04-auth') {
        $expected = "APP_ENV=local\nBOOKS_EDITOR_KEY=" . EDITOR_KEY . "\nBOOKS_ADMIN_KEY=fixture-admin-not-a-production-key\n";
        expectSignal(!is_link($envFile) && is_file($envFile) && file_get_contents($envFile) === $expected, 'Synthetic authentication configuration required.');
    } elseif ($app === '05-data') {
        // DotenvEnvironmentResolver reads the file, not environment variables.
        // Refuse a missing, redirected, or different application database.
        $database = getenv('OBSERVABILITY_FIXTURE_DB');
        expectSignal(is_string($database) && is_file($database)
            && !is_link($database) && basename($database) === 'observability-fixture.sqlite', 'A migrated observability-fixture.sqlite file is required.');
        expectSignal(!is_link($envFile) && is_file($envFile) && file_get_contents($envFile) === "APP_ENV=local\nDATABASE_URL=sqlite:{$database}\n", 'Synthetic database configuration required.');
    } else {
        expectSignal(!is_file($envFile) && !is_link($envFile), 'Run this fixture in a clean example checkout without a deployment .env.');
    }
    $statuses = observe($root, $app, $negative);
    echo json_encode(['app' => $app, 'statuses' => $statuses, 'verified_signals' => ['traces', 'metrics', 'logs'], 'production_claim' => false], JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");
    exit(2);
}
