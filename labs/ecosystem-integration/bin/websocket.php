<?php

declare(strict_types=1);

// The WebSocket server of the lab: it sends each message back.

use KaririCode\WebSocket\Contract\Connection;
use KaririCode\WebSocket\Contract\MessageHandler;
use KaririCode\WebSocket\Core\Handshake\HandshakeNegotiator;
use KaririCode\WebSocket\Core\Message\Message;
use KaririCode\WebSocket\Core\Server\WebSocketServer;

require_once __DIR__ . '/autoload.php';

$server = new WebSocketServer(new class implements MessageHandler {
    #[Override]
    public function onOpen(Connection $connection): void {}

    #[Override]
    public function onMessage(Connection $connection, Message $message): void
    {
        $connection->send($message);
    }

    #[Override]
    public function onClose(Connection $connection, int $code, string $reason): void {}

    #[Override]
    public function onError(Connection $connection, Throwable $error): void
    {
        error_log($error->getMessage());
    }
}, new HandshakeNegotiator(allowedOrigins: ['http://lab.test']));
pcntl_async_signals(true);
pcntl_signal(SIGTERM, static fn() => $server->stop());
$server->start('0.0.0.0', 8081);
