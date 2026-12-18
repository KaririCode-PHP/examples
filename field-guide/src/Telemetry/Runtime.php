<?php

declare(strict_types=1);

namespace FieldGuide\Telemetry;

use BootInventory;
use FieldGuide\Arfa\Decision;
use FieldGuide\Sqlite\Database;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\{Application, BootReport};
use KaririCode\Framework\Enum\Environment;

final readonly class Runtime
{
    public BootReport $report;
    public BootInventory $inventory;

    /** @param \Closure(): Database $database The storage factory is not invoked during inspection. */
    public function __construct(\Closure $database)
    {
        $provider = new TelemetryProvider($database);
        $this->inventory = new BootInventory(new Container());
        $this->report = Application::create(dirname(__DIR__, 2), Environment::Local, $this->inventory, [$provider])->boot();
    }

    /** @return \Generator<int, Decision|null> A null entry means the reading failed validation. */
    public function ingest(iterable $readings): \Generator
    {
        foreach ($this->inventory->get(Stream::class)->consume($readings) as $result) {
            yield $result->isRejected() ? null : $result->run->state->data;
        }
    }
}
