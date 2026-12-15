<?php

declare(strict_types=1);

namespace FieldGuide\Commerce;

final readonly class Charge
{
    public function __construct(public Basket $basket, public ?int $cents) {}
}
