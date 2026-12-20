<?php

declare(strict_types=1);

namespace App\Tests\Auth;

use App\Auth\BookPolicy;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Authorization\Enum\Decision;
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
    public function decidesByRole(array $roles, string $action, Decision $decision, ?string $role): void
    {
        $identity = new ClaimsIdentityProvider()->resolve(['sub' => 'ana', 'roles' => $roles], AuthenticationScheme::ApiKey);
        self::assertNotNull($identity);

        $policy = new BookPolicy();
        $context = new AuthorizationContext(identity: $identity, action: $action, resource: ResourceIdentifier::of('book', '7'));
        self::assertTrue($policy->appliesTo($context));
        $result = $policy->evaluate($context);

        self::assertSame($decision, $result->decision);
        self::assertSame('books', $result->policyName);
        self::assertSame($action, $result->action);
        self::assertSame('book', $result->resourceType);
        if ($role !== null) {
            self::assertStringContainsString($role, $result->reason);
            self::assertStringContainsString($action, $result->reason);
        }
    }

    /** @return iterable<string, array{list<string>, string, Decision, ?string}> */
    public static function decisions(): iterable
    {
        yield 'an editor adds' => [['editor'], 'book.add', Decision::Granted, 'editor'];
        yield 'an editor updates' => [['editor'], 'book.update', Decision::Granted, 'editor'];
        yield 'an editor does not remove' => [['editor'], 'book.remove', Decision::Denied, 'admin'];
        yield 'an admin removes' => [['editor', 'admin'], 'book.remove', Decision::Granted, 'admin'];
        yield 'no role adds nothing' => [[], 'book.add', Decision::Denied, 'editor'];
        yield 'other operations have no verdict here' => [['editor'], 'book.list', Decision::Abstain, null];
    }

    #[Test]
    public function itsScopeIsOnlyBookResources(): void
    {
        $identity = new ClaimsIdentityProvider()->resolve(['sub' => 'ana', 'roles' => ['editor']], AuthenticationScheme::ApiKey);
        self::assertNotNull($identity);
        $policy = new BookPolicy();

        self::assertFalse($policy->appliesTo(new AuthorizationContext(identity: $identity, action: 'book.add', resource: ResourceIdentifier::of('subscription', '7'))));
        self::assertFalse($policy->appliesTo(new AuthorizationContext(identity: $identity, action: 'book.add')));
    }
}
