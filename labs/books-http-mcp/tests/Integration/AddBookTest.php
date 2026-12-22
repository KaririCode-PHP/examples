<?php

declare(strict_types=1);

namespace BooksLab\Tests\Integration;

use BooksLab\AddBook;
use BooksLab\Application;
use BooksLab\BookAdded;
use BooksLab\BookRecord;
use BooksLab\Books;
use BooksLab\Database;
use BooksLab\Exception\InvalidArgumentsException;
use BooksLab\Exception\OperationBrokenException;
use BooksLab\Exception\OperationRefusedException;
use BooksLab\TenantSession;
use BooksLab\Tests\Support\CutStore;
use BooksLab\Tests\Support\ManualClock;
use BooksLab\Tests\Support\UsesLab;
use KaririCode\Authorization\Exception\AccessDeniedException;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Idempotency\ValueObject\Claim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddBook::class)]
#[CoversClass(Application::class)]
#[CoversClass(BookRecord::class)]
#[CoversClass(Books::class)]
#[CoversClass(Database::class)]
#[CoversClass(TenantSession::class)]
final class AddBookTest extends TestCase
{
    use UsesLab;

    #[Test]
    public function aBookIsAddedOnceForEachKey(): void
    {
        $first = $this->add();

        self::assertEquals(new BookAdded(id: 1, title: 'Iracema', price: 2500), $first);
        self::assertEquals($first, $this->add(' {"price":2500,"title":"Iracema"} '), 'the same call, with its JSON written another way');
        self::assertSame([1, 1], $this->stored());
        self::assertSame(2, $this->add(key: 'another-key-00001')->id, 'another key is another intention');
        self::assertSame([2, 2], $this->stored());
    }

    #[Test]
    public function theSameKeyWithAnotherBookIsRefused(): void
    {
        $this->add();
        $this->assertRefused(OperationRefusedException::keyOfAnotherCall(), fn() => $this->add('{"title": "Iracema", "price": 9900}'));
        $this->assertRefused(OperationRefusedException::keyOfAnotherCall(), fn() => $this->add('{"title": "Senhora", "price": 2500}'));
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function eachTenantAndEachCallerHasItsOwnKeysAndEachTenantItsOwnBooks(): void
    {
        $application = $this->application();

        foreach (['crato-editor', 'exu-editor', 'crato-second'] as $client) {
            $this->add('{"title": "' . $client . '", "price": 1}', client: $client, on: $application);
        }

        $titles = static fn(string $client): array => array_column($application->books->of(self::caller($client)), 'title');
        self::assertSame([['Crato-Editor', 'Crato-Second'], ['Exu-Editor']], [$titles('crato-reader'), $titles('exu-editor')], 'one process served both tenants');
        self::assertSame([3, 3], $this->stored());
    }

    #[Test]
    public function whoMayNotAddOrLostTheRightGetsNothingAndNoStoredResult(): void
    {
        $this->add();
        $revoked = [...self::clients(), 'crato-editor' => [...self::clients()['crato-editor'], 'roles' => []]];

        foreach ([\BooksLab\Caller::ofClient('crato-editor', $revoked['crato-editor']), self::caller('crato-reader')] as $caller) {
            try {
                ($this->application()->addBook)($caller, self::call()->key, self::arguments('{"no": "such field"}'));
                self::fail('the caller may not add books');
            } catch (AccessDeniedException) {
                self::assertSame([1, 1], $this->stored(), 'authority is decided before the arguments are read');
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function argumentsThatDoNotFit(): iterable
    {
        yield 'a price written as text' => ['{"title": "Iracema", "price": "2500"}'];
        yield 'a misspelled name' => ['{"title": "Iracema", "price": 2500, "prize": 1}'];
        yield 'a tenant that the caller wrote' => ['{"title": "Iracema", "price": 2500, "tenant_id": "b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902"}'];
        yield 'nothing' => ['{}'];
    }

    #[Test]
    #[DataProvider('argumentsThatDoNotFit')]
    public function argumentsThatDoNotFitStoreNothing(string $json): void
    {
        try {
            $this->add($json);
            self::fail('the arguments do not fit');
        } catch (InvalidArgumentsException) {
            self::assertSame([0, 0], $this->stored());
        }
    }

    #[Test]
    public function timeEndsTheResultAndNeverTheKey(): void
    {
        $clock = new ManualClock();
        $application = $this->application($this->at($clock));
        $first = $this->add(on: $application);

        $clock->advance('+86399 seconds');
        self::assertEquals($first, $this->add(on: $application), 'the last second of a day');

        foreach (['+1 second', '+10 years'] as $time) {
            $clock->advance($time);
            $this->assertRefused(OperationRefusedException::alreadyRan(), fn() => $this->add(on: $application));
        }

        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function aCallWithoutAResultIsFirstRunningAndThenUnknown(): void
    {
        $clock = new ManualClock();
        $store = $this->at($clock);
        $call = self::call();
        $store->transactional(static fn(): Claim => new Idempotency($store, lockSeconds: 60)->begin(key: $call->key, fingerprint: $call->digest(), scope: $call->scope()));

        $clock->advance('+59 seconds');
        $this->assertRefused(OperationRefusedException::stillRunning(), fn() => $this->add(on: $this->application($store)));

        foreach (['+1 second', '+10 years'] as $time) {
            $clock->advance($time);
            $this->assertRefused(OperationRefusedException::outcomeUnknown(), fn() => $this->add(on: $this->application($store)));
        }

        self::assertSame([0, 1], $this->stored(), 'no time runs it, and none frees its key');
    }

    #[Test]
    public function aBookWhoseKeyIsLostIsRolledBackWithIt(): void
    {
        $lost = $this->application(new CutStore(new PdoStore($this->pdo), static fn(): bool => false));

        try {
            $this->add(on: $lost);
            self::fail('the book was written without its result');
        } catch (OperationBrokenException $broken) {
            self::assertSame(OperationBrokenException::keyLost()->getMessage(), $broken->getMessage());
        }

        self::assertSame([[0, 0], false], [$this->stored(), $this->pdo->inTransaction()]);
        self::assertSame('Iracema', $this->add()->title, 'and the same call runs for the first time');
        self::assertSame([1, 1], $this->stored());
    }

    /** @param \Closure(): mixed $call */
    private function assertRefused(OperationRefusedException $expected, \Closure $call): void
    {
        try {
            $call();
            self::fail($expected->clientMessage());
        } catch (OperationRefusedException $refused) {
            self::assertSame($expected->getMessage(), $refused->getMessage());
        }
    }
}
