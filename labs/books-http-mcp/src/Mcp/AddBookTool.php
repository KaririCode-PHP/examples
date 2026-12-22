<?php

declare(strict_types=1);

namespace BooksLab\Mcp;

use BooksLab\AddBook;
use BooksLab\Caller;
use BooksLab\Exception\OperationRefusedException;
use KaririCode\Idempotency\Enum\Outcome;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Mcp\Contract\EffectHandler;
use KaririCode\Mcp\Exception\TransactionLeftOpenException;
use KaririCode\Mcp\ValueObject\Operation;
use KaririCode\Mcp\ValueObject\Recorded;
use KaririCode\ORM\Exception\RollbackFailedException;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * The MCP door of AddBook. It gives the use case the same caller, key and
 * arguments that HTTP gives it, so a key that one door used is the same
 * operation at the other. AddBook keeps the key, the book and the result in one
 * transaction, and says here what it found.
 *
 * @implements EffectHandler<NewBook>
 */
final readonly class AddBookTool implements EffectHandler
{
    public function __construct(private AddBook $addBook) {}

    #[\Override]
    public function handle(object $input, Operation $operation): Recorded
    {
        try {
            $added = ($this->addBook)(
                Caller::of($operation->invocation->caller),
                new IdempotencyKey($operation->key),
                new JsonObject(['title' => $input->title, 'price' => $input->price]),
            );
        } catch (OperationRefusedException $refused) {
            return match ($refused->found) {
                Outcome::Mismatched => Recorded::conflict(),
                Outcome::Expired => Recorded::alreadyRan(),
                default => Recorded::unknown(),
            };
        } catch (RollbackFailedException $open) {
            // The connection cannot be used any more, and only its end undoes what it holds.
            throw TransactionLeftOpenException::afterAnEffect($open);
        }

        return Recorded::stored($operation->check($added));
    }
}
