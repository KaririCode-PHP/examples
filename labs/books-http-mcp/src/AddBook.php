<?php

declare(strict_types=1);

namespace BooksLab;

use App\Resource\Book\BookInput;
use KaririCode\Authorization\Contract\Authorizer;
use KaririCode\Authorization\Exception\AccessDeniedException;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Enum\Outcome;
use KaririCode\Idempotency\ValueObject\Claim;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\ORM\Contract\Session;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\ValueObject\JsonObject;
use LogicException;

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
    /** The action that the BookPolicy of 04-auth decides. */
    public const string ACTION = 'book.add';

    public function __construct(
        private Authorizer $authorizer,
        private TenantSession $sessions,
        private Idempotency $idempotency,
    ) {}

    /**
     * @throws AccessDeniedException the caller may not add books now, whatever it could do before
     * @throws InvalidArguments      the arguments do not fit
     * @throws OperationRefused      what is under the key says that nothing may run
     */
    public function __invoke(Caller $caller, IdempotencyKey $key, JsonObject $arguments): BookAdded
    {
        $decision = $this->authorizer->authorize(new AuthorizationContext(identity: $caller->identity, action: self::ACTION, resource: ResourceIdentifier::of('book', '')));

        if (!$decision->isGranted()) {
            throw AccessDeniedException::forAction(self::ACTION);
        }

        $input = BookArguments::read($arguments);

        return $this->sessions->for($caller)->transactional(fn(Session $session): BookAdded => $this->once(session: $session, caller: $caller, key: $key, input: $input));
    }

    private function once(Session $session, Caller $caller, IdempotencyKey $key, BookInput $input): BookAdded
    {
        $claim = $this->idempotency->begin(key: $key, fingerprint: self::digest($input), scope: $caller->scope(self::ACTION));

        return match ($claim->outcome) {
            Outcome::Acquired => $this->add(session: $session, claim: $claim, caller: $caller, input: $input),
            Outcome::Replayed => BookAdded::fromJson((string) $claim->payload),
            Outcome::Mismatched => throw OperationRefused::keyUsedByAnotherRequest(),
            Outcome::Expired => throw OperationRefused::alreadyRan(),
            Outcome::Outstanding => throw OperationRefused::outcomeUnknown(),
        };
    }

    private function add(Session $session, Claim $claim, Caller $caller, BookInput $input): BookAdded
    {
        $book = new BookRecord(tenantId: $caller->tenant->value, title: $input->title, price: $input->price);
        $session->persist($book);
        $session->flush();

        $added = new BookAdded(id: $book->id ?? throw new LogicException('The database gave the new book no id.'), title: $book->title, price: $book->price);

        return $this->idempotency->complete($claim, $added->toJson())
            ? $added
            : throw new LogicException('The key was lost inside its own transaction.');
    }

    /** The same digest for the same book, however each door wrote it (RFC 8785). */
    private static function digest(BookInput $input): string
    {
        return hash('sha256', CanonicalJson::of(['price' => $input->price, 'title' => $input->title]));
    }
}
