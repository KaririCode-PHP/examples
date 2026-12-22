<?php

declare(strict_types=1);

namespace Lab;

/** Bound by the application, not by an attribute: it needs a value that only the application has. */
final readonly class Ledger
{
    public function __construct(public string $path) {}
}
