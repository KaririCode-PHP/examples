<?php

declare(strict_types=1);
require __DIR__ . "/catalog.php";

[$command, $origin, $phase] = $argv + [1 => '', 2 => ''];
if (!preg_match('~^http://(?:127\.0\.0\.1|localhost|10\.[0-9.]+|192\.168\.[0-9.]+|172\.(?:1[6-9]|2[0-9]|3[01])\.[0-9.]+):[0-9]+$~D', $origin)) {
    throw new RuntimeException('Use an authorized isolated private HTTP origin with a port.');
}
function normalized(array $value): array
{
    if (!array_is_list($value)) {
        ksort($value);
    }
    return array_map(static fn (mixed $entry): mixed => is_array($entry) ? normalized($entry) : $entry, $value);
}

function expect(string $method, string $path, int $status, array $expected, ?string $key = null, ?string $body = null): void
{
    global $origin;
    $headers = ($key === null ? "" : "Idempotency-Key: $key\r\n") . ($body === null ? "" : "Content-Type: application/json");
    $res = file_get_contents($origin . $path, false, stream_context_create(['http' => [
        'method' => $method, 'header' => $headers, 'content' => $body ?? '',
        'ignore_errors' => true, 'timeout' => 5, 'follow_location' => 0,
    ]]));
    $header = $http_response_header ?? [];
    $type = preg_grep('~^Content-Type: application/json(?:;|$)~i', $header);
    $actual = json_decode($res ?: '', true, flags: JSON_THROW_ON_ERROR);
    if (!str_contains($header[0] ?? '', " $status ") || !$type || !is_array($actual) || normalized($actual) !== normalized($expected)) {
        throw new RuntimeException("$method $path: unexpected status, media type or payload.");
    }
}

if ($phase === 'after-restart') {
    expect('GET', '/products/1', 200, ['id' => 1, 'price_cents' => 1001, 'stock' => 999998]);
    expect('POST', '/reservations', 200, ['key' => 'contract-1', 'product_id' => 1, 'qty' => 2],
        'contract-1', '{"product_id":1,"qty":2}');
    echo "Restart and durable replay: passed\n";
    exit;
}
expect('GET', '/health', 200, ['ok' => true]);
expect('GET', '/products?after=9998', 200, ['items' => [
    ['id' => 9999, 'price_cents' => 10999, 'stock' => 1000000],
    ['id' => 10000, 'price_cents' => 11000, 'stock' => 1000000],
]]);
expect('GET', '/products?after=-1', 400, ['error' => 'invalid_cursor']);
expect('GET', '/products/10001', 404, ['error' => 'not_found']);
expect('POST', '/reservations', 400, ['error' => 'invalid_request'], 'invalid', '{');
expect('POST', '/reservations', 400, ['error' => 'invalid_request'], 'oversized',
    '{"product_id":1,"qty":1}' . str_repeat(' ', Catalog::MAX_RESERVATION_BODY));
expect('POST', '/reservations', 400, ['error' => 'invalid_request'], null, '{"product_id":1,"qty":1}');
expect('POST', '/reservations', 400, ['error' => 'invalid_request'], 'invalid', '{"product_id":1,"qty":11}');
expect('POST', '/reservations', 201, ['key' => 'contract-1', 'product_id' => 1, 'qty' => 2],
    'contract-1', '{"product_id":1,"qty":2}');
expect('POST', '/reservations', 200, ['key' => 'contract-1', 'product_id' => 1, 'qty' => 2],
    'contract-1', '{"product_id":1,"qty":2}');
expect('POST', '/reservations', 409, ['error' => 'idempotency_conflict'], 'contract-1', '{"product_id":1,"qty":3}');
expect('GET', '/products/1', 200, ['id' => 1, 'price_cents' => 1001, 'stock' => 999998]);
echo "12 HTTP contract checks: passed\n";
