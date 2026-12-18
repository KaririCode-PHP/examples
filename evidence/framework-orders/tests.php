<?php

declare(strict_types=1);

use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\ServerRequest;

require __DIR__ . '/bootstrap.php';

[$kernel, $report, $provider] = bootOrders(Environment::Testing);
foreach ([
    ['GET', '/health', 200, ['status' => 'ok']],
    ['GET', '/orders/1?test=1', 200, ['id' => 1, 'totalCentavos' => 1250, 'moeda' => 'BRL']],
    ['GET', '/orders/2', 404, ['error' => 'Not Found']],
    ['POST', '/orders/1', 405, ['error' => 'Method Not Allowed']],
] as [$method, $path, $status, $expected]) {
    $response = $kernel->handle(new ServerRequest($method, $path));
    if ($response->getStatusCode() !== $status
        || $response->getHeaderLine('Content-Type') !== 'application/json'
        || ($status === 405 && $response->getHeaderLine('Allow') !== 'GET')
        || json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR) !== $expected) {
        throw new RuntimeException("Unexpected response for $method $path");
    }
}
if ($report->providers !== [OrdersProvider::class] || $report->environment !== Environment::Testing
    || $provider->registrations !== 1 || $provider->boots !== 1) {
    throw new RuntimeException('Expected one registration and one boot');
}
echo json_encode(['php' => PHP_VERSION, 'report' => $report, 'requests' => 4], JSON_THROW_ON_ERROR), PHP_EOL;
