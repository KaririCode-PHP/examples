<?php

declare(strict_types=1);

use KaririCode\Http\Core\Message\Response;

require ($argv[1] ?? dirname(__DIR__, 2) . '/framework-orders/vendor/autoload.php');
require __DIR__ . '/../runtime/Access.php';
require __DIR__ . '/TenantTransaction.php';
require __DIR__ . '/TenantOrders.php';

function verify(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

$dsn = getenv('ORDERS_TEST_DSN');
verify(is_string($dsn) && str_starts_with($dsn, 'pgsql:'), 'Set ORDERS_TEST_DSN for a disposable PostgreSQL cluster');
$db = new PDO($dsn, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$name = 'kc_' . bin2hex(random_bytes(8));
$ledger = tempnam(sys_get_temp_dir(), 'quota');
$db->beginTransaction();
try {
    $db->exec("CREATE ROLE $name NOLOGIN NOSUPERUSER NOBYPASSRLS");
    $db->exec("CREATE SCHEMA $name");
    $db->exec("SET search_path TO $name");
    $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
    $db->exec("INSERT INTO orders(tenant,id,total) VALUES ('a',1,100),('b',1,200)");
    $db->exec("GRANT USAGE ON SCHEMA $name TO $name");
    $db->exec("GRANT SELECT, UPDATE(total,version) ON orders TO $name");
    $db->exec("GRANT USAGE ON SEQUENCE order_ids TO $name");
    $db->exec("GRANT SELECT, INSERT ON orders, receipts, outbox, fulfillment TO $name");
    $db->exec("GRANT UPDATE(delivered_at) ON outbox TO $name");
    $db->exec("GRANT SELECT, INSERT, UPDATE ON dispatch TO $name");
    $db->commit();
    $db->exec("SET ROLE $name");
    $store = new TenantOrders($db);
    $other = new TenantOrders($db);
    $token = bin2hex(random_bytes(24));
    putenv("ORDERS_TOKEN=$token");
    $access = new OrderAccess(new \KaririCode\Http\Core\Factory\HttpFactory(), [hash('sha256', $token) => new OrderIdentity('operator', ['a'=>'manager','b'=>'manager'])], $ledger);
    $invoke = function (string $tenant, Closure $work) use ($access, $db) {
        putenv("ORDERS_TENANT=$tenant");
        try {
            return $access->console('postgres-orders', $work);
        } finally {
            verify(!$db->inTransaction(), 'pending transaction');
            verify($db->query('SELECT count(*) FROM orders')->fetchColumn() === 0, 'tenant leaked');
        }
    };
    $read = function ($tenant, $expected) use ($invoke, $store) {
        $result = $invoke($tenant, function ($scope) use ($store, $expected) {
            verify($store->read($scope, 1)['total'] === $expected, 'cross-tenant or stale result');
            return new Response(200);
        });
        verify($result->getStatusCode() === 200, 'read denied');
    };
    $read('a', 100);
    $read('b', 200);
    verify($invoke('', fn() => throw new LogicException())->getStatusCode() === 403, 'missing tenant');
    try {
        $invoke('a', fn($scope) => $store->change($scope, 1, 1, 999, function () use ($db) {
            verify($db->query('SELECT total FROM orders')->fetchAll(PDO::FETCH_COLUMN) === [999], 'RLS');
            throw new DomainException('abort');
        }));
        throw new RuntimeException('rollback not exercised');
    } catch (DomainException $e) {
        verify($e->getMessage() === 'abort', 'unexpected error');
    }
    $read('a', 100);
    verify($invoke('a', fn($scope) => $store->change($scope, 1, 1, 300))->getStatusCode() === 204, 'write');
    $cache = new ReflectionProperty(TenantOrders::class, 'cache');
    verify(!isset($cache->getValue($store)['a'][1]) && $cache->getValue($store)['b'][1]['total'] === 200, 'selective eviction');
    verify($invoke('a', fn($scope) => $store->change($scope, 1, 1, 400))->getStatusCode() === 409, 'conflict');
    $read('b', 200);
    $read('a', 300);
    $last = $invoke('a', function ($scope) use ($other, $store) {
        verify($other->change($scope, 1, 2, 500)->getStatusCode() === 204, 'second writer');
        verify($store->read($scope, 1)['total'] === 500, 'cache refresh');
        return new Response();
    });
    verify($last->getStatusCode() === 200, 'second writer denied');
    echo 'T-14 passed on PHP ', PHP_VERSION, ' PostgreSQL ', $db->getAttribute(PDO::ATTR_SERVER_VERSION), PHP_EOL;
    require __DIR__ . "/worker-test.php";
    require __DIR__ . "/delivery-test.php";
    require __DIR__ . "/remote-test.php";
} finally {
    unlink($ledger);
    if ($db->inTransaction()) {
        $db->rollBack();
    } else {
        $db->exec('RESET ROLE');
        $db->exec("DROP SCHEMA $name CASCADE");
        $db->exec("DROP ROLE $name");
    }
}
