<?php

declare(strict_types=1);

use App\Flow\PlaceOrder\PlaceOrderFlowProvider;
use App\Flow\Subscribe\SubscribeFlowProvider;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\Contract\Inspection\PropertyChangeApplier;
use KaririCode\Contract\Inspection\PropertyInspector;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Integration\DotenvEnvironmentResolver;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Discovery\PackageManifest;
use KaririCode\Framework\Enum\Environment;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

// The services of the application: .env first, then one file per package
// in config/packages/ (kcli add writes it, kcli remove deletes it), each
// returning its providers, commands and HTTP middleware, then the
// providers that the installed packages declare in their composer.json.
$root = dirname(__DIR__);
$dotenv = new Dotenv($root);
$dotenv->safeLoad();
$environment = new DotenvEnvironmentResolver($dotenv);

$providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider()];
$commands = [];
$middleware = [];
$packages = glob(__DIR__ . '/packages/*.php');

foreach ($packages === false ? [] : $packages as $file) {
    if (! is_file($file)) {
        continue;
    }

    /** @var Closure(EnvironmentResolver): array{providers?: list<ServiceProvider>, commands?: list<string>, middleware?: list<string>} $package */
    $package = require $file;
    $declared = $package($environment);
    array_push($providers, ...$declared['providers'] ?? []);
    array_push($commands, ...$declared['commands'] ?? []);
    array_push($middleware, ...$declared['middleware'] ?? []);
}

$container = new Container();
$container->bind(abstract: PropertyInspector::class, concrete: ReflectionPropertyInspector::class, singleton: true);
$container->bind(abstract: PropertyChangeApplier::class, concrete: ReflectionChangeApplier::class, singleton: true);

Application::create(
    basePath: $root,
    environment: Environment::fromResolver($environment),
    container: $container,
    providers: PackageManifest::fromComposer($root)->providers(...$providers),
)->boot();

return ['container' => $container, 'commands' => $commands, 'middleware' => $middleware];
