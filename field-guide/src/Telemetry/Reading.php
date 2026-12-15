<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

use KaririCode\Validator\Attribute\Validate;

final readonly class Reading
{
    public function __construct(
        #[Validate(['range', ['min'=>1, 'max'=>2_147_483_647]])]
        public int $sequence,
        #[Validate(['range', ['min'=>-500, 'max'=>1500]])]
        public int $tenthsC,
    ) {}
}
