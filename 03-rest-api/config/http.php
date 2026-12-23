<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Log\LoggerInterface;

// In a function, so its variables are not those of who requires this file.
return (static function (): HttpKernel {
    $routes = require __DIR__ . '/routes.php';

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
            new ProblemDetailsMiddleware(report: static function (Throwable $error) use ($services): void {
                // Keep the event useful without copying exception text, stack, or input into logs.
                $type = get_debug_type($error);
                $report = static function (mixed $logger) use ($type): bool {
                    if (! $logger instanceof LoggerInterface) {
                        return false;
                    }
                    $logger->error('Unexpected HTTP failure', ['error.type' => $type]);

                    return true;
                };
                try {
                    $container = $services['container'];
                    if ($container->has(LoggerInterface::class) && $report($container->get(LoggerInterface::class))) {
                        return;
                    }
                } catch (Throwable) {
                    // A failed log sink must not replace the generic Problem Details response.
                }
                error_log('Unexpected HTTP failure [' . $type . ']');
            }),
            ...$packages,
        ],
    );
})();
