<?php

declare(strict_types=1);

require __DIR__ . '/OrderDelivery.php';

$service = new OrderDelivery($db);
$scope = new AuthorizedOrders('a', new OrderIdentity('operator', ['a'=>'manager']));
$body = ['sku'=>'LIVRO-1','quantidade'=>2];
$counts = function (string $tenant) use ($db) {
    $db->beginTransaction();
    $db->prepare("SELECT set_config('orders.tenant', ?, true)")->execute([$tenant]);
    $result = $db->query('SELECT (SELECT count(*) FROM orders WHERE id >= 1000),
        (SELECT count(*) FROM outbox), (SELECT count(*) FROM fulfillment),
        (SELECT count(*) FROM outbox WHERE delivered_at IS NULL),
        (SELECT count(*) FROM receipts)')->fetch(PDO::FETCH_NUM);
    $db->commit();
    return $result;
};
$quota = tempnam(sys_get_temp_dir(), 'delivery');
try {
    $first = null;
    foreach (json_decode(file_get_contents(__DIR__ . '/vectors.json'), true, flags: JSON_THROW_ON_ERROR) as $i => $v) {
        $tenant = $v['contexto'] === 'B' ? 'b' : 'a';
        $before = $counts($tenant);
        $identity = new OrderIdentity('operator', [$tenant => $v['contexto'] === 'negado' ? 'viewer' : 'manager']);
        $gate = new OrderAccess(new \KaririCode\Http\Core\Factory\HttpFactory(), [hash('sha256', $token) => $identity], $quota);
        putenv("ORDERS_TENANT=$tenant");
        putenv($v['contexto'] === 'sem_identidade' ? 'ORDERS_TOKEN' : "ORDERS_TOKEN=$token");
        $response = $gate->console('postgres-orders', fn($context) => $service->create($context, $v['chave'], $v['entrada']));
        verify($response->getStatusCode() === $v['status'], "vector $i status");
        $after = $counts($tenant);
        verify($after[0]-$before[0] === $v['novosPedidos'] && $after[1]-$before[1] === $v['novosEventosLogicos'], "vector $i delta");
        if ($v['status'] === 201) {
            $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            verify($data['totalCentavos'] === $v['totalCentavos'] && $data['moeda'] === 'BRL', 'projection');
            $first ??= $data['id'];
            verify(($i < 2) === ($data['id'] === $first), 'replay identity');
        }
    }
} finally {
    unlink($quota);
}
$second = new AuthorizedOrders('a', new OrderIdentity('second', ['a'=>'manager']));
verify($service->create($second, 'k1', $body)->getStatusCode() === 201 && $counts('a')[0] === 3, 'actor isolation');
$before = $counts('a');
$abort = static fn() => throw new DomainException('simulated interruption');
foreach (['rollback','encode'] as $point) {
    try {
        $service->create($scope, 'recover', $body, $point === 'rollback' ? $abort : null, $point === 'encode' ? $abort : null);
        throw new RuntimeException('fault not reached');
    } catch (DomainException $e) {
        verify($e->getMessage() === 'simulated interruption', 'unexpected fault');
    }
    if ($point === 'rollback') {
        verify($counts('a') === $before, 'partial commit');
    }
}
$service = new OrderDelivery($db);
verify($service->create($scope, 'recover', $body)->getStatusCode() === 201 && $counts('a') === [4,4,0,4,4], 'encode recovery');

$autoload = $argv[1] ?? dirname(__DIR__, 2) . '/framework-orders/vendor/autoload.php';
$race = function () use ($db, $name, $autoload, &$child, &$pipe) {
    $child = proc_open([PHP_BINARY, __DIR__ . '/retry.php', $autoload, $name], [1=>['pipe','w']], $pipes);
    $pipe = $pipes[1];
    stream_set_timeout($pipe, 5);
    $pid = (int) fgets($pipe);
    verify($pid > 0, 'child connection');
    $deadline = microtime(true) + 4;
    do {
        if ($db->query("SELECT pg_backend_pid() = ANY(pg_blocking_pids($pid))")->fetchColumn()) {
            return;
        }
        usleep(10000);
    } while (microtime(true) < $deadline);
    throw new RuntimeException('second connection never waited on the first');
};
$winner = $service->create($scope, 'race', $body, $race);
$replay = stream_get_contents($pipe);
fclose($pipe);
verify(proc_close($child) === 0 && $winner->getStatusCode() === 201 && (string) $winner->getBody() === $replay, 'concurrent replay');
verify($counts('a') === [5,5,0,5,5], 'one write per key');
try {
    $service->deliverNext($scope, function ($event) use (&$pending, $abort) {
        $pending = $event;
        $abort();
    });
    throw new RuntimeException('ACK fault not reached');
} catch (DomainException $error) {
    verify($counts('a') === [5,5,1,5,5], 'effect committed before ACK');
}
$service = new OrderDelivery($db);
verify($service->deliverNext($scope) === $pending, 'same event redelivered');
for ($i = 0; $i < 4; ++$i) {
    verify($service->deliverNext($scope) !== null, 'missing event');
}
verify($service->deliverNext($scope) === null && $counts('a') === [5,5,5,0,5], 'one task per event');
verify($counts('b') === [1,1,0,1,1], 'tenant B untouched');
echo "T-16 passed: 10 vectors, concurrent replay, rollback, encode recovery, outbox A 5/5, B 0/1, one redelivery\n";
