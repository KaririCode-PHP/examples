<?php

declare(strict_types=1);

// A fixture-only probe for the local server in 03-rest-api. Responses are
// observed over HTTP; this script never reads or modifies the store directly.

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * @param list<string> $headers
 * @param ?array<string,int|string> $payload
 * @return array{status:int, etag:string, location:string, body:string}
 */
function request(string $method, string $path, array $headers = [], ?array $payload = null): array
{
    expect($path === '/books' || preg_match('/\A\/books\/[1-9][0-9]*\z/', $path) === 1, 'Unexpected fixture route.');
    $http = [
        'method' => $method,
        'header' => implode("\r\n", ['Accept: application/json', ...$headers]),
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 5.0,
    ];
    if ($payload !== null) {
        $http['content'] = json_encode($payload, JSON_THROW_ON_ERROR);
    }
    $stream = fopen('http://127.0.0.1:8000' . $path, 'rb', false, stream_context_create(['http' => $http]));
    if ($stream === false) {
        throw new RuntimeException('Start the 03-rest-api example on 127.0.0.1:8000.');
    }
    try {
        $body = stream_get_contents($stream);
        $meta = stream_get_meta_data($stream);
        expect(is_string($body) && !$meta['timed_out'], 'Response read timed out.');
    } finally {
        fclose($stream);
    }
    /** @var list<string> $responseHeaders */
    $responseHeaders = $meta['wrapper_data'];
    $result = ['status' => 0, 'etag' => '', 'location' => '', 'body' => (string) $body];
    foreach ($responseHeaders as $line) {
        if (preg_match('/\AHTTP\/[0-9.]+ ([0-9]{3})(?: |\z)/', $line, $m) === 1) {
            $result['status'] = (int) $m[1];
        } elseif (str_starts_with(strtolower($line), 'etag:')) {
            $result['etag'] = trim(substr($line, strlen('etag:')));
        } elseif (str_starts_with(strtolower($line), 'location:')) {
            $result['location'] = trim(substr($line, strlen('location:')));
        }
    }

    return $result;
}

/** @return array{price:int,etag:string} */
function readBook(string $path): array
{
    $response = request('GET', $path);
    expect($response['status'] === 200 && $response['etag'] !== '', 'Read must return the current version.');
    $body = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect(is_array($body) && is_int($body['price'] ?? null), 'Expected an integer book price.');

    return ['price' => $body['price'], 'etag' => $response['etag']];
}

function edit(string $path, int $price, ?string $version): int
{
    $headers = ['Content-Type: application/merge-patch+json'];
    if ($version !== null) {
        expect(preg_match('/\A"[\x21\x23-\x7e]+"\z/', $version) === 1, 'Expected a strong, quoted version.');
        $headers[] = 'If-Match: ' . $version;
    }

    return request('PATCH', $path, $headers, ['price' => $price])['status'];
}

/** @return array{first_status:int,stale_status:int,price_after_stale:int,refresh_status:?int,final_price:int} */
function measureOutcome(bool $conditional): array
{
    $created = request('POST', '/books', ['Content-Type: application/json'], ['title' => 'Catalog edit fixture', 'price' => 3990]);
    expect($created['status'] === 201 && $created['location'] !== '', 'Expected a created fixture.');
    $path = $created['location'];
    try {
        $a = readBook($path);
        $b = readBook($path);
        expect($a === $b && $a['price'] === 3990, 'Both editors must open the same price and version.');
        $first = edit($path, 4500, $conditional ? $a['etag'] : null);
        expect($first === 200, 'First edit did not succeed.');
        $afterFirst = readBook($path);
        expect($afterFirst['price'] === 4500 && $afterFirst['etag'] !== $a['etag'], 'First edit must change the persisted price and its ETag.');
        $stale = edit($path, 4900, $conditional ? $b['etag'] : null);
        $afterStale = readBook($path);
        expect($stale === ($conditional ? 412 : 200), 'The stale response differs from the expected policy.');
        expect($afterStale['price'] === ($conditional ? 4500 : 4900), 'The persisted price differs from the expected policy.');
        if ($conditional) {
            expect($afterStale['etag'] === $afterFirst['etag'], 'A rejected edit must not change the version.');
        }
        $refresh = $conditional ? edit($path, 4900, $afterStale['etag']) : null;
        expect(!$conditional || $refresh === 200, 'An explicit edit using the refreshed version must succeed.');
        $final = readBook($path);
        expect($final['price'] === 4900, 'Expected the final intended price.');
        if ($conditional) {
            $invalid = request('PATCH', $path, [
                'Content-Type: application/merge-patch+json',
                'If-Match: ' . $final['etag'],
            ], ['price' => 'free']);
            expect($invalid['status'] === 422, 'A current edit with invalid fields must be rejected.');
            expect(readBook($path) === $final, 'Field validation must not change the price or ETag.');
        }

        return [
            'first_status' => $first,
            'stale_status' => $stale,
            'price_after_stale' => $afterStale['price'],
            'refresh_status' => $refresh,
            'final_price' => $final['price'],
        ];
    } finally {
        expect(request('DELETE', $path)['status'] === 204, 'Could not remove the probe fixture.');
        if ($conditional) {
            expect(edit($path, 4900, null) === 404, 'An edit of the deleted fixture must return 404.');
        }
    }
}

/** @return array{operation_id:string, if_match_documented:bool, response_412_documented:bool} */
function publishedContract(): array
{
    $source = file_get_contents(dirname(__DIR__) . '/03-rest-api/public/openapi.json');
    expect(is_string($source), 'Cannot read the example OpenAPI document.');
    $spec = json_decode((string) $source, true, flags: JSON_THROW_ON_ERROR);
    $operation = $spec['paths']['/books/{id}']['patch'] ?? null;
    expect(is_array($operation) && ($operation['operationId'] ?? null) === 'books.update', 'The PATCH operation is missing.');
    $ifMatch = null;
    foreach ($operation['parameters'] ?? [] as $parameter) {
        if (($parameter['in'] ?? '') === 'header' && strtolower((string) ($parameter['name'] ?? '')) === 'if-match') {
            expect($ifMatch === null, 'The contract declares If-Match more than once.');
            $ifMatch = $parameter;
        }
    }

    // The unguarded control succeeds, so this header must remain optional.
    expect(is_array($ifMatch) && ($ifMatch['schema']['type'] ?? null) === 'string'
        && ($ifMatch['required'] ?? false) === false, 'Document If-Match as an optional string header.');
    foreach ([200, 404, 412, 422] as $status) {
        expect(is_string($operation['responses'][$status]['description'] ?? null)
            && trim($operation['responses'][$status]['description']) !== '', "Document the observed PATCH response $status.");
    }

    return [
        'operation_id' => 'books.update',
        'if_match_documented' => true,
        'response_412_documented' => true,
    ];
}

echo json_encode([
    'control_without_precondition' => measureOutcome(false),
    'guarded_with_if_match' => measureOutcome(true),
    'exported_openapi' => publishedContract(),
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
