<?php

declare(strict_types=1);

const PROFILES = ['kariricode_base', 'kariricode', 'laravel', 'symfony'];
const LOADS = [1, 16, 64];

function requireThat(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function med(array $v): float
{
    sort($v, SORT_NUMERIC);
    $mid = intdiv(count($v), 2);
    return count($v) % 2 ? $v[$mid] : ($v[$mid] + $v[$mid - 1]) / 2;
}

function percentile(array $hist, int $n, float $q): int
{
    ksort($hist, SORT_NUMERIC);
    $rank = (int) ceil($n * $q);
    foreach ($hist as $us => $occurrences) {
        $rank -= $occurrences;
        if ($rank <= 0) {
            return $us;
        }
    }
    throw new RuntimeException('Incomplete histogram');
}

function summarize(string $root, bool $smoke): void
{
    $cases = json_decode(file_get_contents(__DIR__ . '/../comparison/cases.json'), true, flags: JSON_THROW_ON_ERROR);
    $profiles = PROFILES;
    sort($profiles);
    $caseNames = array_column($cases, 0);
    sort($caseNames);
    $data = $groups = $orders = [];
    $identity = null;
    $files = glob(rtrim($root, '/') . '/*/run.json');
    requireThat(count($files) === ($smoke ? 3 : 90), 'Expected complete matrix');
    foreach ($files as $file) {
        $row = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$load, $round] = [$row['clients'], $row['round']];
        requireThat(in_array($load, LOADS, true) && is_int($round) && $round >= 1 &&
            $round <= ($smoke ? 1 : 30) && !isset($data[$load][$round]) &&
            $row['smoke'] === $smoke, 'Wrong load, round or timing mode');
        $id = array_intersect_key($row, array_flip(['commit', 'php', 'php_settings', 'python', 'fixture_sha256',
            'database_schema_sha256', 'dependencies', 'postgres']));
        $identity ??= $id;
        requireThat($identity === $id && count($id) === 8, 'Mixed or incomplete software identity');
        $loaded = array_keys($row['samples']);
        requireThat($loaded === $row['order'], 'Wrong sample order');
        sort($loaded);
        requireThat($loaded === $profiles, 'Unexpected profiles');
        foreach ($row['order'] as $position => $name) {
            $orders[$load][$name][$position] = 1 + ($orders[$load][$name][$position] ?? 0);
        }
        foreach ($row['samples'] as $name => $sample) {
            requireThat($sample['seconds'] >= ($smoke ? 2 : 60) && $sample['warmup'] >= ($smoke ? 1 : 30)
                && $sample['offset'] > 0 && $sample['client_cpu'] > 0 && $sample['server_cpu'] > 0 &&
                $sample['rss_kib'][1] > 0, 'Missing runtime or resource evidence');
            $path = dirname($file) . '/' . $name . '.hist.json';
            $raw = file_get_contents($path);
            requireThat(hash('sha256', $raw) === $sample['hist_sha256'], 'Histogram digest mismatch');
            $hist = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            $keys = array_keys($hist);
            sort($keys);
            requireThat($keys === $caseNames, 'Case mismatch');
            $pooled = $counts = [];
            foreach ($hist as $key => $buckets) {
                $counts[$key] = 0;
                foreach ($buckets as $us => $count) {
                    requireThat(is_int($us) && $us > 0 && is_int($count) && $count > 0, 'Invalid bucket');
                    $counts[$key] += $count;
                    $pooled[$us] = ($pooled[$us] ?? 0) + $count;
                }
            }
            $n = array_sum($counts);
            requireThat(min($counts) > 0 && max($counts) - min($counts) <= 1 && $n === $sample['count'], 'Incorrect case mix or count');
            $rejections = array_sum(array_map(static fn (array $c) => $c[5] >= 400 ? $counts[$c[0]] : 0, $cases));
            $rps = $n / $sample['seconds'];
            $data[$load][$round][$name] = [$n, $rejections, $rps, percentile($pooled, $n, 0.95) / 1000,
                percentile($pooled, $n, 0.99) / 1000, $sample['rss_kib'][1] / 1024,
                1_000_000 * $sample['server_cpu'] / $rps, 100 * $sample['client_cpu']];
        }
    }
    foreach (LOADS as $load) {
        requireThat(count($data[$load] ?? []) === ($smoke ? 1 : 30), 'Incomplete load');
        if (!$smoke) {
            foreach ($orders[$load] as $positions) {
                requireThat(count($positions) === 4 && max($positions) - min($positions) <= 1, 'Unbalanced order');
            }
        }
    }
    $out = fopen(rtrim($root, '/') . '/measurements.csv', 'wb');
    fputcsv($out, ['clients', 'round', 'adapter', 'responses', 'expected_4xx', 'rps', 'p95_ms', 'p99_ms',
        'rss_end_mib', 'server_cpu_us_per_response', 'client_cpu_pct'], escape: '');
    echo $smoke ? "SMOKE ONLY: timings cannot rank the frameworks.\n" :
        "COMPONENT SCREEN: no open-loop, durable writes, production SLOs or release admission.\n";
    printf("PHP %s\n", $identity['php']);
    echo "clients profile responses/s p95_ms p99_ms end_RSS_MiB CPU_us_per_response\n";
    ksort($data);
    foreach ($data as $load => $rounds) {
        ksort($rounds);
        foreach ($rounds as $round => $results) {
            foreach ($results as $name => $stats) {
                fputcsv($out, [$load, $round, $name, ...$stats], escape: '');
                $groups[$name][] = array_slice($stats, 2);
            }
        }
        foreach (PROFILES as $name) {
            printf("%d %s %.2f %.3f %.3f %.2f %.2f\n", $load, $name, ...array_map(
                static fn (int $i) => med(array_column($groups[$name], $i)), [0, 1, 2, 3, 4]));
        }
        $groups = [];
    }
    fclose($out);
    if ($smoke) {
        return;
    }
    echo "Paired median % (screen only): clients peer rate p95 p99 RSS CPU\n";
    foreach ($data as $load => $rounds) {
        foreach (['kariricode_base', 'laravel', 'symfony'] as $peer) {
            $deltas = array_map(static function (int $i) use ($rounds, $peer): float {
                return med(array_map(static fn (array $r): float =>
                    100 * ($r['kariricode'][$i] / $r[$peer][$i] - 1), $rounds));
            }, [2, 3, 4, 5, 6]);
            printf("%d %s %+.2f %+.2f %+.2f %+.2f %+.2f\n", $load, $peer, ...$deltas);
        }
    }
}

try {
    if (!isset($argv[1])) {
        throw new InvalidArgumentException('Usage: php report.php ARTIFACT_ROOT [--smoke]');
    }
    summarize($argv[1], ($argv[2] ?? '') === '--smoke');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
