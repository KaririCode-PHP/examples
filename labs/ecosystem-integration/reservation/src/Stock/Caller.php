<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\Contract\Security\Identity;
use KaririCode\Authorization\Exception\AuthenticationRequiredException;
use KaririCode\Tenancy\ValueObject\TenantId;

/** Who asks, and for which tenant. Both come from the credential, never from what the caller sends. */
final readonly class Caller
{
    private function __construct(
        public Identity $identity,
        public TenantId $tenant,
    ) {}

    /** @throws AuthenticationRequiredException for an identity that no client of the deployment has */
    public static function of(mixed $identity): self
    {
        /** @var mixed $tenant */
        $tenant = $identity instanceof Identity && ! $identity->isAnonymous() ? $identity->claim(Clients::TENANT_CLAIM) : null;

        return $identity instanceof Identity && \is_string($tenant)
            ? new self($identity, TenantId::fromString($tenant))
            : throw AuthenticationRequiredException::forAction('stock');
    }
}
