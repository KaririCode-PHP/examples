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

/** Who is calling, by the key in X-API-Key, and whether BookPolicy lets them do what the route does. */
final readonly class AuthServiceProvider implements ServiceProvider
{
    /** @param array<string, array{key: string, roles: list<string>}> $clients */
    public function __construct(
        private array $clients,
    ) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->instance(HttpAuthenticationMiddleware::class, new HttpAuthenticationMiddleware(
            authenticator: new AuthenticationPipeline(
                extractor: new HttpCredentialExtractor(),
                validator: ApiKeyValidator::fromPlaintext($this->clients),
                identityProvider: new ClaimsIdentityProvider(),
            ),
            responseFactory: new HttpFactory(),
            optional: true,
            realm: 'books',
        ));
        $container->instance(AuthorizationMiddleware::class, new AuthorizationMiddleware(
            authorizer: new LayeredAuthorizer(
                policies: new PolicyRegistry()->withTypePolicy('book', new BookPolicy()),
                audit: new LoggingBridge(info: self::log(...), warning: self::log(...)),
            ),
            context: self::context(...),
        ));
    }

    #[\Override]
    public function boot(): void {}

    /** The name of the route is the action: books.add, books.update or books.remove. */
    private static function context(ServerRequestInterface $request, Identity $identity): AuthorizationContext
    {
        ['_route' => $route, 'id' => $id] = $request->getAttributes() + ['_route' => null, 'id' => null];

        return new AuthorizationContext(
            identity: $identity,
            action: \is_string($route) ? $route : 'unknown',
            resource: ResourceIdentifier::of('book', \is_scalar($id) ? (string) $id : ''),
        );
    }

    /** @param array<string, mixed> $context */
    private static function log(string $message, array $context): void
    {
        error_log($message . ' ' . json_encode($context, JSON_THROW_ON_ERROR));
    }
}
