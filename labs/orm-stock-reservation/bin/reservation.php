<?php

declare(strict_types=1);

use ReservationLab\LabDatabase;

require dirname(__DIR__) . '/vendor/autoload.php';

$command = $argv[1] ?? '';
$quantity = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);

if (!(in_array($command, ['init', 'status'], true) && $argc === 2)
    && !($command === 'reserve' && $argc === 4 && $quantity !== false
        && preg_match('/\A(?:0|-?[1-9][0-9]*)\z/', $argv[3]) === 1
        && preg_match('/\A[a-z0-9][a-z0-9_-]{0,79}\z/', $argv[2]) === 1)
) {
    fwrite(STDERR, "Usage: php bin/reservation.php init | status | reserve <request-id> <quantity>\n");
    exit(2);
}

try {
    $db = LabDatabase::connect();
    LabDatabase::useSchema($db, LabDatabase::MANUAL_SCHEMA);

    if ($command === 'init') {
        $db->beginTransaction();
        try {
            // Concurrent init calls must not race on PostgreSQL's schema catalog.
            $db->query('SELECT pg_advisory_xact_lock(73112, 1)');
            $db->exec('CREATE SCHEMA IF NOT EXISTS ' . LabDatabase::MANUAL_SCHEMA);
            LabDatabase::provision($db);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        $result = ['outcome' => 'ready'];
    } elseif ($command === 'status') {
        [$stock, $reservations, $outbox] = LabDatabase::snapshot($db);
        $result = compact('stock', 'reservations', 'outbox');
    } else {
        $result = ['outcome' => LabDatabase::service($db)->reserve($argv[2], $quantity)];
    }

    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR) . "\n");
} catch (PDOException $e) {
    fwrite(STDERR, match ($e->getCode()) {
        '42P01' => "Initialize the lab first: php bin/reservation.php init\n",
        default => "PostgreSQL failed. Check the disposable lab database and port.\n",
    });
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
