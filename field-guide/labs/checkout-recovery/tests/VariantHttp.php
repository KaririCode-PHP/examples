<?php

declare(strict_types=1);

namespace KaririCode\Examples\CheckoutRecovery;

require_once __DIR__ . '/JourneyHttp.php';

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class ConfirmPayment implements ServiceProvider
{
    public function __construct(private Checkout $checkout) {}

    public function register(BindableContainer $container): void
    {
        $container->bind(RouterRequestHandler::class, $this->routes(...), singleton: true);
    }

    public function boot(): void {}

    public function routes(): RouterRequestHandler
    {
        $routes = new RouteRegistry();
        $routes->post('/confirmations', $this->handle(...), 'checkout.confirm');

        return new RouterRequestHandler($routes, static fn (mixed $handler): mixed => $handler);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$status, $body] = ConfirmationEndpoint::respond($this->checkout, (string) $request->getBody());
        $variant = getenv('JOURNAL_VARIANT');
        [$status, $body] = (new JourneyReplayPolicy(is_string($variant) ? $variant : 'B'))->project($status, $body);
        $response = self::json($status, $body);

        return $status === 503 ? $response->withHeader('Retry-After', '1') : $response;
    }

    /** @param array<string, mixed> $body */
    private static function json(int $status, array $body): ResponseInterface
    {
        $factory = new HttpFactory();

        return $factory->createResponse($status)->withHeader('Content-Type', 'application/json')
            ->withBody($factory->createStream(json_encode($body, JSON_THROW_ON_ERROR)));
    }
}

function serve(Checkout $checkout): void
{
    $container = new Container();
    Application::create(dirname(__DIR__), Environment::Production, $container, [new ConfirmPayment($checkout)])->boot();
    $response = HttpKernel::fromContainer($container, RouterRequestHandler::class)->handle(ServerRequest::fromGlobals());
    http_response_code($response->getStatusCode());
    foreach ($response->getHeaders() as $name => $values) {
        foreach ($values as $value) {
            header($name . ': ' . $value, false);
        }
    }
    echo $response->getBody();
}
