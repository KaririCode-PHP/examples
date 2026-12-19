<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

final readonly class OrderIdentity
{
    public function __construct(public string $subject, public array $memberships) {}
}

final readonly class OrderAccess
{
    private const array ROLES = [
        'recipe-quote' => ['buyer', 'manager'],
        'transport-quote' => ['buyer', 'manager'],
        'operation-CotarPedido' => ['buyer', 'manager'],
        'postgres-orders' => ['manager'],
    ];

    public function __construct(private ResponseFactoryInterface&StreamFactoryInterface $messages, private array $identities, private string $ledger, private ?array $roles = null) {}

    public static function configured(ResponseFactoryInterface&StreamFactoryInterface $messages, ?array $roles = null): ?self
    {
        $profile = require __DIR__ . '/access-profile.php';
        if ($profile === 'demo' && $roles !== null) {
            $profile = 'protected';
        }
        if ($profile === 'demo') {
            return null;
        }
        if ($profile !== 'protected') {
            throw new StarterIssue('Invalid access profile.');
        }
        return self::protectedAccess($messages, $roles);
    }

    public static function protectedAccess(ResponseFactoryInterface&StreamFactoryInterface $messages, ?array $roles): self
    {
        $directory = getenv('ORDERS_ACCESS_DIR');
        if (!$directory || !str_starts_with($directory, '/')) {
            throw new StarterIssue('Set ORDERS_ACCESS_DIR to a private absolute directory.');
        }
        $data = json_decode(file_get_contents($directory . '/identities.json'), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || !$data) {
            throw new StarterIssue('Configure identities.json before serving.');
        }
        $identities = [];
        foreach ($data as $digest => $record) {
            if (!preg_match('/^[a-f0-9]{64}$/D', (string) $digest)
                || !is_string($record['subject'] ?? null) || $record['subject'] === ''
                || !is_array($record['memberships'] ?? null)) {
                throw new StarterIssue('Invalid identity record.');
            }
            $identities[$digest] = new OrderIdentity($record['subject'], $record['memberships']);
        }
        return new self($messages, $identities, $directory . '/quota.json', $roles);
    }

    public function http(ServerRequestInterface $request, string $operation, Closure $run): ResponseInterface
    {
        if (array_intersect(['identity', 'auth_result'], array_map('strtolower', array_keys($request->getAttributes())))) {
            return $this->deny(400, 'Reserved attribute');
        }
        // The shipped server accepts only loopback. Never trust forwarding headers.
        return $this->execute('loopback', $operation, $request->getHeaderLine('Authorization'),
            $request->getHeaderLine('X-Tenant'), $run);
    }

    public function console(string $operation, Closure $run): ResponseInterface
    {
        return $this->execute('console', $operation, 'Bearer ' . getenv('ORDERS_TOKEN'),
            (string) getenv('ORDERS_TENANT'), $run);
    }

    public function transport(string $authorization, string $tenant, Closure $run): ResponseInterface
    {
        return $this->execute("loopback", "transport-quote", $authorization, $tenant, $run);
    }

    private function execute(string $origin, string $operation, string $authorization, string $tenant,
        Closure $run): ResponseInterface
    {
        if ($denied = $this->limit('origin:' . $origin, 60)) {
            return $denied;
        }
        $identity = preg_match('/^Bearer ([a-zA-Z0-9._~-]+)$/iD', $authorization, $match)
            ? $this->identities[hash('sha256', $match[1])] ?? null : null;
        if (!$identity instanceof OrderIdentity) {
            return $this->deny(401, 'Authentication required')->withHeader('WWW-Authenticate', 'Bearer realm="orders"');
        }
        if ($denied = $this->limit('subject:' . $identity->subject, 10)) {
            return $denied;
        }
        $allowed = self::ROLES[$operation] ?? [];
        if ($this->roles !== null) {
            $allowed = array_intersect($allowed, $this->roles);
        }
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $tenant)
            || !in_array($identity->memberships[$tenant] ?? null, $allowed, true)) {
            return $this->deny(403, 'Forbidden');
        }
        return $operation === 'postgres-orders'
            ? $run(new AuthorizedOrders($tenant, $identity))
            : $run();
    }

    private function deny(int $status, string $title): ResponseInterface
    {
        return $this->messages->createResponse($status)
            ->withHeader('Content-Type', 'application/problem+json')
            ->withBody($this->messages->createStream(json_encode(compact('status', 'title'), JSON_THROW_ON_ERROR)));
    }

    private function limit(string $key, int $max): ?ResponseInterface
    {
        $file = fopen($this->ledger, 'c+');
        if (!$file || !flock($file, LOCK_EX)) {
            throw new RuntimeException('Quota unavailable');
        }
        try {
            $now = time();
            $window = intdiv($now, 60);
            $raw = stream_get_contents($file);
            $state = $raw === '' ? [] : json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            if (($state['window'] ?? null) !== $window) {
                $state = ['window' => $window, 'counts' => []];
            }
            $bucket = hash('sha256', $key);
            $count = $state['counts'][$bucket] ?? 0;
            if ($count >= $max) {
                return $this->deny(429, 'Too many requests')->withHeader('Retry-After', (string) (60 - $now % 60));
            }
            $state['counts'][$bucket] = $count + 1;
            $json = json_encode($state, JSON_THROW_ON_ERROR);
            if (!rewind($file) || !ftruncate($file, 0) || fwrite($file, $json) !== strlen($json) || !fflush($file)) {
                throw new RuntimeException('Quota unavailable');
            }
            return null;
        } finally {
            fclose($file);
        }
    }
}

final readonly class AuthorizedOrders
{
    public string $actor;
    public function __construct(public string $tenant, OrderIdentity $identity)
    {
        $this->actor = $identity->subject;
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $tenant)
            || ($identity->memberships[$tenant] ?? null) !== 'manager') {
            throw new InvalidArgumentException('Manager membership required');
        }
    }
}
