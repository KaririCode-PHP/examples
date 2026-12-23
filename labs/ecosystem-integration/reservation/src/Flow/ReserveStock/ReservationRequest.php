<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Caller;

/** What an edge reads: who asks, under which key, and what it sent. Only the caller is checked. */
final readonly class ReservationRequest
{
    /** @param array<array-key, mixed> $payload */
    public function __construct(
        public Caller $caller,
        public string $key,
        public array $payload,
    ) {}
}
