<?php

declare(strict_types=1);

use KaririCode\Http\Factory\HttpFactory;
use KaririCode\Http\Message\Response;
use KaririCode\Http\Message\ServerRequest;
use KaririCode\Http\Message\Stream;

require $argv[1] . '/vendor/autoload.php';

$factory = new HttpFactory();
$data = '{"quantity":2}';
$large = str_repeat('x', 8192);
$headers = ['Content-Type' => 'application/json'];
$cases = [
    'empty' => static fn() => Stream::empty(),
    'small' => static fn() => Stream::fromString($data),
    '8k' => static fn() => Stream::fromString($large),
    'post' => static fn() => new ServerRequest('POST', '/v1/CotarPedido', $headers, Stream::fromString($data)),
    'direct' => static fn() => new Response(200, '', $headers, Stream::fromString($data)),
    'factory' => static fn() => $factory->createResponse(200)
        ->withHeader('Content-Type', 'application/json')->withBody($factory->createStream($data)),
    'whole_read' => static fn() => (string) Stream::fromString($data),
    'partial_read' => static fn() => Stream::fromString($data)->read(4),
    'write' => static fn() => Stream::empty()->write($data),
    'roundtrip' => static function () use ($headers, $data) {
        $request = new ServerRequest('POST', '/v1/CotarPedido', $headers, Stream::fromString($data));
        $quantity = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR)['quantity'];
        $json = json_encode(['totalCentavos' => 1250 * $quantity], JSON_THROW_ON_ERROR);
        $response = new Response(200, '', $headers, Stream::fromString($json));

        return $response->getBody()->getContents();
    },
];

if ($cases['roundtrip']() !== '{"totalCentavos":2500}' || $cases['partial_read']() !== '{"qu'
    || $cases['whole_read']() !== $data || $cases['write']() !== strlen($data)) {
    throw new RuntimeException('Unexpected output');
}
$offset = ((int) $argv[2] - 1) % count($cases);
foreach (array_slice($cases, $offset) + array_slice($cases, 0, $offset) as $name => $make) {
    for ($i = 0; $i < 1000; ++$i) {
        $make();
    }
    $start = hrtime(true);
    for ($i = 0; $i < 20000; ++$i) {
        $make();
    }
    $ns = (hrtime(true) - $start) / 20000;
    $live = array_fill(0, 512, null);
    $base = memory_get_usage();
    for ($i = 0; $i < 512; ++$i) {
        $live[$i] = $make();
    }
    $bytes = (memory_get_usage() - $base) / 512;
    printf("%s,%.2f,%.2f\n", $name, $ns, is_object($live[0]) ? $bytes : 0);
    unset($live);
}
