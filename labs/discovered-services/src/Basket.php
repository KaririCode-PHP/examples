<?php

declare(strict_types=1);

namespace Lab;

use KaririCode\DependencyInjection\Attribute\Scoped;

/** One per request. */
#[Scoped]
final class Basket
{
    /** @var list<int> */
    public array $cents = [];
}
