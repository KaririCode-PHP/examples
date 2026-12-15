<?php

declare(strict_types=1);

namespace FieldGuide\Arfa;

final readonly class Decision
{
    public function __construct(public string $status, public ?int $value = null) {}
}
