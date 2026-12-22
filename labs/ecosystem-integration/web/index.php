<?php

declare(strict_types=1);

// The peer the HTTP checks call: `php -S` runs it with four workers. Each route
// answers with the package a real endpoint would use.

use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Core\Exporter\PrometheusExporter;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Sse\Core\Emitter\SseEmitter;
use KaririCode\Sse\Event\SseEvent;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Verifier;

require_once dirname(__DIR__) . '/bin/autoload.php';

putenv('RATE_LIMIT_SECRET=' . str_repeat('s', 32));
$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$json = static function (int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_THROW_ON_ERROR);
};
/** A counter all the workers of this server share. */
$count = static function (string $name): int {
    $file = fopen(sys_get_temp_dir() . '/lab-' . hash('sha256', $name), 'c+') ?: throw new RuntimeException('No counter file.');
    flock($file, LOCK_EX);
    $value = (int) stream_get_contents($file) + 1;
    rewind($file);
    fwrite($file, (string) $value);
    fclose($file);

    return $value;
};

match ($path) {
    '/health' => $json(200, ['status' => 'up']),
    '/echo' => $json(200, ['method' => $_SERVER['REQUEST_METHOD'], 'body' => json_decode((string) file_get_contents('php://input'), true)]),
    '/slow' => (static function () use ($json): void {
        usleep(2_000_000);
        $json(200, ['late' => true]);
    })(),
    // Fails twice for each key and then answers, as a service that restarts does.
    '/flaky' => ($attempt = $count('flaky:' . ($_GET['key'] ?? ''))) <= 2 ? $json(503, ['attempt' => $attempt]) : $json(200, ['attempt' => $attempt]),
    '/down' => $json(500, ['calls' => $count('down:' . ($_GET['key'] ?? ''))]),
    '/calls' => $json(200, ['calls' => $count('down:' . ($_GET['key'] ?? '')) - 1]),
    '/events' => (static function (): void {
        $emitter = new SseEmitter(retryMilliseconds: 100);
        $emitter->start();

        foreach (['first', 'second', 'third'] as $id => $text) {
            $emitter->emit(SseEvent::named('stock', json_encode(['text' => $text], JSON_THROW_ON_ERROR))->withId((string) $id));
        }
        $emitter->close();
    })(),
    '/webhook' => (static function () use ($json): void {
        try {
            $webhook = new Verifier([Secret::fromString((string) getenv('LAB_WEBHOOK_SECRET'))])->verify((string) file_get_contents('php://input'), getallheaders());
            $json(202, ['id' => $webhook->id]);
        } catch (\KaririCode\Contract\Exception\ExceptionInterface $refusal) {
            $json(401, ['refused' => $refusal::class]);
        }
    })(),
    // Continues the trace of the caller and exports its own span.
    '/traced' => (static function () use ($json): void {
        $container = LabApplication::boot(LabConfiguration::build(['observability' => ['service_name' => 'lab-web', 'tracing' => ['otlp_endpoint' => 'http://' . getenv('LAB_TELEMETRY') . '/v1/traces']]]));
        $observability = $container->get(Observability::class);
        $span = $observability->startSpan('answer', parent: $container->get(Propagator::class)->extract(array_change_key_case(getallheaders())));
        $json(200, ['traceId' => $span->traceId]);
        $span->end();
        $observability->flush();
    })(),
    '/metrics' => (static function () use ($count): void {
        $registry = new MetricRegistry();
        $registry->increment('lab_scrapes_total', (float) $count('scrapes'), ['service' => 'web']);
        header('Content-Type: text/plain; version=0.0.4');
        echo new PrometheusExporter($registry)->render();
    })(),
    default => $json(404, ['path' => $path]),
};
