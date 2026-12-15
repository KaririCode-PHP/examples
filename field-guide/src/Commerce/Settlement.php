<?php

declare(strict_types=1);

namespace FieldGuide\Commerce;

use FieldGuide\Arfa\Decision;

interface Settlement
{
    public function collect(string $buyer, Charge $charge): Decision;
}
