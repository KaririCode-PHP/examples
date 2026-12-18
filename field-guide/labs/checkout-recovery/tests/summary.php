<?php

declare(strict_types=1);

function median(array $values): float
{
    sort($values, SORT_NUMERIC);
    $count = count($values);
    $mid = intdiv($count, 2);
    return $count % 2 === 0 ? ($values[$mid - 1] + $values[$mid]) / 2 : $values[$mid];
}

function percentile(array $values, float $p): float
{
    sort($values, SORT_NUMERIC);
    return $values[(int) ceil(count($values) * $p) - 1];
}

function pairedRatio(array $numerator, array $denominator): array
{
    $ratios = [];
    foreach ($numerator as $block => $value) {
        $ratios[] = $value / $denominator[$block];
    }
    $n = count($ratios);
    $sampled = [];
    mt_srand(48106);
    for ($i = 0; $i < 10_000; $i++) {
        $bootstrap = [];
        for ($j = 0; $j < $n; $j++) {
            $bootstrap[] = $ratios[mt_rand(0, $n - 1)];
        }
        $sampled[] = median($bootstrap);
    }
    return array_map(static fn (float $v): float => round($v, 4),
        ['median_ratio' => median($ratios), 'ci_low' => percentile($sampled, .025), 'ci_high' => percentile($sampled, .975)]);
}

$rows = array_map(static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
    file($argv[1] ?? throw new RuntimeException('Supply raw JSONL'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
$blocks = $stats = $summary = $orderCounts = [];
foreach ($rows as $row) {
    ['adapter' => $name, 'block' => $block, 'position' => $position] = $row;
    if (isset($blocks[$block][$position])
        || isset($stats[$name]['first'][$block])
        || count($row['replay_ms']) !== 40 || $row['valid'] !== 49 || $row['first_confirmation_ms'] <= 0
        || !in_array($name, ['kariri', 'laravel', 'symfony'], true)
    ) {
        throw new RuntimeException('Invalid or duplicate trial row');
    }
    $blocks[$block][$position] = $name;
    $stats[$name]['first'][$block] = $row['first_confirmation_ms'];
    $stats[$name]['listener'][$block] = $row['process_to_listener_ms'];
    $stats[$name]['warm'][$block] = median($row['replay_ms']);
    $stats[$name]['warm_p95'][$block] = percentile($row['replay_ms'], .95);
}
foreach ($blocks as $order) {
    ksort($order);
    $key = implode('/', $order);
    $orderCounts[$key] = ($orderCounts[$key] ?? 0) + 1;
}
if (count($blocks) !== 24 || count($orderCounts) !== 6 || array_unique(array_values($orderCounts)) !== [4]) {
    throw new RuntimeException('Block order balance was not met');
}
foreach ($stats as $name => $result) {
    $summary[$name] = array_map(static fn (float $v): float => round($v, 3), [
        'listener_median_ms' => median($result['listener']),
        'first_median_ms' => median($result['first']),
        'first_p95_ms' => percentile($result['first'], .95),
        'replay_median_of_medians_ms' => median($result['warm']),
        'replay_median_of_p95_ms' => median($result['warm_p95']),
    ]);
}
foreach (['laravel', 'symfony'] as $name) {
    $comparisons[$name] = [
        'first' => pairedRatio($stats['kariri']['first'], $stats[$name]['first']),
        'warm' => pairedRatio($stats['kariri']['warm'], $stats[$name]['warm']),
    ];
}
echo json_encode(['blocks' => count($blocks), 'trials' => count($rows), 'order_counts' => $orderCounts,
    'responses_verified' => 49 * count($rows), 'timings_ms' => $summary, 'kariri_over' => $comparisons],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
