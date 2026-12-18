<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;

/** @var RouteRegistry $routes */
$routes = require __DIR__ . '/routes.php';

// Every failure becomes RFC 9457 Problem Details: 404 and 405 from the
// router, 422 from a flow, 500 for the rest, which is also logged.
return new HttpKernel(
    handler: new RouterRequestHandler(
        router: $routes,
        resolver: static fn (mixed $handler): mixed => is_string($handler) && method_exists($handler, 'create') ? $handler::create() : $handler,
    ),
    middleware: [
        new ProblemDetailsMiddleware(report: static function (Throwable $error): void {
            error_log((string) $error);
        }),
    ],
);
