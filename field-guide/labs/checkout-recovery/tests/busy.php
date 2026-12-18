<?php

declare(strict_types=1);

require __DIR__ . '/Harness.php';

$supported = ['kariri', 'laravel', 'symfony'];
$selected = isset($argv[1]) ? [$argv[1]] : $supported;
check(array_diff($selected, $supported) === [], 'Unknown adapter');
foreach ($selected as $adapter) {
    $GLOBALS['workers'] = [];
    $dir = sys_get_temp_dir() . '/checkout-busy-' . bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    try {
        $init = localProcess(['demo.php', 'init', $dir . '/fixture.sqlite'], $dir . '/php.log');
        check(proc_close($init) === 0, 'Fixture initialization failed');
        [, $a] = worker($dir, 'holder', 'before_commit', $adapter);
        [, $b] = worker($dir, 'contender', adapter: $adapter);
        $pending = request($a);
        reached($dir, 'holder', 'before_commit');

        $changes = ['event_id' => 'delivery-02'];
        $raw = wire(request($b, $changes));
        [$head, $body] = explode("\r\n\r\n", $raw, 2);
        check(preg_match('/\AHTTP\/1\.[01] 503 /', $head) === 1, "Expected timeout response for $adapter");
        check(preg_match('/^Retry-After: 1\r?$/mi', $head) === 1, 'Missing retry guidance');
        check(json_decode($body, true, flags: JSON_THROW_ON_ERROR) === ['error' => 'retry_confirmation'], 'Wrong error body');
        exactState(snapshot($dir), false);

        touch($dir . '/holder/release');
        $accepted = response($pending, 201);
        check(response(request($b, $changes), 200) === $accepted, 'Retry did not return original receipt');
        check(exactState(snapshot($dir), true) === $accepted, 'Persistent state differs after retry');
        echo json_encode(['adapter' => $adapter, 'contender_status' => 503, 'retry_after_seconds' => 1,
            'holder_status' => 201, 'retry_status' => 200, 'exact_snapshot' => true], JSON_THROW_ON_ERROR) . PHP_EOL;
    } finally {
        cleanup($dir);
    }
}
