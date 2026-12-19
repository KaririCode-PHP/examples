<?php

declare(strict_types=1);

require dirname(__DIR__) . '/catalog.php';
require __DIR__ . '/WalCheckpoint.php';

$dbPath = getenv('CAPACITY_DB') ?: '';
$resolved = realpath($dbPath);
if ($resolved === false || !is_file($resolved) || WalCheckpoint::config() !== null) {
    throw new RuntimeException('Writer child requires a seeded local SQLite file and inline checkpointing.');
}
$lock = fopen($resolved . '.checkpoint.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    throw new RuntimeException('This database already has a dedicated owner.');
}
$db = Catalog::connect($resolved);
if ($db->query('PRAGMA journal_mode')->fetchColumn() !== 'wal'
    || (int) $db->query('PRAGMA synchronous')->fetchColumn() !== 2
    || !WalCheckpoint::sqliteSupported((string) $db->query('SELECT sqlite_version()')->fetchColumn())) {
    throw new RuntimeException('Writer experiment requires WAL, synchronous=FULL and SQLite 3.51.3+.');
}
$catalog = new Catalog();
echo '{"ready":true}', PHP_EOL;
fflush(STDOUT);
while (($line = fgets(STDIN, 8194)) !== false) {
    if (strlen($line) > 8193 || !str_ends_with($line, "\n")) {
        throw new RuntimeException('Invalid writer frame.');
    }
    $job = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $key = is_array($job) && is_string($job['key'] ?? null) ? base64_decode($job['key'], true) : false;
    $body = is_array($job) && is_string($job['body'] ?? null) ? base64_decode($job['body'], true) : false;
    if ($key === false || $body === false || !is_int($job['id'] ?? null)) {
        throw new RuntimeException('Invalid writer command.');
    }
    // Keep the exact existing validation, idempotency and transaction. Reply only after it returns.
    [$status, $data] = $catalog->respond($db, 'POST', '/reservations', $key, $body);
    // Deterministic benchmark-only fault injection; no HTTP request can enable it.
    $fault = getenv('CAPACITY_FAULT_AFTER_COMMIT');
    if ($status === 201 && $key === (getenv('CAPACITY_FAULT_KEY') ?: 'fault-commit') && is_string($fault) && str_starts_with($fault, '/')) {
        file_put_contents($fault, (string) getmypid());
        sleep(10);
    }
    echo json_encode(['id' => $job['id'], 'status' => $status, 'data' => $data], JSON_THROW_ON_ERROR), PHP_EOL;
    fflush(STDOUT);
}
