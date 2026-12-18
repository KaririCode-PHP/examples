<?php

declare(strict_types=1);

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;

require getcwd() . '/ReleaseWorker.php';

function rss(): int
{
    if (!preg_match('/^VmRSS:\s+(\d+) kB/m', file_get_contents('/proc/self/status'), $m)) {
        throw new RuntimeException('Linux RSS unavailable');
    }
    return (int) $m[1];
}

function probe(ReleaseWorker $worker, int $i, bool $protected): void
{
    $lang = $i % 2 ? 'en-US' : 'pt-BR';
    $quantity = 1 + $i % 97;
    $body = '{"quantity":' . $quantity . '}';
    $expected = '{"totalCentavos":' . ($quantity * 1250) . '}';
    $status = 200;
    $headers = ['Content-Type'=>'application/json', 'Accept-Language'=>$lang];
    if ($protected) {
        [$token, $tenant, $status] = [
            ['first','a',200], ['first','b',403], ['second','b',200],
            ['second','a',403], ['unknown','a',401], ['second','b',200],
        ][$i % 6];
        $headers += ['Authorization'=>"Bearer $token", 'X-Tenant'=>$tenant];
        if ($status !== 200) {
            $expected = $status === 403 ? '{"status":403,"title":"Forbidden"}'
                : '{"status":401,"title":"Authentication required"}';
            $lang = '';
        }
    } elseif ($i % 5 === 2) {
        $status = 400;
        $body = '{';
        $expected = '{"status":400,"title":"Malformed JSON"}';
    } elseif ($i % 5 === 4) {
        $status = 422;
        $body = '{"quantity":0}';
        $expected = '{"status":422,"title":"Invalid quantity"}';
    }
    $request = new ServerRequest('POST', '/v1/CotarPedido', $headers, Stream::fromString($body));
    $response = $worker->handle($request);
    if ($response->getStatusCode() !== $status || (string) $response->getBody() !== $expected
        || $response->getHeaderLine('Content-Language') !== $lang) {
        throw new RuntimeException("Unexpected response at $i, wanted $status, got " . $response->getStatusCode());
    }
    $in = WeakReference::create($request);
    $out = WeakReference::create($response);
    unset($request, $response);
    if ($in->get() || $out->get()) {
        throw new RuntimeException("Retained message at $i");
    }
}

function window(ReleaseWorker $worker, int $seconds, int &$count): array
{
    $before = $count;
    $buckets = array_fill(0, 10001, 0);
    $start = hrtime(true);
    $end = $start + $seconds * 1_000_000_000;
    $now = $start;
    do {
        $then = $now;
        probe($worker, $count++, false);
        $now = hrtime(true);
        ++$buckets[min(10000, intdiv($now - $then + 999, 1000))];
    } while ($now < $end);
    $n = $count - $before;
    $sum = 0;
    foreach ($buckets as $us => $hits) {
        $sum += $hits;
        if ($sum >= ceil(.99 * $n)) {
            break;
        }
    }
    if ($us === 10000) {
        throw new RuntimeException('p99 reached histogram limit');
    }
    return ['requests'=>$n, 'rps'=>$n * 1e9 / ($now - $start), 'p99_us'=>$us];
}

$worker = ReleaseWorker::activate();
$quick = in_array('--quick', $argv, true);
$count = 0;
if ($argv[1] === 'protected') {
    $cycles = $quick ? 1 : 15;
    for ($i = 0; $i < $cycles; ++$i) {
        if ($i) {
            sleep(60);
        }
        for ($j = 0; $j < 6; ++$j) {
            probe($worker, $count++, true);
        }
    }
    echo "Protected checks passed: $count\n";
    exit;
}

window($worker, $quick ? 1 : 30, $count);
for ($i = 0; $i < ($quick ? 6 : 30); ++$i) {
    $row = window($worker, $quick ? 1 : 30, $count);
    $row['heap_bytes'] = memory_get_usage();
    $row['rss_kib'] = rss();
    echo json_encode($row, JSON_THROW_ON_ERROR), "\n";
}
