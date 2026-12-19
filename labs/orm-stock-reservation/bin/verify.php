<?php

declare(strict_types=1);

use KaririCode\ORM\Core\Behavior\BehaviorRegistry;
use KaririCode\ORM\Core\Connection\Connection;
use KaririCode\ORM\Core\Connection\TenantConnectionFactory;
use KaririCode\ORM\Core\Hydration\ReadonlyHydrator;
use KaririCode\ORM\Core\Hydration\TypeRegistry;
use KaririCode\ORM\Core\Identity\IdentityMap;
use KaririCode\ORM\Core\Mapping\AttributeReader;
use KaririCode\ORM\Core\Mapping\MetadataRegistry;
use KaririCode\ORM\Core\Outbox\OutboxWriter;
use KaririCode\ORM\Core\Relation\RelationLoader;
use KaririCode\ORM\Core\Repository\RepositoryFactory;
use KaririCode\ORM\Core\Tenancy\TenantContext;
use KaririCode\ORM\Core\UnitOfWork\SnapshotComparer;
use KaririCode\ORM\Core\UnitOfWork\UnitOfWork;
use KaririCode\ORM\Session;
use ReservationLab\ReserveStock;

require dirname(__DIR__) . '/vendor/autoload.php';

final class PlannedRollback extends RuntimeException {}

function expect(bool $condition, string $description): void
{
    if (!$condition) {
        throw new RuntimeException($description);
    }
}

/** @return array{int,int,int} */
function snapshot(PDO $db): array
{
    return [
        (int) $db->query('SELECT available FROM stock WHERE id = 1')->fetchColumn(),
        (int) $db->query('SELECT COUNT(*) FROM reservations')->fetchColumn(),
        (int) $db->query('SELECT COUNT(*) FROM orm_outbox')->fetchColumn(),
    ];
}

function service(PDO $db): ReserveStock
{
    $connection = new Connection(static fn (): PDO => $db);
    $metadata = new MetadataRegistry(new AttributeReader());
    $hydrator = new ReadonlyHydrator(new TypeRegistry());
    $identity = new IdentityMap();
    $context = new TenantContext();
    $unit = new UnitOfWork($connection, $metadata, $identity, $hydrator, new SnapshotComparer($hydrator), new OutboxWriter(), new BehaviorRegistry());
    $loader = (new RelationLoader($metadata, $hydrator, $identity, $connection))->withUnitOfWork($unit);
    $repositories = new RepositoryFactory(new TenantConnectionFactory($connection, $context), $metadata, $hydrator, $identity, $unit, $loader);

    return new ReserveStock($connection, new Session($connection, $unit, $identity, $repositories, $context, $loader));
}

$host = getenv('RESERVATION_LAB_HOST') ?: '127.0.0.1';
$port = getenv('RESERVATION_LAB_PORT') ?: '5432';
expect(in_array($host, ['127.0.0.1', 'db'], true), 'Only the isolated Compose or a local database is allowed.');
expect(filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) !== false, 'Invalid local port.');
$dsn = "pgsql:host={$host};port={$port};dbname=orm_reservation_lab";
$pdo = static fn (): PDO => new PDO($dsn, 'postgres', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db = $pdo();
$observer = $pdo();

$schema = 'reservation_lab_' . bin2hex(random_bytes(8));
$db->exec("CREATE SCHEMA {$schema}");
try {
    foreach ([$db, $observer] as $connection) {
        $connection->exec("SET search_path TO {$schema}, pg_catalog");
    }
    $db->exec('CREATE TABLE stock (id integer PRIMARY KEY, available integer NOT NULL CHECK (available >= 0))');
    $db->exec('CREATE TABLE reservations (id text PRIMARY KEY, quantity integer NOT NULL CHECK (quantity > 0))');
    $db->exec('CREATE TABLE orm_outbox (event_id text PRIMARY KEY, event_type text NOT NULL, payload text NOT NULL, occurred_at text NOT NULL)');
    $db->exec('INSERT INTO stock VALUES (1, 5)');
    expect(snapshot($observer) === [5, 0, 0], 'Initial state: five units.');

    expect(service($db)->reserve('order-101', 2) === 'reserved', 'First reservation failed.');
    expect(snapshot($observer) === [3, 1, 1], 'First reservation must commit stock, reservation and outbox together.');
    expect(service($db)->reserve('order-101', 2) === 'replayed', 'Same key and quantity must replay.');
    expect(snapshot($observer) === [3, 1, 1], 'Replay must leave the durable state unchanged.');
    expect(service($db)->reserve('order-101', 1) === 'conflict', 'Same key with a different quantity must conflict.');
    expect(snapshot($observer) === [3, 1, 1], 'Conflict must leave the durable state unchanged.');
    expect(service($db)->reserve('invalid', 3) === 'invalid_quantity', 'Business rule must reject a request above the configured limit.');
    expect(snapshot($observer) === [3, 1, 1], 'Rejected quantity must leave the durable state unchanged.');

    try {
        service($db)->reserve('order-102', 2, static function () use ($db, $observer): void {
            expect(snapshot($db) === [1, 2, 2], 'The failure must occur after all writes, including the outbox.');
            expect(snapshot($observer) === [3, 1, 1], 'Uncommitted rows must not be visible to the observer.');
            throw new PlannedRollback('Intentional failure after flush and before outer commit.');
        });
        throw new RuntimeException('Expected the controlled rollback to fire.');
    } catch (PlannedRollback) {
        expect(snapshot($observer) === [3, 1, 1], 'Rollback left residual stock, reservation or outbox changes.');
    }

    expect(service($db)->reserve('order-102', 2) === 'reserved', 'Retry of the rolled-back request must succeed.');
    expect(snapshot($observer) === [1, 2, 2], 'Unexpected final inventory, reservation or outbox count.');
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
