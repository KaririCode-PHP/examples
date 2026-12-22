<?php

declare(strict_types=1);

namespace BooksLab\Tests\Unit\Exception;

use BooksLab\Exception\BooksCode;
use BooksLab\Exception\InvalidArgumentsException;
use BooksLab\Exception\OperationBrokenException;
use BooksLab\Exception\OperationRefusedException;
use BooksLab\Exception\SetupException;
use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Result\ValidationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Each named constructor of each exception: its code, its family and its message. */
#[CoversClass(BooksCode::class)]
#[CoversClass(InvalidArgumentsException::class)]
#[CoversClass(OperationRefusedException::class)]
#[CoversClass(OperationBrokenException::class)]
#[CoversClass(SetupException::class)]
final class BooksCodeTest extends TestCase
{
    #[Test]
    public function theCodesAreInTheBlockOfTheExamples(): void
    {
        self::assertSame(['BOOK', 7200, 7299], [BooksCode::prefix(), BooksCode::block()->first, BooksCode::block()->last]);

        foreach (BooksCode::cases() as $code) {
            self::assertTrue(BooksCode::block()->contains($code->value), $code->name);
        }
    }

    /** @return iterable<string, array{\Throwable, class-string, string}> */
    public static function failures(): iterable
    {
        yield 'keyOfAnotherCall' => [OperationRefusedException::keyOfAnotherCall(), Conflict::class, '[BOOK_7210] This key belongs to another call. Send this one with a new key.'];
        yield 'stillRunning' => [OperationRefusedException::stillRunning(), Conflict::class, '[BOOK_7210] The call of this key is still running. Send it again later.'];
        yield 'alreadyRan' => [OperationRefusedException::alreadyRan(), Conflict::class, '[BOOK_7210] The call of this key already ran, and its result is no longer kept. It does not run again.'];
        yield 'outcomeUnknown' => [OperationRefusedException::outcomeUnknown(), Conflict::class, '[BOOK_7210] The call of this key was cut off, and nobody knows yet whether it ran. It does not run again until that is settled.'];
        yield 'nothingToSettle' => [OperationRefusedException::nothingToSettle(), Conflict::class, '[BOOK_7210] No call with this key and these arguments was cut off, so there is nothing to settle.'];
        yield 'bookWithoutId' => [OperationBrokenException::bookWithoutId(), Runtime::class, '[BOOK_7220] The database gave the new book no id.'];
        yield 'keyLost' => [OperationBrokenException::keyLost(), Runtime::class, '[BOOK_7220] The key was lost inside the transaction of its book.'];
        yield 'resultNotABook' => [OperationBrokenException::resultNotABook(), Runtime::class, '[BOOK_7220] What is kept under the key is not a book.'];
        yield 'connectionIsGiven' => [SetupException::connectionIsGiven(), Configuration::class, '[BOOK_7230] The ORM uses the connection of the application, and opens none of its own.'];
        yield 'noSession' => [SetupException::noSession(), Configuration::class, '[BOOK_7230] The ORM gave no session.'];
    }

    /** @param class-string $family */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureHasItsFamilyItsCodeAndItsMessage(\Throwable $failure, string $family, string $message): void
    {
        self::assertInstanceOf($family, $failure);
        self::assertSame($message, $failure->getMessage());
        self::assertStringContainsString((string) $failure->getCode(), $message);

        if ($failure instanceof ClientSafe) {
            self::assertStringEndsWith('] ' . $failure->clientMessage(), $message, 'what the client reads has no code in front');
        }
    }

    #[Test]
    public function argumentsThatDoNotFitCarryTheirResult(): void
    {
        $result = self::createStub(ValidationResult::class);
        $refused = InvalidArgumentsException::because($result);

        self::assertSame([$result, 7200], [$refused->result, $refused->getCode()]);
        self::assertContains(Validation::class, class_implements($refused));
    }
}
