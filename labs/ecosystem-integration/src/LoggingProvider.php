<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Logging\Core\ChannelRegistry;
use KaririCode\Logging\Integration\ConfiguratorBridge;
use Psr\Log\LoggerInterface;

/** The application's logger. Register it before Observability, which writes through it. */
final readonly class LoggingProvider implements ServiceProvider
{
    /** @param array<array-key, mixed> $logging the `logging` section */
    public function __construct(private array $logging) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $registry = (new ConfiguratorBridge())->registry($this->logging);
        $container->instance(ChannelRegistry::class, $registry);
        $container->instance(LoggerInterface::class, $registry->get('app'));
    }

    #[\Override]
    public function boot(): void {}
}
