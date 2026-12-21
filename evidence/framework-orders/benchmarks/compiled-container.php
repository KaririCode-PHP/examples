<?php
declare(strict_types=1);
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

$project=dirname(__DIR__);
require $project.'/vendor/autoload.php';
final readonly class PriceTable { public function cents(): int { return 1250; } }
final readonly class QuoteBuilder {
    public function __construct(private PriceTable $prices) {}
    public function collect(): array { return ['id'=>1,'totalCentavos'=>$this->prices->cents(),'moeda'=>'BRL']; }
}
final readonly class JsonOrder implements RequestHandlerInterface {
    public function __construct(private Container $container) {}
    public function handle(ServerRequestInterface $request): ResponseInterface {
        $data=$this->container->get(QuoteBuilder::class)->collect();
        return new Response(statusCode: 200, reasonPhrase: '', headers: ['Content-Type' => 'application/json'], body: Stream::fromString(json_encode($data, JSON_THROW_ON_ERROR)));
    }
}
final class ProbeProvider implements ServiceProvider {
    public int $registers=0;
    public int $boots=0;
    public function register(BindableContainer $container): void {
        ++$this->registers;
        $container->instance('fixture.request_source','boot');
    }
    public function boot(): void { ++$this->boots; }
}
function graph(): Container {
    $c=new Container();
    $c->singleton(JsonOrder::class);
    $c->bind(QuoteBuilder::class);
    $c->bind(PriceTable::class);
    return $c;
}
function kernel(Container $c, string $base): HttpKernel {
    $provider=new ProbeProvider();
    Application::create(basePath: $base, environment: Environment::Production, container: $c, providers: [$provider])->boot();
    if ($provider->registers!==1 || $provider->boots!==1 || $c->get('fixture.request_source')!=='boot') throw new RuntimeException('Provider lifecycle changed.');
    return HttpKernel::fromContainer($c,JsonOrder::class);
}
function quote(HttpKernel $kernel, ServerRequest $request): void {
    $response=$kernel->handle($request);
    if ($response->getStatusCode()!==200 || (string)$response->getBody()!=='{"id":1,"totalCentavos":1250,"moeda":"BRL"}') throw new RuntimeException('HTTP response changed.');
}
$arm=$argv[1]??'build';
$file=$argv[2] ?? throw new InvalidArgumentException('Pass the generated container path.');
if ($arm==='build') { new ContainerCompiler()->compile(graph()->freeze(),$file); exit; }
if ($arm==='compiled') require $file;
$create=$arm==='compiled' ? static function (): Container {
    $c=Container::fromCompiled(new \KaririCode\DependencyInjection\Compiled\CompiledServices());
    if($c->missingRuntimeBindings()!==[]) throw new RuntimeException('Missing bindings');
    return $c;
} : graph(...);
$request=new ServerRequest('GET','/orders/1');
$kernel=kernel($create(),$project);
for($i=0;$i<200;$i++)quote($kernel,$request);
for($i=0;$i<600;$i++){
    $s=hrtime(true); $candidate=kernel($create(),$project);
    $b=hrtime(true); quote($candidate,$request);
    $c=hrtime(true); quote($kernel,$request);
    $d=hrtime(true);
    echo "$arm,".($b-$s).",".($c-$b).",".($d-$c).PHP_EOL;
}
