<?php

declare(strict_types=1);

namespace KaririCode\Examples\CheckoutRecovery;

use Closure;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final readonly class Confirmation
{
    public function __construct(
        public string $payment,
        public string $order,
        public int $amount,
        public string $currency,
    ) {}
}

enum Outcome
{
    case Accepted;
    case Replayed;
    case Conflict;
    case InvalidOrder;
    case Retryable;
}

final readonly class Decision
{
    /** @param array<string, mixed>|null $receipt */
    public function __construct(public Outcome $outcome, public ?array $receipt = null) {}
}

final readonly class Checkout
{
    private const MERCHANT = 'shop-fixture';
    private const PROVIDER = 'provider-fixture';
    private const OPERATION = 'confirm-payment';

    /** @param Closure(string): void|null $observe Local test observer; never selected by a request. */
    public function __construct(private PDO $db, private ?Closure $observe = null) {}

    public static function open(string $path, bool $readOnly = false): PDO
    {
        if (!is_file($path)) {
            throw new RuntimeException('Initialize the local database first.');
        }

        $db = new PDO('sqlite:' . $path, options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA busy_timeout = 3000; PRAGMA foreign_keys = ON; PRAGMA synchronous = FULL');
        if ($readOnly) {
            $db->exec('PRAGMA query_only = ON');
        }

        return $db;
    }

    public function apply(Confirmation $confirmation): Decision
    {
        $this->signal('before_begin');

        try {
            $this->db->exec('BEGIN IMMEDIATE');
        } catch (PDOException $error) {
            // SQLite primary error code 5 is SQLITE_BUSY (including extended BUSY codes).
            if (((int) ($error->errorInfo[1] ?? 0) & 0xff) === 5) {
                return new Decision(Outcome::Retryable);
            }
            throw $error;
        }

        try {
            $decision = $this->decide($confirmation);
            if ($decision->outcome === Outcome::Accepted) {
                $this->signal('before_commit');
            }
            $this->db->exec('COMMIT');
        } catch (Throwable $error) {
            $this->db->exec('ROLLBACK');
            throw $error;
        }

        if ($decision->outcome === Outcome::Accepted) {
            $this->signal('after_commit_before_ack');
        }

        return $decision;
    }

    /** @return array<string, mixed>|null */
    public function receiptFor(string $order): ?array
    {
        return $this->one(
            'SELECT * FROM receipts WHERE merchant = ? AND order_id = ?',
            [self::MERCHANT, $order],
        );
    }

    private function decide(Confirmation $confirmation): Decision
    {
        $issued = $this->one(
            'SELECT * FROM receipts WHERE merchant = ? AND provider = ? AND payment = ? AND operation = ?',
            [self::MERCHANT, self::PROVIDER, $confirmation->payment, self::OPERATION],
        );

        if ($issued !== null) {
            return $this->matches($issued, $confirmation)
                ? new Decision(Outcome::Replayed, $issued)
                : new Decision(Outcome::Conflict);
        }

        if ($this->receiptFor($confirmation->order) !== null) {
            return new Decision(Outcome::Conflict);
        }

        $order = $this->one('SELECT * FROM orders WHERE merchant = ? AND id = ?', [self::MERCHANT, $confirmation->order]);
        if ($order === null || $order['state'] !== 'pending' || !$this->matches($order, $confirmation)) {
            return new Decision(Outcome::InvalidOrder);
        }

        $changed = $this->write(
            'UPDATE stock SET available = available - ? WHERE merchant = ? AND sku = ? AND available >= ?',
            [$order['qty'], self::MERCHANT, $order['sku'], $order['qty']],
        );

        return $changed === 1 ? $this->release($confirmation) : new Decision(Outcome::Conflict);
    }

    private function release(Confirmation $confirmation): Decision
    {
        $id = 'rcpt-' . hash('sha256', json_encode(
            [self::MERCHANT, self::PROVIDER, $confirmation->payment, self::OPERATION],
            JSON_THROW_ON_ERROR,
        ));
        $this->write("UPDATE orders SET state = 'paid' WHERE merchant = ? AND id = ?", [self::MERCHANT, $confirmation->order]);
        $this->write(
            'INSERT INTO receipts VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, self::MERCHANT, self::PROVIDER, $confirmation->payment, self::OPERATION, $confirmation->order,
                $confirmation->amount, $confirmation->currency],
        );
        $receipt = $this->receiptFor($confirmation->order) ?? throw new RuntimeException('Missing staged receipt.');
        $this->write(
            'INSERT INTO outbox VALUES (?, ?, ?, ?)',
            ['evt-' . $id, $id, 'order.paid', json_encode($receipt, JSON_THROW_ON_ERROR)],
        );

        return new Decision(Outcome::Accepted, $receipt);
    }

    /** @param array<string, mixed> $row */
    private function matches(array $row, Confirmation $confirmation): bool
    {
        return ($row['order_id'] ?? $row['id']) === $confirmation->order
            && $row['amount_cents'] === $confirmation->amount
            && $row['currency'] === $confirmation->currency;
    }

    /** @param list<mixed> $values @return array<string, mixed>|null */
    private function one(string $sql, array $values): ?array
    {
        $query = $this->db->prepare($sql);
        $query->execute($values);
        $row = $query->fetch();

        return $row === false ? null : $row;
    }

    /** @param list<mixed> $values */
    private function write(string $sql, array $values): int
    {
        $query = $this->db->prepare($sql);
        $query->execute($values);

        return $query->rowCount();
    }

    private function signal(string $phase): void
    {
        if ($this->observe !== null) {
            ($this->observe)($phase);
        }
    }
}
