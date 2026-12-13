<?php

declare(strict_types=1);

use KaririCode\Contract\Processor\Processor;
use KaririCode\DataFlow\Source\CsvSource;
use KaririCode\ProcessorPipeline\{ProcessorBuilder, ProcessorRegistry};

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/../../transports/QuoteRules.php';

final class CsvQuote implements Processor
{
    public function process(mixed $input): mixed
    {
        if (!is_string($input['quantity'] ?? null) || !preg_match('/^[0-9]{1,3}$/D', $input['quantity'])) {
            return null;
        }
        $input['quantity'] = (int) $input['quantity'];
        return QuoteRules::valid($input) ? QuoteRules::price($input) : null;
    }
}

function importQuotes(string $file, PDO $db, ?Closure $afterWrite = null): array
{
    // Snapshot a narrow CSV dialect on disk. Reject multiline or unbounded records before parsing.
    $snapshot = tmpfile();
    $input = fopen($file, 'rb');
    $hash = hash_init('sha256');
    $lines = 0;
    while (($line = fgets($input, 4098)) !== false) {
        if (strlen($line) > 4096 || str_contains($line, '"') || trim($line) === ''
            || ($lines === 0 && rtrim($line, "\r\n") !== 'sku,quantity')) {
            throw new InvalidArgumentException('Unsupported CSV');
        }
        ++$lines;
        hash_update($hash, $line);
        if (fwrite($snapshot, $line) !== strlen($line)) {
            throw new RuntimeException('Incomplete snapshot');
        }
    }
    if (!feof($input) || !$lines || !fflush($snapshot)) {
        throw new RuntimeException('Incomplete input');
    }
    fclose($input);
    $id = hash_final($hash);
    $source = new CsvSource(stream_get_meta_data($snapshot)['uri']);
    $registry = new ProcessorRegistry();
    $registry->register('import', 'quote', new CsvQuote());
    $pipeline = (new ProcessorBuilder($registry))->buildPipeline('import', ['quote']);
    $db->exec('CREATE TABLE IF NOT EXISTS results (
        file_id TEXT, row_id INTEGER, total INTEGER, PRIMARY KEY(file_id,row_id))');
    $query = $db->prepare('SELECT coalesce(max(row_id),-1) FROM results WHERE file_id=?');
    $query->execute([$id]);
    $last = $query->fetchColumn();
    $query->closeCursor();
    $write = $db->prepare('INSERT INTO results VALUES(?,?,?) ON CONFLICT(file_id,row_id) DO NOTHING');
    $count = $pending = 0;
    $source->open();
    try {
        foreach ($source->cursor() as $record) {
            if ($record->index() <= $last) {
                continue;
            }
            if (!$pending) {
                $db->beginTransaction();
            }
            $quote = $record->isDeadLetter() ? null : $pipeline->process($record->payload());
            $write->execute([$id, $record->index(), $quote['totalCentavos'] ?? null]);
            $count += $write->rowCount();
            $afterWrite?->__invoke($count);
            if (++$pending === 100) {
                $db->commit();
                $pending = 0;
            }
        }
        if ($pending) {
            $db->commit();
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $source->close();
        fclose($snapshot);
    }
    return ['written'=>$count, 'peak'=>memory_get_peak_usage(true)];
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    echo json_encode(importQuotes($argv[1], new PDO('sqlite:' . $argv[2]))), PHP_EOL;
}
