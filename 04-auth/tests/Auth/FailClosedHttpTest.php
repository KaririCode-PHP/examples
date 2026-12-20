<?php

declare(strict_types=1);

namespace App\Tests\Auth;

use App\Auth\AuditedAuthenticator;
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
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\Middleware\TracingMiddleware;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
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
                action: 'book.add',
                resource: ResourceIdentifier::of('book', ''),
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
            'POST',
            '/books',
            ['Content-Type' => 'application/json', 'X-API-Key' => self::FIXTURE_KEY],
            Stream::fromString('{"title":"Fixture Book","price":2500}'),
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
