<?php

declare(strict_types=1);

use KaririCode\Sse\Core\Emitter\SseEmitter;
use KaririCode\Sse\Event\SseEvent;
use KaririCode\Sse\Exception\StreamException;

if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1'
    || $_SERVER['HTTP_HOST'] !== '127.0.0.1:' . $_SERVER['SERVER_PORT']
    || $_SERVER['REQUEST_METHOD'] !== 'GET' || $_SERVER['REQUEST_URI'] !== '/events') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/../authorize.php';

$last = $_SERVER['HTTP_LAST_EVENT_ID'] ?? '0';
if (!preg_match('/^[0-6]$/D', $last)) {
    http_response_code(400);
    exit;
}
ignore_user_abort(true);
$stream = new SseEmitter();
$sent = 0;
try {
    for ($id = (int) $last + 1; $id <= 6; ++$id) {
        $quote = authorizedQuote($_SERVER['HTTP_AUTHORIZATION'] ?? '', $_SERVER['HTTP_X_TENANT'] ?? '',
            ['sku'=>'LIVRO-1', 'quantity'=>$id]);
        if (isset($quote['status'])) {
            if ($sent === 0) {
                http_response_code($quote['status']);
            } else {
                $stream->emit(SseEvent::named('error', json_encode($quote)));
            }
            return;
        }
        if ($sent === 0) {
            $stream->start();
        }
        $stream->emit(SseEvent::named('quote', json_encode($quote))->withId((string) $id));
        ++$sent;
        if (!$stream->isConnected()) {
            break;
        }
        usleep(80000);
    }
    if ($sent === 0) {
        http_response_code(204);
    }
} catch (StreamException) {
    // The client can resume from its last fully received event.
} finally {
    $stream->close();
    error_log(json_encode(['closed'=>true,'sent'=>$sent,'peak'=>memory_get_peak_usage(true)]));
}
