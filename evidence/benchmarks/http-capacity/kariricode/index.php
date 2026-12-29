<?php

declare(strict_types=1);

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

require_once __DIR__ . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/catalog.php';

final readonly class CatalogProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(RouterRequestHandler::class, self::routes(...), singleton: true);
        $container->bind(ApplicationErrors::class, ApplicationErrors::class, singleton: true);
    }

    public function boot(): void {}

    private static function routes(): RouterRequestHandler
    {
        $catalog = new Catalog();
        $action = static function (ServerRequestInterface $request) use ($catalog): ResponseInterface {
            [$status, $data] = $catalog->respond(Catalog::connect(getenv('CAPACITY_DB') ?: ''),
                $request->getMethod(), (string) $request->getUri(), $request->getHeaderLine('Idempotency-Key'),
                $request->getBody()->getContents());
            return self::response($status, $data);
        };
        $routes = new RouteRegistry();
        $routes->get('/health', 'catalog', 'health')
            ->get('/products', 'catalog', 'list')
            ->get('/products/{id:int}', 'catalog', 'detail')
            ->post('/reservations', 'catalog', 'reserve');
        return new RouterRequestHandler($routes, static fn(string $name): Closure => $name === 'catalog'
            ? $action : throw new LogicException('Unbound route handler'));
    }

    public static function response(int $status, array $data): ResponseInterface
    {
        return new Response($status, headers: ['Content-Type' => 'application/json'],
            body: Stream::fromString(json_encode($data, JSON_THROW_ON_ERROR)));
    }
}

final readonly class ApplicationErrors implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            $response = $handler->handle($request);
            return $response->getStatusCode() === 404
                ? CatalogProvider::response(404, ['error' => 'not_found']) : $response;
        } catch (Throwable $e) {
            error_log($e->getMessage());
            return CatalogProvider::response(500, ['error' => 'internal_error']);
        }
    }
}

$container = new Container();
Application::create(__DIR__, Environment::Production, $container, [new CatalogProvider()])->boot();
$kernel = HttpKernel::fromContainer($container, RouterRequestHandler::class, [ApplicationErrors::class]);
$response = $kernel->handle(ServerRequest::fromGlobals());
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header($name . ': ' . $value, false);
    }
}
echo $response->getBody();
