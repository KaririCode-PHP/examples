<?php

declare(strict_types=1);

namespace BooksLab;

use JsonException;
use UnexpectedValueException;

/** The result of adding a book: what each door sends, and what is kept under the key. */
final readonly class BookAdded
{
    public function __construct(
        public int $id,
        public string $title,
        public int $price,
    ) {}

    public function toJson(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @throws JsonException|UnexpectedValueException a stored result that this class did not write */
    public static function fromJson(string $json): self
    {
        $kept = json_decode($json, true, 2, JSON_THROW_ON_ERROR);

        return match (true) {
            is_array($kept) && is_int($kept['id'] ?? null) && is_string($kept['title'] ?? null) && is_int($kept['price'] ?? null)
                => new self(id: $kept['id'], title: $kept['title'], price: $kept['price']),
            default => throw new UnexpectedValueException('The stored result is not a book.'),
        };
    }
}
