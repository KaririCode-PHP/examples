<?php

declare(strict_types=1);

// The server of bin/mcp.php, which stops or hangs when a call has committed and
// its answer has not left: the package writes its line in the log exactly there.

use BooksLab\ApiKeys;
use BooksLab\Application;
use BooksLab\Database;
use BooksLab\Mcp\BooksServer;
use BooksLab\Tests\Support\CutLog;
use BooksLab\Tests\Support\CutStore;
use BooksLab\Tests\Support\StuckTransaction;
use KaririCode\Contract\Security\Identity;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Mcp\Core\Wire;

require dirname(__DIR__, 2) . '/vendor/kariricode/mcp/src/Core/Wire.php';

$wire = Wire::claim();

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/** @var array<string, array{key: string, roles: list<string>, tenant: string}> $clients */
$clients = require dirname(__DIR__, 2) . '/config/clients.php';

// The one that is stuck adds the book, loses its key and does not roll back.
$stuck = $argv[1] === 'stuck' ? new StuckTransaction((string) getenv('BOOKS_DSN'), (string) getenv('BOOKS_DB_USER')) : null;
$application = $stuck === null
    ? Application::create(Database::connect(), $clients)
    : Application::create($stuck, $clients, new CutStore(new PdoStore($stuck), static fn(): bool => false));

BooksServer::of($application, static fn(): ?Identity => new ApiKeys($clients)->identity('crato-editor-demo-key'), new CutLog(match ($argv[1]) {
    'dies' => static fn(): bool => posix_kill(posix_getpid(), 9),
    'hangs' => static fn(): int => sleep(1_000),
    default => static fn(): null => null,
}))->serve($wire);
