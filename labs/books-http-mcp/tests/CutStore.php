<?php

declare(strict_types=1);

namespace BooksLab\Tests;

use KaririCode\Idempotency\Contract\IdempotencyStore;
use KaririCode\Idempotency\ValueObject\Entry;

/** The store of the lab, in a process that dies once the key has its result and before the transaction commits. */
final readonly class CutStore implements IdempotencyStore
{
    public function __construct(private IdempotencyStore $store) {}

    #[\Override]
    public function claim(string $key, Entry $pending, int $lockSeconds): ?Entry
    {
        return $this->store->claim($key, $pending, $lockSeconds);
    }

    #[\Override]
    public function complete(string $key, Entry $completed, int $ttlSeconds): bool
    {
        $this->store->complete($key, $completed, $ttlSeconds);

        return posix_kill(posix_getpid(), SIGKILL);
    }

    #[\Override]
    public function release(string $key, Entry $pending): bool
    {
        return $this->store->release($key, $pending);
    }
}
