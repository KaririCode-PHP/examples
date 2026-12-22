<?php

declare(strict_types=1);

namespace Lab;

use KaririCode\DependencyInjection\Attribute\Singleton;

/** Waits for the network in its constructor, as a client that connects does. */
#[Singleton(id: Rates::class)]
final class RemoteRates implements Rates
{
    public static int $connections = 0;

    public function __construct()
    {
        self::$connections++;
        \Fiber::getCurrent() instanceof \Fiber && \Fiber::suspend();
    }

    public function of(string $currency): int
    {
        return $currency === 'EUR' ? 537 : 100;
    }
}
