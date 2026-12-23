<?php

declare(strict_types=1);

namespace App\Resource\Book;

/** The business stage of Book; every transport uses this rule. */
final readonly class BookFlow
{
    public static function handle(BookInput $input): BookInput
    {
        return $input;
    }
}
