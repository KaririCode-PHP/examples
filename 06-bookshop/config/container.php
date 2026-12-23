<?php

declare(strict_types=1);

use App\Flow\PlaceOrder\PlaceOrderFlowProvider;
use App\Flow\Subscribe\SubscribeFlowProvider;
use App\Resource\Book\BookFlowProvider;
use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Configurator\Core\Environment\CompositeEnvironmentResolver;
use KaririCode\Configurator\Core\Environment\SystemEnvironmentResolver;
use KaririCode\Configurator\Core\Processor\TypeCastProcessor;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\Contract\Inspection\PropertyChangeApplier;
use KaririCode\Contract\Inspection\PropertyInspector;
use KaririCode\DependencyInjection\Integration\Console\CompileContainerCommand;
use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\Integration\DotenvEnvironmentResolver;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Discovery\PackageManifest;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\ManifestUnwritableException;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

// The services of the application: the environment and the settings, then one
// file per package in config/packages/ (kcli add writes it, kcli remove
// deletes it), each returning its providers, commands and HTTP middleware,
// then the classes of src/ with #[Singleton], #[Scoped] or #[Transient], and
// the providers that the installed packages declare in their composer.json.
// It runs in a function, so its variables are not those of who requires it.
return (static function (string $root): array {
    // A variable comes from the process, then from .env, then from the default
    // of whoever reads it. What .env holds stays in $dotenv, out of $_ENV and
    // $_SERVER, so a second boot in this process reads the file again.
    $environment = new SystemEnvironmentResolver();

    if (is_file($root . '/.env')) {
        $dotenv = new Dotenv($root, new DotenvConfiguration(loadMode: LoadMode::SkipExisting, populateEnv: false, populateServer: false));
        $dotenv->load();
        $environment = new CompositeEnvironmentResolver($environment, new DotenvEnvironmentResolver($dotenv));
    }
    $stage = Environment::fromResolver($environment);

    // Every setting of config/settings/, read once and sealed. One that is missing,
    // or is not of its type, stops the boot here, before any provider.
    $settings = ConfigurationBuilder::create()
        ->withEnvironment($stage->value)
        ->withEnvInterpolation($environment)
        ->withValueProcessor(new TypeCastProcessor())
        ->withSchema(['app.name' => 'string'])
        ->withDirectory($root . '/config/settings')
        ->build();

    $providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider(), new BookFlowProvider()];
    $commands = [CompileContainerCommand::class];
    $middleware = [];
    $packages = glob(__DIR__ . '/packages/*.php');

    foreach ($packages === false ? [] : $packages as $file) {
        if (! is_file($file)) {
            continue;
        }

        /** @var Closure(EnvironmentResolver, Configuration): array{providers?: list<ServiceProvider>, commands?: list<string>, middleware?: list<string>} $package */
        $package = require $file;
        $declared = $package($environment, $settings);
        array_push($providers, ...$declared['providers'] ?? []);
        array_push($commands, ...$declared['commands'] ?? []);
        array_push($middleware, ...$declared['middleware'] ?? []);
    }

    // "php bin/console container:compile" writes the classes to this file on
    // deployment; without the file, src/ is scanned on every boot.
    $container = new DiscoveredContainer(directories: [$root . '/src'], file: $root . '/var/cache/container.php')->load();
    $container->instance(Configuration::class, $settings);
    $container->bind(abstract: PropertyInspector::class, concrete: ReflectionPropertyInspector::class, singleton: true);
    $container->bind(abstract: PropertyChangeApplier::class, concrete: ReflectionChangeApplier::class, singleton: true);

    // The providers that the installed packages declare, kept in var/ until Composer
    // installs again. Where var/ is read only, Composer's own file is read each time.
    try {
        $manifest = PackageManifest::cached($root, $root . '/var/packages.json');
    } catch (ManifestUnwritableException) {
        $manifest = PackageManifest::fromComposer($root);
    }

    Application::create(
        basePath: $root,
        environment: $stage,
        container: $container,
        providers: $manifest->providers(...$providers),
    )->boot();

    return ['container' => $container, 'settings' => $settings, 'commands' => $commands, 'middleware' => $middleware];
})(dirname(__DIR__));
