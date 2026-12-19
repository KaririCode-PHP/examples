<?php

declare(strict_types=1);

namespace App\Tests;

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    #[Test]
    public function answersTheHealthCheck(): void
    {
        $response = self::kernel()->handle(new ServerRequest('GET', '/health'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"status":"ok"}', (string) $response->getBody());
    }

    #[Test]
    public function answersAnUnknownRouteWithProblemDetails(): void
    {
        $response = self::kernel()->handle(new ServerRequest('GET', '/missing'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function resolvesTheRegisteredSubscriptionFlow(): void
    {
        $response = self::kernel()->handle(new ServerRequest(
            'POST',
            '/subscriptions',
            ['Content-Type' => 'application/json'],
            Stream::fromString('{"email":" Ana@Example.COM ","name":" Ana "}'),
        ));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            ['email' => 'ana@example.com', 'name' => 'Ana'],
            json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
        );
    }


    private static function kernel(): HttpKernel
    {
        $kernel = require \dirname(__DIR__) . '/config/http.php';
        self::assertInstanceOf(HttpKernel::class, $kernel);

        return $kernel;
    }
}
