<?php

declare(strict_types=1);

namespace BooksLab\Tests\Unit;

use BooksLab\BookCall;
use BooksLab\Caller;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Serializer\ValueObject\JsonObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BookCall::class)]
final class BookCallTest extends TestCase
{
    private const string CRATO = '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01';

    private const string EXU = 'b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902';

    #[Test]
    public function theScopeSeparatesTenantsAndCallers(): void
    {
        $scopes = [$this->call(self::CRATO, 'ana')->scope(), $this->call(self::EXU, 'ana')->scope(), $this->call(self::CRATO, 'bia')->scope()];

        self::assertSame(self::CRATO . "\0ana\0book.add", $scopes[0]);
        self::assertCount(3, array_unique($scopes));
    }

    #[Test]
    public function theDigestIsOfTheBookAndNotOfTheTextThatCarriedIt(): void
    {
        $digest = $this->call(self::CRATO, 'ana')->digest();

        self::assertSame(hash('sha256', '{"price":2500,"title":"Iracema"}'), $digest);
        self::assertSame($digest, $this->call(self::EXU, 'bia', ['price' => 2500, 'title' => ' iracema '])->digest());
        self::assertNotSame($digest, $this->call(self::CRATO, 'ana', ['title' => 'Iracema', 'price' => 2501])->digest());
        self::assertNotSame($digest, $this->call(self::CRATO, 'ana', ['title' => 'Senhora', 'price' => 2500])->digest());
    }

    /** @param array<string, mixed> $arguments */
    private function call(string $tenant, string $client, array $arguments = ['title' => 'Iracema', 'price' => 2500]): BookCall
    {
        return BookCall::of(
            caller: Caller::ofClient($client, ['key' => 'x', 'roles' => [], 'tenant' => $tenant]),
            key: new IdempotencyKey('8e03978e-40d5-43e8-bc93-6894a57f9324'),
            arguments: new JsonObject($arguments),
        );
    }
}
