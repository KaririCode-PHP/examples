<?php

declare(strict_types=1);

use KaririCode\Examples\Reconciliation\{Conflict, InputRejected, Reconcile, Report, Retryable};

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/Report.php';
require __DIR__ . '/src/Reconcile.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

try {
    $command = $argv[1] ?? '';
    $path = $argv[2] ?? '';
    $id = $argv[3] ?? '';
    if ($command === 'init' && count($argv) === 3) {
        $new = @fopen($path, 'x');
        if ($new === false) {
            throw new InputRejected('Choose a new SQLite path; init never overwrites a database.');
        }
        fclose($new);
        $db = Reconcile::connect($path);
        $db->exec('PRAGMA journal_mode = WAL');
        $db->beginTransaction();
        $db->exec(file_get_contents(__DIR__ . '/src/schema.sql'));
        $db->commit();
        echo "Fixture initialized.\n";
        exit(0);
    }
    $result = match (true) {
        $command === 'run' && count($argv) === 5 => (new Reconcile(Reconcile::connect($path)))->run($id, Report::read($argv[4])),
        $command === 'inspect' && count($argv) === 4 => (new Reconcile(Reconcile::connect($path)))->summary($id),
        default => throw new InputRejected('Usage: php cli.php init NEW_DB | run DB BATCH CSV | inspect DB BATCH'),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
} catch (InputRejected | Conflict | Retryable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(match (true) {
        $error instanceof Retryable => 75,
        $error instanceof Conflict => 3,
        default => 2,
    });
}
