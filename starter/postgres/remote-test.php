<?php

declare(strict_types=1);

require __DIR__ . '/RemoteDispatch.php';

$db->beginTransaction();
$db->exec("SET LOCAL orders.tenant = 'a'");
$events = $db->query('SELECT event_id FROM fulfillment ORDER BY order_id')->fetchAll(PDO::FETCH_COLUMN);
$db->commit();
$server = proc_open(['python3', __DIR__ . '/remote-stub.py'], [1=>['pipe','w']], $pipes);
try {
    stream_set_timeout($pipes[1], 5);
    $port = (int) fgets($pipes[1]);
    verify($port > 0, 'loopback service');
    $targets = [];
    foreach (['recover','down','unsafe','invalid','later','slow','healthy'] as $target) {
        $targets[$target] = ["http://127.0.0.1:$port/$target", $target !== 'unsafe'];
    }
    $sender = new RemoteDispatch($db, $targets);
    $results = [];
    $check = function ($target, $index, $state, $attempts, $reason) use ($db, $sender, $events, $scope, &$results) {
        $prior = $sender->httpMicros();
        $start = hrtime(true);
        $result = $sender->send($scope, $events[$index], $target);
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        verify($result === $state, "$target state");
        $db->beginTransaction();
        $db->exec("SET LOCAL orders.tenant = 'a'");
        $q = $db->prepare('SELECT state, attempts, reason FROM dispatch WHERE event_id=? AND destination=?');
        $q->execute([$events[$index], $target]);
        $row = $q->fetch(PDO::FETCH_NUM);
        $db->commit();
        verify($row === [$state, $attempts, $reason], "$target dispatch trace");
        $httpMs = ($sender->httpMicros() - $prior) / 1000;
        verify($httpMs <= RemoteDispatch::BUDGET_MS, "HTTP budget");
        $results[] = [$target, $state, $attempts, $reason, $ms, $httpMs];
    };
    $check('recover', 0, 'sent', 3, 'http_204');
    $check('unsafe', 0, 'dead', 1, 'http_503');
    verify((new RemoteDispatch($db, $targets))->send($scope, $events[0], 'unsafe') === 'duplicate', 'unsafe replay');
    $check('invalid', 0, 'dead', 1, 'http_422');
    $check('later', 0, 'dead', 1, 'http_429_deadline');
    $check('down', 0, 'dead', 3, 'http_503');
    $check('down', 1, 'dead', 0, 'circuit_open');
    $check('healthy', 0, 'sent', 1, 'http_204');
    usleep(1050000);
    $check('down', 2, 'sent', 1, 'http_204');
    $check('slow', 0, 'dead', 3, 'transport');
    verify(end($results)[4] >= 700 && end($results)[4] <= RemoteDispatch::BUDGET_MS + 100, '800 ms budget plus database and scheduler tolerance');
} finally {
    proc_terminate($server);
    $wire = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($server);
}
$counts = array_count_values(array_map(fn($line) => explode(' ', $line)[0], explode("\n", trim($wire))));
verify($counts === ['/recover'=>3, '/unsafe'=>1, '/invalid'=>1, '/later'=>1, '/down'=>4, '/healthy'=>1, '/slow'=>3], 'wire counts');
echo 'T-17 ', json_encode($results, JSON_THROW_ON_ERROR), PHP_EOL;
