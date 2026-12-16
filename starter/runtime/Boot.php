<?php

declare(strict_types=1);

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Application\Application;
use KaririCode\Framework\Application\BootArtifacts;
use KaririCode\Framework\Application\BootReport;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Http\HttpKernel;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Operation.php';
require_once __DIR__ . '/Access.php';
require_once __DIR__ . '/Recipes.php';
require_once __DIR__ . '/BootInventory.php';

final class StarterIssue extends LogicException {}

/** Last registration step: reject an incomplete Orders assembly before any provider boots. */
final readonly class OrdersRequirements implements ServiceProvider
{
    public function __construct(private BootInventory $inventory, private Container $container) {}

    public function register(BindableContainer $container): void
    {
        if (!isset($this->inventory->bindings()[Orders::class]) || $this->container->missingRuntimeBindings() !== []) {
            throw new StarterIssue('config.php: missing binding. Restore OrdersProvider and runtime factories.');
        }
    }

    public function boot(): void {}
}

final class Starter
{
    public readonly BootReport $bootReport;
    public readonly ?OrderAccess $access;
    public array $bindings;
    public array $map;
    public HttpKernel $kernel;
    public QuoteTransport $transport;
    private Closure $consoleAction;
    private readonly array $consoleMap;
    private Container $container;
    public readonly string $locale;

    private array $config;

    public static function boot(?Closure $sink = null): self
    {
        $id = getenv('APP_BUILD');
        return $id === false
            ? new self(require __DIR__ . '/config.php', $sink)
            : new self(null, $sink, $id);
    }

    public function __construct(?array $config, private ?Closure $sink = null, ?string $build = null, ?array &$verifiedFiles = null)
    {
        $verifiedFiles = null;
        if ($build !== null) {
            [$this->map, $file, $cached] = $this->verify($build, $verifiedFiles);
            if ($config !== null && $this->publicSettings($config) !== $cached) {
                throw new StarterIssue('build/: stale configuration.');
            }
            $config = $cached;
        }
        $this->config = $config ?? throw new StarterIssue('Missing configuration');
        $settings = Recipes::settings(Recipes::read());
        $this->access = OrderAccess::configured($settings['auth'] ?? null);
        foreach (['APP_ENV', 'KCODE_ENV'] as $key) {
            if (!in_array(getenv($key), [false, 'local'], true)) {
                throw new StarterIssue('environment: conflicting or invalid mode. Use local only.');
            }
        }
        $this->locale = getenv('APP_LOCALE') === false ? ($config['locale'] ?? '') : getenv('APP_LOCALE');
        $this->language($this->locale);
        if (array_key_exists("environment", $config) && $config["environment"] !== "local") {
            throw new StarterIssue("config.php: conflicting environment. Use local only.");
        }
        foreach (['bindings', 'routes'] as $adapter) {
            if (!in_array($adapter, $config['adapters'] ?? [], true)) {
                throw new StarterIssue("config.php: $adapter not collected. Restore the adapter.");
            }
        }
        if ($build === null) {
            $this->container = new Container();
            $this->map = self::discover($settings);
            $this->container->singleton(QuoteTransport::class, QuoteTransport::class);
        } else {
            require_once $file;
            $this->container = Container::fromCompiled(new KaririCode\DependencyInjection\Compiled\CompiledServices());
        }
        $inventory = new BootInventory($this->container);
        $providers = [];
        foreach ($config['providers'] ?? [] as $class) {
            if (isset($providers[$class])) {
                throw new StarterIssue('config.php: duplicate provider. Remove the second registration.');
            }
            $providers[$class] = new $class();
        }
        $providers[] = new OrdersRequirements($inventory, $this->container);
        $this->bootReport = Application::create(__DIR__, Environment::Local, $inventory, array_values($providers))->boot();
        $this->bindings = $inventory->bindings() + [QuoteTransport::class => [QuoteTransport::class, true]];
        $this->transport = $this->container->get(QuoteTransport::class);
        $httpAction = self::resolver($this->map['http'], $build !== null);
        $this->consoleMap = $this->map['console'];
        $this->consoleAction = self::resolver($this->consoleMap, $build !== null);
        $this->kernel = new HttpKernel(new OperationRouter($this->container->get(Orders::class), $this->transport, $httpAction, $this->language(...), $sink, $this->access, $this->map['http']));
    }

    /** Keep lookups bound to the verified map, even if a caller edits the public inspection data. */
    private static function resolver(array $map, bool $compiled): Closure
    {
        $actions = [];
        if (!$compiled) {
            foreach ($map as $key => $directory) {
                $actions[$key] = self::action($directory, false);
            }
            return static fn(string $key): ?Closure => $actions[$key] ?? null;
        }
        return static function (string $key) use ($map, &$actions): ?Closure {
            if (!isset($map[$key])) {
                return null;
            }
            return $actions[$key] ??= self::action($map[$key], true);
        };
    }

    public function language(?string $requested = null): string
    {
        $locale = $requested ?? $this->locale;
        if (!in_array($locale, ['pt_BR', 'en_US'], true)) {
            throw new StarterIssue('config.php: unsupported locale. Select pt_BR or en_US.');
        }
        return $locale;
    }

    public function console(string $name, string $body): Psr\Http\Message\ResponseInterface
    {
        $action = ($this->consoleAction)($name) ?? throw new StarterIssue('console.php: unknown command. Register a console operation.');
        $run = fn() => $this->transport->invoke($action, $body, sink: $this->sink);
        return $this->access === null ? $run() : $this->access->console($this->consoleMap[$name], $run);
    }

    private static function action(string $directory, bool $defer): Closure
    {
        if ($directory === 'recipe-quote') {
            return CalculatePrice::standard(...);
        }
        $file = __DIR__ . '/' . $directory . '/action.php';
        if (!$defer) {
            return require $file;
        }
        return static function (int $quantity) use ($file): int {
            static $handler;
            $handler ??= require $file;
            return $handler($quantity);
        };
    }

    public static function discover(array $settings): array
    {
        $map = ['http' => [], 'console' => []];
        foreach (glob(__DIR__ . '/operation-*', GLOB_ONLYDIR) as $dir) {
            if (!preg_match('/^operation-[A-Z][A-Za-z0-9]{0,63}$/D', basename($dir)) || !is_file("$dir/action.php")) {
                throw new StarterIssue('action.php: incomplete operation. Restore the generated files.');
            }
            foreach (['http' => '#^/v1/[A-Z][A-Za-z0-9]*$#D', 'console' => '#^[A-Z][A-Za-z0-9]*$#D'] as $channel => $pattern) {
                if (!is_file("$dir/$channel.php")) {
                    continue;
                }
                $key = require "$dir/$channel.php";
                if (!is_string($key) || !preg_match($pattern, $key) || isset($map[$channel][$key])) {
                    throw new StarterIssue("$channel.php: invalid or duplicate registration. Use a unique name.");
                }
                $map[$channel][$key] = basename($dir);
            }
        }
        foreach (['http', 'console'] as $channel) {
            foreach ($settings[$channel] ?? [] as $key) {
                if (isset($map[$channel][$key])) {
                    throw new StarterIssue("Conflict: $channel registration $key");
                }
                $map[$channel][$key] = 'recipe-quote';
            }
        }
        return $map;
    }

    private function sourceDigests(): array
    {
        $files = [];
        foreach (['*.php', 'operation-*/*.php', 'composer.*', 'recipes.lock'] as $pattern) {
            foreach (glob(__DIR__ . '/' . $pattern) as $file) {
                $files[substr($file, strlen(__DIR__))] = hash_file('sha256', $file);
            }
        }
        return $files;
    }

    private function fingerprint(?array $files = null): string
    {
        return hash('sha256', serialize([PHP_VERSION, getenv('APP_LOCALE'), $files ?? $this->sourceDigests()]));
    }

    private function publicSettings(array $config): array
    {
        return [
            'environment' => 'local',
            'locale' => $config['locale'] ?? '',
            'providers' => array_values($config['providers'] ?? []),
            'adapters' => ['bindings', 'routes'],
        ];
    }

    private function digest(string $routes, string $services, string $settings, ?array $files = null): string
    {
        $fingerprint = $this->fingerprint($files);
        if (class_exists(BootArtifacts::class)) {
            return (new BootArtifacts($fingerprint, $routes, $services, $settings))->id();
        }
        // Keep the published 4.4.0 lock compatible with the Framework boot-v1 vector.
        return hash('sha256', 'boot-v1' . hash('sha256', $fingerprint)
            . hash('sha256', $routes) . hash('sha256', $services) . hash('sha256', $settings));
    }

    public function build(): string
    {
        $services = (new ContainerCompiler())->generate($this->container->freeze());
        $routes = json_encode($this->map, JSON_THROW_ON_ERROR);
        $settings = json_encode($this->publicSettings($this->config), JSON_THROW_ON_ERROR);
        $id = $this->digest($routes, $services, $settings);
        $dir = __DIR__ . '/build/' . $id;
        if (is_link(__DIR__ . '/build') || is_link($dir)) {
            throw new StarterIssue('build/: use a private release directory.');
        }
        if (!is_dir($dir)) {
            $this->publishBuild($dir, ['routes.json' => $routes, 'services.php' => $services, 'settings.json' => $settings]);
        }
        $this->verify($id);
        return $id;
    }

    /** @param array<string, string> $files */
    private function publishBuild(string $destination, array $files): void
    {
        $temp = __DIR__ . '/build/tmp-' . bin2hex(random_bytes(8));
        if (!mkdir($temp, 0700, true)) {
            throw new StarterIssue('build/: cannot stage the candidate. Check directory permissions.');
        }

        try {
            foreach ($files as $name => $bytes) {
                if (file_put_contents("$temp/$name", $bytes) !== strlen($bytes)) {
                    throw new StarterIssue('build/: cannot write the candidate. Check storage.');
                }
            }
            if (!@rename($temp, $destination) && !is_dir($destination)) {
                throw new StarterIssue('build/: cannot publish the candidate.');
            }
            // A concurrent builder may have published this ID. The caller verifies it.
        } finally {
            if (is_dir($temp)) {
                foreach (array_keys($files) as $name) {
                    if (is_file("$temp/$name")) {
                        unlink("$temp/$name");
                    }
                }
                rmdir($temp);
            }
        }
    }

    private function verify(string $id, ?array &$verifiedFiles = null): array
    {
        $dir = __DIR__ . '/build/' . $id;
        $error = 'build/: stale or incomplete. Unset APP_BUILD and rebuild in a clean tree.';
        if (!preg_match('/^[a-f0-9]{64}$/D', $id) || is_link($dir) || is_link(__DIR__ . '/build')) {
            throw new StarterIssue($error);
        }
        $read = static function (string $path) use ($error): string {
            if (!is_file($path) || is_link($path) || ($bytes = file_get_contents($path)) === false) {
                throw new StarterIssue($error);
            }
            return $bytes;
        };
        $routes = $read("$dir/routes.json");
        $settings = $read("$dir/settings.json");
        $files = $this->sourceDigests();
        if (!hash_equals($id, $this->digest($routes, $read("$dir/services.php"), $settings, $files))) {
            throw new StarterIssue($error);
        }
        $verifiedFiles = $files;
        return [json_decode($routes, true, flags: JSON_THROW_ON_ERROR), "$dir/services.php",
            json_decode($settings, true, flags: JSON_THROW_ON_ERROR)];
    }
}
