<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;

require __DIR__ . '/vendor/autoload.php';
require dirname(__DIR__) . '/catalog.php';
require __DIR__ . '/WalCheckpoint.php';

$arm = $argv[1] ?? '';
$port = filter_var($argv[2] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
$dbPath = getenv('CAPACITY_DB') ?: '';
if (!in_array($arm, ['kariricode', 'symfony'], true) || $port === false || !is_file($dbPath)) {
    fwrite(STDERR, "Usage: CAPACITY_DB=/absolute/fixture.db php worker.php kariricode|symfony PORT\n");
    exit(2);
}

require __DIR__ . '/' . $arm . '.php';
$dispatch = $arm === 'kariricode' ? bootKaririCode(WalCheckpoint::writerConnection()) : bootSymfony();
$server = new HttpServer(static function (ServerRequestInterface $request) use ($dispatch): ResponseInterface {
    try {
        return $dispatch($request);
    } catch (Throwable $error) {
        error_log($error->getMessage());
        return Response::json(['error' => 'internal_error'])->withStatus(500);
    }
});
$server->on('error', static function (Throwable $error): void {
    error_log($error->getMessage());
});
$server->listen(new SocketServer("127.0.0.1:$port"));
