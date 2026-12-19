<?php

declare(strict_types=1);

namespace App\Tests;

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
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

    private static function kernel(): HttpKernel
    {
        $kernel = require \dirname(__DIR__) . '/config/http.php';
        self::assertInstanceOf(HttpKernel::class, $kernel);

        return $kernel;
    }
}
