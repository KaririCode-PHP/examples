<?php

declare(strict_types=1);

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\ProviderException;
use Psr\Clock\ClockInterface;

final class TelemetryJournal
{
    public array $events = [];
}

final class TelemetryIngestion implements ServiceProvider
{
    private BindableContainer $container;

    public function register(BindableContainer $container): void
    {
        $this->container = $container;
    }

    public function boot(): void
    {
        $this->container->get(TelemetryJournal::class)->events[] = 'ingestion.ready';
    }
}

final class TelemetryStorage implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(TelemetryJournal::class, TelemetryJournal::class, singleton: true);
    }

    public function boot(): void {}
}

final class EarlyTelemetryResolution implements ServiceProvider
{
    public bool $booted = false;

    public function register(BindableContainer $container): void
    {
        $container->get(TelemetryJournal::class);
    }

    public function boot(): void
    {
        $this->booted = true;
    }
}

function verifyBootInventory(string $directory): void
{
    $inventory = new BootInventory(new Container());
    $result = Application::create($directory, Environment::Local, $inventory,
        [new TelemetryIngestion(), new TelemetryStorage()])->boot();
    checkJourney($result->providers === [TelemetryIngestion::class, TelemetryStorage::class], 'Telemetry report must come from the Framework.');
    checkJourney($inventory->bindings() === [TelemetryJournal::class => [TelemetryJournal::class, true]], 'Telemetry inventory must contain only real declarations.');
    checkJourney($inventory->get(TelemetryJournal::class)->events === ['ingestion.ready'], 'The earlier provider must resolve the later binding after registration.');

    $clock = $inventory->get(ClockInterface::class);
    checkJourney($clock instanceof ClockInterface && $clock === $inventory->get(ClockInterface::class), 'The framework clock must be shared and must not appear in the project binding inventory.');

    $premature = new EarlyTelemetryResolution();
    try {
        Application::create($directory, Environment::Local, new BootInventory(new Container()),
            [new TelemetryStorage(), $premature])->boot();
    } catch (ProviderException $error) {
        checkJourney($error->getCode() === 9312 && !$premature->booted, 'Premature resolution must fail in registration.');
        return;
    }

    throw new RuntimeException('The boot projection must not weaken the Framework registration guard.');
}
