<?php

declare(strict_types=1);

use EcosystemLab\BindingRecorder;
use EcosystemLab\Check;
use EcosystemLab\InstalledSources;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use KaririCode\Configurator\Exception\ProviderConflictException;
use KaririCode\Contract\Configuration\ConfigProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Exception\AlreadyBootedException;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use Psr\Log\LoggerInterface;

return [
    'no type is declared by two packages' => static function (): string {
        $types = InstalledSources::types();
        $repeated = array_filter($types, static fn(array $files): bool => count($files) > 1);
        Check::same([], $repeated, 'Types declared more than once');

        return count($types) . ' types in ' . count(InstalledSources::packages()) . ' packages';
    },
    'every type loads next to the others' => static function (): string {
        $types = array_keys(InstalledSources::types());
        $broken = [];
        $optional = 0;
        $roots = array_unique(array_map(static fn(string $type): string => implode('\\', array_slice(explode('\\', $type), 0, 2)) . '\\', $types));

        for ($next = 0; $next < count($types);) {
            // A fatal error ends the worker, so the next one starts after the type that caused it.
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/load-types.php') . ' ' . $next . ' 2>/dev/null', $lines);
            foreach ($lines as $line) {
                [$outcome, $message] = explode("\t", $line, 2) + [1 => ''];
                // A type of an installed package that is not found is a defect, not an option.
                $missing = preg_match('/^(?:Interface|Class|Trait) "([^"]+)" not found/', $message, $found) === 1
                    && !array_any($roots, static fn(string $root): bool => str_starts_with($found[1], $root));
                $optional += $outcome === 'failed' && $missing ? 1 : 0;

                if ($outcome === 'failed' && !$missing) {
                    $broken[$types[$next]] = $message;
                }
                ++$next;
            }
            Check::that($lines !== [], 'The worker reports on every type');
            $lines = [];
        }
        Check::same([], $broken, 'Types that PHP refuses to load');

        return count($types) - $optional . ' loaded, ' . $optional . ' need an optional package';
    },
    'no package copies an interface of kariricode/contract' => static function (): string {
        $contracts = [];
        $local = [];

        foreach (array_keys(InstalledSources::types('interface')) as $type) {
            if (!interface_exists($type) || is_subclass_of($type, Throwable::class)) {
                continue;
            }
            $methods = array_map(static fn(ReflectionMethod $method): string => $method->name . preg_replace('/^.*?(- Parameters|- Return|\})/s', '$1', preg_replace('/@@ .*/', '', (string) preg_replace('/ \$\w+/', '', (string) $method)) ?? ''), (new ReflectionClass($type))->getMethods());
            sort($methods);
            $shape = implode("\n", $methods);

            if ($shape === '') {
                continue;
            }
            str_starts_with($type, 'KaririCode\\Contract\\') ? $contracts[$shape][] = $type : $local[$type] = $shape;
        }
        $copies = [];

        foreach ($local as $type => $shape) {
            foreach ($contracts[$shape] ?? [] as $contract) {
                if (!is_subclass_of($type, $contract)) {
                    $copies[$type] = $contract;
                }
            }
        }
        Check::same([], $copies, 'Interfaces with the shape of a contract they do not extend');

        return count($local) . ' package interfaces compared';
    },
    'every ConfigProvider installed registers with the others and accepts its own defaults' => static function (): string {
        $providers = [];

        foreach (array_keys(InstalledSources::types()) as $type) {
            if (str_ends_with($type, 'ConfigProvider') && is_subclass_of($type, ConfigProvider::class) && (new ReflectionClass($type))->isInstantiable()) {
                $providers[] = new $type();
            }
        }
        Check::that(count($providers) >= 2, 'At least Logging and Observability declare one');
        $config = LabConfiguration::build(providers: $providers);

        foreach ($providers as $provider) {
            foreach (array_keys($provider->schema()) as $key) {
                Check::that($config->has($provider->namespace() . '.' . $key), $provider->namespace() . '.' . $key . ' has a default');
            }
        }

        return implode(', ', array_map(static fn(ConfigProvider $provider): string => $provider->namespace(), $providers));
    },
    'two owners of one namespace are refused' => static function (): string {
        $providers = LabConfiguration::providers();
        Check::refused(ProviderConflictException::class, static fn() => LabConfiguration::build(providers: [...$providers, $providers[0]]), 'A repeated namespace');

        return 'CFG_2861';
    },
    'configuration does not depend on the order of the providers' => static function (): string {
        $sorted = static function (array $tree) use (&$sorted): array {
            ksort($tree);

            return array_map(static fn(mixed $value): mixed => is_array($value) ? $sorted($value) : $value, $tree);
        };
        Check::same($sorted(LabConfiguration::build()->all()), $sorted(LabConfiguration::build(providers: array_reverse(LabConfiguration::providers()))->all()), 'Both orders');

        return 'same tree';
    },
    'no two providers bind the same identifier' => static function (): string {
        $recorder = new BindingRecorder(new Container());

        foreach (LabApplication::providers(LabConfiguration::build()) as $provider) {
            $recorder->provider = $provider::class;
            $provider->register($recorder);
        }
        Check::same([], array_filter($recorder->owners, static fn(array $owners): bool => count($owners) > 1), 'Identifiers bound twice');

        return count($recorder->owners) . ' identifiers';
    },
    'the application boots and every identifier resolves' => static function (): string {
        $config = LabConfiguration::build();
        $recorder = new BindingRecorder(new Container());

        foreach (LabApplication::providers($config) as $provider) {
            $provider->register($recorder);
        }
        $container = LabApplication::boot($config);
        // What the application must bind itself: Tenancy names each one when it is missing.
        $needs = ['ResolveTenant', 'TenantMiddleware', 'DatabaseConnectionHook'];
        $resolved = 0;

        foreach (array_keys($recorder->owners) as $id) {
            $short = substr((string) strrchr($id, '\\'), 1);

            if ($id === \KaririCode\Runtime\Core\Runtime::class || in_array($short, $needs, true)) {
                continue;
            }
            $entry = $container->get($id);
            Check::that(!(class_exists($id) || interface_exists($id)) || $entry instanceof $id, $id . ' is of the type that names it');
            ++$resolved;
        }

        return $resolved . ' of ' . count($recorder->owners) . ' identifiers';
    },
    'providers register in any order' => static function (): string {
        mt_srand(42);
        $config = LabConfiguration::build();

        for ($round = 0; $round < 20; ++$round) {
            $independent = LabApplication::independent($config);
            shuffle($independent);
            $first = array_slice(LabApplication::providers($config), 0, 2);
            $container = LabApplication::boot($config, [...$first, ...$independent]);
            Check::that($container->get(TenantRegistry::class) instanceof TenantRegistry, 'Tenancy in round ' . $round);
            Check::that($container->get(LoggerInterface::class) === $container->get(\KaririCode\Logging\Core\ChannelRegistry::class)->get('app'), 'The application logger wins in round ' . $round);
        }

        return '20 orders';
    },
    'a required order that is broken fails and says what is missing' => static function (): string {
        $config = LabConfiguration::build();
        $failure = Check::refused(\KaririCode\Observability\Exception\InvalidSettingException::class, static fn() => LabApplication::boot($config, array_reverse(LabApplication::providers($config))), 'Observability before the logger it writes to');

        return substr($failure->getMessage(), 0, 9);
    },
    'one container boots one application, and a new one boots again' => static function (): string {
        $config = LabConfiguration::build();
        $container = LabApplication::boot($config);
        Check::refused(AlreadyBootedException::class, static fn() => KaririCode\Framework\Core\Application\Application::create(dirname(__DIR__), KaririCode\Framework\Enum\Environment::Testing, $container)->boot(), 'A second boot of the container');
        LabApplication::boot($config);

        return 'FW_9310';
    },
];
