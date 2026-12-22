<?php

declare(strict_types=1);

namespace Lab;

use KaririCode\DependencyInjection\Attribute\Decorator;

#[Decorator(Rates::class)]
final readonly class RoundedRates implements Rates
{
    public function __construct(public Rates $inner) {}

    public function of(string $currency): int
    {
        return intdiv($this->inner->of($currency) + 5, 10) * 10;
    }
}
