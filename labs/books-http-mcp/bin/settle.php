<?php

declare(strict_types=1);

// Settles a call that was cut off, from a process of its own: what an operator
// runs after finding out what happened. It needs the call, and nothing that
// the first process had in memory.
//
//   php bin/settle.php <client> <key> <arguments> did-not-run
//   php bin/settle.php <client> <key> <arguments> ran <result>

use BooksLab\Application;
use BooksLab\BookAdded;
use BooksLab\BookCall;
use BooksLab\Caller;
use BooksLab\Database;
use KaririCode\Exception\Failure;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\ValueObject\JsonObject;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var array<string, array{key: string, roles: list<string>, tenant: string}> $clients */
$clients = require dirname(__DIR__) . '/config/clients.php';
[, $client, $key, $arguments, $answer, $result] = [...$argv, '', '', '', '', ''];

if (!isset($clients[$client]) || !in_array($answer, ['ran', 'did-not-run'], true)) {
    fwrite(STDERR, "Usage: php bin/settle.php <client> <key> <arguments> did-not-run|ran [<result>]\n");
    exit(2);
}

try {
    $object = StrictJsonReader::read($arguments);
    $call = BookCall::of(caller: Caller::ofClient($client, $clients[$client]), key: new IdempotencyKey($key), arguments: $object instanceof JsonObject ? $object : new JsonObject());
    $reconciliation = Application::create(Database::connect(), $clients)->reconciliation;
    $answer === 'ran' ? $reconciliation->ran($call, BookAdded::fromJson($result)) : $reconciliation->didNotRun($call);
} catch (Throwable $failure) {
    fwrite(STDERR, Failure::of($failure)->message . "\n");
    exit(1);
}

echo $answer === 'ran' ? "Settled: the next call like it gets the book.\n" : "Settled: the next call like it runs.\n";
