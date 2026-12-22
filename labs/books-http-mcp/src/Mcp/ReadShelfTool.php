<?php

declare(strict_types=1);

namespace BooksLab\Mcp;

use BooksLab\Books;
use BooksLab\Caller;
use KaririCode\Mcp\Contract\ToolHandler;
use KaririCode\Mcp\ValueObject\Invocation;

/**
 * The MCP door of Books.
 *
 * @implements ToolHandler<NoArguments, Shelf>
 */
final readonly class ReadShelfTool implements ToolHandler
{
    public function __construct(private Books $books) {}

    #[\Override]
    public function handle(object $input, Invocation $invocation): Shelf
    {
        return new Shelf($this->books->of(Caller::of($invocation->caller)));
    }
}
