<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\ORM\Core\Migration\Migration;

/** The fixture of the database checks, applied and reverted by the migrator of the ORM. */
final readonly class ReservationMigration implements Migration
{
    public function __construct(private string $table) {}

    #[\Override]
    public function version(): string
    {
        // One history table serves every check, so each table is a version of its own.
        return '2026' . sprintf('%010d', crc32($this->table));
    }

    #[\Override]
    public function description(): string
    {
        return 'Create ' . $this->table;
    }

    #[\Override]
    public function up(DatabaseConnection $connection): void
    {
        $connection->execute("CREATE TABLE {$this->table} (sku VARCHAR(32) NOT NULL PRIMARY KEY, tenant_id VARCHAR(36) NOT NULL, stock INTEGER NOT NULL)");
    }

    #[\Override]
    public function down(DatabaseConnection $connection): void
    {
        $connection->execute("DROP TABLE {$this->table}");
    }
}
