<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Integration\ConfiguratorBridge;
use Psr\EventDispatcher\EventDispatcherInterface;

/** The application's dispatcher, with the listeners of the `events` section. */
final readonly class EventsProvider implements ServiceProvider
{
    /** @param array<array-key, mixed> $events the `events` section */
    public function __construct(private array $events) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $listeners = new ListenerProvider();
        (new ConfiguratorBridge($listeners))->registerFromConfig($this->events);
        $container->instance(ListenerProvider::class, $listeners);
        $container->instance(EventDispatcherInterface::class, new EventDispatcher($listeners));
    }

    #[\Override]
    public function boot(): void {}
}
