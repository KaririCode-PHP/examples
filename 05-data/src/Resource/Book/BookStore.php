<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\ORM\Session;
use LogicException;

/**
 * The books, in the books table through kariricode/orm.
 *
 * php bin/console migrate creates the table; the database is var/app.sqlite
 * unless DATABASE_URL in .env names another. BookResource calls only the
 * five public methods.
 */
final readonly class BookStore
{
    public function __construct(
        private Session $session,
    ) {
    }

    /** @return array<int, array<string, mixed>> every record by id, oldest first */
    public function all(): array
    {
        $records = [];
        foreach ($this->session->getRepository(BookRecord::class)->findAll() as $book) {
            if ($book->id !== null) {
                $records[$book->id] = self::fields($book);
            }
        }

        ksort($records);

        return $records;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $book = $this->book($id);

        return $book === null ? null : self::fields($book);
    }

    /** @param array<string, mixed> $fields */
    public function add(array $fields): int
    {
        $book = new BookRecord(title: self::title($fields), price: self::price($fields));
        $this->session->persist($book);
        $this->session->flush();

        return $book->id ?? throw new LogicException('The database gave the new book no id.');
    }

    /** @param array<string, mixed> $fields */
    public function replace(int $id, array $fields): void
    {
        $book = $this->book($id);
        if ($book === null) {
            return;
        }

        $book->title = self::title($fields);
        $book->price = self::price($fields);
        $this->session->flush();
    }

    public function remove(int $id): void
    {
        $book = $this->book($id);
        if ($book !== null) {
            $this->session->remove($book);
            $this->session->flush();
        }
    }

    private function book(int $id): ?BookRecord
    {
        $book = $this->session->getRepository(BookRecord::class)->find($id);

        return $book instanceof BookRecord ? $book : null;
    }

    /** @return array<string, mixed> */
    private static function fields(BookRecord $book): array
    {
        return ['title' => $book->title, 'price' => $book->price];
    }

    /** @param array<string, mixed> $fields */
    private static function title(array $fields): string
    {
        /** @var mixed $title The store receives fields after HTTP preparation. */
        $title = $fields['title'] ?? null;

        return \is_string($title) ? $title : '';
    }

    /** @param array<string, mixed> $fields */
    private static function price(array $fields): int
    {
        /** @var mixed $price The store receives fields after HTTP preparation. */
        $price = $fields['price'] ?? null;

        return \is_int($price) ? $price : 0;
    }
}
