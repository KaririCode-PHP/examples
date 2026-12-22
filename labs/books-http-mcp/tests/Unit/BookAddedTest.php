<?php

declare(strict_types=1);

namespace BooksLab\Tests\Unit;

use BooksLab\BookAdded;
use BooksLab\Exception\OperationBrokenException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BookAdded::class)]
final class BookAddedTest extends TestCase
{
    #[Test]
    public function aBookIsReadBackAsItWasWritten(): void
    {
        $book = new BookAdded(id: 7, title: 'Os Sertões / Euclides', price: 9900);

        self::assertSame('{"id":7,"title":"Os Sertões / Euclides","price":9900}', $book->toJson());
        self::assertEquals($book, BookAdded::fromJson($book->toJson()));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function notABook(): iterable
    {
        yield 'no JSON' => ['{', true];
        yield 'deeper than a book' => ['{"id":1,"title":"x","price":[[1]]}', true];
        yield 'no object' => ['7', false];
        yield 'no id' => ['{"title":"x","price":1}', false];
        yield 'an id as text' => ['{"id":"1","title":"x","price":1}', false];
        yield 'no title' => ['{"id":1,"price":1}', false];
        yield 'no price' => ['{"id":1,"title":"x"}', false];
    }

    #[Test]
    #[DataProvider('notABook')]
    public function anotherTextIsRefused(string $json, bool $hasACause): void
    {
        try {
            BookAdded::fromJson($json);
            self::fail('it is not a book');
        } catch (OperationBrokenException $broken) {
            self::assertSame([OperationBrokenException::resultNotABook()->getMessage(), $hasACause], [$broken->getMessage(), $broken->getPrevious() instanceof \JsonException]);
        }
    }
}
