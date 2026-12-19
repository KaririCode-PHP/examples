<?php

declare(strict_types=1);

$binary = realpath($argv[1] ?? '');
$work = realpath($argv[2] ?? '');
if ($binary === false || !is_file($binary) || $work === false || !is_dir($work) || count(scandir($work)) !== 2) {
    fwrite(STDERR, "Usage: php starter/kcli-project-test.php /path/to/bin/kcli NEW_EMPTY_PARENT\n");
    exit(1);
}
$repo = dirname(__DIR__);
/** @return array{stdout: string, stderr: string, code: int} */
function command(array $args, string $cwd, array $overrides = []): array
{
    $environment = $overrides + ['APP_ENV' => 'local', 'KCODE_ENV' => 'local', 'APP_LOCALE' => 'en_US'] + getenv();
    unset($environment['APP_BUILD'], $environment['KCLI_ROOT']);
    $p = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $io, $cwd, $environment);
    if (!is_resource($p)) {
        throw new RuntimeException('Could not start process.');
    }
    fclose($io[0]);
    $stdout = stream_get_contents($io[1]);
    $stderr = stream_get_contents($io[2]);
    fclose($io[1]);
    fclose($io[2]);

    return ['stdout' => $stdout, 'stderr' => $stderr, 'code' => proc_close($p)];
}

function passing(array $result): string
{
    verify($result['code'] === 0, 'Command failed: ' . $result['stderr'] . $result['stdout']);

    return $result['stdout'];
}

function verify(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

$orders = $work . '/my orders';
$fieldGuide = dirname($repo) . '/field-guide'; // field-guide stays at the repository root
passing(command([PHP_BINARY, __DIR__ . '/create.php', $orders, '--profile=quote'], $work));
$tool = static fn(?string $project, string ...$args): array => command(
    $project === null ? [PHP_BINARY, $binary, ...$args] : [PHP_BINARY, $binary, '--project=' . $project, ...$args],
    $work,
);
$decode = static fn(array $r): array => json_decode(passing($r), true, flags: JSON_THROW_ON_ERROR);
$declared = $decode($tool($orders, 'inspect:router', '--declared'));
verify($declared === ['ok' => true, 'mode' => 'declared', 'boot' => 'not-run', 'adapter' => 'kariri.inspect.php'],
    'Declared mode must work before Orders dependencies are installed.');
verify($tool($orders, 'inspect:router', '--format=json')['code'] === 1, 'Effective mode must require app dependencies.');
passing(command(['composer', 'install', '--no-interaction', '--no-plugins', '--no-scripts'], $orders));
passing(command(['composer', 'install', '--no-interaction', '--no-plugins', '--no-scripts'], $fieldGuide));

$standalone = $decode($tool(null, 'inspect:router', '--format=json'));
verify($standalone['rows'] === [] && str_contains($standalone['summary']['status'], 'No RouteSource'),
    'Standalone behavior changed.');
$routes = $decode($tool($orders, 'inspect:router', '--format=json'))['rows'];
verify(array_column($routes, 'path') === ['/health', '/orders/1', '/v1/CotarPedido'], 'Orders routes differ.');
$filtered = $decode($tool($orders, 'inspect:router', '--format=json', '--path=no-match'))['rows'];
verify($filtered === [], 'An available router with no matching rows must succeed.');
$bindings = $decode($tool($orders, 'inspect:container', '--format=json'))['rows'];
verify(in_array('Orders', array_column($bindings, 'abstract'), true), 'Orders bindings not found.');
$telemetry = $decode($tool($fieldGuide, 'inspect:container', '--format=json'))['rows'];
verify(array_column($telemetry, 'abstract') === ['FieldGuide\\Telemetry\\Journal', 'FieldGuide\\Telemetry\\Stream'],
    'Telemetry bindings differ.');
$unsupported = $tool($fieldGuide, 'inspect:router', '--format=json');
verify($unsupported['code'] === 2 && $unsupported['stdout'] === ''
    && str_contains($unsupported['stderr'], 'capability'), 'Telemetry must not present a fake empty router.');

$isolated = $work . '/isolated';
mkdir($isolated);
$autoload = var_export($fieldGuide . '/vendor/autoload.php', true);
file_put_contents($isolated . '/kariri.inspect.php', "<?php require_once $autoload;\n" . <<<'ADAPTER'
$container = new \KaririCode\DependencyInjection\Core\Container();
$calls = 0;
$container->bind(\KaririCode\Cli\Contract\BindingSource::class, static function () use (&$calls) {
    if (++$calls !== 1) {
        throw new LogicException('Inspection resolved the same source more than once.');
    }
    return new class implements \KaririCode\Cli\Contract\BindingSource {
        public function bindings(): iterable
        {
            return [new \KaririCode\Cli\ValueObject\BindingEntry('demo', 'declaration')];
        }
    };
});
$container->bind(\KaririCode\Cli\Contract\RouteSource::class,
    static fn() => throw new LogicException('Container inspection looked up the router.'));
return $container;
ADAPTER);
$single = $decode($tool($isolated, 'inspect:container', '--format=json'));
verify(array_column($single['rows'], 'abstract') === ['demo'], 'Inspection did not isolate the selected capability.');

$fixture = $work . '/fixture';
mkdir($fixture);
$marker = $fixture . '/executed';
file_put_contents($fixture . '/kariri.inspect.php',
    '<?php touch(__DIR__ . "/executed"); throw new RuntimeException("private project detail");');
$decode($tool($fixture, 'inspect:container', '--declared'));
passing($tool($fixture, 'inspect:container', '--version'));
verify(!file_exists($marker), 'Declared mode executed PHP.');
verify($tool($fixture, 'make:dpo', 'NeverWritten')['code'] === 2 && !file_exists($marker),
    'Non-inspection command executed the project.');
$failure = $tool($fixture, 'inspect:container', '--format=json');
verify($failure['code'] === 1 && file_exists($marker) && !str_contains($failure['stderr'], 'private project detail'),
    'Bootstrap failure was not safely reported.');
file_put_contents($fixture . '/kariri.inspect.php', '<?php trigger_error("private diagnostic", E_USER_WARNING);');
$warning = $tool($fixture, 'inspect:container', '--format=json');
verify($warning['code'] === 1 && $warning['stdout'] === '' && !str_contains($warning['stderr'], 'private diagnostic'),
    'PHP warning exposed project details.');
$child = $fixture . '/child';
mkdir($child);
verify($tool($child, 'inspect:container', '--declared')['code'] === 2, 'Parent adapter was discovered implicitly.');
echo "Project kcli: Orders, Telemetry, standalone, declared and failure paths passed\n";
