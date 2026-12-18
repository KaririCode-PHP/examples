<?php

declare(strict_types=1);

namespace FieldGuide\Commerce;

use FieldGuide\Arfa\Decision;
use KaririCode\Framework\Core\Flow\Flow;

final readonly class Checkout
{
    public function __construct(private Flow $flow) {}

    public function run(array $input): ?Decision
    {
        $result = $this->flow->run($input);

        return $result->isRejected() ? null : $result->run->state->data;
    }
}
