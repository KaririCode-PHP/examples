<?php

declare(strict_types=1);

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use EcosystemLab\ReservationListener;
use EcosystemLab\ReserveHandler;
use EcosystemLab\ReserveJob;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry;
use KaririCode\Contract\Resilience\CallNotPermitted;
use KaririCode\I18n\Core\MessageTranslator;
use KaririCode\Observability\Contract\Observability;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Core\Worker\QueueWorker;
use KaririCode\RateLimiter\Core\RateLimiterRegistry;
use KaririCode\Template\Core\TemplateEngine;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\SimpleCache\CacheInterface;

$directory = static function (): string {
    $path = sys_get_temp_dir() . '/kariricode-lab-' . bin2hex(random_bytes(6));
    mkdir($path, 0o700);

    return $path;
};

return [
    'a job crosses the queue and reaches SQLite through the ORM connection' => static function () use ($directory): string {
        $file = $directory() . '/lab.sqlite';
        $container = LabApplication::boot(LabConfiguration::build(['database' => ['dsn' => 'sqlite:' . $file]]));
        $connection = $container->get(DatabaseConnection::class);
        $connection->execute('CREATE TABLE reservation (sku TEXT NOT NULL)');
        $queue = $container->get(JobQueue::class);
        $queue->registerHandler(ReserveJob::class, new ReserveHandler($connection));
        Check::same('lab', $queue->dispatch(new ReserveJob('sku-1'))->queueName, 'The queue of the configuration');
        $container->get(QueueWorker::class)->run(maxJobs: 1);
        Check::same([['sku' => 'sku-1']], (new KaririCode\ORM\Core\Connection\Connection(new KaririCode\ORM\Core\Connection\ConnectionConfig('sqlite:' . $file, '', '')))->fetchAll('SELECT sku FROM reservation'), 'What another connection reads');

        return 'one row, read back by a second connection';
    },
    'a failed transaction leaves no row' => static function (): string {
        $connection = LabApplication::boot(LabConfiguration::build())->get(DatabaseConnection::class);
        $connection->execute('CREATE TABLE reservation (sku TEXT NOT NULL)');
        $connection->beginTransaction();
        $connection->execute('INSERT INTO reservation (sku) VALUES (?)', ['sku-2']);
        $connection->rollBack();
        Check::same([], $connection->fetchAll('SELECT sku FROM reservation'), 'Rows after the rollback');

        return 'rolled back';
    },
    'the cache on disk outlives the application that wrote it' => static function () use ($directory): string {
        $config = LabConfiguration::build(['cache' => ['directory' => $directory()]]);
        LabApplication::boot($config)->get(CacheRegistry::class)->store()->set('greeting', 'hello');
        Check::same('hello', LabApplication::boot($config)->get(CacheInterface::class)->get('greeting'), 'PSR-16 in a second application');

        return 'one store under both interfaces';
    },
    'the templates use the cache the application bound' => static function () use ($directory): string {
        $path = $directory();
        $container = LabApplication::boot(LabConfiguration::build(['cache' => ['directory' => $path]]));
        Check::same('Hello Ana', $container->get(TemplateEngine::class)->render('hello', ['name' => 'Ana'])->output, 'The rendered page');
        $entries = iterator_to_array(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)), '/./'), false);
        Check::that(array_any($entries, static fn(SplFileInfo $entry): bool => str_contains((string) file_get_contents($entry->getPathname()), 'Hello ')), 'The source of the template is in the cache');

        return 'its source is on disk';
    },
    'the limiter admits its burst and then refuses' => static function (): string {
        $limiter = LabApplication::boot(LabConfiguration::build())->get(RateLimiterRegistry::class)->get('api');
        $allowed = array_map(static fn(): bool => $limiter->attempt('account-1')->allowed, range(1, 4));
        Check::same([true, true, true, false], $allowed, 'Four attempts with a burst of three');
        Check::that($limiter->attempt('account-2')->allowed, 'Another key has its own quota');

        return 'burst of 3';
    },
    'the breaker opens at the configured threshold' => static function (): string {
        $breaker = LabApplication::boot(LabConfiguration::build())->get(CircuitBreakerRegistry::class)->get('payments');

        for ($failure = 0; $failure < 2; ++$failure) {
            Check::refused(DomainException::class, static fn() => $breaker->execute(static fn() => throw new DomainException('down')), 'The failing call');
        }
        Check::that($breaker->isOpen(), 'Open after two failures');

        return 'threshold of 2';
    },
    'an event reaches the listener the configuration names' => static function (): string {
        ReservationListener::$calls = 0;
        $container = LabApplication::boot(LabConfiguration::build(['events' => ['listeners' => [ReserveJob::class => [['service' => ReservationListener::class]]]]]));
        $container->get(EventDispatcherInterface::class)->dispatch(new ReserveJob('sku-3'));
        Check::same(1, ReservationListener::$calls, 'Calls');

        return 'once';
    },
    'the translator starts in the configured locale' => static function (): string {
        Check::same('pt-BR', LabApplication::boot(LabConfiguration::build())->get(MessageTranslator::class)->locale()->tag, 'The locale');

        return 'pt-BR';
    },
    'Observability writes through the application logger' => static function () use ($directory): string {
        $log = $directory() . '/app.log';
        $container = LabApplication::boot(LabConfiguration::build(['logging' => ['channels' => ['app' => ['handlers' => [['type' => 'stream', 'path' => $log]]]]]]));
        $container->get(Observability::class)->log(KaririCode\Observability\Enum\LogLevel::Error, 'reservation failed', ['password' => 'hunter2']);
        $container->get(Observability::class)->log(KaririCode\Observability\Enum\LogLevel::Info, 'below the level of Observability');
        $written = (string) file_get_contents($log);
        Check::that(str_contains($written, 'reservation failed'), 'The record is in the log of the application');
        Check::that(!str_contains($written, 'hunter2'), 'The password is redacted');
        Check::that(!str_contains($written, 'below the level'), 'The level of Observability applies');

        return 'one record, redacted';
    },
];
