<?php

declare(strict_types=1);

use ReservationLab\LabDatabase;

require dirname(__DIR__) . '/vendor/autoload.php';

function requireResult(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

/** @param Closure(): bool $ready */
function waitFor(Closure $ready, string $message): void
{
    $deadline = hrtime(true) + 8_000_000_000;
    do {
        if ($ready()) {
            return;
        }
        usleep(20_000);
    } while (hrtime(true) < $deadline);

    throw new RuntimeException($message);
}

if (($argv[1] ?? null) === '--contender') {
    $schema = $argv[2] ?? '';
    $requestId = $argv[3] ?? '';
    requireResult($argc === 4 && preg_match('/\Areservation_lab_[a-f0-9]{16}\z/', $schema) === 1, 'Invalid isolated contender schema.');
    requireResult(in_array($requestId, ['race-a', 'race-b'], true), 'Invalid isolated contender intent.');
    $db = LabDatabase::connect();
    LabDatabase::useSchema($db, $schema);
    $db->exec("SET lock_timeout = '12s'");
    $db->exec("SET statement_timeout = '15s'");
    $label = $db->prepare("SELECT set_config('application_name', :label, false)");
    $label->execute(['label' => $schema . '_contender']);
    $label->closeCursor();

    fwrite(STDOUT, LabDatabase::service($db)->reserve($requestId, 1) . "\n");
    exit(0);
}

$sameKey = $argc === 2 && $argv[1] === '--same-key';
requireResult($argc === 1 || $sameKey, 'Run verify-concurrency.php with no arguments or --same-key.');
$contenderId = $sameKey ? 'race-a' : 'race-b';
$expectedOutcome = $sameKey ? 'replayed' : 'out_of_stock';
$db = LabDatabase::connect();
$observer = LabDatabase::connect();
$observer->exec("SET statement_timeout = '2s'");
$schema = 'reservation_lab_' . bin2hex(random_bytes(8));
$db->exec("CREATE SCHEMA {$schema}");
$process = null;
$pipes = [];

try {
    LabDatabase::useSchema($db, $schema);
    LabDatabase::useSchema($observer, $schema);
    LabDatabase::provision($db);
    $db->exec('UPDATE stock SET available = 1 WHERE id = 1');
    requireResult(LabDatabase::snapshot($observer) === [1, 0, 0], 'Race must begin with exactly one committed unit.');

    $parentPid = (int) $db->query('SELECT pg_backend_pid()')->fetchColumn();
    $blocked = $observer->prepare(
        'SELECT COUNT(*) FROM pg_stat_activity
         WHERE application_name = :label AND CAST(:parent AS integer) = ANY(pg_blocking_pids(pid))',
    );

    // The first request takes the row lock through the same production-shaped path
    // as the second. Start the second worker after flush, but before the outer commit.
    $winner = LabDatabase::service($db)->reserve('race-a', 1, static function () use (
        &$process,
        &$pipes,
        $schema,
        $observer,
        $blocked,
        $parentPid,
        $contenderId,
    ): void {
        requireResult(LabDatabase::snapshot($observer) === [1, 0, 0], 'Flush must remain invisible to another connection.');
        $process = proc_open(
            [PHP_BINARY, __FILE__, '--contender', $schema, $contenderId],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        requireResult(is_resource($process), 'Could not start the second reservation process.');

        waitFor(static function () use ($process, $blocked, $parentPid, $schema): bool {
            requireResult(proc_get_status($process)['running'], 'The contender exited before PostgreSQL observed overlap.');
            $blocked->execute(['parent' => $parentPid, 'label' => $schema . '_contender']);
            $waiting = (int) $blocked->fetchColumn() === 1;
            $blocked->closeCursor();

            return $waiting;
        }, 'PostgreSQL did not report the contender blocked by the first reservation.');
    });

    requireResult($winner === 'reserved', 'The first reservation must commit.');
    requireResult(is_resource($process), 'The contender was not started.');
    waitFor(static fn (): bool => !proc_get_status($process)['running'], 'The contender did not finish after commit.');
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    $pipes = [];
    $exitCode = proc_close($process);
    $process = null;

    requireResult($exitCode === 0 && $out === $expectedOutcome . "\n" && $err === '', 'The contender must report the expected outcome after the first commits.');
    requireResult(LabDatabase::snapshot($observer) === [0, 1, 1], 'Durable state must be one reservation, one outbox row and zero remaining stock.');
    $reservation = $observer->query('SELECT id, quantity FROM reservations')->fetch(PDO::FETCH_ASSOC);
    $event = $observer->query('SELECT event_id, event_type, payload FROM orm_outbox')->fetch(PDO::FETCH_ASSOC);
    requireResult(is_array($reservation) && $reservation['id'] === 'race-a' && (int) $reservation['quantity'] === 1, 'Only the first intent may be stored.');
    requireResult(is_array($event) && $event['event_id'] === 'reservation:race-a' && $event['event_type'] === 'stock.reserved', 'Only the first intent may emit an outbox record.');
    $payload = json_decode((string) $event['payload'], true, flags: JSON_THROW_ON_ERROR);
    requireResult(is_array($payload) && ($payload['quantity'] ?? null) === 1, 'The outbox payload must record the reserved quantity.');
} finally {
    if (is_resource($process)) {
        if (proc_get_status($process)['running']) {
            proc_terminate($process);
        }
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($process);
    }
    $db->exec("DROP SCHEMA {$schema} CASCADE");
}

fwrite(STDOUT, "PASS wait_observed=1 first=reserved second={$expectedOutcome} stock=0 reservations=1 outbox=1\n");
