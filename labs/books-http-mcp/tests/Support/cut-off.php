<?php

declare(strict_types=1);

// A process that commits its key before its effect, as a call to another
// system has to, and dies there. The claim that it held in memory is gone.

use BooksLab\BookCall;
use BooksLab\Caller;
use BooksLab\Database;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Idempotency\ValueObject\Claim;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\ValueObject\JsonObject;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[, $key, $body] = $argv;

/** @var array<string, array{key: string, roles: list<string>, tenant: string}> $clients */
$clients = require dirname(__DIR__, 2) . '/config/clients.php';
$arguments = StrictJsonReader::read($body);
$call = BookCall::of(caller: Caller::ofClient('crato-editor', $clients['crato-editor']), key: new IdempotencyKey($key), arguments: $arguments instanceof JsonObject ? $arguments : new JsonObject());
$store = new PdoStore(Database::connect());
$claim = $store->transactional(static fn(): Claim => new Idempotency($store, lockSeconds: 1)->begin(key: $call->key, fingerprint: $call->digest(), scope: $call->scope()));

echo $claim->outcome->name;
posix_kill(posix_getpid(), 9);
