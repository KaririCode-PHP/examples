<?php

declare(strict_types=1);

require __DIR__ . '/Harness.php';

function ms(int $start): float
{
    return round((hrtime(true) - $start) / 1e6, 6);
}

function trial(string $adapter, int $block, int $position): array
{
    $GLOBALS['workers'] = [];
    $dir = sys_get_temp_dir() . '/checkout-r5-' . bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    try {
        $init = localProcess(['demo.php', 'init', $dir . '/fixture.sqlite'], $dir . '/php.log');
        check(proc_close($init) === 0, 'Fixture initialization failed');
        $start = hrtime(true);
        [, $address] = worker($dir, 'measure', adapter: $adapter);
        $startToListen = ms($start);
        $start = hrtime(true);
        $accepted = response(request($address), 201);
        $first = ms($start);
        $before = snapshot($dir);
        check($accepted === exactState($before, true), 'First receipt does not match durable state');
        $replays = [];
        for ($i = 0; $i < 48; $i++) {
            $start = hrtime(true);
            $receipt = response(request($address, ['event_id' => 'delivery-02']), 200);
            $time = ms($start);
            check($receipt === $accepted, 'Replay changed receipt');
            if ($i >= 8) {
                $replays[] = $time;
            }
        }
        check(snapshot($dir) === $before, 'Replays changed durable state');
        return [
            'block' => $block, 'position' => $position, 'adapter' => $adapter,
            'process_to_listener_ms' => $startToListen, 'first_confirmation_ms' => $first,
            'replay_ms' => $replays, 'valid' => 49, 'durable_state' => 'one paid order, one receipt, one outbox row, stock 3',
        ];
    } catch (Throwable $e) {
        fwrite(STDERR, file_get_contents($dir . '/php.log'));
        throw $e;
    } finally {
        cleanup($dir);
    }
}

check(hash_file('sha256', ROOT . '/contract.json') === CONTRACT, 'Preregistered contract changed');
mt_srand(48105);
$permutations = [
    ['kariri', 'laravel', 'symfony'], ['kariri', 'symfony', 'laravel'],
    ['laravel', 'kariri', 'symfony'], ['laravel', 'symfony', 'kariri'],
    ['symfony', 'kariri', 'laravel'], ['symfony', 'laravel', 'kariri'],
];
for ($cycle = 0; $cycle < 4; $cycle++) {
    $orders = $permutations;
    shuffle($orders);
    foreach ($orders as $offset => $order) {
        foreach ($order as $position => $adapter) {
            echo json_encode(trial($adapter, 1 + 6 * $cycle + $offset, $position + 1), JSON_THROW_ON_ERROR) . PHP_EOL;
        }
    }
}
