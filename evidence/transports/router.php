<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\{Response, ServerRequest};
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\RequestHandlerInterface;

if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1'
    || $_SERVER['HTTP_HOST'] !== '127.0.0.1:' . $_SERVER['SERVER_PORT']) {
    http_response_code(403);
    exit;
}
require __DIR__ . '/quote.php';
require __DIR__ . '/mutation.php';

final class QuoteRouter implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $request->getHeaderLine('Authorization');
        $tenant = $request->getHeaderLine('X-Tenant');
        $headers = ['Content-Type'=>'application/json'];
        if ($request->getMethod() !== 'POST') {
            return new Response(405, '', ['Allow'=>'POST']);
        }
        $body = json_decode((string) $request->getBody(), true);
        if (!is_array($body)) {
            return new Response(400);
        }
        try {
            $result = match ($request->getUri()->getPath()) {
                '/quote'=>quote($auth, $tenant, $body, 'http'),
                '/graphql'=>mutation($body, $auth, $tenant),
                default=>null,
            };
            return $result === null ? new Response(404) : new Response(200, '', $headers, \KaririCode\Http\Core\Message\Stream::fromString(json_encode($result, JSON_THROW_ON_ERROR)));
        } catch (QuoteError $error) {
            if ($error->getCode() === 401) {
                $headers['WWW-Authenticate'] = 'Bearer';
            }
            return new Response($error->getCode(), '', $headers, \KaririCode\Http\Core\Message\Stream::fromString(json_encode($error->extensions())));
        }
    }
}

try {
    $response = (new HttpKernel(new QuoteRouter()))->handle(new ServerRequest($_SERVER['REQUEST_METHOD'],
        'http://localhost' . $_SERVER['REQUEST_URI'], getallheaders(), \KaririCode\Http\Core\Message\Stream::fromString(file_get_contents('php://input'))));
} catch (Throwable) {
    $response = new Response(500);
}
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $key=>$values) {
    header($key . ': ' . implode(', ', $values));
}
echo $response->getBody();
