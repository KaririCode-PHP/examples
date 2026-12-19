<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

/** Prices an order after the preparation layer admits its SKU and quantity. */
final readonly class PlaceOrderFlow
{
    /** Unit prices in cents; the provider admits only these SKUs. */
    private const array PRICES_IN_CENTS = [
        'KC-MUG' => 2500,
        'KC-SHIRT' => 4990,
        'KC-STICKERS' => 900,
    ];

    /** Prices the order: the unit price of the SKU times the quantity. */
    public static function handle(PlaceOrderInput $input): PlacedOrder
    {
        $unitPrice = self::PRICES_IN_CENTS[$input->sku] ?? throw new \LogicException('The registered flow admits only SKUs of the catalog.');

        return new PlacedOrder(sku: $input->sku, quantity: $input->quantity, unitPriceCents: $unitPrice, totalCents: $unitPrice * $input->quantity);
    }

    public static function knowsSku(string $sku): bool
    {
        return isset(self::PRICES_IN_CENTS[$sku]);
    }
}
