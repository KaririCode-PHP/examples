<?php

declare(strict_types=1);

// Run from a freshly installed disposable starter, without existing operations.
use KaririCode\Http\Core\Message\ServerRequest;

if (($argv[1] ?? "") !== "--disposable") {
    exit(1);
}
require getcwd() . '/Boot.php';

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

check(!glob('operation-*') && OrderAccess::configured(new \KaririCode\Http\Core\Factory\HttpFactory()) === null, 'Use a fresh demo');
$dir = sys_get_temp_dir() . '/orders-' . bin2hex(random_bytes(10));
check(mkdir($dir, 0700), 'private directory');
$operation = 'operation-CotarPedido';
check(mkdir($operation), 'operation');
try {
    file_put_contents("$operation/http.php", "<?php return '/v1/Quote';");
    file_put_contents("$operation/console.php", "<?php return 'Quote';");
    $loads = 0;
    file_put_contents("$operation/action.php", '<?php ++$GLOBALS["loads"]; return static function(int $q): int { ++$GLOBALS["effects"]; return 1250 * $q; };');
    $effects = 0;
    file_put_contents('access-profile.php', "<?php return 'protected';");
    putenv("ORDERS_ACCESS_DIR=$dir");
    $token = bin2hex(random_bytes(32));
    file_put_contents("$dir/identities.json", json_encode([hash('sha256', $token) => [
        'subject' => 'example', 'memberships' => ['a' => 'buyer', 'b' => 'viewer'],
    ]], JSON_THROW_ON_ERROR));
    $app = new Starter(require 'config.php');
    $compiled = ($argv[2] ?? '') === '--compiled';
    if ($compiled) {
        $app = new Starter(null, build: $app->build());
        $loads = 0;
        // Inspection data must never redirect an authorized channel to another action.
        $app->map['console']['Quote'] = 'operation-Other';
        $app->map['http']['/v1/Quote'] = 'operation-Other';
    }
    $body = '{"quantity":2}';
    $request = new ServerRequest('POST', '/v1/Quote', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString($body));
    $http = $app->kernel->handle(...);
    $console = fn() => $app->console('Quote', $body);
    putenv('ORDERS_TOKEN');
    putenv('ORDERS_TENANT=a');
    check($http($request)->hasHeader('WWW-Authenticate') && $console()->getStatusCode() === 401, 'challenge');
    $request = $request->withHeader('Authorization', "Bearer $token")->withHeader('X-Tenant', 'a');
    putenv("ORDERS_TOKEN=$token");
    foreach (['b', 'unknown'] as $tenant) {
        putenv("ORDERS_TENANT=$tenant");
        check($http($request->withHeader('X-Tenant', $tenant))->getStatusCode() === 403
            && $console()->getStatusCode() === 403, 'role or tenant');
    }
    foreach (['identity', 'auth_result'] as $key) {
        check($http($request->withAttribute($key, 'fake'))->getStatusCode() === 400, 'reserved');
    }
    check($effects === 0, 'denied effect');
    check(!$compiled || $loads === 0, 'denial loaded a deferred action');
    putenv('ORDERS_TENANT=a');
    foreach ([$http($request), $console()] as $response) {
        check((string) $response->getBody() === '{"totalCentavos":2500}', 'price');
    }
    check($effects === 2, 'allowed effects');
    check(!$compiled || $loads === 2, 'expected one import per authorized channel');
    // Keep the quota assertions within one fixed minute.
    if (time() % 60 >= 58) {
        sleep(2);
    }
    for ($i = 0; $i < 11; ++$i) {
        $result = $console();
        if ($result->getStatusCode() === 429) {
            break;
        }
    }
    $before = $effects;
    $limited = $http($request);
    check($result->getStatusCode() === 429 && $limited->getStatusCode() === 429
        && (int) $limited->getHeaderLine('Retry-After') > 0 && $effects === $before, 'shared quota');
    for ($i = 0; $i < 61; ++$i) {
        $result = $http($request->withoutHeader('Authorization'));
    }
    check($result->getStatusCode() === 429 && $effects === $before, 'origin quota');
    check(!$compiled || $loads === 2, 'repeated dispatch reloaded a handler');
    echo "KC-13 passed on PHP ", PHP_VERSION, PHP_EOL;
} finally {
    file_put_contents('access-profile.php', "<?php return 'demo';\n");
    foreach (['http.php', 'console.php', 'action.php'] as $name) {
        unlink("$operation/$name");
    }
    rmdir($operation);
    foreach (['identities.json', 'quota.json'] as $name) {
        if (is_file("$dir/$name")) {
            unlink("$dir/$name");
        }
    }
    rmdir($dir);
}
