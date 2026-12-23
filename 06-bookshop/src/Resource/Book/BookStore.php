<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\ORM\Session;

/** The books, in the books table. */
#[Singleton]
final readonly class BookStore
{
    public function __construct(
        private Session $session,
    ) {}

    /** @return array<int, array{title: string, price: int}> every book by id, oldest first */
    public function all(): array
    {
        $books = [];
        foreach ($this->session->getRepository(BookRecord::class)->findAll() as $book) {
            $books[(int) $book->id] = ['title' => $book->title, 'price' => $book->price];
        }
        ksort($books);

        return $books;
    }

    /** @return array{title: string, price: int}|null */
    public function find(int $id): ?array
    {
        $book = $this->session->getRepository(BookRecord::class)->find($id);

        return $book === null ? null : ['title' => $book->title, 'price' => $book->price];
    }

    /** @param array{title: string, price: int} $fields */
    public function add(array $fields): int
    {
        $book = new BookRecord($fields['title'], $fields['price']);
        $this->session->persist($book);
        $this->session->flush();

        return (int) $book->id;
    }

    /** @param array{title: string, price: int} $fields */
    public function replace(int $id, array $fields): void
    {
        $book = $this->session->getRepository(BookRecord::class)->find($id);
        if ($book !== null) {
            ['title' => $book->title, 'price' => $book->price] = $fields;
            $this->session->flush();
        }
    }

    public function remove(int $id): void
    {
        $book = $this->session->getRepository(BookRecord::class)->find($id);
        if ($book !== null) {
            $this->session->remove($book);
            $this->session->flush();
        }
    }
}
