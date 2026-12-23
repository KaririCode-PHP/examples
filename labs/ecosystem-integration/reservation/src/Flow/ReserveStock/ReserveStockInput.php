<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Validator\Attribute\Validate;

/** What the caller sends, on every edge: clean, and inside the rules. */
final readonly class ReserveStockInput
{
    public function __construct(
        #[Validate('required', 'not_empty', ['length', ['max' => 64]])]
        #[Sanitize('trim', 'upper_case')]
        public string $sku,
        #[Validate('required', ['range', ['min' => 1, 'max' => 100]])]
        public int $quantity,
    ) {}
}
