<?php

declare(strict_types=1);

namespace FieldGuide\Commerce;

use FieldGuide\Arfa\Decision;

final readonly class Settle
{
    public function __construct(private Settlement $ledger, private string $buyer) {}

    public function handle(Charge $charge): Decision
    {
        return $this->ledger->collect($this->buyer, $charge);
    }
}
