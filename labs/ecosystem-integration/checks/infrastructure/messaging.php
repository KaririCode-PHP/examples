<?php

declare(strict_types=1);

// The same promises of kariricode/queue on its two server drivers, Redis and PostgreSQL.

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use EcosystemLab\Processes;
use EcosystemLab\ReserveHandler;
use EcosystemLab\ReserveJob;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Contract\JobHandler;
use KaririCode\Queue\Contract\QueueDriver;
use KaririCode\Queue\Core\Driver\PostgresDriver;
use KaririCode\Queue\Core\Driver\PostgresDriverOptions;
use KaririCode\Queue\Core\Driver\RedisDriver;
use KaririCode\Queue\Core\Driver\RedisDriverOptions;
use KaririCode\Queue\Core\JobEnvelope;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Core\Worker\QueueWorker;
use KaririCode\Queue\ValueObject\DispatchOptions;
use KaririCode\Queue\ValueObject\QueueConfiguration;

$drivers = [
    'Redis' => ['LAB_REDIS', static function (string $address, int $lease = 300): QueueDriver {
        [$host, $port] = explode(':', $address);
        $client = new Redis();
        $client->connect($host, (int) $port, 2.0);

        return new RedisDriver($client, options: new RedisDriverOptions(leaseSeconds: $lease));
    }],
    'PostgreSQL' => ['LAB_POSTGRES_DSN', static function (string $dsn, int $lease = 300): QueueDriver {
        $connection = Pdo\Pgsql::connect($dsn, 'lab', 'lab');

        // The schema the package ships, installed once.
        $installed = $connection->query("SELECT to_regclass('kc_queue_jobs')");

        if ($installed !== false && $installed->fetchColumn() === null) {
            $package = Composer\InstalledVersions::getInstallPath('kariricode/queue');
            $connection->exec((string) file_get_contents($package . '/resources/postgresql.sql'));
        }

        return new PostgresDriver($connection, options: new PostgresDriverOptions(leaseSeconds: $lease));
    }],
];
$checks = [
    'a job crosses the queue of the application and reaches its database' => static function (Closure $open): string {
        $container = LabApplication::boot(LabConfiguration::build(['queue' => ['name' => 'lab-' . bin2hex(random_bytes(4))]]));
        $container->instance(QueueDriver::class, $open());
        $connection = $container->get(DatabaseConnection::class);
        $connection->execute('CREATE TABLE reservation (sku TEXT NOT NULL)');
        $queue = $container->get(JobQueue::class);
        $queue->registerHandler(ReserveJob::class, new ReserveHandler($connection));
        $queue->dispatch(new ReserveJob('sku-1'));
        $container->get(QueueWorker::class)->run(maxJobs: 1);
        Check::same([['sku' => 'sku-1']], $connection->fetchAll('SELECT sku FROM reservation'), 'The row of the job');

        return 'dispatched, serialized and handled';
    },
    'four workers process each job once' => static function (Closure $open): string {
        $name = 'lab-' . bin2hex(random_bytes(4));
        $jobs = array_map(static fn(int $number): string => 'sku-' . $number, range(1, 100));
        $queue = new JobQueue($open(), new QueueConfiguration(name: $name));
        $queue->dispatchBatch(array_map(static fn(string $sku): Job => new ReserveJob($sku), $jobs));
        $handled = array_merge(...Processes::run(4, static function () use ($open, $name): array {
            $seen = new ArrayObject();
            $worker = new JobQueue($open(), new QueueConfiguration(name: $name));
            $worker->registerHandler(ReserveJob::class, new class ($seen) implements JobHandler {
                /** @param ArrayObject<int, string> $seen */
                public function __construct(private ArrayObject $seen) {}

                #[Override]
                public function handle(Job $job, JobEnvelope $envelope): void
                {
                    $job instanceof ReserveJob && $this->seen->append($job->sku);
                    usleep(500);
                }
            });
            while ($worker->processNext() !== null);

            return $seen->getArrayCopy();
        }));
        sort($handled);
        sort($jobs);
        Check::same($jobs, $handled, 'The jobs handled by the four');
        Check::that($queue->status()->isEmpty(), 'Nothing is left');

        return '100 jobs, no repeat';
    },
    'a job that fails goes to the dead letters and can return' => static function (Closure $open): string {
        $driver = $open();
        $name = 'lab-' . bin2hex(random_bytes(4));
        $queue = new JobQueue($driver, new QueueConfiguration(name: $name));
        $handler = new class implements JobHandler {
            public int $calls = 0;

            #[Override]
            public function handle(Job $job, JobEnvelope $envelope): void
            {
                ++$this->calls === 1 && throw new RuntimeException('The first delivery fails.');
            }
        };
        $queue->registerHandler(ReserveJob::class, $handler);
        $sent = $queue->dispatch(new ReserveJob('sku-1'), new DispatchOptions(maxRetries: 0));
        $queue->processNext();
        Check::same(1, $queue->status()->failed, 'Dead letters');
        Check::same(null, $queue->processNext(), 'Not delivered again by itself');
        Check::that($driver->retryFailed($name, $sent->id->value), 'retryFailed()');
        $queue->processNext();
        Check::same([2, 0], [$handler->calls, $queue->status()->failed], 'Deliveries, and dead letters after the retry');

        return 'failed once, retried by hand';
    },
    'a job whose worker died is delivered again after its lease' => static function (Closure $open): string {
        $name = 'lab-' . bin2hex(random_bytes(4));
        new JobQueue($open(1), new QueueConfiguration(name: $name))->dispatch(new ReserveJob('sku-1'));
        $died = Processes::run(1, static fn(): ?string => $open(1)->pop($name)?->id->value)[0];
        Check::same(null, $open(1)->pop($name), 'Reserved while the lease lasts');
        usleep(1_500_000);
        $driver = $open(1);
        $again = $driver->pop($name) ?? throw new RuntimeException('The job is lost.');
        Check::same($died, $again->id->value, 'The same job');
        $driver->acknowledge($name, $again);
        usleep(1_200_000);
        Check::same(null, $driver->pop($name), 'After the acknowledgment');

        return 'at least once: handlers must be idempotent';
    },
    'a delayed job waits' => static function (Closure $open): string {
        $queue = new JobQueue($open(), new QueueConfiguration(name: 'lab-' . bin2hex(random_bytes(4))));
        $queue->dispatch(new ReserveJob('sku-1'), new DispatchOptions(delaySeconds: 1));
        Check::same(null, $queue->tryPop(), 'Before its time');
        usleep(1_300_000);
        Check::that($queue->tryPop() !== null, 'After it');

        return 'one second';
    },
];
$all = [];

foreach ($drivers as $server => [$variable, $driver]) {
    foreach ($checks as $name => $check) {
        $all["queue on {$server}: {$name}"] = [$variable, static fn(string $address): string => $check(static fn(int $lease = 300): QueueDriver => $driver($address, $lease))];
    }
}

return $all;
