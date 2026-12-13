<?php

declare(strict_types=1);

use KaririCode\Framework\Enum\Environment;
use Nyholm\Psr7\ServerRequest;

if (PHP_SAPI !== 'cli-server'
    || ($_SERVER['SERVER_NAME'] ?? '') !== '127.0.0.1'
    || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:' . $_SERVER['SERVER_PORT']) {
    http_response_code(403);
    exit;
}
require __DIR__ . '/local.php';
require __DIR__ . '/bootstrap.php';

[$kernel] = bootOrders(Environment::Local);
$response = $kernel->handle(new ServerRequest($_SERVER['REQUEST_METHOD'], 'http://localhost' . $_SERVER['REQUEST_URI']));
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header($name . ': ' . $value, false);
    }
}
echo $response->getBody();
