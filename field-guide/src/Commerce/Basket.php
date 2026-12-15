<?php

declare(strict_types=1);

namespace FieldGuide\Commerce;

use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Validator\Attribute\Validate;

final readonly class Basket
{
    public function __construct(
        #[Validate('required', ['pattern', ['pattern'=>'/\A[a-z0-9-]{1,40}\z/']])]
        public string $request,
        #[Sanitize('trim', 'upper_case')]
        #[Validate('required', ['pattern', ['pattern'=>'/\A[A-Z0-9-]{1,32}\z/']])]
        public string $sku,
        #[Validate(['range', ['min'=>1, 'max'=>100]])]
        public int $units,
    ) {}
}
