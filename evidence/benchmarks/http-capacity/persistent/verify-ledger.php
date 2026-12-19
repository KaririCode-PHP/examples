<?php

declare(strict_types=1);

require dirname(__DIR__) . '/catalog.php';
final class LedgerMismatch extends RuntimeException {}

/** Rebuild the schedule independently from k6 and prove the exact durable key/product/quantity set. */
function schedule(string $file, string $phase): array
{
    $data = json_decode(file_get_contents($file) ?: '', true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($data) || ($data['phase'] ?? null) !== $phase
        || !is_string($data['run'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{1,42}$/D', $data['run'])
        || !in_array($data['profile'] ?? null, ['read', 'mixed'], true)
        || !in_array($data['mode'] ?? null, ['trial', 'smoke'], true)
        || !is_int($data['rate'] ?? null) || $data['rate'] < 1 || $data['rate'] > 100000
        || !is_int($data['seconds'] ?? null) || $data['seconds'] < 1 || $data['seconds'] > 3600
        || !is_int($data['vus'] ?? null) || $data['vus'] < 1
        || ($data['mode'] === 'trial' && $data['seconds'] !== ($phase === 'warm' ? 60 : 300))) {
        throw new RuntimeException("Invalid $phase schedule.");
    }
    return $data;
}

try {
    if ($argc !== 4 || !is_file($argv[1])) {
        throw new InvalidArgumentException('Usage: php verify-ledger.php DATABASE WARM.json MEASURE.json');
    }
    $stages = ['warm' => schedule($argv[2], 'warm'), 'measure' => schedule($argv[3], 'measure')];
    foreach (['run', 'rate', 'vus', 'profile', 'mode'] as $field) {
        if ($stages['warm'][$field] !== $stages['measure'][$field]) {
            throw new RuntimeException("Phase mismatch: $field.");
        }
    }
    $db = Catalog::connect($argv[1]);
    if ($db->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
        throw new LedgerMismatch('SQLite quick_check failed.');
    }
    $expected = [];
    $observed = array_fill_keys(array_keys($stages), 0);
    foreach ($stages as $phase => $s) {
        $expected[$phase] = $s['profile'] === 'read' ? 0 : intdiv($s['rate'] * $s['seconds'], 20);
    }
    // Reservation key is the primary key. Counting within the exact membership
    // predicate therefore proves the full expected set without a second in-memory set.
    $prefix = preg_quote($stages['measure']['run'], '/');
    foreach ($db->query('SELECT key, product_id, qty FROM reservations', PDO::FETCH_ASSOC) as $row) {
        if (!preg_match('/^' . $prefix . '-(warm|measure)-(0|[1-9][0-9]{0,8})$/D', $row['key'], $m)) {
            throw new LedgerMismatch('Unexpected reservation key in the ledger.');
        }
        [, $phase, $n] = $m;
        $n = (int) $n;
        $s = $stages[$phase];
        if ($s['profile'] !== 'mixed' || $n >= $s['rate'] * $s['seconds'] || $n % 20 !== 19
            || $row['product_id'] !== 1 + (($n * 7919) % Catalog::PRODUCTS) || $row['qty'] !== 1) {
            throw new LedgerMismatch("Reservation tuple does not match its scheduled operation: $phase/$n.");
        }
        ++$observed[$phase];
    }
    if ($observed !== $expected) {
        throw new LedgerMismatch('Reservation ledger is incomplete.');
    }
    echo json_encode(['expected' => $expected, 'observed' => $observed, 'quick_check' => 'ok'], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (LedgerMismatch $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(2);
}
