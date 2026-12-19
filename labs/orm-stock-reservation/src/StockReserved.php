<?php

declare(strict_types=1);

namespace ReservationLab;

use DateTimeImmutable;
use KaririCode\ORM\Contract\DomainEvent;

final readonly class StockReserved implements DomainEvent
{
    public string $eventType;
    public DateTimeImmutable $occurredAt;

    public function __construct(public string $eventId, public int $quantity)
    {
        $this->eventType = 'stock.reserved';
        $this->occurredAt = new DateTimeImmutable();
    }
}
