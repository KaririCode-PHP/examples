<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;
use React\EventLoop\Loop;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;

require __DIR__ . '/vendor/autoload.php';
require dirname(__DIR__) . '/catalog.php';
require __DIR__ . '/WalCheckpoint.php';
require __DIR__ . '/DurableWriter.php';

$arm = $argv[1] ?? '';
$port = filter_var($argv[2] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
$dbPath = getenv('CAPACITY_DB') ?: '';
if (!in_array($arm, ['kariricode', 'symfony'], true) || $port === false || !is_file($dbPath)) {
    fwrite(STDERR, "Usage: CAPACITY_DB=/absolute/fixture.db php worker.php kariricode|symfony PORT\n");
    exit(2);
}

require __DIR__ . '/' . $arm . '.php';
$mode = getenv('CAPACITY_WRITE_MODE') ?: 'inline';
if (!in_array($mode, ['inline', 'worker'], true)
    || ($mode === 'worker' && ($arm !== 'kariricode' || WalCheckpoint::config() !== null))) {
    throw new RuntimeException('The writer experiment supports KaririCode only and is separate from the WAL sidecar.');
}

$dispatch = null;
$invoke = static function (ServerRequestInterface $request) use (&$dispatch): ResponseInterface {
    try {
        return $dispatch($request);
    } catch (Throwable $error) {
        error_log($error->getMessage());
        return Response::json(['error' => 'internal_error'])->withStatus(500);
    }
};
$server = new HttpServer(static function (ServerRequestInterface $request) use ($invoke, $mode): ResponseInterface|PromiseInterface {
    if ($mode !== 'worker' || $request->getMethod() !== 'POST') {
        return $invoke($request);
    }
    // The benchmark pipeline is request-local/stateless; never suspend an arbitrary application's middleware.
    $done = new Deferred();
    $fiber = new Fiber(static function () use ($done, $invoke, $request): void {
        $done->resolve($invoke($request));
    });
    $fiber->start();
    return $done->promise();
});
$server->on('error', static function (Throwable $error): void {
    error_log($error->getMessage());
});
$listen = static function () use ($server, $port): void { $server->listen(new SocketServer("127.0.0.1:$port")); };
if ($mode === 'inline') {
    $dispatch = $arm === 'kariricode' ? bootKaririCode(WalCheckpoint::writerConnection()) : bootSymfony();
    $listen();
} else {
    $capacity = filter_var(getenv('CAPACITY_WRITE_QUEUE') ?: '128', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 512],
    ]);
    if ($capacity === false || !function_exists('pcntl_signal')) {
        throw new RuntimeException('The writer experiment requires pcntl and a queue capacity between 1 and 512.');
    }
    $reader = new PDO('sqlite:' . $dbPath, null, null, [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
    $reader->exec('PRAGMA query_only=ON; PRAGMA busy_timeout=50');
    $writer = new DurableWriter($capacity, $listen);
    $dispatch = bootKaririCode($reader, new Catalog(null, $writer->reserve(...)));
    Loop::addSignal(SIGTERM, static function () use ($writer): void { $writer->shutdown(); Loop::stop(); });
    Loop::addSignal(SIGINT, static function () use ($writer): void { $writer->shutdown(); Loop::stop(); });
}
