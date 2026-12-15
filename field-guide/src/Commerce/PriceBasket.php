<?php

declare(strict_types=1);

namespace FieldGuide\Commerce;

final readonly class PriceBasket
{
    /** @param array<string, int> $catalog Trusted prices in BRL cents. */
    public function __construct(private array $catalog)
    {
        foreach ($catalog as $price) {
            if (!is_int($price) || $price < 1 || $price > 1_000_000) {
                throw new \InvalidArgumentException('Invalid catalog price');
            }
        }
    }

    public function handle(Basket $basket): Charge
    {
        $price = $this->catalog[$basket->sku] ?? null;
        return new Charge($basket, $price === null ? null : $price * $basket->units);
    }
}
