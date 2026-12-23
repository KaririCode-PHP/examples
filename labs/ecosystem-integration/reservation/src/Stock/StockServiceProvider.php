<?php

declare(strict_types=1);

namespace App\Stock;

use App\Flow\ReserveStock\ReserveStockJob;
use KaririCode\Authenticator\AuthenticationPipeline;
use KaririCode\Authenticator\Core\Extractor\HttpCredentialExtractor;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Contract\Authorizer;
use KaririCode\Authorization\Core\LayeredAuthorizer;
use KaririCode\Authorization\Core\PolicyRegistry;
use KaririCode\Authorization\Integration\LoggingBridge;
use KaririCode\Configurator\Configuration;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Logging\Integration\ConfiguratorBridge;
use KaririCode\ORM\Core\Connection\Connection;
use KaririCode\Queue\Contract\QueueDriver;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Integration\OutboxConsumer;
use KaririCode\Queue\Integration\OutboxJob;
use KaririCode\Queue\Provider\QueueServiceProvider;
use KaririCode\Queue\ValueObject\QueueConfiguration;
use Psr\Log\LoggerInterface;

/** Who may call, what they may do, and where it is logged. The classes of src/ with an attribute need nothing here. */
final readonly class StockServiceProvider implements ServiceProvider
{
    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(abstract: Clients::class, concrete: static fn(BindableContainer $services): Clients => Clients::fromSettings(self::service($services, Configuration::class)), singleton: true);
        $container->bind(abstract: HttpAuthenticationMiddleware::class, concrete: static fn(BindableContainer $services): HttpAuthenticationMiddleware => self::authentication(self::service($services, Clients::class)), singleton: true);
        $container->bind(abstract: LoggerInterface::class, concrete: static fn(BindableContainer $services): LoggerInterface => self::logger(self::service($services, Configuration::class)), singleton: true);
        $container->bind(abstract: Authorizer::class, concrete: static fn(BindableContainer $services): Authorizer => self::authorizer(self::service($services, LoggerInterface::class)), singleton: true);
    }

    #[\Override]
    public function boot(): void {}

    /**
     * What this application puts in the place of a package's own service. A second
     * bind() is refused, so config/container.php calls this once it has booted.
     */
    public static function replaceIn(Container $container): void
    {
        $container->replace(Connection::class, static fn(): Connection => new Connection(self::service($container, Database::class)->open(...)));
        $container->replace(JobQueue::class, static fn(): JobQueue => self::queue($container));
    }

    private static function authentication(Clients $clients): HttpAuthenticationMiddleware
    {
        return new HttpAuthenticationMiddleware(
            authenticator: new AuthenticationPipeline(extractor: new HttpCredentialExtractor(), validator: $clients->keys, identityProvider: $clients),
            responseFactory: new HttpFactory(),
            realm: 'stock',
        );
    }

    private static function authorizer(LoggerInterface $logger): Authorizer
    {
        return new LayeredAuthorizer(
            policies: new PolicyRegistry()->withTypePolicy(StockPolicy::RESOURCE, new StockPolicy()),
            audit: new LoggingBridge(info: $logger->info(...), warning: $logger->warning(...)),
        );
    }

    private static function logger(Configuration $settings): LoggerInterface
    {
        return new ConfiguratorBridge()->registry($settings->getArray('logging'))->get('app');
    }

    /** Built by the worker and by who enqueues, and by no HTTP request. */
    private static function queue(Container $container): JobQueue
    {
        $queue = QueueServiceProvider::create(driver: self::service($container, QueueDriver::class), config: self::service($container, QueueConfiguration::class));
        $queue->registerHandler(ReserveStockJob::class, self::service($container, FlowJobHandler::class, ReserveStockJob::HANDLER));
        $queue->registerHandler(OutboxJob::class, new OutboxConsumer(
            inbox: self::service($container, SqlInbox::class),
            consumer: PickList::CONSUMER,
            effects: [StockReserved::TYPE => self::service($container, PickList::class)->add(...)],
        ));

        return $queue;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    private static function service(BindableContainer $services, string $type, ?string $id = null): object
    {
        $service = $services->get($id ?? $type);
        \assert($service instanceof $type);

        return $service;
    }
}
