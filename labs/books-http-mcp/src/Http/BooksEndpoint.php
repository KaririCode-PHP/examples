<?php

declare(strict_types=1);

namespace BooksLab\Http;

use BooksLab\AddBook;
use BooksLab\Books;
use BooksLab\Caller;
use BooksLab\Exception\InvalidArgumentsException;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Exception\Failure;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Problem\ProblemDetails;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\ValueObject\JsonObject;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The HTTP door. It turns a request into a caller, a key and arguments, and
 * the result into a response. Every rule is in AddBook.
 */
final readonly class BooksEndpoint
{
    /** The value of Idempotency-Key: a String of RFC 9651, without the escapes that no key needs. */
    private const string KEY = '/\A *"([^"\\\\]*)" *\z/';

    public function __construct(
        private AddBook $addBook,
        private Books $books,
        private ProblemDetails $problems = new ProblemDetails(),
    ) {}

    /** POST /books */
    public function add(ServerRequestInterface $request): ResponseInterface
    {
        $caller = self::caller($request);
        $key = new IdempotencyKey(preg_match(self::KEY, $request->getHeaderLine('Idempotency-Key'), $field) === 1 ? $field[1] : '');
        $arguments = StrictJsonReader::read((string) $request->getBody(), depth: 8);

        try {
            $added = ($this->addBook)($caller, $key, $arguments instanceof JsonObject ? $arguments : new JsonObject());
        } catch (InvalidArgumentsException $refused) {
            return $this->problems->encode(Failure::invalid($refused->result));
        }

        return self::json(status: 201, body: $added->toJson(), headers: ['Location' => '/books/' . $added->id]);
    }

    /** GET /books */
    public function list(ServerRequestInterface $request): ResponseInterface
    {
        return self::json(status: 200, body: json_encode($this->books->of(self::caller($request)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function caller(ServerRequestInterface $request): Caller
    {
        return Caller::of($request->getAttribute(HttpAuthenticationMiddleware::IDENTITY_ATTRIBUTE));
    }

    /** @param array<string, string> $headers */
    private static function json(int $status, string $body, array $headers = []): Response
    {
        return new Response(statusCode: $status, headers: ['Content-Type' => 'application/json', ...$headers], body: Stream::fromString($body));
    }
}
