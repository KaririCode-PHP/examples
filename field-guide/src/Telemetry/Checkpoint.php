<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

use FieldGuide\Arfa\Decision;

final readonly class Checkpoint
{
    public function __construct(
        public int $sequence = 0,
        public ?int $temperature = null,
        public bool $hot = false,
    ) {}

    public function decide(Sample $sample): Decision
    {
        $reading = $sample->reading;
        $status = match (true) {
            $reading->sequence < $this->sequence => 'stale',
            $reading->sequence === $this->sequence =>
                $reading->tenthsC === $this->temperature ? 'duplicate' : 'conflict',
            $reading->sequence !== $this->sequence + 1 => 'gap',
            $sample->hot && !$this->hot => 'alert',
            default => 'recorded',
        };
        return new Decision($status, in_array($status, ['alert', 'recorded'], true)
            ? $reading->sequence : $this->sequence);
    }
}
