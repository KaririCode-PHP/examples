<?php

declare(strict_types=1);

use FieldGuide\Sqlite\Database;
use FieldGuide\Telemetry\Runtime;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function telemetryReply(array $body, int $status = 0): never
{
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($status);
}

$command = $argv[1] ?? 'doctor';
$declared = $command === 'doctor' && ($argv[2] ?? null) === '--declared' && $argc === 3;
$mode = getenv('APP_ENV');
$prerequisite = match (true) {
    PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 90000 || !extension_loaded('pdo_sqlite') || !extension_loaded('mbstring') || !extension_loaded('tokenizer')
        => 'Use PHP 8.4+ in the 8.x line with pdo_sqlite, mbstring and tokenizer.',
    $mode !== false && $mode !== 'local' => 'Local demo only. Unset APP_ENV or set APP_ENV=local.',
    !is_file(__DIR__ . '/vendor/autoload.php') => 'Run composer install in field-guide.',
    default => null,
};
if ($declared || $prerequisite !== null) {
    telemetryReply(['ok' => $prerequisite === null, 'mode' => 'declared', 'boot' => 'not-run',
        'reason' => $prerequisite], $prerequisite === null ? 0 : 1);
}

if ($command === 'help' && $argc === 2) {
    echo "Commands: doctor [--declared], inspect:container, init DB, run RecordReading JSON DB. No HTTP routes.\n";
    exit;
}
if (in_array($command, ['inspect:router', 'openapi', 'contract:check', 'build', 'build:verify'], true)) {
    telemetryReply(['ok' => false, 'reason' => 'This example does not provide that capability.',
        'capability' => $command], 1);
}
if (!(in_array($command, ['doctor', 'inspect:container'], true) && $argc <= 2)
    && !($command === 'init' && $argc === 3)
    && !($command === 'run' && $argc === 5 && $argv[2] === 'RecordReading')) {
    telemetryReply(['ok' => false, 'reason' => 'Use composer kariri -- help.'], 1);
}
try {
    if ($command === 'init') {
        $path = $argv[2];
        if ($path === '' || str_contains($path, '://') || rtrim($path, '/\\') !== $path
            || ($handle = @fopen($path, 'xb')) === false) {
            telemetryReply(['ok' => false, 'reason' => 'Choose a new local SQLite file. Existing files are not replaced.'], 1);
        }
        fclose($handle);
        try {
            $local = realpath($path);
            if ($local === false) {
                throw new RuntimeException('Local SQLite path unavailable.');
            }
            $pdo = new PDO('sqlite:' . $local, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->beginTransaction();
            $schema = file_get_contents(__DIR__ . '/schema.sql');
            if ($schema === false) {
                throw new RuntimeException('Missing fixture schema.');
            }
            $pdo->exec($schema);
            $pdo->commit();
        } catch (Throwable) {
            unset($pdo);
            // Do not remove caller paths after initialization has started.
            telemetryReply(['ok' => false, 'reason' => 'Initialization failed. Choose a new path after checking the schema and permissions.'], 1);
        }
        telemetryReply(['ok' => true]);
    }
    require __DIR__ . '/bootstrap.php';
    require __DIR__ . '/../evidence/starter/runtime/BootInventory.php';

    $path = $command === 'run' ? realpath($argv[4]) : false;
    if ($command === 'run' && ($path === false || !is_file($path))) {
        telemetryReply(['ok' => false, 'reason' => 'Use an existing local SQLite file initialized by this example.'], 1);
    }
    $app = new Runtime(static function () use ($path): Database {
        if ($path === false) {
            throw new LogicException('Inspection must not resolve storage.');
        }
        return new Database(new PDO('sqlite:' . $path, options: [
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READWRITE,
        ]));
    });
    if ($command === 'doctor') {
        telemetryReply(['ok' => true, 'mode' => 'effective', 'boot' => [
            'environment' => $app->report->environment->value, 'providers' => $app->report->providers,
        ], 'channels' => ['console'], 'operations' => ['RecordReading'], 'storage' => 'not-checked']);
    }
    if ($command === 'inspect:container') {
        telemetryReply(['ok' => true, 'mode' => 'effective', 'bindings' => $app->inventory->bindings()]);
    }
    try {
        $input = json_decode($argv[3], associative: true, depth: 16, flags: JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        telemetryReply(['ok' => false, 'reason' => 'Pass one JSON reading.'], 1);
    }
    foreach ($app->ingest([$input]) as $decision) {
        if ($decision === null) {
            telemetryReply(['ok' => false, 'reason' => 'Invalid reading.'], 1);
        }
        telemetryReply(['ok' => true, 'status' => $decision->status, 'checkpoint' => $decision->value]);
    }
} catch (Throwable) {
    telemetryReply(['ok' => false, 'reason' => 'Telemetry operation unavailable. Check PHP dependencies and local SQLite state.'], 1);
}
