<?php

declare(strict_types=1);

namespace ReservationLab;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\DomainEvent;
use KaririCode\ORM\Contract\TransactionalAggregateRoot;
use LogicException;

#[ORM\Entity(table: 'reservations')]
final class Reservation implements TransactionalAggregateRoot
{
    /** @var list<DomainEvent> */
    private array $events = [];

    public function __construct(
        #[ORM\Id]
        public readonly string $id,
        #[ORM\Column]
        public readonly int $quantity,
    ) {
        $this->events[] = new StockReserved('reservation:' . $id, $quantity);
    }

    public function pendingDomainEvents(): array
    {
        return $this->events;
    }

    public function acknowledgeDomainEvents(array $eventIds): void
    {
        $this->events = array_values(array_filter(
            $this->events,
            static fn (DomainEvent $event): bool => !in_array($event->eventId, $eventIds, true),
        ));
    }

    public function drainDomainEvents(): array
    {
        throw new LogicException('This aggregate acknowledges events only after commit.');
    }
}
