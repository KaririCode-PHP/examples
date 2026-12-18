<?php

declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const CONTRACT = '72ca9291e9a412367c33de4d624e7d3caede9fa9fe7c6988abbb9f96f08ca5c7';
// KC-EX-R03 0.2.0 (contract-v2.json): the same contract with the D-01 conflict status.
const CONTRACT_V2 = '24782da3c1fafc271d0e3baa995234dbda99f477a337771512545f53b8179868';

function check(bool $condition, string $diagnostic): void
{
    if (!$condition) {
        throw new RuntimeException($diagnostic);
    }
}

function localProcess(array $args, string $log, ?array $environment = null): mixed
{
    $process = proc_open(
        [PHP_BINARY, ...$args],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        ROOT,
        $environment,
    );
    check(is_resource($process), 'Cannot start PHP process');
    fclose($pipes[0]);

    return $process;
}

/** @return array{resource, string} */
function worker(string $dir, string $name, string $phase = '', ?string $adapter = null): array
{
    $adapter ??= ADAPTER;
    mkdir($dir . '/' . $name, 0700);
    $reservation = stream_socket_server('tcp://127.0.0.1:0');
    check(is_resource($reservation), 'Cannot reserve local port');
    $address = stream_socket_get_name($reservation, false);
    fclose($reservation);
    $env = array_merge(getenv(), [
        'CHECKOUT_ADAPTER' => $adapter,
        'CHECKOUT_CACHE' => $dir . '/' . $name . '/cache',
        'APP_PACKAGES_CACHE' => $dir . '/' . $name . '/packages.php',
        'APP_SERVICES_CACHE' => $dir . '/' . $name . '/services.php',
        'APP_ROUTES_CACHE' => $dir . '/' . $name . '/routes.php',
        'APP_CONFIG_CACHE' => $dir . '/' . $name . '/config.php',
        'CHECKOUT_DB' => $dir . '/fixture.sqlite',
        'DEMO_BARRIER_PHASE' => $phase,
        'DEMO_BARRIER_DIR' => $dir . '/' . $name,
    ]);
    unset($env['PHP_CLI_SERVER_WORKERS']);
    $entry = $adapter === 'kariri' ? 'index.php' : 'adapters/' . $adapter . '/index.php';
    $router = $phase === '' ? $entry : 'tests/router.php';
    if (defined('JOURNEY_ROUTER')) {
        $router = JOURNEY_ROUTER;
    }
    $process = localProcess(['-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'opcache.enable_cli=0', '-S', $address, $router], $dir . '/php.log', $env);
    $GLOBALS['workers'][] = $process;
    $until = hrtime(true) + 3_000_000_000;
    do {
        check(proc_get_status($process)['running'], 'PHP worker exited before listening');
        $probe = @stream_socket_client('tcp://' . $address, timeout: 0.05);
        if ($probe !== false) {
            fclose($probe);
            return [$process, $address];
        }
        usleep(5_000);
    } while (hrtime(true) < $until);
    throw new RuntimeException('PHP worker did not start');
}

function stop(mixed $process): void
{
    check(proc_terminate($process, 9), 'Could not terminate worker');
    proc_close($process);
}

function request(string $address, array $changes = []): mixed
{
    $fields = array_replace([
        'event_id' => 'delivery-01', 'payment_id' => 'payment-01', 'order_id' => 'ORDER-01',
        'amount_cents' => 2500, 'currency' => 'BRL',
    ], $changes);
    $body = json_encode($fields, JSON_THROW_ON_ERROR);
    $socket = stream_socket_client('tcp://' . $address, timeout: 2.0);
    check(is_resource($socket), 'Cannot connect to worker');
    stream_set_timeout($socket, 6);
    $request = "POST /confirmations HTTP/1.1\r\nHost: $address\r\nConnection: close\r\n"
        . 'Content-Type: application/json' . "\r\nContent-Length: " . strlen($body) . "\r\n\r\n" . $body;
    check(fwrite($socket, $request) === strlen($request), 'Incomplete HTTP send');

    return $socket;
}

function wire(mixed $socket): string
{
    $raw = stream_get_contents($socket);
    $meta = stream_get_meta_data($socket);
    fclose($socket);
    check($raw !== false && !$meta['timed_out'] && $meta['eof'], 'No clean HTTP completion or EOF');

    return $raw;
}

function response(mixed $socket, int $status): array
{
    $raw = wire($socket);
    check(preg_match('/\AHTTP\/1\.[01] ' . $status . ' /', $raw) === 1, "Expected HTTP $status, got " . strtok($raw, "\r\n"));
    [, $body] = explode("\r\n\r\n", $raw, 2);

    return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
}

function reached(string $dir, string $name, string $phase): string
{
    $marker = $dir . '/' . $name . '/reached';
    $until = hrtime(true) + 3_000_000_000;
    do {
        clearstatcache(true, $marker);
        if (is_file($marker)) {
            $observed = file_get_contents($marker);
            if (preg_match('/\A' . $phase . ':\d+\z/', $observed) === 1) {
                return $observed;
            }
        }
        usleep(2_000);
    } while (hrtime(true) < $until);
    throw new RuntimeException("Missing $name:$phase marker");
}

function snapshot(string $dir): array
{
    $db = new PDO('sqlite:' . $dir . '/fixture.sqlite', options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA query_only = ON');

    return [
        'orders' => $db->query('SELECT * FROM orders ORDER BY merchant, id')->fetchAll(),
        'stock' => $db->query('SELECT * FROM stock ORDER BY merchant, sku')->fetchAll(),
        'receipts' => $db->query('SELECT * FROM receipts ORDER BY id')->fetchAll(),
        'outbox' => $db->query('SELECT * FROM outbox ORDER BY id')->fetchAll(),
    ];
}

function exactState(array $state, bool $paid): ?array
{
    $seed = [['merchant' => 'shop-fixture', 'id' => 'ORDER-01', 'sku' => 'BOOK', 'qty' => 2, 'amount_cents' => 2500,
        'currency' => 'BRL', 'state' => $paid ? 'paid' : 'pending']];
    check($state['orders'] === $seed, 'Unexpected order identity or state');
    check($state['stock'] === [['merchant' => 'shop-fixture', 'sku' => 'BOOK', 'available' => $paid ? 3 : 5]], 'Unexpected stock');
    if (!$paid) {
        check($state['receipts'] === [] && $state['outbox'] === [], 'Uncommitted rows escaped rollback');

        return null;
    }
    $id = 'rcpt-' . hash('sha256', '["shop-fixture","provider-fixture","payment-01","confirm-payment"]');
    $receipt = ['id' => $id, 'merchant' => 'shop-fixture', 'provider' => 'provider-fixture', 'payment' => 'payment-01',
        'operation' => 'confirm-payment', 'order_id' => 'ORDER-01', 'amount_cents' => 2500, 'currency' => 'BRL'];
    check($state['receipts'] === [$receipt], 'Wrong or duplicated receipt');
    check($state['outbox'] === [['id' => 'evt-' . $id, 'receipt_id' => $id, 'type' => 'order.paid',
        'payload' => json_encode($receipt, JSON_THROW_ON_ERROR)]], 'Wrong or duplicated outbox event');

    return $receipt;
}

function overlap(string $dir): array
{
    [, $a] = worker($dir, 'a', 'before_commit');
    [, $b] = worker($dir, 'b', 'before_begin');
    $first = request($a);
    $markA = reached($dir, 'a', 'before_commit');
    $other = request($b, ['event_id' => 'delivery-02']);
    $markB = reached($dir, 'b', 'before_begin');
    check(explode(':', $markA)[1] !== explode(':', $markB)[1], 'Expected separate worker PIDs');
    exactState(snapshot($dir), false);
    touch($dir . '/b/release');
    touch($dir . '/a/release');
    $accepted = response($first, 201);
    $replayed = response($other, 200);
    check($accepted === $replayed, 'Concurrent request returned a different receipt');
    check($accepted === exactState(snapshot($dir), true), 'Concurrent receipt differs from durable state');

    return ['statuses' => [201, 200], 'barrier_order' => [
        'A before_commit', 'B before_begin while A is paused', 'reader saw pending state', 'released both',
    ]];
}

function fault(string $dir, bool $committed): array
{
    $expected = $committed ? 'after_commit_before_ack' : 'before_commit';
    [$server, $address] = worker($dir, 'fault', $expected);
    $socket = request($address);
    reached($dir, 'fault', $expected);
    $before = snapshot($dir);
    $receipt = exactState($before, $committed);
    stop($server);
    check(wire($socket) === '', 'Worker emitted HTTP bytes before termination');
    check(snapshot($dir) === $before, 'State differed after restart boundary');
    [, $fresh] = worker($dir, 'fresh');
    $status = $committed ? 200 : 201;
    $reply = response(request($fresh, ['event_id' => 'delivery-after-restart']), $status);
    check($reply === exactState(snapshot($dir), true), 'HTTP receipt differs from durable receipt');
    if ($committed) {
        check($receipt === $reply && $before === snapshot($dir), 'Replay changed after process loss');
    }

    return ['barrier' => $expected, 'http_bytes_before_retry' => 0, 'retry_status' => $status];
}

function run(string $case, string $dir): array
{
    if ($case === 'P05') {
        return overlap($dir);
    }
    if ($case === 'P02' || $case === 'P06') {
        return fault($dir, $case === 'P02');
    }

    [, $address] = worker($dir, 'normal');
    if ($case === 'P01') {
        response(request($address, ['amount_cents' => 2499]), 422);
        exactState(snapshot($dir), false);
    }
    $accepted = response(request($address), 201);
    $before = snapshot($dir);
    check($accepted === exactState($before, true), 'HTTP receipt differs from durable receipt');

    $result = match ($case) {
        'P01' => inspect($dir, $accepted),
        'P03' => replay($address, $accepted),
        'P04' => conflicts($address),
    };
    check(snapshot($dir) === $before, 'Subsequent request mutated committed state');

    return $result;
}

function inspect(string $dir, array $accepted): array
{
    $log = $dir . '/inspect.log';
    $cli = localProcess(['demo.php', 'receipt', $dir . '/fixture.sqlite', 'ORDER-01'], $log);
    check(proc_close($cli) === 0, 'Operator consultation failed');
    check(json_decode(file_get_contents($log), true, flags: JSON_THROW_ON_ERROR) === $accepted, 'Operator receipt differs');

    return ['status' => 201, 'invalid_first' => 422, 'operator_receipt' => 'identical'];
}

function replay(string $address, array $accepted): array
{
    check(response(request($address, ['event_id' => 'delivery-02']), 200) === $accepted, 'Delivery identity changed receipt');

    return ['statuses' => [201, 200]];
}

function conflicts(string $address): array
{
    foreach ([
        ['amount_cents' => 2501], ['currency' => 'USD'], ['order_id' => 'ORDER-02'], ['payment_id' => 'payment-02'],
    ] as $intent) {
        $reply = response(request($address, ['event_id' => 'delivery-conflict', ...$intent]), 422);
        check($reply === ['error' => 'conflicting_confirmation'], 'Conflict did not preserve the public error contract');
    }

    return ['statuses' => [201, 422, 422, 422, 422], 'changes' => ['amount', 'currency', 'order', 'second payment']];
}

function cleanup(string $dir): void
{
    foreach ($GLOBALS['workers'] as $worker) {
        if (is_resource($worker)) {
            stop($worker);
        }
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $entry
    ) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($dir);
}
