<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

use FieldGuide\Flows;
use FieldGuide\Sqlite\SensorLog;
use KaririCode\Contract\DI\{BindableContainer, ServiceProvider};

final readonly class TelemetryProvider implements ServiceProvider
{
    public function __construct(private readonly \Closure $database) {}

    public function register(BindableContainer $container): void
    {
        $database = $this->database;
        $container->bind(Journal::class, static fn(): Journal => new SensorLog($database()), singleton: true);
        $container->bind(Stream::class, static fn(): Stream => new Stream(Flows::telemetry(
            classify: new Classify(threshold: 800),
            record: new Record($container->get(Journal::class), device: 'oven-3'),
        )), singleton: true);
    }

    public function boot(): void {}
}
