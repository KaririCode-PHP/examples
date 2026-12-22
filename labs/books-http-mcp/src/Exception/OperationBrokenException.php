<?php

declare(strict_types=1);

namespace BooksLab\Exception;

use KaririCode\Exception\RuntimeException;

/** The database did not do what the operation needs. The transaction rolls back, and the client learns no detail. */
final class OperationBrokenException extends RuntimeException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: BooksCode::OperationBroken, message: $message, previous: $previous);
    }

    public static function bookWithoutId(): self
    {
        return new self('The database gave the new book no id.');
    }

    public static function keyLost(): self
    {
        return new self('The key was lost inside the transaction of its book.');
    }

    public static function resultNotABook(?\Throwable $previous = null): self
    {
        return new self('What is kept under the key is not a book.', $previous);
    }
}
