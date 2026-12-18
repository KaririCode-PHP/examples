<?php

declare(strict_types=1);

namespace KaririCode\Examples\Reconciliation;

use Closure;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class Conflict extends RuntimeException {}
final class Retryable extends RuntimeException {}

final readonly class Reconcile
{
    private const CHUNK = 2;

    /** @param Closure(string,int):void|null $observe Tests inject a barrier; it is not part of the CLI. */
    public function __construct(private PDO $db, private ?Closure $observe = null) {}

    public static function connect(string $path): PDO
    {
        if (!is_file($path)) {
            throw new InputRejected('Initialize the fixture database first.');
        }
        $db = new PDO('sqlite:' . $path, options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA busy_timeout = 3000; PRAGMA foreign_keys = ON; PRAGMA synchronous = FULL');

        return $db;
    }

    public function run(string $id, Report $report): array
    {
        if (preg_match('/\A[A-Z0-9-]{1,40}\z/', $id) !== 1) {
            throw new InputRejected('Invalid batch identifier.');
        }
        while ($this->step($id, $report)) {
            // The database, not the loop, owns the durable cursor.
        }

        return $this->summary($id);
    }

    private function step(string $id, Report $report): bool
    {
        $this->signal('before_begin', 0);
        try {
            $this->db->exec('BEGIN IMMEDIATE');
        } catch (PDOException $error) {
            if (((int) ($error->errorInfo[1] ?? 0) & 0xff) === 5) {
                throw new Retryable('Writer busy. Retry the same batch and file.', previous: $error);
            }
            throw $error;
        }
        try {
            $start = $this->checkpoint($id, $report);
            $end = min($start + self::CHUNK, count($report->entries));
            for ($i = $start; $i < $end; ++$i) {
                $this->record($id, $i + 1, $report->entries[$i]);
            }
            if ($end > $start) {
                $this->query('UPDATE batches SET checkpoint = ? WHERE id = ?', [$end, $id]);
                $this->signal('before_commit', $end);
            }
            $this->db->exec('COMMIT');
        } catch (Throwable $error) {
            $this->db->exec('ROLLBACK');
            throw $error;
        }
        if ($end > $start) {
            $this->signal('after_commit', $end);
        }

        return $end < count($report->entries);
    }

    private function checkpoint(string $id, Report $report): int
    {
        $batch = $this->query('SELECT * FROM batches WHERE id = ?', [$id])->fetch();
        if ($batch !== false) {
            if ($batch['digest'] !== $report->digest || $batch['row_count'] !== count($report->entries)) {
                throw new Conflict('Batch ID already belongs to a different file.');
            }

            return $batch['checkpoint'];
        }
        if ($this->query('SELECT id FROM batches WHERE digest = ?', [$report->digest])->fetchColumn() !== false) {
            throw new Conflict('This exact report already has a batch ID.');
        }
        $this->query('INSERT INTO batches (id, digest, row_count) VALUES (?, ?, ?)', [$id, $report->digest, count($report->entries)]);

        return 0;
    }

    private function record(string $id, int $row, Entry $entry): void
    {
        $existing = $this->query('SELECT entry_id, order_ref, gross, fee, net FROM entries WHERE entry_id = ?', [$entry->id])->fetch(PDO::FETCH_NUM);
        if ($existing !== false && $existing !== $entry->values()) {
            throw new Conflict("Entry identity has different terms at record $row.");
        }
        if ($existing === false) {
            $this->query('INSERT INTO entries VALUES (?, ?, ?, ?, ?, ?)', [...$entry->values(), $this->outcome($entry)]);
        }
        $this->query('INSERT INTO batch_rows VALUES (?, ?, ?, ?)', [$id, $row, $entry->id, (int) ($existing === false)]);
    }

    private function outcome(Entry $entry): string
    {
        $expected = $this->query('SELECT amount_minor FROM expected WHERE order_ref = ?', [$entry->order])->fetchColumn();
        if ($expected === false) {
            return 'missing_order';
        }
        if ($expected !== $entry->gross) {
            return 'amount_mismatch';
        }
        $prior = $this->query("SELECT 1 FROM entries WHERE order_ref = ? AND outcome = 'matched'", [$entry->order])->fetchColumn();

        return $prior === false ? 'matched' : 'second_entry_for_order';
    }

    public function summary(string $id): array
    {
        $this->db->beginTransaction();
        try {
            $batch = $this->query('SELECT * FROM batches WHERE id = ?', [$id])->fetch();
            if ($batch === false) {
                throw new InputRejected('Unknown batch.');
            }
            $rows = $this->query(
                'SELECT r.row_no, r.new_entry, e.* FROM batch_rows r JOIN entries e USING (entry_id)
                 WHERE r.batch_id = ? ORDER BY r.row_no',
                [$id],
            )->fetchAll();
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }

        return ['batch' => $batch, 'totals' => self::totals($rows), 'rows' => $rows];
    }

    private static function totals(array $rows): array
    {
        $totals = array_fill_keys(['duplicates', 'unique', 'gross_minor', 'fee_minor', 'net_minor', 'matched_net_minor',
            'review_net_minor', 'review_entries'], 0);
        foreach ($rows as $row) {
            if ($row['new_entry'] === 0) {
                ++$totals['duplicates'];
                continue;
            }
            ++$totals['unique'];
            $totals['gross_minor'] += $row['gross'];
            $totals['fee_minor'] += $row['fee'];
            $totals['net_minor'] += $row['net'];
            if ($row['outcome'] === 'matched') {
                $totals['matched_net_minor'] += $row['net'];
            } else {
                $totals['review_net_minor'] += $row['net'];
                ++$totals['review_entries'];
            }
        }

        return $totals;
    }

    private function query(string $sql, array $parameters): \PDOStatement
    {
        $query = $this->db->prepare($sql);
        $query->execute($parameters);

        return $query;
    }

    private function signal(string $phase, int $rows): void
    {
        if ($this->observe !== null) {
            ($this->observe)($phase, $rows);
        }
    }
}
