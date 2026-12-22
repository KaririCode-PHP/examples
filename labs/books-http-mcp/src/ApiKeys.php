<?php

declare(strict_types=1);

namespace BooksLab;

use BooksLab\Http\TenantIdentityProvider;
use KaririCode\Authenticator\Core\Credential\ApiKeyCredential;
use KaririCode\Authenticator\Core\Validator\ApiKeyValidator;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Contract\Security\Identity;

/**
 * The API keys of the deployment, for both doors. HTTP finds the key in a
 * header of each request, and a server over stdio in its environment. What the
 * key may do is of the moment at both.
 *
 * @phpstan-import-type Client from Caller
 */
final readonly class ApiKeys
{
    public ApiKeyValidator $validator;

    public TenantIdentityProvider $identities;

    /** @param array<string, Client> $clients by the id of their key */
    public function __construct(array $clients)
    {
        $this->validator = ApiKeyValidator::fromPlaintext(array_map(static fn(array $client): array => ['key' => $client['key'], 'roles' => $client['roles']], $clients));
        $this->identities = new TenantIdentityProvider($clients);
    }

    /** Who has this key, with its roles and its tenant, or null. */
    public function identity(#[\SensitiveParameter] string $key): ?Identity
    {
        $found = $this->validator->validate(new ApiKeyCredential($key, source: 'environment'));

        return $found->valid ? $this->identities->resolve($found->claims, AuthenticationScheme::ApiKey) : null;
    }
}
