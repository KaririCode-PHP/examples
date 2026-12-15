<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

final readonly class Classify
{
    public function __construct(private int $threshold) {}

    public function handle(Reading $reading): Sample
    {
        return new Sample($reading, $reading->tenthsC >= $this->threshold);
    }
}
