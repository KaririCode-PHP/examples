<?php

declare(strict_types=1);

namespace BooksLab\Mcp;

use BooksLab\BookAdded;
use KaririCode\OpenApi\Attribute\Property;

/** The books of one tenant, as MCP returns them: the result of a tool is an object. */
final readonly class Shelf
{
    /** @param list<BookAdded> $books */
    public function __construct(#[Property(items: BookAdded::class)] public array $books) {}
}
