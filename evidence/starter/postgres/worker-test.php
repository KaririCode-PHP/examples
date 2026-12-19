<?php

declare(strict_types=1);

require __DIR__ . '/OrdersWorker.php';

$actor = new OrderIdentity('worker', ['a'=>'manager', 'b'=>'manager']);
$scopes = [new AuthorizedOrders('a', $actor), new AuthorizedOrders('b', $actor), null];
$restores = $closed = $errors = $missing = 0;
$fail = false;
$worker = new OrdersWorker($db, function () use ($db, &$restores, &$fail) {
    ++$restores;
    verify(!$db->inTransaction(), 'transaction leaked');
    verify($db->query('SELECT count(*) FROM orders')->fetchColumn() === 0, 'tenant leaked');
    if ($fail) {
        throw new UnexpectedValueException('simulated restoration failure');
    }
});
$rss = [];
$weak = null;
for ($i = 0; $i < 10000; ++$i) {
    $scope = $scopes[$i % 3];
    $chunks = [];
    $abort = $scope !== null && $i % 7 === 0;
    try {
        $worker->serve($scope, function ($context, $session) use ($db, &$weak, &$closed, $abort) {
            $weak = WeakReference::create($session);
            try {
                yield $session->read($context, 1)['total'];
                if ($abort) {
                    $db->beginTransaction();
                    $db->prepare("SELECT set_config('orders.tenant', ?, true)")->execute([$context->tenant]);
                    $db->exec('UPDATE orders SET total = 0 WHERE id = 1');
                    throw new UnderflowException('simulated stream failure');
                }
                yield 'end';
            } finally {
                ++$closed;
            }
        }, function ($chunk) use (&$chunks) {
            $chunks[] = $chunk;
        });
    } catch (DomainException $error) {
        verify($scope === null && $error->getMessage() === 'Tenant required', 'unexpected rejection');
        ++$missing;
    } catch (UnderflowException $error) {
        verify($abort, 'unexpected failure');
        ++$errors;
    }
    // Exception traces may retain handler arguments in development PHP settings.
    unset($error);
    $expected = $scope === null ? [] : [$scope->tenant === 'a' ? 500 : 200];
    if ($scope && !$abort) {
        $expected[] = 'end';
    }
    verify($chunks === $expected && $weak?->get() === null, 'stream or DI scope leaked');
    if (($i + 1) % 1000 === 0) {
        preg_match('/VmRSS:\s+(\d+)/', file_get_contents('/proc/self/status'), $match);
        $rss[] = (int) $match[1];
    }
}
verify($closed === 6667 && $missing === 3333 && $errors === 953 && $restores === 10000, 'unexpected counts');
$noop = static fn() => [];
$fiber = new Fiber(fn() => $worker->serve($scopes[0], static function () {
    Fiber::suspend();
    return [];
}, $noop));
$fiber->start();
$reject = function () use ($worker, $scopes, $noop) {
    try {
        $worker->serve($scopes[1], $noop, $noop);
        throw new RuntimeException('unsafe reuse');
    } catch (LogicException $error) {
        verify($error->getMessage() === 'Worker unavailable', 'unexpected rejection');
    }
};
$reject();
$fiber->resume();
$fail = true;
try {
    $worker->serve($scopes[0], $noop, $noop);
    throw new LogicException('restoration failure ignored');
} catch (RuntimeException $error) {
    verify($error->getPrevious() instanceof UnexpectedValueException, 'wrong cleanup error');
}
$reject();
echo json_encode(['scenario'=>'T-15','driver'=>'pdo_pgsql','requests'=>10000,'closed'=>$closed,
    'missing'=>$missing,'aborted'=>$errors,'rssKiB'=>$rss], JSON_THROW_ON_ERROR), PHP_EOL;
