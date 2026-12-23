<?php

declare(strict_types=1);

namespace BooksLab;

use App\Auth\BookPolicy;
use BooksLab\Exception\SetupException;
use BooksLab\Http\BooksEndpoint;
use BooksLab\Mcp\ShelfPolicy;
use KaririCode\Authenticator\AuthenticationPipeline;
use KaririCode\Authenticator\Core\Extractor\HttpCredentialExtractor;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Contract\Authorizer;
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
 * Puts the parts together: the use case, and the HTTP door in front of it. The
 * MCP door is another process, and takes the same parts (Mcp\BooksServer).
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
        public Authorizer $authorizer,
        public HttpKernel $http,
        private \PDO $pdo,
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
            policies: new PolicyRegistry()->withTypePolicy('book', new BookPolicy())->withTypePolicy(ShelfPolicy::RESOURCE, new ShelfPolicy()),
            audit: new LoggingBridge(info: static fn(): null => null, warning: static fn(): null => null),
        );
        $addBook = new AddBook(authorizer: $authorizer, sessions: $sessions, idempotency: $idempotency);
        $books = new Books($sessions);

        return new self(addBook: $addBook, books: $books, reconciliation: new Reconciliation($idempotency), authorizer: $authorizer, http: self::http(new BooksEndpoint($addBook, $books), new ApiKeys($clients)), pdo: $pdo);
    }

    /**
     * Whether another call can use the connection. One that stayed in a
     * transaction, or that the database closed, is of no use to any of them.
     */
    public function isHealthy(): bool
    {
        return !$this->pdo->inTransaction() && $this->pdo->query('SELECT 1') !== false;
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

    private static function http(BooksEndpoint $endpoint, ApiKeys $keys): HttpKernel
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
                        validator: $keys->validator,
                        identityProvider: $keys->identities,
                    ),
                    responseFactory: new HttpFactory(),
                    realm: 'books',
                ),
            ],
        );
    }
}
