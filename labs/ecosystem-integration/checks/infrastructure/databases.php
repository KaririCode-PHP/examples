<?php

declare(strict_types=1);

// PostgreSQL, MySQL and MariaDB through kariricode/orm and kariricode/database.

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use EcosystemLab\Processes;
use EcosystemLab\ReservationMigration;
use KaririCode\Database\Core\Connection\ConnectionFactory;
use KaririCode\Database\ValueObject\ConnectionParams;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\ORM\Core\Connection\Connection;
use KaririCode\ORM\Core\Connection\ConnectionConfig;
use KaririCode\ORM\Core\Connection\Strategy\MySqlTenantStrategy;
use KaririCode\ORM\Core\Connection\Strategy\PostgreSqlTenantStrategy;
use KaririCode\ORM\Core\Connection\TenantConnectionFactory;
use KaririCode\ORM\Core\Migration\MigrationExecutor;
use KaririCode\ORM\Core\Migration\MigrationRepository;
use KaririCode\ORM\Core\Tenancy\TenantContext;
use KaririCode\ORM\Exception\ConnectionException;
use KaririCode\ORM\Exception\OrmException;
use KaririCode\ORM\Exception\QueryException;

$open = static fn(string $dsn): DatabaseConnection => LabApplication::boot(LabConfiguration::build(['database' => ['dsn' => $dsn, 'username' => 'lab', 'password' => 'lab']]))->get(DatabaseConnection::class);

/** @param Closure(DatabaseConnection, string): string $work given the connection and a migrated table */
$migrated = static function (string $dsn, Closure $work) use ($open): string {
    $connection = $open($dsn);
    $suffix = bin2hex(random_bytes(4));
    $migrations = [new ReservationMigration('reservation_' . $suffix)];
    $executor = new MigrationExecutor($connection, new MigrationRepository($connection));
    $executor->migrate($migrations);

    try {
        return $work($connection, 'reservation_' . $suffix);
    } finally {
        $executor->rollback($migrations);
    }
};

/** Ends the session of a connection from another one, as a restart of the server does. */
$end = static function (string $dsn, DatabaseConnection $victim) use ($open): void {
    $postgres = str_starts_with($dsn, 'pgsql');
    $session = (int) $victim->fetchAll($postgres ? 'SELECT pg_backend_pid() AS id' : 'SELECT CONNECTION_ID() AS id')[0]['id'];
    $postgres ? $open($dsn)->fetchAll("SELECT pg_terminate_backend({$session})") : $open($dsn)->execute("KILL {$session}");
    usleep(200_000);
};

$checks = [
    'commit, rollback and a second connection' => static fn(string $dsn): string => $migrated($dsn, static function (DatabaseConnection $connection, string $table) use ($open, $dsn): string {
        $connection->beginTransaction();
        $connection->execute("INSERT INTO {$table} VALUES (?, ?, ?)", ['rolled-back', 't1', 1]);
        $connection->rollBack();
        $connection->beginTransaction();
        $connection->execute("INSERT INTO {$table} VALUES (?, ?, ?)", ['kept', 't1', 1]);
        Check::same([], $open($dsn)->fetchAll("SELECT sku FROM {$table}"), 'What another connection reads before the commit');
        $connection->commit();
        Check::same([['sku' => 'kept']], $open($dsn)->fetchAll("SELECT sku FROM {$table}"), 'What another connection reads after it');

        return 'nothing uncommitted is seen';
    }),
    'a migration applies once, reverts and applies again' => static function (string $dsn) use ($open): string {
        $connection = $open($dsn);
        $suffix = bin2hex(random_bytes(4));
        $migrations = [new ReservationMigration('m_' . $suffix)];
        $executor = new MigrationExecutor($connection, new MigrationRepository($connection));
        Check::same(1, count($executor->pending($migrations)), 'Pending before');
        Check::same(1, count($executor->migrate($migrations)), 'Applied');
        Check::same(0, count($executor->migrate($migrations)), 'Applied by a second run');
        Check::same($migrations[0]->version(), $executor->rollback($migrations), 'Reverted');
        $executor->migrate($migrations);
        $connection->execute("INSERT INTO m_{$suffix} VALUES ('a', 't', 1)");
        $executor->rollback($migrations);

        return 'history kept in the database';
    },
    'a savepoint undoes its part of a transaction' => static fn(string $dsn): string => $migrated($dsn, static function (DatabaseConnection $orm, string $table) use ($dsn): string {
        preg_match('/^(\w+):host=(\w+)/', $dsn, $server) === 1 || throw new InvalidArgumentException('The DSN names no driver and host.');
        $connection = new ConnectionFactory()->createConnection(new ConnectionParams(driver: 'pdo_' . $server[1], host: $server[2], port: $server[1] === 'pgsql' ? 5432 : 3306, database: 'lab', username: 'lab', password: 'lab', charset: $server[1] === 'pgsql' ? 'utf8' : 'utf8mb4'));
        $connection->beginTransaction();
        $connection->insert($table, ['sku' => 'outer', 'tenant_id' => 't1', 'stock' => 1]);
        $connection->createSavepoint('inner_work');
        $connection->insert($table, ['sku' => 'inner', 'tenant_id' => 't1', 'stock' => 1]);
        $connection->rollBackSavepoint('inner_work');
        $connection->commit();
        Check::same([['sku' => 'outer']], $orm->fetchAll("SELECT sku FROM {$table}"), 'What kariricode/orm reads of what kariricode/database wrote');

        return 'written by database, read by orm';
    }),
    'concurrent workers lose no update' => static fn(string $dsn): string => $migrated($dsn, static function (DatabaseConnection $connection, string $table) use ($dsn): string {
        $connection->execute("INSERT INTO {$table} VALUES ('item', 't1', 100)");
        Processes::run(4, static function () use ($dsn, $table): int {
            $worker = new Connection(new ConnectionConfig($dsn, 'lab', 'lab'));

            for ($round = 0; $round < 25; ++$round) {
                $worker->beginTransaction();
                $stock = (int) $worker->fetchAll("SELECT stock FROM {$table} WHERE sku = 'item' FOR UPDATE")[0]['stock'];
                $worker->execute("UPDATE {$table} SET stock = ? WHERE sku = 'item'", [$stock - 1]);
                $worker->commit();
            }

            return $round;
        });
        Check::same(0, (int) $connection->fetchAll("SELECT stock FROM {$table}")[0]['stock'], 'The stock after 4 workers took 25 each');

        return '4 processes, 100 updates';
    }),
    'an idle session the server closed is replaced' => static function (string $dsn) use ($open, $end): string {
        $connection = $open($dsn);
        $end($dsn, $connection);
        $connection->ensureConnected();
        Check::same(1, (int) $connection->fetchAll('SELECT 1 AS n')[0]['n'], 'A statement after ensureConnected()');

        return 'the same object, before a request starts';
    },
    'a session closed inside a transaction is discarded, never retried' => static fn(string $dsn): string => $migrated($dsn, static function (DatabaseConnection $connection, string $table) use ($open, $end, $dsn): string {
        $victim = $open($dsn);
        $victim->beginTransaction();
        $victim->execute("INSERT INTO {$table} VALUES ('lost', 't1', 1)");
        $end($dsn, $victim);
        Check::refused(QueryException::class, static fn() => $victim->execute("INSERT INTO {$table} VALUES ('second', 't1', 1)"), 'A statement in the broken transaction');
        // orm ADR-025: never a silent reconnection. PostgreSQL loses the statement after it was sent, which
        // quarantines the connection; MySQL refuses it at the preparation, and the transaction stays broken.
        $refusal = Check::refused(OrmException::class, static fn() => $victim->fetchAll('SELECT 1'), 'The same connection afterwards');
        $open($dsn)->execute("INSERT INTO {$table} VALUES ('after', 't1', 1)");
        Check::same([['sku' => 'after']], $connection->fetchAll("SELECT sku FROM {$table}"), 'Only what the new application wrote');

        return substr($refusal->getMessage(), 0, 10) . ', and a new application writes';
    }),
    'an unreachable server fails with a typed exception and no password' => static function (string $dsn): string {
        $secret = bin2hex(random_bytes(12));
        $failure = Check::refused(ConnectionException::class, static fn() => new Connection(new ConnectionConfig((string) preg_replace('/host=\w+/', 'host=127.0.0.1;port=1', $dsn), 'lab', $secret, 1)), 'A closed port');
        Check::that(!str_contains((string) $failure, $secret), 'The password stays out of the failure and its trace');

        return $failure::class;
    },
];

$tenants = [
    'LAB_POSTGRES_DSN' => static fn(string $dsn): string => $migrated($dsn, static function (DatabaseConnection $owner, string $table) use ($dsn): string {
        $role = 'app_' . substr($table, -8);
        $password = bin2hex(random_bytes(8));
        $owner->execute("CREATE ROLE {$role} LOGIN PASSWORD '{$password}' NOBYPASSRLS");

        try {
            $owner->execute("GRANT SELECT, INSERT ON {$table} TO {$role}");
            $owner->execute("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            $owner->execute("CREATE POLICY own ON {$table} USING (tenant_id = current_setting('app.current_tenant', true)) WITH CHECK (tenant_id = current_setting('app.current_tenant', true))");
            $context = new TenantContext();
            $connection = new Connection(new ConnectionConfig($dsn, $role, $password), new PostgreSqlTenantStrategy());
            $factory = new TenantConnectionFactory($connection, $context);

            foreach (['t1', 't2'] as $tenant) {
                $context->clear();
                $context->set($tenant);
                $factory->withTenantTransaction(true, static fn(DatabaseConnection $c): int => $c->execute("INSERT INTO {$table} VALUES (?, ?, 1)", ['sku-' . $tenant, $tenant]));
            }
            Check::same([['sku' => 'sku-t2']], $factory->withTenantTransaction(true, static fn(DatabaseConnection $c): array => $c->fetchAll("SELECT sku FROM {$table}")), 'What the second tenant reads');
            Check::refused(Throwable::class, static fn() => $factory->withTenantTransaction(true, static fn(DatabaseConnection $c): int => $c->execute("INSERT INTO {$table} VALUES ('forged', 't1', 1)")), 'A row written for another tenant');
            Check::same([], $connection->fetchAll("SELECT sku FROM {$table}"), 'What the same connection reads after the transaction of the tenant');
        } finally {
            $owner->execute("DROP POLICY IF EXISTS own ON {$table}");
            $owner->execute("REVOKE ALL ON {$table} FROM {$role}");
            $owner->execute("DROP ROLE {$role}");
        }

        return 'row-level security, one connection';
    }),
    'LAB_MYSQL_DSN' => static fn(string $dsn): string => $migrated($dsn, static function (DatabaseConnection $owner, string $table) use ($dsn): string {
        $connection = new Connection(new ConnectionConfig($dsn, 'lab', 'lab'), new MySqlTenantStrategy());
        $connection->execute("INSERT INTO {$table} VALUES ('sku-t1', 't1', 1), ('sku-t2', 't2', 1)");
        $condition = $connection->tenantWhereFragment('t2') ?? throw new RuntimeException('No condition for the tenant.');
        Check::same([['sku' => 'sku-t2']], $connection->fetchAll("SELECT sku FROM {$table} WHERE {$condition->sql}", $condition->bindings), 'What the second tenant reads');

        return 'by condition: MySQL has no row-level security';
    }),
];
$tenants['LAB_MARIADB_DSN'] = $tenants['LAB_MYSQL_DSN'];
$all = [];

foreach (['PostgreSQL' => 'LAB_POSTGRES_DSN', 'MySQL' => 'LAB_MYSQL_DSN', 'MariaDB' => 'LAB_MARIADB_DSN'] as $server => $variable) {
    foreach ([...$checks, 'one tenant never reads another' => $tenants[$variable]] as $name => $check) {
        $all["{$server}: {$name}"] = [$variable, $check];
    }
}

return $all;
