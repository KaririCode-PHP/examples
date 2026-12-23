<?php

declare(strict_types=1);

namespace App\Stock\Exception;

use KaririCode\Exception\RuntimeException;

/** A row or a message of the stock is not what this application writes. */
final class ResultUnreadableException extends RuntimeException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: StockCode::ResultUnreadable, message: $message, previous: $previous);
    }

    public static function ofKey(?\Throwable $previous = null): self
    {
        return new self('What is kept under the key is not a reservation.', $previous);
    }

    public static function keyLost(): self
    {
        return new self('The key was settled by another process while this one held it.');
    }

    public static function ofEvent(?\Throwable $previous = null): self
    {
        return new self('The event is not a reservation.', $previous);
    }
}
