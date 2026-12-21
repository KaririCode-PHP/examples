<?php

declare(strict_types=1);

// What `kcli add` writes for each package: the files of extra.kariricode.recipe,
// copied into an empty application, then booted together as config/container.php does.

use Composer\InstalledVersions;
use EcosystemLab\Check;
use EcosystemLab\InstalledSources;
use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Discovery\PackageManifest;
use KaririCode\Framework\Enum\Environment;

return [
    'the recipes boot together with the providers the packages declare' => static function (): string {
        $root = sys_get_temp_dir() . '/kariricode-lab-' . bin2hex(random_bytes(6));
        $variables = [];
        $files = [];

        foreach (InstalledSources::packages() as $package) {
            $path = (string) InstalledVersions::getInstallPath($package);
            $recipe = json_decode((string) file_get_contents($path . '/composer.json'), true, flags: JSON_THROW_ON_ERROR)['extra']['kariricode']['recipe'] ?? null;

            if ($recipe === null) {
                continue;
            }
            $variables += $recipe['env'] ?? [];

            foreach ($recipe['directories'] ?? [] as $directory) {
                is_dir("{$root}/{$directory}") || mkdir("{$root}/{$directory}", 0o700, true);
            }
            foreach ($recipe['files'] as $from => $to) {
                is_dir(dirname("{$root}/{$to}")) || mkdir(dirname("{$root}/{$to}"), 0o700, true);
                copy("{$path}/{$from}", "{$root}/{$to}");
                str_starts_with($to, 'config/packages/') && $files[] = "{$root}/{$to}";
            }
        }
        $environment = new InMemoryEnvironmentResolver($variables);
        /** @var list<ServiceProvider> $providers */
        $providers = [];
        $commands = [];

        foreach ($files as $file) {
            $declared = (require $file)($environment);
            array_push($providers, ...$declared['providers'] ?? []);
            array_push($commands, ...$declared['commands'] ?? []);
        }
        $container = new Container();
        // The two bindings that config/container.php of `kcli new` adds are of property-inspector, not installed here.
        Application::create($root, Environment::Testing, $container, PackageManifest::fromComposer(dirname(__DIR__) . '/profiles/' . (getenv('LAB_PROFILE') ?: 'stable'))->providers(...$providers))->boot();

        foreach ($commands as $command) {
            // queue:work connects to Redis when it runs, not when it is built.
            Check::that($container->has($command), $command . ' is bound');
        }

        return count($files) . ' recipes, ' . count($commands) . ' commands';
    },
];
