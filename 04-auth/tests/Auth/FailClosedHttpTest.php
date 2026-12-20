<?php

declare(strict_types=1);

namespace App\Tests\Auth;

use App\Auth\AuditedAuthenticator;
use App\Auth\AuthServiceProvider;
use App\Resource\Book\BookResource;
use App\Resource\Book\BookStore;
use KaririCode\Authenticator\AuthenticationPipeline;
use KaririCode\Authenticator\Contract\Credential;
use KaririCode\Authenticator\Contract\TokenValidator;
use KaririCode\Authenticator\Core\Extractor\HttpCredentialExtractor;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Core\Result\ValidationResult;
use KaririCode\Authenticator\Core\Validator\ApiKeyValidator;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Contract\Policy;
use KaririCode\Authorization\Core\LayeredAuthorizer;
use KaririCode\Authorization\Core\PolicyRegistry;
use KaririCode\Authorization\Integration\Http\AuthorizationMiddleware;
use KaririCode\Authorization\Integration\LoggingBridge;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use KaririCode\Contract\Security\Identity;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\Middleware\TracingMiddleware;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Router\Core\RouteRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[Group('fail-closed')]
final class FailClosedHttpTest extends TestCase
{
    private const string FIXTURE_KEY = 'local-verification-fixture-only';
    private const string FAULT_DETAIL = 'internal-security-fixture-detail';

    #[Test]
    public function aBookPatchRequiresTheEditorRoleBeforeWriting(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'books-patch-');
        self::assertIsString($file);
        $auditFile = $file . '.audit';
        try {
            self::assertNotFalse(file_put_contents($file, '{"next":1,"records":[]}'));
            $store = new BookStore($file);
            $original = ['title' => 'Original Book', 'price' => 2500];
            $other = ['title' => 'Unrelated Book', 'price' => 1500];
            $otherId = $store->add($other);
            $id = $store->add($original);
            $digest = hash_file('sha256', $file);
            self::assertIsString($digest);
            $readerKey = bin2hex(random_bytes(16));
            $editorKey = bin2hex(random_bytes(16));
            $unknownKey = bin2hex(random_bytes(16));
            $kernel = self::catalogKernel($store, [
                'reader' => ['key' => $readerKey, 'roles' => ['reader']],
                'editor' => ['key' => $editorKey, 'roles' => ['editor']],
            ], $auditFile);
            $path = '/books/' . $id;
            $initial = $kernel->handle(new ServerRequest('GET', $path));
            self::assertSame(200, $initial->getStatusCode());
            self::assertSame(404, $kernel->handle(new ServerRequest('GET', '/books/' . ($id + 1)))->getStatusCode());
            $tag = $initial->getHeaderLine('ETag');
            self::assertNotSame('', $tag);
            $headers = ['Content-Type' => 'application/merge-patch+json', 'If-Match' => $tag];
            $patch = '{"title":"Revised Book"}';

            foreach ([[401, $headers], [401, $headers + ['X-API-Key' => $unknownKey]], [403, $headers + ['X-API-Key' => $readerKey]]] as [$status, $requestHeaders]) {
                $denial = $kernel->handle(new ServerRequest('PATCH', $path, $requestHeaders, Stream::fromString($patch)));
                self::assertSame($status, $denial->getStatusCode());
                self::assertSame('application/problem+json', $denial->getHeaderLine('Content-Type'));
                self::assertStringNotContainsString($readerKey, (string) $denial->getBody());
                self::assertStringNotContainsString($unknownKey, (string) $denial->getBody());
                self::assertStringNotContainsString('Revised Book', (string) $denial->getBody());
                self::assertSame($digest, hash_file('sha256', $file));
                self::assertSame($original, new BookStore($file)->find($id));
            }

            $edited = $kernel->handle(new ServerRequest(
                'PATCH',
                $path,
                $headers + ['X-API-Key' => $editorKey],
                Stream::fromString($patch),
            ));
            self::assertSame(200, $edited->getStatusCode());
            self::assertSame(['title' => 'Revised Book', 'price' => 2500], new BookStore($file)->find($id));
            self::assertSame($other, new BookStore($file)->find($otherId));
            self::assertCatalogAudit($auditFile, [$unknownKey, $readerKey, $editorKey], (string) $id);
        } finally {
            unlink($file);
            if (is_file($auditFile)) {
                unlink($auditFile);
            }
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function deniedCatalogWrites(): iterable
    {
        foreach (['POST', 'DELETE'] as $method) {
            yield $method . ' without credentials' => [$method, 'anonymous', 401];
            yield $method . ' with an unknown key' => [$method, 'unknown', 401];
            yield $method . ' with a read-only key' => [$method, 'reader', 403];
        }
    }

    #[Test]
    #[DataProvider('deniedCatalogWrites')]
    public function unauthorisedCatalogWritesLeaveTheWholeStoreUnchanged(string $method, string $actor, int $expectedStatus): void
    {
        $file = tempnam(sys_get_temp_dir(), 'books-denial-');
        self::assertIsString($file);

        try {
            self::assertNotFalse(file_put_contents($file, '{"next":1,"records":[]}'));
            $store = new BookStore($file);
            $store->add(['title' => 'Existing Book', 'price' => 2500]);
            $before = file_get_contents($file);
            self::assertIsString($before);
            $reader = bin2hex(random_bytes(16));
            $unknown = bin2hex(random_bytes(16));
            $kernel = self::catalogKernel($store, ['reader' => ['key' => $reader, 'roles' => ['reader']]]);
            $headers = match ($actor) {
                'reader' => ['X-API-Key' => $reader],
                'unknown' => ['X-API-Key' => $unknown],
                default => [],
            };
            $path = $method === 'POST' ? '/books' : '/books/1';
            $payload = $method === 'POST' ? '{"title":"Denied Draft","price":1500}' : '';
            if ($method === 'POST') {
                $headers['Content-Type'] = 'application/json';
            }

            $response = $kernel->handle(new ServerRequest($method, $path, $headers, Stream::fromString($payload)));
            self::assertSame($expectedStatus, $response->getStatusCode());
            self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
            self::assertStringNotContainsString($reader, (string) $response->getBody());
            self::assertStringNotContainsString($unknown, (string) $response->getBody());
            self::assertSame($before, file_get_contents($file));
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function editorsCreateBooksButOnlyAdminsCanDeleteThem(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'books-role-');
        self::assertIsString($file);
        try {
            self::assertNotFalse(file_put_contents($file, '{"next":1,"records":[]}'));
            $store = new BookStore($file);
            $editor = bin2hex(random_bytes(16));
            $admin = bin2hex(random_bytes(16));
            $kernel = self::catalogKernel($store, [
                'editor' => ['key' => $editor, 'roles' => ['editor']],
                'admin' => ['key' => $admin, 'roles' => ['editor', 'admin']],
            ]);
            $created = $kernel->handle(new ServerRequest(
                'POST',
                '/books',
                ['X-API-Key' => $editor, 'Content-Type' => 'application/json'],
                Stream::fromString('{"title":"New Book","price":2500}'),
            ));
            self::assertSame(201, $created->getStatusCode());
            $path = $created->getHeaderLine('Location');
            self::assertSame('/books/1', $path);
            $denied = $kernel->handle(new ServerRequest('DELETE', $path, ['X-API-Key' => $editor]));
            self::assertSame(403, $denied->getStatusCode());
            self::assertSame([1 => ['title' => 'New Book', 'price' => 2500]], new BookStore($file)->all());
            $updated = $kernel->handle(new ServerRequest(
                'PATCH',
                $path,
                ['X-API-Key' => $admin, 'Content-Type' => 'application/merge-patch+json'],
                Stream::fromString('{"price":3000}'),
            ));
            self::assertSame(200, $updated->getStatusCode());
            self::assertSame(['title' => 'New Book', 'price' => 3000], new BookStore($file)->find(1));
            $deleted = $kernel->handle(new ServerRequest('DELETE', $path, ['X-API-Key' => $admin]));
            self::assertSame(204, $deleted->getStatusCode());
            self::assertSame([], new BookStore($file)->all());

            $createdByAdmin = $kernel->handle(new ServerRequest(
                'POST',
                '/books',
                ['X-API-Key' => $admin, 'Content-Type' => 'application/json'],
                Stream::fromString('{"title":"Admin Book","price":2500}'),
            ));
            self::assertSame(201, $createdByAdmin->getStatusCode());
            self::assertSame([2 => ['title' => 'Admin Book', 'price' => 2500]], new BookStore($file)->all());
        } finally {
            unlink($file);
        }
    }

    /** @param list<string> $credentials */
    private static function assertCatalogAudit(string $path, array $credentials, string $bookId): void
    {
        $log = file_get_contents($path);
        self::assertIsString($log);
        foreach ($credentials as $credential) {
            self::assertStringNotContainsString($credential, $log);
        }
        self::assertStringNotContainsString('Revised Book', $log);
        $authentication = [];
        $decisions = [];
        $authenticatedTraces = [];
        $authenticatedDecisionTraces = [];
        foreach (explode("\n", trim($log)) as $line) {
            /** @var array{level: string, 'trace.id'?: string, context?: array<string, string|bool>} $entry */
            $entry = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $context = $entry['context'] ?? [];
            $type = $context['event.type'] ?? '';
            if (is_string($type) && str_starts_with($type, 'authn.')) {
                $authentication[] = [$type, $entry['level'], $context['authn.scheme'] ?? null, $context['authn.reason'] ?? null];
            }
            if ($type === 'authn.succeeded') {
                $trace = $entry['trace.id'] ?? '';
                self::assertNotSame('', $trace);
                $authenticatedTraces[] = $trace;
            }
            if ($type === 'authz.decision') {
                $decisions[] = [$context['authz.decision'] ?? null, $context['authz.action'] ?? null, $context['authz.resource_type'] ?? null, $context['authz.resource_id'] ?? null];
                if (($context['actor.anonymous'] ?? null) === false) {
                    $authenticatedDecisionTraces[] = $entry['trace.id'] ?? null;
                }
            }
        }
        self::assertSame([
            ['authn.failed', 'Warning', 'ApiKey', 'InvalidApiKey'],
            ['authn.succeeded', 'Info', 'ApiKey', null],
            ['authn.succeeded', 'Info', 'ApiKey', null],
        ], $authentication);
        self::assertSame([
            ['Denied', 'book.update', 'book', $bookId],
            ['Denied', 'book.update', 'book', $bookId],
            ['Granted', 'book.update', 'book', $bookId],
        ], $decisions);
        self::assertSame($authenticatedTraces, $authenticatedDecisionTraces);
    }

    /** @param array<string, array{key: string, roles: list<string>}> $keys */
    private static function catalogKernel(BookStore $store, array $keys, string $auditFile = 'php://memory'): HttpKernel
    {
        $container = new Container();
        self::provider($auditFile)->register($container);
        new AuthServiceProvider($keys)->register($container);
        $authn = $container->get(HttpAuthenticationMiddleware::class);
        $authz = $container->get(AuthorizationMiddleware::class);
        $tracing = $container->get(TracingMiddleware::class);
        self::assertInstanceOf(HttpAuthenticationMiddleware::class, $authn);
        self::assertInstanceOf(AuthorizationMiddleware::class, $authz);
        self::assertInstanceOf(TracingMiddleware::class, $tracing);
        /** @var mixed $routes */
        $routes = require \dirname(__DIR__, 2) . '/config/routes.php';
        self::assertInstanceOf(RouteRegistry::class, $routes);
        $resource = BookResource::create($store);

        return new HttpKernel(new RouterRequestHandler(
            router: $routes,
            resolver: static fn(mixed $handler): mixed => match ($handler) {
                [BookResource::class, 'show'] => $resource->show(...),
                [BookResource::class, 'add'] => $resource->add(...),
                [BookResource::class, 'update'] => $resource->update(...),
                [BookResource::class, 'remove'] => $resource->remove(...),
                default => $handler,
            },
        ), [new ProblemDetailsMiddleware(), $tracing, $authn, $authz]);
    }

    #[Test]
    public function aCredentialBackendFailureNeverReachesTheWrite(): void
    {
        $validator = new class implements TokenValidator {
            #[\Override]
            public function supports(Credential $credential): bool
            {
                return true;
            }

            #[\Override]
            public function validate(Credential $credential): ValidationResult
            {
                throw new \RuntimeException('internal-security-fixture-detail');
            }
        };
        $provider = self::provider();

        [$response, $writes] = self::request($provider->tracerFactory(), self::authentication($provider, $validator));

        self::assertSame(503, $response->getStatusCode());
        self::assertProblemWithoutWrite($response, $writes);
    }

    #[Test]
    public function aPolicyFailureNeverReachesTheWriteEvenForAnAuthenticatedEditor(): void
    {
        $provider = self::provider();
        $failedPolicy = new class implements Policy {
            #[\Override]
            public function evaluate(AuthorizationContext $context): AuthorizationResult
            {
                throw new \RuntimeException('internal-security-fixture-detail');
            }

            #[\Override]
            public function appliesTo(AuthorizationContext $context): bool
            {
                return true;
            }

            #[\Override]
            public function policyName(): string
            {
                return 'fixture-unavailable-book-policy';
            }
        };
        $logger = $provider->loggerFactory();
        $authorization = new AuthorizationMiddleware(
            authorizer: new LayeredAuthorizer(
                policies: new PolicyRegistry()->withTypePolicy('book', $failedPolicy),
                audit: new LoggingBridge(info: $logger->info(...), warning: $logger->warning(...)),
            ),
            context: static fn(ServerRequestInterface $request, Identity $identity): AuthorizationContext => new AuthorizationContext(
                identity: $identity,
                action: 'book.update',
                resource: ResourceIdentifier::of('book', '1'),
            ),
        );

        [$response, $writes] = self::request(
            $provider->tracerFactory(),
            self::authentication($provider, ApiKeyValidator::fromPlaintext([
                'editor' => ['key' => self::FIXTURE_KEY, 'roles' => ['editor']],
            ])),
            $authorization,
        );

        self::assertSame(500, $response->getStatusCode());
        self::assertProblemWithoutWrite($response, $writes);
    }

    private static function provider(string $stream = 'php://memory'): ObservabilityServiceProvider
    {
        return new ObservabilityServiceProvider([
            'service_name' => 'books-fail-closed-assurance',
            'logging' => ['stream' => $stream],
        ]);
    }

    private static function authentication(ObservabilityServiceProvider $provider, TokenValidator $validator): HttpAuthenticationMiddleware
    {
        return new HttpAuthenticationMiddleware(
            authenticator: new AuditedAuthenticator(
                inner: new AuthenticationPipeline(new HttpCredentialExtractor(), $validator, new ClaimsIdentityProvider()),
                logger: $provider->loggerFactory(),
            ),
            responseFactory: new HttpFactory(),
            optional: true,
            realm: 'books',
        );
    }

    /** @return array{ResponseInterface, int} */
    private static function request(Tracer $tracer, MiddlewareInterface ...$security): array
    {
        $write = new class implements RequestHandlerInterface {
            public int $count = 0;

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                ++$this->count;

                return new HttpFactory()->createResponse(201);
            }
        };
        $kernel = new HttpKernel($write, [
            new ProblemDetailsMiddleware(),
            new TracingMiddleware($tracer),
            ...array_values($security),
        ]);
        $response = $kernel->handle(new ServerRequest(
            'PATCH',
            '/books/1',
            ['Content-Type' => 'application/merge-patch+json', 'X-API-Key' => self::FIXTURE_KEY],
            Stream::fromString('{"title":"Fixture Book"}'),
        ));

        self::assertNull($tracer->activeSpan());

        return [$response, $write->count];
    }

    private static function assertProblemWithoutWrite(ResponseInterface $response, int $writes): void
    {
        self::assertSame(0, $writes, 'The write handler must never run after a security dependency fails.');
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertStringNotContainsString(self::FIXTURE_KEY, (string) $response->getBody());
        self::assertStringNotContainsString(self::FAULT_DETAIL, (string) $response->getBody());
    }
}
