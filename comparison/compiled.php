<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;
use KaririCode\Router\Contract\RouteCacheStore;
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Matcher\{CachedMatcher, CompositeRouteMatcher};
use Symfony\Component\HttpFoundation\{Request, JsonResponse};
use Symfony\Component\Routing\{Route, RouteCollection};
use Symfony\Component\Routing\Matcher\Dumper\CompiledUrlMatcherDumper;

final class RouteTable implements RouteCacheStore
{
    public function __construct(private ?array $data = null) {}
    public function load(): ?array { return $this->data; }
    public function save(array $table): void { $this->data = $table; }
    public function clear(): void { $this->data = null; }
}

final class QuoteController
{
    public function handle(Illuminate\Http\Request $request, ?string $id = null): Illuminate\Http\JsonResponse
    {
        [$code, $data] = work($request->route()->getName(), $id,
            $request->headers->get('Authorization', ''), $request->getContent());
        return new Illuminate\Http\JsonResponse($data, $code);
    }
}

function compiledResponse(Request $request, ?string $id = null): JsonResponse
{
    [$code, $data] = work($request->attributes->get('_route'), $id,
        $request->headers->get('Authorization', ''), $request->getContent());
    return new JsonResponse($data, $code);
}

function compileTable(string $name): array
{
    if ($name === 'kariricode') {
        $store = new RouteTable();
        $matcher = new CachedMatcher(new CompositeRouteMatcher(), $store);
        $registry = new RouteRegistry($matcher);
        foreach (routes() as [$verb, $path, $action]) {
            $registry->route([$verb], $path, $action);
        }
        $matcher->warm();
        return $store->load();
    }
    if ($name === 'laravel') {
        $container = new Container();
        $router = new Router(new Dispatcher($container), $container);
        foreach (routes() as [$verb, $path, $action]) {
            $router->addRoute($verb, $path, QuoteController::class.'@handle')->name($action);
        }
        return $router->getRoutes()->compile();
    }
    if ($name !== 'symfony') {
        throw new InvalidArgumentException('Unknown adapter');
    }
    $collection = new RouteCollection();
    foreach (routes() as [$verb, $path, $action]) {
        $collection->add($action, new Route($path, ['_controller'=>'compiledResponse'], methods:[$verb]));
    }
    return (new CompiledUrlMatcherDumper($collection))->getCompiledRoutes();
}

function releaseKey(string $name): string
{
    $inputs = ['routes-v1', PHP_VERSION, $name];
    foreach (['adapters.php', 'compiled.php', 'composer.lock'] as $file) {
        $inputs[] = hash_file('sha256', __DIR__.'/'.$file);
    }
    return hash('sha256', implode('|', $inputs));
}

function loadTable(string $name): array
{
    $manifest = json_decode(getenv('BENCH_TABLES'), true, flags: JSON_THROW_ON_ERROR);
    $digest = $manifest[$name] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) {
        throw new RuntimeException('Missing route digest');
    }
    $file = getenv('BENCH_TABLE_DIR').'/'.releaseKey($name).'-'.$digest.'.php';
    if (!is_file($file) || is_link($file) || !hash_equals($digest, hash_file('sha256', $file))) {
        throw new RuntimeException('Stale or damaged route table. Rebuild before serving.');
    }
    return require $file;
}

function compiledRegistry(array $table): RouteRegistry
{
    $matcher = new CachedMatcher(new CompositeRouteMatcher(), new RouteTable($table));
    if (!$matcher->isCached()) {
        throw new RuntimeException('Unsupported route table');
    }
    return new RouteRegistry($matcher);
}
