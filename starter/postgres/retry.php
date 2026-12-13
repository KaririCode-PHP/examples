<?php

declare(strict_types=1);

require $argv[1];
require __DIR__ . '/../runtime/Access.php';
require __DIR__ . '/TenantTransaction.php';
require __DIR__ . '/OrderDelivery.php';

$db = new PDO(getenv('ORDERS_TEST_DSN'));
$name = $db->quote($argv[2]);
$db->exec("SET search_path TO $name");
$db->exec("SET ROLE $name");
echo $db->query('SELECT pg_backend_pid()')->fetchColumn(), PHP_EOL;
$scope = new AuthorizedOrders('a', new OrderIdentity('operator', ['a'=>'manager']));
echo (new OrderDelivery($db))->create($scope, 'race', ['quantidade'=>2, 'sku'=>'LIVRO-1'])->getBody();
