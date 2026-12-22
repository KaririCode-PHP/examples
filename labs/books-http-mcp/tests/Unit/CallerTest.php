<?php

declare(strict_types=1);

namespace BooksLab\Tests\Unit;

use BooksLab\Caller;
use KaririCode\Authenticator\Core\Identity\AnonymousIdentity;
use KaririCode\Authenticator\Core\Identity\Identity;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Authorization\Exception\AuthenticationRequiredException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Caller::class)]
final class CallerTest extends TestCase
{
    private const string CRATO = '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01';

    #[Test]
    public function aClientIsACallerWithItsRolesAndItsTenant(): void
    {
        $caller = Caller::ofClient('ana', ['key' => 'x', 'roles' => ['editor'], 'tenant' => self::CRATO]);

        self::assertSame(['ana', true, self::CRATO], [$caller->identity->subject, $caller->identity->hasRole('editor'), $caller->tenant->value]);
    }

    /** @return iterable<string, array{mixed}> */
    public static function nobody(): iterable
    {
        yield 'no identity' => [null];
        yield 'an anonymous one' => [new AnonymousIdentity()];
        yield 'one without a tenant' => [new Identity(subject: 'ana', scheme: AuthenticationScheme::ApiKey)];
        yield 'one whose tenant is no text' => [new Identity(subject: 'ana', scheme: AuthenticationScheme::ApiKey, claims: [Caller::TENANT_CLAIM => 7])];
    }

    #[Test]
    #[DataProvider('nobody')]
    public function withoutAnIdentityAndATenantThereIsNoCaller(mixed $identity): void
    {
        $this->expectException(AuthenticationRequiredException::class);

        Caller::of($identity);
    }
}
