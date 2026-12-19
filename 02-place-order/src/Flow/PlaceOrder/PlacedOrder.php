<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

/** What PlaceOrder returns: the order with its prices, in cents. */
final readonly class PlacedOrder
{
    public function __construct(
        public string $sku,
        public int $quantity,
        public int $unitPriceCents,
        public int $totalCents,
    ) {
    }
}
