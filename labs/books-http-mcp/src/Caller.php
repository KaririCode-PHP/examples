<?php

declare(strict_types=1);

namespace BooksLab;

use KaririCode\Authenticator\Core\Identity\Identity as ApiKeyIdentity;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Authorization\Exception\AuthenticationRequiredException;
use KaririCode\Contract\Security\Identity;
use KaririCode\Tenancy\ValueObject\TenantId;

/**
 * Who calls, and for which tenant. Both come from the credential that the
 * door checked, and never from what the caller sends.
 *
 * @phpstan-type Client array{key: string, roles: list<string>, tenant: string}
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
        return $identity instanceof Identity && !$identity->isAnonymous()
            ? new self($identity, self::tenant($identity->claim(self::TENANT_CLAIM)))
            : throw AuthenticationRequiredException::forAction('books');
    }

    private static function tenant(mixed $claim): TenantId
    {
        return is_string($claim) ? TenantId::fromString($claim) : throw AuthenticationRequiredException::forAction('books');
    }

    /**
     * A client of the configuration, for a door that the deployment itself
     * opens: a server over stdio, or a command.
     *
     * @param Client $client
     */
    public static function ofClient(string $id, array $client): self
    {
        return self::of(new ApiKeyIdentity(subject: $id, scheme: AuthenticationScheme::ApiKey, roles: $client['roles'], claims: [self::TENANT_CLAIM => $client['tenant']]));
    }
}
