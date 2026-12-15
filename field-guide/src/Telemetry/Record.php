<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

use FieldGuide\Arfa\Decision;

final readonly class Record
{
    public function __construct(private Journal $journal, private string $device) {}

    public function handle(Sample $sample): Decision
    {
        return $this->journal->append($this->device, $sample);
    }
}
