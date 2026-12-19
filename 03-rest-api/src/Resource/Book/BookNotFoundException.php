<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\Contract\Exception\NotFound;
use OutOfBoundsException;

/** No book has the id that the request names: 404 as RFC 9457 problem details. */
final class BookNotFoundException extends OutOfBoundsException implements NotFound
{
    public static function forId(int $id): self
    {
        return new self(\sprintf('No book has the id %d.', $id));
    }
}
