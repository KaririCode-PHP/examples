<?php

declare(strict_types=1);

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Application\BootReport;
use KaririCode\Framework\Enum\Environment;
use Psr\Clock\ClockInterface;

final class BootInventoryIssue extends LogicException {}

/** Observes successful bindings without resolving services or recording their values. */
final class BootInventory implements BindableContainer
{
    /** @var array<string, array{string, bool}> */
    private array $bindings = [];

    /** @var array<string, true> */
    private array $instances = [];

    public function __construct(private readonly BindableContainer $container) {}

    public function get(string $id): mixed
    {
        return $this->container->get($id);
    }

    public function has(string $id): bool
    {
        return $this->container->has($id);
    }

    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        if (isset($this->bindings[$abstract]) || self::frameworkValue($abstract)) {
            throw new BootInventoryIssue('Duplicate or reserved binding. Keep one registration.');
        }
        $this->container->bind($abstract, $concrete, $singleton);
        $this->bindings[$abstract] = [is_string($concrete) ? $concrete : 'factory', $singleton];
    }

    public function instance(string $abstract, mixed $value): void
    {
        if (!self::frameworkValue($abstract) || !is_object($value) || !($value instanceof $abstract)
            || isset($this->instances[$abstract])) {
            throw new BootInventoryIssue('Unsupported instance registration. Use a runtime factory.');
        }
        $this->container->instance($abstract, $value);
        $this->instances[$abstract] = true;
    }

    /** @return array<string, array{string, bool}> */
    public function bindings(): array
    {
        return $this->bindings;
    }

    private static function frameworkValue(string $id): bool
    {
        return in_array($id, [Application::class, Environment::class, BootReport::class, ClockInterface::class], true);
    }
}
