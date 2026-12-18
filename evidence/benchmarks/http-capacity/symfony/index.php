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

require __DIR__ . '/vendor/autoload.php';
require dirname(__DIR__) . '/catalog.php';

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
    public function handle(Request $request): JsonResponse
    {
        [$status, $data] = (new Catalog())->respond(
            Catalog::connect(getenv('CAPACITY_DB') ?: ''),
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

$kernel = new CapacityKernel('prod', false);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
