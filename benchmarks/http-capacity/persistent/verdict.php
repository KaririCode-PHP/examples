<?php

declare(strict_types=1);

[, $file, $exit, $newReservations] = $argv + [1 => '', 2 => '', 3 => ''];
try {
    $s = json_decode(file_get_contents($file) ?: '', true, flags: JSON_THROW_ON_ERROR);
    $m = $s['data']['metrics'];
    $required = fn (string $metric, string $field): float => is_numeric($m[$metric]['values'][$field] ?? null)
        ? (float) $m[$metric]['values'][$field] : throw new RuntimeException("missing metric $metric.$field");
    if (!is_int($s['rate'] ?? null) || $s['rate'] < 1 || $s['rate'] > 100000 || !is_int($s['seconds'] ?? null)
        || $s['seconds'] < 1 || $s['seconds'] > 3600 || !in_array($s['profile'] ?? null, ['read', 'mixed'], true)) {
        throw new RuntimeException('Invalid arrival-rate schedule.');
    }
    $n = $s['rate'] * $s['seconds'];
    $outside = $required('outside_budget', 'count');
    $attempted = $required('attempts', 'count');
    $accepted = $required('accepted', 'count');
    $writes = $required('reservation_ack', 'count');
    $expectedWrites = $required('expected_writes', 'count');
    $drops = isset($m['dropped_iterations']) ? $required('dropped_iterations', 'count') : 0.0;
    $errors = $required('http_req_failed', 'rate');
    $p95 = $required('http_req_duration', 'p(95)');
    $p99 = $required('http_req_duration', 'p(99)');
    $gate = $exit === '0' && ctype_digit($newReservations) && $drops === 0.0 && $attempted === (float) $n
        && $required('http_reqs', 'count') === $attempted && $required('iterations', 'count') === $attempted + $outside
        && $accepted <= $attempted && $accepted / $attempted > 0.99 && $errors >= 0 && $errors < 0.01
        && $p95 >= 0 && $p95 <= $p99 && $p95 < 100 && $p99 < 250 && $writes === $expectedWrites
        && $expectedWrites === (float) ($s['profile'] === 'mixed' ? intdiv($n, 20) : 0)
        && (float) $newReservations === $writes;
    echo json_encode([
        'mode' => $s['mode'], 'phase' => $s['phase'], 'profile' => $s['profile'], 'run' => $s['run'],
        'rate_requested' => $s['rate'], 'accepted_per_sec' => $accepted / $s['seconds'],
        "attempts_planned" => $n, "attempts_observed" => $attempted,
        "scheduler_iterations_not_sent" => $outside,
        'valid_responses' => $accepted, 'dropped' => $drops, 'http_error_rate' => $errors,
        'p95_ms' => $p95, 'p99_ms' => $p99, 'writes_acknowledged' => $writes,
        'service_gate' => $gate, 'publishable' => false,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($gate ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(2);
}
