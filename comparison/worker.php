<?php

declare(strict_types=1);

require __DIR__ . '/adapters.php';

function rss(): int
{
    preg_match('/VmRSS:\s+(\d+)/', file_get_contents('/proc/self/status'), $m);
    return (int) $m[1];
}

$start = hrtime(true);
$dispatch = adapter($argv[1]);
$registration = hrtime(true) - $start;
$windows = [];
for ($i = 0; $i <= 10; ++$i) {
    $start = hrtime(true);
    $errors = 0;
    for ($j = 0; $j < 1000; ++$j) {
        [$token, $status, $expected] = match ($j % 4) {
            0 => ['Bearer fixture-a', 200, '{"total":1250}'],
            1 => ['Bearer fixture-b', 200, '{"total":2500}'],
            2 => ['', 401, '{"error":"unauthorized"}'],
            3 => ['Bearer fixture-a', 404, '{"error":"missing"}'],
        };
        $uri = $status === 404 ? '/orders/2' : '/orders/1';
        if ($dispatch('GET', $uri, $token, '') !== [$status, $expected]) {
            ++$errors;
        }
    }
    $windows[] = ['warmup'=>$i === 0, 'elapsed_ns'=>hrtime(true)-$start, 'rss_kib'=>rss(), 'errors'=>$errors];
    if ($errors) {
        throw new RuntimeException('Persistent response mismatch');
    }
}
echo json_encode(['adapter'=>$argv[1], 'registration_ns'=>$registration, 'windows'=>$windows]);
