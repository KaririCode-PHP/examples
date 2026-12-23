<?php

declare(strict_types=1);

// The stock reservation with real servers and many processes, in the application that
// bin/reservation.sh built. It makes a database and two roles of its own.
//
//     php bin/reservation.php <directory of the application>
//
// LAB_POSTGRES_DSN, LAB_POSTGRES_USER and LAB_POSTGRES_PASSWORD are a role that may create
// both, lab with the password lab when they are not set; LAB_REDIS is host:port.
const CRATO = '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01';
const EXU = 'b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902';

[$redisHost, $redisPort] = explode(':', getenv('LAB_REDIS') ?: '127.0.0.1:6379');
$dsn = getenv('LAB_POSTGRES_DSN') ?: 'pgsql:host=127.0.0.1;dbname=postgres';
$app = realpath($argv[1] ?? '') ?: exit("The application is missing.\n");
$name = 'stock_' . bin2hex(random_bytes(4));
$free = stream_socket_server('tcp://127.0.0.1:0');
$url = 'http://' . stream_socket_get_name($free, false);
fclose($free);
$key = static fn(string $client): string => $client . '-key-of-' . $name;
$passwords = [bin2hex(random_bytes(8)), bin2hex(random_bytes(8))];
$database = preg_replace('/dbname=[^;]+/', 'dbname=' . $name, $dsn);

/** What a deployment sets in the process: nothing of it is in a file. */
$environment = [
    'PATH' => getenv('PATH') ?: '/usr/bin:/bin',
    ...(getenv('PHP_INI_SCAN_DIR') === false ? [] : ['PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR')]),
    'APP_ENV' => 'production',
    'LOG_LEVEL' => 'error',
    'DATABASE_URL' => $database,
    'DATABASE_USER' => $name . '_app',
    'DATABASE_PASSWORD' => $passwords[1],
    'REDIS_HOST' => $redisHost,
    'REDIS_PORT' => $redisPort,
    'QUEUE_NAME' => $name,
    'QUEUE_LEASE' => '2',
    'QUEUE_KEY' => bin2hex(random_bytes(32)),
    'STOCK_KEY_CRATO_CLERK' => $key('crato-clerk'),
    'STOCK_KEY_CRATO_READER' => $key('crato-reader'),
    'STOCK_KEY_EXU_CLERK' => $key('exu-clerk'),
    'STOCK_OPERATOR_KEY' => $key('crato-clerk'),
];

$ran = $failed = 0;
$check = static function (string $what, bool $passed, string $why = '') use (&$ran, &$failed): void {
    ++$ran;
    $failed += $passed ? 0 : 1;
    printf("%s   %s%s\n", $passed ? 'passed' : 'failed', $what, $passed || $why === '' ? '' : "\n         " . str_replace("\n", "\n         ", trim($why)));
};

/** @param list<string> $command */
$start = static function (array $command, array $more = []) use ($app, $environment): array {
    $process = proc_open($command, [['file', '/dev/null', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes, $app, [...$environment, ...$more]);

    return [$process ?: throw new RuntimeException("Could not start {$command[0]}."), $pipes[1]];
};
/** @return array{int, string} the exit code and the output; one that does not end in a minute is stopped */
$end = static function (array $started): array {
    stream_set_blocking($started[1], false);

    for ($said = '', $deadline = time() + 60; ! feof($started[1]); $said .= stream_get_contents($started[1])) {
        [$ready, $none] = [[$started[1]], null];
        stream_select($ready, $none, $none, 1);

        if (time() > $deadline) {
            proc_terminate($started[0], 9);
            $said .= ' and it did not end in a minute';
            break;
        }
    }

    return [proc_close($started[0]), trim($said)];
};
$console = static fn(string $command, array $more = []): array => $end($start([PHP_BINARY, 'bin/console', ...explode(' ', $command)], $more));

/**
 * Requests at the same time.
 *
 * @param list<array{string, string, string}> $requests client, idempotency key and body
 *
 * @return list<array{int, string}> status and body
 */
$post = static function (array $requests, int $atOnce = 16) use ($key, $url): array {
    $answers = [];

    foreach (array_chunk($requests, $atOnce, true) as $chunk) {
        $multi = curl_multi_init();
        $handles = [];

        foreach ($chunk as $i => [$client, $idempotency, $body]) {
            $handles[$i] = curl_init($url . '/reservations');
            curl_setopt_array($handles[$i], [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-API-Key: ' . $key($client), 'Idempotency-Key: "' . $idempotency . '"']]);
            curl_multi_add_handle($multi, $handles[$i]);
        }
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.05);
        } while ($running > 0);
        foreach ($handles as $i => $handle) {
            $answers[$i] = [curl_getinfo($handle, CURLINFO_RESPONSE_CODE), (string) curl_multi_getcontent($handle)];
        }
    }

    return $answers;
};
$body = static fn(string $sku, int $quantity): string => json_encode(['sku' => $sku, 'quantity' => $quantity], JSON_THROW_ON_ERROR);
/** @param list<array{int, string}> $answers */
$statuses = static fn(array $answers): array => array_count_values(array_column($answers, 0));

$admin = new PDO($dsn, getenv('LAB_POSTGRES_USER') ?: 'lab', getenv('LAB_POSTGRES_PASSWORD') ?: 'lab');
$admin->exec("CREATE ROLE {$name}_owner LOGIN PASSWORD '{$passwords[0]}'");
$admin->exec("CREATE ROLE {$name}_app LOGIN PASSWORD '{$passwords[1]}'");
$admin->exec("CREATE DATABASE {$name} OWNER {$name}_owner");
$redis = new Redis(['host' => $redisHost, 'port' => (int) $redisPort]);
$server = null;

try {
    // The owner migrates, and the application only reads and writes. Row level security does not hold an owner.
    $owner = new PDO($database, $name . '_owner', $passwords[0]);
    $owner->exec("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$name}_app");
    $all = static fn(string $sql): array => $owner->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    $one = static fn(string $sql): mixed => $owner->query($sql)->fetchColumn();
    $stock = static function (string $sku, int $units) use ($owner): void {
        foreach ([CRATO, EXU] as $tenant) {
            $owner->prepare('INSERT INTO stock_items VALUES (?, ?, ?)')->execute([$tenant, $sku, $units]);
        }
    };

    // ── Deployment ───────────────────────────────────────────────────────
    file_put_contents($app . '/.env', "APP_ENV=local\nDATABASE_URL=sqlite:/nowhere/at-all.sqlite\n");
    [$status, $said] = $console('migrate', ['DATABASE_USER' => $name . '_owner', 'DATABASE_PASSWORD' => $passwords[0]]);
    $check('the database of the process is migrated, and not the one of .env', $status === 0 && $one("SELECT to_regclass('stock_items')") !== null, $said);
    unlink($app . '/.env');
    [$status, $said] = $console('list', ['QUEUE_KEY' => null]);
    $check('without the key that signs the jobs the application does not boot, and names it', $status !== 0 && str_contains($said, 'QUEUE_KEY'), $said);
    [$status, $said] = $console('container:compile');
    $check('the container is compiled', $status === 0 && is_file($app . '/var/cache/container.php'), $said);
    $server = $start([PHP_BINARY, '-S', substr($url, 7), '-t', 'public', 'public/index.php'], ['PHP_CLI_SERVER_WORKERS' => '8']);
    for ($i = 0; $i < 100 && @file_get_contents($url . '/health') === false; ++$i) {
        usleep(50_000);
    }

    // ── Many at once ─────────────────────────────────────────────────────
    $stock('CAJUINA', 50);
    $answers = $post(array_map(static fn(int $i): array => ['crato-clerk', sprintf('race-%s-%04d', $name, $i), $body('cajuina', 1)], range(1, 200)));
    $kept = $all("SELECT 'left', available::bigint FROM stock_items WHERE tenant_id = '" . CRATO . "' UNION ALL SELECT 'reservations', count(*) FROM reservations UNION ALL SELECT 'events', count(*) FROM orm_outbox UNION ALL SELECT 'keys', count(*) FROM idempotency_keys");
    $check('200 requests for 50 units: 50 are reserved, 150 are refused', $statuses($answers) == [201 => 50, 409 => 150] && $kept == ['left' => 0, 'reservations' => 50, 'events' => 50, 'keys' => 50], json_encode([$statuses($answers), $kept]));

    $stock('RAPADURA', 100);
    $answers = $post(array_fill(0, 48, ['crato-clerk', 'the-same-key-' . $name, $body('RAPADURA', 3)]));
    $check('one key sent 48 times: one reservation, and the same answer to all', $statuses($answers) == [201 => 48] && count(array_unique(array_column($answers, 1))) === 1 && $one("SELECT available FROM stock_items WHERE tenant_id = '" . CRATO . "' AND sku = 'RAPADURA'") === 97, json_encode($statuses($answers)));

    $answers = $post([['crato-clerk', 'a-key-of-both-' . $name, $body('RAPADURA', 1)], ['exu-clerk', 'a-key-of-both-' . $name, $body('RAPADURA', 2)], ['crato-clerk', 'a-key-of-both-' . $name, $body('RAPADURA', 5)], ['crato-reader', 'a-key-of-reader-' . $name, $body('RAPADURA', 1)]], 1);
    $check('two tenants use one key, each for its own; another request under it is refused, and so is a reader', array_column($answers, 0) === [201, 201, 409, 403], json_encode($answers));

    // ── Tenants, in the database ─────────────────────────────────────────
    $role = new PDO($database, $name . '_app', $passwords[1]);
    $seen = static fn(): int => (int) $role->query('SELECT count(DISTINCT tenant_id) FROM reservations')->fetchColumn();
    $without = $seen();
    $role->beginTransaction();
    $role->exec("SELECT set_config('app.current_tenant', '" . EXU . "', true)");
    $with = $seen();
    $moved = $role->exec("UPDATE stock_items SET available = 0 WHERE tenant_id = '" . CRATO . "'");
    $role->rollBack();
    $check('the role of the application sees no tenant without one, and only its own with one', [$without, $with, $moved] === [0, 1, 0], json_encode([$without, $with, $moved]));

    // ── Outbox ───────────────────────────────────────────────────────────
    $reservations = $one('SELECT count(*) FROM reservations');
    [$status, $said] = $console('stock:relay', ['REDIS_PORT' => '1']);
    $check('with Redis away the relay says so, and the event waits', $status === 75 && $one("SELECT count(*) FROM orm_outbox WHERE delivery_state <> 'pending'") === 0, $said);
    $owner->exec('UPDATE orm_outbox SET available_at = 0');
    $both = [$start([PHP_BINARY, 'bin/console', 'stock:relay']), $start([PHP_BINARY, 'bin/console', 'stock:relay'])];
    $said = array_map($end, $both);
    $check('two relays send each event once', array_sum(array_map(static fn(array $one): int => (int) $one[1], $said)) === $reservations, json_encode($said));
    $workers = array_map(static fn(int $i): array => $start([PHP_BINARY, 'bin/console', 'queue:work', '--max-jobs=' . intdiv($reservations, 2) + $i * ($reservations % 2)]), [0, 1]);
    $said = array_map($end, $workers);
    $check('two workers write one line to pick for each reservation, of both tenants', $one('SELECT count(*) FROM pick_list JOIN reservations ON id = reservation_id AND pick_list.tenant_id = reservations.tenant_id') === $reservations, json_encode($said));
    $owner->exec("UPDATE orm_outbox SET delivery_state = 'pending'");
    $console('stock:relay');
    [, $said] = $console('queue:work --max-jobs=' . $reservations);
    $check('the events sent again change nothing', $one('SELECT count(*) FROM pick_list') === $reservations, $said);

    // ── The same flow through the queue and the console ──────────────────
    $stock('FARINHA', 30);
    foreach (range(1, 12) as $i) {
        $console(sprintf('stock:enqueue FARINHA 2 --key=job-%s-%04d', $name, min($i, 10)));
    }
    [, $said] = $console('queue:work --max-jobs=12');
    [$status, $again] = $console(sprintf('stock:reserve farinha 2 --key=job-%s-%04d', $name, 10));
    $left = $one("SELECT available FROM stock_items WHERE tenant_id = '" . CRATO . "' AND sku = 'FARINHA'");
    $check('twelve jobs with ten keys reserve ten times, and the console repeats the last one', $left === 10 && $status === 0 && str_contains($again, '"quantity":2'), "left {$left}, {$said}, {$again}");
    $dead = $redis->keys('*' . $name . '*');
    $console(sprintf('stock:enqueue NOTHING 1 --key=job-%s-none', $name));
    [, $said] = $console('queue:work --max-jobs=1');
    $check('a job for an item that does not exist is not tried again', str_contains($said, '1 failed') && count(array_diff($redis->keys('*' . $name . '*'), $dead)) > 0, $said);

    // ── Failures ─────────────────────────────────────────────────────────
    $console(sprintf('stock:enqueue FARINHA 1 --key=lost-%s-000', $name));
    $owner->beginTransaction();
    $owner->exec("SELECT available FROM stock_items WHERE sku = 'FARINHA' FOR UPDATE");
    $worker = $start([PHP_BINARY, 'bin/console', 'queue:work', '--max-jobs=1']);
    for ($i = 0; $i < 100 && (int) $admin->query("SELECT count(*) FROM pg_stat_activity WHERE datname = '{$name}' AND wait_event_type = 'Lock'")->fetchColumn() === 0; ++$i) {
        usleep(50_000);
    }
    proc_terminate($worker[0], 9);
    $end($worker);
    $owner->rollBack();
    sleep(3);
    [, $said] = $console('queue:work --max-jobs=1');
    $left = $one("SELECT available FROM stock_items WHERE tenant_id = '" . CRATO . "' AND sku = 'FARINHA'");
    $check('a worker killed inside the transaction leaves nothing, and the next one reserves once', $left === 9, "left {$left}, {$said}");

    $worker = $start([PHP_BINARY, 'bin/console', 'queue:work', '--max-jobs=2']);
    $console(sprintf('stock:enqueue FARINHA 1 --key=idle-%s-001', $name));
    usleep(1_500_000);
    $ended = (int) $admin->query("SELECT count(pg_terminate_backend(pid)) FROM pg_stat_activity WHERE usename = '{$name}_app'")->fetchColumn();
    $console(sprintf('stock:enqueue FARINHA 1 --key=idle-%s-002', $name));
    [$status, $said] = $end($worker);
    $left = $one("SELECT available FROM stock_items WHERE tenant_id = '" . CRATO . "' AND sku = 'FARINHA'");
    $check('a worker whose session the database ended goes on', $ended > 0 && $status === 0 && $left === 7, "ended {$ended}, left {$left}, {$said}");

    $admin->exec("ALTER ROLE {$name}_app NOLOGIN");
    $away = $post([['crato-clerk', 'away-key-of-' . $name, $body('FARINHA', 1)]]);
    $admin->exec("ALTER ROLE {$name}_app LOGIN");
    $back = $post([['crato-clerk', 'away-key-of-' . $name, $body('FARINHA', 1)]]);
    $check('without the database the answer is a problem that names nothing of it, and the same request works after', $away[0][0] === 500 && ! str_contains($away[0][1], $name) && ! str_contains($away[0][1], 'SQL') && $back[0][0] === 201, json_encode([$away, $back]));

    // ── A long life ──────────────────────────────────────────────────────
    $stock('MEL', 2000);
    $jobs = 600;
    $enqueue = "require 'vendor/autoload.php'; \$c = (require 'config/container.php')['container']; \$q = \$c->get(KaririCode\\Queue\\Core\\JobQueue::class);"
        . "for (\$i = 0; \$i < {$jobs}; ++\$i) \$q->dispatch(new App\\Flow\\ReserveStock\\ReserveStockJob(client: ['crato-clerk', 'exu-clerk'][\$i % 2], key: sprintf('soak-{$name}-%05d', \$i), sku: 'MEL', quantity: 1 + \$i % 2));";
    [$status, $said] = $end($start([PHP_BINARY, '-r', $enqueue]));
    $worker = $start([PHP_BINARY, 'bin/console', 'queue:work', '--max-jobs=' . $jobs]);
    $pid = proc_get_status($worker[0])['pid'];
    $memory = [];
    while (proc_get_status($worker[0])['running']) {
        $done = $one("SELECT count(*) FROM reservations WHERE sku = 'MEL'");
        preg_match('/VmRSS:\s+(\d+)/', (string) @file_get_contents("/proc/{$pid}/status"), $rss);
        $memory[$done] = (int) ($rss[1] ?? 0);
        usleep(20_000);
    }
    [, $worked] = $end($worker);
    $units = $all("SELECT tenant_id, available FROM stock_items WHERE sku = 'MEL'");
    $check("one worker reserves {$jobs} times for two tenants in turn, each from its own stock", $units == [CRATO => 1700, EXU => 1400], json_encode($units) . $said . $worked);
    $late = array_filter($memory, static fn(int $kib, int $done): bool => $kib > 0 && $done > 100, ARRAY_FILTER_USE_BOTH);
    $growth = $late === [] ? -1 : max($late) - reset($late);
    $check('and after 100 of them its memory grows by less than 2 MiB', $growth >= 0 && $growth < 2048, "{$growth} KiB");
    printf("         memory after 100 jobs: +%d KiB in %d\n", $growth, $jobs - 100);
} finally {
    if ($server !== null) {
        proc_terminate($server[0]);
    }
    $owner = $role = null;
    array_map($redis->del(...), $redis->keys('*' . $name . '*') ?: []);
    $admin->query("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '{$name}'");
    $admin->exec("DROP DATABASE IF EXISTS {$name}");
    $admin->exec("DROP ROLE IF EXISTS {$name}_owner");
    $admin->exec("DROP ROLE IF EXISTS {$name}_app");
    is_file($app . '/.env') && unlink($app . '/.env');
}

printf("%d ran, %d failed\n", $ran, $failed);
exit($failed > 0 ? 1 : 0);
