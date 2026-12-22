<?php

declare(strict_types=1);

namespace BooksLab;

use BooksLab\Exception\OperationRefusedException;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Enum\Outcome;
use KaririCode\Idempotency\ValueObject\Claim;

/**
 * Settles a call that was cut off, once somebody knows what happened to it. It
 * takes the call and nothing that the first process had in memory, so it works
 * from any process and after any restart. No request reaches it, and no time
 * does its work: AddBook only says that the outcome is unknown.
 */
final readonly class Reconciliation
{
    public function __construct(private Idempotency $idempotency) {}

    /**
     * The call ran. The next one like it gets this book.
     *
     * @throws OperationRefusedException when no such call was cut off, or another process settled it first
     */
    public function ran(BookCall $call, BookAdded $book): void
    {
        if (!$this->idempotency->complete($this->cutOff($call), $book->toJson())) {
            throw OperationRefusedException::nothingToSettle();
        }
    }

    /**
     * The call did not run, and will not: its process is gone. The next one
     * like it runs.
     *
     * @throws OperationRefusedException when no such call was cut off, or another process settled it first
     */
    public function didNotRun(BookCall $call): void
    {
        if (!$this->idempotency->abandon($this->cutOff($call))) {
            throw OperationRefusedException::nothingToSettle();
        }
    }

    private function cutOff(BookCall $call): Claim
    {
        $claim = $this->idempotency->recover(key: $call->key, fingerprint: $call->digest(), scope: $call->scope());

        return $claim?->outcome === Outcome::Interrupted ? $claim : throw OperationRefusedException::nothingToSettle();
    }
}
