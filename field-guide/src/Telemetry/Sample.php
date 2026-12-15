<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

final readonly class Sample
{
    public function __construct(public Reading $reading, public bool $hot) {}
}
