<?php

declare(strict_types=1);

namespace BooksLab;

use App\Resource\Book\BookInput;
use BooksLab\Exception\InvalidArgumentsException;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * One call to add a book: who makes it, its key, and what it asks. It is all
 * that a process needs to find the operation of another one: nothing here
 * lives only in memory.
 */
final readonly class BookCall
{
    /** The action that the BookPolicy of 04-auth decides. */
    public const string ACTION = 'book.add';

    private function __construct(
        public Caller $caller,
        public IdempotencyKey $key,
        public BookInput $input,
    ) {}

    /** @throws InvalidArgumentsException */
    public static function of(Caller $caller, IdempotencyKey $key, JsonObject $arguments): self
    {
        return new self(caller: $caller, key: $key, input: BookArguments::read($arguments));
    }

    /** The space of the key: two tenants, two callers or two actions never share one. */
    public function scope(): string
    {
        return implode("\0", [$this->caller->tenant->value, $this->caller->identity->subject, self::ACTION]);
    }

    /** The same digest for the same book, however each door wrote it (RFC 8785). */
    public function digest(): string
    {
        return hash('sha256', CanonicalJson::of(['price' => $this->input->price, 'title' => $this->input->title]));
    }
}
