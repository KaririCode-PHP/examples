<?php

declare(strict_types=1);

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$expected = [
    'contacts' => 20000,
    'pairs' => 17312117,
    'matches' => 181231,
    'checksum' => 892659851,
    'score_digest' => '856bc18cc125f17b980925dc3fb97296605a69f17f5ab198eb15085a827ea5b2',
];
$modes = ['KaririCode original', 'KaririCode indexed', 'original Go', 'original Rust'];
$groups = [];
if ($argc < 2) {
    fail('Provide at least one results file');
}
foreach (array_slice($argv, 1) as $file) {
    $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
    if (!$lines) {
        fail("Missing or empty results: $file");
    }
    foreach ($lines as $line) {
        $row = json_decode($line, true);
        if (!is_array($row) || !in_array($row['mode'] ?? null, $modes, true)) {
            fail("Invalid result or lane: $file");
        }
        foreach ($expected as $key => $value) {
            if (($row[$key] ?? null) !== $value) {
                fail("Mismatch: $file, {$row['mode']}, $key");
            }
        }
        if (str_starts_with($row['mode'], 'KaririCode') && ($row['queue_success'] ?? false) !== true) {
            fail('Queue failed');
        }
        $seconds = $row['seconds'] ?? null;
        if ((!is_float($seconds) && !is_int($seconds)) || !is_finite($seconds) || $seconds <= 0) {
            fail("Invalid timing: $file");
        }
        $groups[$row['mode']][] = $seconds;
    }
}
foreach ($groups as $mode => $times) {
    sort($times);
    $n = count($times);
    $median = ($times[intdiv($n - 1, 2)] + $times[intdiv($n, 2)]) / 2;
    echo json_encode(['mode' => $mode, 'runs' => $n, 'median_seconds' => $median,
        'min_seconds' => min($times), 'max_seconds' => max($times)]), PHP_EOL;
}
