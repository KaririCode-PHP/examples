<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\Queue\Contract\Job;

final readonly class ReserveJob implements Job
{
    public function __construct(public string $sku) {}
}
