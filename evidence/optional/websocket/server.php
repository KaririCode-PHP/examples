<?php

declare(strict_types=1);

use KaririCode\EventLoop\LoopFactory;
use KaririCode\WebSocket\Contract\{Connection, MessageHandler};
use KaririCode\WebSocket\Core\Handshake\HandshakeNegotiator;
use KaririCode\WebSocket\Core\Message\Message;
use KaririCode\WebSocket\Core\Server\{ServerOptions, WebSocketServer};

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/../authorize.php';

final class Quotes implements MessageHandler
{
    public int $closed = 0;
    public function onOpen(Connection $connection): void {}
    public function onClose(Connection $connection, int $code, string $reason): void { ++$this->closed; }
    public function onError(Connection $connection, Throwable $error): void { /* Session sends the protocol-specific close code. */ }

    public function onMessage(Connection $connection, Message $message): void
    {
        $input = $message->isText() ? json_decode($message->payload, true, 8) : null;
        $request = $connection->request();
        $reply = authorizedQuote($request->header('authorization') ?? '', $request->header('x-tenant') ?? '',
            is_array($input) ? $input : []);
        $connection->send(Message::text(json_encode($reply, JSON_THROW_ON_ERROR)));
    }
}

$handler = new Quotes();
$server = new WebSocketServer($handler, new HandshakeNegotiator(allowedOrigins: ['http://127.0.0.1']),
    new ServerOptions(maxPayloadSize: 1024, maxMessageSize: 1024, maxBufferedOutput: 4096, selectTimeout: .01));
$server->listen('127.0.0.1', 0);
echo $server->address(), PHP_EOL;
$loop = LoopFactory::create();
stream_set_blocking(STDIN, false);
$tick = $loop->repeat(.01, static function () use ($server, $loop) {
    $server->tick();
    if (fgets(STDIN) === "stop\n") {
        $loop->stop();
    }
});
try {
    $loop->run();
} finally {
    $loop->cancel($tick);
    $server->stop();
    echo json_encode(['closed'=>$handler->closed, 'active'=>$server->connections()->count(),
        'peak'=>memory_get_peak_usage(true)]), PHP_EOL;
}
