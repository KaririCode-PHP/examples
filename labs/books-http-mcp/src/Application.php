<?php

declare(strict_types=1);

namespace BooksLab;

use App\Auth\BookPolicy;
use BooksLab\Exception\SetupException;
use BooksLab\Http\BooksEndpoint;
use BooksLab\Http\TenantIdentityProvider;
use KaririCode\Authenticator\AuthenticationPipeline;
use KaririCode\Authenticator\Core\Extractor\HttpCredentialExtractor;
use KaririCode\Authenticator\Core\Validator\ApiKeyValidator;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Core\LayeredAuthorizer;
use KaririCode\Authorization\Core\PolicyRegistry;
use KaririCode\Authorization\Integration\LoggingBridge;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Idempotency\Contract\IdempotencyStore;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\ORM\Core\Connection\Connection;
use KaririCode\ORM\Core\Connection\ConnectionConfig;
use KaririCode\ORM\Provider\OrmServiceProvider;
use KaririCode\ORM\Session;
use KaririCode\Router\Core\RouteRegistry;

/**
 * Puts the parts together: the use case, and the HTTP door in front of it.
 * The ORM and the store of the keys get the same PDO, so the book and its key
 * are in one transaction.
 *
 * @phpstan-import-type Client from Caller
 */
final readonly class Application
{
    private function __construct(
        public AddBook $addBook,
        public Books $books,
        public Reconciliation $reconciliation,
        public HttpKernel $http,
    ) {}

    /**
     * @param array<string, Client> $clients the API keys, by id
     * @param IdempotencyStore|null $store   what a test puts in the place of PdoStore, to cut it off
     */
    public static function create(\PDO $pdo, array $clients, ?IdempotencyStore $store = null): self
    {
        $sessions = new TenantSession(self::session($pdo));
        $idempotency = new Idempotency($store ?? new PdoStore($pdo), ttlSeconds: 86_400);
        $authorizer = new LayeredAuthorizer(
            policies: new PolicyRegistry()->withTypePolicy('book', new BookPolicy()),
            audit: new LoggingBridge(info: static fn(): null => null, warning: static fn(): null => null),
        );
        $addBook = new AddBook(authorizer: $authorizer, sessions: $sessions, idempotency: $idempotency);
        $books = new Books($sessions);

        return new self(addBook: $addBook, books: $books, reconciliation: new Reconciliation($idempotency), http: self::http(new BooksEndpoint($addBook, $books), $clients));
    }

    private static function session(\PDO $pdo): Session
    {
        $container = new Container();
        new OrmServiceProvider(self::noConnection(...))->register($container);
        $container->instance(Connection::class, new Connection(static fn(): \PDO => $pdo));

        return self::sessionOf($container->get(Session::class));
    }

    private static function sessionOf(mixed $service): Session
    {
        return $service instanceof Session ? $service : throw SetupException::noSession();
    }

    /** What the ORM would open if the application gave it no connection. */
    private static function noConnection(): ConnectionConfig
    {
        throw SetupException::connectionIsGiven();
    }

    /** @param array<string, Client> $clients */
    private static function http(BooksEndpoint $endpoint, array $clients): HttpKernel
    {
        return new HttpKernel(
            handler: new RouterRequestHandler(
                router: new RouteRegistry()
                    ->get('/books', $endpoint->list(...))
                    ->post('/books', $endpoint->add(...)),
                resolver: static fn(mixed $handler): mixed => $handler,
            ),
            middleware: [
                new ProblemDetailsMiddleware(report: static function (\Throwable $error): void {
                    error_log((string) $error);
                }),
                new HttpAuthenticationMiddleware(
                    authenticator: new AuthenticationPipeline(
                        extractor: new HttpCredentialExtractor(),
                        validator: ApiKeyValidator::fromPlaintext(array_map(static fn(array $client): array => ['key' => $client['key'], 'roles' => $client['roles']], $clients)),
                        identityProvider: new TenantIdentityProvider($clients),
                    ),
                    responseFactory: new HttpFactory(),
                    realm: 'books',
                ),
            ],
        );
    }
}
