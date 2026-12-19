<?php

declare(strict_types=1);

namespace App\Tests\Auth;

use App\Auth\BookPolicy;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookPolicyTest extends TestCase
{
    /** @param list<string> $roles */
    #[Test]
    #[DataProvider('decisions')]
    public function decidesByRole(array $roles, string $action, bool $granted): void
    {
        $identity = new ClaimsIdentityProvider()->resolve(['sub' => 'ana', 'roles' => $roles], AuthenticationScheme::ApiKey);
        self::assertNotNull($identity);

        $result = new BookPolicy()->evaluate(new AuthorizationContext(identity: $identity, action: $action, resource: ResourceIdentifier::of('book', '7')));

        self::assertSame($granted, $result->isGranted());
    }

    /** @return iterable<string, array{list<string>, string, bool}> */
    public static function decisions(): iterable
    {
        yield 'an editor adds' => [['editor'], 'book.add', true];
        yield 'an editor updates' => [['editor'], 'book.update', true];
        yield 'an editor does not remove' => [['editor'], 'book.remove', false];
        yield 'an admin removes' => [['editor', 'admin'], 'book.remove', true];
        yield 'no role adds nothing' => [[], 'book.add', false];
    }
}
