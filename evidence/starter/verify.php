<?php

declare(strict_types=1);

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Framework\Exception\ProviderException;
use KaririCode\Http\Core\Message\ServerRequest;

require getcwd() . '/Boot.php';

function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function rejected(Closure $probe, string $reason): void
{
    try {
        $probe();
    } catch (StarterIssue $e) {
        check(str_contains($e->getMessage(), $reason), $e->getMessage());
        return;
    }
    throw new RuntimeException("Missing rejection: $reason");
}

$config = require 'config.php';
final class EarlyProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->get(Orders::class);
    }

    public function boot(): void {}
}
foreach ([
    [['environment' => 'production'], 'conflicting environment'],
    [['providers' => [OrdersProvider::class, OrdersProvider::class]], 'duplicate provider'],
    [['adapters' => []], 'not collected'],
    [['locale' => 'unknown'], 'unsupported locale'],
] as [$changes, $reason]) {
    rejected(fn() => new Starter($changes + $config), $reason);
}
foreach ([[[], 'missing binding', null], [[EarlyProvider::class], '', 9311]] as [$providers, $reason, $previousCode]) {
    try {
        new Starter(['providers' => $providers] + $config);
        throw new RuntimeException('Missing failed registration.');
    } catch (ProviderException $error) {
        check($error->getCode() === 9312, 'wrong stage');
        $previous = $error->getPrevious();
        check($previous !== null && ($previousCode !== null
            ? $previous->getCode() === $previousCode
            : str_contains($previous->getMessage(), $reason)), 'wrong registration failure');
    }
}

foreach (['APP_ENV', 'KCODE_ENV'] as $key) {
    putenv("$key=private-token");
    rejected(fn() => new Starter($config), 'invalid mode');
    putenv($key);
}

$events = [];
$sink = static function (array $event) use (&$events): void {
    $events[] = $event;
};
$app = new Starter($config, $sink);
$t = $app->transport;
$ok = static fn(int $q): int => $q * 1250;
$fail = static fn() => throw new RuntimeException('private-token');
$body = '{"quantity":2}';
foreach ([
    [$ok, '{', null, 400, 'decode'],
    [$ok, '{}', null, 422, 'decode'],
    [$fail, $body, null, 500, 'run'],
    [$ok, $body, $fail, 500, 'encode'],
] as $i => [$action, $payload, $encoder, $status, $phase]) {
    $response = $t->invoke($action, $payload, sink: $sink, encoder: $encoder);
    check($response->getStatusCode() === $status && !str_contains((string) $response->getBody(), 'private-token'), 'public error');
    check(count($events) === $i + 1 && $events[$i]['phase'] === $phase, 'phase');
    check(isset($events[$i]['phasesNs']['pipeline']) === ($phase === 'encode'), 'actual pipeline');
}
check($t->invoke($ok, $body, sink: $fail)->getStatusCode() === 200, 'optional sink');
$request = new ServerRequest('POST', '/v1/CotarPedido', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString($body));
for ($i = 0; $i < 100; ++$i) {
    $r = $app->kernel->handle($request->withHeader('X-Request-ID', "private-token-$i")
        ->withHeader('Accept-Language', $i % 2 ? '' : 'en-US'));
    check($r->getHeaderLine('Content-Language') === ($i % 2 ? 'pt-BR' : 'en-US'), 'locale leak');
}
check(count($events) === 104 && !str_contains(json_encode($events), 'private-token'), 'event count and privacy');
$series = array_unique(array_map(fn($e) => implode('/', [$e['transport'], $e['status'], $e['phase']]), array_slice($events, 4)));
check(count($series) === 1, 'cardinality');
$id = $app->build();
$compiled = new Starter($config, build: $id);
$cases = [$request, $request->withMethod('GET'), $request->withHeader('Accept', 'text/plain'),
    $request->withHeader('Content-Type', 'text/plain'), new ServerRequest('GET', '/health'),
    new ServerRequest('GET', '/orders/1'), new ServerRequest('GET', '/missing')];
$results = [];
foreach ($cases as $case) {
    $snapshot = static function ($runtime) use ($case) {
        $r = $runtime->kernel->handle($case);
        return [$r->getStatusCode(), $r->getHeaders(), (string) $r->getBody()];
    };
    check($snapshot($app) === $snapshot($compiled), 'compiled parity');
    $results[] = $snapshot($app)[0];
}
check($results === [200, 405, 406, 415, 200, 200, 404], 'status contract');
check((string) $compiled->console('CotarPedido', $body)->getBody() === (string) $compiled->kernel->handle($request)->getBody(), 'channel parity');
putenv('APP_LOCALE=en_US');
rejected(fn() => new Starter($config, build: $id), 'stale');
putenv('APP_LOCALE');
foreach (['composer.lock', 'operation-CotarPedido/action.php', 'config.php', "build/$id/settings.json", "build/$id/services.php", "build/$id/routes.json"] as $path) {
    $saved = file_get_contents($path);
    try {
        file_put_contents($path, $saved . "\n");
        rejected(fn() => new Starter($config, build: $id), 'stale');
    } finally {
        file_put_contents($path, $saved);
    }
}
rename("build/$id/routes.json", "build/$id/saved");
rejected(fn() => new Starter($config, build: $id), 'incomplete');
rename("build/$id/saved", "build/$id/routes.json");
echo json_encode(['build' => $id, 'statuses' => $results, 'ids' => 100, 'series' => $series,
    'trace' => array_slice($events, 0, 5)], JSON_THROW_ON_ERROR), PHP_EOL;
