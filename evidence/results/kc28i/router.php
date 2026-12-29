<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Runtime\Enum\DriverType;
use KaririCode\Runtime\Runtime;
use KaririCode\Runtime\ValueObject\WorkerConfig;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

if (PHP_SAPI !== 'cli-server' || ($_SERVER['SERVER_NAME'] ?? '') !== '127.0.0.1'
    || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:' . $_SERVER['SERVER_PORT']) {
    http_response_code(403);
    exit;
}
require __DIR__ . '/vendor/autoload.php';

$kernel = new HttpKernel(new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() !== 'POST' || $request->getUri()->getPath() !== '/echo') {
            return new Response(404);
        }
        $payload = $request->getBody()->getContents();
        return (new Response(200, '', ['Content-Type'=>'application/octet-stream'], Stream::fromString($payload)))
            ->withHeader('X-Trace', $request->getHeaderLine('X-Trace'));
    }
});
Runtime::boot(new WorkerConfig(DriverType::PhpFpm))->run($kernel);
