<?php

declare(strict_types=1);

namespace ReservationLab;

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
use PDO;
use RuntimeException;

final class LabDatabase
{
    public const string MANUAL_SCHEMA = 'reservation_lab_manual';

    public static function connect(): PDO
    {
        $host = getenv('RESERVATION_LAB_HOST') ?: '127.0.0.1';
        $port = getenv('RESERVATION_LAB_PORT') ?: '5432';
        if (!in_array($host, ['127.0.0.1', 'db'], true)) {
            throw new RuntimeException('Only the isolated Compose or a local database is allowed.');
        }
        if (filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false) {
            throw new RuntimeException('Invalid local port.');
        }
        $dsn = "pgsql:host={$host};port={$port};dbname=orm_reservation_lab";

        return new PDO($dsn, 'postgres', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    public static function useSchema(PDO $db, string $schema): void
    {
        if ($schema !== self::MANUAL_SCHEMA && preg_match('/\Areservation_lab_[a-f0-9]{16}\z/', $schema) !== 1) {
            throw new RuntimeException('Invalid lab schema.');
        }
        $db->exec("SET search_path TO {$schema}, pg_catalog");
    }

    public static function provision(PDO $db): void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS stock (id integer PRIMARY KEY, available integer NOT NULL CHECK (available >= 0))');
        $db->exec('CREATE TABLE IF NOT EXISTS reservations (id text PRIMARY KEY, quantity integer NOT NULL CHECK (quantity > 0))');
        $db->exec('CREATE TABLE IF NOT EXISTS orm_outbox (event_id text PRIMARY KEY, event_type text NOT NULL, payload text NOT NULL, occurred_at text NOT NULL)');
        $db->exec('INSERT INTO stock VALUES (1, 5) ON CONFLICT (id) DO NOTHING');
    }

    /** @return array{int,int,int} */
    public static function snapshot(PDO $db): array
    {
        $row = $db->query(
            'SELECT (SELECT available FROM stock WHERE id = 1),
                    (SELECT COUNT(*) FROM reservations),
                    (SELECT COUNT(*) FROM orm_outbox)',
        )->fetch(PDO::FETCH_NUM);
        if ($row === false || $row[0] === null) {
            throw new RuntimeException('The lab stock row is missing.');
        }

        return [(int) $row[0], (int) $row[1], (int) $row[2]];
    }

    public static function service(PDO $db): ReserveStock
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
}
