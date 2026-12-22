<?php

declare(strict_types=1);

namespace BooksLab\Tests\Support;

use Psr\Clock\ClockInterface;

final class ManualClock implements ClockInterface
{
    private \DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new \DateTimeImmutable();
    }

    #[\Override]
    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $time): void
    {
        $this->now = $this->now->modify($time);
    }
}
