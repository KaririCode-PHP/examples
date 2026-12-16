<?php

declare(strict_types=1);

require dirname(__DIR__) . '/catalog.php';
require __DIR__ . '/WalCheckpoint.php';

if (!function_exists('pcntl_signal')) {
    throw new RuntimeException('The CLI checkpoint process requires pcntl.');
}
$config = WalCheckpoint::config() ?? throw new RuntimeException('Set CAPACITY_WAL_MODE=sidecar.');
$lock = fopen($config->database . '.checkpoint.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    throw new RuntimeException('A checkpoint process already owns this database.');
}
$db = $config->connection(true);
$running = true;
pcntl_async_signals(true);
$stop = static function () use (&$running): void { $running = false; };
pcntl_signal(SIGTERM, $stop);
pcntl_signal(SIGINT, $stop);
$pressure = false;
$metrics = ['ticks' => 0, 'pressure_entries' => 0, 'truncate_busy' => 0, 'peak_wal_bytes' => 0, 'checkpoint_peak_ms' => 0.0];
try {
    while ($running) {
        $bytes = $config->walBytes();
        $metrics['peak_wal_bytes'] = max($metrics['peak_wal_bytes'], $bytes);
        if (!$pressure && $bytes >= $config->maxWalBytes) {
            $pressure = true;
            ++$metrics['pressure_entries'];
        }
        if ($pressure) {
            // Close admission before attempting reclamation. A write already in flight can finish.
            $config->heartbeat(false);
        }
        $started = hrtime(true);
        $row = $db->query($pressure ? 'PRAGMA wal_checkpoint(TRUNCATE)' : 'PRAGMA wal_checkpoint(PASSIVE)')
            ->fetch(PDO::FETCH_NUM);
        if (!is_array($row) || count($row) !== 3) {
            throw new RuntimeException('Missing SQLite checkpoint state.');
        }
        $metrics['checkpoint_peak_ms'] = max($metrics['checkpoint_peak_ms'], (hrtime(true) - $started) / 1_000_000);
        ++$metrics['ticks'];
        if ($pressure) {
            if ((int) $row[0] === 0 && $config->walBytes() <= intdiv($config->maxWalBytes, 2)) {
                $pressure = false;
            } else {
                ++$metrics['truncate_busy'];
            }
        }
        $config->heartbeat(!$pressure);
        usleep(50_000);
    }
} finally {
    $config->heartbeat(false);
    echo json_encode($metrics, JSON_THROW_ON_ERROR), PHP_EOL;
    fclose($lock);
}
