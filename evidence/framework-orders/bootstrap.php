<?php

declare(strict_types=1);

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

require_once __DIR__ . '/vendor/autoload.php';

final readonly class Orders implements RequestHandlerInterface
{
    private const array CATALOG = [
        '/health' => ['status' => 'ok'],
        '/orders/1' => ['id' => 1, 'totalCentavos' => 1250, 'moeda' => 'BRL'],
    ];

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $record = self::CATALOG[$request->getUri()->getPath()] ?? null;
        $headers = ['Content-Type' => 'application/json'];
        if ($record === null) {
            return new Response(404, '', $headers, \KaririCode\Http\Core\Message\Stream::fromString('{"error":"Not Found"}'));
        }
        if ($request->getMethod() !== 'GET') {
            return new Response(405, '', $headers + ['Allow' => 'GET'], \KaririCode\Http\Core\Message\Stream::fromString('{"error":"Method Not Allowed"}'));
        }

        return new Response(200, '', $headers, \KaririCode\Http\Core\Message\Stream::fromString(json_encode($record, JSON_THROW_ON_ERROR)));
    }
}

final class OrdersProvider implements ServiceProvider
{
    public int $registrations = 0;
    public int $boots = 0;

    public function register(BindableContainer $container): void
    {
        ++$this->registrations;
        $container->bind(Orders::class, Orders::class, singleton: true);
    }

    public function boot(): void
    {
        ++$this->boots;
    }
}

function bootOrders(Environment $environment): array
{
    $container = new Container();
    $provider = new OrdersProvider();
    $application = Application::create(__DIR__, $environment, $container, [$provider]);
    $report = $application->boot();

    return [HttpKernel::fromContainer($container, Orders::class), $report, $provider];
}
