<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

use Generator;
use KaririCode\Framework\Core\Flow\{Flow, FlowResult};

final readonly class Stream
{
    public function __construct(private Flow $flow) {}

    /** @return Generator<int, FlowResult> */
    public function consume(iterable $readings): Generator
    {
        $flow = $this->flow;
        foreach ($readings as $reading) {
            $result = $flow->run($reading);
            $flow = $result->next;
            yield $result;
        }
    }
}
