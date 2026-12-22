<?php

declare(strict_types=1);

namespace Lab;

use KaririCode\DependencyInjection\Attribute\Transient;

#[Transient]
final readonly class Checkout
{
    public function __construct(
        public Basket $basket,
        public Rates $rates,
        public Ledger $ledger,
    ) {}
}
