<?php

declare(strict_types=1);

require __DIR__ . '/catalog.php';

try {
    [$status, $json] = (new Catalog())->respond(
        Catalog::connect(getenv('CAPACITY_DB') ?: ''),
        $_SERVER['REQUEST_METHOD'],
        $_SERVER['REQUEST_URI'],
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '',
        file_get_contents('php://input'),
    );
} catch (Throwable $e) {
    error_log($e->getMessage());
    [$status, $json] = [500, ['error' => 'internal_error']];
}
http_response_code($status);
header('Content-Type: application/json');
echo json_encode($json, JSON_THROW_ON_ERROR);
