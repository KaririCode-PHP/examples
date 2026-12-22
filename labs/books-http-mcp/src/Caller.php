<?php

declare(strict_types=1);

namespace BooksLab;

use KaririCode\Authorization\Exception\AuthenticationRequiredException;
use KaririCode\Contract\Security\Identity;
use KaririCode\Tenancy\ValueObject\TenantId;

/**
 * Who calls, and for which tenant. Both come from the credential that the
 * door checked, and never from what the caller sends.
 */
final readonly class Caller
{
    public const string TENANT_CLAIM = 'tenant_id';

    private function __construct(
        public Identity $identity,
        public TenantId $tenant,
    ) {}

    public static function of(mixed $identity): self
    {
        $tenant = $identity instanceof Identity && !$identity->isAnonymous() ? $identity->claim(self::TENANT_CLAIM) : null;

        return $identity instanceof Identity && is_string($tenant)
            ? new self($identity, TenantId::fromString($tenant))
            : throw AuthenticationRequiredException::forAction('books');
    }

    /** The space of this caller's keys for one action: two tenants, two callers or two actions never share a key. */
    public function scope(string $action): string
    {
        return implode("\0", [$this->tenant->value, $this->identity->subject, $action]);
    }
}
