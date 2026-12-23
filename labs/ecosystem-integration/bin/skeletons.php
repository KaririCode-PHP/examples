<?php

declare(strict_types=1);

// The same two endpoints in the skeletons of KaririCode, Symfony and Laravel, each on a
// PHP-FPM of its own with the same settings. bin/skeletons.sh builds them.
//
//     php bin/skeletons.php check <directory>             the answers are the same
//     php bin/skeletons.php measure <directory> <round>   one line of JSON for each skeleton
//     php bin/skeletons.php count <directory>             instructions for each request, by Valgrind
//     php bin/skeletons.php report <results.jsonl>        the tables of the README
const SKELETONS = ['kariricode', 'kariricode-scanned', 'symfony', 'laravel'];
const REQUESTS = [
    'health' => ['GET', '/health', '', 200],
    'subscribe' => ['POST', '/subscriptions', '{"email":" Ana@Example.com ","name":" ana souza "}', 200],
    'refuse' => ['POST', '/subscriptions', '{"email":"nope","name":""}', 422],
];
const WORKERS = 2;
const CONNECTIONS = 2 * WORKERS;

/** PHP-FPM for one skeleton, with OPcache empty when it starts. */
final class Pool
{
    /** @var resource */
    private $process;
    private readonly string $directory;
    private readonly string $script;

    /** @param list<string> $before what the command starts with, such as valgrind */
    public function __construct(string $root, string $skeleton, int $workers = WORKERS, array $before = [], int $requests = 0)
    {
        $this->directory = sys_get_temp_dir() . '/skeleton-' . bin2hex(random_bytes(6));
        $this->script = "{$root}/{$skeleton}/public/index.php";
        mkdir($this->directory);
        file_put_contents($this->directory . '/fpm.conf', "[global]\ndaemonize = no\nerror_log = {$this->directory}/log\n[www]\nlisten = {$this->directory}/sock\npm = static\npm.max_children = {$workers}\npm.max_requests = {$requests}\nclear_env = no\n");
        $settings = ['opcache.enable=1', 'opcache.validate_timestamps=0', 'opcache.jit=disable', 'opcache.memory_consumption=256', 'opcache.interned_strings_buffer=16', 'opcache.max_accelerated_files=20000', 'realpath_cache_size=4096K', 'realpath_cache_ttl=600', 'display_errors=0', 'log_errors=0', 'pcov.enabled=0', 'xdebug.mode=off'];
        $fpm = getenv('FPM') ?: 'php-fpm' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $environment = ['APP_ENV' => str_starts_with($skeleton, 'symfony') ? 'prod' : 'production', 'APP_DEBUG' => '0'] + getenv();
        $this->process = proc_open([...$before, $fpm, '-R', ...array_merge(...array_map(static fn(string $setting): array => ['-d', $setting], $settings)), '-F', '-y', $this->directory . '/fpm.conf'], [2 => ['file', $this->directory . '/stderr', 'w']], $pipes, null, $environment);
        $this->wait(fn(): bool => file_exists($this->directory . '/sock') && count($this->workers()) === $workers);
    }

    /** @return list<int> the process of each worker */
    public function workers(): array
    {
        $master = proc_get_status($this->process)['pid'];

        return array_map(intval(...), preg_split('/\s/', (string) @file_get_contents("/proc/{$master}/task/{$master}/children"), flags: PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** @param Closure(): bool $done */
    public function wait(Closure $done): void
    {
        for ($end = microtime(true) + 60; ! $done(); usleep(2_000)) {
            microtime(true) < $end || throw new RuntimeException("PHP-FPM is not ready:\n" . file_get_contents($this->directory . '/stderr'));
        }
    }

    public function stop(): void
    {
        proc_terminate($this->process, 3);
        proc_close($this->process);
        array_map(unlink(...), glob($this->directory . '/*'));
        rmdir($this->directory);
    }

    /**
     * Sends the requests as a web server does, one connection for each, with this many open.
     *
     * @param list<string> $names of REQUESTS
     *
     * @return list<array{string, int, string}> name, nanoseconds and answer, in the order in which they ended
     */
    public function send(array $names, int $connections = 1): array
    {
        $open = $started = $received = $ended = [];

        for ($next = 0; count($ended) < count($names);) {
            for (; count($open) < $connections && isset($names[$next]); ++$next) {
                $started[$next] = hrtime(true);
                $open[$next] = stream_socket_client("unix://{$this->directory}/sock") ?: throw new RuntimeException('PHP-FPM accepts no connection.');
                fwrite($open[$next], $this->encode(...REQUESTS[$names[$next]]));
                stream_set_blocking($open[$next], false);
                $received[$next] = '';
            }
            [$ready, $none] = [$open, null];
            stream_select($ready, $none, $none, 20) ?: throw new RuntimeException('PHP-FPM stopped answering.');

            foreach ($ready as $i => $stream) {
                $received[$i] .= stream_get_contents($stream);

                if (feof($stream)) {
                    $ended[] = [$names[$i], hrtime(true) - $started[$i], $answer = self::decode($received[$i])];
                    fclose($stream);
                    unset($open[$i], $received[$i]);
                    self::status($answer) === REQUESTS[$names[$i]][3] || throw new RuntimeException("Not the expected answer to {$names[$i]}:\n{$answer}");
                }
            }
        }

        return $ended;
    }

    public static function status(string $answer): int
    {
        return preg_match('/^Status: (\d+)/m', $answer, $found) === 1 ? (int) $found[1] : 200;
    }

    private function encode(string $method, string $uri, string $body): string
    {
        $parameters = '';

        foreach (['SERVER_PROTOCOL' => 'HTTP/1.1', 'SERVER_NAME' => 'shop.test', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1', 'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'QUERY_STRING' => '', 'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => $this->script, 'DOCUMENT_ROOT' => dirname($this->script), 'CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => (string) strlen($body), 'HTTP_HOST' => 'shop.test', 'HTTP_ACCEPT' => 'application/json', 'HTTP_CONTENT_TYPE' => 'application/json'] as $name => $value) {
            $parameters .= pack('NN', strlen($name) | 0x8000_0000, strlen($value) | 0x8000_0000) . $name . $value;
        }
        $record = static fn(int $type, string $content): string => pack('CCnnCx', 1, $type, 1, strlen($content), 0) . $content;

        return $record(1, "\0\1\0\0\0\0\0\0") . $record(4, $parameters) . $record(4, '') . ($body === '' ? '' : $record(5, $body)) . $record(5, '');
    }

    private static function decode(string $answer): string
    {
        for ($output = '', $at = 0; $at < strlen($answer); $at += 8 + $record['length'] + $record['padding']) {
            $record = unpack('Cversion/Ctype/nid/nlength/Cpadding', $answer, $at);
            $output .= $record['type'] === 6 ? substr($answer, $at + 8, $record['length']) : '';
        }

        return $output;
    }
}

$percentile = static function (array $values, float $share): float {
    sort($values);

    return round($values[(int) ceil($share * count($values)) - 1], 1);
};
$median = static fn(array $values): float => $percentile($values, 0.5);
$micro = static fn(array $answers, ?string $name = null): array => array_map(static fn(array $one): float => $one[1] / 1000, array_values(array_filter($answers, static fn(array $one): bool => $name === null || $one[0] === $name)));
[, $mode, $root] = $argv;
$names = array_keys(REQUESTS);

if ($mode === 'check') {
    foreach (SKELETONS as $skeleton) {
        $pool = new Pool($root, $skeleton);

        foreach ($pool->send([...$names, ...$names, ...$names]) as [$name, , $answer]) {
            [, $body] = explode("\r\n\r\n", $answer, 2);
            $expected = ['health' => ['status' => 'ok'], 'subscribe' => ['email' => 'ana@example.com', 'name' => 'Ana Souza']][$name] ?? null;
            $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            $expected === null || $decoded === $expected || throw new RuntimeException("{$skeleton} answers {$name} with {$body}");
        }
        echo "{$skeleton}: ", implode(', ', array_map(static fn(string $name): string => $name . ' ' . REQUESTS[$name][3], $names)), "\n";
        $pool->stop();
    }
}

if ($mode === 'measure') {
    $round = (int) $argv[3];
    $turn = $round % count(SKELETONS);

    foreach ([...array_slice(SKELETONS, $turn), ...array_slice(SKELETONS, 0, $turn)] as $skeleton) {
        $pool = new Pool($root, $skeleton);
        $cold = $micro($pool->send(['subscribe']));
        $pool->send(array_merge(...array_fill(0, 200, $names)), CONNECTIONS);
        $alone = $pool->send(array_merge(...array_fill(0, 1000, $names)));
        $load = array_merge(...array_fill(0, 2000, $names));
        $start = hrtime(true);
        $together = $micro($pool->send($load, CONNECTIONS));
        $seconds = (hrtime(true) - $start) / 1e9;
        $memory = array_map(static fn(int $pid): int => preg_match('/VmHWM:\s+(\d+)/', (string) file_get_contents("/proc/{$pid}/status"), $found) === 1 ? (int) $found[1] : 0, $pool->workers());
        $line = ['skeleton' => $skeleton, 'php' => PHP_VERSION, 'round' => $round, 'cold' => $median($cold)];

        foreach ($names as $name) {
            $line[$name] = ['p50' => $percentile($micro($alone, $name), 0.5), 'p95' => $percentile($micro($alone, $name), 0.95), 'p99' => $percentile($micro($alone, $name), 0.99)];
        }
        echo json_encode($line + ['load' => ['per_second' => round(count($load) / $seconds), 'p50' => $percentile($together, 0.5), 'p95' => $percentile($together, 0.95), 'p99' => $percentile($together, 0.99)], 'memory_kib' => max($memory)], JSON_THROW_ON_ERROR), "\n";
        $pool->stop();
    }
}

if ($mode === 'count') {
    foreach (SKELETONS as $skeleton) {
        $line = ['skeleton' => $skeleton, 'php' => PHP_VERSION];

        // One worker answers 3 and then 13 times: the difference is ten requests with OPcache warm.
        foreach ($names as $name) {
            $counted = [];

            foreach ([3, 13] as $times) {
                $log = sys_get_temp_dir() . '/skeleton-count-' . getmypid();
                $pool = new Pool($root, $skeleton, 1, ['valgrind', '--tool=cachegrind', '--cache-sim=no', '--cachegrind-out-file=/dev/null', "--log-file={$log}.%p"], $times);
                $worker = $pool->workers()[0];
                $pool->send(array_fill(0, $times, $name));
                $pool->wait(static function () use ($log, $worker, &$counted, $times): bool {
                    $done = preg_match('/I\s+refs:\s+([\d,]+)/', (string) @file_get_contents("{$log}.{$worker}"), $found) === 1;
                    $counted[$times] = (int) strtr($found[1] ?? '', [',' => '']);

                    return $done;
                });
                $pool->stop();
                array_map(unlink(...), glob($log . '.*'));
            }
            $line[$name] = intdiv($counted[13] - $counted[3], 10);
        }
        echo json_encode(['instructions' => $line], JSON_THROW_ON_ERROR), "\n";
    }
}

if ($mode === 'report') {
    $lines = array_map(static fn(string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), file($root, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    $counted = array_column(array_column($lines, 'instructions'), null, 'skeleton');
    $rounds = array_filter($lines, static fn(array $line): bool => isset($line['round']));
    $of = static fn(string $skeleton, Closure $read): float => $median(array_map($read, array_values(array_filter($rounds, static fn(array $line): bool => $line['skeleton'] === $skeleton))));
    $rows = [
        'instructions, `GET /health`' => static fn(string $s): string => number_format($counted[$s]['health'] ?? 0),
        'instructions, `POST` accepted' => static fn(string $s): string => number_format($counted[$s]['subscribe'] ?? 0),
        'instructions, `POST` refused' => static fn(string $s): string => number_format($counted[$s]['refuse'] ?? 0),
        'first request, OPcache empty, ms' => static fn(string $s): string => number_format($of($s, static fn(array $l): float => $l['cold']) / 1000, 1),
    ];
    foreach (['health' => '`GET /health`', 'subscribe' => '`POST` accepted', 'refuse' => '`POST` refused'] as $name => $label) {
        $rows["{$label}, P50 / P95 / P99, µs"] = static fn(string $s): string => implode(' / ', array_map(static fn(string $p): string => number_format($of($s, static fn(array $l): float => $l[$name][$p])), ['p50', 'p95', 'p99']));
    }
    $rows['requests per second, ' . CONNECTIONS . ' at once, ' . WORKERS . ' workers'] = static fn(string $s): string => number_format($of($s, static fn(array $l): float => $l['load']['per_second']));
    $rows['the same load, P50 / P95 / P99, µs'] = static fn(string $s): string => implode(' / ', array_map(static fn(string $p): string => number_format($of($s, static fn(array $l): float => $l['load'][$p])), ['p50', 'p95', 'p99']));
    $rows['peak memory of a worker, MiB'] = static fn(string $s): string => number_format($of($s, static fn(array $l): float => $l['memory_kib']) / 1024, 1);
    echo '| | ', implode(' | ', SKELETONS), " |\n|---|", str_repeat('---:|', count(SKELETONS)), "\n";
    foreach ($rows as $label => $cell) {
        echo "| {$label} | ", implode(' | ', array_map($cell, SKELETONS)), " |\n";
    }
}
