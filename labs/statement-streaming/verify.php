<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/StatementExport.php';

function same(mixed $expected, mixed $observed, string $stage): void
{
    if ($expected !== $observed) {
        throw new RuntimeException('Unexpected result at ' . $stage . ': ' . json_encode($observed, JSON_THROW_ON_ERROR));
    }
}

function originalRow(int $id): array
{
    return ['id' => (string) $id, 'amount_minor' => (string) (1000 + $id), 'memo' => 'Repasse, "edição" ' . $id];
}

function generateFixture(string $path, int $size): string
{
    $handle = fopen($path, 'wb');
    if ($handle === false) {
        throw new RuntimeException('Cannot create the fixture.');
    }
    $proof = hash_init('sha256');
    try {
        if (fputcsv($handle, array_keys(originalRow(1)), escape: '') === false) {
            throw new RuntimeException('Cannot write the fixture header.');
        }
        for ($id = 1; $id <= $size; ++$id) {
            $row = originalRow($id);
            if (fputcsv($handle, $row, escape: '') === false) {
                throw new RuntimeException('Cannot write the fixture row.');
            }
            hash_update($proof, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
        }
    } finally {
        fclose($handle);
    }

    return hash_final($proof);
}

$root = sys_get_temp_dir() . '/kc-statement-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot create the fixture directory.');
}
try {
    $export = new StatementExport();
    $memory = [];
    foreach ([5000, 50000] as $size) {
        $expected = generateFixture($root . '/statement.csv', $size);
        foreach ([false, true] as $materialize) {
            $firstRead = null;
            $policy = $materialize ? 'materialized' : 'streamed';
            $path = $root . '/' . $policy . '.ndjson';
            memory_reset_peak_usage();
            $baseline = memory_get_usage();
            $outcome = $export->run($root . '/statement.csv', $path, $materialize,
                static function (int $written, int $read) use (&$firstRead): bool {
                    $firstRead ??= $read;

                    return true;
                });
            $peak = memory_get_peak_usage() - $baseline;
            same(['written' => $size, 'read' => $size], $outcome, 'complete export');
            same($materialize ? $size : 1, $firstRead, 'first row write boundary');
            same($expected, hash_file('sha256', $path), 'the output must preserve all ordered rows');
            $memory[$size][$policy] = $peak;
            echo json_encode(['rows' => $size, 'policy' => $policy, 'read_at_first_write' => $firstRead,
                'peak_php_bytes_above_baseline' => $peak, 'output_sha256' => $expected], JSON_THROW_ON_ERROR) . PHP_EOL;
        }
    }
    if ($memory[50000]['streamed'] * 4 > $memory[50000]['materialized']) {
        throw new RuntimeException('The large streaming fixture did not retain the expected memory advantage.');
    }

    $destination = $root . '/published.ndjson';
    file_put_contents($destination, "previous complete export\n");
    $lastRead = null;
    try {
        $export->run($root . '/statement.csv', $destination, false,
            static function (int $written, int $read) use ($destination, &$lastRead): bool {
                same("previous complete export\n", file_get_contents($destination), 'no partial publication');
                same($written + 1, $read, 'stream does not pull ahead of the consumer');
                $lastRead = $read;
                if ($written < 37) {
                    usleep(1000); // Controlled slow consumer; not part of the memory comparison.
                    return true;
                }

                return false;
            });
        throw new LogicException('The cancelled run must not return success.');
    } catch (ExportCancelled) {
        same(38, $lastRead, 'stream only pulls one row beyond the cancellation boundary');
        same("previous complete export\n", file_get_contents($destination), 'last complete export retained after cancellation');
        same([], glob($root . '/.statement-*'), 'staging file cleaned after cancellation');
    }
    file_put_contents($root . '/broken.csv', "id,amount_minor,memo\n1,100,good\n2,200\n");
    try {
        $export->run($root . '/broken.csv', $destination, false, static fn (): bool => true);
        throw new LogicException('The malformed file must not return success.');
    } catch (RuntimeException $error) {
        same('The statement contains a malformed row.', $error->getMessage(), 'malformed record refused');
        same("previous complete export\n", file_get_contents($destination), 'last complete export retained after malformed row');
        same([], glob($root . '/.statement-*'), 'staging file cleaned after malformed row');
    }
    echo json_encode(['cancelled_after_writing' => 37, 'rows_pulled' => $lastRead, 'previous_export_preserved' => true,
        'malformed_row_published' => false], JSON_THROW_ON_ERROR) . PHP_EOL;
} finally {
    foreach ([...glob($root . '/*'), ...glob($root . '/.statement-*')] as $file) {
        unlink($file);
    }
    rmdir($root);
}
