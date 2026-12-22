<?php

declare(strict_types=1);

namespace BooksLab\Tests\Integration;

use BooksLab\Application;
use BooksLab\BookAdded;
use BooksLab\Exception\OperationRefusedException;
use BooksLab\Reconciliation;
use BooksLab\Tests\Support\ManualClock;
use BooksLab\Tests\Support\UsesLab;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\ValueObject\Claim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reconciliation::class)]
final class ReconciliationTest extends TestCase
{
    use UsesLab;

    private ManualClock $clock;

    #[Test]
    public function aCallThatRanGivesItsBookToTheNextOne(): void
    {
        $application = $this->cutOff('+2 seconds');
        $book = new BookAdded(id: 41, title: 'Iracema', price: 2500);

        $application->reconciliation->ran(self::call(), $book);

        self::assertEquals($book, $this->add(on: $application));
        self::assertSame([0, 1], $this->stored(), 'and adds none');
        $this->assertNothingToSettle($application);
    }

    #[Test]
    public function aCallThatDidNotRunRunsTheNextTime(): void
    {
        $application = $this->cutOff('+2 seconds');

        $application->reconciliation->didNotRun(self::call());

        self::assertSame([0, 0], $this->stored());
        self::assertSame('Iracema', $this->add(on: $application)->title);
        self::assertSame([1, 1], $this->stored());
        $this->assertNothingToSettle($application);
    }

    #[Test]
    public function aCallThatMayStillBeRunningIsNotSettled(): void
    {
        $this->assertNothingToSettle($this->cutOff('+0 seconds'));
        self::assertSame([0, 1], $this->stored());
    }

    #[Test]
    public function aCallThatNobodyMadeIsNotSettled(): void
    {
        $this->assertNothingToSettle($this->application());
        self::assertSame([0, 0], $this->stored());
    }

    #[Test]
    public function anotherCallWithTheSameKeySettlesNothing(): void
    {
        $application = $this->cutOff('+2 seconds');

        try {
            $application->reconciliation->didNotRun(self::call('{"title": "Senhora", "price": 1}'));
            self::fail('another book settled the call');
        } catch (OperationRefusedException $refused) {
            self::assertSame(OperationRefusedException::nothingToSettle()->getMessage(), $refused->getMessage());
        }

        self::assertSame([0, 1], $this->stored());
    }

    /** A process that committed its key a moment ago, with a lock of one second, and is not here any more. */
    private function cutOff(string $since): Application
    {
        $this->clock = new ManualClock();
        $store = $this->at($this->clock);
        $call = self::call();
        $store->transactional(static fn(): Claim => new Idempotency($store, lockSeconds: 1)->begin(key: $call->key, fingerprint: $call->digest(), scope: $call->scope()));
        $this->clock->advance($since);

        return $this->application($store);
    }

    private function assertNothingToSettle(Application $application): void
    {
        $settles = [
            static fn() => $application->reconciliation->didNotRun(self::call()),
            static fn() => $application->reconciliation->ran(self::call(), new BookAdded(id: 1, title: 'Iracema', price: 2500)),
        ];

        foreach ($settles as $settle) {
            try {
                $settle();
                self::fail('there was nothing to settle');
            } catch (OperationRefusedException $refused) {
                self::assertSame(OperationRefusedException::nothingToSettle()->getMessage(), $refused->getMessage());
            }
        }
    }
}
