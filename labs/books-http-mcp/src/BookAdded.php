<?php

declare(strict_types=1);

namespace BooksLab;

use BooksLab\Exception\OperationBrokenException;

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

    /** @throws OperationBrokenException for a text that toJson() did not write */
    public static function fromJson(string $json): self
    {
        try {
            return self::of(json_decode($json, true, 2, JSON_THROW_ON_ERROR));
        } catch (\JsonException $failure) {
            throw OperationBrokenException::resultNotABook($failure);
        }
    }

    private static function of(mixed $kept): self
    {
        return is_array($kept)
            ? new self(id: self::number($kept['id'] ?? null), title: self::text($kept['title'] ?? null), price: self::number($kept['price'] ?? null))
            : throw OperationBrokenException::resultNotABook();
    }

    private static function number(mixed $value): int
    {
        return is_int($value) ? $value : throw OperationBrokenException::resultNotABook();
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw OperationBrokenException::resultNotABook();
    }
}
