<?php

declare(strict_types=1);

use App\Flow\PlaceOrder\PlaceOrderHttp;
use App\Flow\Subscribe\SubscribeHttp;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Router\Core\RouteRegistry;

// One line per HTTP edge. kcli make:flow <Name> --http=POST:/path writes
// the edge; add its line here.
return new RouteRegistry()
    ->get('/health', static fn (): Response => new Response(headers: ['Content-Type' => 'application/json'], body: Stream::fromString('{"status":"ok"}')))
    ->post('/subscriptions', SubscribeHttp::class)
    ->post('/orders', PlaceOrderHttp::class);
