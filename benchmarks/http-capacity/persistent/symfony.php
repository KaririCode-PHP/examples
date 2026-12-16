<?php

declare(strict_types=1);

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;


final class CapacityKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return getenv('CAPACITY_CACHE_DIR') ?: __DIR__ . '/var/cache/' . $this->environment;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['handle_all_throwables' => true, 'router' => ['utf8' => true]]);
        $container->services()->set(CapacityController::class, CapacityController::class)->public();
        $container->services()->set(PDO::class, PDO::class)->factory([WalCheckpoint::class, 'writerConnection']);
        $container->services()->set(Catalog::class, Catalog::class)->factory([WalCheckpoint::class, 'catalog']);
        $container->services()->get(CapacityController::class)->args([
            new \Symfony\Component\DependencyInjection\Reference(PDO::class),
            new \Symfony\Component\DependencyInjection\Reference(Catalog::class),
        ]);
        $container->services()->set(CapacityErrors::class, CapacityErrors::class)->tag('kernel.event_listener', ['priority' => 32]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        foreach ([
            'health' => ['/health', 'GET'],
            'list' => ['/products', 'GET'],
            'detail' => ['/products/{id}', 'GET'],
            'reservation' => ['/reservations', 'POST'],
        ] as $name => [$path, $method]) {
            $routes->add($name, $path)->controller(CapacityController::class . '::handle')
                ->methods([$method])->requirements(['id' => '[1-9][0-9]{0,8}']);
        }
    }
}

final class CapacityController
{
    public function __construct(private readonly PDO $db, private readonly Catalog $catalog) {}

    public function handle(Request $request): JsonResponse
    {
        [$status, $data] = $this->catalog->respond(
            $this->db,
            $request->getMethod(), $request->getRequestUri(),
            $request->headers->get('Idempotency-Key', ''), $request->getContent(),
        );
        return new JsonResponse($data, $status);
    }
}

final class CapacityErrors
{
    public function __invoke(ExceptionEvent $event): void
    {
        if ($event->getThrowable() instanceof NotFoundHttpException) {
            $event->setResponse(new JsonResponse(['error' => 'not_found'], 404));
        }
    }
}

function bootSymfony(): Closure
{
    // This container compiles once for the process. The connection has the same per-worker lifetime as KaririCode's.
    $kernel = new CapacityKernel('prod', false);
    $kernel->boot();
    return static function (\Psr\Http\Message\ServerRequestInterface $incoming) use ($kernel): \Psr\Http\Message\ResponseInterface {
        $server = [];
        foreach ($incoming->getHeaders() as $key => $values) {
            $key = str_replace('-', '_', strtoupper($key));
            $server[in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_' . $key] = implode(', ', $values);
        }
        $request = Request::create((string) $incoming->getUri(), $incoming->getMethod(),
            [], [], [], $server, (string) $incoming->getBody());
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        return new \React\Http\Message\Response($response->getStatusCode(),
            $response->headers->all(), (string) $response->getContent());
    };
}
