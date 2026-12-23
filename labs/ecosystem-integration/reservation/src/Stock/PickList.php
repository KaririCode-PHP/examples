<?php

declare(strict_types=1);

namespace App\Stock;

use App\Stock\Exception\ResultUnreadableException;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\Queue\Integration\OutboxJob;

/** What the warehouse picks: one line for each reservation, from its event. */
#[Singleton]
final readonly class PickList
{
    public const string CONSUMER = 'pick-list';

    public function __construct(private DatabaseConnection $connection) {}

    /** Runs in the transaction of the inbox. */
    public function add(OutboxJob $event): void
    {
        /** @var mixed $reserved */
        $reserved = json_decode($event->payload, true);

        if (! \is_array($reserved) || ! \is_string($reserved['reservationId'] ?? null) || ! \is_string($reserved['sku'] ?? null) || ! \is_int($reserved['quantity'] ?? null)) {
            throw ResultUnreadableException::ofEvent();
        }

        $this->connection->execute(
            'INSERT INTO pick_list (reservation_id, tenant_id, sku, quantity) VALUES (:reservation, :tenant, :sku, :quantity)',
            ['reservation' => $reserved['reservationId'], 'tenant' => $event->context()['tenant_id'], 'sku' => $reserved['sku'], 'quantity' => $reserved['quantity']],
        );
    }
}
