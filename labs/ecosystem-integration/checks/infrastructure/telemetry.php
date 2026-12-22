<?php

declare(strict_types=1);

// Spans, logs and metrics, read back from Tempo, Loki and Prometheus.

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use EcosystemLab\Peer;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Propagator;
use KaririCode\Observability\Enum\LogLevel;

$boot = static fn(string $address): \KaririCode\DependencyInjection\Core\Container => LabApplication::boot(LabConfiguration::build([
    'observability' => ['service_name' => 'lab-checks', 'environment' => 'production', 'tracing' => ['otlp_endpoint' => "http://{$address}/v1/traces"]],
    'logging' => ['channels' => ['app' => ['level' => 'info', 'handlers' => [['type' => 'socket', 'host' => 'tcp://' . strtok($address, ':'), 'port' => 5170, 'formatter' => 'json']], 'processors' => []]]],
]));
/** @return array<array-key, mixed> the trace once Tempo has $spans spans of it */
$trace = static fn(string $id, int $spans): array => Peer::eventually(static function () use ($id, $spans): ?array {
    $found = Peer::json("http://tempo:3200/api/traces/{$id}");

    return $found !== null && substr_count((string) json_encode($found), '"spanId"') >= $spans ? $found : null;
}, "Trace {$id} with {$spans} spans in Tempo");

return [
    'Telemetry: one trace crosses two services' => ['LAB_TELEMETRY', static function (string $address) use ($boot, $trace): string {
        $container = $boot($address);
        $observability = $container->get(Observability::class);
        $span = $observability->startSpan('call');
        $headers = $container->get(Propagator::class)->inject($span->spanContext);
        $lines = array_map(static fn(string $name, string $value): string => "{$name}: {$value}", array_keys($headers), $headers);
        $answer = json_decode((string) file_get_contents('http://' . getenv('LAB_WEB') . '/traced', false, stream_context_create(['http' => ['header' => $lines]])), true);
        $span->end();
        $observability->flush();
        Check::same($span->traceId, $answer['traceId'] ?? null, 'The trace the other service continued');
        $stored = (string) json_encode($trace($span->traceId, 2));
        Check::that(str_contains($stored, 'lab-checks') && str_contains($stored, 'lab-web'), 'Both services are in the trace');

        return 'W3C traceparent, stored in Tempo';
    }],
    'Telemetry: a log is found by the trace it belongs to' => ['LAB_TELEMETRY', static function (string $address) use ($boot): string {
        $container = $boot($address);
        $observability = $container->get(Observability::class);
        $span = $observability->startSpan('reserve');
        $observability->log(LogLevel::Error, 'Reservation refused', ['sku' => 'sku-1']);
        $span->end();
        $query = rawurlencode('{service_name="ecosystem-lab"} | trace_id="' . $span->traceId . '"');
        $found = Peer::eventually(static fn(): ?array => (Peer::json("http://loki:3100/loki/api/v1/query_range?since=10m&query={$query}")['data']['result'] ?? []) ?: null, 'The log in Loki');
        Check::that(str_contains((string) json_encode($found), 'Reservation refused'), 'The message');

        return 'observability → logging → collector → Loki';
    }],
    'Telemetry: no secret reaches Tempo or Loki' => ['LAB_TELEMETRY', static function (string $address) use ($boot, $trace): string {
        $secret = 'hunter2' . bin2hex(random_bytes(8));
        $container = $boot($address);
        $observability = $container->get(Observability::class);
        $span = $observability->startSpan('connect');
        $span->setAttribute('db.connection.password', $secret)->setAttribute('http.request.header.authorization', 'Basic ' . $secret);
        $span->recordException(new RuntimeException("refused: password={$secret}"));
        $observability->log(LogLevel::Error, 'Connection refused', ['password' => $secret, 'api_key' => $secret, 'headers' => ['Cookie' => $secret], 'db' => ['password' => $secret]]);
        $span->end();
        $observability->flush();
        Check::that(!str_contains((string) json_encode($trace($span->traceId, 1)), $secret), 'The secret is not in Tempo');
        $query = rawurlencode('{service_name="ecosystem-lab"} |= "' . $span->traceId . '"');
        $found = Peer::eventually(static fn(): ?array => (Peer::json("http://loki:3100/loki/api/v1/query_range?since=10m&query={$query}")['data']['result'] ?? []) ?: null, 'The log in Loki');
        Check::that(!str_contains((string) json_encode($found), $secret), 'The secret is not in Loki');

        return 'with no processor named in the configuration';
    }],
    'Telemetry: Prometheus reads the exposition' => ['LAB_TELEMETRY', static function (): string {
        $read = static fn(): ?float => ($value = Peer::json('http://prometheus:9090/api/v1/query?query=lab_scrapes_total')['data']['result'][0]['value'][1] ?? null) === null ? null : (float) $value;
        $first = Peer::eventually($read, 'The first sample');
        $later = Peer::eventually(static fn(): ?float => ($now = $read()) > $first ? $now : null, 'A later sample');
        $failed = Peer::json('http://prometheus:9090/api/v1/query?query=up')['data']['result'][0]['value'][1] ?? null;
        Check::same('1', $failed, 'The state of the target');

        return "{$first} → {$later}";
    }],
    'Telemetry: a collector that is down does not reach the application' => ['LAB_TELEMETRY', static function () use ($boot): string {
        $observability = $boot('127.0.0.1:1')->get(Observability::class);
        $start = hrtime(true);

        for ($request = 0; $request < 20; ++$request) {
            $span = $observability->startSpan('request');
            $observability->log(LogLevel::Error, 'Refused');
            $span->end();
        }
        $observability->flush();
        $elapsed = (hrtime(true) - $start) / 1e6;
        Check::that($elapsed < 5000, 'Twenty requests take less than 5 s, not ' . round($elapsed) . ' ms');

        return round($elapsed) . ' ms for 20 requests';
    }],
];
