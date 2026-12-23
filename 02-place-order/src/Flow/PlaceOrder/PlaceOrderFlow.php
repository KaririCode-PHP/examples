<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use LogicException;

/** The business stage of PlaceOrder: the catalog and the price; every transport uses this rule. */
final readonly class PlaceOrderFlow
{
    /** Unit prices in cents. */
    private const array CATALOG = [
        'KC-MUG' => 2500,
        'KC-SHIRT' => 4990,
        'KC-STICKERS' => 900,
    ];

    /** Prices the order: the unit price of the SKU times the quantity. */
    public static function handle(PlaceOrderInput $input): PlacedOrder
    {
        $unitPrice = self::CATALOG[$input->sku] ?? throw new LogicException('PlaceOrderFlowProvider lets only the SKUs of the catalog through.');

        return new PlacedOrder(
            sku: $input->sku,
            quantity: $input->quantity,
            unitPriceCents: $unitPrice,
            totalCents: $unitPrice * $input->quantity,
        );
    }

    public static function sells(string $sku): bool
    {
        return isset(self::CATALOG[$sku]);
    }
}
