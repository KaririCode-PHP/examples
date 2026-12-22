<?php

declare(strict_types=1);

// The MCP door, over standard input and output. The client that starts it gives
// the API key in BOOKS_API_KEY, as MCP says for this transport: the caller and
// its tenant come from the key, and never from a message. It belongs under the
// supervisor of kariricode/mcp:
//
//     BOOKS_API_KEY=crato-editor-demo-key vendor/bin/mcp-supervise \
//         --call-seconds=10 --memory-mib=256 --written-mib=1 --processes=0 -- php bin/mcp.php

use BooksLab\ApiKeys;
use BooksLab\Application;
use BooksLab\Database;
use BooksLab\Mcp\BooksServer;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Core\Logger;
use KaririCode\Logging\Core\Sink\StdoutSink;
use KaririCode\Mcp\Core\Wire;

// Before anything else is loaded: nothing but messages may reach the client.
require dirname(__DIR__) . '/vendor/kariricode/mcp/src/Core/Wire.php';

$wire = Wire::claim();

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var array<string, array{key: string, roles: list<string>, tenant: string}> $clients */
$clients = require dirname(__DIR__) . '/config/clients.php';
$caller = new ApiKeys($clients)->identity((string) getenv('BOOKS_API_KEY'));

if ($caller === null) {
    fwrite(STDERR, "BOOKS_API_KEY has no key of this shop, so there is nobody to serve.\n");
    exit(1);
}

BooksServer::of(
    Application::create(Database::connect(), $clients),
    $caller,
    Logger::withHandler(new StreamHandler(new StdoutSink(useStderr: true)), channel: 'books-mcp'),
)->serve($wire);
