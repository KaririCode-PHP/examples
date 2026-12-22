<?php

declare(strict_types=1);

// One request over HTTP in a process of its own, as a server would run it. The
// first argument says where the process dies: "before-commit", "after-commit"
// or "never". SIGKILL runs no finally and no shutdown function, so what this
// prints is all that reaches the client.

use BooksLab\Application;
use BooksLab\Database;
use BooksLab\Tests\Support\CutStore;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Idempotency\Core\Store\PdoStore;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[, $dies, $key, $body] = $argv;

$die = static fn(): bool => posix_kill(posix_getpid(), 9);
$pdo = Database::connect();
/** @var array<string, array{key: string, roles: list<string>, tenant: string}> $clients */
$clients = require dirname(__DIR__, 2) . '/config/clients.php';
$application = Application::create($pdo, $clients, $dies === 'before-commit' ? new CutStore(new PdoStore($pdo), $die) : null);
$factory = new HttpFactory();
$response = $application->http->handle(
    $factory->createServerRequest('POST', 'http://127.0.0.1/books')
        ->withHeader('X-API-Key', 'crato-editor-demo-key')
        ->withHeader('Idempotency-Key', '"' . $key . '"')
        ->withBody($factory->createStream($body)),
);

if ($dies === 'after-commit') {
    $die();
}

echo $response->getStatusCode(), ' ', $response->getBody();
