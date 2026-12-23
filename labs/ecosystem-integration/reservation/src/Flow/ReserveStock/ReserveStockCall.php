<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Caller;
use App\Stock\StockPolicy;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;

/** The state of the flow: a reservation that may be tried. */
final readonly class ReserveStockCall
{
    public function __construct(
        public Caller $caller,
        public IdempotencyKey $key,
        public ReserveStockInput $input,
    ) {}

    /** The space of the key: two tenants, or two callers, never share one. */
    public function scope(): string
    {
        return implode("\0", [$this->caller->tenant->value, $this->caller->identity->subject, StockPolicy::RESERVE]);
    }

    /** The same for the same reservation, whichever edge it came through. */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->input->sku, $this->input->quantity], JSON_THROW_ON_ERROR));
    }
}
