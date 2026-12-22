<?php

declare(strict_types=1);

namespace BooksLab\Mcp;

use KaririCode\OpenApi\Attribute\Property;

/**
 * What a client of MCP sends to add a book. The schema that the server
 * publishes comes from this class, and closes it: there is no other name. The
 * rules are those of BookInput in 05-data, as far as a schema can say them.
 */
final readonly class NewBook
{
    /** A title has something beside what trim() takes away. */
    private const string NOT_BLANK = "[^ \t\n\r\0\x0B]";

    public function __construct(
        #[Property(description: 'The title as printed.', minLength: 1, maxLength: 255, pattern: self::NOT_BLANK)]
        public string $title,
        #[Property(description: 'The price in cents.', minimum: 1)]
        public int $price,
    ) {}
}
