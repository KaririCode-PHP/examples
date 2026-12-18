<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use KaririCode\Examples\CheckoutRecovery\Checkout;
use KaririCode\Examples\CheckoutRecovery\ConfirmationEndpoint;

require __DIR__ . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/src/Checkout.php';
require_once dirname(__DIR__, 2) . '/src/ConfirmationEndpoint.php';

$checkout ??= new Checkout(Checkout::open(getenv('CHECKOUT_DB') ?: dirname(__DIR__, 2) . '/checkout.sqlite'));
$app = Application::configure(basePath: __DIR__)
    ->withRouting(using: static function () use ($checkout): void {
        Route::post('/confirmations', static function (Request $request) use ($checkout): JsonResponse {
            [$status, $body] = ConfirmationEndpoint::respond($checkout, $request->getContent());

            return new JsonResponse($body, $status, $status === 503 ? ['Retry-After' => '1'] : []);
        });
    })->create();
$app->handleRequest(Request::capture());
