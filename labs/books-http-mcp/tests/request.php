<?php

declare(strict_types=1);

// One request in a process of its own, as a server would run it. The first
// argument says where the process dies: "before-commit", "after-commit", or
// "never". What reaches the caller is what this prints.

use BooksLab\Application;
use BooksLab\Database;
use BooksLab\Tests\CutStore;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Idempotency\Core\Store\PdoStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/CutStore.php';

[, $dies, $credential, $key, $body] = $argv;

$pdo = Database::connect();
$application = Application::create($pdo, require dirname(__DIR__) . '/config/clients.php', $dies === 'before-commit' ? new CutStore(new PdoStore($pdo)) : null);
$factory = new HttpFactory();
$response = $application->http->handle(
    $factory->createServerRequest('POST', 'http://127.0.0.1/books')
        ->withHeader('X-API-Key', $credential)
        ->withHeader('Idempotency-Key', '"' . $key . '"')
        ->withBody($factory->createStream($body)),
);

if ($dies === 'after-commit') {
    posix_kill(posix_getpid(), SIGKILL);
}

echo $response->getStatusCode(), ' ', $response->getBody();
