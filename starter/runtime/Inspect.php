<?php

declare(strict_types=1);

use KaririCode\Cli\Contract\BindingSource;
use KaririCode\Cli\Contract\RouteSource;
use KaririCode\Cli\ValueObject\BindingEntry;
use KaririCode\Cli\ValueObject\RouteEntry;
use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Console\Input\ArgvInput;
use KaririCode\Console\Output\ConsoleOutput;
use KaririCode\DependencyInjection\Core\Container;

require __DIR__ . '/Boot.php';
require __DIR__ . '/Project.php';

if (PHP_SAPI !== 'cli' || !getenv('KCLI_ROOT')) {
    exit(1);
}
require getenv('KCLI_ROOT') . '/vendor/autoload.php';

final readonly class Inspection implements BindingSource, RouteSource
{
    public function __construct(private Starter $starter) {}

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
}

$container = new Container();
$adapter = new Inspection(Starter::boot());
$container->instance(BindingSource::class, $adapter);
$container->instance(RouteSource::class, $adapter);
exit(CliServiceProvider::buildApplication($container)->dispatch(new ArgvInput(), new ConsoleOutput()));
