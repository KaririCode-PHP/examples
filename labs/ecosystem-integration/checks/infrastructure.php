<?php

declare(strict_types=1);

// Each check needs a server and runs only when its variable names one, as the
// profiles of compose.yaml do. bin/infrastructure.php reports the others as
// skipped, never as passed.

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use EcosystemLab\ReserveHandler;
use EcosystemLab\ReserveJob;
use KaririCode\Cache\Cache;
use KaririCode\Cache\Configuration\RedisConnection;
use KaririCode\Cache\Core\Adapter\RedisAdapter;
use KaririCode\CircuitBreaker\Contract\StateStore;
use KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry;
use KaririCode\CircuitBreaker\Core\Storage\RedisStateStore;
use KaririCode\Email\Address;
use KaririCode\Email\Core\Smtp\SmtpSettings;
use KaririCode\Email\Core\Smtp\SmtpTransport;
use KaririCode\Email\Email;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\Queue\Contract\QueueDriver;
use KaririCode\Queue\Core\Driver\RedisDriver;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Core\Worker\QueueWorker;
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\RedisStore;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;

$database = static function (string $dsn): string {
    $overrides = ['database' => ['dsn' => $dsn, 'username' => 'lab', 'password' => 'lab']];
    $connection = LabApplication::boot(LabConfiguration::build($overrides))->get(DatabaseConnection::class);
    $table = 'reservation_' . bin2hex(random_bytes(4));
    $connection->execute("CREATE TABLE {$table} (sku VARCHAR(32) NOT NULL)");

    try {
        $connection->beginTransaction();
        $connection->execute("INSERT INTO {$table} (sku) VALUES (?)", ['rolled-back']);
        $connection->rollBack();
        $connection->beginTransaction();
        $connection->execute("INSERT INTO {$table} (sku) VALUES (?)", ['kept']);
        $connection->commit();
        $second = LabApplication::boot(LabConfiguration::build($overrides))->get(DatabaseConnection::class);
        Check::same([['sku' => 'kept']], $second->fetchAll("SELECT sku FROM {$table}"), 'What a second connection reads');
    } finally {
        $connection->execute("DROP TABLE {$table}");
    }

    return 'commit, rollback and a second connection';
};

$redis = static function (string $address): \Redis {
    [$host, $port] = explode(':', $address);
    $client = new \Redis();
    $client->connect($host, (int) $port, 2.0);

    return $client;
};

return [
    'PostgreSQL' => ['LAB_POSTGRES_DSN', $database],
    'MySQL' => ['LAB_MYSQL_DSN', $database],
    'MariaDB' => ['LAB_MARIADB_DSN', $database],
    'the cache on Redis' => ['LAB_REDIS', static function (string $address): string {
        [$host, $port] = explode(':', $address);
        $prefix = 'lab:' . bin2hex(random_bytes(4)) . ':';
        $open = static fn(): Cache => new Cache(new RedisAdapter(new RedisConnection(host: $host, port: (int) $port), $prefix));
        $open()->set('greeting', 'hello', 60);
        Check::same('hello', $open()->get('greeting'), 'What a second client reads');
        $open()->delete('greeting');

        return 'shared by two clients';
    }],
    'the queue on Redis' => ['LAB_REDIS', static function (string $address) use ($redis): string {
        $container = LabApplication::boot(LabConfiguration::build(['queue' => ['name' => 'lab-' . bin2hex(random_bytes(4))]]));
        $container->instance(QueueDriver::class, new RedisDriver($redis($address)));
        $connection = $container->get(DatabaseConnection::class);
        $connection->execute('CREATE TABLE reservation (sku TEXT NOT NULL)');
        $queue = $container->get(JobQueue::class);
        $queue->registerHandler(ReserveJob::class, new ReserveHandler($connection));
        $queue->dispatch(new ReserveJob('sku-redis'));
        $container->get(QueueWorker::class)->run(maxJobs: 1);
        Check::same([['sku' => 'sku-redis']], $connection->fetchAll('SELECT sku FROM reservation'), 'The row of the job');

        return 'dispatched and handled';
    }],
    'the limiter on Redis' => ['LAB_REDIS', static function (string $address) use ($redis): string {
        $open = static fn(): RateLimiter => new RateLimiter('lab', new TokenBucket(), new FixedQuota(Quota::perMinute(60, burst: 2)), new RedisStore($redis($address)), new KeySecret(str_repeat('k', 32)));
        $key = bin2hex(random_bytes(8));
        Check::same([true, true, false], array_map(static fn(): bool => $open()->attempt($key)->allowed, range(1, 3)), 'Three workers, a burst of two');

        return 'one quota for three workers';
    }],
    'the circuit on Redis' => ['LAB_REDIS', static function (string $address) use ($redis): string {
        $name = 'lab-' . bin2hex(random_bytes(4));
        $worker = static function () use ($address, $redis, $name): \KaririCode\CircuitBreaker\Core\CircuitBreaker {
            $container = LabApplication::boot(LabConfiguration::build());
            $container->instance(StateStore::class, new RedisStateStore($redis($address)));

            return $container->get(CircuitBreakerRegistry::class)->get($name);
        };

        for ($failure = 0; $failure < 2; ++$failure) {
            Check::refused(DomainException::class, static fn() => $worker()->execute(static fn() => throw new DomainException('down')), 'The failing call');
        }
        Check::that($worker()->isOpen(), 'Open for a third worker');

        return 'opened by two workers, seen by a third';
    }],
    'SMTP' => ['LAB_SMTP', static function (string $address): string {
        [$host, $port] = explode(':', $address);
        $email = (new Email(new Address('lab@example.com'), 'Ecosystem lab'))->withTo(new Address('ana@example.net'))->withText('Hello');
        $sent = (new SmtpTransport(SmtpSettings::unencrypted($host, (int) $port)))->send($email);
        Check::that($sent->messageId !== '', 'The server accepted the message');

        return 'accepted';
    }],
];
