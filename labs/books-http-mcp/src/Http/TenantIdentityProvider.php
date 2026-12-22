<?php

declare(strict_types=1);

namespace BooksLab\Http;

use BooksLab\Caller;
use KaririCode\Authenticator\Contract\IdentityProvider;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Contract\Security\Identity;

/** Adds to the identity of an API key the tenant that the deployment gave that key. */
final readonly class TenantIdentityProvider implements IdentityProvider
{
    /** @param array<string, string> $tenants the tenant of each key, by the id of the key */
    public function __construct(
        private array $tenants,
        private IdentityProvider $identities = new ClaimsIdentityProvider(),
    ) {}

    #[\Override]
    public function resolve(array $claims, AuthenticationScheme $scheme): ?Identity
    {
        $id = $claims['sub'] ?? null;
        $tenant = is_string($id) ? $this->tenants[$id] ?? null : null;

        return $tenant === null ? null : $this->identities->resolve([...$claims, Caller::TENANT_CLAIM => $tenant], $scheme);
    }
}
