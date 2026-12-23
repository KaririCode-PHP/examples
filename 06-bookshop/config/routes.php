<?php

declare(strict_types=1);

use App\Flow\PlaceOrder\PlaceOrderHttp;
use App\Flow\Subscribe\SubscribeHttp;
use App\Resource\Book\BookResource;
use KaririCode\Authorization\Integration\Http\AuthorizationMiddleware;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Router\Core\RouteRegistry;

// One line per HTTP edge. kcli make:flow <Name> --http=POST:/path writes
// the edge; add its line here.
return new RouteRegistry()
    ->get('/health', static fn (): Response => new Response(headers: ['Content-Type' => 'application/json'], body: Stream::fromString('{"status":"ok"}')))
    ->post('/subscriptions', SubscribeHttp::class)
    ->post('/orders', PlaceOrderHttp::class)
    ->get('/books', [BookResource::class, 'list'], 'books.list')
    ->post('/books', [BookResource::class, 'add'], 'books.add', [AuthorizationMiddleware::class])
    ->get('/books/{id:int}', [BookResource::class, 'show'], 'books.show')
    ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update', [AuthorizationMiddleware::class])
    ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove', [AuthorizationMiddleware::class]);
