<?php

declare(strict_types=1);

use KaririCode\Cli\Contract\{BindingSource, RouteSource};
use KaririCode\Cli\ValueObject\{BindingEntry, RouteEntry};
use KaririCode\DependencyInjection\Core\Container;

require_once __DIR__ . '/Project.php';

if (($issue = starterPreflight()) !== null) {
    throw new LogicException($issue);
}

require_once __DIR__ . '/Boot.php';

$source = new class(Starter::boot()) implements BindingSource, RouteSource {
    public function __construct(private readonly Starter $starter) {}

    public function bindings(): iterable
    {
        foreach ($this->starter->bindings as $id => [$concrete, $singleton]) {
            yield new BindingEntry($id, $concrete, $singleton);
        }
    }

    public function routes(): iterable
    {
        foreach (starterProjectRoutes($this->starter) as $route) {
            yield new RouteEntry($route['method'], $route['path'], $route['handler']);
        }
    }
};

$container = new Container();
$container->instance(BindingSource::class, $source);
$container->instance(RouteSource::class, $source);

return $container;
