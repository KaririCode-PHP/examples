<?php

declare(strict_types=1);

// HTTP, SSE, webhooks, WebSocket and SMTP against servers in other containers.

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use EcosystemLab\Peer;
use KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry;
use KaririCode\Email\Address;
use KaririCode\Email\Core\Smtp\SmtpSettings;
use KaririCode\Email\Core\Smtp\SmtpTransport;
use KaririCode\Email\Email;
use KaririCode\RateLimiter\Core\RateLimiterRegistry;
use KaririCode\ServiceClient\Contract\Interceptor;
use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\Core\MapServiceResolver;
use KaririCode\ServiceClient\Core\ServiceClient;
use KaririCode\ServiceClient\Core\ServiceClientFactory;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\Core\Transport\SseTransport;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Integration\CircuitBreakerBridge;
use KaririCode\ServiceClient\Integration\RateLimiterBridge;
use KaririCode\ServiceClient\ValueObject\Backoff;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Signer;
use KaririCode\Webhook\WebhookMessage;

$client = static function (string $address, Interceptor ...$interceptors): ServiceClient {
    [$host, $port] = explode(':', $address);
    $transports = new TransportRegistry();
    $transports->registerTransport(new HttpTransport());
    $transports->registerStreamingTransport(new SseTransport());
    $resolver = new MapServiceResolver();

    foreach (Protocol::cases() as $protocol) {
        $resolver->register('web-' . strtolower($protocol->name), new ServiceEndpoint($host, (int) $port, $protocol, tls: false));
    }
    $factory = ServiceClientFactory::create()->withResolver($resolver)->withTransports($transports);

    foreach ($interceptors as $interceptor) {
        $factory = $factory->addGlobalInterceptor($interceptor);
    }

    return $factory->build();
};
$get = static fn(string $path): ServiceRequest => ServiceRequest::http('web-http', 'GET', $path);

return [
    'HTTP: a request and its JSON answer' => ['LAB_WEB', static function (string $address) use ($client): string {
        $answer = $client($address)->call(ServiceRequest::http('web-http', 'POST', '/echo', ['sku' => 'olá']))->response;
        Check::same([200, ['method' => 'POST', 'body' => ['sku' => 'olá']]], [$answer->statusCode, $answer->json()], 'The echo');

        return 'kariricode/service-client';
    }],
    'HTTP: a slow server is left at the timeout' => ['LAB_WEB', static function (string $address) use ($client, $get): string {
        $start = hrtime(true);
        $failure = Check::refused(ServiceClientException::class, static fn() => $client($address)->call($get('/slow')->withTimeout(0.3)), 'An answer that takes 2 s');
        $elapsed = (hrtime(true) - $start) / 1e6;
        Check::that($elapsed < 1000, 'Left in less than a second, not in ' . round($elapsed) . ' ms');

        return $failure::class . ' in ' . round($elapsed) . ' ms';
    }],
    'HTTP: a retry reaches the service that came back' => ['LAB_WEB', static function (string $address) use ($client, $get): string {
        $result = $client($address, new RetryInterceptor(maxAttempts: 3, backoff: new Backoff(baseDelayMs: 10)))->call($get('/flaky?key=' . bin2hex(random_bytes(6))));
        Check::same([200, 3], [$result->response->statusCode, $result->attemptCount], 'Status and attempts');

        return '503, 503, 200';
    }],
    'HTTP: an open circuit stops calling the service' => ['LAB_WEB', static function (string $address) use ($client, $get): string {
        $breaker = LabApplication::boot(LabConfiguration::build())->get(CircuitBreakerRegistry::class)->get('web');
        $guarded = $client($address, new CircuitBreakerBridge($breaker));
        $key = bin2hex(random_bytes(6));

        for ($call = 0; $call < 6; ++$call) {
            try {
                $guarded->call($get('/down?key=' . $key));
            } catch (Throwable $refusal) {
                $last = $refusal;
            }
        }
        Check::that($breaker->isOpen(), 'Open after the configured failures');
        Check::same(2, Peer::json("http://{$address}/calls?key={$key}")['calls'] ?? null, 'Calls the server received of 6');

        return isset($last) ? $last::class : 'no exception';
    }],
    'HTTP: a spent quota stops the call before the network' => ['LAB_WEB', static function (string $address) use ($client, $get): string {
        $limiter = LabApplication::boot(LabConfiguration::build())->get(RateLimiterRegistry::class)->get('api');
        $limited = $client($address, new RateLimiterBridge($limiter));

        for ($call = 0; $call < 3; ++$call) {
            Check::same(200, $limited->call($get('/health'))->response->statusCode, 'Call ' . $call);
        }

        $refused = $limited->call($get('/down?key=' . $key = bin2hex(random_bytes(6))))->response;
        Check::same(429, $refused->statusCode, 'The fourth call of a burst of three');
        Check::same(0, Peer::json("http://{$address}/calls?key={$key}")['calls'] ?? null, 'What the server received of it');

        return '429, Retry-After ' . $refused->header('Retry-After');
    }],
    'SSE: events arrive in order with their identifiers' => ['LAB_WEB', static function (string $address) use ($client): string {
        $events = iterator_to_array($client($address)->stream(ServiceRequest::sse('web-sse', '/events')), false);
        Check::same(3, count($events), 'Events');
        $written = json_encode($events, JSON_THROW_ON_ERROR);
        Check::that(strpos($written, 'first') < strpos($written, 'second') && strpos($written, 'second') < strpos($written, 'third'), 'In order');

        return 'emitted by sse, read by service-client';
    }],
    'Webhook: a signed message is accepted and a changed one refused' => ['LAB_WEB', static function (string $address): string {
        $message = WebhookMessage::create('stock.reserved', ['sku' => 'sku-1'], new DateTimeImmutable());
        $headers = new Signer()->headers($message, new DateTimeImmutable(), Secret::fromString((string) getenv('LAB_WEBHOOK_SECRET')));
        $send = static function (string $payload) use ($address, $headers): int {
            $lines = array_map(static fn(string $name, string $value): string => "{$name}: {$value}", array_keys($headers), $headers);
            @file_get_contents("http://{$address}/webhook", false, stream_context_create(['http' => ['method' => 'POST', 'header' => ['Content-Type: application/json', ...$lines], 'content' => $payload, 'ignore_errors' => true]]));

            return (int) explode(' ', http_get_last_response_headers()[0] ?? '0 0')[1];
        };
        Check::same(202, $send($message->payload), 'The message as signed');
        Check::same(401, $send(str_replace('sku-1', 'sku-2', $message->payload)), 'The message after a change');

        return '202 and 401';
    }],
    'WebSocket: a handshake, an echo and a foreign origin' => ['LAB_WEBSOCKET', static function (string $address): string {
        $handshake = static function (string $origin) use ($address): array {
            $socket = stream_socket_client('tcp://' . $address, timeout: 5) ?: throw new RuntimeException('No connection.');
            stream_set_timeout($socket, 5);
            fwrite($socket, "GET / HTTP/1.1\r\nHost: {$address}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nOrigin: {$origin}\r\nSec-WebSocket-Version: 13\r\nSec-WebSocket-Key: " . base64_encode(random_bytes(16)) . "\r\n\r\n");
            $status = (int) explode(' ', (string) fgets($socket))[1];

            while (($line = fgets($socket)) !== false && trim($line) !== '');

            return [$socket, $status];
        };
        Check::same(403, $handshake('http://other.test')[1], 'An origin that is not listed');
        [$socket, $status] = $handshake('http://lab.test');
        Check::same(101, $status, 'The listed origin');
        $mask = random_bytes(4);
        $text = 'olá';
        fwrite($socket, "\x81" . chr(0x80 | strlen($text)) . $mask . ($text ^ str_repeat($mask, 2)));
        $answer = (string) fread($socket, 2 + strlen($text));
        Check::same("\x81" . chr(strlen($text)) . $text, $answer, 'The echo');
        fclose($socket);

        return '101, echo and 403';
    }],
    'SMTP: the message arrives as it was written' => ['LAB_SMTP', static function (string $address): string {
        [$host, $port] = explode(':', $address);
        $subject = 'Reserva ' . bin2hex(random_bytes(6)) . ' à vista';
        $email = (new Email(new Address('lab@example.com'), $subject))->withTo(new Address('ana@example.net'))->withText("Olá\n.\nfim");
        (new SmtpTransport(SmtpSettings::unencrypted($host, (int) $port)))->send($email);
        $found = Peer::eventually(static fn(): ?array => Peer::json("http://{$host}:8025/api/v1/search?query=" . rawurlencode('subject:"' . $subject . '"'))['messages'][0] ?? null, 'The message in Mailpit');
        $message = Peer::json("http://{$host}:8025/api/v1/message/{$found['ID']}") ?? [];
        Check::same([$subject, 'ana@example.net', "Olá\n.\nfim"], [$message['Subject'], $message['To'][0]['Address'], rtrim(str_replace("\r\n", "\n", $message['Text']))], 'Subject, recipient and body');

        return 'read back from Mailpit';
    }],
    'SMTP: a closed port is a typed failure' => ['LAB_SMTP', static fn(string $address): string => Check::refused(KaririCode\Contract\Exception\ExceptionInterface::class, static fn() => (new SmtpTransport(SmtpSettings::unencrypted('127.0.0.1', 1)))->send((new Email(new Address('a@example.com'), 's'))->withTo(new Address('b@example.com'))->withText('t')), 'A closed port')::class],
];
