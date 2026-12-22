<?php

declare(strict_types=1);

namespace BooksLab\Http;

use BooksLab\Caller;
use KaririCode\Authenticator\Contract\IdentityProvider;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Contract\Security\Identity;

/**
 * Adds to the identity of an API key the tenant that the deployment gave that key.
 *
 * @phpstan-import-type Client from Caller
 */
final readonly class TenantIdentityProvider implements IdentityProvider
{
    /** @param array<string, Client> $clients the clients of the deployment, by the id of their key */
    public function __construct(
        private array $clients,
        private IdentityProvider $identities = new ClaimsIdentityProvider(),
    ) {}

    #[\Override]
    public function resolve(array $claims, AuthenticationScheme $scheme): ?Identity
    {
        $client = $this->client($claims['sub'] ?? null);

        return $client === null ? null : $this->identities->resolve([...$claims, Caller::TENANT_CLAIM => $client['tenant']], $scheme);
    }

    /** @return Client|null */
    private function client(mixed $id): ?array
    {
        return is_string($id) ? $this->clients[$id] ?? null : null;
    }
}
