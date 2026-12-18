<?php

declare(strict_types=1);

use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\ServerRequest;

require dirname(__DIR__) . '/bootstrap.php';

$mode = $argv[1] ?? 'cold';
$iterations = $mode === 'cold' ? 1 : 1000;

if ($mode === 'sql') {
    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, cents INTEGER NOT NULL)');
    $db->exec('INSERT INTO orders VALUES (1, 1250)');
    $query = $db->prepare('SELECT cents FROM orders WHERE id = ?');
    $operation = static function () use ($query): bool {
        $query->execute([1]);

        return $query->fetchColumn() === 1250;
    };
} else {
    [$kernel] = bootOrders(Environment::Testing);
    $operation = static function () use ($kernel): bool {
        $response = $kernel->handle(new ServerRequest('GET', '/orders/1'));

        return $response->getStatusCode() === 200
            && (string) $response->getBody() === '{"id":1,"totalCentavos":1250,"moeda":"BRL"}';
    };
}

if ($mode !== 'cold') {
    for ($i = 0; $i < 100; ++$i) {
        $operation();
    }
}
$times = [];
for ($i = 0; $i < $iterations; ++$i) {
    $start = hrtime(true);
    $ok = $operation();
    $times[] = hrtime(true) - $start;
    if (!$ok) {
        throw new RuntimeException('Benchmark result mismatch');
    }
}
echo json_encode($times, JSON_THROW_ON_ERROR);
