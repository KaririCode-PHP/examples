<?php

declare(strict_types=1);

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php test-verdict.php mixed-summary.json fresh-test-directory\n");
    exit(2);
}
$sample = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$dir = $argv[2];
if (!mkdir($dir)) {
    throw new RuntimeException('The test directory must be new.');
}
$writes = (int) $sample['data']['metrics']['reservation_ack']['values']['count'];
$cases = [
    'baseline' => [true, $writes, null, null, null],
    'extra-arrival-not-sent' => [true, $writes, 'outside_budget', 'count', 1],
    'missing' => [false, $writes, 'attempts', 'count', -1],
    'unsent-not-accounted' => [false, $writes, 'iterations', 'count', 1],
    'extra-http-request' => [false, $writes, 'http_reqs', 'count', 1],
    'write-not-acknowledged' => [false, $writes - 1, 'reservation_ack', 'count', -1],
    'write-not-persisted' => [false, $writes - 1, null, null, null],
    'incorrect-declared-write-count' => [false, $writes - 1, 'expected_writes', 'count', -1],
    'dropped' => [false, $writes, 'dropped_iterations', 'count', 1],
];
foreach ($cases as $name => [$expected, $rows, $metric, $field, $delta]) {
    $s = $sample;
    $m = &$s['data']['metrics'];
    if ($metric !== null) {
        $m[$metric]['values'][$field] = ($m[$metric]['values'][$field] ?? 0) + $delta;
    }
    if ($name === 'incorrect-declared-write-count') {
        --$m['reservation_ack']['values']['count'];
    }
    if ($name === 'extra-arrival-not-sent') {
        ++$m['iterations']['values']['count'];
    }
    unset($m);
    $file = "$dir/$name.json";
    file_put_contents($file, json_encode($s, JSON_THROW_ON_ERROR));
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/verdict.php')
        . ' ' . escapeshellarg($file) . ' 0 ' . escapeshellarg((string) $rows);
    $output = [];
    exec($cmd, $output, $code);
    $actual = json_decode(implode("\n", $output), true, flags: JSON_THROW_ON_ERROR);
    if ($code !== ($expected ? 0 : 1) || $actual['service_gate'] !== $expected) {
        throw new RuntimeException("Unexpected verdict: $name");
    }
}
echo count($cases) . " budget and persistence verdict checks passed\n";
