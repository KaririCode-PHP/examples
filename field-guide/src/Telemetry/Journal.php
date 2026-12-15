<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

use FieldGuide\Arfa\Decision;

interface Journal
{
    public function append(string $device, Sample $sample): Decision;
}
