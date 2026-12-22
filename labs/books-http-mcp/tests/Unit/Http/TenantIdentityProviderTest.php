<?php

declare(strict_types=1);

namespace BooksLab\Tests\Unit\Http;

use BooksLab\Caller;
use BooksLab\Http\TenantIdentityProvider;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TenantIdentityProvider::class)]
final class TenantIdentityProviderTest extends TestCase
{
    #[Test]
    public function theTenantComesFromTheDeploymentAndNotFromTheClaims(): void
    {
        $provider = new TenantIdentityProvider(['ana' => ['key' => 'x', 'roles' => ['editor'], 'tenant' => 'crato']]);

        $identity = $provider->resolve(['sub' => 'ana', 'roles' => ['editor'], Caller::TENANT_CLAIM => 'exu'], AuthenticationScheme::ApiKey);

        self::assertSame(['ana', true, 'crato'], [$identity?->subject, $identity?->hasRole('editor'), $identity?->claim(Caller::TENANT_CLAIM)]);
        self::assertNull($provider->resolve(['sub' => 'bia'], AuthenticationScheme::ApiKey), 'a key that the deployment does not have');
        self::assertNull($provider->resolve([], AuthenticationScheme::ApiKey));
        self::assertNull($provider->resolve(['sub' => 7], AuthenticationScheme::ApiKey));
    }
}
