<?php

declare(strict_types=1);

namespace Lab;

/** What the shop asks for; which class answers is declared on the class. */
interface Rates
{
    public function of(string $currency): int;
}
