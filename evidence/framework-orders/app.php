<?php

declare(strict_types=1);

use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\ServerRequest;

if (PHP_SAPI !== 'cli-server') {
    throw new RuntimeException('Local development server only');
}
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
