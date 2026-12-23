<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\DomainEvent;
use KaririCode\ORM\Contract\TransactionalAggregateRoot;

/** Units of one item, set aside for one tenant. Its event goes to the outbox in the same commit. */
#[ORM\Entity(table: 'reservations', rlsEnabled: true)]
final class Reservation implements TransactionalAggregateRoot
{
    /** @var list<DomainEvent> */
    private array $events;

    public function __construct(
        #[ORM\Id]
        public readonly string $id,
        #[ORM\Column(name: 'tenant_id')]
        public readonly string $tenantId,
        #[ORM\Column]
        public readonly string $sku,
        #[ORM\Column]
        public readonly int $quantity,
    ) {
        $this->events = [new StockReserved(tenantId: $tenantId, reservationId: $id, sku: $sku, quantity: $quantity)];
    }

    #[\Override]
    public function pendingDomainEvents(): array
    {
        return $this->events;
    }

    #[\Override]
    public function acknowledgeDomainEvents(array $eventIds): void
    {
        $this->events = array_values(array_filter($this->events, static fn(DomainEvent $event): bool => ! \in_array($event->eventId, $eventIds, true)));
    }

    /** Never asked of a transactional aggregate: its events wait for the commit. */
    #[\Override]
    public function drainDomainEvents(): array
    {
        [$events, $this->events] = [$this->events, []];

        return $events;
    }
}
