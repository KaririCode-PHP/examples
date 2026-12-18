<?php

declare(strict_types=1);

use KaririCode\Examples\CheckoutRecovery\Checkout;
use KaririCode\Examples\CheckoutRecovery\ConfirmationEndpoint;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

require __DIR__ . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/src/Checkout.php';
require_once dirname(__DIR__, 2) . '/src/ConfirmationEndpoint.php';

final class ConfirmationKernel extends Kernel
{
    use MicroKernelTrait;

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return getenv('CHECKOUT_CACHE') ?: parent::getCacheDir();
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['router' => ['utf8' => true]]);
        $container->services()->set(ConfirmAction::class, ConfirmAction::class)->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('confirm_payment', '/confirmations')->controller(ConfirmAction::class)->methods(['POST']);
    }
}

final class ConfirmAction
{
    public function __invoke(Request $request): JsonResponse
    {
        $checkout = $request->attributes->get('_checkout');
        if (!$checkout instanceof Checkout) {
            throw new LogicException('Missing local checkout fixture');
        }
        [$status, $body] = ConfirmationEndpoint::respond($checkout, $request->getContent());

        return new JsonResponse($body, $status, $status === 503 ? ['Retry-After' => '1'] : []);
    }
}

$checkout ??= new Checkout(Checkout::open(getenv('CHECKOUT_DB') ?: dirname(__DIR__, 2) . '/checkout.sqlite'));
$kernel = new ConfirmationKernel('prod', false);
$request = Request::createFromGlobals();
$request->attributes->set('_checkout', $checkout);
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
