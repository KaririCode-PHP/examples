<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__ . '/vendor/autoload.php';
require dirname(__DIR__) . '/catalog.php';

$app = Application::configure(basePath: __DIR__)
    ->withRouting(using: static function (): void {
        $action = static function (Request $request): JsonResponse {
            [$status, $data] = (new Catalog())->respond(
                Catalog::connect(getenv('CAPACITY_DB') ?: ''),
                $request->getMethod(), $request->getRequestUri(),
                $request->headers->get('Idempotency-Key', ''), $request->getContent(),
            );
            return new JsonResponse($data, $status);
        };
        Route::get('/health', $action);
        Route::get('/products', $action);
        Route::get('/products/{id}', $action)->where('id', '[1-9][0-9]{0,8}');
        Route::post('/reservations', $action);
    })
    ->withExceptions(static function (Exceptions $exceptions): void {
        $exceptions->render(static function (HttpExceptionInterface $error): ?JsonResponse {
            return $error->getStatusCode() === 404 ? new JsonResponse(['error' => 'not_found'], 404) : null;
        });
    })
    ->create();

$app->handleRequest(Request::capture());
