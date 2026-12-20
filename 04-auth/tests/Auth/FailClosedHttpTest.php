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
        try {
            self::assertNotFalse(file_put_contents($file, '{"next":1,"records":[]}'));
            $store = new BookStore($file);
            $original = ['title' => 'Original Book', 'price' => 2500];
            $id = $store->add($original);
            $digest = hash_file('sha256', $file);
            self::assertIsString($digest);
            $readerKey = bin2hex(random_bytes(16));
            $editorKey = bin2hex(random_bytes(16));
            $kernel = self::catalogKernel($store, $readerKey, $editorKey);
            $path = '/books/' . $id;
            $initial = $kernel->handle(new ServerRequest('GET', $path));
            self::assertSame(200, $initial->getStatusCode());
            self::assertSame(404, $kernel->handle(new ServerRequest('GET', '/books/' . ($id + 1)))->getStatusCode());
            $tag = $initial->getHeaderLine('ETag');
            self::assertNotSame('', $tag);
            $headers = ['Content-Type' => 'application/merge-patch+json', 'If-Match' => $tag];
            $patch = '{"title":"Revised Book"}';

            foreach ([401 => $headers, 403 => $headers + ['X-API-Key' => $readerKey]] as $status => $requestHeaders) {
                $denial = $kernel->handle(new ServerRequest('PATCH', $path, $requestHeaders, Stream::fromString($patch)));
                self::assertSame($status, $denial->getStatusCode());
                self::assertSame('application/problem+json', $denial->getHeaderLine('Content-Type'));
                self::assertStringNotContainsString($readerKey, (string) $denial->getBody());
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
        } finally {
            unlink($file);
        }
    }

    private static function catalogKernel(BookStore $store, string $readerKey, string $editorKey): HttpKernel
    {
        $container = new Container();
        self::provider()->register($container);
        new AuthServiceProvider([
            'reader' => ['key' => $readerKey, 'roles' => ['reader']],
            'editor' => ['key' => $editorKey, 'roles' => ['editor']],
        ])->register($container);
        $authn = $container->get(HttpAuthenticationMiddleware::class);
        $authz = $container->get(AuthorizationMiddleware::class);
        self::assertInstanceOf(HttpAuthenticationMiddleware::class, $authn);
        self::assertInstanceOf(AuthorizationMiddleware::class, $authz);
        /** @var mixed $routes */
        $routes = require \dirname(__DIR__, 2) . '/config/routes.php';
        self::assertInstanceOf(RouteRegistry::class, $routes);
        $resource = BookResource::create($store);

        return new HttpKernel(new RouterRequestHandler(
            router: $routes,
            resolver: static fn(mixed $handler): mixed => match ($handler) {
                [BookResource::class, 'show'] => $resource->show(...),
                [BookResource::class, 'update'] => $resource->update(...),
                default => $handler,
            },
        ), [new ProblemDetailsMiddleware(), $authn, $authz]);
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

    private static function provider(): ObservabilityServiceProvider
    {
        return new ObservabilityServiceProvider([
            'service_name' => 'books-fail-closed-assurance',
            'logging' => ['stream' => 'php://memory'],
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
