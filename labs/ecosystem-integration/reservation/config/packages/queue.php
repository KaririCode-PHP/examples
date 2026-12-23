<?php

declare(strict_types=1);

use App\Flow\ReserveStock\ReserveStockJob;
use KaririCode\Configurator\Configuration;
use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\Queue\Contract\QueueDriver;
use KaririCode\Queue\Core\Driver\RedisDriver;
use KaririCode\Queue\Core\Driver\RedisDriverOptions;
use KaririCode\Queue\Core\Serializer\JsonJobSerializer;
use KaririCode\Queue\Core\Serializer\SignedJobSerializer;
use KaririCode\Queue\Integration\Console\QueueWorkCommand;
use KaririCode\Queue\Integration\OutboxJob;
use KaririCode\Queue\Provider\QueueServiceProvider;
use KaririCode\Queue\ValueObject\QueueConfiguration;

// kariricode/queue, written by kcli add queue and changed by the application: the
// settings are in config/settings/queue.php, each job is signed, and only these two
// classes are read back. Redis connects on the first command.
return static fn (EnvironmentResolver $environment, Configuration $settings): array => [
    'providers' => [
        new QueueServiceProvider(
            new QueueConfiguration(name: $settings->getString('queue.name')),
            static fn (): QueueDriver => new RedisDriver(
                new Redis(['host' => $settings->getString('queue.redis.host'), 'port' => $settings->getInt('queue.redis.port')]),
                new SignedJobSerializer(new JsonJobSerializer([ReserveStockJob::class, OutboxJob::class]), $settings->getString('queue.key')),
                new RedisDriverOptions(leaseSeconds: $settings->getInt('queue.lease')),
            ),
        ),
    ],
    'commands' => [
        QueueWorkCommand::class,
    ],
];
