<?php

declare(strict_types=1);

namespace BooksLab;

/** The books of one tenant. No query here names the tenant: the ORM adds it to every read. */
final readonly class Books
{
    public function __construct(private TenantSession $sessions) {}

    /** @return list<BookAdded> */
    public function of(Caller $caller): array
    {
        $books = [];

        foreach ($this->sessions->for($caller)->getRepository(BookRecord::class)->findAll() as $book) {
            if ($book instanceof BookRecord && $book->id !== null) {
                $books[] = new BookAdded(id: $book->id, title: $book->title, price: $book->price);
            }
        }

        return $books;
    }
}
