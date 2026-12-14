<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1'
    || $_SERVER['HTTP_HOST'] !== '127.0.0.1:' . $_SERVER['SERVER_PORT']
    || getenv('APP_ENV') !== 'benchmark') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/adapters.php';
$dispatch = adapter(getenv('BENCH_ADAPTER'));
[$status, $data] = $dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'],
    $_SERVER['HTTP_AUTHORIZATION'] ?? '', file_get_contents('php://input'));
header('X-Bench-OPcache: '.(function_exists('opcache_get_status') && opcache_get_status(false) ? 'on' : 'off'));
http_response_code($status);
header('Content-Type: application/json');
echo $data;
