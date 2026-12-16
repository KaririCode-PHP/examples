<?php

declare(strict_types=1);

use FieldGuide\Telemetry\{Journal, Stream, TelemetryProvider};

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function invoke(array $args, int $expected = 0, array $environment = []): array
{
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__) . '/telemetry-cli.php', ...$args],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        sys_get_temp_dir(),
        $environment + ['APP_ENV' => 'local'] + getenv(),
    );
    check(is_resource($process), 'Could not start project CLI.');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    check(proc_close($process) === $expected && $stderr === '', 'Unexpected CLI exit/output: ' . $out . $stderr);
    return json_decode($out, associative: true, flags: JSON_THROW_ON_ERROR);
}

$dir = sys_get_temp_dir() . '/kariri-telemetry-' . bin2hex(random_bytes(8));
check(mkdir($dir, 0700), 'Could not create private test directory.');
$db = $dir . '/samples.sqlite';
try {
    $declared = invoke(['doctor', '--declared']);
    check($declared['ok'] && $declared['boot'] === 'not-run', 'Declared mode booted the app.');
    check(!invoke(['doctor', '--declared'], 1, ['APP_ENV' => 'production'])['ok'], 'Non-local mode was accepted.');
    $doctor = invoke(['doctor']);
    check($doctor['boot']['providers'] === [TelemetryProvider::class] && $doctor['channels'] === ['console']
        && $doctor['storage'] === 'not-checked', 'Effective doctor must report the real provider and capability.');
    $bindings = invoke(['inspect:container'])['bindings'];
    check($bindings === [Journal::class => ['factory', true], Stream::class => ['factory', true]],
        'Inspection drifted from registered bindings or resolved storage.');
    foreach (['inspect:router', 'contract:check', 'build:verify'] as $command) {
        check(invoke([$command], 1)['capability'] === $command, 'Unsupported capability was not identified.');
    }

    $dispatch = static fn(string $json, int $exit = 0): array => invoke(['run', 'RecordReading', $json, $db], $exit);
    check(!$dispatch('{"sequence":1,"tenthsC":795}', 1)['ok'] && !file_exists($db), 'Run created missing storage.');
    check(invoke(['init', $db])['ok'], 'Could not initialize the local fixture.');
    check(!$dispatch('{"sequence":1,"tenthsC":"795"}', 1)['ok'], 'Invalid reading was accepted.');
    check(!$dispatch('{', 1)['ok'], 'Invalid JSON was accepted.');
    foreach ([
        [1, 795, 'recorded', 1],
        [2, 801, 'alert', 2],
        [2, 801, 'duplicate', 2],
        [2, 800, 'conflict', 2],
        [4, 812, 'gap', 2],
        [1, 795, 'stale', 2],
        [3, 790, 'recorded', 3],
    ] as [$sequence, $tenthsC, $status, $checkpoint]) {
        $response = $dispatch(json_encode(compact('sequence', 'tenthsC'), JSON_THROW_ON_ERROR));
        check($response === ['ok' => true, 'status' => $status, 'checkpoint' => $checkpoint],
            'Separate PHP processes disagreed on the stored checkpoint.');
    }
    check(!invoke(['init', $db], 1)['ok'], 'Initialization replaced an existing database.');
    $pdo = new PDO('sqlite:' . $db);
    check($pdo->query('SELECT sequence FROM checkpoints')->fetchColumn() === 3, 'Checkpoint was not persisted.');
    check($pdo->query('SELECT sequence FROM alerts')->fetchAll(PDO::FETCH_COLUMN) === [2], 'Replay duplicated an alert.');
    // Storage fault, not a business refusal: rollback and never expose details in a CLI diagnostic.
    $pdo->exec("CREATE TRIGGER fault BEFORE INSERT ON alerts BEGIN SELECT RAISE(ABORT, 'fixture-only-error'); END");
    $failure = $dispatch('{"sequence":4,"tenthsC":801}', 1);
    check(!str_contains(json_encode($failure, JSON_THROW_ON_ERROR), 'fixture-only-error'), 'Storage error leaked.');
    check($pdo->query('SELECT sequence FROM checkpoints')->fetchColumn() === 3, 'Failed write changed the checkpoint.');
    $pdo->exec('DROP TRIGGER fault');
    check($dispatch('{"sequence":4,"tenthsC":801}')['status'] === 'alert', 'A failed transaction blocked a valid retry.');
    check($pdo->query('SELECT sequence FROM alerts ORDER BY sequence')->fetchAll(PDO::FETCH_COLUMN) === [2, 4],
        'Alerts were not persisted exactly once per transition.');
    unset($pdo);
} finally {
    if (file_exists($db)) {
        unlink($db);
    }
    rmdir($dir);
}
echo "Telemetry CLI: two boot modes, capability checks and durable replay passed\n";
