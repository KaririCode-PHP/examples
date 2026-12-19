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
    ) {
    }

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->instance(HttpAuthenticationMiddleware::class, new HttpAuthenticationMiddleware(
            authenticator: new AuthenticationPipeline(
                extractor: new HttpCredentialExtractor(),
                validator: ApiKeyValidator::fromPlaintext($this->keys),
                identityProvider: new ClaimsIdentityProvider(),
            ),
            responseFactory: new HttpFactory(),
            optional: true,
            realm: 'books',
        ));
        $container->instance(AuthorizationMiddleware::class, new AuthorizationMiddleware(
            authorizer: new LayeredAuthorizer(
                policies: new PolicyRegistry()->withTypePolicy('book', new BookPolicy()),
                audit: new LoggingBridge(
                    info: static function (): void {
                    },
                    warning: static function (string $message): void {
                        error_log($message);
                    },
                ),
            ),
            context: self::context(...),
        ));
    }

    #[\Override]
    public function boot(): void
    {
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
