<?php

declare(strict_types=1);

// The server of bin/mcp.php, which stops or hangs when a call has committed and
// its answer has not left: the package writes its line in the log exactly there.

use BooksLab\ApiKeys;
use BooksLab\Application;
use BooksLab\Database;
use BooksLab\Mcp\BooksServer;
use BooksLab\Tests\Support\CutLog;
use KaririCode\Mcp\Core\Wire;

require dirname(__DIR__, 2) . '/vendor/kariricode/mcp/src/Core/Wire.php';

$wire = Wire::claim();

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/** @var array<string, array{key: string, roles: list<string>, tenant: string}> $clients */
$clients = require dirname(__DIR__, 2) . '/config/clients.php';
$caller = new ApiKeys($clients)->identity('crato-editor-demo-key');

BooksServer::of(Application::create(Database::connect(), $clients), $caller ?? throw new LogicException('No such key.'), new CutLog($argv[1] === 'dies'
    ? static fn(): bool => posix_kill(posix_getpid(), 9)
    : static fn(): int => sleep(1_000)))->serve($wire);
