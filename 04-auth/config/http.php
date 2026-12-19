<?php

declare(strict_types=1);

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;
use Psr\Http\Server\MiddlewareInterface;

/** @var RouteRegistry $routes */
$routes = require __DIR__ . '/routes.php';

/** @var array{container: Container, commands: list<string>, middleware: list<string>} $services */
$services = require __DIR__ . '/container.php';

// The middleware of the packages that kcli add installed (config/packages/).
$packages = array_map(static function (string $id) use ($services): MiddlewareInterface {
    $middleware = $services['container']->get($id);
    assert($middleware instanceof MiddlewareInterface, $id . ' is not a PSR-15 middleware.');

    return $middleware;
}, $services['middleware']);

// Every failure becomes RFC 9457 Problem Details: 404 and 405 from the
// router, 422 from a flow, 500 for the rest, which is also logged. A route
// points to a class, or to [the class, one of its methods]: a callable
// static create() takes precedence; otherwise use the container.
return new HttpKernel(
    handler: new RouterRequestHandler(
        router: $routes,
        resolver: static function (mixed $handler) use ($services): mixed {
            $pair = is_array($handler) && array_is_list($handler) && count($handler) === 2;
            /** @var mixed $class */
            $class = $pair ? $handler[0] : $handler;

            if (! is_string($class) || ! class_exists($class)) {
                return $handler;
            }

            $factory = [$class, 'create'];
            if (method_exists($class, 'create') && is_callable($factory)) {
                /** @var mixed $instance */
                $instance = $factory();
            } else {
                /** @var mixed $instance */
                $instance = $services['container']->get($class);
            }

            return $pair && $handler[1] !== null ? [$instance, $handler[1]] : $instance;
        },
    ),
    middleware: [
        new ProblemDetailsMiddleware(report: static function (Throwable $error): void {
            error_log((string) $error);
        }),
        ...$packages,
    ],
);
