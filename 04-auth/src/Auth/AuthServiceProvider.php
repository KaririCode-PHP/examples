<?php

declare(strict_types=1);

namespace App\Auth;

use KaririCode\Authenticator\AuthenticationPipeline;
use KaririCode\Authenticator\Core\Extractor\HttpCredentialExtractor;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Core\Validator\ApiKeyValidator;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Core\LayeredAuthorizer;
use KaririCode\Authorization\Core\PolicyRegistry;
use KaririCode\Authorization\Integration\Http\AuthorizationMiddleware;
use KaririCode\Authorization\Integration\LoggingBridge;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Security\Identity;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Observability\Contract\Logger;
use KaririCode\Observability\Contract\Tracer;
use KaririCode\Observability\Core\Middleware\TracingMiddleware;
use Psr\Http\Message\ServerRequestInterface;

/**
 * API keys for the writes of /books, and BookPolicy to decide them.
 *
 * The reads stay public: authentication is optional, and the authorization
 * middleware asks BookPolicy only about POST, PATCH and DELETE of /books.
 * A key comes in X-API-Key; config/packages/auth.php reads them from .env.
 */
final readonly class AuthServiceProvider implements ServiceProvider
{
    /** @param array<string, array{key: string, roles: list<string>}> $keys the key of each client and its roles */
    public function __construct(
        private array $keys,
    ) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(TracingMiddleware::class, static function () use ($container): TracingMiddleware {
            $tracer = $container->get(Tracer::class);
            if (!$tracer instanceof Tracer) {
                throw new \LogicException('The Observability provider must bind a tracer.');
            }

            return new TracingMiddleware($tracer);
        }, singleton: true);

        $container->bind(HttpAuthenticationMiddleware::class, fn(): HttpAuthenticationMiddleware => new HttpAuthenticationMiddleware(
            authenticator: new AuditedAuthenticator(
                inner: new AuthenticationPipeline(
                    extractor: new HttpCredentialExtractor(),
                    validator: ApiKeyValidator::fromPlaintext($this->keys),
                    identityProvider: new ClaimsIdentityProvider(),
                ),
                logger: self::logger($container->get(Logger::class)),
            ),
            responseFactory: new HttpFactory(),
            optional: true,
            realm: 'books',
        ), singleton: true);

        $container->bind(AuthorizationMiddleware::class, static function () use ($container): AuthorizationMiddleware {
            $logger = self::logger($container->get(Logger::class));

            return new AuthorizationMiddleware(
                authorizer: new LayeredAuthorizer(
                    policies: new PolicyRegistry()->withTypePolicy('book', new BookPolicy()),
                    audit: new LoggingBridge(info: $logger->info(...), warning: $logger->warning(...)),
                ),
                context: self::context(...),
            );
        }, singleton: true);
    }

    #[\Override]
    public function boot(): void {}

    private static function logger(mixed $service): Logger
    {
        return $service instanceof Logger
            ? $service
            : throw new \LogicException('The Observability provider must bind a logger.');
    }

    /** What the request asks to do with a book, or null for the requests that need no decision. */
    private static function context(ServerRequestInterface $request, Identity $identity): ?AuthorizationContext
    {
        if (preg_match('#\A/books(?:/(\d+))?\z#', $request->getUri()->getPath(), $match) !== 1) {
            return null;
        }

        $action = match ($request->getMethod()) {
            'POST' => 'book.add',
            'PATCH' => 'book.update',
            'DELETE' => 'book.remove',
            default => null,
        };

        return $action === null ? null : new AuthorizationContext(
            identity: $identity,
            action: $action,
            resource: ResourceIdentifier::of('book', $match[1] ?? ''),
        );
    }
}
