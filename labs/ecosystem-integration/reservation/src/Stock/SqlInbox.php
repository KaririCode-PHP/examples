<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\ORM\Session;
use KaririCode\Queue\Contract\Inbox;
use KaririCode\Queue\ValueObject\InboxKey;

/** A queue delivers at least once. The message and its effect commit together here, so the effect happens once. */
#[Singleton]
final readonly class SqlInbox implements Inbox
{
    public function __construct(
        private Session $session,
        private DatabaseConnection $connection,
    ) {}

    #[\Override]
    public function once(InboxKey $key, \Closure $effect): bool
    {
        return $this->session->forTenant(
            static fn(): string => $key->tenantId,
            fn(Session $session): bool => $session->retryTransaction(fn(): bool => $this->isNew($key) && self::ran($effect)),
        );
    }

    private function isNew(InboxKey $key): bool
    {
        return $this->connection->execute(
            'INSERT INTO inbox (tenant_id, consumer, operation, business_id) VALUES (:tenant, :consumer, :operation, :business) ON CONFLICT DO NOTHING',
            ['tenant' => $key->tenantId, 'consumer' => $key->consumer, 'operation' => $key->operation, 'business' => $key->businessId],
        ) === 1;
    }

    /** @param \Closure(): void $effect */
    private static function ran(\Closure $effect): bool
    {
        $effect();

        return true;
    }
}
