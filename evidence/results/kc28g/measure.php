<?php

declare(strict_types=1);

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;

require __DIR__ . '/../../framework-orders/vendor/autoload.php';

const ITERATIONS = 20000;
const LIVE = 512;

$factory = new HttpFactory();
$data = '{"quantity":2}';
$large = str_repeat('x', 8192);
$headers = ['Content-Type' => 'application/json'];
$uri = '/v1/CotarPedido';
$cases = [
    'empty_stream' => static fn() => Stream::empty(),
    'small_stream' => static fn() => Stream::fromString($data),
    '8k_stream' => static fn() => Stream::fromString($large),
    'request' => static fn() => new ServerRequest('POST', $uri, $headers, Stream::fromString($data)),
    'response' => static fn() => new Response(200, '', $headers, Stream::fromString($data)),
    'factory_response' => static fn() => $factory->createResponse(200)
        ->withHeader('Content-Type', 'application/json')->withBody($factory->createStream($data)),
];

foreach ($cases as $name => $make) {
    $value = $make();
    if ($value instanceof Stream) {
        $expected = match ($name) {
            'empty_stream' => '',
            '8k_stream' => $large,
            default => $data,
        };
        if ($value->getContents() !== $expected) {
            throw new RuntimeException($name);
        }
    } elseif ($value->getHeaderLine('Content-Type') !== 'application/json' || (string) $value->getBody() !== $data) {
        throw new RuntimeException($name);
    }
    unset($value);
    for ($i = 0; $i < 1000; ++$i) {
        $make();
    }
}

echo "round,case,ns_per_call,live_bytes_per_object\n";
for ($round = 0; $round < 12; ++$round) {
    foreach ($cases as $name => $make) {
        $start = hrtime(true);
        for ($i = 0; $i < ITERATIONS; ++$i) {
            $make();
        }
        $ns = (hrtime(true) - $start) / ITERATIONS;
        $objects = array_fill(0, LIVE, null);
        $base = memory_get_usage();
        for ($i = 0; $i < LIVE; ++$i) {
            $objects[$i] = $make();
        }
        $bytes = (memory_get_usage() - $base) / LIVE;
        unset($objects);
        printf("%d,%s,%.2f,%.2f\n", $round + 1, $name, $ns, $bytes);
    }
    $first = array_key_first($cases);
    $rotate = $cases[$first];
    unset($cases[$first]);
    $cases[$first] = $rotate;
}
