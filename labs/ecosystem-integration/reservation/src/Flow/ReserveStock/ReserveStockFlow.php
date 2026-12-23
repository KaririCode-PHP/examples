<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Database;
use App\Stock\Exception\KeyRefusedException;
use App\Stock\Exception\ResultUnreadableException;
use App\Stock\Exception\SoldOutException;
use App\Stock\Exception\UnknownItemException;
use App\Stock\Reservation;
use App\Stock\StockPolicy;
use KaririCode\Authorization\Contract\Authorizer;
use KaririCode\Authorization\Exception\AccessDeniedException;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Enum\Outcome;
use KaririCode\Idempotency\ValueObject\Claim;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\ORM\Session;

/**
 * Reserves units of an item, once for each key. HTTP, the console and the queue
 * run these two stages, and none of them has a rule of its own.
 */
#[Singleton]
final readonly class ReserveStockFlow
{
    public function __construct(
        private Authorizer $authorizer,
        private Session $session,
        private DatabaseConnection $connection,
        private Database $database,
    ) {}

    /** On every call, and on every repeated one: the role may have changed. */
    public function authorize(ReserveStockCall $call): ReserveStockCall
    {
        return $this->authorizer->can($call->caller->identity, StockPolicy::RESERVE, ResourceIdentifier::classLevel(StockPolicy::RESOURCE))
            ? $call
            : throw AccessDeniedException::forAction(StockPolicy::RESERVE);
    }

    /** One transaction, for the tenant of the caller: the key, the units, the reservation and its event, or none of them. */
    public function reserve(ReserveStockCall $call): ReservationMade
    {
        return $this->session->forTenant(
            static fn(): string => $call->caller->tenant->value,
            fn(Session $session): ReservationMade => $session->retryTransaction(fn(Session $session): ReservationMade => $this->once($session, $call)),
        );
    }

    /** The database holds the key until the transaction ends, so a repeated request waits here for the first one. */
    private function once(Session $session, ReserveStockCall $call): ReservationMade
    {
        $idempotency = $this->database->idempotency();
        $claim = $idempotency->begin(key: $call->key, fingerprint: $call->fingerprint(), scope: $call->scope());

        return match ($claim->outcome) {
            Outcome::Acquired => $this->set($session, $call, $idempotency, $claim),
            Outcome::Replayed => ReservationMade::fromJson((string) $claim->payload),
            Outcome::Mismatched => throw KeyRefusedException::ofAnotherReservation(),
            Outcome::Outstanding, Outcome::Expired, Outcome::Interrupted => throw KeyRefusedException::withoutResult(),
        };
    }

    private function set(Session $session, ReserveStockCall $call, Idempotency $idempotency, Claim $claim): ReservationMade
    {
        $this->take($call->caller->tenant->value, $call->input);
        $made = new ReservationMade(id: bin2hex(random_bytes(16)), sku: $call->input->sku, quantity: $call->input->quantity);
        $session->persist(new Reservation(id: $made->id, tenantId: $call->caller->tenant->value, sku: $made->sku, quantity: $made->quantity));
        $session->flush();

        return $idempotency->complete($claim, $made->toJson()) ? $made : throw ResultUnreadableException::keyLost();
    }

    /** One statement checks and takes the units, so two reservations never take the same one. */
    private function take(string $tenant, ReserveStockInput $input): void
    {
        $item = ['tenant' => $tenant, 'sku' => $input->sku];
        $taken = $this->connection->execute(
            'UPDATE stock_items SET available = available - :quantity WHERE tenant_id = :tenant AND sku = :sku AND available >= :needed',
            [...$item, 'quantity' => $input->quantity, 'needed' => $input->quantity],
        );

        if ($taken === 1) {
            return;
        }

        throw $this->connection->fetchOne('SELECT sku FROM stock_items WHERE tenant_id = :tenant AND sku = :sku', $item) === null
            ? UnknownItemException::ofTenant()
            : SoldOutException::item();
    }
}
