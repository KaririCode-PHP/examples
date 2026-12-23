<?php

declare(strict_types=1);

namespace App\Migration;

use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\ORM\Core\Migration\Migration;

/**
 * The stock, its reservations, and what makes them safe to repeat: the keys, the
 * outbox and the inbox. On PostgreSQL the database itself keeps the tenants apart,
 * for a role that does not own the tables.
 */
final class Migration_20261222_000000_000001 implements Migration
{
    private const array OF_A_TENANT = ['stock_items', 'reservations', 'inbox', 'pick_list'];

    public function version(): string
    {
        return '20261222_000000_000001';
    }

    public function description(): string
    {
        return 'Create the tables of the stock';
    }

    public function up(DatabaseConnection $connection): void
    {
        $driver = $connection->driverName();

        foreach ([
            'CREATE TABLE stock_items (tenant_id VARCHAR(36) NOT NULL, sku VARCHAR(64) NOT NULL, available INTEGER NOT NULL CHECK (available >= 0), PRIMARY KEY (tenant_id, sku))',
            'CREATE TABLE reservations (id VARCHAR(32) NOT NULL PRIMARY KEY, tenant_id VARCHAR(36) NOT NULL, sku VARCHAR(64) NOT NULL, quantity INTEGER NOT NULL CHECK (quantity > 0))',
            'CREATE TABLE inbox (tenant_id VARCHAR(36) NOT NULL, consumer VARCHAR(64) NOT NULL, operation VARCHAR(64) NOT NULL, business_id VARCHAR(128) NOT NULL, PRIMARY KEY (tenant_id, consumer, operation, business_id))',
            'CREATE TABLE pick_list (reservation_id VARCHAR(32) NOT NULL PRIMARY KEY, tenant_id VARCHAR(36) NOT NULL, sku VARCHAR(64) NOT NULL, quantity INTEGER NOT NULL)',
            "CREATE TABLE orm_outbox (event_id VARCHAR(128) NOT NULL PRIMARY KEY, event_type VARCHAR(64) NOT NULL, payload TEXT NOT NULL, occurred_at VARCHAR(32) NOT NULL, delivery_state VARCHAR(16) NOT NULL DEFAULT 'pending', attempts INTEGER NOT NULL DEFAULT 0, available_at BIGINT NOT NULL DEFAULT 0)",
            'CREATE INDEX orm_outbox_due ON orm_outbox (delivery_state, available_at, occurred_at, event_id)',
            PdoStore::createTable($driver),
        ] as $statement) {
            $connection->execute($statement);
        }

        foreach ($driver === 'pgsql' ? self::OF_A_TENANT : [] as $table) {
            $connection->execute("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            $connection->execute("CREATE POLICY tenant ON {$table} USING (tenant_id = current_setting('app.current_tenant', true))");
        }
    }

    public function down(DatabaseConnection $connection): void
    {
        foreach (['idempotency_keys', 'orm_outbox', ...array_reverse(self::OF_A_TENANT)] as $table) {
            $connection->execute("DROP TABLE {$table}");
        }
    }
}
