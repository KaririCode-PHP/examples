<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\ORM\Contract\DomainEvent;

/** Units were set aside. It commits with them, in the outbox. */
final readonly class StockReserved implements DomainEvent
{
    public const string TYPE = 'stock.reserved';

    public string $eventId;
    public string $eventType;
    public string $correlationId;
    public \DateTimeImmutable $occurredAt;

    public function __construct(
        public string $tenantId,
        public string $reservationId,
        public string $sku,
        public int $quantity,
    ) {
        $this->eventId = self::TYPE . ':' . $reservationId;
        $this->eventType = self::TYPE;
        $this->correlationId = $reservationId;
        $this->occurredAt = new \DateTimeImmutable();
    }
}
