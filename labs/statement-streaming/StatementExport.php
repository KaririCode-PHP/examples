<?php

declare(strict_types=1);

use KaririCode\DataFlow\Core\Source\CsvSource;

final class ExportCancelled extends RuntimeException
{
    public static function byConsumer(): self
    {
        return new self('The consumer cancelled the export.');
    }
}

final readonly class StatementExport
{
    /**
     * @param Closure(int,int):bool $consumer receives the rows written and read
     * @return array{written:int, read:int}
     */
    public function run(string $input, string $destination, bool $materialize, Closure $consumer): array
    {
        $stage = tempnam(dirname($destination), '.statement-');
        if ($stage === false) {
            throw new RuntimeException('Cannot create the staged statement.');
        }
        $handle = null;
        $written = 0;
        $read = 0;
        try {
            if (dirname($stage) !== dirname($destination)) {
                throw new RuntimeException('Stage and destination must share a directory.');
            }
            $source = new CsvSource($input);
            $source->open();
            $rows = self::rows($source, $read);
            $inputRows = $materialize ? iterator_to_array($rows, false) : $rows;
            $handle = fopen($stage, 'wb');
            if ($handle === false) {
                throw new RuntimeException('Cannot open the staged statement.');
            }
            foreach ($inputRows as $row) {
                if (!$consumer($written, $read)) {
                    throw ExportCancelled::byConsumer();
                }
                $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
                if (fwrite($handle, $line) !== strlen($line)) {
                    throw new RuntimeException('Incomplete staged write.');
                }
                ++$written;
            }
            if (!fflush($handle)) {
                throw new RuntimeException('Cannot flush the staged statement.');
            }
            $closed = fclose($handle);
            $handle = null;
            if (!$closed || !rename($stage, $destination)) {
                throw new RuntimeException('Cannot publish the completed statement.');
            }

            return ['written' => $written, 'read' => $read];
        } finally {
            unset($inputRows, $rows);
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($stage)) {
                unlink($stage);
            }
        }
    }

    /** @return Generator<int,array{id:string, amount_minor:string, memo:string}> */
    private static function rows(CsvSource $source, int &$read): Generator
    {
        try {
            foreach ($source->cursor() as $record) {
                $row = $record->payload();
                if ($record->isDeadLetter() || !is_array($row) || !is_string($row['id'] ?? null)
                    || !is_string($row['amount_minor'] ?? null) || !is_string($row['memo'] ?? null)) {
                    throw new RuntimeException('The statement contains a malformed row.');
                }
                ++$read;

                yield ['id' => $row['id'], 'amount_minor' => $row['amount_minor'], 'memo' => $row['memo']];
            }
        } finally {
            $source->close();
        }
    }
}
