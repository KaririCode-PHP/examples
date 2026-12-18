<?php

declare(strict_types=1);

use FieldGuide\Telemetry\Runtime;
use KaririCode\Cli\Contract\BindingSource;
use KaririCode\Cli\ValueObject\BindingEntry;
use KaririCode\DependencyInjection\Core\Container;

if (!in_array(getenv('APP_ENV'), [false, 'local'], true)) {
    throw new LogicException('Local Field Guide only.');
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../evidence/starter/runtime/BootInventory.php';

$runtime = new Runtime(static fn() => throw new LogicException('Inspection must not open storage.'));
$source = new class($runtime->inventory) implements BindingSource {
    public function __construct(private readonly BootInventory $inventory) {}

    public function bindings(): iterable
    {
        foreach ($this->inventory->bindings() as $id => [$concrete, $singleton]) {
            yield new BindingEntry($id, $concrete, $singleton);
        }
    }
};

$container = new Container();
$container->instance(BindingSource::class, $source);

return $container;
