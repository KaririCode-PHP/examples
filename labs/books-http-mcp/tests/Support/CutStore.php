<?php

declare(strict_types=1);

namespace BooksLab\Tests\Support;

use KaririCode\Idempotency\Contract\IdempotencyStore;
use KaririCode\Idempotency\ValueObject\Entry;

/** The store of the lab with another end for complete(), which is the last step before the commit. */
final readonly class CutStore implements IdempotencyStore
{
    /** @param \Closure(): bool $instead what happens once the result is written under the key */
    public function __construct(
        private IdempotencyStore $store,
        private \Closure $instead,
    ) {}

    #[\Override]
    public function claim(string $key, Entry $pending, int $lockSeconds): ?Entry
    {
        return $this->store->claim(key: $key, pending: $pending, lockSeconds: $lockSeconds);
    }

    #[\Override]
    public function complete(string $key, Entry $completed, int $ttlSeconds): bool
    {
        $this->store->complete(key: $key, completed: $completed, ttlSeconds: $ttlSeconds);

        return ($this->instead)();
    }

    #[\Override]
    public function release(string $key, Entry $pending): bool
    {
        return $this->store->release($key, $pending);
    }
}
