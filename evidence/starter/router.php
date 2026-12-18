<?php

declare(strict_types=1);

use KaririCode\Http\Core\Message\ServerRequest;

if (PHP_SAPI !== 'cli-server'
    || ($_SERVER['SERVER_NAME'] ?? '') !== '127.0.0.1'
    || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:' . $_SERVER['SERVER_PORT']) {
    http_response_code(403);
    exit;
}
require __DIR__ . '/local.php';
require __DIR__ . '/Boot.php';

try {
    $app = Starter::boot();
    $request = new ServerRequest($_SERVER['REQUEST_METHOD'], 'http://localhost' . $_SERVER['REQUEST_URI'],
        getallheaders(), \KaririCode\Http\Core\Message\Stream::fromString(file_get_contents('php://input')));
    $response = $app->kernel->handle($request);
} catch (Throwable) {
    $response = QuoteTransport::problem(500);
}
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header($name . ': ' . $value, false);
    }
}
echo $response->getBody();
