<?php

declare(strict_types=1);

namespace App\Tests\Auth;

use App\Auth\AuthServiceProvider;
use App\Resource\Book\BookResource;
use App\Resource\Book\BookStore;
use KaririCode\Authenticator\AuthenticationPipeline;
use KaririCode\Authenticator\Contract\Credential;
use KaririCode\Authenticator\Contract\TokenValidator;
use KaririCode\Authenticator\Core\Extractor\HttpCredentialExtractor;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Core\Result\ValidationResult;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Integration\Http\AuthorizationMiddleware;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Message\Uri;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use RuntimeException;

/** The writes of /books over HTTP: who may do them, and what a refusal leaves in the store. */
#[Group('fail-closed')]
final class GuardedWritesTest extends TestCase
{
    private const array BOOK = ['title' => 'Dom Casmurro', 'price' => 2500];

    private string $file = '';
    private string $audit = '';
    private string $previousLog = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/guarded-books-' . bin2hex(random_bytes(6)) . '.json';
        $this->audit = $this->file . '.log';
        $this->previousLog = (string) ini_set('error_log', $this->audit);
        new BookStore($this->file)->add(self::BOOK);
    }

    #[\Override]
    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousLog);
        foreach (array_filter([$this->file, $this->audit], is_file(...)) as $file) {
            unlink($file);
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function refusedWrites(): iterable
    {
        foreach (['POST', 'PATCH', 'DELETE'] as $method) {
            yield $method . ' without a key' => [$method, '', 401];
            yield $method . ' with an unknown key' => [$method, 'unknown-key', 401];
            yield $method . ' with the key of a reader' => [$method, 'reader-key', 403];
        }

        yield 'DELETE with the key of an editor' => ['DELETE', 'editor-key', 403];
    }

    #[Test]
    #[DataProvider('refusedWrites')]
    public function aRefusedWriteLeavesTheStoreAsItWas(string $method, string $key, int $status): void
    {
        $before = file_get_contents($this->file);

        $response = $this->send($method, $key, ['title' => 'Refused Draft', 'price' => 1]);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertStringNotContainsString('Refused Draft', (string) $response->getBody());
        self::assertSame($before, file_get_contents($this->file));

        // The refusal is in the log, and the key is neither there nor in the answer.
        $audit = is_file($this->audit) ? (string) file_get_contents($this->audit) : '';
        self::assertSame($status === 403 || $key === '', str_contains($audit, 'Authorization denied'));
        if ($key !== '') {
            self::assertStringNotContainsString($key, $audit . (string) $response->getBody());
        }
    }

    /** The router reads //books as /books, so a decision that reads the path itself would miss these. */
    #[Test]
    #[TestWith(['POST', '//books'])]
    #[TestWith(['PATCH', '//books/1'])]
    #[TestWith(['DELETE', '///books/1'])]
    public function theSameRouteWrittenAnotherWayIsRefusedToo(string $method, string $path): void
    {
        $before = file_get_contents($this->file);

        self::assertSame(401, $this->send($method, '', ['title' => 'Refused Draft', 'price' => 1], path: $path)->getStatusCode());
        self::assertSame(403, $this->send($method, 'reader-key', ['title' => 'Refused Draft', 'price' => 1], path: $path)->getStatusCode());
        self::assertSame($before, file_get_contents($this->file));
    }

    #[Test]
    public function anEditorAddsAndUpdatesAndOnlyAnAdminRemoves(): void
    {
        $added = $this->send('POST', 'editor-key', ['title' => 'Iracema', 'price' => 3000]);
        self::assertSame(201, $added->getStatusCode());
        self::assertSame('/books/2', $added->getHeaderLine('Location'));

        self::assertSame(200, $this->send('PATCH', 'editor-key', ['price' => 2700])->getStatusCode());
        self::assertSame(['title' => 'Dom Casmurro', 'price' => 2700], new BookStore($this->file)->find(1));

        self::assertSame(204, $this->send('DELETE', 'admin-key')->getStatusCode());
        self::assertSame([2 => ['title' => 'Iracema', 'price' => 3000]], new BookStore($this->file)->all());
    }

    #[Test]
    public function aKeyStoreThatFailsNeverReachesTheWrite(): void
    {
        $before = file_get_contents($this->file);
        $unavailable = new class implements TokenValidator {
            #[\Override]
            public function supports(Credential $credential): bool
            {
                return true;
            }

            #[\Override]
            public function validate(Credential $credential): ValidationResult
            {
                throw new RuntimeException('The key store at 10.0.0.7 did not answer.');
            }
        };

        $response = $this->send('DELETE', 'admin-key', authentication: new HttpAuthenticationMiddleware(
            authenticator: new AuthenticationPipeline(new HttpCredentialExtractor(), $unavailable, new ClaimsIdentityProvider()),
            responseFactory: new HttpFactory(),
            optional: true,
            realm: 'books',
        ));

        self::assertSame(503, $response->getStatusCode());
        self::assertStringNotContainsString('10.0.0.7', (string) $response->getBody());
        self::assertSame($before, file_get_contents($this->file));
    }

    /** @param array<string, mixed> $fields */
    private function send(string $method, string $key, array $fields = [], ?MiddlewareInterface $authentication = null, ?string $path = null): ResponseInterface
    {
        $container = new Container();
        new AuthServiceProvider([
            'reader' => ['key' => 'reader-key', 'roles' => ['reader']],
            'editor' => ['key' => 'editor-key', 'roles' => ['editor']],
            'admin' => ['key' => 'admin-key', 'roles' => ['editor', 'admin']],
        ])->register($container);
        if ($authentication !== null) {
            $container->instance(HttpAuthenticationMiddleware::class, $authentication);
        }
        $authenticates = $container->get(HttpAuthenticationMiddleware::class);
        $authorizes = $container->get(AuthorizationMiddleware::class);
        self::assertInstanceOf(MiddlewareInterface::class, $authenticates);
        self::assertInstanceOf(MiddlewareInterface::class, $authorizes);

        /** @var RouteRegistry $routes */
        $routes = require \dirname(__DIR__, 2) . '/config/routes.php';
        $books = BookResource::create(new BookStore($this->file));
        $kernel = new HttpKernel(
            new RouterRequestHandler($routes, static fn(mixed $handler): mixed => match ($handler) {
                [BookResource::class, 'add'] => $books->add(...),
                [BookResource::class, 'update'] => $books->update(...),
                [BookResource::class, 'remove'] => $books->remove(...),
                AuthorizationMiddleware::class => $authorizes,
                default => $handler,
            }),
            [new ProblemDetailsMiddleware(), $authenticates],
        );

        return $kernel->handle(new ServerRequest(
            $method,
            new Uri()->withPath($path ?? ($method === 'POST' ? '/books' : '/books/1')),
            ['Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json', ...($key === '' ? [] : ['X-API-Key' => $key])],
            Stream::fromString($fields === [] ? '' : json_encode($fields, JSON_THROW_ON_ERROR)),
        ));
    }
}
