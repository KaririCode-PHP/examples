<?php

declare(strict_types=1);

use ReservationLab\LabDatabase;

require dirname(__DIR__) . '/vendor/autoload.php';

final class PlannedRollback extends RuntimeException {}

function expect(bool $condition, string $description): void
{
    if (!$condition) {
        throw new RuntimeException($description);
    }
}

$db = LabDatabase::connect();
$observer = LabDatabase::connect();

$schema = 'reservation_lab_' . bin2hex(random_bytes(8));
$db->exec("CREATE SCHEMA {$schema}");
try {
    foreach ([$db, $observer] as $connection) {
        LabDatabase::useSchema($connection, $schema);
    }
    LabDatabase::provision($db);
    expect(LabDatabase::snapshot($observer) === [5, 0, 0], 'Initial state: five units.');

    expect(LabDatabase::service($db)->reserve('order-101', 2) === 'reserved', 'First reservation failed.');
    expect(LabDatabase::snapshot($observer) === [3, 1, 1], 'First reservation must commit stock, reservation and outbox together.');
    expect(LabDatabase::service($db)->reserve('order-101', 2) === 'replayed', 'Same key and quantity must replay.');
    expect(LabDatabase::snapshot($observer) === [3, 1, 1], 'Replay must leave the durable state unchanged.');
    expect(LabDatabase::service($db)->reserve('order-101', 1) === 'conflict', 'Same key with a different quantity must conflict.');
    expect(LabDatabase::snapshot($observer) === [3, 1, 1], 'Conflict must leave the durable state unchanged.');
    expect(LabDatabase::service($db)->reserve('invalid', 3) === 'invalid_quantity', 'Business rule must reject a request above the configured limit.');
    expect(LabDatabase::snapshot($observer) === [3, 1, 1], 'Rejected quantity must leave the durable state unchanged.');

    try {
        LabDatabase::service($db)->reserve('order-102', 2, static function () use ($db, $observer): void {
            expect(LabDatabase::snapshot($db) === [1, 2, 2], 'The failure must occur after all writes, including the outbox.');
            expect(LabDatabase::snapshot($observer) === [3, 1, 1], 'Uncommitted rows must not be visible to the observer.');
            throw new PlannedRollback('Intentional failure after flush and before outer commit.');
        });
        throw new RuntimeException('Expected the controlled rollback to fire.');
    } catch (PlannedRollback) {
        expect(LabDatabase::snapshot($observer) === [3, 1, 1], 'Rollback left residual stock, reservation or outbox changes.');
    }

    expect(LabDatabase::service($db)->reserve('order-102', 2) === 'reserved', 'Retry of the rolled-back request must succeed.');
    expect(LabDatabase::snapshot($observer) === [1, 2, 2], 'Unexpected final inventory, reservation or outbox count.');
    expect(LabDatabase::service($db)->reserve('order-103', 2) === 'out_of_stock', 'A valid quantity above the remaining stock must be refused.');
    expect(LabDatabase::snapshot($observer) === [1, 2, 2], 'Insufficient stock must leave the durable state unchanged.');
    $rows = $observer->query('SELECT event_id, event_type, payload FROM orm_outbox ORDER BY event_id')->fetchAll(PDO::FETCH_ASSOC);
    expect(array_column($rows, 'event_id') === ['reservation:order-101', 'reservation:order-102'], 'Unexpected event identities.');
    foreach ($rows as $event) {
        expect($event['event_type'] === 'stock.reserved', 'Unexpected event type.');
        expect(json_decode($event['payload'], true, flags: JSON_THROW_ON_ERROR)['quantity'] === 2, 'Unexpected event quantity.');
    }
} finally {
    $db->exec("DROP SCHEMA {$schema} CASCADE");
}

fwrite(STDOUT, "PASS stock=1 reservations=2 outbox=2\n");
