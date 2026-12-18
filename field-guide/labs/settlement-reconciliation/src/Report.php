<?php

declare(strict_types=1);

namespace KaririCode\Examples\Reconciliation;

use KaririCode\DataFlow\Core\Source\CsvSource;
use RuntimeException;

final class InputRejected extends RuntimeException {}

final readonly class Entry
{
    public function __construct(
        public string $id,
        public string $order,
        public int $gross,
        public int $fee,
        public int $net,
    ) {}

    /** @return list<string|int> */
    public function values(): array
    {
        return [$this->id, $this->order, $this->gross, $this->fee, $this->net];
    }
}

final readonly class Report
{
    private const LIMIT = 262_144;
    private const HEADER = 'entry_id,order_ref,currency,gross_minor,fee_minor,net_minor';

    /** @param list<Entry> $entries */
    private function __construct(public string $digest, public array $entries) {}

    public static function read(string $path): self
    {
        $bytes = is_file($path) ? @file_get_contents($path, false, null, 0, self::LIMIT + 1) : false;
        if ($bytes === false || strlen($bytes) > self::LIMIT) {
            throw new InputRejected('Input must be a local file of at most 256 KiB.');
        }
        if (rtrim(strtok($bytes, "\n") ?: '', "\r") !== self::HEADER) {
            throw new InputRejected('Unexpected CSV header.');
        }

        // Hash and parse the same captured bytes, not two openings of a mutable input.
        $snapshot = tmpfile();
        if ($snapshot === false) {
            throw new RuntimeException('Cannot create an input snapshot.');
        }
        try {
            if (fwrite($snapshot, $bytes) !== strlen($bytes) || !fflush($snapshot)) {
                throw new RuntimeException('Cannot write the input snapshot.');
            }

            return new self(hash('sha256', $bytes), self::entries(stream_get_meta_data($snapshot)['uri']));
        } finally {
            fclose($snapshot);
        }
    }

    /** @return list<Entry> */
    private static function entries(string $snapshot): array
    {
        $source = new CsvSource($snapshot);
        $source->open();
        try {
            $entries = [];
            foreach ($source->cursor() as $record) {
                if ($record->isDeadLetter()) {
                    throw new InputRejected('Malformed CSV record ' . ($record->index() + 1) . '.');
                }
                $entries[] = self::entry($record->payload(), $record->index() + 1);
                if (count($entries) > 4096) {
                    throw new InputRejected('The fixture accepts at most 4096 records.');
                }
            }
        } finally {
            $source->close();
        }

        return $entries !== [] ? $entries : throw new InputRejected('The report contains no records.');
    }

    /** @param array<string, string> $row */
    private static function entry(array $row, int $number): Entry
    {
        foreach (['entry_id', 'order_ref'] as $key) {
            if (preg_match('/\A[A-Z0-9-]{1,40}\z/', $row[$key]) !== 1) {
                throw new InputRejected("Invalid identifier in record $number.");
            }
        }
        if ($row['currency'] !== 'BRL') {
            throw new InputRejected("Unsupported currency in record $number.");
        }
        [$gross, $fee, $net] = array_map(
            static function (string $value) use ($number): int {
                if (preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/', $value) !== 1) {
                    throw new InputRejected("Invalid integer amount in record $number.");
                }
                return (int) $value;
            },
            [$row['gross_minor'], $row['fee_minor'], $row['net_minor']],
        );
        if ($gross === 0 || $gross - $fee !== $net) {
            throw new InputRejected("Gross, fee and net do not agree in record $number.");
        }

        return new Entry($row['entry_id'], $row['order_ref'], $gross, $fee, $net);
    }
}
