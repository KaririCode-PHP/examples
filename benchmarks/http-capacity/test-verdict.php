<?php

declare(strict_types=1);

[, $file, $output] = $argv + [1 => '', 2 => ''];
$base = json_decode(file_get_contents($file) ?: '', true, flags: JSON_THROW_ON_ERROR);
if ($base['profile'] !== 'mixed' || $base['mode'] !== 'smoke' || !mkdir($output)) {
    throw new RuntimeException('Use a mixed smoke summary and a new output directory.');
}
$writes = (int) $base['data']['metrics']['reservation_ack']['values']['count'];
$mutations = [
    'dropped-arrival' => ['dropped_iterations', 'count', 1],
    'short-window' => ['attempts', 'count', 1],
    'transport-error' => ['http_req_failed', 'rate', .01],
    'valid-json-but-wrong-data' => ['accepted', 'count', 0],
    'p99-slo' => ['http_req_duration', 'p(99)', 250],
    'missing-iteration' => ['iterations', 'count', 1],
];
function check(string $file, int $writes, int $process, int $expected): void
{
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/verdict.php') . ' '
        . escapeshellarg($file) . " $process $writes", $lines, $status);
    if ($status !== $expected) {
        throw new RuntimeException("Expected status $expected, got $status for $file.");
    }
}
check($file, $writes, 0, 0);
foreach ($mutations as $name => [$metric, $field, $value]) {
    $changed = $base;
    $changed['data']['metrics'][$metric]['values'][$field] = $value;
    $file = $output . '/' . $name . '.json';
    file_put_contents($file, json_encode($changed, JSON_THROW_ON_ERROR));
    check($file, $writes, 0, 1);
    echo "$name rejected\n";
}
check($argv[1], $writes - 1, 0, 1);
echo "acknowledged-write-mismatch rejected\n";
check($argv[1], $writes, 99, 1);
echo "failed-generator-exit rejected\n";
