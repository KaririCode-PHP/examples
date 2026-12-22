<?php

declare(strict_types=1);

namespace BooksLab;

use BooksLab\Exception\InvalidArgumentsException;
use BooksLab\Exception\OperationBrokenException;
use BooksLab\Exception\OperationRefusedException;
use KaririCode\Authorization\Contract\Authorizer;
use KaririCode\Authorization\Exception\AccessDeniedException;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Enum\Outcome;
use KaririCode\Idempotency\ValueObject\Claim;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\ORM\Contract\Session;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * Adds a book for the tenant of the caller, once for each key. HTTP and MCP
 * call it the same way and add nothing to it: the order below is the rule.
 *
 * 1. Authority, on every call and on every repeated one.
 * 2. The arguments, closed and without coercion.
 * 3. One transaction: the key, the book and the result, or none of them.
 */
final readonly class AddBook
{
    public function __construct(
        private Authorizer $authorizer,
        private TenantSession $sessions,
        private Idempotency $idempotency,
    ) {}

    /**
     * @throws AccessDeniedException     the caller may not add books now, whatever it could do before
     * @throws InvalidArgumentsException the arguments do not fit
     * @throws OperationRefusedException what is under the key says that nothing may run
     */
    public function __invoke(Caller $caller, IdempotencyKey $key, JsonObject $arguments): BookAdded
    {
        $decision = $this->authorizer->authorize(new AuthorizationContext(identity: $caller->identity, action: BookCall::ACTION, resource: ResourceIdentifier::of('book', '')));

        if (!$decision->isGranted()) {
            throw AccessDeniedException::forAction(BookCall::ACTION);
        }

        $call = BookCall::of(caller: $caller, key: $key, arguments: $arguments);

        return $this->sessions->for($caller)->transactional(fn(Session $session): BookAdded => $this->once($session, $call));
    }

    private function once(Session $session, BookCall $call): BookAdded
    {
        $claim = $this->idempotency->begin(key: $call->key, fingerprint: $call->digest(), scope: $call->scope());

        return match ($claim->outcome) {
            Outcome::Acquired => $this->add(session: $session, claim: $claim, call: $call),
            Outcome::Replayed => BookAdded::fromJson((string) $claim->payload),
            Outcome::Mismatched => throw OperationRefusedException::keyOfAnotherCall(),
            Outcome::Outstanding => throw OperationRefusedException::stillRunning(),
            Outcome::Expired => throw OperationRefusedException::alreadyRan(),
            Outcome::Interrupted => throw OperationRefusedException::outcomeUnknown(),
        };
    }

    private function add(Session $session, Claim $claim, BookCall $call): BookAdded
    {
        $book = new BookRecord(tenantId: $call->caller->tenant->value, title: $call->input->title, price: $call->input->price);
        $session->persist($book);
        $session->flush();

        $added = new BookAdded(id: $book->id ?? throw OperationBrokenException::bookWithoutId(), title: $book->title, price: $book->price);

        return $this->idempotency->complete($claim, $added->toJson()) ? $added : throw OperationBrokenException::keyLost();
    }
}
