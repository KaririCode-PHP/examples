<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Pagination\Page;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Hateoas\Core\Resource\ResourceCollection;
use KaririCode\Http\Core\Problem\ProblemDetails;
use KaririCode\OpenApi\Attribute as OA;
use KaririCode\OpenApi\Enum\ParameterLocation;
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Core\PatchBody;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Core\Responder;
use KaririCode\RestApi\Integration\Http\RequestPageLinks;
use KaririCode\RestApi\ValueObject\EntityTag;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * /books: the book records over HTTP, with kariricode/rest-api.
 *
 * POST and PATCH run each body through BookFlow, so an invalid field
 * answers 422 as RFC 9457 problem details. GET answers HAL, JSON:API or JSON
 * as the client asks, with an ETag, and 304 to a client that already holds
 * that version. PATCH takes a JSON merge patch or a JSON Patch; with
 * If-Match, PATCH and DELETE answer 412 when the record changed since the
 * client read it. Route it in config/routes.php:
 *
 *     ->get('/books', [BookResource::class, 'list'], 'books.list')
 *     ->post('/books', [BookResource::class, 'add'], 'books.add')
 *     ->get('/books/{id:int}', [BookResource::class, 'show'], 'books.show')
 *     ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update')
 *     ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove')
 */
final readonly class BookResource
{
    private const string PATH = '/books';

    private const int PAGE_SIZE = 20;

    private const int MAX_PAGE_SIZE = 100;

    private function __construct(
        private BookStore $store,
        private Flow $flow,
        private Responder $responder = new Responder(),
        private JsonBody $body = new JsonBody(),
        private PatchBody $patch = new PatchBody(),
        private Preconditions $preconditions = new Preconditions(),
        private RequestPageLinks $pages = new RequestPageLinks(),
        private ProblemDetails $problems = new ProblemDetails(),
    ) {
    }

    public static function create(?BookStore $store = null): self
    {
        return new self(store: $store ?? BookStore::create(), flow: BookFlowProvider::standalone());
    }

    /** GET /books: one page, with its first, prev, next and last links. */
    public function list(ServerRequestInterface $request): ResponseInterface
    {
        $records = $this->store->all();
        $page = new Page(number: self::page($request, 'number', 1), size: min(self::page($request, 'size', self::PAGE_SIZE), self::MAX_PAGE_SIZE), total: \count($records));
        $items = [];
        foreach (\array_slice($records, ($page->number - 1) * $page->size, $page->size, true) as $id => $fields) {
            $items[] = self::resource($id, $fields);
        }

        return $this->responder->ok($request, new ResourceCollection(rel: 'books', items: $items, links: $this->pages->links($request, $page)));
    }

    /** POST /books: 201 with the record and its Location, or 422. */
    public function add(ServerRequestInterface $request): ResponseInterface
    {
        $result = $this->flow->run($this->body->read($request));
        $fields = self::fieldsOf($result);
        if ($fields === null) {
            return $this->problems->encode(Failure::invalid($result));
        }

        $id = $this->store->add($fields);

        return $this->responder->created($request, self::resource($id, $fields), self::PATH . '/' . $id);
    }

    /** GET /books/{id}: one record, or 404. */
    public function show(ServerRequestInterface $request): ResponseInterface
    {
        $id = self::id($request);
        $fields = $this->store->find($id);

        return $fields === null ? $this->missing($id) : $this->responder->ok($request, self::resource($id, $fields));
    }

    /** PATCH /books/{id}: a JSON merge patch or a JSON Patch; 404, 412 or 422 when refused. */
    #[OA\Parameter(
        'If-Match',
        ParameterLocation::Header,
        description: 'Send the ETag from GET using the same representation. If omitted, the update is unconditional.',
    )]
    #[OA\Response(200, 'Book updated.')]
    #[OA\Response(404, 'Book not found.')]
    #[OA\Response(412, 'The supplied ETag no longer matches. The book is unchanged. Read the current book before retrying.')]
    #[OA\Response(422, 'The proposed book fields failed validation.')]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $id = self::id($request);
        $current = $this->store->find($id);
        if ($current === null) {
            return $this->missing($id);
        }

        $this->preconditions->assert($request, $this->tag($request, $id, $current));
        $result = $this->flow->run($this->patch->apply($request, $current));
        $fields = self::fieldsOf($result);
        if ($fields === null) {
            return $this->problems->encode(Failure::invalid($result));
        }

        $this->store->replace($id, $fields);

        return $this->responder->ok($request, self::resource($id, $fields));
    }

    /** DELETE /books/{id}: 204, or 404 or 412 when refused. */
    public function remove(ServerRequestInterface $request): ResponseInterface
    {
        $id = self::id($request);
        $current = $this->store->find($id);
        if ($current === null) {
            return $this->missing($id);
        }

        $this->preconditions->assert($request, $this->tag($request, $id, $current));
        $this->store->remove($id);

        return $this->responder->noContent();
    }

    /**
     * The ETag that GET gives this record in the format the request asks for.
     *
     * @param array<string, mixed> $fields
     */
    private function tag(ServerRequestInterface $request, int $id, array $fields): EntityTag
    {
        return EntityTag::ofContent((string) $this->responder->ok($request, self::resource($id, $fields))->getBody());
    }

    private function missing(int $id): ResponseInterface
    {
        return $this->problems->encode(Failure::of(BookNotFoundException::forId($id)));
    }

    /** @param array<string, mixed> $fields */
    private static function resource(int $id, array $fields): Resource
    {
        return new Resource(state: $fields, links: [new Link(rel: 'self', href: self::PATH . '/' . $id)], type: 'books', id: (string) $id);
    }

    /** @return array<string, mixed>|null the fields that the flow accepted, or null when it rejected them */
    private static function fieldsOf(FlowResult $result): ?array
    {
        /** @var mixed $input */
        $input = $result->run?->state->data;

        return $input instanceof BookInput ? ['title' => $input->title, 'price' => $input->price] : null;
    }

    private static function id(ServerRequestInterface $request): int
    {
        $id = filter_var($request->getAttribute('id'), FILTER_VALIDATE_INT);

        return \is_int($id) ? $id : 0;
    }

    private static function page(ServerRequestInterface $request, string $key, int $default): int
    {
        /** @var mixed $page */
        $page = $request->getQueryParams()['page'] ?? null;
        $value = \is_array($page) ? filter_var($page[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return \is_int($value) ? $value : $default;
    }
}
