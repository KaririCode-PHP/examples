<?php

declare(strict_types=1);

use KaririCode\Database\Contract\Connection;
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\Core\Connection\ReadWriteConnection;
use KaririCode\Database\ValueObject\ConnectionParams;

require __DIR__ . '/vendor/autoload.php';

const BEFORE = '10 Grove Street';
const AFTER = '28 Lake Street';

/** @return array{source:string,address:string} */
function address(Connection $connection): array
{
    $query = $connection->executeQuery('SELECT source, address FROM delivery WHERE id = 1');
    try {
        $row = $query->fetchAssociative();
        if (!is_array($row) || !is_string($row['source'] ?? null) || !is_string($row['address'] ?? null)) {
            throw new RuntimeException('Missing the seeded address.');
        }

        return ['source' => $row['source'], 'address' => $row['address']];
    } finally {
        $query->free();
    }
}

function same(mixed $expected, mixed $observed, string $stage): void
{
    if ($expected !== $observed) {
        throw new RuntimeException('Unexpected result at ' . $stage . ': ' . json_encode($observed, JSON_THROW_ON_ERROR));
    }
}

function fixture(string $source): Connection
{
    $connection = new ConnectionFactory()->createConnection(new ConnectionParams(driver: 'pdo_sqlite', database: ':memory:'));
    $connection->executeStatement('CREATE TABLE delivery (id INTEGER PRIMARY KEY, source TEXT NOT NULL, address TEXT NOT NULL)');
    $connection->insert('delivery', ['id' => 1, 'source' => $source, 'address' => BEFORE]);

    return $connection;
}

function writeAddress(Connection $connection, string $address): void
{
    same(1, $connection->update('delivery', ['address' => $address], ['id' => 1]), 'one row updated');
}

/** @return array{source:string,address:string} */
function expected(string $source, string $address): array
{
    return ['source' => $source, 'address' => $address];
}

foreach (['primary_only', 'unscoped_replica', 'sticky_request', 'explicit_confirmation'] as $policy) {
    $primary = fixture('primary');
    $replica = fixture('replica');
    $request = new ReadWriteConnection(
        $primary,
        $policy === 'primary_only' ? [] : [$replica],
        sticky: $policy !== 'unscoped_replica',
    );

    $before = address($request);
    same(expected($policy === 'primary_only' ? 'primary' : 'replica', BEFORE), $before, 'before write');
    writeAddress($request, AFTER);
    same(expected('primary', AFTER), address($primary), 'authoritative write');
    same(expected('replica', BEFORE), address($replica), 'replica deliberately still lagging');

    $next = new ReadWriteConnection($primary, $policy === 'primary_only' ? [] : [$replica]);
    if ($policy === 'explicit_confirmation') {
        $next->ensureConnectedToPrimary();
    }
    try {
        $confirmation = address($policy === 'explicit_confirmation' ? $next : $request);
    } finally {
        if ($policy === 'explicit_confirmation') {
            $next->ensureConnectedToReplica();
        }
    }
    same(
        $policy === 'unscoped_replica' ? expected('replica', BEFORE) : expected('primary', AFTER),
        $confirmation,
        'confirmation',
    );
    $later = address($next);
    same($policy === 'primary_only' ? expected('primary', AFTER) : expected('replica', BEFORE), $later, 'ordinary read in next request');

    // The fixture moves the replica forward explicitly; it is not a replication engine.
    writeAddress($replica, AFTER);
    $caughtUp = address($next);
    same(expected($policy === 'primary_only' ? 'primary' : 'replica', AFTER), $caughtUp, 'after catch-up');
    $reads = [$before, $confirmation, $later, $caughtUp];
    echo json_encode([
        'policy' => $policy,
        'before' => $before,
        'confirmation' => $confirmation,
        'ordinary_next_request' => $later,
        'after_catch_up' => $caughtUp,
        'primary_routed_reads' => count(array_filter($reads, static fn (array $row): bool => $row['source'] === 'primary')),
    ], JSON_THROW_ON_ERROR) . PHP_EOL;
}

$primary = fixture('primary');
$replica = fixture('replica');
$transaction = new ReadWriteConnection($primary, [$replica], sticky: false);
$transaction->beginTransaction();
try {
    writeAddress($transaction, AFTER);
    $transaction->ensureConnectedToReplica();
    $inTransaction = address($transaction);
    same(expected('primary', AFTER), $inTransaction, 'primary inside transaction even when asked to use replica');
} finally {
    $transaction->rollBack();
}
same(expected('primary', BEFORE), address($primary), 'rollback keeps the old durable address');
$outside = address($transaction);
same(expected('replica', BEFORE), $outside, 'routing after rollback with sticky disabled');
echo json_encode(['policy' => 'rolled_back_transaction', 'inside' => $inTransaction, 'after_rollback' => $outside], JSON_THROW_ON_ERROR) . PHP_EOL;
