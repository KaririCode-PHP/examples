<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;
use KaririCode\Framework\Http\HttpKernel;
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Http\Message\{Response, ServerRequest};
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\{Request, RequestStack, JsonResponse};
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\EventListener\RouterListener;
use Symfony\Component\HttpKernel\HttpKernel as SymfonyKernel;
use Symfony\Component\Routing\{RequestContext, Route, RouteCollection};
use Symfony\Component\Routing\Matcher\UrlMatcher;

require __DIR__ . '/vendor/autoload.php';

function routes(): Generator
{
    yield ['GET', '/json', 'json'];
    yield ['POST', '/quote', 'quote'];
    yield ['GET', '/auth', 'auth'];
    yield ['GET', '/orders/{id}', 'order'];
    yield ['GET', '/pipeline', 'pipeline'];
    for ($i = 0; $i < 500; ++$i) {
        yield ['GET', "/static/$i", "s$i"];
        yield ['GET', "/dynamic/$i/{id}", "d$i"];
    }
}

function work(string $action, ?string $id, string $token, string $body): array
{
    if ($action === 'json') {
        return [200, ['ok'=>true]];
    }
    if ($action === 'quote') {
        $data = json_decode($body, true);
        $q = $data['quantity'] ?? null;
        return is_int($q) && $q >= 1 && $q <= 100 && count($data) === 1
            ? [200, ['total'=>$q * 1250]] : [422, ['error'=>'quantity']];
    }
    if ($action === 'pipeline') {
        $value = 2;
        foreach ([fn($q)=>$q*1250, fn($n)=>$n-100, fn($n)=>$n+10, fn($n)=>max($n,0),
                  fn($n)=>['total'=>$n]] as $stage) {
            $value = $stage($value);
        }
        return [200, $value];
    }
    if ($action !== 'order' && $action !== 'auth') {
        return [200, ['route'=>$action, 'id'=>$id]];
    }
    $tenant = match ($token) {
        'Bearer fixture-a'=>'a', 'Bearer fixture-b'=>'b', default=>null,
    };
    if (!$tenant) {
        return [401, ['error'=>'unauthorized']];
    }
    if ($action === 'auth') {
        return [200, ['tenant'=>$tenant]];
    }
    static $db;
    $db ??= new PDO(getenv('BENCH_DSN'));
    $statement = $db->prepare('SELECT total FROM comparison_orders WHERE tenant=? AND id=?');
    $statement->execute([$tenant, $id]);
    $total = $statement->fetchColumn();
    return $total === false ? [404, ['error'=>'missing']] : [200, ['total'=>$total]];
}

function adapter(string $name): Closure
{
    $table = null;
    if (getenv('BENCH_TABLES') !== false) {
        require_once __DIR__.'/compiled.php';
        $table = loadTable($name);
    }
    if ($name === 'kariricode') {
        if ($table !== null) {
            $registry = compiledRegistry($table);
        } else {
            $registry = new RouteRegistry();
            foreach (routes() as [$verb, $path, $action]) {
                $registry->route([$verb], $path, $action);
            }
        }
        $kernel = new HttpKernel(new class($registry) implements RequestHandlerInterface {
            public function __construct(private RouteRegistry $registry) {}
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $route = $this->registry->match($request->getMethod(), $request->getUri()->getPath());
                [$code, $data] = work($route->handler(), $route->parameters->get('id'),
                    $request->getHeaderLine('Authorization'), (string) $request->getBody());
                return new Response($code, '', ['Content-Type'=>'application/json'], \KaririCode\Http\Message\Stream::fromString(json_encode($data, JSON_THROW_ON_ERROR)));
            }
        });
        return static function ($verb, $uri, $token, $body) use ($kernel) {
            $r = $kernel->handle(new ServerRequest($verb, $uri, ['Authorization'=>$token], \KaririCode\Http\Message\Stream::fromString($body)));
            return [$r->getStatusCode(), (string) $r->getBody()];
        };
    }
    if ($name === 'laravel') {
        $container = new Container();
        $container->instance(Illuminate\Routing\Contracts\CallableDispatcher::class, new Illuminate\Routing\CallableDispatcher($container));
        $router = new Router(new Dispatcher($container), $container);
        if ($table !== null) {
            $router->setCompiledRoutes($table);
        } else {
            foreach (routes() as [$verb, $path, $action]) {
                $router->addRoute($verb, $path, static function (?string $id = null) use ($action, $container) {
                    $r = $container->make('request');
                    [$code, $data] = work($action, $id, $r->headers->get('Authorization', ''), $r->getContent());
                    return new Illuminate\Http\JsonResponse($data, $code);
                });
            }
        }
        return static function ($verb, $uri, $token, $body) use ($container, $router) {
            $request = Illuminate\Http\Request::create($uri, $verb, server:['HTTP_AUTHORIZATION'=>$token], content:$body);
            $container->instance('request', $request);
            $container->instance(Illuminate\Http\Request::class, $request);
            $r = $router->dispatch($request);
            return [$r->getStatusCode(), $r->getContent()];
        };
    }
    if ($name !== 'symfony') {
        throw new InvalidArgumentException('Unknown adapter');
    }
    if ($table === null) {
        $collection = new RouteCollection();
        foreach (routes() as [$verb, $path, $action]) {
            $controller = static function (Request $request, ?string $id = null) use ($action) {
                [$code, $data] = work($action, $id, $request->headers->get('Authorization', ''), $request->getContent());
                return new JsonResponse($data, $code);
            };
            $collection->add($action, new Route($path, ['_controller'=>$controller], methods:[$verb]));
        }
    }
    $stack = new RequestStack();
    $events = new EventDispatcher();
    $events->addSubscriber(new RouterListener($table === null ? new UrlMatcher($collection, new RequestContext())
        : new Symfony\Component\Routing\Matcher\CompiledUrlMatcher($table, new RequestContext()), $stack, debug:false));
    $kernel = new SymfonyKernel($events, new ControllerResolver(), $stack);
    return static function ($verb, $uri, $token, $body) use ($kernel) {
        $request = Request::create($uri, $verb, server:['HTTP_AUTHORIZATION'=>$token], content:$body);
        $r = $kernel->handle($request);
        return [$r->getStatusCode(), $r->getContent()];
    };
}
