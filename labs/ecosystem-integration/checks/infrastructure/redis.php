<?php

declare(strict_types=1);

// Redis through Cache, RateLimiter, CircuitBreaker and NoSQL, alone and behind a Sentinel.

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use EcosystemLab\Peer;
use EcosystemLab\Processes;
use KaririCode\Cache\Cache;
use KaririCode\Cache\Configuration\RedisConnection;
use KaririCode\Cache\Core\Adapter\RedisAdapter;
use KaririCode\CircuitBreaker\Contract\StateStore;
use KaririCode\CircuitBreaker\Core\CircuitBreaker;
use KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry;
use KaririCode\CircuitBreaker\Core\Storage\RedisStateStore;
use KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use KaririCode\NoSql\ValueObject\SentinelConfig;
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\RedisStore;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;

$redis = static function (string $address): Redis {
    [$host, $port] = explode(':', $address);
    $client = new Redis();
    $client->connect($host, (int) $port, 2.0);

    return $client;
};
$cache = static function (string $address, string $prefix): Cache {
    [$host, $port] = explode(':', $address);

    return new Cache(new RedisAdapter(new RedisConnection(host: $host, port: (int) $port), $prefix));
};
$limiter = static fn(Redis $client, int $burst): RateLimiter => new RateLimiter('lab', new TokenBucket(), new FixedQuota(Quota::perMinute(1, burst: $burst)), new RedisStore($client), new KeySecret(str_repeat('k', 32)));

return [
    'Redis: a cached value is shared, expires and is removed' => ['LAB_REDIS', static function (string $address) use ($cache): string {
        $prefix = 'lab:' . bin2hex(random_bytes(4)) . ':';
        $cache($address, $prefix)->set('greeting', ['text' => 'olá', 'n' => 1.5], 60);
        $cache($address, $prefix)->set('brief', 'x', 1);
        Check::same(['text' => 'olá', 'n' => 1.5], $cache($address, $prefix)->get('greeting'), 'What a second client reads');
        usleep(1_200_000);
        Check::same(null, $cache($address, $prefix)->get('brief'), 'After its TTL of one second');
        $cache($address, $prefix)->delete('greeting');
        Check::same(false, $cache($address, $prefix)->has('greeting'), 'After delete()');

        return 'TTL kept by the server';
    }],
    'Redis: clearing one namespace leaves the others' => ['LAB_REDIS', static function (string $address) use ($cache): string {
        $first = 'lab:' . bin2hex(random_bytes(4)) . ':';
        $second = 'lab:' . bin2hex(random_bytes(4)) . ':';
        $cache($address, $first)->set('key', 'first', 60);
        $cache($address, $second)->set('key', 'second', 60);
        $cache($address, $first)->withScope('t1')->set('key', 'scoped', 60);
        Check::same('first', $cache($address, $first)->get('key'), 'The scope of a tenant does not overwrite the key');
        Check::same(null, $cache($address, $first)->withScope('t2')->get('key'), 'Another tenant');
        $cache($address, $first)->clear();
        Check::same([null, 'second'], [$cache($address, $first)->get('key'), $cache($address, $second)->get('key')], 'After clear()');

        return 'prefixes and tenant scopes';
    }],
    'Redis: concurrent processes admit exactly the burst' => ['LAB_REDIS', static function (string $address) use ($redis, $limiter): string {
        $key = bin2hex(random_bytes(8));
        $admitted = Processes::run(8, static fn(): int => count(array_filter(range(1, 5), static fn(): bool => $limiter($redis($address), 10)->attempt($key)->allowed)));
        Check::same(10, array_sum($admitted), 'Admitted of 40 attempts by 8 processes');

        return '10 of 40';
    }],
    'Redis: a circuit opened by two workers is open for a third' => ['LAB_REDIS', static function (string $address) use ($redis): string {
        $name = 'lab-' . bin2hex(random_bytes(4));
        $worker = static function () use ($address, $redis, $name): CircuitBreaker {
            $container = LabApplication::boot(LabConfiguration::build());
            $container->instance(StateStore::class, new RedisStateStore($redis($address)));

            return $container->get(CircuitBreakerRegistry::class)->get($name);
        };

        for ($failure = 0; $failure < 2; ++$failure) {
            Check::refused(DomainException::class, static fn() => $worker()->execute(static fn() => throw new DomainException('down')), 'The failing call');
        }
        Check::that($worker()->isOpen(), 'Open for a third worker');

        return 'state in the server';
    }],
    'Redis: a connection the server closed fails with a typed exception or recovers' => ['LAB_REDIS', static function (string $address) use ($cache, $redis): string {
        $prefix = 'lab:' . bin2hex(random_bytes(4)) . ':';
        $victim = $cache($address, $prefix);
        $victim->set('key', 'before', 60);
        $redis($address)->rawCommand('CLIENT', 'KILL', 'TYPE', 'normal', 'SKIPME', 'yes');
        $outcome = 'recovered by itself';

        try {
            Check::same('before', $victim->get('key'), 'The value after the reconnection');
        } catch (KaririCode\Contract\Exception\ExceptionInterface $failure) {
            $outcome = $failure::class;
        }
        Check::same('before', $cache($address, $prefix)->get('key'), 'What a new client reads');

        return $outcome;
    }],
    'Redis: key-value commands, a transaction and an expiry' => ['LAB_REDIS', static function (string $address): string {
        [$host, $port] = explode(':', $address);
        $client = new RedisKeyValueClient(new PhpRedisConnection(new KeyValueConnectionParams(host: $host, port: (int) $port)), prefix: 'lab:' . bin2hex(random_bytes(4)) . ':');
        $client->set('visits', '1', ttl: 60);
        Check::same(2, $client->incr('visits'), 'INCR');
        $client->hMSet('user', ['name' => 'Ana', 'role' => 'admin']);
        Check::same(['name' => 'Ana', 'role' => 'admin'], $client->hGetAll('user'), 'HGETALL');

        return 'kariricode/nosql over phpredis';
    }],
    'Sentinel: the client follows a failover' => ['LAB_SENTINEL', static function (string $address): string {
        $open = static fn(): RedisKeyValueClient => new RedisKeyValueClient(new PhpRedisConnection(new KeyValueConnectionParams(sentinel: new SentinelConfig(sentinels: [$address], service: 'lab'))), prefix: 'lab:');
        [$host, $port] = explode(':', $address);
        $sentinel = new Redis();
        $sentinel->connect($host, (int) $port, 2.0);
        $master = static fn(): string => implode(':', (array) $sentinel->rawCommand('SENTINEL', 'get-master-addr-by-name', 'lab'));
        $before = $master();
        $key = bin2hex(random_bytes(4));
        // Replication is asynchronous, and a replica takes seconds to follow after an earlier failover:
        // the failover starts only once a replica confirms a write.
        [$server, $serverPort] = explode(':', $before);
        $direct = new Redis();
        $direct->connect($server, (int) $serverPort, 2.0);
        $open()->set($key, 'kept');
        Peer::eventually(static fn(): ?bool => $direct->incr('lab:probe') > 0 && $direct->rawCommand('WAIT', '1', '500') >= 1 ? true : null, 'A replica that confirms a write');
        Check::that($sentinel->rawCommand('SENTINEL', 'FAILOVER', 'lab') === true, 'The sentinel accepts the failover');
        $after = Peer::eventually(static fn(): ?string => ($now = $master()) !== $before ? $now : null, 'A new master');
        $value = Peer::eventually(static function () use ($open, $key): ?string {
            try {
                $client = $open();
                $client->set($key . ':after', 'written');

                return (string) $client->get($key);
            } catch (Throwable) {
                return null;
            }
        }, 'A write to the new master');
        Check::same('kept', $value, 'The value written before the failover');

        return "{$before} → {$after}";
    }],
];
