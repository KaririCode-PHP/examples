<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\Contract\Security\Identity;
use KaririCode\Authenticator\Contract\IdentityProvider;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Core\Validator\ApiKeyValidator;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Authenticator\Core\Credential\ApiKeyCredential;
use KaririCode\Configurator\Configuration;

/**
 * The clients of the deployment: the API key, the role and the tenant of each,
 * from config/settings/stock.php. HTTP finds the key in a header, the console in
 * its environment, and a job names the client, whose role is read when it runs.
 */
final readonly class Clients implements IdentityProvider
{
    public const string TENANT_CLAIM = 'tenant_id';

    /** @param array<string, array{role: string, tenant: string}> $clients by id */
    private function __construct(
        public ApiKeyValidator $keys,
        private array $clients,
    ) {}

    public static function fromSettings(Configuration $settings): self
    {
        $keys = $clients = [];

        foreach (array_keys($settings->getArray('stock.clients')) as $id) {
            $client = "stock.clients.{$id}";
            $clients[(string) $id] = ['role' => $settings->getString($client . '.role'), 'tenant' => $settings->getString($client . '.tenant')];
            $keys[(string) $id] = ['key' => $settings->getString($client . '.key')];
        }

        return new self(ApiKeyValidator::fromPlaintext($keys), $clients);
    }

    /** The identity of a key that was accepted, with the role and the tenant of its client. */
    #[\Override]
    public function resolve(array $claims, AuthenticationScheme $scheme): ?Identity
    {
        /** @var mixed $id */
        $id = $claims['sub'] ?? null;
        $client = \is_string($id) ? $this->clients[$id] ?? null : null;

        return $client === null
            ? null
            : new ClaimsIdentityProvider()->resolve(['sub' => $id, 'roles' => [$client['role']], self::TENANT_CLAIM => $client['tenant']], $scheme);
    }

    /** Who has this key: the operator of a command. */
    public function byKey(#[\SensitiveParameter] string $key): Caller
    {
        $found = $this->keys->validate(new ApiKeyCredential($key, source: 'environment'));

        return Caller::of($found->valid ? $this->resolve($found->claims, AuthenticationScheme::ApiKey) : null);
    }

    /** The client that a signed job names. */
    public function byId(string $id): Caller
    {
        return Caller::of($this->resolve(['sub' => $id], AuthenticationScheme::ApiKey));
    }
}
