<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Http\HttpKernel;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

require_once __DIR__ . '/Boot.php';

/** One trusted, read-only release per CLI process. Sequential HTTP requests only. */
final class ReleaseWorker
{
    private static bool $activated = false;
    private array $templates = [];
    private bool $busy = false;
    private bool $retired = false;
    private readonly array $routes;
    private readonly array $hashes;
    private readonly bool $protected;
    private readonly ?array $roles;
    private readonly string $locale;
    private readonly array $environment;

    private function __construct()
    {
        $this->environment = self::environment();
        $release = getenv('APP_BUILD');
        if (PHP_SAPI !== 'cli' || $release === false ||
            class_exists(KaririCode\DependencyInjection\Compiled\CompiledServices::class, false)) {
            throw new StarterIssue('Activate a trusted APP_BUILD in a fresh CLI process.');
        }
        $app = new Starter(null, build: $release, verifiedFiles: $verified);
        $this->routes = $app->map['http'];
        $this->locale = $app->locale;
        $this->protected = $app->access !== null;
        $this->roles = Recipes::settings(Recipes::read())['auth'] ?? null;
        $hashes = [];
        foreach (array_unique($this->routes) as $directory) {
            if ($directory !== 'recipe-quote') {
                $digest = $verified["/$directory/action.php"] ?? null;
                if (!is_string($digest)) {
                    throw new StarterIssue('Missing verified action.');
                }
                $hashes[$directory] = $digest;
            }
        }
        $this->hashes = $hashes;
        // Do not retain the boot container, its resolvers or the initial identity store.
        unset($app);
        gc_collect_cycles();
    }

    public static function activate(): self
    {
        if (self::$activated) {
            throw new StarterIssue('Start a new process for another activation.');
        }
        self::$activated = true;
        return new self();
    }

    private function __clone() {}

    private static function environment(): array
    {
        return array_map(getenv(...), ['APP_BUILD', 'APP_ENV', 'KCODE_ENV', 'APP_LOCALE', 'ORDERS_ACCESS_DIR']);
    }

    private static function actionDigest(string $directory): string
    {
        $file = __DIR__ . '/' . $directory . '/action.php';
        if (is_link(dirname($file)) || is_link($file) || !is_file($file)) {
            throw new StarterIssue('Missing or linked action.');
        }
        return hash_file('sha256', $file);
    }

    private function resolve(string $path): ?Closure
    {
        $directory = $this->routes[$path] ?? null;
        if ($directory === null) {
            return null;
        }
        if ($directory === 'recipe-quote') {
            return CalculatePrice::standard(...);
        }
        $expected = $this->hashes[$directory];
        return function (int $quantity) use ($directory, $expected): int {
            if (!hash_equals($expected, self::actionDigest($directory))) {
                throw new StarterIssue('Action changed after activation.');
            }
            $template = $this->templates[$directory] ??= self::template($directory);
            return (clone $template)($quantity);
        };
    }

    /** Never call the original. A clone starts with the original scalar static defaults. */
    private static function template(string $directory): Closure
    {
        $action = require __DIR__ . '/' . $directory . '/action.php';
        $reflection = new ReflectionFunction($action);
        if (!$reflection->isStatic() || $reflection->getClosureUsedVariables() !== []) {
            throw new StarterIssue('Expected a static action without captures.');
        }
        foreach ($reflection->getStaticVariables() as $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new StarterIssue('Shared action state is unsupported.');
            }
        }
        return $action;
    }

    public function retire(): void
    {
        $this->retired = true;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->retired || $this->busy) {
            throw new StarterIssue('Worker unavailable.');
        }
        $this->busy = true;
        try {
            if (self::environment() !== $this->environment) {
                throw new StarterIssue('Release environment changed.');
            }
            $access = $this->protected ? OrderAccess::protectedAccess(new \KaririCode\Http\Core\Factory\HttpFactory(), $this->roles) : null;
            $locale = $this->locale;
            $kernel = new HttpKernel(new OperationRouter(new Orders(), new QuoteTransport(),
                $this->resolve(...), static fn(?string $language): string => $language ?? $locale,
                null, $access, $this->routes));
            $response = $kernel->handle($request);
            if ($response->getStatusCode() >= 500) {
                $this->retire();
            }
            return $response;
        } catch (Throwable $error) {
            $this->retire();
            throw $error;
        } finally {
            $this->busy = false;
        }
    }
}
