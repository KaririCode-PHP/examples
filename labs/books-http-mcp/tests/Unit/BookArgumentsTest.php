<?php

declare(strict_types=1);

namespace BooksLab\Tests\Unit;

use App\Resource\Book\BookInput;
use BooksLab\BookArguments;
use BooksLab\Exception\InvalidArgumentsException;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Serializer\ValueObject\JsonObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BookArguments::class)]
#[CoversClass(InvalidArgumentsException::class)]
final class BookArgumentsTest extends TestCase
{
    #[Test]
    public function argumentsThatFitAreTheInputOf05Data(): void
    {
        self::assertEquals(new BookInput(title: 'Iracema', price: 2500), BookArguments::read(new JsonObject(['title' => ' iracema ', 'price' => 2500])));
    }

    /** @return iterable<string, array{array<array-key, mixed>, list<array{string, string}>}> */
    public static function wrong(): iterable
    {
        yield 'nothing' => [[], [['title', 'required'], ['price', 'required']]];
        yield 'text for a number, and a number for text' => [['title' => 1, 'price' => '2500'], [['title', 'type'], ['price', 'type']]];
        yield 'a number with a fraction' => [['title' => 'Iracema', 'price' => 25.5], [['price', 'type']]];
        yield 'names that the operation does not have' => [['title' => 'Iracema', 'prize' => 1, 'price' => 2500, 'tenant_id' => 'x'], [['prize', 'unknown'], ['tenant_id', 'unknown']]];
        yield 'a name that PHP turns into a number' => [['title' => 'Iracema', 'price' => 2500, 7 => 1], [['7', 'unknown']]];
        yield 'a name that differs in case' => [['Title' => 'Iracema', 'price' => 2500], [['Title', 'unknown']]];
    }

    /**
     * @param array<array-key, mixed>     $members
     * @param list<array{string, string}> $errors
     */
    #[Test]
    #[DataProvider('wrong')]
    public function eachFieldThatDoesNotFitIsNamedWithItsReason(array $members, array $errors): void
    {
        try {
            BookArguments::read(new JsonObject($members));
            self::fail('the arguments do not fit');
        } catch (InvalidArgumentsException $refused) {
            self::assertSame($errors, array_map(static fn(ValidationError $error): array => [$error->field, $error->code], $refused->result->errors));
            self::assertSame('[BOOK_7200] The arguments do not fit the operation.', $refused->getMessage());
        }
    }
}
